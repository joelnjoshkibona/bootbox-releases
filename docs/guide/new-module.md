# 3 · Creating a module

A worked example: a product needs **Tasks**. The whole module is two commands, then your own fields and rules.

## 1. Generate both sides

```
cd api
php artisan bootbox:module Tasks --group=Work --label=Task
php artisan migrate && php artisan db:seed
php artisan test --filter=TasksTest

cd ../web
npm run make:module -- tasks --label Task
npm run typecheck

cd ../phone                    # if the phone app shows it
npm run make:module -- tasks --label Task
npm run typecheck
```

That is a working module. Open `/<org>/tasks`: the link is in the sidebar, the list searches, sorts and pages, **New task** opens a form that keeps a draft, rows edit and delete, and only users with the permissions see the buttons. CI generates a module like this on every run and drives it in the browser, so the generators stay honest.

Options of `bootbox:module`:

| Option | Meaning |
| --- | --- |
| `name` | The key: plural, StudlyCase (`Tasks`, `PriceLists`). It names the folder, the classes, the permissions (`Tasks.list` …) and the table (`tasks`). |
| `--group` | The folder inside the tier (`Work`, `Planning`). |
| `--tier` | `Custom` (default) for a product; `Core` only when changing Bootbox itself. |
| `--label` | What one record is called (`Task`). |
| `--scope` | Who the rows belong to (P123): `organization` (default, one organization's rows), `location` (one location's rows: a `location_id`, lists and records follow the locations a user reaches, the form gets a location picker) or `global` (shared reference data every organization reads, no `organization_id`). Written to `module.json` as `"scope"`; pass the same `--scope` to the web `make:module`. |
| `--section` | The sidebar section to sit under (`access`, `places`, `approvals`, `system`, `configuration`, or one a module declares in `menu_sections`, chapter 2); none = top level. |
| `--sync` | The phone app may keep the module's records and change them offline (P102 sync mode). Adds `"sync"` to `module.json` and a sync test. |
| `--keep-days` | With `--sync`: a phone keeps the records changed in the last N days. |
| `--date` | The date in the migration's file name, as `2027_01_02_093000`; default now. A tool that makes the same module again passes the first one's date: a database that has run the migration knows it by its file name. |
| `--label-column` | The column a record is named by (P123), default `name`: a required string such as `title`, `reference` or `receipt_no`. The list's main column, the details title, the delete dialog and the tests use it. Pass the same to the web `make:module --label-column`. On the phone, a column named like one of the module's own words (`title`, `new`, `fields` and the rest) keeps its label under `<module>.fields.<column>`, so `<module>.title` stays the module's name. |
| `--generated` | For a code generator (P123): every body region (columns, rules, list fields, form fields, …) is written between named slot markers, `// @generated:<slot> begin` … `end`. A generator rewrites only what is between them; everything outside belongs to users. Without it the files are the same less the marker lines. |
| `--force` | Replace the folder. Never on a module that exists and that someone has changed: it deletes the whole folder. |

`make:module` takes the kebab name (`tasks`, `price-lists`), `--key` when the key differs from the name in StudlyCase, and the same `--scope` and `--generated` as the API module.

The slots, by file (P123): model `traits`, `constants`, `casts`, `relations`; factory `definition`; migration `columns` (with the unique key); seeder `permissions`; routes and controller `actions`; list service `filterable`, `sortable`, `searchable`, `eager`, `bulk-actions`, `filter-fields`; create and edit services `rules`; view service `with`; delete check `relationships`; test `fields`, `cases` (the rows of the new record's rules), `related` (the whole test that another organization's records are refused; empty when no field points at one). On the web: `api.ts` `row`, `input`; `module.ts` `tabs`, `actions`, `children`; the list page `sorts`, `tabs` (its quick tabs: the filter and its values), `columns`, `row-actions`; the form `state`, `valid`, `body`, `fields`; the details page `overview`. `tests/Feature/ScaffolderSlotsTest.php` and `web/tests/unit/makeModuleSlots.spec.ts` keep them balanced and named once per file.

## 2. What was written

```
api/app/Modules/Custom/Work/Tasks/
  module.json                               key, tier, group, its menu link
  TasksModel.php                            organization-scoped (BelongsToOrganization), soft deletes, $guarded = []
  TasksFactory.php
  Migrations/…_create_tasks_table.php       organization_id, name, description, version, created_by_id, timestamps, uuid
  Seeders/TasksSeeder.php                   Tasks.list .view .create .edit .delete .bulkAction
  Routes/api.php                            /tasks/list, /bulk-action, /create, /{uuid}/view, /{uuid}/edit, /{uuid}/delete/check, /{uuid}/delete, /{uuid}/activity
  TasksController.php                       thin: request → service; activityHistory() for the History tab
  Services/TasksListService.php             the list contract (filters, sorts, search, pages, counts, export); $bulkActions, empty until you add one
  Services/TasksActivityListService.php     the record's History (P101)
  Services/TasksViewService.php · TasksCreateService.php · TasksEditService.php · TasksDeleteService.php
  Services/TasksDeleteCheckService.php      what still needs a task; the Delete dialog shows it, and the API runs it before every delete
  Tests/TasksTest.php                       registered; a new record's rules as one table; another organization's records refused; CRUD and History as the Owner; refused to a Viewer; other organizations see nothing

web/src/modules/tasks/
  module.ts                                 its record tabs and page: a link to a task opens it in a record dialog (P111)
  routes.ts · api.ts                        /tasks and /tasks/:uuid
  pages/TasksRoute.vue                      the No access gate (the page's menu permission)
  pages/TasksPage.vue                       ListCard + ListRows (P40), New / Edit / Delete; a row opens the task
  pages/TasksDetailRoute.vue · TasksDetailPage.vue   the details page (P101): Overview and History in ?tab=, Edit, Delete in More
  pages/TasksFormDialog.vue                 the form (FormHost): drafts kept on every close, opened with settings
                                            (openForm('tasks.create'), ?form=tasks.create), field errors from the API
  locales/en/tasks.json · locales/sw/tasks.json
```

A form fills a choice (a status, a parent, a user) from that module's own list (`GET /<module>/list`, through `ApiSelect`); there is no service that hands a form its choices (P83).

A picker names what it lists after the module's own title ("No tasks yet.", from `tasks.title`); a different word goes in `apiSelect.modules.<module>.noun`.

Name every module your form picks from in the API's `module.json`, `"picks": ["Users", "Locations"]`: a user who may create or edit the record can then choose one without holding that module's list permission (chapter 2).

`ApiSelect` opens as a dialog in the middle of the screen (from the bottom on phones) with Clear and Save: choosing several is one change, made by Save, and closing it any other way changes nothing. One choice is saved on the click. Its footer counts the choices ("20 selected") and Show selected lists them alone, so it stays one line however many there are. A product that wants the list under the field instead, each choice saved as it is made, sets `apiSelectDefaults.presentation = 'popover'` (from `@/components/app/api-select`) once, before the app mounts. One picker can differ with its own `presentation`.

Every picker ends with a create row (P169): **+ New task**, or **+ Create "Inspect the roof"** with text typed, for a
user who may open the module's create form. It opens that form on top of the one the picker is in, the typed text in its
name field, and Save picks the new task in that field (chapter 2, "Create from a picker"). The generated form fills
`name`; a module whose name field is another says so in its `forms` entry, `create: { component, title, nameField:
'title' }`. A picker that filters (`:filters`) offers the row only with `:create-lock`, the fields that keep a new record
inside its filters (each in `form_context`); `:create="false"` switches it off and `@create` takes it over. A module that
belongs to another (a task's notes) names it with `refreshes: ['Tasks']` in its `module.ts`, so a note saved refreshes
the open task; a child tab says it already. Lists, details pages and pickers refresh by themselves after a save (chapter
2, "Changes refresh what is open"): the generated pages need nothing of their own.

On a phone's browser, anything of your own fixed to the bottom of the window (a sheet, a bar) that can be open while the user types sits at `bottom-[var(--kb,0px)]`, not `bottom-0`: `--kb` is what the keyboard covers (`app/lib/keyboard.ts`), and Safari on an iPhone does not shrink the page for it. The platform's dialogs, sheets, pickers and form bar already do.

Each field is a `Field` (P151): `<Field id="tasks-name" :label="t('tasks.form.name')" required :help="…" :error="errors.name"><Input v-model="form.name" /></Field>`. It draws the label, the help and the first error under the control, and marks the control `aria-invalid` (the red border) and described by the message; `Input`, `Select`, `Textarea`, `TimeField`, `DatePicker`, `ApiSelect`, `FilePicker` and `RichText` read it. Write no error line or `aria-invalid` of your own.

## 3. Make it yours

A complete worked example is `tools/examples/tasks/`: a location-scoped module with a workflow status and its quick tabs, a due date, an assignee and the record page, written by hand to the kit (P123). `bash tools/examples/check.sh` installs it into a throwaway worktree and runs all its checks.

### Fields

1. **Migration**: add the columns. Real foreign keys, `->constrained()` with `cascadeOnDelete()` or `restrictOnDelete()` as the relation needs.
2. **Create and Edit services**: add each field to `rules()`. Only keys named in `rules()` reach the model; anything else the client sends is dropped before `process()` and a key that is not a column fails loudly (P83).
   - A reference to another record in the organization: `'project_id' => ['nullable', 'integer', 'exists_in_org:projects,id']`.
   - Unique per organization: `'unique_in_org:tasks,code'`.
   - A location the user must reach: `new \App\Platform\Rules\AccessibleLocation`.
3. **List service**: add the column to `$filterableFields` / `$sortableFields` / `$searchableFields`, and a filter to `filterFields()` (`text`, `number`, `date`, `boolean`, `select` with `options`, `select_paginated` with `module`).
4. **Web**: add it to `api.ts` (the row type), a column in `TasksPage.vue` (`columns`), an input in `TasksFormDialog.vue`, and its words to both locale files.
5. **Test**: a rule on the field adds its rows to `newRecordCases()` in `Tests/TasksTest.php`: both sides of the condition and the value on the limit (a quantity that must be 1 to 100 adds 0, 1, 100 and 101). Each row says what the create sends differently and the field it is refused on (`null`: it is saved); the test checks that a record was made or not, not the message. A new module's table holds the name's rules, both length rows of every text field with a limit, and a row for every required field left empty. Laravel's own checks (not a number, not a date) get no row. A field that points at another record also goes into `$theirs` in `test_a_related_record_of_another_organization_is_refused` (the method is written once the module has such a field), because that rule guards access (generator contract 21). Anything that is not a rule of one save (a workflow, an action) gets a test of its own (chapter 8).

### Records that belong to a location

`--scope=location` writes all of this for a new module. For an existing one: give the table a `location_id`, declare `protected static bool $locationBearing = true;` on the model, and lists and record fetches are limited to the user's locations and everything below them (chapter 5). A `location_id` that only records where something happened, without limiting who sees it, is `"location_bearing": false` in `module.json`.

### A workflow status (P47)

A status users see and filter by is a lookup table, not an enum: its words (in every language), tone and order belong to the organization, and code compares only the code.

1. Declare the workflow and its default statuses in the module's `module.json`. These are what every organization gets, and what Reset to defaults restores:
   ```json
   "workflows": { "task": { "name": "Tasks", "names": { "sw": "Kazi" }, "table": "task_statuses", "statuses": [
     { "code": "open", "label": "Open", "labels": { "sw": "Wazi" }, "tone": "info", "sort_order": 1, "is_terminal": false },
     { "code": "done", "label": "Done", "labels": { "sw": "Imekamilika" }, "tone": "ok", "sort_order": 2, "is_terminal": true }
   ] } }
   ```
   Tones: `muted`, `info`, `wait`, `warn`, `live`, `ok`, `bad`, `off`. `name` (and `names`) is what Settings › Statuses calls the workflow; without one it shows the key in words. `label` and `name` are the English; `labels` and `names` the words in each other language the product has, by its code (an older `label_sw` / `name_sw` is still read as the Swahili). The table keeps them in its `labels` column; the API also sends `label_sw` for phone apps installed before.
2. Create the table in the module's migration with `WorkflowRegistry::columns($table)`, and give the records a `task_status_id`.
3. On the model: `use HasWorkflowStatus;` and `public const WORKFLOW = 'task';`. Then `$task->statusCode() === 'done'` and `TasksModel::whereStatus('open', 'doing')`; a record created without a status starts in the first one. An organization gets its rows the first time its statuses are read, so a code a later migration adds appears by itself.
4. On the web: `<StatusPill workflow="task" :code="…" />`, and `useWorkflow('task')` (`@/app/lib/workflowStatuses`) for filter options and quick tabs in `sort_order`.

Admins rename, translate, recolor and reorder the statuses in **Settings › Statuses** (a core tab, after the modules' tabs), and Reset to defaults there; codes are shown, never edited. `GET /workflow-statuses/workflows` lists the workflows of the enabled modules, `GET /workflow-statuses?workflow=task` (any user), `PATCH /workflow-statuses/task/{id}` (label, label_sw, tone, sort_order only; `Settings.edit`), `POST /workflow-statuses/task/reset`.

### A user picked on a record

A column that names a user (an assignee, an owner) takes `['nullable', 'integer', 'exists:users,id', new UserInThisOrganization]` (`App\Platform\Rules\UserInThisOrganization`): someone who works in the current organization, never a user of another.

### What may stop a delete

`TasksDeleteCheckService` answers `GET /tasks/{uuid}/delete/check` with `can_delete` and the reasons. The list page's Delete opens the `DeleteDialog`, which shows them and deletes once YES is typed; the base `Controller` runs the same check before `DELETE /tasks/{uuid}/delete`, so a direct call is refused the same way (`DeleteRespectsDeleteCheckTest` fails for a delete route without its check). When another record comes to point at a task, add it to the check as a relationship (`name`, `count`, `label`, `message`).

### Deleted records: the Trash (P97)

A module whose model soft-deletes (the generated one does) appears on the Trash page with nothing to add: its deleted records are listed under its own tab for the users who may list it (`Tasks.list`), in their organization, named by the first of `name`, `title`, `original_name`, `number`, `code`, `username`, `email`, `key`, `label` the record has. Who deleted it and what went with it come from the activity log: the deletes of one request are restored together. Restore needs `Trash.restore`; Delete for good and Empty trash need `Trash.purge` and are refused for a file a record still uses (`media_references`) or a record the database still needs; `trash:purge` deletes for good what has been in the trash for 30 days (daily at 02:00), or for the module's own `"trash": { "keep_days": … }` (`null`: kept until deleted one by one; chapter 14, Trash). A module whose table another system reads declares `"trash": { "keeps": "aside" }` and drops `SoftDeletes`: its deleted records are really removed, and the trash lists and restores a copy (chapter 14). After a restore, Trash offers the record's own page: put what is left to do with a restored record there, as an action, never in Trash.

### A tab on Settings (P42)

Settings is one page of tabs: General, then the modules' own tabs, then Notifications and Security. A module adds its tab in `module.ts`:

```ts
settingsTabs: [{ key: 'tasks', label: 'tasks.settings.tab', icon: 'ListChecks', order: 10, permission: 'Tasks.edit',
                 component: () => import('./pages/TasksSettingsTab.vue') }]
```

The tab opens at `/<org>/settings?tab=tasks`. Without its `permission` it is hidden and the link opens General; `wide: true` gives it 1000px instead of 820px. The component draws its own cards and gets `read-only` (true for someone without `Settings.edit`; the page also wraps it in a disabled `fieldset` under the lock banner). A tab whose settings live behind the module's own API names its own edit permission, `editPermission: 'Tasks.manage'`: then that permission, not `Settings.edit`, decides the banner, the fieldset and `read-only`, so the module's users can keep its settings without editing the organization's General ones. Fields save as they change, with a "Saved" toast, as on the rest of the page; there is no save bar.

Its values are rows of the settings table in a group of the module's own: the module's seeder makes them (`SettingsModel::withoutGlobalScopes()->updateOrCreate(['organization_id' => null, 'key' => 'tasks_due_days'], ['group' => 'tasks', 'type' => 'integer', 'default_value' => '7', 'validation_rules' => 'required|integer|min:1', …])`), the tab reads `GET /settings/group/tasks` and saves one value at a time with `PUT /settings/group/tasks` (`{ settings: { tasks_due_days: 10 } }`, each value checked against its row's rules; an organization's own value is a copy the save makes), and code reads `SettingsModel::getSetting('tasks_due_days', 7)`.

### Actions beyond create, edit and delete

1. A service per action: `Services/TasksCloseService.php extends BaseService` (`rules()`, `process()`).
2. A route: `Route::post('/tasks/{uuid}/close', …)->middleware('permission:Tasks.close')`.
3. The permission in the seeder: `Helpers::savePermission(['name' => 'Tasks.close', 'title' => 'Close tasks', 'module' => 'Tasks'])`.
4. A button on the web, shown with `auth.can('Tasks.close')`.

### Actions on many rows at once (P99)

A list's batch mode (the Batch button, tick boxes, "All N that match") runs the module's bulk actions:

1. A service per action, called once per row as `execute($context, ['uuid' => $uuid])`. A row it cannot do throws (`ApplicationException` with the reason, e.g. "already closed"): that row is skipped and listed, the others go on.
   ```php
   class TasksCloseManyService { public function execute(array $data, array $params): array { … } }
   ```
2. List it on the list service, with the permission it needs beyond `Tasks.bulkAction`:
   ```php
   protected static array $bulkActions = ['closeMany'];
   protected static array $bulkActionPermissions = ['closeMany' => 'Tasks.close'];
   ```
   A list service whose `process()` reads filters of its own overrides `applyBulkFilters()` so All that match covers exactly the rows the list shows (`UsersListService` does).
3. On the list page, after `useListQuery`:
   ```ts
   useBatch(list, { endpoint: '/tasks', noun: t('tasks.noun'), openRun: (uuid) => router.push(orgPath(slug, `/reports/runs/${uuid}`)), actions: [
     { key: 'closeMany', label: t('tasks.batch.close'), icon: 'CircleCheck', allowed: () => auth.can('Tasks.bulkAction') && auth.can('Tasks.close') },
     { key: 'deleteMany', label: t('tasks.batch.delete'), icon: 'Trash2', danger: true, typeYes: true },
   ] })
   ```
   `ListCard` then shows Batch (only when an action is allowed) and `ListRows` the tick boxes; nothing else on the page changes, except that a cell holding a control (a select, a menu) should show plain text while `batch.on`, so a tap always ticks. `danger` asks first with the count; `typeYes` (deletes) needs YES typed. Never add tick boxes by hand.

### Importing a file of its records (P152)

`php artisan bootbox:module … --import` writes the block for the label column. A module lists the fields a file may
fill, and nothing else is imported:

```json
"import": {
  "fields": [
    { "key": "name", "label": "tasks.columns.name", "required": true },
    { "key": "task_status_id", "label": "tasks.columns.status", "choices": "workflow" },
    { "key": "assignee_id", "label": "tasks.columns.assignee", "by": ["email", "name"] },
    { "key": "location_id", "label": "tasks.columns.location", "required": true, "by": ["name", "code"] }
  ],
  "match": ["name"]
}
```

- `label` is a key of the web's words, the same one the list's column uses. The API reads it from the exported
  strings (`node web/scripts/export-strings.mjs`).
- `choices` is a fixed list, `"workflow"`, or a class whose `options()` answers `[{ id, label }]`, for choices decided when the
  file is read (the main roles a users file may give).
- `by` is for a declared reference (`references` in the same file): the columns a cell may name the record by,
  matched exactly, ignoring case. A name that matches two records is never guessed.
- `choices` is `"workflow"` (the module's statuses, by label or code) or a list of values.
- `match` lists the fields that find an existing record, which the user may then skip or update, the strongest first
  (`["code", "name"]`). A record found by a later field is left alone when it holds another value for an earlier one the row fills.
- `normalize` on a match field names a class whose `normalize(string): ?string` gives the value as the module stores it
  (`App\Modules\Kernel\Access\Auth\Services\Auth\PhoneAsStored` for a phone number).
- `create` and `edit` name the services a row goes through when the module's own create and edit are not the right
  door. Users names `UsersImportService`, which invites a new user as Add user does, and updates only the name and
  phone of an existing one. Its fields are then that service's inputs, not columns.

Rows go through `{Module}CreateService` and `{Module}EditService`, so an import meets the form's rules. The block
seeds `{Module}.import`; give it to a main role in `role_defaults` (Owner and Admin hold it already).
`ImportBlocksAreValidTest` checks that every block names real columns, references, words and services.

On the web, the list's More menu shows **Import from a file** with `<ListShare :import-of="{ module: 'Tasks', noun: t('tasks.title') }" />`
(`npm run make:module -- tasks --import` writes it, beside the API's `bootbox:module --import`)
(only to users who hold `Tasks.import`, never while viewing as someone). It opens the wizard (`openImport` from
`@/components/app/import`): Upload, Map, Values, Check, then the run's page. A scoped list passes
`context: { lock: { location_id: uuid } }` and `fixed: [{ label, value }]`, for a field its `form_context` declares.

### Who gets it by default

Owner and Admin hold every permission. What the Editor and Viewer main roles get of a module's permissions by default is the module's own call (P110), in its `module.json`:

```json
"role_defaults": { "editor": ["Tasks.list", "Tasks.view", "Tasks.create", "Tasks.edit"], "viewer": ["Tasks.list", "Tasks.view"] }
```

A product whose users do different jobs adds main roles of its own (P110: an id the shell does not have adds a role). One module declares each role; every module then says what it gets of its own permissions, by the role's key:

```json
"main_roles": { "coordinator": { "name": "Coordinator", "description": "Plans and assigns the work.", "base": "viewer" } },
"role_defaults": { "coordinator": ["Tasks.list", "Tasks.view", "Tasks.assign"] }
```

The role is seeded like the platform's four (shared, `role_type` system), so a user holds it as their one main role (P13) and an organization may edit its own copy. It starts from `base`: the Viewer's own set (`viewer`, the default, so the user still sees notifications, reports and requests), the Editor's (`editor`) or nothing (`none`). A module's `role_defaults` give only its own permissions; a role that needs another module's too lists them in `permissions`, e.g. `"permissions": ["Settings.list"]` for a role that keeps the module's Settings tab (with that tab's `editPermission`). Platform tools (Menus, Logs, Queue, Scheduled tasks) are never given. `GET /roles/main` lists every main role, the platform's then the product's, for the pickers. A repeated key or name, a platform key, or a `role_defaults` key no module declares fails when the app starts; `Kernel/Access/Roles/Tests/ProductMainRolesTest.php` shows the whole path with a temporary module.

A product whose roles replace the platform's Editor or Viewer leaves those out of every role picker and says which role an invitation starts with (P183): `"role_choices": { "hide": ["editor"], "invite": "coordinator" }`, in one module. A user who already holds a hidden role keeps it. A test that gives Editor or Viewer to a user, by an invitation or a change, uses `Tests\Support\OffersThePlatformsRoles`, which offers every role for that test: Bootbox's own do.

**A module added to a running product.** The next seed (every deploy runs `db:migrate --seed`, chapter 11) gives each main role what the new module's `role_defaults` give it: the shared Editor, Viewer and the product's own main roles gain the module's permissions they list, Owner and Admin hold all of them (an Admin whose platform permissions the product sets, `core_permissions`, holds every permission of the product's modules), and an organization's own copy of a main role gains what its shared row gained, keeping its edits. Only permissions **new in that seed** are given: the seed compares the catalog before and after the modules seed (`SystemSeeder`), so a permission that already existed and is missing from a role was taken away and stays away, and a new one an organization takes away after it arrived is not given back. So adding a name to `role_defaults` for a permission that is already seeded reaches a fresh database only; on a running one, an organization's admin gives it on the role screen. `Kernel/Access/Roles/Tests/ModuleAddedLaterTest.php` follows the deploy with a module added later. A module gives away only its own permissions; `tests/Conventions/ModuleRoleDefaultsTest.php` holds that. The platform's menu and role tests count a product's links, sections and defaults as the product's, so giving the Viewer read access to a product module does not break them.

### Files it keeps, and demo records

- A file the form reads itself or sends with its own request (an import, a list of recipients): `FilePicker local` keeps it in the page, `v-model` is the `File`, with no upload and no Media library; `:extensions="['csv']"` takes only those endings (P150). There is no other file control.
- A file in a form: `FilePicker` uploads it with `POST /media/attach`, which any user may use (no Media permission), and the user may open what they uploaded; the form sends the file's uuid and the service stores its id (`exists_in_org:media,uuid`). Opening a record's file is the record's own route (its permission, then `MediaService::getFileResponseForDownload`). The Media library (browse, `POST /media/create`) keeps its own permissions.
- A column that holds a Media id (`cover_media_id`): declare it in `module.json`, `"media_references": { "tasks": ["cover_media_id"] }`, so the Media library refuses to delete a file a task still shows. When your own code replaces or deletes the file, name the row letting go of it so only other records block the delete: `app(MediaService::class)->deleteFile($oldId, [['tasks', $task->id]])`. `MediaDeleteCheckServiceTest` checks that every declared column exists.
- The same without writing the swap yourself (P131): `use HasMediaColumns` with `public const MEDIA = ['photo' => 'image'];`
  stores `photo` (a media uuid in the request) as `photo_media_id` and gives it back as the uuid, never the id; the rule
  is `['nullable', 'string', 'exists_in_org:media,uuid']`. The web shows it with `MediaValue :uuid`; the phone takes it
  with `MediaField` (Camera and Files: uploaded at once when connected; in sync mode kept on the phone and sent after its
  record as an `attach` change; with no server kept on the phone, and backups carry it) and shows it with `MediaView`.
  A generated module gets all of this from a spec column `{ "name": "photo", "type": "media", "nullable": true }`.
- No two records sharing a set of columns (an item's price per price list and order type): `new UniqueTogether('item_prices', ['item_id', 'price_list_id', 'order_type'], $data, $id)` on each column of the set, and the matching unique index; generated from `"unique": [["item_id", "price_list_id", "order_type"]]`.
- Demo records for local screens: `Seeders/TasksDemoSeeder.php`. `DatabaseSeeder` runs it after `DemoSeeder`, inside the demo organization, never in testing or production. Return early when the records are there, so seeding twice adds nothing; add `"demo_after": ["Projects"]` when it needs another module's demo records first.

### A document with lines (P115)

An order, an invoice or a transfer is a header and its lines, saved as **one form, one draft, one save**. On the API, the Create and Edit services take the lines with the header:

```php
protected function rules(array $data, array $params): array
{
    return ['project_id' => ['required', 'exists_in_org:projects,id']] + $this->lineRules([
        'item_id' => ['required', 'integer', 'exists_in_org:items,id'],
        'qty' => ['required', 'numeric', 'gt:0'],
        'price' => ['required', 'numeric', 'min:0'],
    ]);
}

protected function process(array $valid, array $params): array
{
    $order = OrdersModel::create(Arr::except($valid, 'lines') + ['created_by_id' => $this->user()]);
    $lines = $this->saveLines($order, OrderLinesModel::class, 'order_id', $valid['lines'], ['item_id', 'qty', 'price']);
    $order->update(['total' => $lines->sum(fn ($l) => $l->qty * $l->price)]); // the server's numbers win

    return $this->ok($order, 'Order created', 201);
}
```

`saveLines()` updates a line by its `uuid`, creates one without, and deletes the lines the client left out, all inside the service's transaction; a uuid of another document refuses the whole save. Every line carries a client `id`, and a line's field error comes back as `lines.{id}.qty`, so the web shows it on that line. On the web, the form uses `DocLines` (the list with View, Edit and Delete; changes in a modal), and the details page `DocFlow` and `DocTrail`, from `@/components/app/doc-lines`.

### Behind an approval

Nothing to do: the module's own actions (`"actions"`), its delete, and creating and changing its records are listed on Approval workflows, off, and an organization's Owner switches one on. While it is on, everyone but the Owner asks for it, whichever way they come, and the module's own service runs once it is approved. In `module.json`:

```json
"actions": { "close": { "label": "Close", "effect": "The task is marked Done.", "approval": "on" } },
"delete": { "approval": false, "approval_why": "A wrong entry must go at once." },
"create": { "effect": "The task is on the team's list." },
"edit": { "approval": "on" },
"fields": { "name": "tasks.form.name", "due_date": "tasks.form.due", "owner": { "label": "tasks.form.owner", "module": "Users" } }
```

- `"approval": "on"` (or `true`): a new organization starts with it on, with one step, "The owner".
- `"approval": false` with `"approval_why"`: never behind an approval, and not listed. For what must not wait (taking access away), and what is a user's own.
- `"effect"`: the sentence approvers read. `"delete"`, `"create"` and `"edit"` also take `"label"` ("Delete a task" is made from the module's name).
- `"fields"`: the web's word for each field of the form, so a request and the record's History show "Due" and not "Due date" (in the reader's language: History's `changed_fields_labels`, beside the columns in `changed_fields_summary`). A field left out takes its import block's label, else its column in words. `{ "label": …, "module": "Users" }` names the module whose record a value points at, when neither `references`, a relation on the model nor the `exists` rule says so. Run `node web/scripts/export-strings.mjs` after a change: the API reads the words from `api/lang/<language>/exports.json`.

Something else your module does to a record (neither an action with its own route, nor its delete) can wait too. Name it in `module.json`, `"operations": { "archive": { "label": "Archive a task", "effect": "…", "class": "App\\Modules\\Custom\\Work\\Tasks\\Operations\\ArchiveTask" } }`: the class implements `App\Platform\Actions\RecordOperation` (who may ask, which record, why it cannot be done now, and doing it), and the one service that does it asks `ActionGate::holds('Tasks', 'archive', $task)` first and answers `ActionGate::refusal()`. `Kernel/Users/UserLocations/Operations/` has two examples. One that sets something the user chose also implements `KeepsValues`, and its service hands the checked values to `ActionApprovals::save()`: the request keeps them, shows what changes, and is run as the user who asked (`Kernel/Users/Users/Operations/ChangeMainRole.php`). Any other service that could set the same thing must refuse while it waits.

A create or an edit is held in its service, once the values passed their rules: extend `BaseService` (the scaffold does), or call `ActionGate::holdsSave($this, $valid, $params, $model)` before anything is saved and return its answer when it is not null. Its answer to a user whose save waits is a 409 with `data.approval`, what would change (`data.changes`) and who decides (`data.preview`); the same request sent again with `_approval: { "note": "…" }` in its body becomes the approval request (202, `data.approval_request`), so a child tab's route, a form's fixed fields and every rule hold for it. The request keeps the validated values. Once approved, the same service runs with them as the user who asked. So:

- **A service that takes a password, answers a key or takes a file must be ruled out** (`"create": { "approval": false, "approval_why": "…" }`): a request never keeps a secret, and cannot keep a file. A key named like one (`password`, `secret`, `token`, `pin`) is refused all the same.
- An edit that changes nothing is saved at once; only values that really equal the stored ones count as nothing ("0712" is not "712"; a number column's value is compared as a number, so -3.50 is -3.5000000), and what cannot be compared is asked for.
- A change is not run when the record changed after it was asked for: by its `version` (`HasVersion`), else by when it was last saved and the values being changed.
- What a service does as part of its own work is not asked about again: a create that calls another module's create is one operation. A second service that changes the same record in its own way says so: `holdsSave($this, …, as: ['Roles', 'edit'])` (`RolesUpdatePermissionsService`).

On the web and the phone the forms need nothing: `api()` meets the 409, "This needs approval" opens over the form, and once it is sent the form closes and its draft goes (`app/lib/held.ts` in each). `FormHost` changes the main button to "Request to save" or "Request to create"; a generated phone sheet does it with `useWaits`. The save itself fails with `NotSavedYet`: a caller that shows its own message for a failure returns on it first, and a form that uses neither `FormHost` nor `useFormDraft` closes itself with `onAsked`.

A delete is held only in the module's delete service: extend `BaseService` (the scaffold does), or start `execute()` with `ActionGate::holdsDelete($this, $params)`. A test fails for a listed module whose service does neither.

Only an action that is none of these (it stands on something else, or undoes itself on a rejection) needs a class: implement `App\Modules\Core\Approvals\Requests\Engine\ApprovalAction` (`Actions/TasksCloseAction.php`: who may start it, what it is about, what happens on approval and rejection; throw `ActionNotRun` with the reason when it no longer applies) and list it in `module.json`:

```json
"approval_actions": ["App\\Modules\\Custom\\Work\\Tasks\\Actions\\TasksCloseAction"]
```

Every organization then starts with a workflow for it (when Approvals is on, chapter 6), and your own code asks the gate before it runs. `tests/Support/ApprovalDoubles` shows seven complete examples.

### Reports

A report (P96, P109) is a definition over the module's data that the Reports page lists and the report viewer opens: filters, the report's own sorts and quick tabs, columns users show and pin, a totals row, an aggregate strip over every matching row, All rows, Group with the server's subtotals, the chart builder, saved views (mine or shared) and exports as Excel, CSV or PDF made in the background (P95). Extend `App\Platform\Reports\Report` (`Reports/OpenTasksReport.php`) and list it in `module.json`:

```json
"reports": ["App\\Modules\\Custom\\Work\\Tasks\\Reports\\OpenTasksReport"]
```

- `source()` is a query whose selected columns are named as the fields, already scoped to what the user may see (the model's own scopes; a location-bearing module applies its list service's scope). Joins and calculated columns are fine: the viewer reads it as a subquery.
- `rows()` instead of `source()` when the figures are worked out in code and never stored (money computed from an order, hours from a run's pauses): yield arrays keyed by the field keys and `rowKey()`. The platform turns them into a query of bound values (`Platform/Reports/LiteralRows`), so filters, sorts, search, totals, groups, the chart and exports work the same. They are worked out once per report object (one request, one export) and kept for `rowsCacheSeconds()` (0 by default) for the same organization and user. Give one of the two; a report with neither or both fails. Every row is read, so keep it to what fits in memory (a few thousand rows).
- `fields()`: `key`, `label`, `type` (`text`, `number`, `money`, `date`), `group` (rows can be grouped and charted by it; a short set of values also becomes a select filter) and `agg` (a number field's default total: `sum`, `avg`, `count`, `min`, `max`).
- `quick()` (P109): `'status'` gives the tabs All plus that field's values with counts; `['key' => 'status', 'values' => [...]]` fixes them and their order; `null` (the default) gives none.
- `sorts()` (P109): `[['value' => 'due_at', 'label' => 'Due']]`; `null` gives the date, money and number fields in field order. Nothing else is ever sorted or filtered on.
- `permission()` defaults to `{Module}.list`; without it the report is not listed and opens as not found.
- `view()` (P96) is how the report opens before anyone saves a default view: `['cols' => [...], 'pinned' => [...], 'aggs' => [...], 'group' => '', 'sort' => 'date', 'order' => 'desc', 'chart' => ['type' => 'bar', 'x' => 'project', 'ys' => [['key' => 'amount', 'agg' => 'sum']], 'series' => 'stage']]`, any part of a saved view's state. What it leaves out is the viewer's own default; a column, total, group, sort or chart it cannot have fails when the definition is built.

The Media module's `Reports/FilesReport.php` is the example; `ReportViewerTest` shows a report with neither quick tabs nor sorts, `ReportComputedRowsTest` one whose rows are worked out in code, and `ReportViewerBuilderTest` its groups, chart, views and exports.

### On the phone, offline (sync mode)

A module made with `--sync` (or given `"sync": {}` in its `module.json`, a `version` column and the `HasVersion` model concern) is kept on phones in sync mode. The phone module from `make:module` needs nothing more either: its records live in the phone's generic store (chapter 10). On the API: `GET /api/sync/changes` sends its changes (only the user's organization and locations, only with `Tasks.list`), and `POST /api/sync/push` applies the phone's queued changes **through the module's own Create, Edit and Delete services**, so validation and rules stay the server's. A change is applied once even if sent twice; an edit of an older version is a conflict the phone shows to the user; a change the user may not make is refused with why. Chapter 10 covers the phone side.

### Pickers and search when the records are not called `name`

Pickers (`/select/Tasks`) and global search show and match a record's `name`. A module whose records are called by another column says so on its model:

```php
public const SELECT_LABEL = 'title';
```

Nothing else is needed (no `format{Module}` method in the platform). A picker that names its own `?label=` column still wins.

When the label is not one column (built from a relation, or from several columns), the module supplies its own picker
query: a class in its folder implementing `App\Platform\Http\ModuleSelect`, named in `module.json`:

```json
"select": "TasksSelect"
```

```php
class TasksSelect implements ModuleSelect
{
    public function query(string $search): Builder
    {
        $query = TasksModel::query()
            ->join('locations', 'locations.id', '=', 'tasks.location_id')
            ->select(['tasks.*', 'tasks.number as name', 'locations.name as sub']);   // the label `as name`, a second line `as sub`
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('tasks.number', 'like', "%{$search}%")->orWhere('locations.name', 'like', "%{$search}%"));
        }

        return $query;
    }
}
```

The class name is relative to the module's namespace (or a full class name). Keep the table's own `id` (and `uuid`) in
the select. The picker, the current choices' labels, the global search and `SelectController::labels('Tasks', $ids)`
all use it; the platform still adds location scoping, `?filter[]`, exclusions and paging. A view service names a foreign
key with `SelectController::labels()` (`[id => ['id', 'uuid', 'label', 'sub', …]]`, with the flag for a record that is archived, deleted or out of reach), so a
`RecordLink` shows the record the way its picker does: `restricted`, or no `{Module}.view` permission, is plain text with a lock and the reason; `deleted` is struck through with "Deleted"; `missing: true` (a key whose record is gone) reads "No longer exists". Requests (`Core/Approvals/Requests/RequestsSelect.php`) is the
example.

### Global search

```json
"search": { "key": "tasks", "label": "Tasks", "icon": "ListChecks", "route": "tasks", "title": "name", "rank": 50 }
```

A result opens its record page when the web app has one at `<route>/<id>` (`tasks/:uuid`), and otherwise the module's
list, searched for the result's title.

The line under an empty search names what this user may search (`GET /search/groups`), so it needs nothing from the module.

### Write to the log (P113)

A feature is not done until it writes to the log users can read: the Logs page (P97), never only Laravel's own file. A job, a scheduled task, a call to another system or a destroy writes its lines with `App\Platform\Support\AppLog`:

```php
AppLog::info('Tasks', 'export.done', 'Tasks exported', ['rows' => $count, 'ms' => $ms]);
AppLog::warning('Tasks', 'webhook.refused', 'The webhook refused a call', ['status' => $res->status()]);
AppLog::error('Tasks', 'export.failed', 'The export failed', AppLog::reason($e));
```

A line keeps counts, ids and codes only (the context drops any free text, so a name, a message or a phone number never reaches it), repeated lines are throttled, and logging never breaks the feature. Its test asserts the main line reaches the log (`Kernel/System/Logs/Tests/AppLogTest.php` shows how). Requests, errors and record changes are already logged by the platform.

### A scheduled job

A command in `Commands/` (registered automatically) and in `module.json`:

```json
"schedule": [{ "command": "tasks:remind", "frequency": "dailyAt", "at": "08:00", "without_overlapping": true }]
```

### Something every new organization starts with

Listen for `App\Modules\Kernel\Organizations\Organizations\Events\OrganizationCreated` in the module's own `Providers/TasksServiceProvider.php` (registered automatically).

### Changing a core module's behavior

Never edit the core file. Bind your own class in your module's provider:

```php
$this->app->bind(UsersCreateService::class, ProductUsersCreateService::class);
```

### A notification channel of its own

A product sends notifications through a channel the platform lacks (WhatsApp, a team chat) by implementing `App\Modules\Kernel\Messages\Notifications\Channels\ChannelSender`: its `key()` ("whatsapp") and `send($notification, $payload)`, which returns `DeliveryResult::sent($ref)` or `DeliveryResult::failed($reason)`. Tag it in its module's provider:

```php
$this->app->tag([WhatsAppChannel::class], NotificationChannels::TAG);
```

Its key is then a channel that notification mappings and subscriptions accept, and every notification on it goes through `send()`. A notification on a channel nobody sends fails with the reason, never quietly becoming an in-app one. To send every SMS another way, bind `SmsGateway` instead.

### A notification users follow

A notification users choose to get is a notification action the module's seeder adds with `is_subscribable` true, and
a mapping per channel. Users and roles follow it in Notification subscriptions, at one location or all, on some
channels or every one. The module sends it with
`app(NotificationDispatchService::class)->dispatchToSubscribers('<action>', $data)`: everyone who follows it, or holds
a role that does, at the current organization's locations, active, once each, on the channels they chose. `$data` may
carry `icon` (a Lucide name) and `action_url` (`/<organization>/…`), which the bell and a push notification open.

### The example product

`tools/examples/scenarios` is a product's changes to the platform made the way this chapter describes: a module of its
own in each app and its words, nothing else. `tools/examples/scenarios.json` lists every change a product was found to
ask for, each with the test that proves it or why it is still a known gap; read it to find how a change is made.

### Where files are kept

Media writes a new file to the organization's **Default disk** setting, else the product's `MEDIA_DISK` (`config('filesystems.media_disk')`: `s3`, or any disk in `config/filesystems.php`), else `local`, never the public disk. Each file remembers its disk, and Media views, downloads and deletes it there (`MediaModel::storage()`, `readStream()`). The **Max upload size** and **Allowed file types** settings narrow the code's limits (500 MB, and the types `MediaCreateService` accepts), never widen them; a product changes the code's limits by binding a subclass that overrides `allowedExtensions()` or `maxKilobytes()`.

### A figure on Home

A module adds a figure to Home's tiles from the API, declared in its `module.json`:

```json
"dashboard_figures": ["App\\Modules\\Custom\\Work\\Tasks\\OpenTasksFigure"]
```

The class implements `App\Modules\Core\Work\Dashboard\DashboardFigure`: `key()`, `label()` (in the request's language), `icon()`, `value()` (counted in the current organization), `hint()` and `permission()` (null for everyone). `GET /dashboard/stats` sends it in `figures`, only to the users its permission allows, and Home shows it after the platform's tiles.

### A card on Home

A module may put a card on the Home page, above the platform's figures. In its `module.ts`:

```ts
export default defineModule({
  key: 'Tasks',
  routes,
  dashboardWidgets: [{ key: 'my-work', component: () => import('./pages/MyWork.vue'), order: 10, permission: 'Tasks.list' }],
})
```

`permission` hides the card from users without it, `order` sorts (lower first), and a dynamic import loads the card only on Home. A card is an ordinary component and fetches its own data.

### A details page, tabs, child lists

**A document with lines (P115)** (a quote, an order) keeps its lines in its own module: a `{table}_lines` table and a
`{Module}LineModel` beside its model, with no routes or permissions of their own. The model declares them and its number:

- `use HasDocumentLines, HasDocumentNumber;` with `const LINES = ['model' => QuotesLineModel::class, 'key' => 'quote_id', 'columns' => ['item_id', 'qty', 'price', 'disc', 'vat'], 'kind' => 'sale', 'prices_include_vat' => false, 'editable_status' => 'draft']`
  and `const NUMBER = ['column' => 'number', 'prefix' => 'QT']` (made on create, never taken from the request). The
  header keeps `subtotal`, `tax` and `total`.
- The create and edit rules add `...$this->lineRules([...])` (`false` on edit, so a status change may leave the lines
  out) and `'total' => ['nullable', 'numeric']`. The scaffolded create and edit already save them
  (`splitDocumentLines`, `saveDocumentLines`): in order, the server's totals stored, a claimed total a cent off a 409,
  a bad line's error keyed by its id, and the lines refused once the status is past `editable_status`.
- **How VAT shows.** `'vat' => 'beside'` in `LINES` keeps prices before VAT and shows each line's amount with its own VAT
  beside it (`<DocLines vat-beside>`); both are rounded per line, so the columns add up to the totals. `'vat' => 'none'`
  is a business that charges no VAT (`<DocLines no-vat>`): the word shows nowhere and the lines are saved with VAT 0.
  When it depends on the document (the business it is sent from), the model says it in `lineVat()`, read with the header
  as it is being saved. An edit that changes the business sends the lines too, so the totals are worked out again. An
  item's `units` is its unit for any quantity but 1 (`1 month`, `12 months`). On the phone, `LinesField` and `LinesCard` take the same
  props, and the phone's `LineTotals` the same mode (10-phone-app.md).
- **Amounts show their cents**: a whole one reads 1,500, any other 1,500.50, on each line, in the totals and in a report's
  money columns (its PDF too), so the lines add up to the total on the page. Show your own amounts with `money()` from
  `@/components/app/doc-lines`, or `formatAmount(value, 2)`.
- **Picked from the product's own list (P175).** When the user chooses by more than a name (which batch, when it expires, how
  many are left), give `DocLines` a `picker`: Add calls it with `{ taken, pick }`, the module shows its own list in a dialog,
  and `pick(id)` opens the same line form with that item fixed, its `facts` (from `itemOf`) and its limit (`limitOf`) above
  the fields. A quantity over the limit is refused there; the service must refuse it too. Never write a second line editor.
- **Numbers the user types.** `NumberInput` (`@/components/ui/number-input`) groups thousands while typing and gives plain digits
  (`'12500.5'`), so a number typed or pasted with commas is read right. `decimals` is 3 by default, 2 for money, 0 for whole
  numbers. `DocLines` uses it for quantity, price, discount and lots. Where barcodes are scanned, give `DocLines` a
  `refuseQty(v)` (`NumberInput`'s own is `refuse`): the words it returns show under the field and the number from before
  stays. Bootbox sets no limit of its own on a quantity; a limit is `limitOf`'s.
- **A discount as money.** `'discount' => 'amount'` in `LINES` makes `disc` an amount (a `decimal(14, 2)`, not a percent),
  refused above its line's own amount. On the web `<DocLines discount-amount>` and `toDocLines(rows, { discountAmount: true })`;
  on the phone `discount-amount` on `LinesField` and `LinesCard`, and `documentTop(t, rec, { discountAmount: true })`.
- **What else a line may hold.** `units` lets the quantity be counted in a unit (kept as `line.unit`); `lineFields` with the
  slots `line-top`, `line-bottom` and `line-view` adds the module's own fields. Add their columns to `LINES['columns']` and the
  rules, and name them in `toDocLines(rows, { columns: ['unit', 'batch_id'] })` and `fromDocLines(lines, saved, { columns: … })`.
- **Many new records in one save** (goods received from one paper) are not a document's lines: `EntryRows`
  (`@/components/app/entry-rows`) keeps a box of fields per record on the page, and the service saves all or none.
- The view loads `lines.item:id,uuid,name`. On the web the form holds them in the same draft (`toDocLines`,
  `fromDocLines`, `savedLineIds`, `useLineItems` for the item names and prices, `docLineErrors`) and the details page
  shows them read-only on the Overview (`overview-extra`) and on a Lines tab (`own-tabs`, `tab-bodies`).

**Actions (P84)** are declared once per side, and the platform does the wiring:

- `module.json`: `"actions": { "close": { "label": "Close", "icon": "CircleCheck", "button": "header", "confirm": true, "bulk": true, "approval": true, "effect": "The task is marked Done." }, "reassign": { "label": "Reassign", "button": "more", "fields": true } }`.
  Each gets `POST /api/tasks/{uuid}/close` on the platform's action controller, guarded by `Tasks.close` (seeded with
  the module's permissions). The record is found within the user's reach (404 otherwise) and the action runs in a
  transaction. `bulk` puts it on `/tasks/bulk-action`, where a row it cannot apply to is skipped with the reason.
  Any of them can wait for approval ("Behind an approval", above): while the organization's workflow for it is on, the
  route answers 409 and the request goes through the gate; once approved, the same service runs. `approval` starts it on.
- `Services/TasksCloseService.php` extends `ModuleAction`: `handle($record, $data)`, plus `rules()` for an action with
  fields. Throw an `ApplicationException` when it cannot apply; its message is the reason the user reads.
- `module.ts`: `actions: [{ key: 'close', label: 'tasks.actions.close.label', icon: 'CircleCheck', button: 'header', confirm: true, bulk: true, approval: true }, { key: 'reassign', …, button: 'more', component: () => import('./pages/TasksReassignDialog.vue') }]`.
  The scaffolded details page places them (`useRecordActions`) and the list puts the bulk ones on its batch bar
  (`useDeclaredBatch`). A dialog gets `row` and `submit(data)`.

**A child tab (P86)** is the child module's own list, scoped to the parent record. The child declares it, once per
side, and the parent is never touched:

- `TaskNotes/module.json`: `"tab_on": { "Tasks": { "key": "notes", "via": "task_id", "tab": "Notes" } }` gives
  `/api/tasks/{uuid}/notes/list`, `/create`, `/{note}/view`, `/edit`, `/delete/check` and `/delete` on the notes
  module's own controller, guarded by its permissions. The task is found within the user's reach (404 otherwise),
  the rows are its notes only, and `task_id` is set by the route (another value is a 422).
- `task-notes/module.ts`: an extra tab with `child`:
  `extraTabs: [{ on: 'Tasks.notes', label: 'taskNotes.tabOn.notes', permission: 'TaskNotes.list', child: { via: 'task_id', column: 'task' }, component: () => import('@/modules/task-notes/pages/TaskNotesPage.vue') }]`,
  with `'Tasks.notes': true` in `RecordExtraTabMap`. The list page, given `parent`, lists through those routes with
  its own search and no heading, leaves out the `column` that names the parent, and opens its form with the parent
  locked (`LockedField`).

A scaffolded module serves both its own routes and a parent's tab: its controller uses `ChildScope`.

The generated `TasksDetailPage.vue` is the starting point: add tabs to its `tabs` (and to `module.ts`, so a link can open them) and their bodies to the `#default` slot. Follow the kit: a details page with tabs in `?tab=` (P26, P39), child tabs as the child module's own scoped list (P86), related records as `RecordLink` (P85). The Roles and Locations modules (`web/src/modules/roles`, `…/locations`) are complete examples.

A module may also add a tab to **another** module's details page (its own view of a core record, e.g. a location's
tasks) with `extraTabs` in its `module.ts`; chapter 2 shows the declaration.

### Approval-gated actions next to the platform's

A product's own gated actions (`"approval_actions"`) appear in the workflow catalog, the workflows list and the
approver options next to the platform's. The approval tests register one such action (`ProductActionDouble`) beside
the seven samples, so they hold for a product with its own actions too.

### Its form, opened from anywhere

The generated `module.ts` declares the create form (`forms: { create: … }`), so any screen opens it with
`openForm('tasks.create', { prefill: { title: 'Inspect the roof' }, after: 'stay' })` and a link with
`?form=tasks.create&prefill[title]=…`. To let a screen fix a field ("New task for this project", the project locked),
name the field in the API's `module.json`, `"form_context": { "project_id": "Projects" }`, and show it with
`LockedField` when `fc.locked('project_id')` (chapter 2, "A form opened with settings"). A module made before generator
contract 15 takes the form's new footer, its settings and the declaration with `npm run make:module -- <name> --catch-up`.
Since contract 16 the form's `Field` import is in its header (every form draws one), not the generator's imports slot.

### Its user guide (P98)

Every task a user does on the module's screens gets an article in the module's own folder,
`api/app/Modules/<tier>/<group>/<Module>/Help/en/<id>.md` (and `Help/sw/` when there is a Swahili one): front matter (`id`, `title`, `module`, `screens`, `who`, `related`), the
steps in Markdown, and `::: shot` specs for the numbered pictures. `screens:` lists the **route names** whose How do I…
offers the article. Run `node tools/help/build.js`, commit the article and `docs/help/`, and the article is in Help and guides;
`node tools/help/build.js --check` fails when it is out of date. Its pictures are not part of the module's pull request
(kit P171): they are listed as missing, the article shows "The picture for this step is coming." in their place, and a
Help pictures pull request takes them (`docs/help/README.md`). The articles are the product's own text, so no permission hides them; say who may do the task in `who:`.

## 4. Checklist before the pull request

- [ ] `php artisan test` and `vendor/bin/pint --test` pass.
- [ ] `npm run typecheck`, `npm run lint`, `npm run test:unit`, `npm run i18n:check`, `npm run build` pass.
- [ ] Every new string has its English (the tests fail otherwise); add the Swahili, or it shows in English until you do.
- [ ] Every route names its permission; every button checks it on the web.
- [ ] Nothing about the module lives outside its two folders (its guide articles live in `docs/help/`).
- [ ] Each new task has its article and `node tools/help/build.js --check` passes.

## On the calendar (P128)

A module whose records have dates puts them on the organization's calendar (`/<org>/calendar`, the Calendar module) by
naming the columns in its `module.json`:

```json
"calendar": { "start": "start_date", "end": "end_date" }
```

`end` is optional: without it a record sits on its start day; with it, it is a bar from start to end. Both must be date
or datetime columns of the module's table (anything else fails loudly when the calendar loads). A user sees the
module on the calendar only with its `{Module}.list` permission, and only the records its list would show them (the
organization, and the locations they reach for a location-scoped module); a record opens its page in the record dialog.
`GET /api/calendar?start=YYYY-MM-DD&end=YYYY-MM-DD` (at most 100 days) answers `{ sources, items }`;
`app/Modules/Core/Work/Calendar/Tests/CalendarTest.php` holds the rules. A generator writes the key from the spec's
`calendar`.
