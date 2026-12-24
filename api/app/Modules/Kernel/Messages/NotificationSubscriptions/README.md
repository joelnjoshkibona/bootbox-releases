# NotificationSubscriptions

Lets a user or a role follow a notification action. When the action is sent with `NotificationDispatchService::dispatchToSubscribers()`, the followers are told.

---

## How It Works

```
NotificationAction (is_subscribable = true)
        │
        ▼
NotificationSubscription
  subscriber_type: 'user' | 'role'
  subscriber_id:   users.id or roles.id
  location_id:     a location, or null (= wherever the user works)
  channels:        e.g. ['email', 'inapp'] or null (= all channels)
  is_active:       true / false
```

A subscription links one action to one subscriber. `(notification_action_id, subscriber_type, subscriber_id)` is unique at the database, so a deleted (soft-deleted) subscription still blocks a new one for the same action and subscriber.

The module has no screen in `web/src`; it is used through the API.

---

## Subscriber Types

| Type   | Model                                                   | Notes                                                     |
|--------|---------------------------------------------------------|-----------------------------------------------------------|
| `user` | `App\Modules\Kernel\Users\Users\UsersModel`             | One user                                                  |
| `role` | `App\Modules\Kernel\Access\Roles\RolesModel`            | Users who hold the role (main or custom role) at a location |

The morphMap is registered in `NotificationSubscriptionsModel::boot()`.

### Adding a New Subscriber Type

1. Add it to `SUBSCRIBER_TYPES` in `NotificationSubscriptionsModel` and to the `morphMap` in `boot()`.
2. In `NotificationSubscriptionsCreateService::process()`, add the existence check for the new type.
3. In `NotificationDispatchService::dispatchToSubscribers()`, add the type to the `match` that turns a subscription into user ids. Without this the new type is stored and never told (the `default` branch returns no users).

---

## Channels

`channels` is a JSON array, or null for all channels. Create accepts the keys in `NotificationChannels::keys()`: `email`, `sms`, `push`, `inapp`, plus any channel a product registers. Edit accepts only `email`, `sms`, `inapp` and `push`.

When a user is reached through several subscriptions, a null (all channels) wins; otherwise the channels are joined.

---

## The `is_subscribable` Flag

A subscription can be created only for an action whose `is_subscribable` is true; otherwise create fails with a 422. The flag defaults to false and is set when the action is created or edited (`NotificationActions`).

---

## Dispatch

`dispatchToSubscribers($actionKey, $data)` (in `Notifications/Services/NotificationDispatchService.php`):

1. Returns nothing when the action does not exist or is inactive.
2. Takes the action's active subscriptions whose `location_id` is null or one of the current organization's locations.
3. Expands a role subscription to the users who hold the role at those locations.
4. Keeps users who work at one of those locations and are active.
5. Sends each user once, on the joined channels.

---

## API Endpoints

| Method | Endpoint                                                | Permission                          |
|--------|---------------------------------------------------------|-------------------------------------|
| GET    | `/api/notification-subscriptions/list`                  | `NotificationSubscriptions.list`    |
| POST   | `/api/notification-subscriptions/bulk-action`           | `NotificationSubscriptions.bulkAction` |
| POST   | `/api/notification-subscriptions/create`                | `NotificationSubscriptions.create`  |
| GET    | `/api/notification-subscriptions/{uuid}/view`           | `NotificationSubscriptions.view`    |
| PUT    | `/api/notification-subscriptions/{uuid}/edit`           | `NotificationSubscriptions.edit`    |
| DELETE | `/api/notification-subscriptions/{uuid}/delete`         | `NotificationSubscriptions.delete`  |
| GET    | `/api/notification-subscriptions/{uuid}/delete/check`   | `NotificationSubscriptions.delete`  |
| GET    | `/api/notification-subscriptions/{uuid}/activity`       | sign-in only                        |

### Create payload

```json
{
    "notification_action_id": 3,
    "subscriber_type": "user",
    "subscriber_id": 12,
    "location_id": null,
    "channels": ["email", "inapp"],
    "is_active": true
}
```

`location_id` must be a location in the organization that the acting user can reach. `is_active` defaults to true.

### Edit payload (only `channels` and `is_active` are editable)

```json
{
    "channels": ["email"],
    "is_active": true
}
```

---

## Database Schema

```
notification_subscriptions
├── id
├── notification_action_id    unsigned bigint (validated against notification_actions.id)
├── subscriber_type           'user' | 'role'
├── subscriber_id             users.id or roles.id
├── location_id               nullable, a location id
├── channels                  JSON array or null
├── is_active                 boolean, default true
├── created_by_id
├── updated_by_id             nullable
├── created_at / updated_at
├── deleted_at
└── uuid

UNIQUE (notification_action_id, subscriber_type, subscriber_id)
```

The columns are not database foreign keys. The model is location-bearing: lists and fetches are limited to the locations the acting user may reach.

---

## File Structure

```
NotificationSubscriptions/
├── README.md
├── NotificationSubscriptionsModel.php
├── NotificationSubscriptionsController.php
├── NotificationSubscriptionsFactory.php
├── module.json
├── Routes/api.php
├── Migrations/
├── Seeders/
│   ├── NotificationSubscriptionsSeeder.php
│   └── NotificationSubscriptionsSeederData.json
├── Services/    (List, Create, Edit, View, Delete, DeleteCheck, ActivityList)
└── Tests/
```
