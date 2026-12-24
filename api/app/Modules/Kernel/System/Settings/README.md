# Settings Module

Typed application settings, one row per setting in the `settings` table. Each row has a group, a type, validation rules and an optional environment fallback. An organization changes a value by saving it; the save makes the organization's own copy of the row and leaves the app-wide row as it was.

## Architecture

- **Rows**: `settings` columns are `key`, `group`, `label`, `value`, `type`, `options`, `default_value`, `validation_rules`, `description`, `is_public`, `is_readonly`, `is_env_backed`, `env_key`, `sort_order`, `organization_id` (NULL for an app-wide row). `key` is unique per organization.
- **Groups**: the `group` column (the seed data uses general, mail, storage, security, branding). Labels and icons for these five are in `Services/SettingsGroupService.php` (`$groupMeta`); any other group is returned with its capitalized name and the `Settings` icon.
- **Initial data**: `Seeders/SettingsSeederData.json`, a `{ "data": [ ... ] }` object.
- **Frontend**: the settings page (`web/src/modules/settings/pages/SettingsPage.vue`) does not read the group endpoints. Its General, Notifications and Security tabs are fixed and use `/organization/settings`. A module adds its own tab with `settingsTabs` in `defineModule`, and that tab reads and saves its group with `GET` and `PUT /settings/group/{group}` (see `docs/guide/new-module.md`).

## How to Add a New Setting

1. Add an entry to `data` in `Seeders/SettingsSeederData.json`:

```json
{
    "key": "my_new_setting",
    "group": "general",
    "label": "My New Setting",
    "value": null,
    "type": "string",
    "options": null,
    "default_value": "default",
    "validation_rules": "nullable|string|max:255",
    "description": "Description shown in the UI.",
    "is_public": false,
    "is_readonly": false,
    "is_env_backed": false,
    "env_key": null,
    "sort_order": 10
}
```

2. Run the seeder:

```bash
php artisan db:seed --class="App\Modules\Kernel\System\Settings\Seeders\SettingsSeeder"
```

The seeder skips keys that already exist and inserts only new ones. It also registers the `Settings.*` permissions.

3. Read it in code with `SettingsModel::getSetting('my_new_setting', $default)`. A setting nothing reads does nothing.

A setting can also be created through `POST /api/settings/create` (permission `Settings.create`, held by the Developer role). It checks the key (lowercase snake_case, unique in the organization), the type, that `select` has options, and that `validation_rules` is a valid rule string.

## Types

`SettingsCreateService::VALID_TYPES`: `string`, `integer`, `float`, `boolean`, `select`, `color`, `password`, `email`, `url`, `textarea`, `json`, `code`, `wysiwyg`. `SettingsModel::castValue()` casts `integer`, `float`, `boolean` and `json` (and `array`); every other type returns a string.

For `select`, `options` is an array of label and value pairs:

```json
"options": [
    { "label": "Option A", "value": "a" },
    { "label": "Option B", "value": "b" }
]
```

The `language` setting is special: its options and its `in:` rule come from the product's languages.

## Value Resolution Order

`SettingsModel::getSetting($key, $default)`:

1. The stored value (the organization's own row, else the app-wide row)
2. If `is_env_backed`: the config value mapped in `SettingsModel::ENV_CONFIG_MAP`, or `env()` for an unmapped key. Add a config key and a map entry for any new env-backed setting, because `env()` returns null once config is cached.
3. `default_value`
4. The caller's default

## Key Behaviors

- **Caching**: settings are cached per organization under a versioned key; every write calls `SettingsModel::bustCache()`, which invalidates all organizations' copies.
- **No delete**: the table has soft deletes, but there is no delete route.
- **Public settings**: `is_public: true` settings are served without sign-in by `GET /api/settings/public`. A `password` setting is never included.
- **Read-only settings**: `is_readonly: true` rows are skipped by a group save and refused (422) by a single edit.
- **Password settings**: write-only. Responses and activity logs carry `has_value`, never the value. A blank value in a group save leaves it unchanged; clear one with `PUT /settings/{uuid}/edit`.
- **Group save**: each value is checked against its row's `validation_rules`; failures come back by key, and nothing is saved when any fail.

## API Endpoints

| Method | Endpoint                         | Auth | Permission        | Description                  |
|--------|----------------------------------|------|-------------------|------------------------------|
| GET    | `/api/settings/public`           | No   | none              | Public settings (key/value)  |
| GET    | `/api/settings/groups`           | Yes  | `Settings.list`   | All groups with settings     |
| GET    | `/api/settings/group/{group}`    | Yes  | `Settings.list`   | One group                    |
| PUT    | `/api/settings/group/{group}`    | Yes  | `Settings.edit`   | Bulk save a group            |
| GET    | `/api/settings/list`             | Yes  | `Settings.list`   | Paginated list               |
| POST   | `/api/settings/create`           | Yes  | `Settings.create` | Create a setting's row       |
| GET    | `/api/settings/{uuid}/view`      | Yes  | `Settings.view`   | One setting                  |
| PUT    | `/api/settings/{uuid}/edit`      | Yes  | `Settings.edit`   | Update one setting's value   |
| GET    | `/api/settings/{uuid}/activity`  | Yes  | `Settings.view`   | Activity history             |

## File Structure

```
Settings/
├── SettingsModel.php
├── SettingsController.php
├── module.json
├── Routes/api.php
├── Services/
│   ├── SettingsGroupService.php
│   ├── SettingsListService.php
│   ├── SettingsViewService.php
│   ├── SettingsCreateService.php
│   ├── SettingsEditService.php
│   └── SettingsActivityListService.php
├── Migrations/
├── Seeders/
│   ├── SettingsSeeder.php
│   └── SettingsSeederData.json
├── Help/en/
└── Tests/SettingsSecretExposureTest.php
```
