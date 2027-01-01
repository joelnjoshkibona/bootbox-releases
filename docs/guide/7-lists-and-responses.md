# 7 · Lists and the API's answers

## Every answer has one shape

```json
{ "status": true, "code": 200, "message": "Records fetched successfully", "data": … }
```

A refusal is `status: false` with the HTTP code (`403`, `404`, `409`, `422`); validation answers `422` with `errors: { field: ["message"] }`, already in the user's language.

### Refusing a save for a reason of your own

Permissions say what a user may do. A product can have another reason to refuse a save: the copy is read only, or the feature is outside the organization's package. Answer it with a `reason` and the sentence for the user, in their language, for example from a middleware the product's provider adds with `ApiMiddleware::after()` (chapter 2):

```php
return response()->json(['status' => false, 'code' => 403, 'reason' => 'read_only', 'message' => __('shop.read_only')], 403);
```

The web and the phone show that sentence themselves for every save, delete and action (`app/lib/refused.ts` in each): "Nothing was changed" and your message. The form stays open, and no screen adds "Try again". A product writes nothing for it on the web or the phone.

- Without a `reason`, a 403 is the form's to show, as before.
- Let reads and signing in through: the message is only for writes of a signed-in user.
- What the user did not ask for (a draft, a read mark, a sync) says nothing. A write of your own like that is sent with `api(path, { …, quiet: true })`.
- The save fails with `SaveRefused`, which is a `NotSavedYet`: a form of yours that shows its own message for a failure returns on it first, as for a save that waits for approval ([new-module.md](new-module.md)).

## The list contract (P87)

`GET /api/<module>/list` takes:

| Query | Meaning |
| --- | --- |
| `filters[<field>][operator]` and `filters[<field>][value]` | `eq neq gt gte lt lte in nin contains begins ends between null not_null`, only on the service's `$filterableFields` |
| `filters[search][value]` | a LIKE over `$searchableFields` |
| `params[page]`, `params[per_page]` (≤ 100) | paging |
| `params[sort]`, `params[order]` (`asc`/`desc`) | only `$sortableFields`; ties break by id |

and answers `data: { data: [rows], meta: { current_page, last_page, per_page, total }, filterFields: [...] }`. `GET /api/list-counts/<Module>?field=<field>` gives the value counts for filter chips. Every scaffolded module exports its list (P39, P87): `GET /<module>/list/export` streams the list's whole view (search, filters, sort, scope) as CSV through `ListExportController` and the module's `Services/<Module>Csv.php`, whose `columns()` names each header (a key of the web's strings) and how a row gives its cell. `POST` to the same path makes the same file as a run (P95, a `reports` row of type `list`, answering `202`): `GenerateReportJob` writes it as the user, inside their organization, checking the route's permission again, and its page shows the first rows, Download, Cancel and Run again, and under "What was asked" the list's file, its filters and its sort. The web list's Export button (ListShare) POSTs; `GET` stays for scripts, so the route is `Route::match(['get', 'post'], …)`: `ListExportsTakePostTest` names any route through `ListExportController` that takes GET only (a module made before generator contract 15), whose Export would answer 405. With the Reports module switched off nothing is bound to `ListExportRuns` and `POST` sends the file at once. A module that imports (no Core module does) has its own route call `app(ImportRuns::class)->start(<its list service>, $file, '<Module>.import')` for a real import, which answers `202` with a run of type `import`: the file is kept privately until the job calls the list service's `execute_import()` as the user who asked, then deleted, and the run's page shows the rows imported and those that were not, each with why. Its dry run, which only checks, answers at once. The headers' words are the API's copy of the web's strings (`api/lang/{en,sw}/exports.json`): run `node web/scripts/export-strings.mjs` after changing a module's CSV or its words (it picks up every key a `*Csv.php` asks for; the scaffolder and the generator run it). Users still has its older `GET /users/list/export?format=csv|xlsx|pdf`, which calls its list service with `export: true`. On the web `useListQuery(path, …)` speaks all of it and keeps it in the page's address.

## Reports (P96, P109)

A module's reports (`"reports"` in its `module.json`, see new-module.md) are served by the Reports module with the same contract: `GET /api/reports/catalog` (the reports the user may open), `GET /api/reports/view/{key}` (the definition: fields, `quick` and `sorts`), `GET /api/reports/view/{key}/rows` (the list contract; `params[paginate]=false` is refused with `422` above the `report_all_rows_limit` setting), `…/aggregate` (totals over every matching row, `aggs[field]=sum|avg|count|min|max`), `…/counts` (the quick tabs) and `…/export` (CSV of every matching row). The filters and sorts allowed are the report's fields and sorts, nothing else.

The rest of a report (P96) sits on the same endpoints, every figure computed by the server over every row the view matches:

- **Group**: `…/aggregate?group=field` adds `groups` (each value with its row count and subtotals, paged by group: `params[page]`, `params[per_page]`); `group_counts=1` adds how many groups each groupable field makes (the panel's Group by). `…/rows?group=field&group_values[]=…` gives those groups' rows, together and in the view's sort. A `date` field groups by its day.
- **Chart**: `GET …/chart?x=field&bucket=day|week|month&ys[0][key]=…&ys[0][agg]=…&series=field&top=N` gives the categories and one series per measure (or per value of `series`); dates stay in order, anything else is largest first, cut to the top N.
- **Saved views**: `GET …/view/{key}` carries `views` (the user's own and the shared ones); `POST …/views`, `PUT|DELETE …/views/{uuid}` (only the owner's). A view's `state` is checked against the report's fields and sorts; it keeps the filters, sort, columns, pins, totals, grouping, `all` (every row on one page) and the chart with `show_chart`, never the search. Table `report_views`, one default per user and report.
- **Exports (P95)**: `POST …/run { format: xlsx|csv|pdf, filters, params, cols, aggs, group, view }` answers `202` with a run (a `reports` row, type `view`) that `GenerateReportJob` makes as the user, inside their organization: every matching row, grouped rows under their subtotals, a totals row. A PDF of more than 5,000 rows is refused (export Excel or CSV instead). `GET /api/reports/runs/{uuid}` is the run's page (`…/download`, `POST …/rerun`, `…/cancel` while it waits, or while an export runs: the job checks about once a second, stops and keeps no file; a batch's action is done in one step, so it can't stop part way). A failed run's `error_message` holds one problem per line, and its page lists them under a summary; the `report.completed` notification opens it. A run is numbered by its id (`number`: `JOB-0041`), on its page and in My exports and reports. A run is its requester's own; whoever sees the Queue (`QueueManager.view`) also opens anyone's run and its file, read only (`mine: false`: no Cancel, no Run again). A queued job may name its own page in its dispatch data (`page`, as `GenerateReportJob` does with `reports/runs/<uuid>`), and Queue opens that page instead of the job's details. Its file is kept on the private disk under `report-runs/<uuid>/` (never a Media row, so the Files page and `Media.list` never show it), downloaded only through the run, and deleted `report_files_keep_days` days after it was made (7 by default, a General setting) by the daily `reports:expire` task, which leaves the run marked `expired` (download answers `410`; Run again makes a new one). Deleting a run deletes its file. While a run is made its page shows `progress` (0–100); a finished one carries `expires_at`, `keep_days` and, in `result.preview`, the file's columns and first 10 rows. `GET /api/reports/runs?tab=running|ready|failed&page=` is **My exports and reports** (`/<org>/my-jobs`, the avatar menu): the user's own runs, newest first, with each tab's count (`failed` holds failed, canceled and expired runs).

The web viewer shows the report first (P185): its chart, its table, and one button, **Chart and table**, that opens everything shaping it in a panel (`ReportPanel.vue`: Chart, Table, Saved views), beside the report from 1024px and from the bottom below that. **Save** shows when anything a view keeps has changed.

Its chart uses **Highcharts** only (P96), as the `charts` chunk loaded when a report draws its chart (`vite.config.ts`). Highcharts is free only for non-commercial use: a product run for a customer records its Highcharts license in its decision log.

## Bulk actions and batch mode (P99)

`POST /api/<module>/bulk-action { action, mode: 'ids', ids: [...] }` or `{ action, mode: 'filter', filters: {...} }`, behind `<Module>.bulkAction` (and the action's own permission, when the list service names one in `$bulkActionPermissions`). `filters` are the list's own (search included, as `GET …/list` reads them), so "All N that match" is exact for any number of rows; the older `{ filter: { filters } }` is still read.

The server fixes the rows when it starts, inside the user's organization and locations. Each row is done in its own transaction and checked against the action's rules; a row that cannot be done is **skipped with its reason**, never an error for the whole batch:

- up to 100 ticked rows: `200 { done, skipped: [{ uuid, label, reason }], succeeded, failed, total, … }`;
- All that match (`mode: filter`), or more than 100 rows: `202` with a background run (P95, a `reports` row of type `bulk`): `GET /api/reports/runs/{uuid}` shows what was done and what was skipped, and the `report.completed` notification opens it. With Reports switched off the rows are done at once, up to the list's cap (1,000).

**While the action waits for approval** (chapter 14), the batch is one request: `409` with `data.approval` and `data.rows` (how many, the first five, and `left_out`: the rows the action cannot apply to, or that already wait, each with why). The same body sent again with `_approval: { note }` becomes the request (`202`, `data.approval_request`). It is approved or rejected as a whole and then run in the background as the user who asked, each row checked again. The list service has nothing to write for it; an action that is not one of the module's own (`$bulkActions`) waits when an action of that key does (`delete`).

On the web, `useBatch(list, { endpoint, noun, actions })` gives the list its batch mode: the Batch button after Sort, tick boxes, Tick this page, All N that match, the actions bar, the confirmations and the result (see new-module.md, "Actions on many rows at once").

An action's `confirm` is a text, or a function of what is ticked (`{ count, all, rows }`) when the user must see more than a
count: `confirm: ({ rows }) => …` with the amount in all. `rows` holds only the ticked rows of the page on screen, so say so,
or leave the amount out, when `count` is larger.

## Imports (P152)

A module that declares an `"import"` block in its `module.json` (see new-module.md) imports files through the Imports
module (Core). Each address checks the module's own `{Module}.import`, and a module without a block answers 404:

- `GET /api/imports/<Module>/template`: an Excel file with the fields' labels as headers (a required one marked `*`),
  an example row, and a Choices sheet with what each reference and choice may name.
- `POST …/read { file }`: a CSV (UTF-8, comma or semicolon) or the first sheet of an Excel file, up to 10 MB and the
  `import_rows_limit` setting (10,000 rows). The file is kept privately under a token for a day. It answers the
  headers, the row count, the fields, and a suggested `mapping` (`header → field`): the user's last mapping for that
  module, then a field whose label (in any of the product's languages) or key reads the same.
- `POST …/values { token, mapping, values?, context? }`: each value that names no record or choice, or more than one,
  listed once with its row count, so the user says what it means (`values: { field: { "Arusa": 12 } }`).
- `POST …/check { …, exists: skip|update, wrong: nothing|skip }`: a dry run, with the counts of new, existing and wrong
  rows and each wrong row with why.
- `POST …/start { … }`: keeps the mapping for next time, then answers `202` with a run (a `reports` row, type
  `import`) that `GenerateReportJob` imports as the user, in their organization. Imports shares the Reports
  module's switch.

Each row goes through the module's own create service, or its edit service for an existing record when `exists` is
`update`: a blank cell never clears a value. `context` fixes a scoped list's fields, as a form opened with settings
does (`{ lock: { location_id: <uuid> } }`). A reference resolves only among the records the user's pickers offer. With
`wrong: nothing`, one wrong row imports nothing and the run fails with every wrong row listed. With `skip`, the other
rows go in. Either way the run's file is "<name> - not imported.csv": the rows that did not go in, in the file's own
columns plus Why, to fix and import again.

## Sync (P102)

For phones in sync mode, two endpoints cover every module that opts in with `"sync"` in its `module.json`:

- `GET /api/sync/changes?since=<cursor>&modules=Tasks,Projects&limit=200` → `data: { changes: [{ module, id, op: upsert|delete, record, version }], cursor, has_more }`. Oldest first; deletions included; the user's organization and locations only; a module only with its `.list` permission. Keep the `cursor` and send it back as `since`.
- `POST /api/sync/push { changes: [{ key, module, op: create|edit|delete, id, record, version }] }` → `data: { results: [{ key, status: done|conflict|refused, record?, reason?, errors? }] }`. In order; each `key` is applied once (remembered 30 days); `conflict` carries the server's record; `refused` says why. The `id` of a new record is the phone's ULID and becomes its `uuid`.

## The three views of a list (P173, generator contract 19)

`ListRows` draws a list in the view the user chose under **View** in the card's toolbar:

| View | Shows |
| --- | --- |
| Full table | every column; scrolls inside its card, with the header, the name and the row's buttons in sight |
| Fit table | the columns that fit whole; the others behind "+N more", which opens them under the row |
| Cards | the name with the status at its right, two labeled lines and "Show N more"; with a number, the status (left) and the number (right) have a line of their own |

A phone starts on cards and a wider screen on the fit table; `useListQuery(endpoint, { view: 'full' })` sets another start for one list, and `list_view` in `web/src/product/settings.json` for every list, the platform's included (chapter 9). <!-- guide-paths: allow (a product's own file) -->
The same dialog is where each user hides and orders the columns and chooses comfortable rows (61px with the
line under the name, 56px without) or compact ones (28px). `views.ts` remembers all of it in the browser, per user and per
list (a list is known by its endpoint), and the view for phones apart. None of it is in the URL. A list of plain rows, with
no picture and no line under the name (Permissions), starts compact: `useListQuery(endpoint, { compact: true })`.

**The toolbar is one line at every width**: Filters, Clear, Sort and Refresh on the left; View, More (`⋯`) and the module's
main button on the right. More holds what is used now and then, by name: Select many rows (a list with `useBatch`), then what
`<ListShare>` in the `#actions` slot adds: Import from a file, Export, Copy link to this view. `ListShare` draws no button of its
own there. A module's own rare action belongs on the record or in batch mode, not in the toolbar.

A module declares its columns once, for all three views:

- `identity` (the name, exactly one) and `hero` (a number at the right, at most one) always show.
- `priority`: the highest number goes behind "+N more" first (of equal ones, the last), and the lowest ones are a card's first lines. Once a user
  has ordered the columns, their order decides instead.
- `status`: a badge, on a card at the left across from the number.
- `flag: true`: a notice few rows have ("Waiting for a new password"). It is never a column and never hidden: a badge
  beside the name in every view. Anything the work depends on is a flag or in the name, because a user can hide a column.
- `fold: 'badge'`: a short code drawn as a badge, on a card beside the name. A badge that reads only under its header
  ("On", "Off") is not one: leave it out, and a card shows it on a labeled line.
- `right: true` for a number, `mono`, `muted`, `sort`, `variant`, and `indent` for a tree.
- `text(row)` is the value in words. Its label is always beside it, so it needs no unit of its own ("12", not "12 users").
  A `#cell-<key>` slot is drawn instead wherever the column shows, with `folded` true under the row and on a card. When
  `text` is empty a card leaves the line out, so give it a value even when a slot draws the cell.

`#icon`, `#actions` and `#card` (a module's own card in the cards view) are the other slots. `base-meta` is the line under
the name; in compact rows, and on a phone in both, it is a column, so give it a `meta-label` ("Email") or it reads
"Details". In a phone's fit table a long name comes first: a column goes behind "+N more" before the name needs a third line. A column has no width: each is measured, once per page of
rows, before anything is painted (`ListTable.vue`; `fitColumns` in `views.ts` decides which ones fit). Contract 19 removed
`min`, `fold: 'meta'` and `'more'`, `metaLabel`, `foldText`, `foldSlot`, `wrap`, `short` and `sub` from a column, and
`:actions-width` from `ListRows`: delete them from a module made earlier (the type check names each one).

Every value in a table has the table's size (14px, compact 13px): a slot adds no `text-xs`. Only badges, monospace codes and
the line under the name are smaller.

Nothing in a list is cut (P170): a column goes behind "+N more" before its text would break, a text over 420px wraps, and
a number is never broken over two lines. The list's files have no `truncate`, ellipsis or line clamp (a unit test reads
their source), and a cell slot a module draws should not add one either. A row ends with no arrow (P172): a press anywhere
on it opens the record, and the name is its link for the keyboard and for screen readers. A datetime keeps its time:
`when()` from `app/lib/dates`. Quick tabs show only the tabs that fit whole, and always the open one; More lists them all.

Page widths are three classes; a page never sets its own `max-w-[…]`. `page-wide` (a list, a report) and `page-detail` (a
record's page, the dashboard) take the whole width beside the sidebar, and `page-narrow` (reading) stops at 860px.

A full table that ends its page ends at the foot of the screen: its rows scroll and the page does not, so there is one
scrollbar. `useFillScreen` measures it from the page, so a page adds nothing for it. A list with other cards under it, or in
a dialog, keeps its own height.

Between two pages the menu stays and the new page rises in; nothing waits for an animation. When the next page takes longer
than 120ms, a veil lies over the page being left (`usePageVeil`). The curtain plays only when the whole screen changes: the
first load, sign-in and out, another organization, View as (`web/src/app/router/curtain.ts`).

An empty list that nothing narrows (no search, filter or quick tab) offers its first record on the empty state too, as
well as the toolbar's New; a search that finds nothing says so, with no button. The scaffold writes all of this, and
`npm run make:module -- <name> --catch-up` gives a module made earlier the pieces.
