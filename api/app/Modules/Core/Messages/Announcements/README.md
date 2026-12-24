# Announcements Module

The Announcements module lets administrators compose and send manual notifications to arbitrary recipients — users, roles, or external contacts from a CSV file. Unlike the automated Notifications pipeline (which is event-driven via `action_key`), Announcements are human-authored, stored as drafts, and dispatched on demand.

---

## Architecture

```
Announcements
  ├── Draft lifecycle  →  Send Now  |  Schedule
  ├── Recipients: Users / Roles (internal) or CSV file (external)
  ├── Content: Freeform (subject + body, {{placeholder}} substitution)
  └── Delivery: reuses SendNotificationJob + all channel drivers
```

Announcements plug into the existing Notifications delivery infrastructure. When a announcement is dispatched it creates `NotificationsModel` records with `source_type = 'announcement'` and dispatches `SendNotificationJob` for each recipient/channel pair — identical retry logic, dispatch logging, and status tracking as automated notifications.

---

## Announcement Lifecycle

| Status      | Description                                                   |
|-------------|---------------------------------------------------------------|
| `draft`     | Composed but not yet sent. Editable and deletable.            |
| `scheduled` | Queued for a future `scheduled_at` datetime.                  |
| `sent`      | Dispatch jobs have been queued. Delivery tracked per recipient.|
| `failed`    | Dispatch could not be completed.                              |

**Allowed transitions:**
- `draft` → Send Now → `sent`
- `draft` → Schedule → `scheduled`
- `scheduled` → Send Now → `sent` (override schedule)
- `scheduled` → reschedule → `scheduled`

Only `draft` announcements can be edited or deleted.

---

## Content Types

Announcements are **freeform only** — there is no template picker or database-driven content type. Write the message directly on the announcement form:
- `subject` — email subject / push title
- `body_html` — HTML body (email)
- `body_text` — plain text body (SMS, push, in-app)

Supports `{{placeholder}}` substitution — `AnnouncementDispatchJob::renderAnnouncementContent()` does a simple `preg_replace_callback` pass over `{{key}}` tokens; unmatched tokens are left in place. This replaces the old `TemplateRenderService` three-pass render from before the Templates module was removed.

When used with a CSV upload, each row's columns replace the `{{placeholders}}` individually per recipient (see `AnnouncementCsvDispatchJob`).

> The `template_data` column still exists on the `announcements` table and is validated/persisted by `AnnouncementsCreateService`/`AnnouncementsEditService`, but nothing reads it at dispatch time — it is vestigial from the old template-based flow.

---

## Recipients

### Internal (Users / Roles)

Select one or more users or roles from the form. Role recipients are expanded at dispatch time — every active user holding that role receives the announcement.

```php
// Stored on the announcement record:
'recipients' => [
    ['type' => 'user', 'id' => 12],
    ['type' => 'role', 'id' => 3],
]
```

### External (CSV Upload)

Upload a CSV file when recipients are not system users. The CSV is stored via the Media module and processed by `AnnouncementCsvDispatchJob` at send time.

**Required columns** — at least one of:

| Column  | Purpose                              |
|---------|--------------------------------------|
| `email` | Recipient email address (email channel) |
| `phone` | Recipient phone number (SMS channel) |

**Optional columns** — any additional column name becomes a `{{placeholder}}` in the message body.

**Example CSV:**
```
email,name,order_number,due_date
jane@example.com,Jane Doe,ORD-001,2026-05-01
bob@example.com,Bob Smith,ORD-002,2026-05-03
```

With body: `Hi {{name}}, your order {{order_number}} is due on {{due_date}}.`

Each recipient receives a personalized message with their own row's values substituted.

---

## CSV Dispatch Pipeline

`AnnouncementCsvDispatchJob` processes the CSV at send time:

1. Opens the stored CSV via `$announcement->csvMedia->getFullPath()`
2. First row = column headers — validates `email` or `phone` is present
3. For each data row:
   - Builds `$rowData = array_combine($headers, $row)`
   - Renders content per row (freeform `{{placeholder}}` substitution)
   - Creates a `NotificationsModel` record with `source_type = 'announcement'` and pre-rendered content
   - Dispatches `SendNotificationJob` for independent per-recipient delivery
4. **Skipped rows** — rows missing both email and phone, or malformed (column count mismatch), are collected with a `skip_reason` note
5. After processing, skipped rows are written to a new CSV file (stored via Media) and attached as `csv_skipped_media_id`
6. Updates `csv_total_rows` and `csv_skipped_count` on the announcement record

### Skipped Rows CSV

The skipped file prepends a `skip_reason` column to the original headers:

```
"skip_reason","email","name","order_number"
"Missing both email and phone","","Jane","ORD-001"
"Malformed row (expected 3 columns, got 2)","bob@example.com","",""
```

Download via: `GET /api/announcements/{uuid}/skipped-csv`

Fix the issues and re-upload the corrected rows as a new announcement.

---

## Channels

The `channels` field is a JSON array of delivery channels. `null` means all channels.

| Value   | Description                        |
|---------|------------------------------------|
| `email` | Email via SMTP (Laravel Mail)       |
| `sms`   | SMS (stub — implement SmsDriver)    |
| `inapp` | In-app (stored in notifications log, frontend reads) |
| `push`  | Push notification (VAPID / FCM)    |

---

## How to Dispatch in Code

Announcements are typically sent from the UI. To trigger programmatically:

```php
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsSendService;

AnnouncementsSendService::execute([], ['uuid' => $announcement->uuid]);
```

Or create and send in one flow:

```php
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsCreateService;

// Create draft
$result = AnnouncementsCreateService::execute([
    'title'        => 'Monthly Newsletter',
    'subject'      => 'This month at Acme Corp',
    'body_html'    => '<p>Hello {{name}},</p><p>Here is your update...</p>',
    'body_text'    => 'Hello {{name}}, here is your update...',
    'recipients'   => [
        ['type' => 'role', 'id' => $newsletterRoleId],
    ],
    'channels'     => ['email'],
]);

// Then send
AnnouncementsSendService::execute([], ['uuid' => $result['data']['uuid']]);
```

---

## How SendNotificationJob Knows It's a Announcement

Every `NotificationsModel` record created by a announcement has `source_type = 'announcement'`. `SendNotificationJob` checks this field at the start of `execute()`:

```
source_type = 'announcement'  →  content is pre-rendered, skip mapping/mailable lookup
source_type = null         →  normal action-driven path, resolve the mapping's mailable_class
```

This means announcements get the same retry logic, failure tracking, and dispatch log visibility as automated notifications — without requiring a `NotificationAction` or `NotificationMapping`.

---

## Scheduling

To schedule a announcement for a future time:

```
POST /api/announcements/{uuid}/schedule
Body: { "scheduled_at": "2026-05-01 09:00:00" }
```

`scheduled_at` must be a future datetime. The status changes to `scheduled`. A cron job or queue worker should call `AnnouncementsSendService` for announcements where `status = 'scheduled'` and `scheduled_at <= now()`.

---

## API Endpoints

| Method | Endpoint                                    | Permission          |
|--------|---------------------------------------------|---------------------|
| GET    | `/api/announcements/list`                      | `Announcements.list`   |
| POST   | `/api/announcements/create`                    | `Announcements.create` |
| GET    | `/api/announcements/{uuid}/view`               | `Announcements.view`   |
| PUT    | `/api/announcements/{uuid}/edit`               | `Announcements.edit`   |
| GET    | `/api/announcements/{uuid}/delete/check`       | `Announcements.delete` |
| DELETE | `/api/announcements/{uuid}/delete`             | `Announcements.delete` |
| POST   | `/api/announcements/{uuid}/send`               | `Announcements.send`   |
| POST   | `/api/announcements/{uuid}/schedule`           | `Announcements.send`   |
| GET    | `/api/announcements/{uuid}/skipped-csv`        | `Announcements.view`   |
| GET    | `/api/announcements/{uuid}/activity`           | `Announcements.view`   |

### Create / Edit payload (multipart/form-data when CSV attached)

```json
{
    "title":         "Monthly Newsletter",
    "subject":       "This month at Acme",
    "body_html":     "<p>Hello {{name}}...</p>",
    "body_text":     "Hello {{name}}...",
    "recipients":    [{"type": "user", "id": 12}, {"type": "role", "id": 3}],
    "channels":      ["email"],
    "csv_file":      "(UploadedFile — optional, overrides recipients)"
}
```

When `csv_file` is present, `recipients` is not required.

---

## Database Schema

```
announcements
├── id
├── uuid
├── title
├── template_data         JSON nullable — vestigial, unused since the Templates module was removed
├── csv_media_id          nullable FK → media.id (uploaded recipient CSV)
├── csv_skipped_media_id  nullable FK → media.id (skipped rows download)
├── csv_total_rows        nullable integer
├── csv_skipped_count     nullable integer
├── subject               nullable
├── body_html             nullable longText
├── body_text             nullable text
├── recipients            JSON [{type, id}, ...] — internal users/roles
├── channels              JSON nullable ['email', 'sms', ...]
├── status                'draft' | 'scheduled' | 'sent' | 'failed'
├── scheduled_at          nullable timestamp
├── sent_at               nullable timestamp
├── created_by_id / updated_by_id
├── created_at / updated_at / deleted_at
└── uuid
```

---

## File Structure

```
Announcements/
├── README.md                                   ← this file
├── AnnouncementsModel.php
├── AnnouncementsController.php
├── module.json
├── Routes/api.php
├── Migrations/
│   └── 2026_04_21_000012_create_announcements_table.php   ← csv_media_id/csv_skipped_media_id columns are baked in here, not separate migrations
├── Jobs/
│   ├── AnnouncementDispatchJob.php         ← user/role recipients → SendNotificationJob
│   └── AnnouncementCsvDispatchJob.php      ← CSV recipients → per-row → SendNotificationJob
└── Services/
    ├── AnnouncementsListService.php
    ├── AnnouncementsCreateService.php
    ├── AnnouncementsEditService.php
    ├── AnnouncementsViewService.php
    ├── AnnouncementsDeleteService.php
    ├── AnnouncementsDeleteCheckService.php
    ├── AnnouncementsSendService.php
    ├── AnnouncementsScheduleService.php
    ├── AnnouncementsDownloadSkippedCsvService.php
    └── AnnouncementsActivityListService.php
```
