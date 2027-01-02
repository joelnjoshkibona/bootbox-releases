# 10 · The phone app

The phone app is its own app (P93): `phone/` is a NativePHP 4 app (its own small Laravel for the phone's work) with its own interface in `phone/ui/src/{app,components,modules}`. It is crafted for a phone (bottom tabs, sheets, the Back key, safe areas, offline notices, push, in-app updates), never a build of the web app. **It shares no code with the web app**: it has its own API client and native bridge (`src/app/lib/api.ts`, `native.ts`) and notifications client (`src/modules/notifications/api.ts`), and a test fails if it imports anything from outside its own folder.

## Modules on the phone

The phone shows only the modules a phone needs; each is a folder under `src/modules/` with the same key as its API module. Generate one:

```
cd phone
npm run make:module -- tasks --label Task
```

```
src/modules/tasks/
  module.ts      defineModule({ key: 'Tasks', routes, menu: [{ key, title, icon, path: '/tasks', perm }], tabs: [{ key: 'tasks', … }] })
  routes.ts      { path: 'tasks', component: () => import('@/modules/tasks/screens/TasksPage.vue'), meta: { perm } }
  screens/       TasksPage.vue (the list, Show more, the round add button) · TasksSheet.vue (new, change, delete) · types.ts
  locales/en/tasks.json · locales/sw/tasks.json
phone/app/Local/Modules/Tasks.php   the phone's rules for a save (the way out, below)
```

`meta.tab: true` shows the bottom bar; `meta.perm` names the permission the screen needs; `menu` puts its link in the drawer (under **Work**, or its own `group`); `tabs` gives it a place in the bottom bar between Home and Alerts (at most three across modules; its route needs `meta.tab` and a `name` equal to the tab's `key`); `quickAdd` puts it in the round **+** in the middle of the bar (one entry goes straight to its page, several open the Add sheet; the page opens its form on `?new=1`, which the generator writes in). What the phone platform still adds, and in which order, is `docs/PHONE_PLATFORM.md`. A module that needs the server (Approvals, Users) says `modes: ['connected', 'sync']`, so an on-the-phone app leaves it out. The router finds the module by itself.

### Lists never cut text (P170)

A row in a phone list (an icon or avatar, a name, a sub line, badges, an amount) never ends in "…": the name, the sub
line and the amount wrap, and a long word breaks where it must (`break-words`; the body says `overflow-wrap: break-word`
for every screen in `phone/ui/src/app/styles/base.css`). A row has no `truncate` and no `line-clamp`, so a notification's body and a
guide's summary show whole; a module that does not want a long text in its rows leaves it out of the row. The same holds
for the rows of a picker (`RecordPick`, `OptionPick`, `AskColleagueSheet`), `SettingsRow`, `LockedField`, the value in a
picker's or the amount's field (it grows past its 36px), the tabs of `Seg` and the cards on Home. A text in a flex row
needs `min-w-0` beside `break-words`, or a long word pushes the row past the screen. Nothing scrolls sideways.

Only the bars keep their line: the top bar (`Header`, a fixed 56px with its actions), a sheet's title and its
sub line (`Sheet`) and a dialog's title. The notice strips above the page (`NetBar`, `CrashNotice`) wrap too. Pills, badges and
buttons stay on one line (`whitespace-nowrap`): their words are short and they never cut. `phone/ui/tests/e2e/lists.spec.ts`
gives a user, a location and a notification very long names and goes through the core lists at 390px; `sync.spec.ts`
does the same for the waiting list.

## A product's own plugins, providers and imports

A product never edits the shell's providers, `composer.json` or build files to add what is its own. A NativePHP plugin
goes in `phone/composer.product.json`: its package under `require`, its service provider under `extra.native-plugins`
(it joins NativePHP's list after the shell's own). `new_product.py --add-plugin product.json <key or vendor/package>`
writes both (chapter 9, "A product's own packages and plugins"). Its own providers go in `phone/config/product.php` <!-- guide-paths: allow (a product writes it) -->
(Bootbox ships none):

```php
return [
    'providers' => [\App\Product\ProductServiceProvider::class], // registered at start-up (a connection of its own, bindings)
];
``` The phone interface imports a plugin's JavaScript from
`vendor/` as `@vendor/<vendor>/<package>/…` (an alias and a TypeScript path, allowed to the dev server).

## Data modes (P102, P104)

Screens read and write through `@/app/data` — `data.list('Tasks', query)`, `data.view`, `data.save`, `data.remove`, `data.action` — never the API directly, so the same screens work in every data mode. A product picks the mode once, `APP_DATA_MODE` in `phone/.env` (`tools/new-product` asks):

| Mode | Where the truth is | Without signal | Sign-in |
| --- | --- | --- | --- |
| `connected` | the API | read-only: what was loaded, under a No signal strip | yes |
| `phone` | the phone's own Laravel and SQLite | everything works; there is no server | none: the app is "this phone", its user may do everything |
| `sync` | the API, with a working copy on the phone | everything works; changes wait in a queue and go when the signal is back | yes |

In `phone` mode nothing can sign the app out: a 401 from any server is logged and ignored, the auth store's `clear()` keeps the phone's token, and the No signal check (`app/lib/connection.ts`, which asks the API when the network comes back) asks nothing, since there is no server. Before, a phone build whose API address pointed at a real server sent that check with the phone's token when the network came back; the 401 cleared the token, every later page change went to a sign-in the phone does not have, and the app stayed on the open page.

### The phone's store

In `phone` and `sync` modes every module's records live in **one generic store** on the phone (`local_records`, the record as JSON), behind `/api/local/{Module}/list|view|save|delete` on the phone's Laravel (`phone/app/Local/`). It answers the same list contract as the API (P87): the 14 filter operators, `search`, sort on any field, pages, `{ data, meta }`. A bare date (`2026-08-05`) is the whole day, as on the server: "after" it starts the next day, "on or before" it keeps its evening. The day is the app's time zone (`config('app.timezone')`), and times are stored in UTC, so set the zone to where the product's users are. So a generated module works on the phone **with no phone-side data code**.

**The way out** (P104): a module that needs more on the phone adds `phone/app/Local/Modules/{Key}.php`:

- `implements App\Local\LocalModule`: `rules($op)` validate a save, `saving($record, $op)` adjusts it (a default, a total). `make:module` writes one with the API's starting rules; keep the two alike.
- `implements App\Local\LocalModuleStore`: the module keeps its own table (its migration in `phone/database/migrations`); the store hands it list, view, save and delete, and two more: `put($id, $record)` keeps a record as it is given, under its own id and version, and `forget()` empties the table. In sync mode the server's changes, **Use theirs** and a discarded change reach the table through `put`, an action's declared changes are laid over its row, and signing out calls `forget`; the Sync page counts its rows, and a backup reads it through `list` and restores it through `put`. The phone still keeps the server's copy of each synced record in `local_records` (what a discarded change goes back to); the screens read the module's table.

### Sync mode

Make the API module syncable (`php artisan bootbox:module Tasks --sync`, chapter 3). On the phone nothing else is needed:

- A change is kept on the phone at once and **queued** (`sync_queue`, in order, surviving the app being closed). New records get a ULID made on the phone.
- **The app syncs** when it opens, when the signal comes back, every 5 minutes, a moment after each change, and on **Sync now**: it sends the queue to `POST /api/sync/push`, then brings `GET /api/sync/changes` until there is no more (`app/sync/sync.ts`; the phone's store decides each record, `app/Local/SyncQueue.php`). The **first sync** after signing in shows its progress and carries on where it stopped.
- **Done**: the server's copy replaces mine. **Conflict** (the record changed on the server too): the Sync page lists it; the conflict screen shows mine and theirs side by side, differing fields in bold; **Keep mine** sends mine again on their version, **Use theirs** drops mine. **Refused** (no permission, invalid): listed with why; **Send again** or **Throw it away** (the record goes back to the server's copy).
- A change from the server never overwrites a record that still has changes of mine waiting.
- Home's **sync line** says when it last synced, what waits and what couldn't be sent. Without signal the strip says to keep working. **Signing out with changes waiting asks first**; signing out clears the phone's copy.
- The shell (organizations, profile, permissions, menus) is remembered on the phone, so the app opens without signal.

### On-the-phone mode

No server and no sign-in. **Data and backups** (the drawer, or Home's line) has **Back up now** (a JSON file of every record, shared to wherever the user keeps it: Files, Drive, WhatsApp), **Restore from a file** (replaces everything, after asking), and the date of the last backup. The file is written and read a line at a time, and it and any kept file over 6 MB go to the app's own server in pieces (`ui/src/app/data/pieces.ts`, `app/Local/Pieces.php`): one message holds 16 MB, and a whole large file in memory stops PHP until the app is opened again. A damaged backup changes nothing, and one from an earlier version is still restored.

An address under another organization (an old link, a wrong one) opens the app's first page: there is no organization chooser here.

## A record's page and its actions (P129)

A row opens the record's page (`/{module}/:uuid`, `screens/{Module}DetailPage.vue` from `npm run make:module`): its name
and status, its facts, its actions and **Edit** (the form sheet; Delete stays there). `RecordPage` draws it and
`useRecordActions` runs the actions the module declares in its `module.ts`, under the same keys as `module.json`
(P84):

```ts
actions: {
  close: { label: 'Close', labels: { sw: 'Funga' }, icon: 'CircleCheck', button: 'header', confirm: true, approval: true, status: 'done' },
  reassign: { label: 'Reassign', icon: 'UserRoundCog', fields: [{ key: 'assignee_id', kind: 'record', label: 'Assignee', module: 'Users' }] },
},
```

`header` actions are buttons on the page, the rest are in More; each shows only with `{Module}.{action}`. `fields` open an
action sheet drawn with the phone's own fields (P124). Connected, an action is sent at once and one that waits for
approval opens the approval gate. In sync mode it is queued like an edit (`op: action` on `POST /sync/push`, run through
the action's own service with its permission, scope and version check): the status it moves to and the fields it sets
show at once, it counts under its module in Waiting to send. Any action, and a delete, may be behind an approval in an
organization (the profile's `waits_for_approval` lists them): its button then says "Request to …", it needs signal and is
never queued, and `data.remove()` asks for the delete instead (`app/lib/removeOrAsk.ts`) and does not come back, so no
screen says "Deleted". Creating and changing wait the same way (`app/lib/saveOrAsk.ts`): `data.save()` opens "This needs approval"
over the sheet with what would change, and ends in `NotSavedYet`, so no screen says "Saved"; once sent, the sheet closes
and its draft goes. In sync mode a save the profile says will wait goes straight to the server, never into the queue; one
switched on since the phone last heard is refused when it syncs, with the reason. With no server, an
action that declares its status or fields is applied on the phone; any other says it needs the server. A module made
before contract 5 takes its page with `npm run make:module -- <name> --catch-up`.

A generated record page's `Card` and `Row` imports sit in the generator's imports slot (contract 14): the generator
writes each only when the page's facts draw it, so a module of a name and long text keeps no unused import (which
failed the phone's typecheck). `--catch-up` moves them into the slot on a page made before; it recognizes a generated
module by its slot markers, and running it again changes nothing.

## Links, a parent's tabs and a document's lines (P130)

**A link to a record made on the phone.** A link (`task_id`, `item_id`) holds the record's server id when it has one, and
its **uuid** until then: `RecordPick` and the phone's store keep whichever there is (`linkOf(record)` in `app/data`). On
`POST /sync/push` the server turns a uuid link into the id, through the model's `BelongsTo` (and a document's lines
through their item); the queue keeps order, so the record it points at arrived first. After the sync the phone keeps the
server's copy, with the id. With no server, links stay uuids.

**A parent's tabs.** A child whose `module.ts` declares `tabOn` shows as a tab on its parent's record page, next to
Details, to whoever may list it:

```ts
tabOn: { Tasks: { key: 'notes', via: 'task_id', tab: 'Notes', tabs: { sw: 'Maelezo' }, labelColumn: 'title', path: '/task-notes', sheet: () => import('./screens/TaskNotesSheet.vue') } },
```

Connected, its rows come from the parent's child routes, the child's own list scoped to the parent (`/tasks/{uuid}/notes/list`, P86); in sync and phone mode from the phone's
copy, by `via` = the parent's id or uuid. **Add** opens the child's sheet with the parent set; the form then hides the
parent's picker.

**A document's lines.** `LinesField` in the form (the item module's catalog through the data layer, so it works in
every mode; one draft, one save; editable only in the document's `editable_status`) and `LinesCard` on the record page
(each item, its quantity and price, then the totals). Each line keeps its item's id, uuid and name, so the page names
it offline. A sync document's lines travel inside its record: the feed sends them with their items, the push sends them
**without a claimed total**, and the server works the totals out (its figures win on the next sync). With no server the
phone's own Laravel works them out on save (`App\Local\LineTotals`, the same maths). A sync document keeps its items on
the phone with their price: `"sync": { "reference": [{ "module": "Products", "columns": ["price"] }] }` (a reference
entry may name extra columns beyond what a picker shows).

**An item sold in parts** (by weight or length) takes up to 3 decimals on the quantity sheet: name the item's yes/no field
that says so, `item-parts="sold_in_parts"` on `LinesField` (a sync document names it in `columns` too), or give
`parts: true` on a catalog item. Any other item is counted whole: 2.5 typed is 2.

**How VAT shows on the phone** follows the web's `DocLines` (new-module.md, "A document with lines"): the module passes
the same props, `prices-include-vat`, `vat-beside` or `no-vat`, to `LinesField` and `LinesCard`, and the same choice to
`documentTop(t, rec, { vatBeside: true })`. With `vat-beside` the quantity sheet, the lines sheet and the record page
show each line's amount before VAT with its own VAT ("VAT 18% · 360"), each rounded per line, and the totals read total
before VAT, VAT, total. With `no-vat` no VAT shows anywhere and the field sends every line with VAT 0. A document whose
mode depends on the record (the model's `lineVat()`) passes it from the record, as the web's page does. With no server,
the module's `saving()` gives the phone's Laravel the same mode, `LineTotals::apply($record, false, LineTotals::BESIDE)`
(or `NONE`, which also keeps the lines at VAT 0), so a document made offline has the totals the server works out once
it syncs. A line made on the web keeps its own VAT rate and discount when the phone changes its quantity.

A module made before contract 6 takes the new slots with `npm run make:module -- <name> --catch-up`.

## Users and approvals

These screens need the server (connected and sync modes). **A Users row opens the user's page** (`users/:uuid`,
`modules/users/screens/UserPage.vue`): the record top with Call and Email, the main role (a sheet, `Users.manageRoles`,
`PUT /users/{uuid}/main-role`), sign-in, their locations and recent activity (`Users.view`: `/users/{uuid}/locations`,
`/users/{uuid}/activity`), Resend invitation for an invited user (`Users.resendInvitation`) and **Remove from the
organization** at the foot (`POST /users/{uuid}/remove-from-organization`). The Owner and yourself are never offered it
(`cannotRemove` in `userBits.ts`). While `Users.removeFromOrganization` waits for approval, the button says "Request to
remove" and goes through `useApprovalGate`; an open request is read back from the gate, so the page says it waits and the
button stays off. Above it, **Send a reset link** (`Users.forceResetPassword`, `POST /users/{uuid}/force-reset-password`)
is never offered on yourself and is off with the server's reason under it (`reset_link` of the user's row); it asks first,
then the page shows Waiting for a new password with when the link went out, the button says "Send the link again", and
the Users row's second line says so. It waits for approval the same way as Remove. A request about a user opens this page
from Waiting.

**Delegations** (`delegations`, `modules/approvals/screens/DelegationsPage.vue`) opens from Profile's Approvals group (row
key `delegations`) and from the Waiting page's header. Asked of you and your open ones come from
`GET /approval-delegations/mine`, which needs no permission. Your ended and declined ones come from the list
(`ApprovalDelegations.list`, filtered `from` = you). The server's states read as Asked, Accepted, Declined and Ended
(`delegationWord`). Ask a colleague (`AskColleagueSheet.vue`, `ApprovalDelegations.create`) asks for every workflow. A
delegation asked of you is also a card on Waiting for you (`DelegationAsk.vue`: Decline, Accept). **My requests** are rows
with the step they are at, and they open the request itself. There the one who asked has Send a reminder now and Cancel
request at the foot.

## Seeing the phone's data (debug builds only)

A **debug build** (`APP_DEBUG=true` in `phone/.env`) has a read-only **database viewer**: Profile › This phone › **Database viewer** starts it and shows a 6-digit code. On a computer:

```
adb forward tcp:8765 tcp:8765      # over USB, then open http://localhost:8765
# or, on the same Wi-Fi, open http://<the address the app shows>:8765
```

Type the code; the browser then lists every table with its row count, and each table's rows with search and pages, and each row in full (JSON pretty-printed). `local_records` is also listed **by module**, with each record's JSON fields as columns. It only reads, and it stops when you tap **Stop the viewer** or close the app.

**A release never contains it.** It is the `packages/devserver` plugin (Kotlin, reading the SQLite file directly). `NativeServiceProvider` lists it only when `APP_DEBUG=true`, so a release build never compiles it. The bundle leaves out `app/Local/Debug`, `packages/devserver` and `vendor/bootbox/devserver` when debug is off (`config/nativephp.php`). Its route exists only in debug. The interface loads its screen and its words only in a debug build (CI checks that a normal build carries none of it). `scripts/release.sh` refuses to run with `APP_DEBUG=true` (`scripts/assert-release-safe.sh`).

Without the viewer, a copy of the database can always be taken from a debug build and opened in any desktop SQLite browser:

```
adb exec-out run-as <app id> cat files/database/database.sqlite > phone.sqlite
```

(The path inside the app can differ by NativePHP version; `adb shell run-as <app id> find . -name '*.sqlite'` finds it.)

### A card on Home

**Home, from the top** (each part shows only when there is something in it for this user):

- **The greeting** on the colored top.
- **Figures**: those the API's modules declare (`dashboard_figures` in `module.json`, chapter 14) come by themselves, with an arrow and a percent when the figure's class also implements `FigureTrend`. One read on the phone itself, so it also shows without a server: `homeFigures: [{ key: 'today', label: 'sales.today', icon: 'Receipt', read: async () => ({ value: 8500, hint: '9 sales', trend: 12 }) }]`.
- **Four round buttons**: `homeActions: [{ key: 'sell', title: 'till.sell', icon: 'ShoppingCart', path: '/till', order: 1, perm: 'Sales.create' }]`; the platform's (Alerts, Users, Settings, Profile) fill what is left.
- **What waits for the user**, then the modules' `homeCards`.


A phone module may put a card on Home: in its `module.ts`, `homeCards: [{ key: 'mywork', component: () => import('./screens/MyWork.vue'), order: 10, perm: 'Tasks.list' }]`. The cards show above the platform's quick ways in, for the users who hold `perm`; a dynamic import loads a card only when Home opens. A card fetches its own data.

### The Design page (debug builds only)

Profile › This phone › **Design** opens the phone's counterpart of the web's `/design`: the shell's pieces that no Bootbox screen uses yet, working with the kit's demo data, so you can try them before you build with them. Steps that matter (a waiting expense swiped to decide, approved with `HoldBtn`; an `AmountField`). A conversation (`MessageBubble` with Sending, Sent, Delivered and Not sent with Retry; `MessageDetails` on a tap; `Composer` with the SIM chip and the SMS parts counter), rows that swipe (`SwipeRow`), a question with one choice (`ChoiceSheet`), a first run that asks for each permission with its reason (`FirstRun`), and a hidden space (`PassphraseFields`, `RecoveryKey` shown once, the passphrase typed into search opens it with `tryOpen`, and leaving the page locks it with `guardHiddenSpace`). The page is a `devOnly` module (`modules/design`), so a release carries none of it; its words are English only, like the web's Design page.

### Replacing a kit module (P106)

A product module can stand in for a kit module with `replaces` in its `module.ts`, as on the web: `replaces: ['Dashboard']`. The replaced module is not loaded (its routes, menu links, tabs, cards and quick adds are gone), and the product module's pages take the same addresses. A product's own Home declares `{ path: '', name: 'home', meta: { tab: true } }`; the bottom bar's Home place then opens it. Kit files stay unedited, so Bootbox's later changes still apply.

### Changing a kit module without replacing it (P143)

The smaller change wins: an entry, then one screen, then the whole module (`replaces`). A module declares, in its own
`module.ts`, what it changes on another's screens (`extendModule`, `phone/ui/src/app/extensions.ts`, as on the web):

```ts
import { defineModule } from '@/app/modules'
import { extendModule } from '@/app/extensions' // not from @/app/modules: a module.ts runs while that file is loading the modules

export default defineModule({
  key: 'Badges',
  extends: [
    extendModule('Users', { list: { columns: { add: [{ key: 'badge', place: 'pill', text: (u) => u.badge }], hide: ['seen'] } } }),
    extendModule('Profile', { rows: { add: [{ key: 'card', section: 'account', icon: 'IdCard', title: 'badges.card', to: '/badge' }], hide: ['log'] } }),
    extendModule('Auth', { signIn: { fields: { add: [{ key: 'till', component: () => import('./TillField.vue') }] } } }),
  ],
  slots: { 'approvals.subject': { component: () => import('./TillSummary.vue'), when: (p) => p.subject.kind === 'till' } },
  screens: { users: () => import('./StaffScreen.vue') },
})
```

- **A Users row** is columns by key: `contact` and `seen` on the line under the name, `role` and `invited` as pills;
  an added one goes on the line (`place: 'line'`) or as a pill (`'pill'`), and `perm` hides it.
- **Profile's rows** have keys (`notifications`, `notificationSettings`, `delegations`, `details`, `password`, `theme`, `language`, `twoStep`, `trustedDevices`, `push`,
  `lock`, `lockChange`, `lockNow`, `health`, `log`, `version`, `debug`, `design`, `updates`, `bundleReset`, `help`, `licenses`,
  `switchOrganization`, `signOut`); an added row comes at the end of its section (`alerts`, `look`, `security`,
  `thisPhone`, `account`), with `to` (a path) or `run`.
- **Sign-in fields** get `v-model` and `error` and go to the API as `extra`, as on the web (its `LoginService::checkExtra`).
- **Named places**: `signIn.below` and `approvals.subject` (`<ModuleSlot>`).
- **One screen** drawn instead, by its route's name (`screens`); a name no route has fails at start.
- **Updates off**: updates are the PhoneReleases module's. With `replaces: ['PhoneReleases']` nothing asks for a
  version, and the sign-in card, Check for updates and Profile › Updates are gone.

### Your account on the phone

Profile's **Account** rows (Your details, Password) and **Security** rows (Two-step verification, Trusted devices) are
the Auth module's (`src/modules/auth`: `DetailsSheet`, `PasswordSheet`, `TwoStepPage`, `TrustedDevicesPage`; the rules in
`pages/account.ts`), so they exist only with a server. They reach it through the backend adapter's `account` part
(`app/backend`), the same calls as the web's Profile; a product's own backend may leave it out and Profile shows none of
them, and two-step and trusted devices also need its `twoFactor` capability.

- **Your details** saves a new name at once; a new username, email or phone asks for the password, and a new email or
  phone changes only after the 6-digit code sent to it is typed (one of the two at a time).
- **Password** says the server's rules (the length from the profile) and the server signs out the other phones and browsers.
- **Two-step verification** sets an authenticator app up on the same phone: the key with Copy, and Open in authenticator
  app, the server's `otpauth://` link opened by the system's link opener (`openOutside()` in `app/device/share.ts`, the
  browser plugin's `Browser.Open`); the QR only when asked, for another device. The recovery codes show once, with Copy
  and Share (`shareText()`, Android's share list). Stop using the app is not offered while the organization requires
  two-step verification (`require_2fa` on the profile).
- **Trusted devices** marks this phone: a sign-in that remembers the device keeps the row's id with its token
  (`device_id` in the session answer). Forget all others forgets each other row and keeps this one; forgetting this
  phone forgets its token too.

**An organization that requires two-step verification.** While its profile says `two_step_owed` (the organization
requires it, the user signed in with a password and has no authenticator app), the router sends every page of that
organization to the setup step, `/setup-two-step/:org` (`TwoStepRequired.vue`): a full screen on `AuthShell`, with no
bottom bar or menu, the same setup as Two-step verification (`useTwoStepSetup` and the `SetupKey` and `RecoveryCodes`
pieces), and only Sign out and Open another organization (when the user has others) leading away. I have saved them goes
on to the page that was asked for. Any answer `403` with `reason: "two_step_required"` (`apiHooks.onTwoStepRequired`,
`app/lib/twoStepOwed.ts`) brings the step too, whatever screen asked, so switching the requirement on reaches a user who
is already in. With no server (phone mode) or no signal the app goes on as before: the requirement is the server's.

### Sign in with Google on the phone (P146)

The server's side, the Google client and the step-by-step round trip are in chapter 5 ("Setting up Google sign-in").
What the phone adds:

- **Its deep link.** `NATIVEPHP_DEEPLINK_SCHEME` in `phone/.env` is the same word as `PHONE_SIGN_IN_SCHEME` in the
  API's `.env`: `bootbox` in Bootbox, a product's slug without hyphens in a product (`product.json`'s `scheme`; chapter
  5). The scheme is written into the Android app when it is built: change it, then build. While either is unset the
  phone shows no sign-in method.
- **The system's browser.** A provider refuses to sign in inside a web view, so a tap asks the app's own server
  (`POST /app/sign-in`, `SignInBrowserController`, which builds the API's address itself from `BOOTBOX_API_URL` and the
  method's name, and opens nothing else) to open the system's sign-in browser at
  `…/auth/<method>/redirect?from=phone`. That browser is NativePHP's browser plugin, `nativephp/mobile-browser`, in the
  phone's own `composer.json` and `NativeServiceProvider::plugins()`; without it a tap does nothing (the log says
  `Browser.OpenAuth` not found). `/app/sign-in` is called by the interface's own `fetch`, which carries no session
  token, so it is left out of the CSRF check (`bootstrap/app.php`, as `/app/share-file` is); a 419 there means it is not.
- **The way back.** The API sends the browser to `<scheme>://login/<method>?code=…`; Android opens the app, which shows
  `/login/<method>` (`SignInMethod.vue`) and swaps the code for a session. A deep link keeps no address fragment, so the
  one-time code travels in the query here; it is still good for 60 seconds and once only.

**Trying it on an emulator** against a local API:

1. The API on port 8000, with the Google client's redirect URI `http://localhost:8000/api/auth/google/callback`
   (`APP_URL=http://localhost:8000`), `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and `PHONE_SIGN_IN_SCHEME` set, and a
   user whose email is your Google account's (a test user on the consent screen).
2. `NATIVEPHP_DEEPLINK_SCHEME` in `phone/.env`, the same word (both examples ship `bootbox`).
3. `npm run emulator -- connected http://localhost:8000/api` in `phone/`: it builds the debug app against that API,
   runs `adb reverse tcp:8000 tcp:8000` (so `localhost:8000` on the emulator is your machine's, the address Google
   sends the browser back to) and installs it. NativePHP refuses to build for Android inside WSL (it reads
   `/proc/version`): there set `NATIVE_ARTISAN` (`phone/README.md`, "Under WSL").
4. Tap **Continue with Google**, pick the account, and the app opens signed in. The API's log shows
   `auth/google/redirect`, `auth/google/callback` and `auth/google/exchange`; on the phone,
   `adb logcat | grep -E "app/sign-in|Browser"` shows the sign-in step and the browser opening.

On a real phone the API is a server with HTTPS: its `APP_URL` is on the client's redirect URIs, and the phone's
`BOOTBOX_API_URL` names it.

### Forms opened with settings (P153)

A module declares its form in `module.ts`, with the fields a form may fix and the module whose records each holds (the
API's `form_context` in its `module.json` names the same fields):

```ts
forms: { create: { component: () => import('./screens/TasksSheet.vue'), title: 'tasks.new', fixable: { location_id: 'Locations' } } },
```

Any screen opens it with the settings of a form opened from elsewhere (fill, lock, hide or disable fields, its title, what happens after saving; P100), `openForm('tasks.create', { prefill, lock, hide, disable: { field: why }, title, after })`
(`phone/ui/src/app/forms.ts`), and so does a link: `/{org}/tasks?form=tasks.create&lock[location_id]=<uuid>&after=open`,
which a notification's `action_url` may be. The shell's `FormHost` draws the module's sheet with `context`; Save does
what `after` says (stay: the sheet again, empty; open: the new record's page; back: closed). A sheet takes the settings
in three places:

- `applyContext(props.context, { name, location_id, … })` when it opens: prefill, then the fixed values;
- each field inside `<FormField name="location_id" :label :context>`: locked, a LockedField ("Fixed for this form");
  hidden, not drawn; disabled, grayed with why;
- `data.save(module, record, undefined, parent, savedContext(props.context))`, then `emit('saved', record)`.

A lock or a hidden value is checked where the data is. Connected, the module's `GET /{module}/create/check` before the
sheet opens and its create on save (a changed fixed field is a 422). On the phone and in sync, it must be a record in
the phone's copy (`data.view`); one that is not is a toast and the plain form. In sync the queued create keeps the
settings (`sync_queue.context`), and the API's push checks them as the create would (`SyncPushService`, from the sync
entry's `form_context`): a change that breaks them comes back refused with why, like any refused change. The Tasks
example's sheet shows all of it.

`npm run make:module` writes all of it (since generator contract 16): the sheet's `context`, `applyContext`, `savedContext`,
`saved` and title, each field in a `FormField`, and the `forms` declaration with an empty `fixable`. With `--generated`
two of them are slots, `context` (the fields given to `applyContext`: the form's own, the workflow status left out) and
`forms` (the declaration, its `fixable` naming the link columns), and `Label` goes in the sheet's imports slot, written
only when a field draws one (the status). A module made before contract 16 takes them with
`npm run make:module -- <name> --catch-up`; a hand-written sheet that does not match is named, to add by hand.

Since contract 17 the sheet's buttons use `useWaits('Tasks', () => !!props.row)`: `waits.save ?? t('tasks.save')` says
"Request to save" while saving waits, and Delete goes straight to the approval instead of asking "Delete?" first. The
record page gives `RecordPage` a `top` from its setup slot (`const top = undefined`, or for a document with a total
`const top = computed(() => documentTop(t, rec.value))`, its total shown large). `--catch-up` adds both to an older module.

### Create from a picker (P169)

Every `RecordPick` sheet ends with a fixed row under its results: **+ New task** with nothing typed (the form's title),
**+ Create "Count the shelves"** with text typed. Tapping it closes the picker's sheet and opens the module's create form
as a sheet on top of the form the picker is in (`openForm(id, { after: 'pick' })`, `openPickForm` in
`phone/ui/src/app/forms.ts`, drawn by `FormHost`). The typed text fills the module's name field and the picker's
`createLock` fields are locked. Save closes that sheet and picks the new record in the field that asked, and only there:
its save is announced with the form as `by`, and another picker of the module on the screen only sees the record in its
list. The form underneath keeps every value. Back or Close closes the sheet on top alone and leaves the field as it was.
A create that waits for approval says "Request to create", and once sent the toast says the record can be picked once it
is approved and the field stays as it was. A refused save (a 422) keeps the sheet open with why.

A module needs nothing for this beyond its `forms: { create }` (which `make:module` writes). The row shows when:

| Case | The row |
| --- | --- |
| The user holds the form's permission (`{Module}.create`, or the form's `permission`) | shown; the server checks again on save |
| Without it, or while viewing as someone | not shown |
| `module="Users"` | never: inviting needs an email, a role and a location |
| `:create="false"` / `create="suppliers.create"` | not shown / that form instead of the module's own |
| The picker is inside a form opened from a picker | not shown (one level deep) |
| The picker has `filters` and no `createLock` | not shown: the new record might not be one the picker lists |

```vue
<RecordPick v-model="client_id" module="Clients" :label="t('projects.client')" :filters="{ status: { operator: 'eq', value: 'active' } }" :create-lock="{ status: 'active' }" />
```

The typed text goes into the form's `nameField` (`forms: { create: { …, nameField: 'title' } }`), else into the column
the picker names its records by (`label-column`, `name` by default). The sheet on top keeps its own draft (`<key>.picked`),
so it never offers, or forgets, the draft of the form underneath (a new location from the Parent picker of a new one).

**Offline.** On the phone and in sync, the create saves into the phone's copy (in sync, into the queue too) and the field
picks it at once by its uuid (`linkOf`). The queue sends in the order the records were made, so the new record goes
before the record that points at it, in the same push, and the server turns the uuid into its id (`SyncRecord::fromPhone`,
through the model's `BelongsTo`). A `createLock` that points at a record must be one in the phone's copy, as any lock.

`tools/examples/check.sh` tries the row on the emulator in each data mode (`tools/examples/task-notes/phone-example-create-from-picker.spec.ts`):
a task made from a new task note's Task picker is picked in the note, which keeps its text; Back on the form on top
leaves the field empty; in sync, both are made without signal and the server's note points at the server's task.

### Changes refresh what is open (P169)

The phone has the web's signal under the same names (`phone/ui/src/app/dialogs/`):

```ts
announceChange({ module: 'Tasks', id: uuid, change: 'created' | 'updated' | 'deleted' })
const stop = onChange('Tasks', (c) => …) // stops by itself when the component goes
```

Every successful write through the data layer announces itself (`data.save`, `data.remove`, `data.action`, connected or
on the phone), a request approved and carried out announces its record, and in sync mode so does every record the sync
brings: the server's copy of what was sent, and what the pull put in the phone's copy (the phone's store says whether it
was created, updated or deleted; many of one module at once are one change to the module). A save that became a request
for approval announces nothing.

What listens, with no code in the module: a list (`usePagedList`, by the module key or the API path it reads) reads the
pages it had again without its skeleton, so the scroll, the quick tab and the filters stay; a record page (`useRecord`,
whose `data.view` names the record) reads it again quietly; an open `RecordPick` sheet reloads; a parent hears its
children: a module's `refreshes: ['Tasks']` in `defineModule`, and a module with a `tabOn` tab says it already. Tab
counts come with the list. A form is never overwritten: a sheet with a draft of a record (`<module path>.<uuid>`) whose
record the sync changes while it is open keeps the user's values and shows "Someone changed this record while you were
editing. Your changes are kept, and saving puts them over that change." (`DraftBanner`).

### Opening a record, and links (P169)

`openRecord('Tasks', uuid, tab?)` opens the record's page, `/{org}/tasks/{uuid}`, with that tab chosen (`?tab=notes`; a
tab the user has not is Details). `linkTo` builds the web's links, never a new shape, with the product's host or scheme in
front so the link opens the app: `NATIVEPHP_DEEPLINK_HOST` gives `https://<host>/…`, else `NATIVEPHP_DEEPLINK_SCHEME`
gives `<scheme>://…` (`scripts/build-web.sh` bakes both in):

```ts
linkTo({ form: 'tasks.create', lock: { location_id: uuid }, title, after: 'open' }) // …/kilima-retail/tasks?form=tasks.create&lock[location_id]=…&ftitle=…&after=open
linkTo({ record: 'Tasks', id: uuid, tab: 'notes' })                             // …/kilima-retail/tasks?open=tasks/<uuid>/notes
```

A link with `?form=` opens the form (above); one with `?open=` (the web's record dialog) opens the record's page.
`linkPath(target)` is the same without the host, for the app's own router. A link has no `after: 'pick'`.

### Steps that matter: press and hold, the amount pad, a swipe that decides (P154)

Three controls in `src/components/ui/`, for a screen where a tap moves money or decides for someone:

- **`HoldBtn`**: press and hold confirms a step that moves money or cannot be put back.
  - Use it for paying, approving an expense, or marking something paid: `<HoldBtn :label="`Hold to pay ${amount}`" :ask="{ title, text, action }" @done="pay" />`.
  - It is 48px high, since a finger stays on it; other buttons keep 36px.
  - A bar fills the button in 0.9 s, then `done` fires with a short vibration. No dialog follows.
  - Anything else asks first: a tap, letting go early, Enter or Space, or a screen reader's activation opens the yes-or-no dialog in `ask` (required), and its action fires `done`. So nobody has to hold.
  - Sliding the finger off the button changes nothing.
  - If `label`, `ask` or `disabled` changes meanwhile, the hold ends and the dialog closes, so a changed amount is never confirmed. Put the amount in `label` and `ask`.
  - A step that can be put back takes Undo on its toast instead.
  - It was tried with TalkBack on the emulator: a double-tap opens the dialog, and a double-tap held for 0.9 s confirms. Try it on a real phone before your product's first real payment.
- **`AmountField`** and **`AmountPad`**: money is typed on the pad, never the system keyboard.
  - `AmountField` shows the grouped amount; a tap opens the pad in a sheet with **Use this amount**: `<AmountField v-model="amount" label="Amount" currency="TZS" :max="owed" />`.
  - The pad has keys 1 to 9, 000, 0 and delete, and groups the figure as it is typed.
  - It takes whole amounts, up to twelve digits. A keyboard's digits and Backspace work too.
  - Above `max` it says "At most …" and Use this amount stays off.
- **A `SwipeRow` side is an action or a decision.**
  - An action runs when let go, as before: archive, mark read, with Undo when it can be put back.
  - A side with `decides: true` springs back and emits `decide(side)`: open the decision's sheet there, and let the sheet write. Letting go never does.
  - Approve, decline, pay, and anything that moves money or cannot be put back, must be a decision.
  - `tone: 'success' | 'destructive'` colors the side.
  - Every side must still be in the row's menu or on the record.

The Design page shows all three. A waiting expense swipes to Approve or Decline, which opens its sheet, and approving is a hold. An amount field opens the pad.

## The app log, the screen edges and the keyboard (B4)

These come from the shared plugin `blutrixx/nativephp-device-utils` (the interface talks to its native functions through `nativeCall`; nothing is copied).

- **The app log.** Native code keeps a text file on the phone (three files of 400 KB) that works when the web view or PHP is dead, writes the start line itself (`start 0.3.1 (build 12), Android 12, Telpo M1K, en-GB, Africa/Dar_es_Salaam`) and records crashes. In the interface, `appLog.info('area', 'message')` (also `debug`, `warn`, `error`; `app/device/log.ts`) writes a line; JavaScript errors and unhandled rejections are recorded by themselves (each with its error's name, its message and up to 15 places it passed through, such as `Error: no message at load app-1a2b.js:1:2345`; text in quotes and long numbers in the message are masked), and so are the errors and warnings the app writes to the console, where Vue reports a screen that failed to draw; PHP exceptions are recorded by the plugin. **Never write personal content** (names, notes, amounts, PINs, tokens, places): times, counts, codes and names of processes only, because the user exports this file and shares it. The app writes the update checks, lock changes and screen-edge changes, and follows the user around the app: every page change by the page's name (`D nav sms-thread → home`, never an id or words), what each Back press did (`D back one page back`, `to the first page`, `closed a layer`, `leaves the app`), a page change a guard stopped (`W nav … stopped by a guard`) or that failed (`E nav to … failed: …`, a router failure with its kind and target), and every refused request (`W auth 401 from /path`). A shared log then shows the way to a stuck screen.
- **Requests.** `api()` writes one line for each request: `I api GET /tasks/{id}/view 200 340 ms, request 7f3c9a1e`, with `no connection` in place of the status when there was no answer. Ids, codes and tokens in the path become `{id}`; the query and the body are never written. A request that keeps succeeding is written three times, then every tenth. The request id goes to the server as `X-Request-ID`; the server logs the request under it (Logs › Requests and Errors) and answers with it. When the server fails (5xx), the message or the failure card shows it as **Reference 7f3c9a1e**, so a user can read it out. A backend of the product's own (`contextHeaders`) gets no such header. **Deploy the server before the app**: an older server refuses a header it does not know, and the app could not reach it.
- **Reading an error's places.** `npm run release` keeps the release's source maps on the machine that made it (`~/.bootbox-source-maps/<app id>/<version>-<build>`, or `BOOTBOX_SOURCE_MAPS`), never in the app. Back that folder up: without it a release's errors cannot be read. `npm run trace -- 1.2.0-7 "<the error>"` (or `< exported-log.txt`; a bundle update is `1.2.0-7-bundle2`) turns `app.js:1067:48627` into `ui/src/app/main.ts:37`.
- **The Logs sheet** (Profile › App log): how many entries and errors; filter chips with counts for **level**, **day** and **area**; lines grouped by day (time, level, area, message); **Clear** (asks first) and **Export and share** (a text file in Downloads and Android's share sheet: nothing is sent unless the user chooses where). Outside the phone app the same lines are kept in memory, so the screen works in a browser and in the tests (Export needs the phone). While the sheet is open it refreshes itself every 3 seconds (P72, kit 1.35.1): first the steps modules register with `onBeforeExport(fn)` bring in what native code kept apart, then the log is read again, so a line written while the user watches shows up. It polls rather than streams, and stops when the sheet closes.
- **Closed unexpectedly.** On the next start after a crash the strip *"<App> closed unexpectedly"* offers to export the log (native tells the page once).
- **Error reports.** You choose how an error in the app reaches you, in `phone/.env`, when the app is built:

  | `APP_ERROR_REPORTS` | After an error | Profile shows |
  | --- | --- | --- |
  | `manual` (default) | Nothing is sent. After a crash the app offers to export the log, and the user sends it to you | "Nothing is sent unless you share it." |
  | `ask` | The first error asks once, "Send error reports?"; nothing is sent before a yes | A switch, which also deletes the reports still waiting when it is turned off |
  | `automatic` | The report is sent without asking | A line that says so, always |

  A report is one error line of the app log with the app's version, the phone's model, the open page's name, the request id and the last 200 log lines. It names no user and carries no sign-in. It goes to the app's own server (`POST /api/app-errors`) and shows in **Logs › Errors**, module "Phone app"; the platform's developer gets the same notice as for a server error. It waits on the phone while there is no connection; the same error goes once a day with how often it happened, and at most 20 reports a day leave a phone. `APP_ERROR_REPORT_URL` (https) sends them to another address, such as a Bootbox server of yours that allows the app's origin: an app whose data stays on the phone needs it for `ask` and `automatic`, and the build stops without it. So does an app on a backend of its own, which stays `manual` otherwise.

  With `ask` or `automatic`, say so in your privacy policy and in the store's data form. A report is only as clean as the log: **never write personal content to it**. Code: `app/device/reports.ts`, `ReportsAsk.vue`.
- **The screen edges.** The web view cannot see the system bars, so the plugin is asked (`DeviceUtils.GetInsets`, which counts the bars even while they are hidden: asked while the lock screen is up the answer used to be 0 and the tab bar sat under the buttons) at 0, 0.5, 1.5 and 4 seconds and again whenever the page is shown, gets focus or is resized. The answer goes into `--sa-top` and `--sa-bottom`, which every screen already uses, and each change is logged (`insets top 24, bottom 48`).
- **Back.** The page takes the phone's Back key over (`DeviceUtils.SetBackIntercept`, asked by `app/lib/phoneBack.ts` as the app starts): each press arrives as the `BackPressed` event and closes the open sheet or menu, else goes back one page, else (nothing behind) follows the page's Back arrow, else goes to the organization's first page (`/{org}`, a menu page such as Settings included), and only on the first page shows "Press back again to leave"; a second press puts the app in the background. So the first page is always the last before leaving, wherever the app was opened. NativePHP alone decides from the web view's history, which skips pages opened without a tap (by a notification): Back then closed the app's screen with the page still running inside it. Without the plugin the old history guard still works.
- **The focus.** A screen reader's cursor follows the focus, so a layer takes it when it opens and gives it back when it closes: `Sheet`, the menu, the search, the yes-or-no dialog, the lock, the first run and the update-required screen do this through `app/lib/useLayerFocus.ts`, which also keeps a keyboard's Tab inside. A layer of your own needs `useLayerFocus(isOpen, element)`, with `role="dialog"`, `aria-modal="true"`, a name and `tabindex="-1"` on the element. Toasts are still read out while one is open.
- **The keyboard.** While a text field has focus the plugin says how much of the screen the keyboard covers (`DeviceUtils.GetKeyboard`); it goes into `--kbd`, a `Sheet` rides at `bottom: var(--kbd)` and is never taller than what is left above it, and the field is scrolled into view (`block: 'nearest'`). `--kbd` is only what the keyboard still covers: its height less what the page or the visible area already gave up. Android 15 and 16 draw edge to edge and do not resize the window; their web view shrinks only the visible area. `index.html` asks for `interactive-widget=resizes-content`, and where the web view ignores it `#app` and `#phone-layers` are fixed over the visible area (its offset and height) while it is shorter than the page, so the header stays on top; `--kb-open` is `1` then and `0` otherwise.
- **Help and guides** (Profile › This phone, and the menu's foot; kit P165): the user guide's articles that have a section `## On the phone`, each its first paragraph, that section and See also, with Everything you can do first. `tools/help/build.js` writes them into the app (`ui/src/app/help/articles.json` and `shots/`), so Help opens with no signal and in on-the-phone mode. A guide of a module the backend lacks (approvals, notifications) is left out, as its screens are. How to write a phone section: `docs/help/README.md`.
- **Open-source licenses** (Profile › This phone): the packages and fonts in the app, each with its license text, as their licenses ask. The build makes the list (`ui/build/licenses.ts`) from the files it built and the PHP packages Composer installed, without the development ones and the product's own (`proprietary`). A package that brings no text stops a release build and is named: put its text in `phone/licenses/<vendor>__<package>.txt`, or `<vendor>.txt` for all of a vendor's. What Android's own build adds to the app (AndroidX, PHP itself) is not in the list.
- **The colored top** (Home, Profile, the menu's head, sign-in, a record's card) is `class="top"`: a deep shade of the accent, `--top`, made from it by `topShade` (`accentCore.ts`), so it follows the organization's color and white text on it always reads. Never write a color of its own for it. The strip under the phone's clock stays plain, because Android draws the clock for the theme.
- **A record's top** (`RecordTop`, drawn by `RecordPage`) shows the name and the status with nothing said. `RecordPage`'s `top` adds to it: `:top="{ label: t('sales.total'), amount: money(rec.total), sub: day(rec.sold_at), facts: [{ icon: 'Wallet', text: rec.method }], actions: [{ key: 'call', icon: 'Phone', label: t('sales.call'), run: call }] }"`; `#lead` replaces the icon with a picture.
- **A first start cut short.** NativePHP unpacks an install or an update, marks it as unpacked and only then runs the migrations. An app closed in between would have no tables until the next update, so the phone's Laravel looks for migrations that were not run each time it starts, and runs them (`app/Local/PendingMigrations.php`). A module's or a product's own migrations are included when its provider loads them.

## Drafts that survive a kill (B5)

A form that opens in a sheet keeps what the user types. Android can kill the app while a picker or the camera is in front, and a half-written form must not be lost. `useDraft` (`app/draft/useDraft.ts`) does it:

```ts
const draft = useDraft({ key: () => 'tasks.new', open: () => props.open, get: () => ({ name: name.value }), apply: (p) => { name.value = p.name } })
// <DraftBanner :draft="draft" />  at the top of the sheet;  await draft.done()  after a successful save
```

- The form is saved to the phone's own database (`/api/local/drafts/{key}`, in every data mode) half a second after typing stops, and at once when the app goes to the background. Nothing is saved until something changes from how the form opened, and an emptied form forgets its draft.
- The next time the form opens, a banner says **Unfinished draft · Continue · Discard**. Continue puts it back; closing the sheet without saving keeps it.
- Saving the form for real calls `draft.done()`; **signing out forgets every draft** (what the last user left half typed is not the next user's).
- One draft per key: `tasks.new`, `tasks.<uuid>` (an edit), `users.invite`. A draft is plain JSON up to 64 KB: never a secret. The phone module generator (`npm run make:module`) already does all of this in its form.
## Reminders and Background health (B5)

Reminders come from the shared plugin `blutrixx/nativephp-alarms` (Android's `AlarmManager`: they fire with the app closed, and come back after a restart). A reminder is a **list of times**: Android is given the first, and arms the next itself.

- **A module's reminders.** In its `module.ts`: `reminders: { family: 'tasks', plan: async () => [{ id: 'tasks:POS-12', title: 'Count the shelves', body: 'Due today', times: [epochSeconds, …], url: 'myapp://tasks/POS-12', snooze: 10 }] }`. The app asks for the **whole plan** when it opens and each time it comes back to the front (`app/device/remindersSync.ts`); the phone schedules those and **cancels that family's others** (`POST /api/local/reminders/plan`), so a deleted record leaves no reminder behind. If a plan cannot be built (no signal), the phone keeps the reminders it has. Past times are skipped; `screen: true` rings like an alarm over the lock screen.
- **Background health** (Profile › Background health, phone app only; P119) lists **the checks the modules supply**; the screen knows no plugin. A phone module whose work runs with the app closed declares `health` in its `module.ts`: a `HealthSource` (`app/device/health.ts`) whose `read(t)` returns its checks in order, each with an icon, a title, why it matters, whether it is fine, **what it is now in words**, and the **one action that fixes it** (or reviews it when fine); `extra` is drawn under the checks (what it runs, test buttons); a lower `order` comes first. The reminders' checks (**Notifications**, **Alarms and reminders** on Android 14 and above, **Battery**, and **Auto-start** on the makers that keep their own list) are one source, ordered last, with what runs under them (the last reminder that fired, the next one, **Test reminder**, **Test alarm**); they are there **only when a module declares `reminders`** (`app/device/healthSources.ts`). With no source the screen says there is nothing to check. Each card has an **OK** or **Needs attention** pill, *Now: …*, and its button; coming back from Android's settings or one of its dialogs (visibility **and** focus) checks again, and the lock does not fire on that return. The Profile row shows how many checks need attention.
- **Auto-start** is one shared card for every module (`autostartCheck`): the path in words (on Transsion: Phone Master › Toolbox › Auto-start management), **Open settings** and **I allowed it**, kept for the installed build only (an update can reset the maker's list), with **Not allowed? Ask again**. A module that can tell passes `proven` (it started by itself after the last restart) or `disproven` (the phone restarted after the confirmation and it did not), which withdraws the confirmation.
- **Phones that drop alarms.** Infinix, Tecno and itel drop a reminder for a closed app unless it is allowed in Phone Master › Auto-start management. Background health points there; it is the plugin's documented limit.

## Where this phone was: location recording and the trail (P73, P77)

An optional platform module (`src/modules/trail`, key `LocationTrail`) that records where the phone goes and shows
one day at a time on a map. **It is off**: most apps never record location, and an app that carries the location
plugin declares background location, which Google Play asks about. A product switches it on in three steps:

1. `python3 ../bootbox/tools/new-product/new_product.py --add-plugin product.json geo-location`: the package
   (`blutrixx/nativephp-geo-location` 1.2 or later) and its provider into `phone/composer.product.json`, and
   `APP_LOCATION_TRAIL=true` into `phone/.env.example`;
2. `composer update blutrixx/nativephp-geo-location` in `phone/`;
3. `APP_LOCATION_TRAIL=true` in `phone/.env`. `scripts/build-web.sh` bakes it in as `VITE_LOCATION_TRAIL` and refuses
   when the plugin is not in `composer.product.json`. Without it the module is left out (`enabled: false`) and a build carries
   none of its pages or the map library; `/api/local/trail/*` answers 404.

How it works:

- **Recording** is the plugin's foreground service (Android shows its notification while it runs, in the user's
  language), with the app closed too; it resumes after a restart. Before Android 12 it listens to GPS and to the
  network provider together. The phone's Laravel (`app/Local/Trail/Trail.php`) asks the plugin through
  `LocationSource` (`GeoLocationSource`; tests bind their own), so the code runs the same without the plugin
  (`installed: false`) and in a browser (`on_device: false`).
- **Permission** is asked from the screen, after an explanation of what is recorded and that it stays on the phone (the
  disclosure Google Play requires): first location, then "all the time" (a dialog on Android 10, the app's Settings page
  from 11). The screen and Background health read the state again when the user comes back.
- **A run** (when the app opens or comes back, and when the map opens) reads the plugin's buffer, drops fixes less
  precise than `APP_LOCATION_MAX_ACCURACY_METERS` (150) and far fixes of a phone whose motion sensors felt nothing,
  stores the fixes and works out the **stops** (stayed within `APP_LOCATION_STOP_RADIUS_METERS`, 100, for at least
  `APP_LOCATION_STOP_MINUTES`, 5; a still phone writes nothing, so its silence counts) **in one transaction**, and only
  then frees the buffer: a failed run keeps nothing half-done and reads the fixes again. Recording the user wanted is
  started again if Android stopped it.
- **The trail stays on the phone** (`trail_fixes`, `trail_stops`) until the user deletes it (**Delete the trail**, with a
  confirmation) or signs out of this phone (`onSignOut`: the trail goes and recording stops). It is never sent and never
  in a backup file.
- **The map** (`Where this phone was` in the menu, under You) is Leaflet with OpenStreetMap pictures: no account, no key,
  only the pictures come from the internet, with **© OpenStreetMap contributors** on the map. One day at a time in the
  phone's time zone (the arrows stop where the trail begins), with the path, the stops, the start and the last point,
  the day's distance and its stops listed. It says so when the pictures cannot load (no network: the path is still
  drawn) and when there is no trail yet. Colors come from the theme through classes (`hsl(var(--primary))`); in dark
  mode the picture pane is inverted.
- **Background health** gets the trail's checks once recording is on: location, all the time, location switched on,
  the notification (Android 13 and up), and the battery and auto-start unless a module's reminders already show them.
- **The log** says when recording started, stopped or resumed and how many fixes each run read, kept and dropped,
  **never a position** (P72).
- **Judge it on a phone that is carried outdoors.** Indoors a phone often gets no fix, and a POS terminal has no
  position source at all.

## App lock (P65)

An **organization setting**, off by default: Settings › **Lock the app** (off, 1, 5 or 15 minutes), on the website and on the phone. The phone reads it with the organization (`app_lock_minutes` in `GET /organizations/mine`). When it is on:

- The first time, the user **chooses a four-digit PIN** (typed twice). It is hashed on the phone (`local_meta`, the app's private database) and never sent anywhere.
- The app **locks after that long away** (the clock starts when the app goes to the background) and **always when it was closed** (a cold start counts as away).
- The lock screen offers the **fingerprint first** where the phone has one (the `packages/biometric` plugin: Android's own prompt), and the **PIN pad always**. Five wrong PINs sign out and forget the PIN.
- **Sign out is always on the lock screen**, and wipes the phone. Signing out anywhere forgets the PIN, so the next user chooses their own. Profile shows who set the lock, and has Change PIN (asks the current one) and Lock now.
- **It is only for being away.** When the app itself puts something of the system in front (the update installer, a share sheet, a camera or file picker), call `skipNextLock()` (`app/lock/lock.ts`) first: the return from it does not lock (the skip lasts two minutes unless you give it longer).
- It runs in the phone app. In on-the-phone mode there is no organization, so no lock. In a browser it is off, unless the build sets `VITE_LOCK=1` (the browser tests do).

## Updates (P79)

The phone updates itself with the shared `nativephp-mobile-updater` plugin (taken from GitHub at a tagged version, not copied). Where the newest version is read is chosen when the app is built (`VITE_UPDATE_SOURCE`, set by `scripts/build-web.sh`):

- **`server`** (the default): the API's Phone releases module, `GET /api/app/version`, through the backend adapter (P117). It answers `latest`, `minimum`, `url`, `apk_url`, `size`, **`sha256`**, `version_code`, `minimum_code`, `released_at` and the changelog.
- **`feed`** (when `APP_UPDATE_FEED` is set in `phone/.env`, and always in on-the-phone mode): a public download page's `latest.json` (`{ app, versionCode, versionName, minimumCode, apk, sha256, size, date, notes, changes }`), read by **the app's own Laravel**, never by the interface: `GET /api/native/update/check` answers a state (`off`, `current`, `available`, `required`, `offline`, `error`), the installed and newest versions and the changes, **never the APK's address or its SHA-256**; `POST /api/native/update/download` reads the feed again and hands its own address and hash to the plugin; `cancel` and `install` pass through. The feed is checked: it must name this app, carry positive integer `versionCode` and `size`, a 64-hex `sha256`, and https addresses (plain http only on a local or testing build). `App\Update\UpdateFeed`, `Native\UpdateController`, `config/app-update.php`.

Either way:

- **Codes decide, never names** (P67): a lower name with a higher code is newer, and Later is remembered by version code.
- **When it asks:** 8 seconds after launch (the phone's own server answers one request at a time, and the check goes over the internet, so at launch it would hold back the first screen's own reads), every hour while open, and when the app comes back after more than 15 minutes; never from a cache.
- **What users see:** one short **offer** at the first calm moment of a launch ("Bootbox X is ready", the release's summary, "It is N MB. Your data stays.", **Later** and **Update** side by side), registered in every data mode; the first launch of a newer version says "Updated to X" with what changed. Later puts that version off; the dot on the avatar and the **New** badge on Profile › Updates bring it back. **Profile › Updates** (after App version) says where things stand ("Bootbox X is ready", "Update needed", "Bootbox is up to date" after a check, or the download's progress) and always opens the update page, which checks as it opens. **The update page is one card**: the step's headline and "Checked at …", Installed / Newest / Released / Size with build numbers, the changes each with its kind's icon, one button for the step (Download, the progress with Cancel, Install, Install again, Open settings, Try again or Check now), the step's hint (including Play Protect's "App scan recommended"), and a privacy line for the source. A file that does not match the SHA-256 is refused in those words. Below the minimum, a full-screen "Update Bootbox to keep going" (in feed mode it never speaks of a server).
- **Before signing in (P137):** updating never needs a sign-in. The sign-in screens (sign in, the code, forgot password, the session that ended) check at once (`checkAppVersionSoon()`: no 8-second wait, since a signed-out phone has nothing else to read; one check runs at a time) and show a newer version as a card at the top (`modules/auth/components/LoginUpdate.vue`: "Bootbox X is ready", the summary, the size, **Update now**, which downloads and opens Android's installer in place, because the update page needs an organization). Their foot is one small line, **Check for updates · <version>** (`CheckUpdatesLink.vue`), which asks now and says Checking…, "You have the latest version", "Could not check: no connection" or the download's progress; there is no reassurance line on the phone's sign-in. Signing in asks again (`useSignIn().finish`), so the offer opens with the organization.
- **Releasing:** `npm run release` (`scripts/release.sh`) builds, signs and publishes (it refuses a debug build). Without a feed it uploads to the server named in the phone app's own `.env.release` (copy `.env.release.example`), or `.env.release.<target>` with `DEPLOY_TARGET=<target>` (`DEPLOY_TARGET=production npm run release -- --bundle "…"`), against `BOOTBOX_API_URL`, else that file's `API_URL`, and builds as a release (`APP_ENV=production`, `APP_DEBUG=false` in the bundled `.env`; yours comes back). With `APP_UPDATE_FEED` and `APP_DOWNLOAD_REPO` (`owner/bootbox-download`, Pages on, `gh` signed in) it refuses a version code that is not newer than the published one, builds as a release, creates the GitHub Release, writes `latest.json` (the first note without a `TYPE:` is the summary, `--mandatory` makes this release the minimum), regenerates the page (`scripts/make-download-page.mjs` from `download-page/index.html`, `APP_NAME`, `APP_TAGLINE`, `APP_DATA_KEPT`) and waits until the page serves the new code. **Push** is in the app only when `phone/google-services.json` (the product's own Firebase client file) exists; without it the plugin is left out and the app still builds, with alerts inside the app and local reminders. <!-- guide-paths: allow (the developer downloads it from Firebase) -->

## The organization on the phone

Settings has the organization's rows under its own card, each shown by permission: **Notification rules**
(`Notifications.manage`), **Statuses** and **Locations** (`Locations.list`, also in the menu under Manage). They are the
web's screens on the same endpoints, in phone pieces:

- **Notification rules** (`modules/settings/screens/NotificationRules.vue`): `GET /notifications/rules`, each switched with
  `PUT /notifications/rules/{key}` for this organization only; sign-in and account messages are locked on. A rule's sheet
  shows who else follows it and its channels: those are the platform's (`NotificationMappings` is a platform tool), so the
  sheet shows them and does not change them.
- **Statuses** (`Statuses.vue`): each workflow of `GET /workflow-statuses/workflows`, renamed, translated (one field per
  language other than English) and recolored in a sheet with `PATCH /workflow-statuses/{workflow}/{id}`, which sends only
  what changed; **Reset to defaults** asks first. A save goes into the phone's statuses at once (`adoptWorkflow` in
  `app/lib/workflowStatuses.ts`), so every pill reads it. Without `Settings.edit` the page only shows.
- **Locations** (`modules/locations`): the tree in one read (`params[tree]=1`, searched on the phone), a location's page
  (record card, details, users here, the locations inside it), **New** with the round button and **Edit** in one sheet
  (name, code, type, inside, status, phone, address). Saving goes through the approval gate as any `api()` save
  (`useWaits` gives "Request to create" and "Request to save"); **Delete** reads `delete/check` first and is refused in the
  server's words while locations are inside it, and runs through `removeOrAsk`, so it says "Request to delete" while it
  waits. The pure parts (tree order, the form's body, the delete verdict, a status's patch) are in `screens/locations.ts`
  and `modules/settings/screens/organization.ts`, tested in `tests/unit/organizationScreens.spec.ts`; the workflow is
  `tests/e2e/organization.spec.ts`.

## Words

Its own: `src/app/i18n/locales` (`phone.json` and `phone-*.json` merge into the `phone` namespace; others are namespaces of their own) and each module's `locales/`. The same rules as the web (chapter 4): English is the fallback; a key with no English fails `tests/unit/keys.spec.ts`.

## Run, check, ship

See [`phone/README.md`](../../phone/README.md): run the interface in a phone-sized browser against a local API, `php artisan test` for its Laravel, `npm run test:emulator` for the real app on an Android emulator against the real API (in each data mode), `php artisan native:run` on a phone, `scripts/release.sh` for a signed APK and its update feed (the API's Phone releases module).

### Bundle updates (P138)

A release that changes only the phone app's screens and PHP can ship **the app's own files** (the Laravel tree NativePHP
packs into the APK, about a quarter of its size) instead of an APK. NativePHP 4 applies `updates/pending.zip` at a cold
start and keeps the installed `.env` and `persisted_data`; an APK with a new version code throws a bundle away, so a bundle
only ever runs on the APK it was built for.

- **Where it is offered:** beside the APK. Feed mode: `latest.json` carries `bundle: { forCode, number, url, sha256, size,
  date, notes }`, read by the phone's server like the APK (`UpdateFeed::read()`; the address and hash never reach the
  interface; `POST /api/native/update/bundle/download` reads the feed again). Server mode: `GET /app/version` carries
  `bundle` (`AppVersionService::bundle()`: the latest release's OTA file with its `ota_number` and `ota_notes`), and the
  interface hands its address and hash to the plugin, as for the APK. `{ forCode, number: 0, rollback: true }` withdraws.
- **On the phone** (`app/lib/appBundle.ts`): after every update check, a newer bundle for this APK's code is only
  **offered** (`available`); nothing downloads until the user taps **Download**, as for an APK update. `downloadBundle()`
  then fetches it (`MobileUpdater.DownloadBundle`, plugin 1.2: checked against its SHA-256 before it is queued). A download
  already under way or finished in an earlier launch is picked up (`CheckBundleStatus`), not offered again.
- **Where it is downloaded and applied: the Updates page**, as an APK is downloaded and installed there
  (`modules/updates/screens/AppUpdate.vue`, what it shows is `app/lib/updatesView.ts`). While a bundle is available,
  downloads, is ready or failed, its card takes the place of "up to date": the update's number and notes, **Download (N MB)**,
  the progress, **Restart to finish** (or **Try again** for a failed one; otherwise it is not fetched again until the next
  start). Once one is out, `AppBundleReady` says so once per launch with **See the update** (it opens the page; it never
  downloads) or **Later**; meanwhile the dot on the profile picture and Profile › Updates say "Update N is available", then
  "is ready". The sign-in screens keep their own card with Download, its progress and the restart (the page needs an
  organization). A downloaded one also applies at the next cold start by itself. An APK update on offer comes first.
  The restart says it is planned (plugin 1.3, with device-utils 1.11), so the next start does not report a crash. Which bundle runs is `bundle.json` at the app's root (`GET /api/native/update/bundle/installed`): Profile shows
  "1.2.0 (12) · update 2" with what changed, and **Return to the installed version**; the sign-in foot says "· update 2".
  Restart and reset go through `POST /api/native/update/bundle/restart` and `/reset` in both modes.
- **Releasing:** `phone/scripts/release.sh --bundle "What changed"` and `--bundle-rollback` (see `phone/README.md`).
- **NativePHP core stays on 4.6.x** (`phone/composer.json`: `~4.6.1`, the first 4.6 without the 2026-12 security advisories). From 4.9 core applies `updates/pending.zip` only
  when NativePHP's own `nativephp/mobile-ota` plugin is installed (NativePHP/mobile-air#660: on Android a generated
  `PluginFeatures.OTA` constant switches the apply path off). That plugin works only with NativePHP's Bifrost service
  (updates signed by Bifrost for a Bifrost store build), so it cannot serve these bundles; with `^4`, a routine
  `composer update` would take 4.9 and every bundle would download and then never apply, with no error. Move core past
  4.8 only together with a way to switch that path back on (a `post_compile` hook in the updater plugin is one).
  Each APK release records `phone/release-shell.json` (its version, code, native fingerprint and bundle 0; commit it); a <!-- guide-paths: allow (a release writes it) -->
  bundle is built with that version and code, refused when `scripts/shell-fingerprint.sh` says the native side changed,
  and published to the download page or with `php artisan phone:publish-bundle <code> <zip>` on the server.

### The first start after an update

A release carries the app's Laravel as one archive, and the first start after each update unpacks all of it again and
runs its setup commands (NativePHP: `migrate`, `config:cache` and the rest). On a slow phone that takes several seconds
per thousand files, so the bundle carries only what runs:

- the interface's build (`public/spa`), not its source: `config/nativephp.php` leaves out `ui`;
- the icons only data names as **one** file, not one per icon (`build/phoneIcons.ts`, `virtual:bootbox-icons-lazy`):
  about 90 files for the whole interface instead of about 1,500;
- no developer console: `laravel/tinker` (with psysh and php-parser) is a dev dependency, and release builds install
  with `--no-dev`.

A product adds its own unneeded paths to `cleanup_exclude_files` in `config/nativephp.php` (exact paths, no wildcards).
`unzip -l` on `assets/laravel_bundle.zip` inside the APK shows what ships.
