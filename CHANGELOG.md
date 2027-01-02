# Changelog

## v1.18.1 - 2027-01-02

Fixes only, for a phone that keeps its data itself. **Generator contract 21** is unchanged: generated pages need no change.

**Fixed**

- **A phone with no server could not restore a backup over 16 MB**, though it had made it. A backup is now written and read a line at a time, whatever its size, and a damaged one is refused before anything on the phone changes (#429).
- **A large file could stop the phone's own server** until the app was opened again. Large files now go to and from it in pieces (#429).
- Tests only: the phone store's tests failed in a product with a module of the same name as theirs (#428), and the phone's list test sometimes measured a page while it was still sliding in (#432).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.
- **A backup made by the new version cannot be restored by an older version of the app.** Older backups still restore in the new one.

## v1.18.0 - 2027-01-02

Photos can be placed in a rich text, and a product can have Alerts as a bell on the phone's Home. **Generator contract 21** is unchanged: generated pages need no change.

**Added**

- **Photos in a rich text**: a form that gives `RichText` its `photos` (and `addPhoto`) gets a button, Photo in the text. The text holds only a link, `#photo-<id>`, where each one goes, once for each photo; whoever shows the text puts the photo there. Bootbox's own cleaning on the server keeps such links; a product with its own must too. Left out, nothing changes (#426, #430, kit 2.58.0).
- **Alerts as a bell on the phone's Home**, for a product whose own places fill the bottom bar: `"alerts": "home"` in `phone/ui/src/product/settings.json`. Left out, nothing changes (#425, kit P187).
- **A date for a new module's migration**: `php artisan bootbox:module <Name> --date=2027_01_02_093000`. A tool that makes the same module again keeps the migration's file name, so a database that ran it does not run it twice (#427).

**Fixed**

- A product with a module called Notes failed the sync tests, whose pretend module had that name (#426).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.

## v1.17.0 - 2027-01-01

A report opens on its chart and its table, with every setting in one panel, and a new product has its workflow, data and rules approved before they are planned. **Generator contract 21** is unchanged: generated pages need no change.

**Added**

- **One panel for a report's settings**, behind **Chart and table**: Chart, Table and Saved views. It sits beside the report on a computer and comes from the bottom on a phone, with the page behind it still in use (#421, kit P185).
- **Save, when a saved view has changed**: its filters, sort, columns, grouping, totals or chart. Undo puts the view back, and another user's view is never overwritten (#421).
- **From idea to code, in a new product**: its `CLAUDE.md` sets the order out (workflow, rough data, prototype, detailed design, the owner's review, then the plan), with `docs/product/WORKFLOW.md` and `REVIEW.md` to fill in (#422, kit P186).

**Changed**

- **A saved view also keeps whether the chart shows and every row on one page, and no longer keeps the search** (#421).
- **A report's Export menu has the chart's pictures and numbers too** (#421).
- The Group, Columns and Save view dialogs and `ReportChartBuilder.vue` are gone from the Reports module; `ReportPanel.vue` and its parts replace them (#421).

**Fixed**

- **A record changed twice without signal ended in a conflict** with itself when the phone sent both changes (#418).
- **Closing the phone's camera or scanner left the page waiting**, for up to two minutes (#420).
- **A guide pressed right after typing in Help's search could stay unopened** (#421).
- Bootbox's own tests pass in a product with its own Tasks module, its own word for the dashboard, or the location plugin (#417, 7208b676).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.
- A view saved with a search opens without it.
- A product that took one of the report's old dialogs or the chart builder into its own page uses the panel's parts instead.
- The new `CLAUDE.md` order is for products made from now on; copy it from Bootbox's `tools/new-product/templates/flow.md` to follow it in an older one.

## v1.16.0 - 2027-01-01

A new module's test checks the rules of every field on its form. **Generator contract 21**: a product that generates modules needs the generator engine released for contract 21 (one engine release covers contracts 20 and 21).

**Added**

- **More rows in a new module's table of rule cases**: each text field with a limit, exactly on it and one character over, and each required field left empty (#415, kit 2.55.3).
- **A test that another organization's record is refused**, in a new module with a field that points at a record: nothing is saved (#415).

**Changed**

- **Generator contract 21**: the test has a third slot, `related`. A module made before this release keeps its test as it is.

**For a product made before this release**

- No migrations, no new .env settings and no new packages.

## v1.15.0 - 2027-01-01

A new module's test starts with a table of its rules. **Generator contract 20**: a product that generates modules needs the generator engine released for contract 20.

**Added**

- **A table of rule cases in a new module's starting test** (`Tests/<Name>Test.php`, `newRecordCases()`): no name, a name of exactly the limit, one character over it, and a name another record has. Each row is checked by whether a record was made. A rule you add to the module adds its rows there (#413, kit 2.55.2).

**Changed**

- **Generator contract 20**: the test has a second slot, `cases`. A module made before this release keeps its test as it is.

**For a product made before this release**

- No migrations, no new .env settings and no new packages.

## v1.14.1 - 2026-12-31

One fix for v1.14.0, and every help picture is up to date. **Generator contract 19** is unchanged: generated pages need no change.

**Fixed**

- **The page of a list export opened blank** (My exports and reports, then an export of a list with no sort). The server sends an unsorted list's settings as empty lists, and the page read one as a field's name (#410).

**Guide and help**

- Every out-of-date help picture is retaken: 74 files of 26 pictures, and the Trash article's (#411).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.

## v1.14.0 - 2026-12-31

Trash offers a restored record's page, a module says how long its deleted records are kept, and a table that cannot carry a deleted mark keeps its records aside. Follows platform shell kit 2.55.1 (was 2.54.0). **Generator contract 19** is unchanged: generated pages need no change.

**New**

- **After a restore, Trash asks whether to open the record.** "Open it" leads to the record's own page, "Stay in Trash" stays. What is left to do with a restored record is an action on its own page: Trash knows no module's rules (#406).
- **A module says how long its deleted records are kept**: `"trash": { "keep_days": 90 }` in its `module.json`, or `"keep_days": null` to keep them until someone deletes them one by one. Those rows say "Kept until deleted", and Empty trash and `trash:purge` leave them alone (#406).
- **Records kept aside.** A module whose table cannot carry a deleted mark (another system reads it) declares `"trash": { "keeps": "aside", "with": { "<table>": "<column>" } }`: its record is really deleted with the rows that point at it, a copy is kept, and Trash lists, restores and deletes it for good like any other. A `keeper` class adds what a module needs beyond that (#408).
- **One command per test lane**: `python3 tools/ci/run.py --lane api`, `--lane web` or `--lane phone`. Each lane runs alone (#407).

**Fixed**

- **A location restored from the trash was closed to everyone** ("Not one of your locations"): a delete took it out of the tree and a restore did not put it back (#406).

**Guide and help**

- Where each kind of test goes, in the guide's chapter 8, a new product's `CLAUDE.md` and its tester agent: a rule's cases in the API as one table, a calculation in a unit test, a whole task once in the browser, the phone only for what a browser cannot show, two users at the same moment in the API on MySQL (#407).
- The help article "Bring back something you deleted" tells of the question after a restore and of a record that cannot come back yet.

**For a product made before this release**

- Run the migrations: one new table, `trash_kept`. No new .env settings and no new packages.
- Nothing changes for a module that declares nothing, but the question after a restore.

**Help pictures still out of date**

74 files of 26 pictures: `act-on-many-rows-1`, `act-on-many-rows-2`, `build-a-chart-1`, `change-a-users-main-role-1`, `change-a-users-main-role-2`, `change-a-users-main-role-3`, `change-a-users-main-role-4`, `export-a-list-2`, `find-records-in-a-list-1`, `invite-a-user-1`, `invite-a-user-2`, `open-another-records-tab-1`, `open-another-records-tab-2`, `read-your-home-page-1`, `remove-a-user-1`, `remove-a-user-2`, `restore-from-trash-1`, `see-a-users-page-1`, `see-the-app-as-another-user-or-role-1`, `see-the-app-as-another-user-or-role-2`, `send-a-reset-link-1`, `send-a-reset-link-2`, `switch-organization-or-start-one-1`, `switch-organization-or-start-one-2`, `switch-organization-or-start-one-3`, `total-and-group-a-report-1`.

## v1.13.4 - 2026-12-31

A test fix for v1.13.2. **Generator contract 19** is unchanged: generated pages need no change.

**Fixed**

- The platform's activity test passes on MySQL: it compared an entry's changed fields in order, and MySQL hands a JSON object's keys back in its own order (#404).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.

**Help pictures still out of date**

74 files of 26 pictures: `act-on-many-rows-1`, `act-on-many-rows-2`, `build-a-chart-1`, `change-a-users-main-role-1`, `change-a-users-main-role-2`, `change-a-users-main-role-3`, `change-a-users-main-role-4`, `export-a-list-2`, `find-records-in-a-list-1`, `invite-a-user-1`, `invite-a-user-2`, `open-another-records-tab-1`, `open-another-records-tab-2`, `read-your-home-page-1`, `remove-a-user-1`, `remove-a-user-2`, `restore-from-trash-1`, `see-a-users-page-1`, `see-the-app-as-another-user-or-role-1`, `see-the-app-as-another-user-or-role-2`, `send-a-reset-link-1`, `send-a-reset-link-2`, `switch-organization-or-start-one-1`, `switch-organization-or-start-one-2`, `switch-organization-or-start-one-3`, `total-and-group-a-report-1`.

## v1.13.3 - 2026-12-31

One fix for v1.13.2. **Generator contract 19** is unchanged: generated pages need no change.

**Fixed**

- **An activity entry still showed the hidden columns of a document's line** (a buying price, to someone who may not see prices). A model that is not its module's own is now found in its module's folder, and what it hides is left out of the entry (#402).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.
- A model whose activity is logged sits in its module's folder (or its `Models` folder): one kept elsewhere is not found, and nothing of it is hidden.

**Help pictures still out of date**

74 files of 26 pictures: `act-on-many-rows-1`, `act-on-many-rows-2`, `build-a-chart-1`, `change-a-users-main-role-1`, `change-a-users-main-role-2`, `change-a-users-main-role-3`, `change-a-users-main-role-4`, `export-a-list-2`, `find-records-in-a-list-1`, `invite-a-user-1`, `invite-a-user-2`, `open-another-records-tab-1`, `open-another-records-tab-2`, `read-your-home-page-1`, `remove-a-user-1`, `remove-a-user-2`, `restore-from-trash-1`, `see-a-users-page-1`, `see-the-app-as-another-user-or-role-1`, `see-the-app-as-another-user-or-role-2`, `send-a-reset-link-1`, `send-a-reset-link-2`, `switch-organization-or-start-one-1`, `switch-organization-or-start-one-2`, `switch-organization-or-start-one-3`, `total-and-group-a-report-1`.

## v1.13.2 - 2026-12-31

Fixes: two saves at the same moment on MySQL, imports, the trash and the activity log. **Generator contract 19** is unchanged: generated pages need no change.

**Fixed**

- **Two saves at the same moment could both take the last goods on MySQL.** A save validates first, and on MySQL's default that first read fixed what its later reads saw: after waiting its turn for a locked record it still added up the old figures (10 in stock, six saves of 8 at once: all six went through). The main connection now reads what is committed (`isolation_level` in `api/app/Platform/config.php`) (#399).
- **An import could write over another record.** With `match` on two fields, a record found by the later one is left alone when it holds another value for an earlier one the row fills. A match field can name a `normalize` class; the Users import uses one, so a phone typed with spaces finds its user (#400).
- **A record could come back from the trash without its parent.** A restore is refused while a declared parent (`refers_to`) is still in the trash, naming it, and Trash now shows the server's reason instead of "Try again" (#400).
- **An activity entry showed columns the model hides from its reader** (#400).
- A platform test no longer fails in a product whose module declares `refers_to` Locations (#400).

**New**

- `SavesAtTheSameMomentTest`: six processes save at once on a private MySQL (`composer run test:mysql`). It is the pattern for a product's own same-moment tests (#399).

**Guide and help**

- Chapter 8 (same-moment tests on MySQL), chapter 11 (the isolation level and binary logging) (#399); `match` and `normalize` in new-module.md, `refers_to` in chapter 2 (#400).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.
- A product that set its own isolation level for this can drop it.
- `exists_in_org` no longer accepts a record that is in the trash: a form that sends the unchanged id of a deleted record again is now refused.
- A MySQL server set to statement-based binary logging refuses writes under READ COMMITTED; MySQL 8 and MariaDB as installed are not.

**Help pictures still out of date**

74 files of 26 pictures: `act-on-many-rows-1`, `act-on-many-rows-2`, `build-a-chart-1`, `change-a-users-main-role-1`, `change-a-users-main-role-2`, `change-a-users-main-role-3`, `change-a-users-main-role-4`, `export-a-list-2`, `find-records-in-a-list-1`, `invite-a-user-1`, `invite-a-user-2`, `open-another-records-tab-1`, `open-another-records-tab-2`, `read-your-home-page-1`, `remove-a-user-1`, `remove-a-user-2`, `restore-from-trash-1`, `see-a-users-page-1`, `see-the-app-as-another-user-or-role-1`, `see-the-app-as-another-user-or-role-2`, `send-a-reset-link-1`, `send-a-reset-link-2`, `switch-organization-or-start-one-1`, `switch-organization-or-start-one-2`, `switch-organization-or-start-one-3`, `total-and-group-a-report-1`.

## v1.13.1 - 2026-12-31

Fixes: uploads keep working after a package update, and Bootbox's own tests pass in a product that hides Editor or Viewer. **Generator contract 19** is unchanged: generated pages need no change.

**Fixed**

- **Uploads after `composer update`.** Laravel 13.50 refuses a request where one name holds both text and a file, and cleaning a request's text copied its files among the text: every upload checked with `$request->validate()` was answered with 422 "The file failed to upload." (#396).
- The tests a product starts with pass when it leaves Editor or Viewer out with `role_choices` (#397).

**New**

- `TEST_PHONE=<model or address> python3 tools/ci/full.py` tries the phone app on that real phone whenever it is connected, beside the product's own app there, and on the emulator when it is not (#395).

**Guide and help**

- "The phone app on a real phone" in chapter 8 (#395), and `OffersThePlatformsRoles` for a product's own tests in new-module.md (#397).

**For a product made before this release**

- No migrations, no new .env settings and no new packages.
- **Take this release before you run `composer update`**: without it, uploads stop on Laravel 13.50.

**Help pictures still out of date**

70 files of 25 pictures: `act-on-many-rows-1`, `act-on-many-rows-2`, `build-a-chart-1`, `change-a-users-main-role-1`, `change-a-users-main-role-2`, `change-a-users-main-role-3`, `change-a-users-main-role-4`, `export-a-list-2`, `find-records-in-a-list-1`, `invite-a-user-1`, `invite-a-user-2`, `open-another-records-tab-1`, `open-another-records-tab-2`, `read-your-home-page-1`, `remove-a-user-1`, `remove-a-user-2`, `see-a-users-page-1`, `see-the-app-as-another-user-or-role-1`, `see-the-app-as-another-user-or-role-2`, `send-a-reset-link-1`, `send-a-reset-link-2`, `switch-organization-or-start-one-1`, `switch-organization-or-start-one-2`, `switch-organization-or-start-one-3`, `total-and-group-a-report-1`.

## v1.13.0 - 2026-12-31

A refused save says why, a product chooses which main roles are offered, and a product's own rules on users, roles and locations are heard. Follows platform shell kit 2.54.0 (was 2.51.0). **Generator contract 19** is unchanged: generated pages need no change.

**New**

- **A refused save says why.** A server that refuses a save with a `403 { reason, message }` has its message shown by the app itself, on the web and the phone, for every form, delete and action. The form stays open (#387).
- **The main roles offered.** A product with main roles of its own leaves Editor or Viewer out of every role picker and chooses the role an invitation starts with: `role_choices` in one module's `module.json`. A user who holds a hidden role keeps it (#392).
- **A users import gives a product's own roles**, and an import field's `choices` may be a class with `options()` (#392).

**Fixed**

- The phone app offers a product's own main roles and shows their names. It kept a list of the platform's four, so a product's role could not be given there and showed as `users.roles.<key>` (#392).
- A product's `saved` listener on roles, users' locations, permissions and locations is called; the platform's own listener stopped it before (#390).
- A refusal thrown while saving (a validation error, a 403) keeps its own answer in twelve services that turned it into a 500: role and location permissions, location access, settings, trash, notifications, phone releases (#390).
- A tab a product adds to Users or Roles gets the record's id on their pages (#389).
- The check of each part on its own passes again: the sign-in's drawings are listed (#393).

**Changed**

- The line "Protected by…" under the web's sign-in form is gone (#388).
- A help picture is out of date when what its screen draws changed, not its logic: one change to logic had listed 200 of 248 (#391).

**Guide and help**

- "Refusing a save for a reason of your own" in chapter 7 (#387), `role_choices` in chapters 2 and 14 and in new-module.md (#392), what makes a picture out of date in `docs/help/README.md` (#391).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web and phone apps again.
- **A listener of yours that was silently skipped now runs.** Look at your `saved` listeners on `RolesModel`, `UserLocationsModel`, `PermissionsModel` and `LocationsModel`, and take out what you added to work around it, so nothing is done twice.
- A product with help pictures of its own runs `node tools/help/build.js --new-fingerprints` once: it brings `shots/index.json` up to the new rule without taking a picture.

**Help pictures still out of date**

70 files of 25 pictures: `act-on-many-rows-1`, `act-on-many-rows-2`, `build-a-chart-1`, `change-a-users-main-role-1`, `change-a-users-main-role-2`, `change-a-users-main-role-3`, `change-a-users-main-role-4`, `export-a-list-2`, `find-records-in-a-list-1`, `invite-a-user-1`, `invite-a-user-2`, `open-another-records-tab-1`, `open-another-records-tab-2`, `read-your-home-page-1`, `remove-a-user-1`, `remove-a-user-2`, `see-a-users-page-1`, `see-the-app-as-another-user-or-role-1`, `see-the-app-as-another-user-or-role-2`, `send-a-reset-link-1`, `send-a-reset-link-2`, `switch-organization-or-start-one-1`, `switch-organization-or-start-one-2`, `switch-organization-or-start-one-3`, `total-and-group-a-report-1`.

## v1.12.0 - 2026-12-31

A product chooses how its sign-in looks. Follows platform shell kit 2.51.0 (was 2.50.1). **Generator contract 19** is unchanged: generated pages need no change.

**New**

- **Sign-in looks.** A product sets once, in its own folder, where the form is (`right`, `left`, `center` or on a see-through `card`), what is behind a centered form (the brand color or the plain page) and where its own line drawing is; every sign-in screen follows. It is `sign_in` in `web/src/product/settings.json` (#384).
- **A wide logo and a larger mark.** `web/brand/wide-logo.svg` stands in place of the mark and the name at sign-in; `mark_scale` (1 to 1.5) in `web/brand/brand.json` draws the mark larger in its square (#384).

**Changed**

- The password field at sign-in has a key icon, left of Show password (#384).
- The full run follows the newest code: when main moves, what has not passed yet runs on it first. `--ref` keeps it on one release (#383).

**Guide and help**

- "How the sign-in looks" in chapter 13 and `sign_in` in chapter 9 (#384).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web app again.
- Without the new settings the sign-in stays as it was, but for the key icon.
- A product that changed `AuthLayout.vue` may meet a conflict there: take Bootbox's version and make the change with the settings.

**Help pictures still out of date**

None: ten were listed after the release and, taken again, look the same.

## v1.11.6 - 2026-12-31

Two API tests pass in a product with its own words; the apps work as in v1.11.5. Follows platform shell kit 2.50.1. **Generator contract 19** is unchanged.

**Fixed**

- Two API tests no longer fail in a product that renames a location: they read the sentence's translation (#381). They failed there in v1.11.4 and v1.11.5.
- The check that makes a product with its own words now runs on every change to the API or the unit tests (#381).

**For a product made before this release**

- No migrations, no new .env settings and no new packages, and nothing to build again.

**Help pictures still out of date**

None.

## v1.11.5 - 2026-12-31

Bootbox's own browser tests pass in a product with its own words; the apps work as in v1.11.4. Follows platform shell kit 2.50.1. **Generator contract 19** is unchanged.

**Fixed**

- The browser tests of the web and the phone no longer fail in a product that renames a location or an organization. They name such a text by its key, `said('locations.new.submit')`, and a unit test fails on the word written in (#379).

**For a product made before this release**

- No migrations, no new .env settings and no new packages, and nothing to build again.
- A product that changed these tests to its own word may meet a conflict there: take Bootbox's version.
- A browser test of the product's own that looks for the word "location" or "organization" now fails `endToEndWords.spec.ts`: name the text by its key.

**Help pictures still out of date**

None.

## v1.11.4 - 2026-12-31

The server answers in the user's language. Follows platform shell kit 2.50.1. **Generator contract 19** is unchanged.

**Fixed**

- Refusals, form errors and confirmations written in English in the server's code now have their Swahili, and use a product's own words for a location or an organization (#376).
- A notification is written in the language its user chose, else their organization's (#376).
- A paused full run leaves no test server behind, and the log of a failed step is kept (#375).

**Changed**

- Some English messages, mostly about deleting records and uploading files, are worded differently (#376).

**For a product made before this release**

- No migrations, no new .env settings and no new packages, and no app to build again.
- A product that replaced one of the reworded messages by its English sentence, or tests for it, must use the new sentence.
- A language the product added itself shows these sentences in English until they are translated (`docs/guide/4-translations.md`). Its own modules' sentences are not checked.

**Help pictures still out of date**

None.

## v1.11.3 - 2026-12-30

Fixes for making and updating a product; the apps work as in v1.11.2. Follows platform shell kit 2.50.1. **Generator contract 19** is unchanged.

**Fixed**

- A product with its own words for an organization or a location no longer fails tests that had Bootbox's words written in (#373).
- With the Offline feature off, the end-to-end checks make no sync module and skip the phone's sync tests (#373).
- `--migrate` leaves the product's tracker, plan, decisions and guide as they are, with no conflicts (#373).

**For a product made before this release**

- No migrations, no new .env settings and no new packages, and nothing to build again.
- A product that changed these tests or its `ci.yml` itself may meet a conflict there: take Bootbox's version.

**Help pictures still out of date**

None.

## v1.11.2 - 2026-12-30

One fix in the web app. Follows platform shell kit 2.50.1. **Generator contract 19** is unchanged.

**Fixed**

- A form saved while its draft was still being sent could leave that draft behind, and say "Kept as a draft" on closing. The late draft is now deleted (#371).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web app again.

**Help pictures still out of date**

None.

## v1.11.1 - 2026-12-30

One test fixed; the apps work as in v1.11.0. Follows platform shell kit 2.50.0. **Generator contract 19** is unchanged.

**Fixed**

- The phone app's start test on the emulator (`start.spec.ts`) could fail on a busy computer, which took too few screenshots of the opening screen. It now starts the app again, up to three times, until it has seen enough (#369).

**For a product made before this release**

- No migrations, no new .env settings and no new packages, and nothing to build again.

**Help pictures still out of date**

None.

## v1.11.0 - 2026-12-30

The developer is told when a server is slow because PHP has no room for the app's code. Follows platform shell kit 2.50.0. **Generator contract 19** is unchanged: generated pages need no change.

**New**

- **A warning on the Scheduled tasks page when PHP's opcache is full.** Each request then compiles part of the app again, so every page is slow. The warning gives the `php.ini` lines to use, and only the developer sees it. `GET /api/scheduled-tasks/health` answers the same in `php_cache`, which is `null` when the server doesn't tell (#366).

**Guide and help**

- The deploy chapter says how much room PHP's opcache needs and what to do when every page is slow (#365).
- The pictures of the Scheduled tasks article are up to date (#367).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web app again.
- **On a server with several sites, set the three opcache lines of the deploy chapter now** (`docs/guide/11-deploying.md`): PHP's defaults are too small for them. On one such server a list took 0.17 s in place of 0.56 s.

**Help pictures still out of date**

None.

## v1.10.0 - 2026-12-30

Moving between pages is quicker, and list pages have one scrollbar. Follows platform shell kit 2.50.0 (was 2.49.0). **Generator contract 19** is unchanged: generated pages need no change.

**Changed, on the web**

- **No curtain between two pages of an organization.** The menu stays usable, the next page loads from the press and rises in, and a light veil shows over the old page only when the wait is longer than 120 ms. The curtain still plays on the first load, at sign-in and sign-out, for another organization and for View as (#362, #363).
- **One scrollbar on a list page:** a full table ends at the foot of the screen, so its rows scroll and the page does not (#362).
- **More width:** record pages, the dashboard and form pages of width `lg` and `xl` take the whole width beside the sidebar, and a name takes its whole column before it wraps (#362).

**Fixed**

- The sidebar marks one entry, the closest. It marked two when one entry's address lay under another's (#362).

**Help**

- The 38 pictures that v1.9.0 and v1.9.1 left out of date are taken again (#361).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web app again, and the phone app for its new help pictures.
- A page with its own `max-w-[…]` keeps it. A page that relied on `page-detail` stopping at 1600px sets its own width.
- A browser test that waits for the curtain between two pages of an organization waits for the page instead.

**Help pictures still out of date**

None.

## v1.9.1 - 2026-12-30

One test fixed; the apps work as in v1.9.0. Follows platform shell kit 2.49.0. **Generator contract 19** is unchanged.

**Fixed**

- `ProductMainRolesTest` failed in a product whose own modules give the Viewer permissions (`role_defaults`): it compared the Viewer's whole list. It now sets the product's own modules aside (#359).

**For a product made before this release**

- No migrations, no new .env settings and no new packages, and nothing to build again. A product whose tests pass on v1.9.0 can skip it.

**Help pictures still out of date**

38 pictures, by article; they never hold a release back and are retaken in a Help pictures pull request of their own (`node tools/help/build.js --stale` lists them).

- Out of date: change-your-language (2), change-your-organization-settings (12), change-your-password (2), choose-your-notifications (6), keep-your-account-safe (4), read-your-home-page (4), switch-a-notification-off (2), switch-organization-or-start-one (6)

## v1.9.0 - 2026-12-30

**Take this release if your server runs a queue worker: messages could be lost before it.** It also lets a product set its web address, a line under its name and its lists' starting view in one place. Follows platform shell kit 2.49.0 (was 2.48.0). **Generator contract 19** is unchanged: generated pages need no change.

**Fixed**

- **Messages are no longer lost on a server with a queue worker.** A job was handed over while its save was still open, so the worker could look for the notification before it was there, log "Notification not found" and give up; the notification stayed "queued". Approval messages, codes, invitations, announcements and exports are handed over this way. Every queue now waits until the save is done, and a save that fails sends nothing. Error and request logs still go at once (#357).
- `NotificationSeedsByKeyTest` failed in a product with its own notification actions (#356).

**New**

- **A form's pickers open for whoever may fill it in.** A module names the modules its form picks in its `module.json`: `"picks": ["Projects"]`. Whoever may create or edit its records can then use those pickers without the other list's permission, and reads only what the picker shows (#354).
- **What a product sets once**, in `web/src/product/settings.json`, all optional: `address` (the web address shown before an organization's), `subtitle` (one short line under the product's name in the sidebar) and `list_view` (the view every list starts in on a wide screen: `full`, `fit` or `cards`). The phone app reads `address` from `phone/ui/src/product/settings.json`. `new_product.py --address` writes both files (#355).

**Changed**

- The web address before an organization's was Bootbox's own, written in the words and in two dialogs. Without a setting it is now the one the app is opened at; on a phone, its server's (#355).
- The browser tests for the account menu and API keys look for the exact names, so a product's own menu entries can't match them (#355).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web and the phone app again, and restart the queue worker (a deploy does).
- **A product that keeps its own `api/config/queue.php`** sets `'after_commit' => true` on each connection there.
- Messages lost before this release stay "queued" and are not sent again by themselves: a request that still waits can be reminded from its page.
- A product that translated `orgSwitcher.address`, `newOrg.prefix` or `settingsPage.addressPrefix` to show its own address removes them and sets `address` instead.
- `SelectController::PERMISSIONS` is gone; a product that filled it in names the picked modules in `picks`.

**Help pictures still out of date**

38 pictures, by article; they never hold a release back and are retaken in a Help pictures pull request of their own (`node tools/help/build.js --stale` lists them).

- Out of date: change-your-language (2), change-your-organization-settings (12), change-your-password (2), choose-your-notifications (6), keep-your-account-safe (4), read-your-home-page (4), switch-a-notification-off (2), switch-organization-or-start-one (6)

## v1.8.1 - 2026-12-29

The help shows today's screens again, and the checks take less time and memory. The apps work as in v1.8.0. Follows platform shell kit 2.48.0 (was 2.47.0). **Generator contract 19** is unchanged.

**Help**

- **The pictures of the help are up to date**, on the web and in the phone app: the old ones were retaken, among them those that still pointed at buttons from before v1.7.0 (#348).
- A picture is listed as out of date when its article points at something else, not only when its screen changes (#350).

**For developers**

- **Small check groups run together**, up to three at once while there is memory: nine of Bootbox's took 3 minutes in place of 7.5. A group says so with `together: true` in its `ci.yml`; one without it runs alone, and `CI_ONE_BY_ONE=1` runs them all one by one (#352).
- **The full run has a folder of its own** and never holds up work: `python3 tools/ci/full.py` runs every check on the merged code in the background, steps aside when a merge's or a release's checks start, and goes on after them (#347). It also stops and waits when the computer runs short of memory (#351).
- The phone app's tests on the emulator take about half the memory they did, and a run that was paused goes on with the group it was in (#349, #351).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Generated pages need no change. Build the phone app again for its new help pictures.
- The runner is the same file in four places (`tools/ci/run.py` and each part's `scripts/ci.py`): take them together.
- A product's own check group may get `together: true` when it starts no browser, needs little memory and uses no fixed port.

**Help pictures still out of date**

None.

## v1.8.0 - 2026-12-29

A product chooses the languages it offers, and money on lines and reports shows its cents. Follows platform shell kit 2.47.0 (was 2.45.2). **Generator contract 19** is unchanged: generated pages need no change.

**New**

- **A product lists the languages it offers**, its main one first, such as `["en"]`. The language menu, the language an app starts in, the organization's Language setting, the names of statuses, and everything the API accepts, answers in, mails and exports follow the list. With one language the menu is gone. A user whose language is taken off the list sees the main one with no error, and has their choice back when the language returns (#345).
- `new_product.py --languages en` gives a new product its list (#345).

**Changed**

- **Amounts on a document's lines and in reports show two decimals**, on the page and in a report's PDF, so they add up to the total under them. They were rounded to whole amounts before (#344).

**Fixed**

- On a narrow screen a long item name on a document's line wraps instead of being cut (#344).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web and the phone app again.
- Without a list, every language with words is offered, as before. To offer only some, write the same list in `web/src/product/languages.json`, `phone/ui/src/product/languages.json` and `api/lang/product/languages.json` (docs/guide/4-translations.md, "Offering only some languages").
- An organization that already exists keeps its Language setting; one that is no longer offered counts as the main language.
- Tests that read a line's or a report's amount expect the decimals: `1,234.00`, not `1,234`.

**Help pictures still out of date**

20 pictures, by article; they never hold a release back and are retaken in a Help pictures pull request of their own (`node tools/help/build.js --stale` lists them).

- Out of date: build-a-chart (4), change-your-language (2), change-your-password (2), export-a-list (4), keep-your-account-safe (4), total-and-group-a-report (4)

## v1.7.2 - 2026-12-29

Fixes only, most of them reported by a product. Follows platform shell kit 2.45.2. **Generator contract 19** is unchanged.

**Fixed**

- **Approvers see every change.** When a change waits for approval, a value that cannot be compared (such as lines a product keeps in its own way) was left out if another field changed too, so it could be approved unseen. It is shown now, and a list of rows reads as its values by name (#339).
- **The approval pages are fast in a product with many modules.** The list of actions that can wait took seconds to open there; it takes milliseconds (#342).
- **`new_product.py --take` works where the product is a folder of a larger repository.** Its patch applied nothing there and said nothing. It also leaves out the help's built files when the product builds its own help (#339).
- A menu entry without a section stands at the top of the menu; it stopped the seed with an error (#339).

**For developers**

- The phone app's tests on the emulator run in groups: only those a change touches (`npm run test:emulator:groups -- --changed`), or only what failed last time (`--failed`). A failure no longer ends the run (#340).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Generated pages need no change.
- `--take` is applied with plain `git apply` from the product's folder: leave out `--directory` if you used it.
- A product with its own phone modules can give their specs and folders a group in `phone/ui/tests/e2e/emulator-groups.yml`; without one, a change there runs every group.

**Help pictures still out of date**

12 pictures, by article; they never hold a release back and are retaken in a Help pictures pull request of their own (`node tools/help/build.js --stale` lists them).

- Out of date: build-a-chart (4), export-a-list (4), total-and-group-a-report (4)

## v1.7.1 - 2026-12-29

**A security release: every product should take it now.** An administrator of one organization could reach some users outside it, and could give the Owner role, through server addresses that the screens do not use that way. Follows platform shell kit 2.45.2 (was 2.45.0). **Generator contract 19** is unchanged.

**Security**

- An administrator finds and changes only the users of their own organization, inside their own locations. Users of another organization and the platform's own accounts are out of reach (#336).
- Only an Owner makes or changes an Owner, whichever form carries the role, and the last Owner stays (#336).
- The password, sign-in ID or status of a user is not changed by someone whose main role is below theirs, nor by an administrator when the user is in another organization too (#336).
- A user switched off between the password and the emailed code gets no session, and a deleted user's sessions end (#336).
- A main role changed in the user form counts at once, not within the hour, and only in this organization (#336).

**Fixed**

- A user who was removed or deleted can be added again; it answered with an error. They come back without their old rights (#336).
- In a narrow list, of columns with the same priority the last one goes behind "+N more" first, so a status before the dates stays (#337).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Generated pages need no change. Build the web app again.
- A service of the product's own that finds a user by the address's uuid should start from `UsersInOrganization::reachable()`, not `UsersModel::query()`; one that changes a password, sign-in ID or status calls `SignInDetailsGuard`; one that sets a main role calls `ChangeMainRole::refuseElsewhere()` or `refusalForNew()` (guide chapter 14, Users).
- Tests that add a user of another organization by number now get 422: invite them instead (`/api/users/invite`).

## v1.7.0 - 2026-12-29

A tidier line of buttons on every list, and numbers typed the way users write them. Follows platform shell kit 2.45.0 (was 2.43.0). **Generator contract 19** is unchanged: generated pages need no change.

**New**

- A list's buttons are one line at every width. Filters, Clear, Sort and Refresh are on the left; **View**, **More** and the main button are on the right (#333).
- **View** opens one panel: Full table, Fit table or Cards, the columns and their order, and the row height (#333).
- **More** holds Select many rows, Import from a file, Export and Copy link to this view. A list shows only what it has (#333).
- `NumberInput` (`@/components/ui/number-input`), for any quantity, price or amount: thousands are grouped while typing, and the value is plain digits (#334).
- `DocLines` takes `refuseQty`: a product that scans barcodes says why one is not a quantity, and the number from before stays (#334).
- `item-parts` on the phone's `LinesField` names the item's yes/no field that says it is sold by weight or length. Its quantity then takes up to 3 decimals (#334).

**Changed**

- A long figure in a KPI tile is drawn smaller on one line, never cut or broken, and a chart's axis writes B for a thousand million (#334).

**Fixed**

- A document line refused a quantity or price typed with commas, such as 12,500 (#334).
- On the phone, 2.5 typed as a quantity became 25. It is 2.5 for an item sold in parts, and 2 for one counted whole (#334).

**For a product made before this release**

- No migrations, no new .env settings and no new packages. Build the web and the phone app again.
- Tests that press a list's buttons need a change. The test ids `batch-toggle`, `list-import`, `columns-btn` and `list-view` are gone: open `list-more` and press the entry by its name (Select many rows, Import from a file, Export), or open `view-btn` and use `view-panel`. Export is no longer a button of its own.
- A form of the product's own that types a quantity or money in an `Input` with `inputmode="decimal"` still refuses commas: use `NumberInput` there.
- If the product sells by weight or length on the phone, give `LinesField` its `item-parts`; without it quantities are whole.
- The help pictures of lists still show the old buttons. They are retaken separately; the articles' words are up to date.

## v1.6.1 - 2026-12-29

Security updates of six packages, and fixes for products made from v1.6.0. Follows platform shell kit 2.43.0 and **generator contract 19** (both unchanged). Take this release soon: two of the package notices are rated high.

**Security**

- Six packages with published security notices take their fixed versions: `egulias/email-validator` 4.0.7, `nesbot/carbon` 3.17.0, `league/commonmark` 2.12.0 and `nette/utils` 4.1.7 in the API and the phone app, `masterminds/html5` 2.15.1 and `spomky-labs/pki-framework` 1.7.0 in the API. `composer audit` and `npm audit` report nothing (#329).

**Fixed**

- While a user was held at the two-step setup page, the phone app's update check and its error reports were refused. A route that needs no sign-in now answers there too (#328).
- A new record's form that opens as a page stays on screen when the connection is lost. Pressing Save without a connection could replace it with the No connection screen; the draft was kept (#331).
- With API keys switched off, three approval tests failed (#330).
- In a product that sits in a folder of a larger repository, the guide check, the phone tracker check and `run.py --changed` compared paths from the repository's top, so they found no changes and passed. They now read paths from the product's own folder (#330).
- A product with the API and the web but no phone app gets the end-to-end tests' job (#330).

**For a product made before this release**

- No migrations and no new .env settings. Run `composer install` in `api/` and `phone/`, and build the phone app again.
- A product with its own versions in `composer.lock` updates the packages itself: `composer update egulias/email-validator nesbot/carbon league/commonmark nette/utils` in `api/` and `phone/`, with `masterminds/html5 spomky-labs/pki-framework` added in `api/`, then `composer audit` in both.
- A product in a folder of a larger repository: the guide check may now name chapters or articles that were missed before.
- A product with the API and the web alone gets a `ci.yml` at its root with the end-to-end job.

## v1.6.0 - 2026-12-29

Lists in three views, pages that use the whole screen, forms that open as a page, and document lines picked from a product's own list. Follows platform shell kit 2.43.0 (was 2.39.0) and **generator contract 19** (was 18): a product's list pages need a small change, see below. Nothing is owed to the kit.

**New**

- Every list has a switch: **Full table** (every column, scrolling inside its card), **Fit table** (the columns that fit; "+N more" opens the rest under the row) and **Cards**. Phones start on cards, wider screens on the fit table (#320).
- **Columns**, beside the switch: each user hides and orders a list's columns and chooses comfortable or compact rows. The browser remembers it per user and per list (#320).
- `flag: true` on a column: a notice few rows have, shown beside the name in every view and never hidden (#320).
- A form can open as a page of its own: `opens: 'page'` on the form in `module.ts`, with a width. Its address keeps its settings, and leaving it keeps the draft (#321).
- `DocLines` takes a `picker`: lines are added from the module's own list (which batch, when it expires, how many are left). Lines can also have units and the module's own fields (#322).
- A document line's discount can be an amount of money: `'discount' => 'amount'` in the model's `LINES`. The server, the web and the phone work it out alike, and the server refuses one above its line (#322).
- `EntryRows`: many new records in one save, each a box of fields on the page (#322).
- A batch action's `confirm` can be a function of what is ticked, so it can name an amount and not only a count (#323).

**Changed**

- Lists and reports take the whole width beside the sidebar; a record's page and the dashboard stop at 1600px (#320).
- On a card the status sits beside the name and two labeled lines show before "Show N more" (#325).
- In a phone's tables the line under the name is a column, so an email no longer breaks inside a word, and a long name gets its room first (#325).
- A list of plain rows can start on compact rows, `useListQuery(endpoint, { compact: true })`; Permissions does (#325).
- Every value in a list's row has one text size (#325).
- The help pictures of these screens are retaken; none is out of date (#319, #326).

**Fixed**

- A user who has never signed in showed "Now" under Last active; it is a dash now (#320).
- The drafts banner counted the draft the user had just resumed (#323).

**For a product made before this release**

- No migrations and no new .env settings.
- **List pages:** delete `min`, `fold: 'meta'`, `fold: 'more'`, `metaLabel`, `foldText`, `foldSlot`, `wrap`, `short` and `sub` from the columns, and `:actions-width` from `ListRows`. The type check names each one left. `fold: 'badge'` stays.
- Give a `ListRows` that has `:base-meta` a `:meta-label` ("Email"), or that line is labeled "Details" where it shows as a column. Take `text-xs` out of cell slots.
- A page with its own `max-w-[...]` takes `page-wide`, `page-detail` or `page-narrow` instead.
- A product with its own copy of a file in `list-card/` takes the new files; `fold.ts` is gone.
- A product's own tests that look for list rows, "+N more" or a column's text may need an update: a phone shows cards now.
- Generated modules: update the generator's engine to one that writes contract 19 before generating again.
- A product older than v1.5.3 should also read that release's notes: it is a security fix.

**Not yet**

- The phone app's own lists have no views to switch between.
- Opening a form as a page is for the web app; the phone app keeps its sheets.
- A discount as an amount of money is covered by unit tests on the server and the phone, but not yet tried in the real phone app: the first product that uses it there tries it on a phone first.
- `approval_delegations.source_id` holds numbers only.

## v1.5.6 - 2026-12-28

Clearer lists on the web, above all on phones. Follows platform shell kit 2.39.0 (was 2.37.0) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Changed**

- No list row ends with an arrow, at any width: the whole row opens the record, as before (#316).
- On a phone (a card under 480px), and on any tight card, a row gives its title the full width. The status sits under it at the left and the list's main number (`hero`) at the card's right edge, so the numbers line up down the list; with no status, the number sits at the right of the details line (#316).
- A name keeps up to half of the card (was 40%), or its longest text when that is less (#316).
- Help pictures of the users list and of the pages around it are retaken (#315).

**Fixed**

- A very large number, such as 100,000,000,000, could lose its last digit to a second line on wider cards, where it reads as another amount. A `hero` or `right` column is now at least as wide as its longest number on the page, and other columns fold first (#317).
- On a phone row with an action and no status, the number was partly under the button (#317).
- A name could wrap though there was free space beside it: names were measured smaller than they are drawn (#316).

**For a product made before this release**

- No migrations, no new .env settings and nothing to declare: every list that uses `ListRows` changes by itself.
- A product with its own copy of `list-card/fold.ts` or `ListRows.vue` takes the changes into it by hand.
- A product's own test that looks for the arrow, or for the number beside the title on a phone, needs an update.
- A product older than v1.5.3 should also read that release's notes: it is a security fix.

**Not yet**

- Help pictures that show a list still have the arrow; they are retaken one by one.
- The phone app's own lists are not changed.
- The phone's create row was tried on an emulator in all three data modes, not yet on a real phone.
- `approval_delegations.source_id` holds numbers only.

## v1.5.5 - 2026-12-27

A fix for lost text: take it if users write formatted text. Follows platform shell kit 2.37.0 (unchanged) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Fixed**

- Formatted text with one closing `</div>` too many, as pasted text can have, lost everything after it on save, without an error (#313). It covers every field of a request whose name ends in `_html`, a location's directions and the email footer. The text after a stray closing tag is kept now, and cleaned like the rest.

**For a product made before this release**

- No migrations and no new .env settings.
- Text that was cut on an earlier save can't be brought back by the update: a user enters the missing part again.
- A product older than v1.5.3 should also read that release's notes: it is a security fix.

**Not yet**

- Text nested more than about 250 tags deep is stored empty: the parser's own limit, kept because it protects the server.
- The phone's create row was tried on an emulator in all three data modes, not yet on a real phone.
- `approval_delegations.source_id` holds numbers only.

## v1.5.4 - 2026-12-27

Small fixes. Follows platform shell kit 2.37.0 (unchanged) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Fixed**

- Users list: a long main role, such as "Project manager", is shown whole. Its column holds a select, whose text can't wrap, and the name ended in "..." when several columns wanted the spare width; the column now has the width of the longest role, and other columns fold first (#311).
- The web's dev server no longer reloads the page when an end-to-end run writes a `tsconfig.json` or an `.html` file into its own folder (`web/tests/e2e/.run*`), which made a waiting test time out (#310).
- The Files report's browser tests search for their own files, so files that a product's own tests upload no longer change their counts (#311).

**For a product made before this release**

- Nothing to do: no migrations and no new .env settings. A test that blocked the dev server's reload, or left out the report tests, no longer needs to.
- A product older than v1.5.3 should also read that release's notes: it is a security fix.

**Not yet**

- The phone's create row was tried on an emulator in all three data modes, not yet on a real phone.
- `approval_delegations.source_id` holds numbers only.

## v1.5.3 - 2026-12-27

A security fix: take it if a product keeps HTML that users write. Follows platform shell kit 2.37.0 (unchanged) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Security**

- The HTML sanitizer (`HtmlSanitizerService`) stored what was inside a tag it does not allow without cleaning it: a script, an event handler or a `javascript:` link wrapped in `<section>` got through (#308). It cleans every field of a request whose name ends in `_html`, a location's directions and the email footer. The contents are now cleaned at any depth.
- Server code (`<?php ... ?>`) is removed, and a link whose scheme is broken by a tab, a line break or a control character is refused (#308).

Bootbox's own screens did not show the uncleaned text: the web cleans directions and the email footer again before showing them, and no email, PDF or phone screen prints them.

**Changed**

- `iframe`, `object`, `embed`, `template`, `svg` and `math` are dropped with their contents when HTML is saved, as the web's own cleaning does; before, their contents stayed (#308).

**For a product made before this release**

- Look for a field of the product's own that ends in `_html` (or goes through `HtmlSanitizerService`) and is shown without another cleaning: `v-html` without `sanitizeHtml`, `{!! !!}` in a Blade view, an email or a PDF. That is where a stored script could have run.
- Text saved before this release is not cleaned by it. For such a field, clean the stored text once, in a migration of the product's own: `app(HtmlSanitizerService::class)->sanitize($text)` on each row.
- No migrations and no new .env settings from Bootbox.

**Not yet**

- The phone's create row was tried on an emulator in all three data modes, not yet on a real phone.
- `approval_delegations.source_id` holds numbers only.

## v1.5.2 - 2026-12-26

Follows platform shell kit 2.37.0 (unchanged) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Fixed**

- With Reports switched off (`MODULE_REPORTS=false`), lists still offered Import, whose API is off too, and the wizard ended in "The route could not be found." The button is gone there. Export was right: it sends the file at once (#306).
- Bootbox's own browser tests failed in a product that differs from it: one with a Tasks module of its own, a custom starting color or an optional module switched off (#306).

**Changed**

- A browser test of an optional module skips itself when that module is switched off; `moduleOn` in `web/tests/e2e/env.ts` reads the switch, `api/.env` included (#306).
- The browser tests of the generated Tasks module, web and phone, run only with `E2E_GENERATED_TASKS=1`. Bootbox's `ci.yml` sets it after making the module (#306).

**For a product made before this release**

- A product whose `ci.yml` still makes the Tasks module adds `E2E_GENERATED_TASKS=1` to the steps that run the browser tests after it, as Bootbox's does. Without it those tests are skipped.
- A product's own browser test that reads a file the API writes (its log, an upload) finds it in the run's `RUN_DIR/storage`, not in `api/storage`, since v1.5.1.
- A product's own test that opens a list row clicks the record's name: since v1.5.0's wider columns, the middle of a row may be a link to another record.
- No migrations and no new .env settings.

**Not yet**

- The phone's create row was tried on an emulator in all three data modes, not yet on a real phone.
- `approval_delegations.source_id` holds numbers only.

## v1.5.1 - 2026-12-26

Follows platform shell kit 2.37.0 (P171, amended) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Fixed**

- The web's help did not show the phone app's pictures: 19 articles with an "On the phone" section said "The picture for this step is coming." for all 44 of them (#303).
- A product made of the web part alone failed one of Bootbox's own tests, which read the API's help file; the app itself was not affected (#302).
- The activity article marks the Changes card, on desktop and on a phone (#300).

**Changed**

- **Help pictures are retaken one by one** (#299). `node tools/help/build.js --only <article>` or `<article>-<number>` retakes one article's pictures or a single one, and `--module <name>` a module's. A picture is out of date only when its screen's own module changed; a change to shared components lists no picture and is said in one line. No full retake is ever required.
- The 30 pictures of changed screens, and the activity article's, were retaken; none is out of date (#301).
- **The web's browser tests run in two halves at once** (`npm run test:e2e:halves`, #304), each with its own ports, databases and sign-ins: about 3.2 minutes instead of 4.9. With less than 5 GB of memory free, or with `E2E_ONE_BY_ONE=1`, they run one after the other. `npm run test:e2e` still runs them all in one.
- The Help and first report browser tests follow a user's workflow instead of single controls, and the phone's browser tests share one sign-in, `phone/ui/tests/e2e/signIn.ts` (#304).

**For a product made before this release**

- Pictures a product took with v1.5.0 are listed as out of date once, because what they were taken from is recorded differently now. The list never holds back a merge or a release; retake them one by one when it suits.
- A product's own browser test must not depend on another having run before it: the two halves run apart. A phone test can start signed in with `openAs` from `signIn.ts`.
- No migrations and no new .env settings.

**Not yet**

- The phone's create row was tried on an emulator in all three data modes, not yet on a real phone.
- `approval_delegations.source_id` holds numbers only.

## v1.5.0 - 2026-12-26

Follows platform shell kit 2.36.0 (P170, P171) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Added**

- **Lists never cut text** (#292 phone, #293 web, #294 new modules). Headers, names, badges, cells, filter chips and picture captions wrap, and a long word breaks. On the web, spare width goes to the columns with the longest text, up to 300 px each, measured once per page, so more columns stay in the row. Top bars, sheet titles and dialog titles keep one line.
- **Help pictures have their own track** (#295). They never hold back a merge or a release: `node tools/help/build.js --check` fails on the text only and lists the pictures that are out of date, `--stale` prints that list, and `--shots --only-stale` retakes only those. A picture not taken yet shows "The picture for this step is coming."
- A picker can keep uuids: `value-key="uuid"`, for a form whose API takes uuids (#297).

**Changed**

- `node tools/help/build.js` alone builds the help's text and takes no pictures; `--shots` takes them.
- A generated phone module whose name column shares a word with the module's own texts (such as `title`) keeps that column's label under `fields`: `taskNotes.fields.title` (#291).
- All 248 help pictures were retaken from fresh demo data (#296).

**Fixed**

- A new delegation could not be saved on the web: the user pickers sent numeric ids, and the Owner showed as "Deleted record" (#297).
- The search on the Permissions page did nothing; it now searches the name, title and module (#293).
- History no longer lists "Version", the sync's own counter, among the changed fields (#290).
- The page of a list's export showed an empty breadcrumb step (#297).

**For a product made before this release**

- A product's own list cells and phone rows that use `truncate` still cut text: replace it with `break-words`, and add `min-w-0` to the box around it.
- A product's own form that sends a picker's choice to an API that takes uuids needs `value-key="uuid"` on that picker.
- A script that ran `node tools/help/build.js --app ...` to take pictures now adds `--shots`.
- The generated-module check (`tools/examples/check.sh --generated`) needs generator engine v3.31.2.
- No migrations and no new .env settings.

**Not yet**

- The phone's create row was tried on an emulator in all three data modes (#289), not yet on a real phone.
- `approval_delegations.source_id` holds numbers only.

**Help pictures still out of date**

204 pictures, by article; they never hold a release back and are retaken in a Help pictures pull request of their own (`node tools/help/build.js --stale` lists them).

- Out of date: accept-or-decline-a-delegation (2), act-on-many-rows (6), add-a-location (8), approve-or-reject-a-request (4), ask-a-colleague-to-approve-for-you (4), build-a-chart (4), change-a-users-main-role (8), change-the-menu (8), change-your-organization-settings (8), check-that-scheduled-tasks-run (8), choose-how-notifications-reach-you (4), choose-who-approves-an-action (4), choose-your-notifications (4), create-a-role (8), export-a-list (8), find-records-in-a-list (4), follow-your-request (4), give-a-role-its-permissions (8), invite-a-user (4), keep-your-unfinished-work (4), make-a-key-for-another-program (8), open-another-records-tab (4), put-a-user-at-a-location (8), read-your-home-page (4), read-your-notifications (4), remove-a-user (2), restore-from-trash (4), see-and-retry-background-work (4), see-the-app-as-another-user-or-role (6), see-whats-coming-on-the-calendar (4), see-who-changed-what (8), see-who-holds-a-permission (4), see-who-sees-a-menu (4), send-a-reset-link (2), send-an-announcement (4), switch-a-notification-off (4), switch-organization-or-start-one (6), total-and-group-a-report (4), upload-a-file-and-find-it-again (8)

## v1.4.0 - 2026-12-26

Follows platform shell kit 2.33.0 (P169) and generator contract 18 (unchanged). Nothing is owed to the kit.

**Added**

- **Create from a picker** (#286 web, #287 phone).
  - **The row:** every picker ends with a fixed row above its buttons, "+ New {noun}" or "+ Create "{text}"", shown to a user who may create that record, not while viewing as someone, and never for users.
  - **The form:** it opens the module's create form on top, one level deep and outside the link, with the typed text filled in.
  - **After Save:** only the field that asked picks the new record, and the form underneath keeps its values. A create that waits for approval says so and leaves the field as it was.
  - **On the phone with no signal:** the record is made in the phone's copy and picked at once; it syncs before the record that refers to it.
- **Changes refresh what is open** (#286, #287). Every write announces itself (`announceChange`, `onChange`): approvals carried out, restores, and on the phone the sync's push and pull. Open lists, record pages, record dialogs, pickers and menu counts refresh quietly, also in the user's other tabs of the same organization. A form with unsaved changes keeps the user's values and shows a note. A module names the parents it refreshes with `refreshes`.
- **One set of open helpers:** `openForm` (a picker's form stacks on the open form), `openRecord` and `linkTo()`, which builds the `?form=` and `?open=` links, on the phone with the product's host or scheme.

**Changed**

- `openRecordTab` is renamed `openRecord`, with no old name kept.

**Fixed**

- A create sent for approval closed every open form of its module, losing the form underneath; now only the top one closes.
- Two stacked New location forms shared form ids, so Save on the top one submitted the one underneath.
- After a role's first change made the organization's own copy, its open page reloaded into "Role not found".
- On the phone, a record picked in a new form showed its raw id instead of its name.

**For a product made before this release**

- Rename `openRecordTab` to `openRecord` in the product's own code.
- A picker with `filters`, or one linked to a parent record, shows the create row only with `createLock`: name the fields the new record is fixed to, for example `:create-lock="{ project_id: task.project_uuid }"`. Add `create: false` where the row isn't wanted, or a form id to use another form.
- A module whose name field isn't `name` sets `nameField` on its form, e.g. `title`.
- Optionally, `refreshes` in a module's `defineModule` names the parent modules its changes refresh.
- Generated modules need nothing new.

**Not yet**

- The phone's create row hasn't been tried on an emulator or a real phone; Bootbox's own phone screens have no picker whose module has a form.
- History still names fields by column name for a module whose `module.json` has neither `"fields"` nor import labels.
- `approval_delegations.source_id` holds numbers only.

## v1.3.1 - 2026-12-25

Follows platform shell kit 2.32.0 and generator contract 18 (unchanged). Faults found when a product updated to v1.3.0 (#284).

**Fixed**

- **`new_product.py --migrate`** wrote the product's own files (its plan, progress, decisions, guide, agents and guide builder) into `bootbox-files.txt`, so the product's glossary and product-name tests checked its own documents and failed. The list now holds only Bootbox's files, as a new product's does.
- **`--migrate --upto <tag>`** recorded the tag's own id as `bootbox_commit` instead of the commit it names. It now records the commit, and a product whose `kit.json` already holds a tag id updates from the right commit.
- **A request with no User-Agent, or one longer than 255 characters, lost its request log row** on MySQL (and the first on SQLite too), and a long one also lost the sign-in history row. Both are logged now, with an empty or shortened value. A client's `X-Request-ID` reaches the error log only when it passes the request log's own rule.
- **The help journey test** counted every article, so it failed in a product with a module switched off. It now counts the articles the API serves.

**Corrected**

- v1.2.0 said a product adds a menu title's words in `lang/product/{locale}.json`, with only a Swahili example. Every word needs its English first: add `"messages": {"menus.Clients": "Clients"}` to `lang/product/en.json`, then the Swahili to `lang/product/sw.json`. ProductWordsTest's message now says so.

**For a product made before this release**

- A product that took v1.3.0 with `--migrate` takes this release the same way: its `bootbox-files.txt` is written again from Bootbox's own list. Check that the product's own documents are no longer in it.
- A product that kept only `lang/product/sw.json` for its menu titles adds the same keys to `en.json`.

## v1.3.0 - 2026-12-25

Follows platform shell kit 2.32.0 and generator contract 18 (unchanged). Three of v1.2.0's "Not yet" items are done here.

**Added**

- **History in words** (#279). A record's History names the changed fields with the words the module's form uses (its `module.json` `"fields"`, then its import labels, then the column written as words), in the reader's language, on the web and on the phone's user page. The activity list also sends `changed_fields_labels`. The Users module now names its username and status fields, which also fixes the words on its approval requests.
- **VAT beside the amount, and no VAT, on the phone** (#281). The phone's document lines take the same `vat-beside` and `no-vat` choice as the web (props on `LinesField` and `LinesCard`, and `documentTop(..., { vatBeside })`). A document saved on the phone gets the server's totals (`App\Local\LineTotals`). A module that passes nothing is unchanged.
- **The API's tests on MySQL** (#282): `composer run test:mysql` (`api/scripts/test-mysql.sh`) starts a private mysqld on a free port, runs the tests, and removes it. It skips when mysqld isn't installed. The `api-mysql` job runs it in the daily full run. Tests gain `createTestTable()` and `assertSameIgnoringKeyOrder()`.

**Fixed**

- **Main roles get the permissions of a module added later** (#280). On a running product, a new module's permissions never reached Editor, Viewer or a product's own main roles, shared or an organization's copy. A redeploy (`db:migrate --seed`) now gives them the new permissions their `role_defaults` name. A permission an admin removed stays removed, and the Admin follows `core_permissions`. Running only the module's own seeder isn't enough.
- **On MySQL** (#282):
  - asking for approval to act on a record keyed by a uuid (removing a user from a location) failed;
  - the action log stored such a key as a number, so undo acted on the wrong record or none (on SQLite too);
  - an edit that changed nothing could wait for approval, because MySQL gives an uncast decimal back as text.
  A short export no longer stays "running" (the counted-rows setting from v1.2.0, now proven by a test).
- **On the phone, changing the quantity of a line made on the web no longer drops its VAT rate and discount** (#281). An exempt line came back at 18%.

**Migrations**

- `2026_12_25_000001_subject_id_holds_any_key_in_requests`: `requests.subject_id` becomes text (36).
- `2026_12_25_000002_action_log_holds_any_key`: `action_runs.subject_id` and `action_run_effects.model_id` become text (36).

**For a product made before this release**

- Run the migrations (`php artisan db:migrate`), and a seed on deploy as usual; main roles then get the permissions of modules added since.
- A product that gave its main roles a new module's permissions in its own code can remove that code.
- Code that reads `subject_id` (requests, action runs) or `model_id` (action run effects) as an integer reads it as a string.

**Not yet**

- History still names fields by column name for a module whose `module.json` has neither `"fields"` nor import labels (it shows the column written as words).
- `approval_delegations.source_id` holds numbers only; it matters only for a product record keyed by a uuid that opens delegations.

## v1.2.0 - 2026-12-25

Follows platform shell kit 2.32.0 and generator contract 18 (unchanged).

**Added**

- **Permission before a record or form opens** (#275). A record or a form opened from a button or a link asks for its permission first. Without it, nothing opens, a message says why, and the link loses it. The message is the same whether the record exists or not. No form opens while viewing as someone else.
- **`core_permissions` in a module's `module.json`** (#275) sets exactly which platform permissions the Admin, Editor or Viewer has. The Owner keeps everything, and a module without the key changes nothing. An Admin who was given no approvals is no longer sent requests they can't open.
- **Notifications that need a permission** (#275). A notification can name the permission it takes to read it. The bell leaves it out, and doesn't count it, once the user loses that permission.
- **Documents with lines** (#275):
  - `vat-beside` shows each line's amount before VAT with its VAT beside it, both rounded per line, so the columns add up to the totals.
  - `no-vat` shows no VAT anywhere, and the lines are saved with VAT 0. `lineVat()` on the model decides the mode per document.
  - An item can have a plural unit (1 month, 12 months).
- **A module can fill the sidebar's Recent** (#275).
- **`reserved_slugs` in `module.json`** (#277).
- **The menu and the reports list speak the user's language** (#277). Translations go in `lang/{en,sw}/menus.json`, and a title an admin typed stays as typed. A new core menu title needs an entry in both files. A product adds its own as `"messages": {"menus.Clients": "Wateja"}` in `lang/product/{locale}.json`.

**Changed**

- Log and queue connections come from `config('database.logs')`, never `'logs_'.env('DB_DRIVER')`, so `php artisan config:cache` keeps the database, log and queue settings. A product module that built the name itself switches to `config('database.logs')` (#277).
- A picker (`/select/{module}?label=`) shows only `name`, the model's `SELECT_LABEL`, or a column the module's list searches, filters or sorts by. A picker with no label it may show answers 400 (#277).
- The line under an empty search names only what the user can search (#275).
- A document's totals are rounded as the server rounds them: `linesTotals` always rounds to 2 decimals. `docLines.modal.lineVatBeside` is removed. With VAT beside the amount, the line form shows the amount and its VAT (#277).
- An edit that changes the business a document is sent from must send its lines too, so the totals are worked out again (#275).

**Fixed**

- On MySQL, a short export could stay "running" forever. MySQL connections now count the rows an UPDATE matches, not only the rows it changes (#277).
- Trash: a document comes back with the lines deleted with it. Lines without SoftDeletes are kept when the document is soft-deleted. A refused restore says why: 422, where it was 500 (#277).
- An unknown name at sign-in takes as long as a wrong password (#277).
- An unknown media file answers 404, where it was 500. A request's logged duration is never negative. Plain-text emails hold no HTML entities. An export's page names its fields, and History says "System" (#277).
- Two tests failed in a product with modules of its own: the Admin role test, and the generated export test when every optional module is off (#276).

**Not yet**

- The phone app's document lines don't have the `vat-beside` and `no-vat` modes.
- History shows a changed field by its column name.
- A product's main roles on an existing database may not gain the rights of modules added later; this isn't checked yet.

**For a product made before this release**

- A module that names the log or queue connection as `'logs_'.env('DB_DRIVER')` uses `config('database.logs')`.
- A picker whose `label` isn't `name`, `SELECT_LABEL`, or a list field now answers 400: add the column to the module's list fields or to `SELECT_LABEL`.
- A product's own menu titles get Swahili through `lang/product/sw.json` (`"menus.<Title>"`).

## v1.1.1 - 2026-12-24

Follows platform shell kit 2.30.0 and generator contract 18 (unchanged).

**Fixed**

- A product's glossary test no longer fails on Bootbox's own changelog, which a product keeps in `docs/bootbox/` and which names the words v1.1.0 renamed (#273). A product that took v1.1.0 takes `tools/glossary/check.json` from this release.
- The starter check now runs a new product's own convention tests, so a rule that fails in a product is found before a release (#273).

## v1.1.0 - 2026-12-24

Follows platform shell kit 2.30.0. **Generator contract 18** (was 17): the test helpers the generator writes into a module's tests are renamed.

**Changed**

- **User, never member, in the code** (#271). The kit's glossary avoids "member" and "membership" (kit 2.30.0), and Bootbox's glossary check now refuses them and the old names:
  - test helpers `makeMember` → `makeUserIn`, `asMember` → `asUserIn`, `makeMemberRow` → `makeUserRow`;
  - `Organizations::isMember` → `Organizations::hasUser`, `UsersMembership` → `UsersInOrganization` (`applyMembershipFilters` → `applyOrganizationFilters`);
  - `MemberInvitationMail` → `UserInvitationMail` (views `user-invitation`, words `user_invitation`), the rule `MemberOfOrganization` → `UserInThisOrganization`;
  - keys `members_without_2fa` → `users_without_2fa`, `members2fa` → `users2fa`, `view_as_not_a_member` → `view_as_not_in_organization`; the search group `members` → `users` (`?module=users`).
- "This user is already a member of this organization" says "This user is already in this organization" (#271).
- The release tool publishes a release to the public release repository, `joelnjoshkibona/bootbox-releases` (#270).

**For a product made before this release**

Rename the old names in the product's own files (its modules' tests use the helpers), from the product's folder:

```
git grep -lE 'makeMember|asMember|isMember|UsersMembership|applyMembershipFilters|MemberInvitationMail|member[-_]invitation|MemberOfOrganization|members_without_2fa|members2fa|view_as_not_a_member' -- ':!**/vendor/**' ':!**/node_modules/**' | xargs sed -i -E 's/\bmakeMemberRow\b/makeUserRow/g; s/\bmakeMember\b/makeUserIn/g; s/\basMember\b/asUserIn/g; s/Organizations::isMember\b/Organizations::hasUser/g; s/UsersMembership/UsersInOrganization/g; s/applyMembershipFilters/applyOrganizationFilters/g; s/MemberInvitationMail/UserInvitationMail/g; s/member-invitation/user-invitation/g; s/member_invitation/user_invitation/g; s/MemberOfOrganization/UserInThisOrganization/g; s/members_without_2fa/users_without_2fa/g; s/\bmembers2fa\b/users2fa/g; s/view_as_not_a_member/view_as_not_in_organization/g'
```

A product that asks search for the Users group by its key changes `members` to `users` there too. An invitation email still waiting in the queue under the old class name fails: send the invitation again.

## v1.0.1 - 2026-12-24

Follows platform shell kit 2.29.2 and generator contract 17 (unchanged).

**Changed**

- **License:** Bootbox is licensed under the Apache License 2.0 (`LICENSE`, `NOTICE`). Every package's license field says `Apache-2.0`. A product keeps `NOTICE` at its root, and Bootbox's `LICENSE` and `CHANGELOG.md` under `docs/bootbox/`; it chooses its own license (#266).
- **Demo data:** invented addresses (`.example` hosts, `bootbox.uzasystems.com`) and phone numbers (the unallocated `+255 70` range), the same as the kit's. That includes the seeded system and developer accounts' phones. A database seeded before keeps its old values until it is seeded again (#268).
- **Words:** the users list's first column is **User**; the Add and Invite dialogs say "Add a user" and "Invite a user"; two API messages say "doesn't belong to this organization" (#268).

**Fixed**

- A queued email (a sign-in code, for one) no longer fails on a mail connection the server closed while idle, and waits minutes for its next try (#267).
- At phone width, the organization's address field in Settings and the new organization dialog no longer pushes the page sideways (#268).

**.env settings**

- `MAIL_PING_THRESHOLD` (optional, default 10): seconds a mail connection may sit idle before it is checked (#267).

Bootbox's releases, newest first. Each says what changes for a product built from Bootbox: what was added, changed and fixed, new migrations and `.env` settings, and changes of the generator contract (`generator_contract` in `kit.json`). How releases are made: `docs/guide/9-starting-a-product.md`, "Bootbox's releases".

## v1.0.0 - 2026-12-24

The first numbered release. It follows platform shell kit 2.29.0 (decisions P1 to P168) and generator contract 17.

**What a product starts with**

- **Three parts, each a complete project:** the API (Laravel), the web app (Vue), and the phone app (NativePHP), connected or on its own (data on the phone, or synced). A product may take any one of them, or all three.
- **The platform core:** organizations as the top of their own location tree; users, main roles, roles and permissions; locations; sign-in with a password, an emailed code or Google, two-step verification (an organization can require it), trusted devices, sign-in emails with "It wasn't me", and a link to set a new password; approvals on any action, including edits, creations, many records at once and a user's main role; notifications, rules and announcements; reports, imports, exports, trash, menus, the queue and scheduled tasks; logs that are archived, never deleted.
- **Help and guides** for every screen, on the web and the phone, and the developer's guide (`docs/guide/`).
- **Generators** for new modules on both sides (`php artisan bootbox:module`, `npm run make:module`), and the tools to start a product and take Bootbox's later changes (`tools/new-product/new_product.py`, with `--take` and `--migrate`).
- **Checks** run on the developer's machine (`python3 tools/ci/run.py`), and the example product (`tools/examples/`) that every change is tried on.

**Setting up a server**

- `DEVELOPER_EMAIL` is required in the server's `.env`, and the developer account needs its own password: `php artisan bootbox:developer-password` (it asks). A server never keeps the seed file's password: the seed gives a random one, and replaces the published one on a server seeded before. `api/scripts/deploy.sh` keeps the site down until both are set (`php artisan bootbox:developer-password --check`). A server deployed by a hosting panel's own steps runs the command by hand after its first seed.

**For a product made before this release**

- Its `kit.json` has `bootbox_commit` only; the next `--migrate` adds `bootbox_version` when it moves the product to a release.
