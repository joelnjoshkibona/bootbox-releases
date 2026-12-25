# 5 · Who reaches what

## Organizations (P103)

An organization is the **top of its location tree**: a location with no parent, carrying the organization's `slug` (`/kilima-retail`). Every organization-scoped row has `organization_id` = that top location's id, and one global scope keeps organizations apart. The request's organization comes from the `X-Organization` header (the web sends it) or the `{org}` segment; every request checks that the user is in it.

## Users and roles

- A user is **in an organization** when they have a row in `user_locations` anywhere in the organization's tree.
- Their **one main role** (Owner, Admin, Editor, Viewer) is `role_id` on their **primary** row in that organization.
- **Custom roles** (an organization's own: "Branch manager", "Field officer") sit in `user_locations.roles` and apply at that location and everything below it.
- **Extra or removed permissions** for one user sit on the row too (`granted_permissions`, `denied_permissions`); a denial always wins.

| Role | Holds |
| --- | --- |
| **Developer** | The platform account only. Every permission, every organization and location. **Never given to anyone**: refused on every assignment, and no organization sees or edits the role. |
| **Owner** | Every permission an organization may hold, and owns it. |
| **Admin** | The same as Owner, except owning the organization. |
| Editor, Viewer | Their default sets (`MainRoles::ROLES` and each module's `role_defaults`); an organization may change them. |

**Platform tools** (Menu management, Logs, Queue, Scheduled tasks) are never an organization's: only the Developer holds them (`MainRoles::PLATFORM_ONLY_MODULES`).

## Permissions

Named `Module.action` (`Tasks.create`). Each module's seeder creates its own (`Helpers::saveModuleCRUDPermissions('Tasks')` gives list, view, create, edit, delete, bulkAction). Every route names one with `->middleware('permission:Tasks.create')`, and the web hides what a user cannot do with `auth.can('Tasks.create')`. The sidebar shows a link when the user holds its permission (a section when any of its links shows).

A seed fills a main role's set once and then leaves it to the organizations: a re-seed adds only the permissions new in that run (a module added since, a new action) to the main roles whose defaults list them, and to organizations' copies that did not take them away; one that existed before and is missing from a role stays missing. Owner and Admin follow the whole catalog. What happens when a module is added to a running product: [Creating a module](new-module.md#who-gets-it-by-default).

Every platform route answers only a signed-in user. The few that must answer before sign-in are signing in itself, accepting an invitation, the phone app's updates and error reports, and the settings the sign-in page shows. `PlatformRoutesNeedSignInTest` fails on any other Kernel or Core route left open, so a new public one is added to its list on purpose. A product's own modules are not held to that list, but the rule is the same: put a module's routes in the signed-in group, and leave one out only when it must answer a visitor.

A record's history (`GET /{module}/{uuid}/activity`) shows the values that changed, so it needs the permission that opens the record (`{Module}.view`), not only sign-in. `ActivityNeedsPermissionTest` fails on a history route without one.

## The location tree decides the records

A user assigned at a location reaches that location's records and those of **every location below it** — never a sibling's or a parent's:

- lists of records with a `location_id` are filtered to those locations;
- the Locations screen and every location picker list only those locations;
- opening, editing or deleting a location outside them answers 403 (another organization's answers 404);
- a new or moved location must go under one the user reaches.

The Owner and Admin usually sit at the top, so they reach everything. `Kernel/Access/Roles/Tests/DeveloperRoleAndTreeAccessTest.php` holds all of this.

## View as

An admin can see the app as another user or a role, read-only (`ViewAs` module); every write is refused while it is on.

## API keys (P127)

A user makes a key for another program (a script, another system) under **API keys** in the avatar menu (`ApiKeys` module). The key acts as that user, in the organization it was made in, and only within the permissions chosen for it (its scopes); the user's own permissions are checked too, so a key loses what its user loses. It is shown once, kept only as a hash, and revoked by deleting it. The program sends it as `Authorization: Bearer <key>`; no organization header is needed (one sent is ignored).

A key works only on routes a module opens to keys. Open one by adding the `apikey` middleware beside its permission:

```php
Route::middleware(['auth:sanctum', 'apikey'])->group(function () {
    Route::get('/projects/list', [ProjectsController::class, 'list'])->middleware('permission:Projects.list');
});
```

Every other route answers a key with `403`. The scopes a user can give a key are the permissions of the open routes that they hold. Each key has its own limit of requests a minute (`429` with `Retry-After` over it), and every call it makes is recorded with the status it got (`api_key_uses` on the logs connection, kept 30 days by `api-keys:prune`). `GET /api/api-keys/me` is open to every key and answers which key is calling, as whom and where: a program's first call to check its key. `app/Modules/Core/Access/ApiKeys/Tests/ApiKeysTest.php` holds all of this.

## Signing in

Every sign-in has a second step after the password: a code sent by email, or, once the user sets one up on **Profile**, the code from an authenticator app (`POST /profile/two-factor`, then `/confirm` with the app's first code; it returns eight recovery codes, shown once). New recovery codes (`/recovery-codes`) and going back to emailed codes (`/disable`) ask for the password again. There is no way to sign in with the password alone; a sign-in method (below) is the other way in.

An organization can ask every user to use an authenticator app: **Settings › Security › Require two-step verification** (`require_2fa`, off in a new organization). An emailed code does not count. While it is on, a user who signed in with a password and has no app owes the organization its setup, and the server holds the organization's data until it is done: every request for it answers `403` with `reason: "two_step_required"` (`TwoStepRequiredMiddleware`, `TwoStepOwed`), except signing in and out, `/profile` with its two-step routes, and the organization picker's `/organizations` routes. API keys, View as and a session signed in with a sign-in method are never stopped. `GET /profile` says `two_step_owed` (and `require_2fa`, `has_two_factor`). On the web the router's guard (`app/router/guards.ts`) reads it after the profile loads and sends every page of that organization to **`/:org/two-step`** (`TwoStepRequiredPage.vue`, outside the shell like the sign-in pages), keeping the page asked for as `?redirect=`: the QR code and its key, the app's first code and **Turn on**, the recovery codes with Copy and Download, and **I have saved them**, which opens that page. Sign out and Open another organization are its only other ways out. A `403 two_step_required` on any later request (the Owner switched it on while the user was working) opens the step at once (`apiHooks.onTwoStepRequired` in `app/lib/api.ts`). The setup itself is shared with Profile (`useTwoStepSetup`); while the organization requires the app, Profile offers no **Stop using the app** and says why. Settings › Security counts the users who still need to set it up (`users_without_2fa`).

At the second step the user may tick "Remember this device for 30 days": that browser or phone becomes a **trusted device** and skips the second step until it expires. Profile lists them (`GET /profile/trusted-devices`) and forgets one or all (`DELETE`); a forgotten device is asked for the code next time.

Every successful sign-in emails the user (the `auth.signed_in` notification, `SignInAlertMail`): when, the IP address, where it is, the browser or phone, and whether a trusted device skipped the second step. Where comes from the local GeoLite2 Country database (`php artisan geoip:update`); a product that also installs the City database at `config('geoip.city_database_path')` gets the city too. No outside service is called.

The email's two links open `/sign-in-alert` in the web app, which shows the sign-in and asks before acting, because mail programs open links to check them. **Sign this device out** ends that sign-in's token and forgets its trusted device. **It wasn't me** ends every token, forgets every trusted device and starts a forced password reset, so the account waits for a new password set from the emailed link. Each link works once, for 7 days; the table `sign_in_alerts` keeps only a hash of its token.

**A new password from an emailed link.** "It wasn't me" and an administrator's reset (`POST /users/{uuid}/force-reset-password`, permission `Users.forceResetPassword`) both go through `UsersForceResetPasswordService`. An administrator sends it from a user's page (Send a reset link, [Platform modules](14-platform-modules.md)), never to themselves, a user whose main role is above theirs, one who has not joined or one with no email, and it can wait for approval; the user who is sent it is set to pending, so the old password no longer signs in (and Forgot password refuses them), and is emailed a link to `/new-password?token=…` in the web app (`NewPasswordPage.vue`, public, signed in or not). The page first asks `GET /auth/new-password/check?token=` (`NewPasswordCheckService`), which answers `state` (`ready`, `used`, `expired` after 7 days, or `invalid`: unknown, or replaced by a newer link) and `password_min_length`, never whose account it is. When ready it asks for the new password twice with its rules ticked as they are met, and `POST /auth/new-password` (`token`, `password`, `password_confirmation`; `NewPasswordService`) sets it: the user is active again, every session ends, and the link is used. A link that no longer works is refused with `data.state`, and the page says the administrator sends a new link. The table `force_password_resets` keeps only a hash of the token. The phone app has no screen for it: the email's link opens the browser. `Auth/Tests/NewPasswordLinkTest.php`, `Users/Tests/SendResetLinkTest.php` and the e2e `new-password.spec.ts` (the Owner sends it from the user's page) hold this.

A new password ends the user's other sessions: changing it on Profile keeps only the current one, and resetting a forgotten password ends them all.

**Forgot password** is a reset by code, finished on one screen. `POST /auth/forgot-password` (`channel` email or phone, `recovery_identifier`) sends a 6-digit code and answers the same whether or not an account matches; its answer carries `code_length` and `password_min_length`, so the screen shows the password rule before anything is sent. `POST /auth/reset-password` takes `recovery_identifier`, `code`, `password` and `password_confirmation`: a wrong, used or expired code is refused on `code`, a password the rule turns down on `password`. A code works once, for 5 minutes, and a new one replaces it. The web app's `/login/forgot` and the phone's Forgot screen (the adapter's `sendResetCode` and `resetPassword`) both ask for the code, the new password with its rules ticked as they are met, and the password again, then go back to sign in. No page waits for a link.

### Sign-in methods: Google, and a product's own (P146)

**Continue with Google** shows under the sign-in form (web and phone) and on an invitation when the server has a Google client: set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`, and give the client the redirect URI `APP_URL/api/auth/google/callback`. Unset, no button shows and the routes answer 404. The phone shows it once the API also knows the app's deep link (`PHONE_SIGN_IN_SCHEME`, below).

It never makes an account: Google's verified email must be an active user's, or an invited user's (who is then active and their invitation used). A deactivated user, an unknown or unverified email is refused, in words, back on `/login/google`. It is one step: no code, no authenticator, no trusted device, and it counts for an organization's "require two-step". The sign-in history records the method (`login_history.method`: `password` or `google`).

The round trip, the same for every method: `GET /auth/methods` lists the ones that are on, for the buttons. `GET /auth/{method}/redirect?redirect=/path` keeps a state for 10 minutes and sends the browser to the provider. `GET /auth/{method}/callback` uses the state once, asks the method for the verified email, finds the user, and sends the browser to `/login/{method}#code=…` with a code that works once, for 60 seconds; `POST /auth/{method}/exchange` swaps it for the usual session. No token is put in an address. Google's part (`GoogleSignIn`) swaps Google's code on the server and checks the id_token's signature against Google's keys, its audience, issuer, expiry and `email_verified`.

#### Setting up Google sign-in

**1. Create the Google OAuth client** (once per server: one for local work, one for each deployed server, or one
client listing every server's redirect URI). In the [Google Cloud console](https://console.cloud.google.com):

1. Pick or create a project.
2. **APIs & Services › OAuth consent screen**: user type **External** (or Internal when every user signs in with an account of your own Google domain);
   the app's name, a support email and a developer contact. Add no scopes: sign-in
   asks only for `openid email profile`, which need none. While the app's publishing status is **Testing**, only the
   accounts listed under **Test users** can sign in: add yours.
3. **APIs & Services › Credentials › Create credentials › OAuth client ID**:
   - **Application type: Web application**, for the phone app too: the phone opens the API's sign-in page in the
     system's browser, and Google only ever talks to the API.
   - **Authorized JavaScript origins**: none.
   - **Authorized redirect URIs**: the API's `APP_URL` followed by `/api/auth/google/callback`, exactly, for example
     `http://localhost:8000/api/auth/google/callback` locally and `https://api.example.com/api/auth/google/callback`
     on a server. Google accepts `http://localhost` without HTTPS; any other address must be HTTPS.
4. **Create** gives the **Client ID** (it ends in `.apps.googleusercontent.com`) and the **Client secret**.

**2. Tell the API** in its `.env` (never in a committed file; the secret stays on the server):

```
APP_URL=https://api.example.com           # the address in the redirect URI, without /api
FRONTEND_URL=https://app.example.com      # where the web app is: the browser goes back to its /login/google
GOOGLE_CLIENT_ID=….apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=…
PHONE_SIGN_IN_SCHEME=exampleapp           # only with the phone app: its NATIVEPHP_DEEPLINK_SCHEME
```

Then `php artisan config:clear` (or `config:cache` on a server). `GET /api/auth/methods` now lists `google`, and the
web app's sign-in page shows the button.

**3. The phone app** (if the product has it): its deep link scheme is one word in two settings, `NATIVEPHP_DEEPLINK_SCHEME`
in `phone/.env` (built into the Android app, which opens links that start with it) and `PHONE_SIGN_IN_SCHEME` in the
API's `.env` (where the API sends a sign-in back; it keeps its own copy because it cannot trust a word the phone sends).
They are never different: if they are, the browser goes back to an app that isn't there. It is a URL scheme, so
lowercase letters, digits, `+`, `-` or `.`, starting with a letter, no spaces, never `http` or `https`. Bootbox's is
`bootbox`; a product's is its slug without hyphens (Kilima Retail, `kilima-retail`: `kilimaretail`), which
`new_product.py` writes into `product.json` and both `.env.example` files (`--scheme` picks another word), and
`--migrate` gives an older product. Keep it unique to the app: two apps on one phone with one scheme make Android ask
which should open the link. The app must be built again after it changes. A phone app whose API is another product's
server: that server's `PHONE_SIGN_IN_SCHEME` is the phone's word (an API knows one phone app). Chapter 10, "Sign in
with Google on the phone", has the rest.

**4. The users.** Google signs in only someone the server already knows: the Google account's email must be an active
user's, or an open invitation's. Create or invite users as usual; their Google email is their account's email.

**5. Before real users.** Publish the consent screen (**Publishing status › In production**). With only the basic
scopes Google asks for no review, but until it is published only test users can sign in, and Google shows an
"unverified app" notice. A server's redirect URI must be HTTPS. Each server's `APP_URL` must match a redirect URI on
the client exactly (scheme, host, port, path).

#### What happens, step by step

1. The web app (or the phone) asks `GET /api/auth/methods` for the buttons (the phone adds `from=phone`, and gets
   none while the API has no `PHONE_SIGN_IN_SCHEME`).
2. A tap goes to `GET /api/auth/google/redirect` (the phone through its own server, `POST /app/sign-in`, which opens the
   system's browser there). The API keeps a state for 10 minutes and sends the browser to Google.
3. The user picks an account. Google sends the browser to `GET /api/auth/google/callback` with a code. The API uses the
   state once, swaps Google's code for an id_token on the server (the secret never leaves it), checks the token's
   signature, audience, issuer, expiry and `email_verified`, and finds the user by the email.
4. The API sends the browser back with a one-time code (60 seconds, once): to the web app's
   `FRONTEND_URL/login/google#code=…`, or to the phone's `<scheme>://login/google?code=…`.
5. The app swaps it with `POST /api/auth/google/exchange` for the usual session, and the user is in.

#### When it does not work

| What you see | Why, and what to do |
| --- | --- |
| No **Continue with Google** button | `GOOGLE_CLIENT_ID` or `GOOGLE_CLIENT_SECRET` is empty, or the config is cached: `php artisan config:clear`. On the phone, also `PHONE_SIGN_IN_SCHEME` |
| Google says `redirect_uri_mismatch` | The client's redirect URI is not exactly `APP_URL/api/auth/google/callback`: check the scheme, host, port and path |
| Google says "Access blocked" or the account cannot continue | The consent screen is in Testing and the account is not a test user |
| "This Google account (…) has not been invited" | No user has that email: invite it, or the user signs in with the Google account that has their email |
| "Google has not verified this email" | The Google account's email is not verified with Google |
| "Google sign-in did not work. Try again or use your password." | The user is deactivated, more than 10 minutes passed on Google's page, the one-time code was used or late, or Google's answer failed its checks. The API's log says which (`Sign-in with google refused: …`) |
| On the phone, "Google sign-in did not work" before Google opens | The app's own server refused or could not open the browser: `adb logcat \| grep -E "app/sign-in\|Browser"` shows a 419 (`/app/sign-in` not left out of the CSRF check) or `Browser.OpenAuth` not found (the app built without NativePHP's browser plugin). Chapter 10 |
| The browser does not come back to the phone | `PHONE_SIGN_IN_SCHEME` and `NATIVEPHP_DEEPLINK_SCHEME` differ, or the installed app predates the scheme |

`GoogleSignInTest` (API) and `SignInBrowserTest` (phone) check each part; the round trip was tried on an Android
emulator (chapter 10).

A product adds a method in its own module: a class implementing `App\Modules\Kernel\Access\Auth\SignIn\SignInMethod` (`key`, `enabled`, `label`, `redirect($state)`, `resolve($callback)` returning the verified email or throwing `SignInRefused`), tagged in its provider with `$this->app->tag([MySignIn::class], SignInMethods::TAG)`. The button, the round trip, finding the user and the session are the platform's.

### Changing how a user signs in

`PUT /profile/update` changes only the name. A user changes the rest on Profile, each with its own step, so a signed-in browser left open cannot quietly take the account:

- **Email or phone**: `POST /profile/contact` (`field`, `value`, `password`) sends a 6-digit code to the new address, and `POST /profile/contact/confirm` (`code`) saves it. Five wrong codes, or 5 minutes, end the attempt. A phone number needs texts that reach users (the `njiwa` SMS driver; the fixed code in local and e2e), otherwise it is refused and an administrator changes it.
- **Username**: `PUT /profile/username` (`username`, `password`).

An administrator's change in Users saves at once. Either way `SignInDetailsChanges` tells the address the user had: the old email by email (`SignInDetailsChangedMail`), the old phone by text, and a username change goes to the current email.

