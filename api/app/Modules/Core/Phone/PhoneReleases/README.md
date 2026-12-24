# PhoneReleases Module (Backend)

Manages phone app releases (APK and OTA bundles) with version tracking, file management via the Media module, and public download endpoints for the phone app.

## Architecture

- **Media integration**: Files are stored via the Media module (`apk_media_id`, `ota_media_id` foreign keys). All upload security, hashing (SHA256), and download logic is handled centrally by Media.
- **Public endpoints**: Download and update-check endpoints require no authentication (used by the phone app before sign-in).
- **Admin endpoints**: CRUD operations require `auth:sanctum` + permission checks.
- **Global kill switch**: The `phone_downloads_enabled` setting (in Settings module) disables all public downloads when turned off.

## Database Schema

**Table: `phone_releases`**

| Column | Type | Description |
|--------|------|-------------|
| `id` | bigint PK | Auto-increment |
| `version` | string(50) | Semantic version (e.g., "1.2.3"), unique |
| `version_code` | unsigned int | Sequential build number, unique |
| `apk_media_id` | unsigned bigint | FK to `media.id` — APK file |
| `ota_media_id` | unsigned bigint, nullable | FK to `media.id` — OTA ZIP bundle |
| `is_active` | boolean | Controls download availability |
| `created_by_id` | unsigned bigint | User who created |
| `updated_by_id` | unsigned bigint, nullable | User who last updated |
| `created_at` | timestamp | |
| `updated_at` | timestamp | |
| `deleted_at` | timestamp, nullable | Soft delete |
| `uuid` | uuid, unique | Public identifier |

**Indexes**: uuid, deleted_at, created_by_id, is_active, apk_media_id, ota_media_id
**Unique constraints**: version, version_code

**Table: `phone_release_changelog_entries`** (child of `phone_releases`, no independent lifecycle
— cascade-deleted with the parent, managed inline from its Create/Edit forms via the `inline_items`
mechanism; see `module.json`'s `inline_items` entry)

| Column | Type | Description |
|--------|------|-------------|
| `id` | bigint PK | Auto-increment |
| `phone_release_id` | bigint | FK to `phone_releases.id` (no hard constraint) |
| `type` | enum | One of `NEW`, `IMPROVED`, `FIXED`, `SECURITY`, `ISSUE` |
| `description` | text | What changed, in plain language |
| `created_by_id` / `updated_by_id` / timestamps / `deleted_at` / `uuid` | | Standard audit columns |

## Model Relationships

```php
$release->apkMedia          // BelongsTo MediaModel (apk_media_id)
$release->otaMedia          // BelongsTo MediaModel (ota_media_id)
$release->changelogEntries  // HasMany PhoneReleaseChangelogEntriesModel, ordered by id
$release->creator    // BelongsTo UsersModel (created_by_id)
$release->updater    // BelongsTo UsersModel (updated_by_id)
```

**Scopes:**
- `->active()` — filters `is_active = true`
- `->latestVersion()` — orders by `version_code DESC`

## API Endpoints

### Public (No Authentication)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/mobile/ota/check` | Check if update is available. Params: `?version=1.0.0&version_code=100` |
| GET | `/api/mobile/apk/download/{version}` | Download APK file (supports Range/ETag) |
| GET | `/api/mobile/ota/download/{version}` | Download OTA bundle (supports Range/ETag) |
| GET | `/api/mobile/release/latest` | Public release info for the newest active release |
| GET | `/api/mobile/release/{version}` | Public release info for download page |

### Admin (Authenticated + Permissions)

| Method | Endpoint | Permission | Description |
|--------|----------|------------|-------------|
| GET | `/api/phone-releases/list` | PhoneReleases.list | Paginated list with filters |
| POST | `/api/phone-releases/create` | PhoneReleases.create | Create release (multipart) |
| GET | `/api/phone-releases/{uuid}/view` | PhoneReleases.view | Single release detail |
| POST | `/api/phone-releases/{uuid}/edit` | PhoneReleases.edit | Update release (multipart) |
| DELETE | `/api/phone-releases/{uuid}/delete` | PhoneReleases.delete | Hard delete + file removal |
| GET | `/api/phone-releases/{uuid}/history` | PhoneReleases.view | Activity audit log |

## Services

### PhoneReleasesCreateService

Creates a new release. Accepts multipart form data with:
- `version` (required, semver format `X.Y.Z`)
- `version_code` (required, integer)
- `changelog_entries` (required — JSON-encoded array of `{type, description}`, at least one entry;
  `type` ∈ NEW/IMPROVED/FIXED/SECURITY/ISSUE. JSON-encoded rather than a native array because this
  is a multipart request — see `PhoneReleasesCreateService::validateChangelogEntries()`'s docblock)
- `apk_file` (required, `.apk` file)
- `ota_file` (optional, `.zip` file — must contain `.env` and `vendor/`)

Files are uploaded via `MediaService::createFile()` which handles security validation, SHA256 hashing, and storage.

### PhoneReleasesEditService

Updates an existing release. All fields are editable including version and version_code (with uniqueness checks). Supports file re-upload — old media is deleted, new media created.

### PhoneReleasesDeleteService

Hard deletes the release record AND its associated media files via `MediaService::deleteFile()`.

### PhoneReleasesDownloadService

Delegates to `MediaDownloadService` which provides:
- Range request support (resumable downloads)
- ETag caching (304 Not Modified)
- Chunked streaming (8KB buffers)

Checks `is_active` per release and `phone_downloads_enabled` global setting.

### PhoneReleasesCheckUpdateService

Called by the phone app to check for updates. Prefers comparing the client-reported
`version_code` (Android's own authoritative upgrade signal) against the latest active release's
`version_code` when the client sends one; falls back to `version_compare()` on the `version`
string otherwise (older clients, or callers that never send `version_code`). See
`isNewer()`'s own docblock for the full rationale — this matters for a replace-in-place release,
where the version STRING deliberately stays the same but `version_code` still increases.

**Response when update available:**
```json
{
  "update_available": true,
  "current_version": "1.0.0",
  "latest_version": "1.2.0",
  "latest_version_code": 12,
  "changelog_entries": [{ "type": "FIXED", "description": "..." }],
  "apk": { "download_url": "...", "file_size": 12345, "sha256": "..." },
  "ota": { "download_url": "...", "file_size": 6789, "sha256": "..." }
}
```

### PhoneReleasesViewService / PhoneReleasesListService

Standard view/list services. Eager load `creator`, `updater`, `apkMedia`, `otaMedia`, `changelogEntries`.

List is filterable by: version, version_code, is_active, is_major_update.
Sortable by: version, version_code, file_size, is_active, created_at.

### PhoneReleasesActivityListService

Extends `BaseActivityListService` — provides audit history for any release.

## Global Kill Switch

The setting `phone_downloads_enabled` (boolean, in Settings > General) controls all public download endpoints:

- **Download service**: Returns 503 when disabled
- **Check update service**: Returns `downloads_disabled: true` with no update info
- **Public release info**: Returns `downloads_enabled: false` (frontend shows disabled state)

Toggle via: **Settings > General** (`phone_downloads_enabled`)

## File Structure

```
PhoneReleases/
├── PhoneReleasesController.php
├── PhoneReleasesModel.php
├── README.md
├── Routes/
│   └── api.php
├── Services/
│   ├── PhoneReleasesListService.php
│   ├── PhoneReleasesCreateService.php
│   ├── PhoneReleasesEditService.php
│   ├── PhoneReleasesDeleteService.php
│   ├── PhoneReleasesViewService.php
│   ├── PhoneReleasesDownloadService.php
│   ├── PhoneReleasesCheckUpdateService.php
│   └── PhoneReleasesActivityListService.php
└── Migrations/
    └── 2026_03_24_000000_create_phone_releases_table.php
```
