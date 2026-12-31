# 2 · Layout and auto-registration

## A module owns its files (P80)

Everything about one thing sits in one folder, under the same name on the API and on the web.

```
api/app/Modules/{Tier}/{Group}/{Module}/          web/src/modules/{module}/
  module.json      the manifest                     module.ts      defineModule({ key, routes, … })
  {Module}Controller.php   thin                     routes.ts      its pages under /:org
  {Module}Model.php · {Module}Factory.php           api.ts         its typed API client
  Routes/api.php   its routes                       pages/         its screens, dialogs and helpers
  Migrations/      its tables                       locales/en/    its English
  Seeders/{Module}Seeder.php  its permissions       locales/sw/    its Swahili
  Services/        one class per operation          tests/         its own unit tests
  Commands/ Providers/ Views/ Tests/  (when it has them)
  Config/<name>.php  its settings, config('<name>.…')
  Lang/{en,sw}/    its own words (`__('<group>.…')`)
  Help/{en,sw}/    its user guide articles
```

Nothing about a module sits outside it (P142): its tests, configuration, words and help move with it. Only what serves no single module stays outside: shared test helpers and the convention checks (`api/tests`, `web/tests/unit`), the shared words (`api/lang`: messages, mail, terms, validation; chapter 4), the framework's configuration (`api/config`, which also overrides a module's setting key by key) and the articles on lists, forms and exports (`docs/help/articles`).

Tiers (P142): **Kernel** (sign-in, access, the organization, users, places, content, messages and the system modules every module uses; no switch), **Core** (one feature each, each with its switch: approvals, reports, announcements, phone releases, calendar, dashboard, invitations, API keys, offline, View as, Tanzania wards; chapter 6), **Custom** (the product's own). The group is a folder inside the tier.

**Imports go one way.** Kernel and `Platform/` never name a Core or Custom module, and Core never names a Custom one (`tests/Conventions/ImportsGoOneWayTest.php`). A lower tier reaches a feature only through:
- what the feature declares in its module.json (`record_fields`, `refers_to`, `scheduled_runs`, `search`, `actions`…, below), read from enabled modules only;
- a contract Kernel defines with a "feature absent" default, which the feature's provider binds while it is on: `DelegatedRights` (acting as) and `PreviewedAccess` (View as) in `Kernel/Access/Auth/Contracts`, `Invitations` in `Kernel/Users/Users/Contracts`, `ActionApprovals` in `Platform/Actions`. A product binds its own class the same way (P83);
- its provider's own wiring: `Gate::before` for a check on the permission gate, `ApiMiddleware::before()`/`after()` for its place in the api middleware, events it listens to (`OrganizationCreated`);
- its own demo seeder (`Seeders/{Key}DemoSeeder.php`).

So a switched-off, removed or replaced Core feature leaves Kernel working.

What is not a module has its own place: `api/app/Platform` (the loader, `BaseService`, the list contract, pickers, search, export, notify, SMS, helpers) and on the web `src/app` (start-up, the loader, router, stores, the frame) and `src/components` (the component library).

## There is no registry file (P81, P82)

Earlier products listed their modules in `registry.json`, `registry_core.json`, `registry_kernel.json`, `registry_search.json`, a central router, a central menu seed and a list of commands. Bootbox has none of them. **Each module's own manifest is its registration**, and the loaders find the manifests by searching the folders:

| Side | The manifest | Found by | What it registers |
| --- | --- | --- | --- |
| API | `module.json` in the module's folder | `App\Platform\Modules\ModuleRegistry` (a glob over `app/Modules/**/module.json`) | migrations, routes (`/api/…`), views, commands, providers, seeder (permissions), menu links, search entry, scheduled jobs, approval-gated actions, reports |
| Web | `module.ts` in the module's folder | `src/app/modules.ts` (`import.meta.glob('../modules/*/module.ts')`) | routes (pages), one-off setup (previews, panels); its `locales/` are read by `src/app/i18n` |

Adding a module is adding a folder. Removing one is deleting the folder. Switching one off is `"enabled": false` in its `module.json` (or a switch, chapter 6).

### `module.json` (API)

```json
{
  "key": "Tasks",                 // = the folder's name; unique (a repeat fails at boot)
  "tier": "Custom",               // = the tier folder it sits in
  "group": "Work",                // = the group folder
  "enabled": true,
  "description": "Tasks with nested subtasks",
  "menu_sections": [              // optional: a sidebar section of its own, for a group of a product's modules
    { "key": "work", "title": "Work", "icon": "Briefcase", "display_mode": "dropdown", "position": 3 }
  ],
  "menu": [                       // its sidebar links (the Menus module seeds them)
    { "title": "Tasks", "url": "tasks", "icon": "ListChecks", "section": "work", "position": 20 }
  ],
  "main_roles": {                 // optional: main roles of the product's own (P110), declared once by one module
    "coordinator": { "name": "Coordinator", "description": "Plans and assigns the work.", "base": "viewer" }
  },
  "role_choices": { "hide": ["editor"], "invite": "coordinator" },   // optional: the main roles offered, and the one an invitation starts with (P183)
  "role_defaults": { "editor": ["Tasks.list", "Tasks.view", "Tasks.create"], "viewer": ["Tasks.list", "Tasks.view"], "coordinator": ["Tasks.list", "Tasks.view", "Tasks.assign"] },
  "core_permissions": { "admin": ["Users.list", "Notifications.list", "Requests.list"] },   // optional: the platform permissions a platform role has
  "media_references": { "tasks": ["cover_media_id"] },   // columns that hold a Media file's id
  "record_fields": { "Locations": "App\\Modules\\Custom\\Work\\Tasks\\TasksLocationFields" },   // fields it adds to another module's records
  "demo_after": ["Projects"],     // its demo seeder runs after that module's
  "picks": ["Projects"],          // the modules whose records its form picks
  "form_context": { "project_id": "Projects", "code": null },   // the fields its create form may fix (a reference names its module)
  "search": { "key": "tasks", "label": "Tasks", "icon": "ListChecks", "route": "tasks", "title": "title", "rank": 50 },
  "schedule": [ { "command": "tasks:remind", "frequency": "dailyAt", "at": "08:00", "without_overlapping": true } ],
  "approval_actions": ["App\\Modules\\Custom\\Work\\Tasks\\Actions\\TasksCloseAction"],
  "reports": ["App\\Modules\\Custom\\Work\\Tasks\\Reports\\OpenTasksReport"],
  "switch": "reports",            // optional: follows config/modules.php (chapter 6)
  "location_bearing": false,      // rows have a location_id but are not scoped by it
  "platform_only": true,          // optional (P122): a platform tool, held only by the developer role
  "production": false             // a development-only module
}
```

(JSON has no comments; they are here to explain.) A menu entry's `permission` defaults to `{Key}.list`; `section` is one of the platform's sections (`access`, `places`, `approvals`, `system`, `configuration`), a section a module declares in `menu_sections`, or `null` for the top level.

- **`menu_sections`**: a product groups its modules under its own dropdown, panel or section heading. Declare the section once, in the module that leads the group; the other modules name its `key`. The section shows when any of its links does (the OR rule); a key used twice, or by the platform, fails the seed. Like every menu row, it is seeded once and then belongs to Menu Management.
- **`reserved_slugs`**: words no organization may take as its address, for a module with pages outside an organization (`["portal"]`); the platform's own are always reserved.
- **`approval_actions`**: classes for the actions that need one to wait for an approval; the module's own `actions`, its delete, and creating and changing its records need nothing (new-module.md, "Behind an approval"). **`delete`**, **`create`** and **`edit`** rule one out of approvals, or start it on; **`fields`** names the form's fields for the requests that show them. A request opens the record it is about only when the module says where its page is, from its provider: `RequestPresenter::$subjectRoutes[TasksModel::class] = 'tasks'` (the API then sends `subject.path`, `tasks/<uuid>`); a module with a `search` entry has said so already (its `route`). Without either the request names the record and opens nothing; the web and phone apps know no module's pages of their own.
- **`main_roles`**: main roles of the product's own, next to Owner, Admin, Editor and Viewer (P110). Each is seeded like those four (one shared row, `role_type` system), is held as a user's one main role (P13), and appears in the Roles list under Main, the invite and change-role pickers, View as's role preview and the approvers' main roles. `name` is shown everywhere; `base` (`viewer`, the default, `editor` or `none`) is the platform role's own set it starts from. A key used twice, a platform key or name (`owner`, `admin`, `editor`, `viewer`, `developer`) fails loudly.
- **`role_choices`**: which of the platform's **Editor** and **Viewer** a product with main roles of its own leaves out (`hide`), and the main role an invitation starts with (`invite`; left out: Editor, else Viewer, else the product's first role) (P183). Every picker follows on the web and the phone (Invite, Change main role, the users import, View as's role preview, the approvers), and the server refuses to give a hidden role. A user who holds it keeps it, and the Roles page still lists it. Owner and Admin are always offered. One module says it, once; a role that does not exist fails loudly.
- **`role_defaults`**: what the Editor, the Viewer and the product's main roles get of the module's own permissions (P110; new-module.md). A key no main role has fails loudly.
- **`core_permissions`**: exactly the platform permissions the Admin, Editor or Viewer has, in place of the platform's own set (P110), for a product whose Admin runs its records but does not invite users, change roles or save settings. The names are `MainRoles::PERMISSION_MAP`'s or permissions as they are. Admin still holds every permission of the product's own modules, and the Owner everything. One module sets a role, once. The Admin follows the list at every seed; the Editor and Viewer take it when they are first filled, and a copy an organization has edited keeps its own.
- **`media_references`**: `{ "table": ["column", …] }`, the columns that hold a Media id. The Media library's delete check counts them, and the delete itself refuses (the endpoint, `MediaDeleteService`, `MediaService::deleteFile()` and the trash's force delete), so a file a record still uses cannot be deleted however it is asked. There is no database foreign key to find them, so a module that stores a file id declares it here.
- **`record_fields`**: `{ "<Module>": "<class>" }`, fields this module adds to another module's records, so that module never names it (a ward on a location). The class implements `App\Platform\Forms\RecordFields`: `rules()` (merged into the record's create and edit), `resolve($valid, $current)` (the validated data before it is saved) and `view($model)` (keys added to the record's view). The record's services ask `DeclaredFields::rules('<Module>')`, `resolve()` and `view()`; a switched-off module adds nothing, and a field it sends anyway is not saved. Its column is added by the declaring module's own migration. The web side declares the same field in `extraFields` (below). Locations reads them; `Wards/WardsLocationFields.php` is the example.
- **`refers_to`**: `{ "<Module>": { "table": "column" } }`, this module's rows that point at another module's records, so that module's delete check counts them without naming it (a request at a location: `{ "Locations": { "requests": "location_id" } }`). `App\Platform\Modules\References::counts('<Module>', $id)` reads them; trashed rows do not count, and one is not restored while the record it points at is still in the trash.
- **`trash`**: `{ "keep_days": 90 }`, the days the module's deleted records stay in the trash in place of 30; `null` keeps them until someone deletes them for good, one by one. `{ "keeps": "aside", "with": { "<table>": "<column>" } }`: the module's table cannot carry a deleted mark, so a deleted record is really removed and a copy is kept for the trash (chapter 14, Trash).
- **`scheduled_runs`**: a class implementing `Kernel\System\ScheduledTasks\Contracts\ScheduledRuns`, for runs the module schedules of its own records (an announcement sent later): their type, their names and what is coming, on the Scheduled tasks page. `Announcements/AnnouncementsScheduledRuns.php` is the example.
- **`picks`**: the modules whose records its form picks. A picker (`/select/<module>`) opens for whoever may list that module, and for whoever may create or edit a record of a module that names it here: a user who may edit a task can choose its project without the projects' list. Without the list permission they read only what the picker shows (the name, its second line, archived or deleted), and the picker's own filters work as for anyone. A module whose picker reads its own query (`select`) decides there which columns that is.
- **`form_context`**: the fields its create form may be opened with fixed (locked or hidden), each naming the module a reference points to, or `null` for a plain value. It gives the module `GET /<module>/create/check` (with its create permission), and its create route checks the fixed fields again: a value changed from the fixed one is a 422 with the field's error, a reference the user can't see is refused, and a fixed field left out is filled in. A module that needs more checks writes its own `Services/{Key}CreateCheckService`. Without `form_context` its form can still be opened prefilled, never with a field fixed. See "A form opened with settings" below.
- **Demo records**: `Seeders/{Key}DemoSeeder.php` (next to the module's `{Key}Seeder.php`) is run after `DemoSeeder` inside the demo organization, locally only; `demo_after` names the modules whose demo records it builds on.

### `module.ts` (web)

```ts
import { defineModule } from '@/app/modules'
import { routes } from './routes'

export default defineModule({
  key: 'Tasks',          // the API module's key
  routes,                // pages inside the organization's frame (/:org/…)
  // rootRoutes,         // pages outside the frame (sign-in screens)
  // devOnly: true,      // only in development builds
  // A details page that a record dialog can draw (P101, P111): RecordLinks to a task, and
  // openRecord('Tasks', uuid, 'comments') from any module, open it in a dialog on that tab.
  // refreshes: ['Projects'],          // the modules it belongs to: a change to a task refreshes the open project
  path: 'tasks',                       // its address: /:org/tasks/<uuid>, and ?open=tasks/<uuid>/<tab>
  label: 'tasks.record',               // i18n key of one record's kind ("Task")
  tabs,                                // [{ key, label, permission? }], Overview first, History last
  page: () => import('@/modules/tasks/pages/TaskPage.vue'),
  // permission: 'Tasks.view',         // what it takes to open one (this is the default; '' for none), asked before it opens
  // The sidebar's Recent: the user's latest records (five in all).
  // recent: { permission: 'Tasks.list', items: async () => (await myTasks()).map((x) => ({ id: x.uuid, title: x.name, to: `/tasks/${x.uuid}` })) },
  // A module without a page keeps the side-sheet preview: setup: () => registerRelatedPanel('Tasks', TasksPreview),
  // Its forms that open with settings, from any screen or a link (needs `path`): see below.
  forms: { create: { component: () => import('@/modules/tasks/pages/TasksFormDialog.vue'), title: 'tasks.form.newTitle' } },
})
```

The page draws only the open tab when it gets `embed-id` (and `embed-tab`), and tells the dialog its tabs and name:
it emits `tabs` (with counts), `meta` (`{ title }`) and `update:embedTab`. `CoreModulePage :bare` leaves out its header
and tabs for that, and puts its `#actions` (Edit, …) in the dialog's footer, on the right. Editing works in the
dialog as on the page: a page with staged edits keeps its `SaveBar`, and its `useLeaveGuard` registers with the dialog,
so Close, Esc, a trail step, Back and Open full page ask Stay / Discard and close / Save and close first; a changed form
is kept as a draft when the dialog closes. A record saved to a new address emits `update:embedId` (the dialog's
`?open=` follows). Lists inside a record dialog keep their own search, filters and page (not the address). So a wrong
tab name fails the type check, the module adds its keys to `RecordTabMap` (see `src/modules/locations/module.ts`).

**A tab on another module's page.** A module may add its own tab to another module's details page (a product's tasks
at a location), without the page knowing it. It names the tab `'<Module>.<tab>'` in `RecordExtraTabMap` and declares
it in `extraTabs`:

```ts
declare module '@/app/modules' {
  interface RecordExtraTabMap { 'Locations.tasks': true }
}
export default defineModule({
  key: 'Tasks',
  extraTabs: [{ on: 'Locations.tasks', label: 'tasks.tabs.tasks', permission: 'Tasks.list', order: 10,
                component: () => import('@/modules/tasks/pages/LocationTasksTab.vue') }],
})
```

The tab sits after the page's own tabs and before History (Overview first, History last), lower `order` first; it is
hidden without its `permission`, and opens from `?tab=tasks`, in a record dialog and from `openRecord('Locations', id,
'tasks')` like the page's own. Its component gets `record-id` (the record's uuid) and `record` (what the page loaded).
`'<Module>.<tab>'` must name a module with its own `tabs` (`RecordTabMap`), so a wrong page or tab fails the type check,
and a page that does not exist or a key the page already has fails at start-up. A details page takes part by building
its tabs with `useExtraTabs('<Module>', ownTabs)` and passing `record-module="<Module>"` to `CoreModulePage`, as the
Locations and Roles pages do.

**A field on another module's record.** A module may add a field to another module's details page and edit form, the
way Wards adds a location's ward, with `extraFields` in its `module.ts` (and `record_fields` in its module.json, above):

```ts
export default defineModule({
  key: 'Wards',
  extraFields: [{ on: 'Locations', key: 'ward_id', label: 'wards.field', feature: 'wards', after: 'address',
                  view: (record) => (record.ward as { label: string } | null)?.label,
                  component: () => import('@/modules/wards/pages/LocationWardField.vue') }],
})
```

The page shows `view(record)` in read mode and the component (with `v-model`, `record` and `error`) in its form, and
saves the value under `key`; `feature` hides it while that feature is switched off. A page takes part with
`collectExtraFields('<Module>')` and says which of its fields a declared one may follow (`after`, by the API's field
name): the Locations form lets one follow `phone`, `email`, `opening_hours`, `address`, `district`, `position`, `photo`
or `directions`, and puts one naming none of them after `address`. Users takes declared fields too: the invite form, and
the record page's Overview, which shows them and edits them (the API reads them through `record_fields`).

**Changing another module's screens.** One call, `extendModule('<Module>', { list, form, record })` in
`src/app/extensions.ts`, says what a module adds to, hides from or reorders on another module's list, form and record
page, by key. The module lists it in its definition's `extends`:

```ts
import { defineModule } from '@/app/modules'
import { extendModule } from '@/app/extensions' // not from @/app/modules: a module.ts runs while that file is loading the modules

export default defineModule({
  key: 'Badges',
  extends: [
    extendModule('Users', {
      list: {
        columns: { add: [{ key: 'badge', label: 'badges.badge', priority: 3, text: (u) => u.badge, after: 'name' }], hide: ['ids'] },
        sorts: { add: [{ value: 'badge', label: 'badges.sortBadge' }] },
        sort: 'name',
        actions: { add: [{ key: 'print', label: 'badges.print', icon: 'Printer', permission: 'Badges.print', run: (u) => printCard(u) }] },
      },
      form: { fields: { add: [badgeField], hide: ['phone'] } },
      record: {
        sections: { add: [{ key: 'card', component: () => import('@/modules/badges/pages/CardSection.vue'), after: 'profile' }], hide: ['access'] },
        tabs: { add: [{ key: 'leave', label: 'badges.leave', component: () => import('@/modules/badges/pages/LeaveTab.vue') }] },
      },
    }),
  ],
})
```

Every entry has a key, and so do the platform's own, so `hide` and `order` (keys moved first) name either. An added
entry follows the one its `after` names, else comes last; `permission` and `feature` hide it from users without them.
Labels are i18n keys. `form.fields.add` are `extraFields` and `record.tabs.add` are `extraTabs` (both above), so the
two ways mean the same. Where two modules disagree, the later one in module order wins.

The screens that read them:

| Screen | Keys |
|---|---|
| Users list | columns `name`, `ids`, `twofa`, `loc`, `active`, `role`; row action `viewAs`; sorts `name`, `main_role`, `last_logged_in_at` |
| Users invite form and record page | fields (added and hidden); Overview sections `profile`, `access`, `fields`; tabs |
| Locations form and New location | fields (added, placed and hidden: the keys above) |

A list takes part with `useDeclaredList('<Module>', () => ({ columns, actions }))`, `declaredSorts()` for
`useListQuery` and `<RowActions>` in its `#actions` slot; a record page with `<RecordSections module :own>` and one
`#section-<key>` slot per section of its own; a form with `hiddenFields('<Module>')` and `collectExtraFields()`.

**Changing the shell.** The same call changes the shell, as the module `'Shell'`; the sign-in form is `'Auth'`:

```ts
export default defineModule({
  key: 'Tills',
  extends: [
    extendModule('Shell', {
      userMenu: { add: [{ key: 'myTill', label: 'tills.mine', icon: 'Store', to: '/tills/mine', after: 'profile' }], hide: ['drafts'] },
      footer: { add: [{ key: 'support', label: 'tills.support', icon: 'Headset', run: () => openSupport() }], hide: ['help'] },
      header: { add: [{ key: 'shift', component: () => import('@/modules/tills/pages/ShiftButton.vue'), permission: 'Tills.list' }] },
    }),
    extendModule('Auth', { signIn: { fields: { add: [{ key: 'till', component: () => import('@/modules/tills/pages/TillField.vue') }] } } }),
  ],
  slots: { 'approvals.subject': { component: () => import('@/modules/tills/pages/TillSummary.vue'), when: (p) => p.subject.kind === 'till' } },
  screens: { users: () => import('@/modules/tills/pages/StaffPage.vue') },
  afterSignIn: ({ openOrg }) => (openOrg ? `/${openOrg}/tills/mine` : null),
  guards: [(to) => (to.name === 'roles' ? { name: 'home' } : undefined)],
})
```

- **The account menu** has `profile`, `twoStep`, `devices`, `notifications`, `drafts`, `jobs`, `apiKeys`, `language`
  (all the languages) and `signOut`; **the sidebar footer** `help` and `design`. An added item follows `after`, else
  comes last (before Sign out); `to` is a path inside the organization, `run` anything else. **The top bar** draws
  added components before How do I.
- **Named places** (`slots`) take a component where no declaration reaches: `signIn.brand` (the sign-in picture side,
  in place of the platform's), `signIn.below` (under the sign-in form), `record.header` (under a record page's header;
  gets `module`, `record`) and `approvals.subject` (on a request; gets `request`, `subject`). Every module's is drawn,
  in module order; `when` draws one only for some. A screen takes part with `<ModuleSlot name … />`.
- **Sign-in fields** get `v-model` and `error`, and go to `POST /auth/login` as `extra`. The API checks nothing of
  them: a product binds its own `LoginService` and overrides `checkExtra($user, $extra)`, which runs once the password
  is right and refuses by throwing a `ValidationException` keyed by the field (shown under it).
- **One page drawn instead** (`screens`), by its route's name: the address, menu, links and the rest of the module
  stay. A name no route has fails at start-up. Swap a whole module with `replaces` instead.
- **After sign-in** a page the user was heading for still wins; then the first module's `afterSignIn`; then the
  organization they open every time, else the picker. `guards` run after the platform's.
- **A notification's icon**: whoever sends one puts an icon's name in its data (`'icon' => 'Truck'`), and the bell and
  the Notifications page show it.

**A module that is replaced does not run.** Every `module.ts` is read at start-up to learn what each replaces, so a
`module.ts` only declares: no import for its side effects (one-off wiring goes in `setup`, which runs only for the
modules kept). The platform (`src/app`, `src/components`) imports a module's types, never its code. Both are held by
`tests/unit/replaceableModules.spec.ts`. Home's approval cards are Approvals' own `dashboardWidgets`, so replacing
Approvals takes them too.

**The open helpers.** The web app and the phone app use the same names, from `@/app/dialogs` (P169):

| Helper | What it opens |
| --- | --- |
| `openForm('tasks.create', { prefill, lock, hide, disable, title, after })` | A module's form with settings, on top of whatever is open, or on its own page when the module says so (below) |
| `openRecord('Tasks', uuid, tab?)` | A record's details page in a record dialog, on top of whatever is open |
| `linkTo({ form: 'tasks.create', lock, … })` | The same form as a link: `/{organization}/tasks?form=tasks.create&lock[location_id]=…` |
| `linkTo({ record: 'Tasks', id, tab? })` | The same record as a link: `/{organization}/tasks?open=tasks/<uuid>/<tab>` |
| `announceChange({ module, id, change })`, `onChange(module, handler)` | What is open refreshes after a save ("Changes refresh what is open", below) |

`linkTo` builds no new shape: a form is the `?form=` link below, a record the `?open=` link of the record dialogs, over
the module's list, so Close leaves the user on that list. A notification, an email or a button that points at a form
or a record uses it, never a link built by hand.

**A form opened with settings.** Any screen opens a module's form with settings, and so does a link:

```ts
import { openForm } from '@/app/dialogs'
openForm('locations.create', { lock: { parent_id: arusha.uuid }, title: t('locations.new.titleUnder', { parent: arusha.name }) })
```

| Setting | The field | |
| --- | --- | --- |
| `prefill` | filled in, can be changed | |
| `lock` | shown with its value (`LockedField`), can't be changed | needs `form_context` |
| `hide` | not shown, its value fixed | needs `form_context` |
| `disable` | shown grayed out, with the reason under it | |
| `title` | the dialog's title | |
| `after` | what Save does next: `open` the new record, `stay` for another, `back`; `pick` is a picker's (below) | |

The server is asked first (`GET /<module>/create/check`): a lock to a record the user can't see is refused, a toast
says "That form's settings were refused", and the plain form opens. The save sends the context again, so editing the
link changes nothing. The open form is in the link,
`?form=locations.create&lock[parent_id]=<uuid>&ftitle=…&after=open`: a reload, a copied link, Back and Forward keep it.
A third argument passes the form's own props (`openForm(id, settings, { onCreated })`), which take the place of `after`.
Forms stack like every dialog: one opened while a form is open opens on top of it, and the link keeps the first.

A form asks for its permission before it opens: `{Key}.create` for `create`, or the `permission` its entry in `forms`
names (`''` for a form anyone may open). Without it the user gets "You can't open this form" and nothing opens, and no
form opens while viewing as someone; a link to it loses the form and keeps the page. `openRecord()` and `?open=` do
the same with the module's `permission`, in the same words whether or not the record exists. The server checks again.

The form draws itself with `FormHost` (`@/components/app/forms`) and reads its settings with `useFormContext`:

```vue
const fc = useFormContext(() => props.context)
const form = reactive({ parent_id: fc.start('parent_id', null) })   // fixed, else prefilled, else the fallback
await api.create({ ...form, ...fc.body() })                          // the context, checked again
<FormHost :open :page :context :draft="draft" :title="fc.title(t('…'))">
  <LockedField v-if="fc.locked('parent_id')" :label="…" :value="fc.locked('parent_id')!.label" />
  <ApiSelect v-else-if="!fc.hidden('parent_id')" … />
  <template #status><DraftStatus :draft="draft" /></template>
  <template #footer><Button type="submit">Save</Button></template>
</FormHost>
```

`FormHost` is the form's dialog, or its full page: **Open full page** in the dialog's footer opens it at
`/:org/form` with the same settings, its fields in a card and its status and actions in a sticky save bar. Given the
form's draft, every close (Close, Esc, Back, a link without `form=`, Open full page) saves the draft at once and says
**Kept as a draft**; when that fails the form stays open with Try again and Close without saving. A form changed back
to how it started keeps nothing. `NewLocationDialog.vue` is the complete example.

**A form that opens as a page (P174).** A document with lines, or a form too long for a dialog, opens as a page from the
start. The form is written the same way and drawn by the same `FormHost`; only its entry in `module.ts` says so:

```ts
forms: {
  create: { component: () => import('./pages/InvoiceForm.vue'), title: 'invoices.new', opens: 'page', width: 'xl', bare: true },
  edit: { component: () => import('./pages/InvoiceForm.vue'), title: 'invoices.edit', opens: 'page', width: 'xl', bare: true },
}
```

| Setting | What it does |
| --- | --- |
| `opens: 'page'` | `openForm` goes to the form's own address: `/:org/invoices/create`, or `/:org/invoices/<uuid>/edit` with the record as `prefill.id` (`openForm('invoices.edit', { prefill: { id: row.uuid } })`; the form reads it from `context.prefill.id`). The routes are made from this entry |
| `width` | `md` 760px (the default), `lg` or `xl` the whole width |
| `bare` | The form draws its own cards; without it, one card holds the form |

The settings follow the address (`?lock[customer_id]=…`), so a reload and a copied link keep them, and an old `?form=` link
goes to the page. Back, Cancel and a save go to where the form was opened (`?back=`), else to the module's list; a form
that opens its new record after saving still does. Leaving any way keeps the draft, and when it can't be kept the page
stays with Try again and Close without saving. From a picker's create row the same form is a dialog, so the form
underneath stays. `openForm` can't pass such a form its own props (`onCreated`): what opened it listens with `onChange`.

**Create from a picker.** Every `ApiSelect` ends with a fixed row above Clear and Save: **+ New location** with nothing
typed, **+ Create "Southern Highlands"** with text typed (the last stop of the arrow keys). It opens the module's create
form with `after: 'pick'` on top of the form the picker is in: the typed text in the form's name field (`nameField` in
its `forms` entry, `name` when left out), out of the link, with no Open full page. The form underneath keeps every value;
when the form on top saves, the new record is picked in the field that asked, and only there (added to the choices when
there are several). Closed without saving, or a create that waits for approval ("Southern Highlands can be picked once
it is approved; the field stays as it was."), the field stays as it was. A form tells its save through `onSaved(row)` or
`onCreated(uuid)`, the props the module's own forms and the generated ones take.

| The picker | The row |
| --- | --- |
| the user holds the create form's permission | shown (the server checks again on Save) |
| without it, or viewing as someone | not shown |
| `module="users"` | never: inviting needs an email, a role and a location |
| inside a form opened from a picker | not shown (one level deep) |
| `:create="false"` | not shown (the Filters dialog's pickers) |
| `create="suppliers.create"` | opens that form instead of the module's own |
| `@create="…"` | the form's own handler runs, nothing else opens |
| `:filters` without `createLock` | not shown |

A record made from a picker must be one the picker lists. A picker that filters states the fields the new record is
fixed to, as P100 locks, never guessed from its filters: `:filters="{ location_type_id: zone.id }"` with
`:create-lock="{ location_type_id: zone.id }"`. The fields must be in the module's `form_context`; the server checks them
when the form opens and again on Save (a changed one is a 422). A filter that can't be a fixed field means no row: leave
`createLock` out and the picker offers none.

**A picker keeps the record's id.** A form whose API takes uuids (`to_uuid`) says `value-key="uuid"`, and its choices, its
`exclude` and the value it starts with are uuids.

**Changes refresh what is open.** Every write through `api()` to a module's own path announces itself: `POST
/tasks/create` is Tasks created, `PUT /tasks/<uuid>/edit` and an action Tasks updated, `DELETE /tasks/<uuid>/delete`
Tasks deleted, a write under a record (`/tasks/<uuid>/notes/create`) that task updated. A restore from the trash and an
approval carried out announce their record too. Open lists (`useListQuery`), record pages and the record dialogs that
draw them (`CoreModulePage`) and pickers refresh quietly, keeping their scroll, selection, tab and filters; the sidebar's
counts follow. A form is never overwritten: one whose record changed elsewhere says so ("Your changes are kept; saving
checks the version.") and keeps the user's values. Other tabs of the same user in the same organization hear the
change too. A module that belongs to another names it, `refreshes: ['Projects']` in `defineModule` (a child tab says it
already), so a change to it refreshes the open parent. A save that reaches a record another way says it itself:

```ts
import { announceChange, onChange } from '@/app/dialogs'
announceChange({ module: 'Tasks', id: task.uuid, change: 'updated' })
onChange('Tasks', (c) => load())   // stops by itself when the component goes; returns stop()
```

**Every dialog** is an `AppDialog` with a `kind`: `confirm` (small, its Close says Cancel), `form`, `record` or
`info`. It has no × and a click outside does nothing; the footer holds Close (and Open full page) on the left, the
status (`#status`) in the middle, and the actions (`#footer`) on the right, the main one last. A dialog that must ask
before it closes gives `before-close`; `close-label` renames its Close ("Done" once there is nothing left to do).
The panel is what scrolls: the body keeps its full height (it never shrinks to fit), so a form taller than the screen
scrolls to its last field, clear of the sticky footer, on a desktop and on a phone alike.

The sidebar is not built from `module.ts`: it comes from the API (`GET /menus/mine`), which the Menus module builds from every `module.json` "menu", per user and per permission. So one manifest decides the link, the permission and its place.

## The tests that hold these rules

`api/tests/Conventions/` (manifests valid and named after their folders, no registry, a repeated key fails, switched-off modules leave, services are instances, only controllers read the whole request, imports go one way, every declared reference is a real column, the api middleware runs in order) and `web/tests/unit/modules.spec.ts` (every module folder has a `module.ts` with a unique key, routes open only their own pages, the router lists no module by hand, locales come in pairs).
