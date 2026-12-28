# 7 · Lists and the API's answers

## Every answer has one shape

```json
{ "status": true, "code": 200, "message": "Records fetched successfully", "data": … }
```

A refusal is `status: false` with the HTTP code (`403`, `404`, `409`, `422`); validation answers `422` with `errors: { field: ["message"] }`, already in the user's language.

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

- **Group**: `…/aggregate?group=field` adds `groups` (each value with its row count and subtotals, paged by group: `params[page]`, `params[per_page]`); `group_counts=1` adds how many groups each groupable field makes (the Group dialog). `…/rows?group=field&group_values[]=…` gives those groups' rows, together and in the view's sort. A `date` field groups by its day.
- **Chart**: `GET …/chart?x=field&bucket=day|week|month&ys[0][key]=…&ys[0][agg]=…&series=field&top=N` gives the categories and one series per measure (or per value of `series`); dates stay in order, anything else is largest first, cut to the top N.
- **Saved views**: `GET …/view/{key}` carries `views` (the user's own and the shared ones); `POST …/views`, `PUT|DELETE …/views/{uuid}` (only the owner's). A view's `state` is checked against the report's fields and sorts. Table `report_views`, one default per user and report.
- **Exports (P95)**: `POST …/run { format: xlsx|csv|pdf, filters, params, cols, aggs, group, view }` answers `202` with a run (a `reports` row, type `view`) that `GenerateReportJob` makes as the user, inside their organization: every matching row, grouped rows under their subtotals, a totals row. A PDF of more than 5,000 rows is refused (export Excel or CSV instead). `GET /api/reports/runs/{uuid}` is the run's page (`…/download`, `POST …/rerun`, `…/cancel` while it waits, or while an export runs: the job checks about once a second, stops and keeps no file; a batch's action is done in one step, so it can't stop part way). A failed run's `error_message` holds one problem per line, and its page lists them under a summary; the `report.completed` notification opens it. A run is numbered by its id (`number`: `JOB-0041`), on its page and in My exports and reports. A run is its requester's own; whoever sees the Queue (`QueueManager.view`) also opens anyone's run and its file, read only (`mine: false`: no Cancel, no Run again). A queued job may name its own page in its dispatch data (`page`, as `GenerateReportJob` does with `reports/runs/<uuid>`), and Queue opens that page instead of the job's details. Its file is kept on the private disk under `report-runs/<uuid>/` (never a Media row, so the Files page and `Media.list` never show it), downloaded only through the run, and deleted `report_files_keep_days` days after it was made (7 by default, a General setting) by the daily `reports:expire` task, which leaves the run marked `expired` (download answers `410`; Run again makes a new one). Deleting a run deletes its file. While a run is made its page shows `progress` (0–100); a finished one carries `expires_at`, `keep_days` and, in `result.preview`, the file's columns and first 10 rows. `GET /api/reports/runs?tab=running|ready|failed&page=` is **My exports and reports** (`/<org>/my-jobs`, the avatar menu): the user's own runs, newest first, with each tab's count (`failed` holds failed, canceled and expired runs).

The web viewer's chart builder uses **Highcharts** only (P96), as the `charts` chunk loaded when a report draws its chart (`vite.config.ts`). Highcharts is free only for non-commercial use: a product run for a customer records its Highcharts license in its decision log.

## Bulk actions and batch mode (P99)

`POST /api/<module>/bulk-action { action, mode: 'ids', ids: [...] }` or `{ action, mode: 'filter', filters: {...} }`, behind `<Module>.bulkAction` (and the action's own permission, when the list service names one in `$bulkActionPermissions`). `filters` are the list's own (search included, as `GET …/list` reads them), so "All N that match" is exact for any number of rows; the older `{ filter: { filters } }` is still read.

The server fixes the rows when it starts, inside the user's organization and locations. Each row is done in its own transaction and checked against the action's rules; a row that cannot be done is **skipped with its reason**, never an error for the whole batch:

- up to 100 ticked rows: `200 { done, skipped: [{ uuid, label, reason }], succeeded, failed, total, … }`;
- All that match (`mode: filter`), or more than 100 rows: `202` with a background run (P95, a `reports` row of type `bulk`): `GET /api/reports/runs/{uuid}` shows what was done and what was skipped, and the `report.completed` notification opens it. With Reports switched off the rows are done at once, up to the list's cap (1,000).

**While the action waits for approval** (chapter 14), the batch is one request: `409` with `data.approval` and `data.rows` (how many, the first five, and `left_out`: the rows the action cannot apply to, or that already wait, each with why). The same body sent again with `_approval: { note }` becomes the request (`202`, `data.approval_request`). It is approved or rejected as a whole and then run in the background as the user who asked, each row checked again. The list service has nothing to write for it; an action that is not one of the module's own (`$bulkActions`) waits when an action of that key does (`delete`).

On the web, `useBatch(list, { endpoint, noun, actions })` gives the list its batch mode: the Batch button after Sort, tick boxes, Tick this page, All N that match, the actions bar, the confirmations and the result (see new-module.md, "Actions on many rows at once").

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

## How a list reads at every width (kit 1.59.0, generator contract 13)

A list page sits in the shared page width (`page-wide`; a record's page is `page-detail`, the same width, so going from
one to the other never moves the content): 1200px, growing to 1600px on a screen 1920px wide or more. Reading pages use
`page-narrow`. A page never sets its own `max-w-[…]`.

On a narrow card the columns fold onto the meta line under the name (P40). A number or a date folds with its label
(`metaLabel: true` on the column: "Due 15 Dec 2026", "Progress 45%"); a yes/no, a code or a hash folds to "+N more"
(`fold: 'more'`). A datetime keeps its time: `when()` from `app/lib/dates`. Quick tabs show only the tabs that fit whole,
and always the open one; More lists them all.

Nothing in a list is cut (P170). Header labels, the title, badges, the meta line, the status, the hero and its sub,
every cell, the "+N more" strip, the filter chips and the batch bar's action wrap instead of ending in "…", and a long
word breaks where it must. `ListCard` and `ListRows` have no `truncate`, ellipsis or line clamp (a unit test reads their
source), and a cell slot a module draws should not add one either: let it wrap. Long free text (a description, notes)
belongs on the record's page; put it in a column or the base meta only when the list needs it.

The width is shared where the words are, measured once per page of rows (the first 60) in `fold.ts`, so every row uses
one grid template and lines up with the header:

- The identity keeps the smaller of half of the card and its longest name on the page (or its header), plus the icon
  tile and a tree's indent. Its `min` still decides when columns fold; what it can give away is measured.
- The spare width goes to the columns whose longest text or header is wider than their `min`, each up to 300px, in
  proportion to what each wants when there is not enough for all. The identity takes what is left. A column never needs
  to declare more than its `min` to show its words.
- Every column has a fixed width on the page: a folded status the widest pill, the
  actions their `actionsWidth`. Nothing is `max-content`, which would size each row on its own.
- The meta line's cap is two lines of the identity as it is after the sharing.

Folding is unchanged: columns that do not fit at their `min` fold, highest priority number first, and are moved, never
cut. On a phone (390px) the card is tight, nothing is shared, and the rest folds and wraps.

A row ends with no arrow: the whole row opens the record, and only its actions, if it has any, sit at the right (P172). On
a phone (a card under 480px) and on any tight card, a list with a `hero` draws every row the same way: the title at full
width, then the status at the left and the number at the card's right edge, then the meta line; with no status, the number
sits at the right of the meta line. The numbers line up down the list. A number is never cut or shortened, and a very
large one takes room only from its own row. At any width a number is never broken over two lines: a `hero` or `right` column
is at least as wide as its longest number on the page, so another column folds first. A module declares nothing for this.

The first value folded to an empty meta line is shown whole (P148). Three settings on a column do the rest:

- `wrap: true` means the column joins the meta line whole wherever it falls in priority, instead of waiting in
  "+N more" once the line is full. Its cell and the title wrap anyway.
- `foldText: (row) => …` is the text where the column folds, with no header beside it ("Pending 3"); its own cell keeps
  `text`.
- `foldSlot: true` draws the column's `#cell-<key>` slot where it folds, with `folded` true, instead of its text. A
  column whose cell is a related record's `RecordLink` must set it, so the name stays a link on a phone; the
  `moduleRules` test fails where one does not.

An empty list that nothing narrows (no search, filter or quick tab) offers its first record on the empty state too, as
well as the toolbar's New; a search that finds nothing says so, with no button. The scaffold writes all of this, and
`npm run make:module -- <name> --catch-up` gives a module made earlier the pieces.
