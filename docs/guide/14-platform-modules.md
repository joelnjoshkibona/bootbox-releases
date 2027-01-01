# 14 · The platform's modules

Bootbox's platform modules do what every product needs, so read this chapter before you build something: the platform may already do it. Each module says what it gives a product's users and its developer, its screens, its data, and **how a product uses it**. The Kernel modules are always on; a Core module can be switched off for a product (chapter 6).

A product never edits a platform module. It uses one in four ways (chapter 2 explains each):

- **A declaration** in its own module's `module.json`: `menu`, `search`, `references`, `import`, `reports`, `calendar`, `actions`, `workflows`, `sync`, `schedule` and the others named below. The platform reads them; nothing central is edited.
- **An event** to listen to from its own provider, such as `OrganizationCreated`.
- **A service** to call from the container (`app(MediaService::class)->createFile(...)`), or a contract to bind to its own class.
- **A permission** to check on its routes (`permission:Tasks.list`), seeded by its own module.

<a id="access"></a>

## Access

Who a user is and what they may do.

### Auth
`Kernel/Access/Auth` · always on

Auth is how a user proves who they are and keeps an account safe. It gives a product sign-in with a password and a one-time code, forgot-password, sign-in with Google, two-step sign-in with an authenticator app, trusted devices, a sign-in alert email, and the user's own profile (name, language, password, email, phone, username). It also holds the one place that decides what a user may do, so a product never writes its own permission check.

- **Screens:** web (outside an organization): `/login`, `/login/2fa`, `/login/forgot`, `/login/:method` (back from Google), `/accept-invitation`, `/sign-in-alert`, `/new-password` (the emailed link to set a new password), `/app` (phone app download), `/orgs` (organization picker), `/:org/two-step` (the authenticator app setup an organization that requires it shows first); inside an organization: `/:org/profile`. Phone: sign in, two-step, forgot password, sign-in method, organization picker, session ended; and the Profile screen (phone module `profile`).
- **Its data:** `personal_access_tokens` (sessions), `otps` (user_id, code, type login/reset_password/invitation, channel email/phone, expires_at, used_at), `password_reset_tokens`, `force_password_resets` (token_hash, expires_at, consumed_at), `user_trusted_devices` (user_id, token_hash, device_name, ip, expires_at), `sign_in_alerts` (user_id, ip, place, device_name, signed_in_at, action). The user's own two-step and language columns are on `users` (Users module).
- **A product uses it by:** protecting a route with `->middleware(['auth:sanctum', 'permission:Tasks.list'])` (`PermissionMiddleware`; `permission:A|B` passes with either); asking `EffectivePermissionService` (`app(EffectivePermissionService::class)`) what a user may do at a location, never reading roles itself; marking a route open to API keys with `->middleware('apikey')` (`OpenToApiKeysMiddleware`); adding a sign-in method by implementing `SignInMethod` (`key`, `enabled`, `label`, `redirect`, `resolve`) and tagging the class with `SignInMethods::TAG` (`sign-in-methods`) in a provider of its own module (Google is done this way in `SignInMethodsProvider`); validating granted and denied permission names with `PermissionNameRules`. Two contracts let a feature plug in: `DelegatedRights` (acting as someone else; default `NoDelegatedRights`) and `PreviewedAccess` (previewing a role; default `NoPreviewedAccess`). A product does not bind these itself; the Core modules ActingAs and ViewAs do.

### Permissions
`Kernel/Access/Permissions` · always on

A permission is one named right, written `Module.action` (for example `Tasks.list`). The list exists so an administrator can see every right the platform and the product have, which roles hold each one, and who has it. Permissions are created by seeders only, never by hand and never deleted, because removing one that roles hold would silently take access away.

- **Screens:** web `/<org>/permissions` (`PermissionsPage`, Users and access > Permissions): every permission in words with its name and module, how many roles grant it and how many users hold it (`roles_count`, `users_count` on each row of `GET /permissions/list`); opening one lists the roles that grant it and the users who hold it (`/{uuid}/roles`, `/{uuid}/user-locations`). Permissions are granted through roles, never on this page. Phone: none.
- **Its data:** `permissions`: name (unique, `Module.action`), title, module, description.
- **A product uses it by:** getting its permissions for free: every module's seeder calls `Helpers::saveModuleCRUDPermissions('<Module>')`, which creates `list`, `create`, `view`, `edit`, `delete` and `bulkAction`; a module that declares an `import` block in module.json also gets `<Module>.import`, and its declared actions are seeded too. Then checking them with `permission:<Module>.<action>` on routes, and giving them to the Editor, Viewer and its own main roles through `role_defaults` in module.json (Owner and Admin hold all). A module that is an administrator-only tool says `"platform_only": true` in module.json: its permissions are then held only by the developer role.

### Roles
`Kernel/Access/Roles` · always on

A role is a named set of permissions. Every user of an organization holds one main role (Owner, Admin, Editor or Viewer) and may also be given extra roles. This module is where an organization's administrator sees, creates, copies and edits roles, and sees who holds each. A product keeps these four roles and adds its own main roles by declaring them, so it never builds its own roles screen.

- **Screens:** web: `/:org/roles` (the list) and `/:org/roles/:uuid` (details with tabs overview, permissions, menus, users, history; it also opens in a record dialog from any link); a "new role" form `roles.create`; a preview of what a role sees (View as, when on). Phone: none.
- **Its data:** `roles`: name, description, role_type (system or custom), status_id, permissions (JSON list of names), organization_id (empty for the shared main roles; an organization gets its own copy of a main role when it edits one).
- **A product uses it by:** in module.json, `main_roles` (a key, `name`, `description`, `base` of `viewer`, `editor` or `none`, and extra `permissions`) to add a main role, declared once by one module; and `role_defaults` (a main role key to a list of permission names) to say what Editor, Viewer and its own main roles get of the module's permissions. `role_choices` to leave Editor or Viewer out of the pickers and choose the role an invitation starts with (`hide`, `invite`). `GET /roles/main` lists every main role for pickers, with `offered` and `invite`. Asking `MainRoles::roles()` and `RolesModel::OWNER|ADMIN|EDITOR|VIEWER` for keys; the validation rules `AssignableRole`, `CustomRoleId` and `PlatformOnlyPermission`. A repeated key or name, a platform key, or a `role_defaults` key no module declares stops the app at start.

### API keys
`Core/Access/ApiKeys` · switch: MODULE_API_KEYS (on by default)

A user can make a key for another program, so the program can call the API as that user without a password. A key is limited to the permissions the user holds on routes that a module has opened to keys, has its own limit of requests a minute (default 60, up to 600), may expire, and shows its secret once, when it is made. Every call it makes is recorded with its status for 30 days. For a developer, a route is closed to keys until it is opened on purpose.

- **Screens:** web `/:org/api-keys` (`ApiKeysPage`, `NewKeyDialog`; opened from the avatar menu); phone: none.
- **Its data:** `api_keys`: `organization_id`, `user_id`, `token_id` (a Sanctum token named `apikey:<name>`), `name`, `prefix`, `rate_limit`; the expiry is on the token. `api_key_uses` (on the logs connection): `api_key_id`, `method`, `path`, `status`, `ip`, `created_at`.
- **A product uses it by:** adding the `apikey` middleware beside its permission on a route, as in `Route::middleware(['auth:sanctum', 'apikey', 'permission:Tasks.list'])`; a module action can declare `"apikey": true` in its `actions` entry. The permission then becomes a scope a user may give a key. Permissions: `ApiKeys.list`, `ApiKeys.create`, `ApiKeys.delete`, `ApiKeys.manageAll` (see and revoke every key in the organization). The program's first call can be `GET /api/api-keys/me`. The `api-keys:prune` command runs daily. The `ApiKeys.*` permissions are never passed on by acting as.

### View as
`Core/Access/ViewAs` · switch: MODULE_VIEW_AS (on by default)

An admin can see the app as another user of the organization, or as a role (a main role, optionally with a custom role, at a location), to check what that user or role can see or do. The session is read-only: every write is refused, and the session is bound to the admin's token, so leaving it or signing out always works. It is audited: who started it, whom they viewed, from which IP. A user cannot view as themselves or as the developer.

- **Screens:** web: `ViewAsDialog`, started from the Users page, plus the role preview on the Roles page, and a banner (`ViewAsBanner`) in the app shell; phone: no screen of its own found, but its sign-in state carries the current view-as (`viewAs` in the auth store).
- **Its data:** `impersonation_sessions`: `organization_id`, `admin_user_id`, `token_id`, `mode` (user, role), `viewed_user_id`, `viewed_main_role`, `viewed_role_id`, `location_id`, `reason`, `ip`, `started_at`, `ended_at`.
- **A product uses it by:** nothing to declare: `ViewAsMiddleware` runs on every API request, and in user mode the rest of the code just sees the viewed user. To react to it, read `ViewAsContext::instance()` (`active()`, `isUser()`, `isRole()`, `viewedUser()`); in role mode the gate asks `ViewAsContext` through `PreviewedAccess`. Permission: `Users.impersonate` for `start`, `preview`, `users` and `options`; `current` and `exit` are open to any signed-in admin. Routes: `/api/view-as/*`.

<a id="users"></a>

## Organizations and users

Who belongs where.

### Organizations
`Kernel/Organizations/Organizations` · always on

An organization is the unit that owns data: one company, shop or team, with its own users, roles, locations and settings, kept apart from every other organization. In the code an organization is a root location (a `locations` row with no parent), so this module has no table of its own. It picks the current organization for every request, narrows every query to it, lets a user choose or start an organization, and holds the organization's name, address, accent color and settings.

- **Screens:** web: the organization picker `/orgs` and "new organization" form (in the Auth web module), and the organization's Settings page `/:org/settings` (name, address, accent, settings; web module `settings`). Phone: the organization picker `/orgs` (Auth) and Settings (`/:org/settings`, needs `Settings.list`).
- **Its data:** no table of its own. It adds `organization_id` to `locations`, `location_types`, `roles`, `request_types`, `requests`, `approval_delegations` and `settings`, and `slug` to `locations`. The user's last organization is on `users` (`last_organization_id`, `open_last_organization`).
- **A product uses it by:** putting `use BelongsToOrganization;` on every model that belongs to one organization (the `OrganizationScope` then narrows queries and fills `organization_id` on create; set `$sharesNullOrganizationRows = true` for shared rows); using the rules `exists_in_org` and `unique_in_org` instead of `exists` and `unique` on such tables; reading the current one with `CurrentOrganization::instance()->get()` or `->id()`, and running work for another with `->run($organization, fn)` (queue jobs, seeders) or `->outside(fn)`; listening to the event `OrganizationCreated` (carries the new organization as `$organization`, fired inside the creating transaction) from a provider in its own module to give each new organization a starting set of records (Approvals does this for its workflows); reading and writing an organization's own setting with `OrganizationSettings`. Clients send the `X-Organization` header (the slug); the `ResolveOrganizationMiddleware` answers 404 for an unknown slug and 403 for a user outside it.

### Users
`Kernel/Users/Users` · always on

Users are the accounts. This module gives the list, the invite form, the user's page, import from a file, and the actions an administrator needs: change a main role, give or take one permission, deactivate or reactivate (as bulk actions), force a password reset, resend an invitation. A user belongs to an organization through the locations they are assigned to (see UserLocations), so one account can work in several organizations.

- **Screens:** web: `/:org/users` (list, invite dialog) and `/:org/users/:uuid` (tabs overview, locations, history; also opens in a record dialog and as a preview panel from any user link). Phone: `/:org/users` (needs `Users.list`; the invite sheet) and `/:org/users/:uuid` (`UserPage`: the record top, the main role sheet, sign-in, locations and recent activity with `Users.view`, Resend invitation, Send a reset link above Remove from the organization at the foot). A user's page has **Send a reset link** under More, right before Remove and not red (`Users.forceResetPassword`, `POST /users/{uuid}/force-reset-password`): the user is signed out everywhere and waits for a new password, emailed a link that works once for 7 days (see [Access](5-access.md)). It is never offered on yourself, and is shown disabled with why on a user whose main role is above yours (the order is `UsersInOrganization::rank()`), one who has not joined yet and one with no email (`UsersResetLink`, which the service asks too: 422 with the reason). Each row of `GET /users/list` carries `reset_link` (`can`, `reason`) and, while the user waits, `reset_link_sent_at` and `reset_link_expires_at`: the page then says Waiting for a new password and offers Send the link again, and Users shows it beside the name (on the phone, the row's second line). It can wait for approval (the operation `Users.forceResetPassword`); the approval sends the link, or says on the request why it could not. **Remove from the organization** is also under More (`Users.manageRoles`, `POST /users/{uuid}/remove-from-organization`): their access here ends at every location, their account stays; only an Owner removes another Owner, never the only one.
- **Its data:** `users`: name, username, email, phone, password, status_id, last_logged_in_at, language, theme_preference, two_factor_* columns, last_organization_id, open_last_organization. Soft deleted, with uuid.
- **A product uses it by:** in module.json, `references` (`location_id` points at Locations) and `import` (the `fields`, `match` of email and phone) are used by Users itself; a product reads `UsersModel` and its `userLocations`, `primaryLocation` and `deviceTokens` relations; `UsersInOrganization` for the main role in the current organization; adds a short note beside a user in the list (for example "On leave until 5 Dec") with `UsersFlags::register(fn (array $userIds) => [userId => 'text'])` from a provider of its own module; chooses how new users join through the `Invitations` contract (default `NoInvitations`: no message is sent and the user is active at once; the Core module UserInvitations, switch `invitations`, binds the real one). Permissions to check: `Users.list`, `view`, `create`, `edit`, `delete`, `bulkAction`, `manageRoles`, `managePermissions`, `forceResetPassword`, `resendInvitation`.
- **Whom an administrator may change:** a service that finds a user by the address's uuid starts from `UsersInOrganization::reachable()`, never from `UsersModel::query()`: the users of the current organization inside the administrator's locations, so any other is not found. `SignInDetailsGuard` refuses a new password, sign-in ID or status for a user whose main role is above theirs or who is in another organization too, because the account is one for all of them. A form that carries a main role calls `ChangeMainRole::refuseElsewhere()` or `refusalForNew()`, which keep the Owner's rules. A product's own service that changes a user uses the same three.

### UserLocations
`Kernel/Users/UserLocations` · always on

A user location is one assignment of a user to a location: it is what puts a user in an organization, and where their roles and extra rights are kept. It decides what a user may do and see: a right given at a location applies to that location and everything under it, and a denied right wins over a given one. Administrators work with it through the user's page and the locations pages, not a screen of its own.

- **Screens:** none of its own. It is used from the Users page (locations tab) and the Locations pages; the routes are `/user-locations/*` and the user's `manage-locations`.
- **Its data:** `user_locations`: user_id, location_id, role_id (the main role, on the primary row), is_primary, roles (extra role ids, JSON), granted_permissions and denied_permissions (JSON lists of names), last_entered_at. One row per user and location: adding a user again where they were removed takes the removed row's place, without its rights.
- **A product uses it by:** assigning users to its own locations through the Users module's `manage-locations` route or `UserLocationsModel`; never reading these columns to decide access: ask `EffectivePermissionService` (Auth). Permissions to check: `UserLocations.list`, `view`, `create`, `edit`, `delete`, `bulkAction`; changing roles and rights needs `Users.manageRoles` and `Users.managePermissions`. A model with a `location_id` gets its organization filled in by `BelongsToOrganization`.

### UserDeviceTokens
`Kernel/Users/UserDeviceTokens` · always on

A device token is how the platform reaches a user's phone with a push message. The phone app registers its token after sign-in and removes it on sign-out; the notification sender then uses the active tokens and turns off a token the provider reports as dead. A product never handles tokens: it sends a notification and the platform delivers.

- **Screens:** none (used by other modules). The phone app registers and removes its token (`phone/ui/src/app/backend/index.ts`); no web screen registers one.
- **Its data:** `user_device_tokens`: user_id, platform (`android`, `ios` or `web`), token (native) or endpoint, p256dh and auth_key (web push), device_name, is_active, last_used_at. Soft deleted.
- **A product uses it by:** calling no code of its own: `POST /device-tokens/register` (`token` and `platform` `android` or `ios`, or `endpoint`, `p256dh`, `auth` for `web`) and `DELETE /device-tokens/remove` need only a signed-in user, no permission. Delivery is in the Notifications module (`SendNotificationJob`, `FcmSender`), which reads `$user->deviceTokens()`.

### User invitations
`Core/Users/UserInvitations` · switch: MODULE_INVITATIONS

When a user is added to an organization, this module sends them an invitation by email or SMS with a link; they verify a one-time code and set a password (or sign in with Google, which proves the email) and become active. Without it, a new user is active at once and sets a password with Forgot password.

- **Screens:** web `accept-invitation` (`AcceptInvitationPage.vue`, public, in the auth module). The invite action is in the Users page (`InviteUserDialog.vue`). Phone: none.
- **Its data:** `user_invitations`: `id` (uuid), `user_id`, `organization_id`, `token_hash`, `ticket_hash`, `ticket_expires_at`, `expires_at`, `consumed_at`.
- **A product uses it by:** nothing to declare. The module binds `App\Modules\Kernel\Users\Users\Contracts\Invitations` to `UserInvitationsSender` (with it off, Users uses `NoInvitations`). Users asks the contract to `send($userId)` when it adds, creates or re-invites a user, and sign-in methods call `acceptOnSignIn`. Public routes (throttled 30 a minute): `/api/invitations/lookup|verify|otp|resend-otp|set-password`.

<a id="places"></a>

## Places

The location tree that decides which records a user reaches.

### Locations
`Kernel/Places/Locations` · always on

Locations is the tree that decides who sees what. An organization is the top of its tree, and a user assigned at a location reaches that location's records and every location below it, never a sibling's or a parent's. A location has a name, code, type, parent, status, address, contact, coordinates, opening hours, directions and a photo, and its Users tab shows who is assigned there and with which roles.

- **Screens:** web `/<org>/locations` (`LocationsIndex`) and `/<org>/locations/:uuid` (`LocationShow`/`LocationPage`, tabs Overview, Details, Users, History), plus the new-location dialog (`NewLocationDialog`, opened with `openForm('locations.create', { lock: { parent_id } })`) and the assign dialog/sheet. Phone: none of its own (the user sheet shows the primary location).
- **Its data:** `locations`: `name`, `code` (both unique), `location_type_id`, `parent_id`, `status_id`, `organization_id`, `address`, `district`, `region`, `country_id`, `phone`, `email`, `latitude`, `longitude`, `opening_hours`, `directions`, `photo_media_id`.
- **A product uses it by:** (1) A `location_id` on its table and `protected static bool $locationBearing = true;` on the model: lists and fetches are then limited to the user's locations and below (`"location_bearing": false` in `module.json` when `location_id` only records where something happened). (2) The validation rule `App\Platform\Rules\AccessibleLocation` for a location the user must reach. (3) `"form_context": { "parent_id": "Locations" }` so its create form can be opened with a location fixed. (4) `"refers_to": { "Locations": { "requests": "location_id" } }` so a location's delete check counts its rows. (5) `"record_fields": { "Locations": "<RecordFields class>" }` to add fields to a location (Wards does). (6) Reading reach with `LocationsAccess::visibleIds()` / `canReach()` and `LocationContextService`. (7) The route middleware `WithinReach` on any route that names a location. Permissions `Locations.list`, `.view`, `.create`, `.edit`, `.delete`, `.bulkAction`; assigning users to a location needs `Users.manageRoles`. Its own `module.json` has `search` (key `locations`), a `menu` link in Places, `form_context` and `media_references` (`photo_media_id`).

### Location types
`Kernel/Places/LocationTypes` · always on

A location type names what kind of place a location is (organization, company, zone, warehouse, cluster, shop, branch), each with a color. A product that has its own kinds of place adds types instead of changing code. The platform's own types are shared by every organization; an organization's own are private to it.

- **Screens:** none in web or phone; the Locations screens pick a type from `GET /location-types/list` (`locationTypeOptions()`).
- **Its data:** `location_types`: `name` (unique), `code` (unique), `color`, `organization_id` (null for the platform's shared types).
- **A product uses it by:** a `location_type_id` on a location, chosen from this list; add its own types by seeding rows (code such as `FARM`). Organization creation looks up the type with code `ORG`, so keep that one. Permissions `LocationTypes.list`, `.view`, `.create`, `.edit`, `.delete`, `.bulkAction`.

### Location closures
`Kernel/Places/LocationClosures` · always on

Location closures is a table the platform keeps by itself so "this location and everything below it" is one fast query, however deep the tree. Nobody edits it. It is the reason a user assigned at a location reaches all locations under it.

- **Screens:** none (used by other modules).
- **Its data:** `location_closures`: `ancestor_id`, `descendant_id`, `depth` (0 = the location itself, 1 = its child, and so on); primary key is the pair.
- **A product uses it by:** never writing to it: `LocationsModel` rebuilds it when a location is created, moved or deleted. A product reads the tree through `LocationsModel::ancestors()` and `descendants()`, `LocationContextService::getUserAccessibleLocations($user)`, or `LocationsAccess::visibleIds()`. It has no routes, permissions or `module.json` key.

### Countries
`Kernel/Places/Countries` · always on

Countries is the reference list of countries (ISO codes, name, phone code) that a location's address can point to. It is the same for every organization and is seeded with the standard list; a developer or administrator may add, edit or remove one.

- **Screens:** none, and no menu link (reference data has no page of its own); the API is complete. Countries are chosen in the Locations forms.
- **Its data:** `countries`: `iso` (unique), `name` (unique), `nicename`, `iso3`, `numcode`, `phonecode`.
- **A product uses it by:** a `country_id` column on its table (Locations does this) and the country picker through the module-select list, `GET /countries/list`. Permissions `Countries.list`, `.view`, `.create`, `.edit`, `.delete`, `.bulkAction`, and `Countries.updateCountryCodes` for `POST /countries/{uuid}/update-codes`. Delete is checked first (`/countries/{uuid}/delete/check`). `module.json` has a `menu` entry only.

### Wards
`Core/Places/Wards` · switch: MODULE_WARDS (off by default; a product sets `MODULE_WARDS=true`)

A list of one country's wards (Tanzania) with their district and region. When it is on, a location gets a Ward field, and choosing a ward fills in the location's region and district. A product for another country leaves it off or replaces the data.

- **Screens:** web: a Ward field on the Locations form and page (`LocationWardField.vue`); no list page of its own. Phone: none.
- **Its data:** `wards`: `name`, `code`, `district`, `district_id`, `district_code`, `region`, `region_id`, `region_code`; plus `locations.ward_id` (added by this module). Seeded from `WardsSeederData.json`.
- **A product uses it by:** setting `MODULE_WARDS=true` in `api/.env`. The module declares itself: `"select": "WardsSelect"` (the picker labels a ward "Region-District-Ward") and `"record_fields": { "Locations": "...\\WardsLocationFields" }` (the rules, view and region/district fill-in for the Locations form), and on the web `extraFields` in its `module.ts`. A product module that wants a ward on its own records can follow the same two declarations. Permissions: `Wards.list|view|create|edit|delete|bulkAction`.

<a id="content"></a>

## Content

The words, files, menu and fixed states every screen shares.

### Help
`Kernel/Content/Help` · always on

The Help module serves the user guide to every signed-in user: a Help page of articles, and a "How do I…" button on each screen that lists the articles written for that screen. The articles are Markdown files, built into one `help.json` (title, module, screens, summary, text, marked pictures), so a product's guide is written next to its code and ships with it. An article of a module that is switched off is left out, and so are the links to it.

- **Screens:** web `/<org>/help` (`HelpPage`) and `/<org>/help/:id` (`HelpArticlePage`); the "How do I…" button is in the web shell (`components/app/help`). Phone: none.
- **Its data:** no table. Reads `api/resources/help/help.json` and `api/resources/help/shots/` (the module's `Config/help.php`, `HELP_FILE`, `HELP_SHOTS`). Each article has `id`, `title`, `module`, `screens`, `who`, `related`, `order`, `lang`.
- **A product uses it by:** writing an article as `Help/<lang>/<id>.md` inside its own module folder (front matter `module:` is the module's folder name; `screens:` lists the routes whose "How do I…" button shows it), or in `docs/help/articles/<lang>/` when it serves no single module; then running `node tools/help/build.js` to rebuild `help.json`. No `module.json` key. Routes are `GET /api/help`, `/api/help/{id}` and `/api/help/shots/{file}`, with no permission beyond signing in. A language with no articles falls back to English.

### Media
`Kernel/Content/Media` · always on

Media is the organization's file library: one place that stores uploaded files (images, PDFs, sheets, documents), shows, downloads and deletes them, and remembers who uploaded each one. A product never saves files itself. A record keeps only a link to a Media file, and Media refuses to delete a file that a record still uses. Files are private to the organization and are written to the organization's Default disk setting, else `MEDIA_DISK`, else `local`.

- **Screens:** web `/<org>/media` (`MediaPage`, with `MediaUploadDialog` and `MediaPreviewDialog`); the web `FilePicker` and `MediaLibraryDialog` components let any form attach or pick a file. Phone: no screen of its own; its data layer uploads through `POST /media/attach` and shows files through `GET /media/{uuid}/view`.
- **Its data:** `media`: `uuid`, `organization_id`, `original_name`, `extension`, `mime_type`, `size`, `file_path`, `disk`, `sha256`, `created_by_id`, soft deletes.
- **A product uses it by:** (1) a column named `<name>_media_id` on its table, with `use HasMediaColumns` and `public const MEDIA = ['photo' => 'image']` on the model, so the API sends and accepts the file's uuid as `photo`; validate it with `exists_in_org:media,uuid`. (2) Declaring the column in its `module.json` as `"media_references": { "tasks": ["cover_media_id"] }`, so a used file cannot be deleted (the endpoint, `MediaDeleteService`, `MediaService::deleteFile()` and the trash's force delete all refuse). (3) Calling `app(MediaService::class)->createFile($uploadedFile)`, `deleteFile($mediaId, $releasing)` (name the row letting go of the file, as `[['tasks', $task->id]]`), `deleteFileByUuid()`, `getFileInfo()`. (4) Permissions `Media.list`, `Media.create`, `Media.delete`, `Media.bulkAction`, `Media.view`; any signed-in user may upload to a form with `POST /media/attach`, and the uploader may open their own file. Unattached uploads are cleaned after 24 hours. The module ships a `FilesReport` (declared in its `reports` key).

### Menus
`Kernel/Content/Menus` · always on

Menus holds the sidebar as rows in a table (two levels, with an order), so an administrator can rename, hide, reorder and regroup links without a deployment. Each leaf link needs one permission, and a user sees only the links they hold; a parent shows when any of its links does. A fresh install is seeded from the platform's sections plus every module's `menu` entries, after which the rows belong to Menu Management.

- **Screens:** web `/<org>/menus` (`MenusPage`, `MenuConfigDialog`), titled "Menu Management" under Configuration. The sidebar itself reads `GET /menus/mine`. Phone: none (its drawer is built from the phone modules' own links, not from the server).
- **Its data:** `menus`: `parent_id`, `title`, `url`, `icon`, `permission` (JSON list), `module_route` (the key a seed finds its row by), `position`, `is_active`, `group_label`, `display_mode` (dropdown, panel, section), `animation`. It is not scoped to an organization.
- **A product uses it by:** declaring in its module's `module.json` `"menu": [{ "title", "url", "icon", "section", "position", "permission"? }]` (the permission defaults to `<Key>.list`; `section` is `access`, `places`, `approvals`, `system`, `configuration`, a product section, or `null` for the top level) and, once for a group of its modules, `"menu_sections": [{ "key", "title", "icon", "display_mode", "position" }]`. Its menu title in the user's language goes in the API's `lang/product/{en,sw}.json`, English first, `"messages": {"menus.Clients": "…"}` (chapter 4; English is needed, Swahili is optional). Seeds find rows by `module_route`, never by id, so a database that exists gets only the new rows. `php artisan menus:sync` re-applies `MenusSeederData.json` to existing rows. Permissions `Menus.list`, `.view`, `.create`, `.edit`, `.delete`; `Menus.edit` also reorders. Menu Management refuses to hide Configuration, so nobody locks themselves out.

### Statuses
`Kernel/Content/Statuses` · always on

Statuses are the three states a platform record can be in: Active, Pending and Inactive, each with a color. Users and locations carry a `status_id`, and the code compares the constants, never the names. They are fixed on purpose: a status added in a screen would never be known to any code, and deleting one would break sign-in and the user lifecycle. A product's own workflow states (Open, Done) are a different thing: see "A workflow status" in `docs/guide/new-module.md`, which Settings › Statuses edits.

- **Screens:** none (used by other modules). The Settings › Statuses tab edits workflow statuses, not these rows.
- **Its data:** `statuses`: `name` (unique), `color`, `description`; seeded as id 1 Active, 2 Pending, 3 Inactive.
- **A product uses it by:** a `status_id` column and the constants `StatusesModel::ACTIVE`, `PENDING`, `INACTIVE` (the strings `'1'`, `'2'`, `'3'`). Only list, view and edit are exposed (`/statuses/list`, `/statuses/{uuid}/view`, `/statuses/{uuid}/edit`), with permissions `Statuses.list`, `Statuses.view`, `Statuses.edit`. Create and delete are not routed. For states of its own, a product declares `workflows` in its `module.json` and does not add rows here.

<a id="messages"></a>

## Messages

How the four notification modules fit together. A notification is told in three steps. (1) A **notification action** is an event name a module can announce, such as `report.completed`. (2) A **notification mapping** says which class writes the message for that action on one channel (`email`, `sms`, `push`, `inapp`, or a channel a product added); an action has at most one mapping per channel. (3) **Notifications** is the log: sending an action to a user creates one `notifications` row per active mapping, queued, and the queue job `SendNotificationJob` renders and sends each, then marks it sent or failed (with the reason). **Notification subscriptions** decide who is told when an action has no single known recipient: a user, or a role, follows an action (at one location or all, on some channels or all), and `dispatchToSubscribers()` fans out to them. The bell and the Notifications page show a user's own `inapp` rows.

To send a notification of its own, a product module:
1. Seeds an action with a key of its own (`stock.low`; `is_subscribable` true if users may follow it). Seed it by key, as the platform's seeder does: skip it if the key exists, and never set the id.
2. Seeds one mapping per channel. For `email` the class is a Laravel `Mailable` that takes the data array in its constructor and sets its subject in `build()`. For `sms`, `push` and `inapp` the class implements `Kernel\Messages\Notifications\Contracts\NotificationMessage`: `build(array $data): array` returns `['subject' => ?string, 'body' => string]`; it is created with no arguments.
3. Sends: `app(NotificationDispatchService::class)->dispatch($userId, 'stock.low', $data)` for one known user, or `->dispatchToSubscribers('stock.low', $data)` for the followers in the current organization. Both return the created notification ids. `$data` may carry `icon` (a Lucide name) and `action_url` (`/<organization>/…`) that the bell and a push open. Put `'needs_permission' => 'Tasks.view'` in `$data` when it is about something a user may later lose sight of: their bell then leaves it out, and does not count it.
4. For a channel the platform lacks (WhatsApp, a team chat): implement `Channels\ChannelSender` (`key()`, `send($notification, $payload)` returning `DeliveryResult`) and tag it in the module's provider with `$this->app->tag([…], NotificationChannels::TAG)`. A notification on a channel nobody sends fails, never quietly becoming an in-app one.

### Notification actions
`Kernel/Messages/NotificationActions` · always on · a platform tool (held only by the developer role)

A notification action is the name of something that can be told to users ("Report Ready", `report.completed`). The platform seeds its own (sign-in codes, new accounts, password resets, reports, approvals and delegations, sign-in alerts); a product adds actions for its own events. An action can be switched off, and flagged subscribable so users and roles may follow it.

- **Screens:** none (API only; no web or phone page).
- **Its data:** `notification_actions`: `action_key` (unique), `label`, `module`, `description`, `is_active`, `is_subscribable` (default false).
- **A product uses it by:** adding a row from its module's seeder, by `action_key` (the platform's `NotificationActionsSeeder` is the example; `NotificationSeedsByKeyTest` shows why not by id). Sending with `NotificationDispatchService::dispatch($userId, '<action_key>', $data)` throws `ApplicationException` when no active action has the key. Permissions `NotificationActions.list`, `.view`, `.create`, `.edit` (no delete route). No `module.json` key.

### Notification mappings
`Kernel/Messages/NotificationMappings` · always on · a platform tool (held only by the developer role)

A mapping connects an action to the class that writes its message on one channel, and says whether that channel is active. This is where the platform's developer turns a channel off for an action without a deployment; the list is the whole platform's, so no organization's role may change it. It is not deleted from the API: removing one would leave a notification that dispatches and sends nothing, with no error, so a mapping is deactivated instead.

- **Screens:** none (API only).
- **Its data:** `notification_mappings`: `notification_action_id`, `mailable_class`, `channel`, `is_active`; unique per action and channel. The channel must be one of `NotificationChannels::keys()`.
- **A product uses it by:** seeding a row per channel for its action (see the steps above): a Mailable class for `email`, a `NotificationMessage` class for `sms`, `push` and `inapp`. Permissions `NotificationMappings.list`, `.view`, `.create`, `.edit`, `.bulkAction`. No delete.

### Notification subscriptions
`Kernel/Messages/NotificationSubscriptions` · always on

A subscription lets a user, or everyone who holds a role, follow a subscribable action, so a product can say "tell the users who follow this" without naming them. It can be limited to one location and to some channels (none chosen means every channel the action is mapped on). When the action fires, each follower is told once, even if they follow by user and by role.

- **Screens:** none (API only).
- **Its data:** `notification_subscriptions`: `notification_action_id`, `subscriber_type` (`user` or `role`), `subscriber_id`, `location_id` (nullable), `channels` (JSON, null = all), `is_active`; unique per action and subscriber.
- **A product uses it by:** marking its action `is_subscribable`, then calling `app(NotificationDispatchService::class)->dispatchToSubscribers('<action_key>', $data)`. It reaches active users, inside the current organization's locations (a subscription with no location counts wherever the user works), who follow it directly or hold a role that does, as their main role or a custom role. Permissions `NotificationSubscriptions.list`, `.view`, `.create`, `.edit`, `.delete`, `.bulkAction`. Only `channels` and `is_active` are editable after creation.

### Notifications
`Kernel/Messages/Notifications` · always on

Notifications is the log of what was sent, and the screen where each user reads theirs. Every dispatch leaves a row (recipient, channel, subject, body, queued, sent, read or failed with the reason), and the rows cannot be created or edited by hand, so the log cannot be forged. It also owns the sending: the dispatch service, the channels (email, SMS, push, in-app, plus any a product tags), the email layout, and the per-approval delivery log (`notification_deliveries`) and users' channel choices (`user_notification_preferences`).

- **Screens:** web `/<org>/notifications` (`NotificationsPage`), tabs in `?tab=`: Inbox (the user's own, newest first, opening one marks it read); My settings (the user's channel switches, also in the account menu's sheet); Rules (`Notifications.manage`: every notification the platform sends, its channels and followers, switched on or off for this organization only, `GET /notifications/rules`, `PUT /notifications/rules/{key}`; sign-in and account messages, `auth.*` and `user.*`, are always on); Announcements (while the Announcements module is on). Phone: phone `notifications` (`NotificationsFeed`, a bottom tab) and `notification-settings` (`NotificationSettings`: email, SMS, push on or off).
- **Its data:** `notifications`: `recipient_user_id`, `recipient_email`, `notification_action_id`, `channel`, `location_id`, `source_type`, `source_id`, `subject`, `body_html`, `body_text`, `data` (JSON), `status_id`, `dispatch_status` (queued, sending, sent, failed), `error_message`, `attempt_count`, `queued_at`, `sent_at`, `read_at`, `failed_at`. Also `notification_deliveries` and `user_notification_preferences`.
- **A product uses it by:** `app(NotificationDispatchService::class)->dispatch(...)` and `->dispatchToSubscribers(...)` (above); `Contracts\NotificationMessage` for non-email messages; extending the look of its emails with `notifications::emails.layout` (see the emails chapter); `Channels\ChannelSender` plus `NotificationChannels::TAG` for a channel of its own; `data['icon']` and `data['action_url']` for the bell. Content already rendered (an announcement, a request, an alert) skips the mapping when the row's `source_type` is `announcement`, `request` or `alert`. Routes: `GET /my-notifications`, `/my-notifications/unread-count`, `PUT /notifications/{uuid}/mark-read`, `PUT /my-notifications/mark-all-read` need only sign-in; `Notifications.list`, `.view`, `.delete` guard the administrator's list, stats, view and delete. Both send nothing for an action the current organization switched off on the Rules tab (the organization setting `notifications_off`, read through `NotificationRules::isOn($key)`); an action whose key starts with `auth.` or `user.` can't be switched off, so a product's own sign-in or account message belongs under those prefixes.

### Announcements
`Core/Messages/Announcements` · switch: MODULE_ANNOUNCEMENTS

Lets an administrator write a message once and send it to chosen users, roles or a CSV list of outside contacts, now or later, once or on a schedule. It sends through the platform's notifications, so channels, retries and delivery logs are the ones the product already has.

- **Screens:** web: the Announcements tab of Notifications (`Announcements.list`): what was sent or is scheduled, to whom, by which channels and by whom, and Send an announcement (`Announcements.send`: a title and message to everyone or to chosen roles, in the app and by email, SMS or push, now or at a set time). No menu link of its own; no phone screen. Its scheduled sends show on the Scheduled tasks page.
- **Its data:** `announcements`: `title`, `subject`, `body_html`, `body_text`, `template_data`, `recipients` (json), `channels` (json), `status` (draft, scheduled, sent, failed), `scheduled_at`, `sent_at`, `is_recurring`, `cron_expression`, `next_run_at`, and the CSV files (`csv_media_id`, `csv_skipped_media_id`, row counts).
- **A product uses it by:** nothing to declare; switch it on or off. Permissions: `Announcements.list|view|create|edit|delete|bulkAction` and `Announcements.send` (send and schedule). Only draft announcements can be edited or deleted. The module declares `scheduled_runs` (`AnnouncementsScheduledRuns`, which implements `ScheduledRuns`) so due sends appear on Scheduled tasks. `announcements:dispatch-due` runs every minute.

<a id="approvals"></a>

## Approvals

Some actions should not run until someone with the right to sign off has said yes: closing a task, deleting a location, publishing a form. **Any action can wait**, with nothing marked in the code: every module's own actions, every delete, and creating and changing the records of every module are listed on Approval workflows, all off, and the organization's Owner switches one on. So are removing a user from a location and from the organization, under Users (`UserRemovalService`, the one place that does either: the Locations page, the assignment's own route and the user's locations all go through it; it refuses to remove the only Owner, and a user who removes themselves does not wait). The approval modules give a product that sign-off flow, so it does not build its own. An organization defines a **request type** (the workflow for one gated action, with a code that equals the action's permission name) and its ordered **steps** (who approves each step, and how many approvals it needs). When a user starts a gated action, the platform raises a **request** for that record, with optional **items** (lines with a description, quantity and amount) and the frozen details of what was asked (`subject_meta`). The request walks through the steps. Each decision a user gives is one **approval** row on the current step. A **delegation** lets another user stand in for an approver for a period, after that user accepts it. **Acting as** goes one step further and, only where a product turns it on, lets the delegate use the delegator's permissions and locations. When the last step approves, the engine checks the action again and runs it; when it no longer applies (the record is gone, or in use by then) the request stays approved, keeps why it was not run and tells the requester. When anyone rejects, it runs the undo. A workflow is made the first time its action is switched on, with one step, "The owner". The Owner's own actions never wait for approval. All seven modules sit behind one switch, `MODULE_APPROVALS`, which is off by default; with it off, every action runs at once.

**Where an action is held.** One place, `App\Platform\Actions\ActionGate`, asked where every caller passes and never in a controller: `ModuleActions::run()`, a row of a batch, the start of every delete service, a create or edit service once the values are checked, and the one service behind a declared operation. So the web, the phone, a child tab, a batch, an API key and a synced change all meet it (409 with `data.approval`; a synced change is refused with the reason). **A create or an edit** is asked for by sending the same save again with a note; the request keeps the validated values, shows each by its name on the form with the value now and the new one (`SaveChanges`), and saves them as the user who asked. A change made on an older version of the record is not run, and says who changed it since. **A batch, or a file to import,** is one request about many records (`BatchRequests`, the records in `request_rows`): decided as a whole, then started as a run by the user who asked, with only the actions that were approved let through (`ActionGate::approved()`), so a row that would now need another approval does not go in. A file that creates and changes while both wait is asked for one after the other. The file is kept while its request is open (`ImportFile::hold()`). Never listed: what takes a password, gives a key or sends a file (users, settings, media, phone releases), each with its reason in its `module.json`. What an operation does as part of itself (`ActionGate::within()`) is not asked about again, and neither is the platform's own work with nobody signed in. Calling an action's `handle()`, or a model's `save()` or `delete()`, from code of your own goes round it: call the service.

### Requests
`Core/Approvals/Requests` · switch: MODULE_APPROVALS

This is the engine and the inbox. A user sees what waits for their decision, what they asked of others, and one request's page, where they approve, reject, cancel (only the user who asked), remind, or, as Owner, complete a step that has too few approvers. For a developer it is the place where gated actions meet the workflow: it decides whether a workflow applies, raises the request, records decisions, sends the notifications and runs the action's effect when the request is approved or rejected. It also sends reminders and held notices every five minutes (`approvals:notify`).

- **Screens:** web `/:org/approvals` (inbox, `ApprovalsPage`), `/:org/approvals/:uuid` (`RequestPage`), plus two Home cards (`WaitingForYou`, `AskedOfYou`) and the `useApprovalGate` component behind gated buttons; phone `approvals` (`WaitingPage`, with the delegations asked of you on top and My requests as rows with their step), `approvals/:uuid` (`RequestPage`, Send a reminder now and Cancel request at the foot for the one who asked) and the `DecideSheet`. The phone needs the server (connected or sync mode).
- **Its data:** `requests`: `number` (RQ…), `request_type_id`, `requester_id`, `location_id`, `subject_type`/`subject_id` (the record; `subject_id` is text, a number or a uuid, whichever key the record has), `subject_meta`, `amount`, `reason`, `status` (draft, submitted, in_review, approved, rejected, canceled), `current_step`, `not_run_reason` (approved, but the action no longer applied by then).
- **A product uses it by:** doing nothing for its declared actions and its deletes (`ModuleActionApproval`, `ModuleDeleteApproval`), its creates and its edits (`ModuleSaveApproval`); `"approval"` in `module.json` rules one out or starts it on (new-module.md, "Behind an approval"). An action that is neither is declared as `"approval_actions": ["App\\Modules\\Custom\\…\\TasksCloseAction"]`, a class that implements `ApprovalAction` (`permission`, `subjectType`, `name`, `requestTypeCode`, `icon`, `effect`, `find`, `authorize`, `locationId`, `locationName`, `label`, `meta`, `isDuplicate`, `onRequestApproved`, `onRequestRejected`); calling `app(ApprovalGateService::class)->workflow($action, $subject)` (null means run directly) and `RecordApprovals::raise(...)`, `::open`, `::latest`, `::brief`, `::decide`, `::cancelOpen` for a record with its own approve/reject page; or `app(ApprovalService::class)->submit($subject, $requestType, $items, $amount, $reason, $locationId, $subjectMeta)` to raise a request directly. A product that is not a declared action can instead add `onRequestApproved($request)` / `onRequestRejected($request)` to the subject model; the engine calls it when no registered action matches. A product module sets `RequestPresenter::$subjectRoutes[TasksModel::class] = 'tasks'` from its provider so a request opens the record's page. Permissions: `Requests.list`, `Requests.view`, `Requests.act`; the routes `GET /approvals/gate` and `POST /approvals/gate/requests` need only sign-in and check the gated action's own permission at the subject's location. It owns the `search` entry (key `approvals`), the menu entry "Inbox" and a `refers_to` link to Locations.

### Request types
`Core/Approvals/RequestTypes` · switch: MODULE_APPROVALS

This is the workflow itself, one per action, which an organization's Owner edits in "Approval workflows" (Configuration menu). The page lists every action that can wait, by module, each with a switch: switch it on or off, say whether it applies to all records or only to records that have a location, and choose the notification channels, events and reminder timing. A new organization starts with workflows only for the actions a product marked to start on; any other is made when it is first switched on, and one switched off keeps its steps. For a developer, a new action, or a new module's create, edit and delete, is on the page without more work.

- **Screens:** web `/:org/approval-workflows` (`RequestTypesPage`, with `WorkflowEditorSheet`); phone: none.
- **Its data:** `request_types`: `name`, `code` (equals the action's permission name), `description`, `scope` (all or location), `requires_approval`, `notify_settings` (channels, events, `remind_hours`, `remind_max`), `status_id`.
- **A product uses it by:** nothing. `RequestTypesCatalog::ensure()` runs on the `OrganizationCreated` event and can be run for existing organizations with the `EnsureRequestTypesCommand`. Permissions: `RequestTypes.list`, `.view`, `.create`, `.edit`, `.delete`, `.bulkAction`. The editor also uses `GET /request-types/actions`, `GET /request-types/approver-options`, `POST /request-types/preview`, `POST /request-types/actions/{code}/active` (makes the workflow the first time) and `POST /request-types/{uuid}/active`.

### Request type steps
`Core/Approvals/RequestTypeSteps` · switch: MODULE_APPROVALS

The steps of a workflow, in order. Each step says who may approve (roles, permissions or named users), whether those conditions combine with "or" or "and", how many approvals it needs, and whom to notify. If too few users qualify, the step escalates to the Owner, who can complete it. Users set steps in the workflow editor; a developer rarely touches them.

- **Screens:** none of its own; edited inside the workflow editor on the Approval workflows page.
- **Its data:** `request_type_steps`: `request_type_id`, `step_no`, `name`, `approver_role_ids`, `approver_permission_ids`, `approver_user_ids`, `approver_combinator` (or, and), `required_approvals`, `notify_channels`, `notify_required`.
- **A product uses it by:** reading steps through `ApprovalEngine::steps($requestTypeId)` and `::currentStep($request)`, if it needs to; permissions: `RequestTypeSteps.list`, `.view`, `.create`, `.edit`, `.delete`, `.bulkAction`.

### Request items
`Core/Approvals/RequestItems` · switch: MODULE_APPROVALS

The lines of a request, for a product whose request is about a list of things (items to buy, with quantity and amount) and not one record. A request about one record, which is the usual gated action, has none.

- **Screens:** none (used by other modules).
- **Its data:** `request_items`: `request_id`, `item_id` (nullable), `description`, `quantity`, `amount`.
- **A product uses it by:** passing `$items` (each with `item_id`, `description`, `quantity`, `amount`) to `ApprovalService::submit`. Permissions for its own routes: `RequestItems.list`, `.view`, `.create`, `.edit`, `.delete`, `.bulkAction`.

### Request approvals
`Core/Approvals/RequestApprovals` · switch: MODULE_APPROVALS

The record of who decided what on each step of a request: the approver, the user who actually acted (different when a delegate stood in), the decision (pending, approved, rejected), the comment and the time. It is written only by the approval engine, which keeps the rule that one user gives at most one approval per step, so it has no routes of its own. Users see it as the history on the request page.

- **Screens:** none (used by other modules); shown on the request page.
- **Its data:** `request_approvals`: `request_id`, `step_no`, `approver_user_id`, `acted_by_user_id`, `approval_delegation_id`, `decision`, `comment`, `acted_at`, `is_owner_override`.
- **A product uses it by:** reading it, for example `RequestApprovalsModel` with `DECISION_REJECTED` through `RecordApprovals::rejectionReason($request, $message)` to show why a request was rejected. It does not write to it.

### Approval delegations
`Core/Approvals/ApprovalDelegations` · switch: MODULE_APPROVALS

A user who will be away asks a colleague to approve in their place for a period, for all request types or for chosen ones. The colleague accepts or declines, and gets and gives an in-app notice for it. While it counts (accepted, inside its dates, and its source, if any, still holds), the delegate can decide the delegator's approvals, and the approval row says who really acted. The requester never approves their own request, even as a delegate. A product can open delegations by itself, for example when it approves leave and the cover should stand in.

- **Screens:** web `/:org/delegations` (`DelegationsPage`, `NewDelegationDialog`; menu "Delegations" in the Approvals section); phone `/:org/delegations` (`DelegationsPage`, `AskColleagueSheet`, `DelegationAsk`; from Profile and the Waiting page's header).
- **Its data:** `approval_delegations`: `delegator_user_id`, `delegate_user_id`, `valid_from`, `valid_to`, `reason`, `status` (requested, accepted, declined, ended; `active`, `revoked`, `expired` are older values), `source_type`/`source_id`, `acting_as`, `answered_at`. `approval_delegation_request_types`: the request types it covers; none listed means all.
- **A product uses it by:** calling `Delegations::open($delegator, $delegate, $from, $to, $source, $actingAs, $reason)` (it reports and skips on a failure, never failing the action); making the record that opens delegations implement `DelegationSource` (`stillHolds()`, `delegationLabel()`) and use the `IsDelegationSource` trait, so its delegations stop counting when it no longer holds and end when it is deleted; `Delegations::counts($d)`, `::endFor($source)`. Notices use the `delegation.requested` and `delegation.answered` notification events. Permissions: `ApprovalDelegations.list`, `.view`, `.create`, `.edit`, `.delete`; accept, decline, end and `mine` need only sign-in and are checked inside.

### Acting as
`Core/Approvals/ActingAs` · switch: MODULE_APPROVALS (and `ACTING_AS=true`, config `acting_as.enabled`, off by default)

Where a product turns it on, a delegation that was opened "to act" gives the delegate the delegator's permissions and locations on top of their own, for its dates. It never passes the platform-only permissions or those in `acting_as.never_passed` (user impersonation, delegations, roles, permissions, API keys, organizations, settings), never chains from one delegate to another, covers only delegations for every request type, and fails closed if anything goes wrong. A banner tells the delegate who they are acting as, and the audit records what was done on the delegator's behalf.

- **Screens:** web: a banner (`ActingAsBanner`, part of the app shell); phone: none found. The module has no routes of its own.
- **Its data:** none of its own; it reads `approval_delegations` (`acting_as` = true).
- **A product uses it by:** setting `ACTING_AS=true`; opening delegations with `Delegations::open(..., actingAs: true)`; adding patterns to `acting_as.never_passed` in `Config/acting_as.php` for permissions that must never pass. The platform binds `DelegatedRights` to `ActingAs`, and the permission gate reads it. `ActingAs::instance()->for($user)` says whom a user acts as now.

<a id="work"></a>

## Work pages

The pages that gather every module's records: home, the calendar, reports and imports.

### Dashboard
`Core/Work/Dashboard` · switch: MODULE_DASHBOARD

Home: the first page a user opens. It shows the platform's own figures (users, roles, background work, notifications) and the cards and figures a product adds, so a product's numbers sit where users look first. Each card or figure shows only to users whose permission allows it.

- **Screens:** web `/<org>` (the organization's home, `DashboardPage.vue`); phone: none from this module (the phone has its own `home` module).
- **Its data:** no table. It counts other modules' data. `GET /api/dashboard/stats` is open to every signed-in user; its recent activity and error feeds need `Logs.list`. Widget endpoints under `/api/dashboard/widgets/...` need `Notifications.list`, `QueueManager.list` or `Requests.list`.
- **A product uses it by:** (1) API figures, on the web's Home and at the top of the phone's (`GET /dashboard/figures`; a class that also implements `FigureTrend` shows its change in percent there): write a class that implements `App\Modules\Core\Work\Dashboard\DashboardFigure` (`key`, `label`, `icon`, `value`, `hint`, `permission`) and list it in its module's `module.json` as `"dashboard_figures": ["App\\Modules\\Custom\\...\\OpenTasksFigure"]`. They arrive in `figures` of `/dashboard/stats` and show as tiles. A key used twice fails loudly. (2) Web cards: `dashboardWidgets` in the module's `module.ts` (each with a `key`, a component, optional `permission`, `shown`, `order`).

### Calendar
`Core/Work/Calendar` · switch: MODULE_CALENDAR

One page that shows the dated records of every module, so a user sees what is coming without opening each list. A module puts its records on it by naming its date columns; the calendar needs no code from the product. A user sees a module's records only if they could see its list: they need that module's `list` permission, and for a location-bearing module only the locations they reach.

- **Screens:** web `/<org>/calendar` (`CalendarPage.vue`, month and other views over a date range); phone: none.
- **Its data:** no table of its own. It reads the tables of the modules that declare dates. At most 500 records per module per answer.
- **A product uses it by:** adding `"calendar": { "start": "start_date", "end": "end_date" }` to its module's `module.json` (`end` is optional; both must be date, datetime or timestamp columns of the module's table, or the calendar fails loudly when it loads). The module's `menu[0].title` becomes the source's label, and its label column is the record's title. The page itself needs `Calendar.list` (given to every main role); each source needs `{Module}.list`. API: `GET /api/calendar?start=YYYY-MM-DD&end=YYYY-MM-DD`.

### Reports
`Core/Work/Reports` · switch: MODULE_REPORTS

Two jobs. It is the report viewer: modules declare reports (filters, columns, totals, groups, charts, saved views, exports), and users open them from one page. It also keeps the background runs of the platform: a big list export, an import, a bulk action or a report is a run with a progress page, a notification and a downloadable file ("My exports and reports").

- **Screens:** web `/<org>/reports` (the list of reports), `/<org>/reports/:key` (the viewer: the chart and the table, with the settings and saved views in one panel), `/<org>/reports/runs/:uuid` (one run), `/<org>/my-jobs` (the user's own runs). Phone: none.
- **Its data:** `reports` (one run: `type`, `params`, `status`, `progress`, `media_id`, `file_path`, `result`, `finished_at`, `expires_at`, `error_message`, `requested_by_id`) and `report_views` (a user's saved view: `report_key`, `user_id`, `name`, `shared`, `is_default`, `state`).
- **A product uses it by:** writing a class that extends `App\Platform\Reports\Report` (fields, source or rows, quick tabs, sorts, permission) and listing it in its module's `module.json` as `"reports": ["App\\Modules\\Custom\\...\\OpenTasksReport"]` (Media's `FilesReport` is the example). A user opens it with the report's own permission, plus `Reports.list`. The module's service provider binds `BulkRuns`, `ListExportRuns` and `ImportRuns`, so a product's list export and bulk action become runs without more code. Run files are deleted after `report_files_keep_days` (7 by default) by `reports:expire`, daily.

### Imports
`Core/Work/Imports` · switch: MODULE_REPORTS (it follows Reports, which keeps its runs)

Lets a user add many records to a list from a CSV or Excel file. The user maps the file's columns to the list's fields, says once what each unknown value means, sees every row checked, and then imports it as a background run. Rows go through the module's own create and edit services, so a row meets the same rules as the form.

- **Screens:** web: the Import button on a list opens the import wizard (`ImportWizard.vue`, shared component); the run's page is a report run (`/<org>/reports/runs/<uuid>`). Phone: none.
- **Its data:** `import_mappings`: `user_id`, `organization_id`, `module`, `mapping` (json). It keeps the last column mapping a user chose, so the same headers map themselves next time.
- **A product uses it by:** adding an `"import"` block to its module's `module.json`: `fields` (each with `key`, `label`, optional `required`, `by`, `choices`), `match` (the fields that find an existing record), and optional `create` and `edit` (a service class in the module's `Services`, else `{Module}CreateService` and `{Module}EditService`). A field that points at another module also needs its entry in `references`. Users hold `{Module}.import` to see the button. Routes: `/api/imports/{module}/template|read|values|check|start`. The module binds `App\Platform\Services\ModuleImports`. The final run is kept by `ImportRuns`, which the Reports module binds (so Imports needs Reports on). The Users module is the example.

<a id="system"></a>

## System

What keeps a product running and lets work be undone: actions and their journal, drafts, logs, the queue, scheduled tasks, settings, the trash and workflow statuses.

### Action runs
`Kernel/System/ActionRuns` · always on

When a product declares an action (Close, Approve) in its module.json, the platform runs it and keeps a journal of the run: every record the action created, changed or deleted, in any module, with the values from before. This is what lets a user press Reopen and have what Close did put back, and what lets a developer undo a chain of changes without writing the undo by hand. If anything the run touched was changed since, the undo is refused with the reason ("The task "Pay rent" was changed on 3 Mar since: undo that first.").

- **Screens:** none (used by other modules). The actions' buttons come from the module's own record page.
- **Its data:** `action_runs` (uuid, organization_id, module, action, subject_type, subject_id, status_before, status_after, run_by_id, approval_request_id, reversed_by_run_id) and `action_run_effects` (run_id, seq, model_type, model_id, op created/updated/deleted/restored, before, after_version). `subject_id` and `model_id` are text, a number or a uuid, whichever key the record has (a user's place in a location has a uuid). Both are on the main connection and are never journaled themselves.
- **A product uses it by:**
  - declaring `"actions": { "close": { … }, "reopen": { …, "reverses": "close" } }` in the module's module.json. Each action gets the route `POST /api/{module}/{uuid}/{action}` (`App\Platform\Modules\ActionRoutes`), guarded by the permission `{Module}.{action}` (seeded for it). `"from": [...]` limits an action to some statuses. `"approval": true` sends it through Approvals first (when that module is on), and the run then records the `approval_request_id`.
  - writing the action's service `Services/{Module}{Action}Service.php` extending `App\Platform\Actions\ModuleAction` (`rules()`, `handle($record, $data)`); a reverse action's service extends `App\Platform\Actions\ReverseAction` and writes nothing. The service's optional `reverse($record, $run)` undoes what the journal cannot see.
  - writing through models: every `BaseModel` uses the `JournalsActions` trait, so its writes are noted during a run. A write that skips the models (mass `update()`, `DB::table`, pivot `sync`, `saveQuietly`) fails an action that a reverse undoes, with a message naming the table. Write through the model, or undo it in `reverse()`.
  - calling `ActionJournal::record($module, $key, $record, fn)` only when running an action by hand (Approvals does this when an approved request runs). Nothing else needs to call it: `ModuleActions::run()` and a bulk run already do.

### Drafts
`Kernel/System/Drafts` · always on

A user who is half-way through a form and leaves (a closed tab, a dropped connection) finds it again: the form saves itself as a draft and offers to restore or discard it. A draft is private to the user, belongs to one form (create, or edit of one record) and is deleted 14 days after its last save. A developer gets this on any form by using the web form host; there is no per-module code to write.

- **Screens:** none of its own. The web app's `FormHost`, `DraftBanner`, `DraftStatus` and `DraftsPickerDialog` (`web/src/components/app/drafts/`) and the `useDraft` composable (`web/src/app/composables/useDraft.ts`) use it; the picker lists several create drafts of one module ("resume one, discard any, or start fresh"). Not on the phone.
- **Its data:** `drafts` on the logs connection: uuid, user_id, module, module_group, form_type (create or edit), record_key, title, payload (the form's values), expires_at. One row per user, module, form type and record_key.
- **A product uses it by:**
  - using the platform's form host for a create or edit form; its draft saves go to `POST /api/drafts/save`, `GET /api/drafts/find`, `GET /api/drafts/for-context`, `GET /api/drafts`, `DELETE /api/drafts/{uuid}`. A draft is saved and found only if the user holds the module's `{Module}.create` (or `{Module}.edit`) permission, so a product's permissions are already enough.
  - passing a `record_key` to keep separate create contexts apart (a standalone create page and a "new" dialog inside another form's picker); without one a create draft uses the key `__new__`. An edit draft's key is the record's uuid.
  - doing nothing else: the daily `drafts:prune` command is declared in the module's own `schedule`.
  - not putting secrets in a form that drafts: the whole payload is stored.

### Logs
`Kernel/System/Logs` · always on

Logs answers "who changed what, and what went wrong" for the developer and for the organization. It keeps the activity log (every create, update and delete of a record, with the data before and after, who did it, and on whose rights when a delegate did it), the error log, the request log, sign-in history and the app's own technical lines (`APP_LOG`). Entries older than 90 days move to monthly archive files and are never deleted. An organization's Owner and Admin read their own organization's activity; the platform logs are for the developer account.

- **Screens:** web `/:org/logs` (Logs page with tabs: activity, errors, requests, live tail of `laravel.log`, archives), `/:org/logs/errors/:uuid`, `/:org/logs/requests/:uuid`, `/:org/logs/activity/:uuid`; web `/:org/activity` and `/:org/activity/:uuid` (the organization's own activity, `web/src/modules/activity/`). Menu: System > Monitoring > Logs, and Activity (permission `ActivityLogs.list`). Phone: no screen; the phone app sends its errors to `POST /api/app-errors` (open, throttled), which land in the error log.
- **Its data:** on the logs connection: `activity_logs` (request_id, module, action, record_id, type SYS_LOG/DEBUG/INFO/APP_LOG, old_data, new_data, message, user_id, on_behalf_of_user_id, organization_id), `error_logs` (request_id, module, action, message, stack_trace, context), `request_logs` (url, method, route_name, headers, payload, response_status, duration, user_id), `login_history` (user_id, ip_address, country_code, user_agent, method; a request's user_agent is written as `RequestContext::userAgent()` gives it, empty when none was sent and cut to 255 characters, so a request without one or with a long one is still logged), `log_archives` (log, month, disk, path, rows, bytes, sha256, restored_at). The same connection also holds the framework's `jobs`, `failed_jobs`, `cache` and `sessions` tables.
- **A product uses it by:**
  - doing nothing for record history: a model that extends `App\Platform\Models\BaseModel` already uses the `HasHistory` trait, so each create, update and delete is written to the activity log (as a queued job, `SaveActivityLog`). `UnloggedModel` is the opt-out for a table that must not be logged. Passwords and secrets are redacted before they are written.
  - showing a record's history: the controller uses `App\Platform\Models\Concerns\HasActivityHistory` with an `…ActivityListService` extending `BaseActivityListService`, giving `GET /api/{module}/{uuid}/activity`. `$model->history()` returns the entries. An update names the fields it changed twice: `changed_fields_summary` (the columns, for code) and `changed_fields_labels` (what History shows: each field by its name on the module's form, from `module.json` `"fields"` or its import block, in the reader's language, else the column in words; `App\Platform\Modules\FieldLabels`).
  - writing technical lines with `App\Platform\Support\AppLog::info|warning|error($module, $action, $message, $context)`. Context keeps only numbers, booleans and short codes; a repeated line is throttled. Never put personal content in it.
  - the `SafeDelete` trait (`$model->safeDelete()`) refuses to delete a record that still has related data.
  - permissions to check: `Logs.list`, `Logs.view` (platform logs), `ActivityLogs.list`, `ActivityLogs.view` (the organization's activity). Seeded by `LogsSeeder`.
  - the `RequestLoggingMiddleware` is appended to every request by `bootstrap/app.php` and redacts passwords, tokens, codes and similar keys; a product writes nothing. The product may pass `X-Request-ID` to link a client's own log to the server's.
  - commands: `logs:archive` (daily 01:30, declared in its `schedule`) and `logs:restore {month}` (loads an archived month back for 30 days).

### Queue
`Kernel/System/Queue` · always on

Slow or retryable work (sending a notification, building a report, writing a log entry) runs in the background, and this module records every run: status, attempts, duration, error, who dispatched it, and which web request caused it. The developer sees it on the Queue page and can retry a failed run. Retry counts, backoff and which queue a job uses are set in a registry table, not in the job's code.

- **Screens:** web `/:org/queue` (list and statistics of runs) and `/:org/queue/:uuid` (one run, with a Retry dialog); menu System > Monitoring > Queue (`QueueManager.list`). Phone: none.
- **Its data:** on the logs connection: `queue_job_types` (key, label, job_class, module, is_dispatchable, default_queue, channel_priority, default_priority, max_retries, retry_backoff_seconds, is_active), `queue_job_runs` (live runs: uuid, status PENDING/RUNNING, payload, dispatch_data, attempts, dispatched_by_id, request_id, queued_at, started_at) and `queue_job_logs` (finished runs, COMPLETED or FAILED, with duration_ms, error_message, error_trace, raw_payload, retried_by_uuid).
- **A product uses it by:**
  - writing a job that extends `App\Modules\Kernel\System\Queue\BaseQueueJob` with `protected string $queueJobTypeKey = 'module.action';`, `execute()` and `getDispatchData()` (and optionally `getRunPayload()` and `failed()`), and dispatching it with `MyJob::dispatch(...)`. Do not set `$tries` or `$backoff` on the job.
  - a job dispatched while a save is open is handed to the queue only when the save is done, and not at all when it fails (`after_commit` in `config/queue.php`), so the worker always finds the record. A job that needs no saved record and must run even when the save fails, as the error log's does, sets `$this->afterCommit = false` in its constructor.
  - registering the job's type: a row in `queue_job_types`, seeded from `Seeders/QueueSeederData.json` (`job_types`, with key, job_class, default_queue, max_retries, retry_backoff_seconds, is_dispatchable). Without a row the job still runs and is recorded, but with default retry settings and no type name.
  - tracking is automatic: `QueueHistoryListener` (registered by `ApplicationServiceProvider`) writes each run from the framework's queue events, for `BaseQueueJob` jobs only.
  - permissions: `QueueManager.list`, `QueueManager.view`, `QueueManager.create` (dispatch and retry), seeded by `QueueSeeder`. API under `/api/queue-manager/…`.
  - finished runs older than 90 days are archived by the Logs module's `logs:archive` (log name `jobs`).

### Scheduled tasks
`Kernel/System/ScheduledTasks` · always on

The server runs commands on a timer (pruning, archiving, reminders). This module records every run of them with status, duration, output and error, shows what is coming next, and warns when the scheduler has stopped running. A developer uses it to see that a nightly job really ran.

- **Screens:** web `/:org/scheduled-tasks` (health banner, a warning when PHP's opcache is full, upcoming runs, run history) and `/:org/scheduled-tasks/:id` (one run); menu System > Monitoring > Scheduled Tasks. Phone: none.
- **Its data:** `scheduled_task_runs` on the logs connection: uuid, task_key (`command:<name>`, or `<type>:<uuid>` for a module's own runs), task_type, reference_id, cron_expression, status running/completed/failed, started_at, completed_at, duration_ms, output, error_message.
- **A product uses it by:**
  - declaring a command in the module's module.json: `"schedule": [{ "command": "tasks:remind", "frequency": "dailyAt", "at": "08:00", "without_overlapping": true, "note": "…" }]` (a Laravel schedule method as `frequency`, or a `cron` expression). `AppScheduleDefinition::define()` reads every enabled module's entries, and each firing is recorded automatically. A product does not edit `routes/console.php` for this.
  - for runs a module schedules on its own records (an announcement sent later): implementing `App\Modules\Kernel\System\ScheduledTasks\Contracts\ScheduledRuns` (`type()`, `label()`, `titles($ids)`, `upcoming()`) and naming the class in module.json as `"scheduled_runs": "App\\Modules\\…\\MyScheduledRuns"`; and calling `TrackScheduledEventService::track($event, "type:uuid", 'type', $referenceId)` on the event.
  - permissions: `ScheduledTasks.list`, `ScheduledTasks.view` (seeded). API under `/api/scheduled-tasks/…`.
  - finished runs older than 90 days are archived by `logs:archive` (log name `scheduled`).

### Settings
`Kernel/System/Settings` · always on

Settings are the application's configuration that an admin changes on a screen instead of in a file: app name, timezone, default language, mail, upload limits, security limits, branding, quiet hours and more. A value can be the platform's default or an organization's own override, and can fall back to an environment value when nothing is stored. The screen is built from the data, so adding a setting needs no web code.

- **Screens:** web `/:org/settings` (Settings page: one tab per group, plus a Statuses tab for workflow statuses; menu Configuration > Settings). Phone: none (the phone's Settings screen edits the organization's own settings, which is the Organizations module's `/organization/settings`, not this module).
- **Its data:** `settings`: key, group, label, value, type (string, integer, float, boolean, select, color, password, email, url, textarea, json, code, wysiwyg), options, default_value, validation_rules, description, is_public, is_readonly, is_env_backed, env_key, sort_order, organization_id (NULL for the platform's row; the column is added by the Organizations module's migration), uuid, soft delete.
- **A product uses it by:**
  - adding a row to `Seeders/SettingsSeederData.json` (key, group, label, type, default_value, validation_rules, is_public, is_env_backed and the rest) and running the seeder, which skips keys that exist. A new group also needs its label and icon in `SettingsGroupService::$groupMeta`.
  - reading a value with `SettingsModel::getSetting('key', $default)`: stored value (cached), else the env fallback (via `config()`, see `ENV_CONFIG_MAP`), else `default_value`, else `$default`. It resolves for the current organization, falling back to the platform's row. A saved change makes `bustCache()` run.
  - public values (`is_public`) are served without sign-in by `GET /api/settings/public`.
  - permissions: `Settings.list`, `Settings.view`, `Settings.edit`, and `Settings.create` (only the developer role: it defines a new setting from the screen). Password-type values are write-only and are never returned or logged.
  - Settings.edit is also the permission that guards renaming workflow statuses (see Workflow statuses).

### Trash
`Kernel/System/Trash` · always on

When a user deletes a record in a module that soft-deletes, it goes to the trash instead of vanishing. A module whose table cannot carry a deleted mark (another system reads it, and would still show the row) keeps its records aside instead: the record is really deleted and a copy is kept, and the trash treats both kinds alike. Trash shows the deleted records of every such module the user may list, who deleted them and how many days are left, and lets them restore a record (together with the records deleted in the same request) or delete it for good. After a restore Trash asks whether to open the record: what is left to do with it is an action on its own page, and Trash itself knows no module's rules. After 30 days, or the days its module says, a record is deleted for good by a scheduled command; a module may also keep its records until someone deletes them one by one.

- **Screens:** web `/:org/trash` (menu System > Content > Trash, permission `Trash.list`). Phone: none.
- **Its data:** `trash_kept`, the copies of records kept aside (the record's row and the rows that went with it, as JSON). For the rest it reads the `deleted_at` of other modules' tables. Which records were deleted together is read from the activity log's delete entries of the same request.
- **A product uses it by:**
  - using `SoftDeletes` on the module's model (`{Module}Model`): the module then appears in the trash with no declaration. `App\Platform\Modules\ModuleResolver::getTrashableModules()` finds it. A model without `SoftDeletes` is deleted for good at once and never appears.
  - `"trash": { "keep_days": 90 }` in its `module.json` to keep its deleted records for other than 30 days, or `"keep_days": null` to keep them until deleted: those rows say "Kept until deleted", and Empty trash and `trash:purge` leave them alone (Delete for good on one record still works). Anything else there fails loudly.
  - `"trash": { "keeps": "aside", "with": { "stock_count_lines": "stock_count_id" } }` in its `module.json`, for a model **without** `SoftDeletes` whose table has a `uuid`. Nothing else to write: as a record is deleted (inside its service's transaction), the platform copies its row and the rows of each `with` table that point at it, deletes those rows, and the record's own delete follows. Restore writes every row back as it was (same ids) in one save; if a unique value is taken meanwhile or a record it needs is gone, nothing is written and the user reads why. Delete for good and the clean-up drop the copy. A module that needs more names a class, `"keeper": "<class>"`, implementing `Kernel\System\Trash\Contracts\KeepsAside`: `leaving($record)` gives more rows that go with it (rows two steps away), `back($record, $rows)` puts right what the delete changed elsewhere, or refuses with a reason. A declaration that cannot hold (a model that soft-deletes, a table or column that does not exist) fails loudly.
  - a refused restore: `TrashRestoreService` refuses a record whose declared parent is in the trash, and a module's own check may refuse with a reason; the page shows that reason under "Not restored: {name}" and the record stays.
  - a record page (`recordPage` in its `module.ts`): Trash then offers "Open it" after a restore, to users who may open the record.
  - permissions: `Trash.list`, `Trash.restore`, `Trash.purge` (seeded by `TrashSeeder`). A user sees a module's trashed records only if they also hold that module's list permission.
  - API: `GET /api/trash/modules`, `GET /api/trash/list`, `GET /api/trash/{module}/list`, `POST /api/trash/{module}/{uuid}/restore`, `POST /api/trash/{module}/restore-bulk`, `DELETE /api/trash/{module}/{uuid}/force-delete`, `DELETE /api/trash/empty`.
  - the daily `trash:purge` (02:00; `--days=` changes the 30 days, never a module's own number) is declared in the module's own `schedule`; a record the database refuses to delete (still referred to) stays and is logged. Media files are checked by `MediaDeleteCheckService` before they go for good.

### Workflow statuses
`Kernel/System/WorkflowStatuses` · always on

A status users see and filter by (Open, Doing, Done) is a lookup table, not a fixed list: each organization can rename it in every language, recolor it and reorder it, while the code compares only the status's fixed code. A module declares its workflow and default statuses once; every new organization gets them with no seeder run, and a status added by a later release appears by itself.

- **Screens:** web `/:org/settings`, tab Statuses (`web/src/modules/settings/pages/StatusesTab.vue`: pick a workflow, rename per language, tone, order, Reset to defaults; needs `Settings.edit`). The web's `<StatusPill workflow code>` and `useWorkflow()` (`web/src/app/lib/workflowStatuses.ts`) and the phone's `phone/ui/src/app/lib/workflowStatuses.ts` read the statuses for pills, filters and tabs. No phone screen of its own.
- **Its data:** one table per workflow, named by the declaring module (for example `task_statuses`), with the columns from `WorkflowRegistry::columns()`: organization_id, code, label (English), labels (JSON, other languages by code), tone, sort_order, is_terminal, timestamps; unique on organization and code. The module itself has no table.
- **A product uses it by:**
  - declaring in the module's module.json: `"workflows": { "task": { "name": "Tasks", "names": { "sw": "Kazi" }, "table": "task_statuses", "statuses": [{ "code": "open", "label": "Open", "labels": { "sw": "Wazi" }, "tone": "info", "sort_order": 1, "is_terminal": false }, …] } }`. Tones: muted, info, wait, warn, live, ok, bad, off. `"locked": true` (default: `is_terminal`) marks a status in which a record is no longer edited.
  - creating the table in the module's migration with `WorkflowRegistry::columns($table)` and giving records a `<workflow>_status_id` column.
  - on the model: `use HasWorkflowStatus;` and `public const WORKFLOW = 'task';`. Then `$record->statusCode() === 'done'`, `TasksModel::whereStatus('open', 'doing')`; a new record starts in the first status. Compare codes, never labels.
  - resolving statuses in code with the scoped service `App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses` (`rows()`, `id()`, `code()`, `reset()`), bound by `WorkflowStatusesServiceProvider`.
  - declared actions use it: an action's `"from": [codes]` and `"status"` are checked against the record's status (ActionRuns/`ModuleActions::refusal`).
  - API: `GET /api/workflow-statuses?workflow=task` and `GET /api/workflow-statuses/workflows` (any signed-in user), `PATCH /api/workflow-statuses/{workflow}/{id}` (label, labels, tone, sort_order only) and `POST /api/workflow-statuses/{workflow}/reset` (both `Settings.edit`). There is no permission or seeder of its own.

<a id="phone"></a>

## The phone

The server side of the phone app: sync and releases. The phone app itself is chapter 10.

### Sync
`Core/Offline/Sync` · switch: MODULE_OFFLINE

The server side of the phone's sync mode. The phone asks what changed since its last cursor, and sends the changes it queued while offline. Each queued change is applied through the module's own create, edit and delete services, so validation and rules stay the server's. A change sent twice is applied once, an edit of an older version is a conflict the phone shows, and a change the user may not make is refused with why.

- **Screens:** phone `sync` (Sync now, what waits, conflicts, what is kept) and `sync/conflict/:ulid`. Web: none.
- **Its data:** `sync_keys`: `key`, `user_id`, `result` (json), `created_at`; it remembers each change's answer for 30 days, and `sync:prune-keys` (daily) clears old ones.
- **A product uses it by:** adding `"sync": {}` to its module's `module.json` (the `--sync` option of `bootbox:module` does it). Optional: `"sync": { "keep": { "days": 90 } }` to keep only recent records, and `"sync": { "reference": ["Locations"] }` for read-only data the records point at. The module needs a `version` column and the `HasVersion` model concern, and `{Module}CreateService`, `{Module}EditService`, `{Module}DeleteService`. Routes: `GET /api/sync/changes`, `POST /api/sync/push`; the user needs `{Module}.list` for the feed and the module's create, edit or delete permission per change. Links to records made on the phone are matched by uuid (`SyncRecord`).

### Phone releases
`Core/Phone/PhoneReleases` · switch: MODULE_PHONE_RELEASES

Where a product keeps the versions of its phone app: the APK, the over-the-air bundle and what changed. The phone app asks it, before sign-in, whether there is a newer version, and downloads it. A developer publishes a release from the command line.

- **Screens:** phone `update` (`AppUpdate.vue`: check, download, restart). Web: none, and no menu link: releases are published with the commands below.
- **Its data:** `phone_releases`: `version`, `version_code`, `apk_media_id`, `ota_media_id`, `ota_number`, `ota_notes` (json), `is_active`, `is_mandatory`. Files live in Media.
- **A product uses it by:** running `php artisan phone:publish {apk} {version} {code}` and `phone:publish-bundle {code} {zip?}`. Admin routes need `PhoneReleases.list|view|create|edit|delete|bulkAction`. Public routes (no sign-in): `GET /api/app/version` (latest, minimum, url), `/api/mobile/ota/check`, `/api/mobile/ota/download/{version}`, `/api/mobile/apk/download/{version}`, `/api/mobile/release/latest`, `/api/mobile/release/{version}`, `/api/mobile/changelog`. The Settings setting `phone_downloads_enabled` turns every public download off. `App\Modules\Core\Phone\PhoneReleases\Services\AppVersionService` is the check the phone uses.

### Phone release changelog entries
`Core/Phone/PhoneReleaseChangelogEntries` · switch: MODULE_PHONE_RELEASES

The list of what changed in one phone release, one line each, marked NEW, IMPROVED, FIXED, SECURITY or ISSUE. It has no pages or routes of its own; a release's entries are shown with the release and read by the app's changelog.

- **Screens:** none (used by Phone releases).
- **Its data:** `phone_release_changelog_entries`: `phone_release_id`, `type` (NEW, IMPROVED, FIXED, SECURITY, ISSUE), `description`.
- **A product uses it by:** nothing to declare. It is on whenever `phone_releases` is on. Entries are written with a release (`PhoneReleasesModel`'s changelog entries) and read through `GET /api/mobile/changelog`.
