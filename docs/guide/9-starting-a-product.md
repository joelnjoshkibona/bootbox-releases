# 9 · Starting a product

```
python3 tools/new-product/new_product.py
```

It asks for the product's parts (P136, below), name, slug, folder, default accent, the phone app id (its deep link scheme is the slug without hyphens, in `product.json` and both apps' `.env.example`; `--scheme` picks another word, see chapter 5), the phone's data mode and which optional modules are on (or take them as flags: `--name "Example Tasks" --slug example-tasks --to ../example-tasks --accent blue --data-mode connected --approvals off`). The other Core features are not asked: each takes its default (all on but Tanzania wards), and a flag changes it (`--view-as off`, `--wards on`; chapter 6 lists them). It:

- copies Bootbox (what Git tracks) and names the product everywhere Bootbox named itself (the app name, storage keys, the brand words), **except in code identifiers**: PHP namespaces (`Bootbox\…`), composer and npm package names (`bootbox/…`), Kotlin packages (`com.bootbox.…`) and the `bootbox:module` command keep Bootbox's name, so they stay valid and Bootbox's later changes apply cleanly. It stops if the product's name landed inside one;
- keeps **this guide, unrenamed, as the product's platform guide in `docs/bootbox/`** (with Bootbox's README), and points every mention of it there;
- writes the product's own `README.md` and `CLAUDE.md` (from `tools/new-product/templates/`), and its own records (from `tools/new-product/templates/records/`, below);
- writes the product's names for the platform's terms, when given (`--location "Depot, Depots, a depot"`, `--organization "Company, Companies, a company"`: one, many, with its article; asked when run by hand, Enter keeps the platform's word), to each part's English words file (chapter 4, *A product's words*); its Swahili is the developer's to add;
- sets the switches, the accent (a preset or any `#rrggbb`, chapter 13) and `APP_DATA_MODE` (and, with `--mark`, the product's mark: chapter 13 draws its icons, splash and favicon from it);
- writes `product.json` (the choices) and `kit.json` (the kit version and the Bootbox commit it started from);
- writes `bootbox-files.txt`, the list of the product's files that came from Bootbox (the wording tests read only these; chapter 8);
- makes a new Git repository.

Then:

```
cd ../example-tasks/api && composer install && cp .env.example .env && php artisan key:generate
php artisan db:migrate --fresh && php artisan db:seed && php artisan test
cd ../web && npm ci && npm run dev
```

## The product's records

A new product is built one step at a time, and records each step as it goes. From its first commit it has:

| File | What it holds | Who writes it |
| --- | --- | --- |
| `docs/product/WORKFLOW.md` | Each module's workflow and its rough data, one page each, written before the prototype | The developer |
| `docs/product/REVIEW.md` | What the owner approved before it was built, with what was assumed as yes or no questions | The developer writes it, the owner answers |
| `docs/IMPLEMENTATION_PLAN.md` | Each step: its goal, its design and data, its files, the rule that proves it, what users can do on its screens, its chapter. Step 0.1, made from Bootbox, is done | The developer, before the code |
| `docs/PROGRESS.md` | Where each step stands: status, PR, date, how it was verified | The developer, in the step's pull request |
| `docs/DECISIONS.md` | The product's decision log (D1, D2, …): what it decides for itself, and why | The developer |
| `docs/guide/chapters/`, `index.html` | Its build guide, a chapter for each part as it is now; `python3 tools/guide/build.py` (the kit's) makes the page, `docs/guide/module-template.md` is a module chapter's sections | The guide writer |
| `.claude/agents/` | The guide writer, the help writer, the tester and the reviewer (the kit's, on Sonnet) | The kit |

A new module goes from its workflow and rough data to a prototype, a detailed design and the owner's review, and only then to the plan: an approved prototype approves the screens only (kit P186). The product's `CLAUDE.md` holds the order, and sets out how a step is built. The developer plans the step and codes it. Then the four agents run in the background on the step and its commit: they write the chapter, the help articles and the tests, and review the change. What they report is reproduced before it is fixed. `tools/guide/check.sh` stops a code change that doesn't carry its plan step, its tracker row and its chapter, and a guide page that is out of date with its chapters. In Bootbox, the same check stops the agents or the guide builder from drifting from the kit's when the kit is cloned beside it: copy the kit's again. These files are the product's own: taking Bootbox's later changes never touches them.

## What a product sets once

Two optional files in the product's own folders, which no update touches. Without them nothing changes: the address is the one the app is opened at (on a phone, its server's), there is no line under the name, lists start on the fit table, and sign-in has the brand panel with the form on its right.

`web/src/product/settings.json`: <!-- guide-paths: allow (a product's own file) -->

```json
{
  "address": "claims.example.com",
  "subtitle": "Claims and policies",
  "list_view": "full",
  "sign_in": { "layout": "card", "ground": "brand", "line": "foot" }
}
```

- **`address`**: the web address shown before an organization's (create an organization, Settings, the switcher and the picker): a host name, without `https://` or a path. The phone app shows it too, from its own `phone/ui/src/product/settings.json` with the same `address`. A new product gets both from `new_product.py --address claims.example.com`. <!-- guide-paths: allow (a product's own file) -->
- **`alerts`**, in `phone/ui/src/product/settings.json` only: where the phone app has Alerts. `bar` (as without it) is the last place in the bottom bar; `home` is a bell with the unread count at the top of Home, for a product whose own three places fill the bar. <!-- guide-paths: allow (a product's own file) -->
- **`subtitle`**: one short line under the product's name in the sidebar, or one for each language: `{ "en": "Claims", "sw": "Madai" }`.
- **`list_view`**: the view every list starts in on a wide screen, the platform's own included: `full`, `fit` or `cards`. A list that sets its own start keeps it, a phone starts on cards, and a user's own choice always wins.
- **`sign_in`**: how the sign-in looks: where the form is, what is behind it and where the product's line drawing is (chapter 13, "How the sign-in looks").

## Building the product

1. Write its first module's workflow and rough data, draw it, design it in detail and have the review approved (`docs/product/`). Then write its first step in `docs/IMPLEMENTATION_PLAN.md`, design first, then build it.
2. Add its modules with the generators (chapter 3), in `Custom/`. Group them in the sidebar with a section of their own (`menu_sections`), declare the main roles its users hold besides Owner, Admin, Editor and Viewer (`main_roles`), say what each main role gets (`role_defaults`), declare the columns that hold files (`media_references`) and give each module its demo records (`{Module}DemoSeeder`), all in the module's own folder (chapter 2).
3. Keep the product's own decisions in `docs/DECISIONS.md`; the platform's are the kit's P-log and are not reopened.
4. Take Bootbox's later changes (below).

## Bootbox's license

Bootbox is licensed under the Apache License 2.0 (`LICENSE`, and `NOTICE` for what it includes under other licenses). A product made from it keeps `NOTICE` at its root, as the license asks, and Bootbox's `LICENSE` and `CHANGELOG.md` under `docs/bootbox/`; the product chooses its own license, and sets it in its package files (`composer.json`, `package.json`), which start with Bootbox's `Apache-2.0`.

## Bootbox's releases

Bootbox is released as numbered versions: an annotated tag `vMAJOR.MINOR.PATCH`, the same `version` in `kit.json`, and its section in `CHANGELOG.md` (newest first), which says what changes for a product: what was added, changed and fixed, new migrations and `.env` settings, and a change of the generator contract. Only `vMAJOR.MINOR.PATCH` is final; an unfinished version carries a suffix (`v1.1.0-rc.1`), which updaters skip. A published tag never moves. A change of `generator_contract` is at least a minor version.

`python3 tools/release/release.py prepare 1.1.0`, on a branch, sets `kit.json`'s version and starts the changelog's section with the changes merged since the last release, to rewrite for a product, and under **Help pictures still out of date** the help pictures `node tools/help/build.js --stale` lists, by article (kit P171: a picture never holds a release back, and none is retaken for it, after a change to shared parts either); the change is merged like any other. Then, on `main`, `python3 tools/release/release.py tag` refuses when the tree has changes, `main` differs from `origin/main`, the version, the changelog and the tag disagree, the version is not newer than the last release, or a contract change is not a minor version or not said; it then runs the check groups the release's own change touches (each change before it ran its own when it was merged), tags only when they pass, and prints the help pictures still out of date and the full run to start in the background afterwards. It pushes nothing: `git push origin v1.1.0` publishes the release.

The releases are also public, in `joelnjoshkibona/bootbox-releases`: one commit per release, with the same tags, and none of this repository's history or branches. `python3 tools/release/release.py publish 1.1.0 ../bootbox-releases` adds a tagged release to a checkout of it: the release's files as tagged, less `PUBLIC_LEAVES_OUT` (the product-name list, whose check skips itself without it), in one commit with the same tag. It refuses a version not tagged here, unfinished, already published or not newer than the last one there, and pushes nothing: `git -C ../bootbox-releases push origin main v1.1.0` publishes it.

A product's `kit.json` records the commit it follows (`bootbox_commit`) and, when that commit is a release, its version (`bootbox_version`). `--take` and `--migrate` start from the commit when the Bootbox checkout they run in has it, and otherwise from the commit its release's tag names there, so a product made from a checkout of the releases alone can be updated from Bootbox's own repository, and the other way round.

## Taking Bootbox's later changes

A product never edits a Kernel or Core file (it binds its own classes instead, chapter 3), so Bootbox's changes apply to it cleanly. From the product's folder, with Bootbox checked out beside it:

```
FROM=$(python3 -c "import json;print(json.load(open('kit.json'))['bootbox_commit'])")
git -C ../bootbox diff $FROM main -- api/app/Platform api/app/Modules/Kernel api/app/Modules/Core api/config api/bootstrap api/tests/Support \
    web/src/app web/src/components web/src/modules web/scripts phone ':!*.lock' ':!phone/public' ':!phone/resources/animations' \
    ':!web/src/modules/auth/pages/BrandPanel.vue' ':!web/src/modules/auth/locales/*/brandPanel.json' ':!web/brand' ':!phone/brand' ':!phone/composer.product.json' \
  | python3 ../bootbox/tools/new-product/new_product.py --rename product.json \
  | git apply
```

`--rename` puts the product's name into the patch exactly as it went into the copy (code identifiers keep Bootbox's name), so the hunks match. The exclusions are the product's own branding (chapter 13: each part's `brand/` folder; the API's is outside the paths above), and the phone's pictures and start animations (a binary file cannot be patched; they are the product's own anyway). When the change touches an app's brand step (`web/scripts/brand.mjs`, `phone/scripts/`), it comes with the patch; run `npm run brand` in that app: it redraws the pictures and the start animation in the product's colors. A new Bootbox lock file or a file outside those paths (`docs/`, `tools/`) is taken by hand when it matters. `git apply` is all or nothing; `git apply --reject` applies what it can and leaves `*.rej` files for the rest.

`new_product.py --take product.json | git apply`, from the product's folder, does the same from its recorded commit. It works where the product is a folder of a larger repository too (the command above needs `git apply --directory=<the folder>` there: without it `git apply` passes over every file and says nothing). It leaves out the help's built files when the product has `tools/help/`: run `node tools/help/build.js` afterwards.

Then run every check, set `bootbox_commit` in `kit.json` to Bootbox's new commit, and commit it as one change ("Take Bootbox <commit>"). The rest of `kit.json` that Bootbox owns follows too: `kit_version`, `kit_commit`, `platform_decisions` and `generator_contract`. When `generator_contract` changes, a product whose modules are generated (P123) also takes the scaffolder's slot test (`api/tests/Feature/ScaffolderSlotsTest.php`, outside the paths above), installs a generator engine that writes for the new contract, and regenerates its modules. A module made before the new contract lacks the skeleton pieces it brought (contract 4: the list's CSV and its Export): the generator adds them itself (`php artisan bootbox:module <Key> --group=<Group> --catch-up` and `npm run make:module -- <name> --catch-up`, which add only what is missing and touch nothing else); a module written by hand takes them with the same two commands. A patch that does not apply means the product edited a platform file: move that change into the product's own module (a binding, a declaration in `module.json`) and apply again.

### Across moved folders: `--migrate`

A patch can't follow a folder that moved. A product made before the parts became complete projects (P140) has its phone app in `mobile/` with its interface in `mobile/resources/spa/`, and the shared package in `packages/shared/` (or `shared/` for a part alone). `--migrate` carries it across. It also works for any later update, with or without moves.

```
python3 ../bootbox/tools/new-product/new_product.py --migrate product.json --dry-run   # the report only
python3 ../bootbox/tools/new-product/new_product.py --migrate product.json             # written into the working tree, staged
```

It is a three-way merge:
- **The base** is the product as the generator at its `bootbox_commit` made it, from the answers `product.json` records.
- **The target** is the same product as the generator at `--upto` (default `main`; a commit, a branch or a release's tag) makes it. `kit.json` then records the commit, never the tag.
- **The third side** is the product as it is.

The product's records (`docs/PROGRESS.md`, the plan, the decisions and its build guide) are its own from its first commit: `--migrate` never changes one it was made with.

Git's rename detection carries Bootbox's files to their new places with their changes and keeps the product's edits. The product's own files in a moved folder follow it: `mobile/resources/spa/src/modules/orders/` becomes `phone/ui/src/modules/orders/`. <!-- guide-paths: allow (an example of a moved folder) -->

It then:
- rewrites the product's own imports of the old shared package (`@bootbox/shared/api` to `@/app/lib/api`);
- rewrites the product's own PHP that names a folder renamed to the kit's words (`Core\People` to `Core\Users`, `Kernel\Tenancy` to `Kernel\Organizations`, `TenantRules` to `OrganizationRules`), and a module that moved to its tier (P142: `Core\Users\Users` to `Kernel\Users\Users`, `Kernel\Access\ApiKeys` to `Core\Access\ApiKeys`, and the rest; the list is `RENAMED` in `new_product.py`; stored class names follow by a migration);  <!-- glossary: allow (the old names) -->
- moves the product's mark into each app's `brand/`, and gives a product from before each part held its brand there its
  `brand/` files (`brand.json` with the accent from `product.json`);
- merges a `.env.example` key by key, keeping the values the product set;
- gives a product from before it its phone deep link scheme (the slug without hyphens, into `product.json` and both apps'
  `.env.example`, where they were empty or Bootbox's `bootbox`);
- takes out of a product's `composer.product.json` a plugin every app now carries (with its provider; `retired` in
  `plugins.json` lists them: `nativephp/mobile-browser`);
- sets `kit.json` to the target, and writes `bootbox-files.txt` again for it: Bootbox's files at the target, as a product
  made there lists them, never what the generator writes for the product (its records, agents and guide builder, its
  words), which are the product's own from its first commit.

**Nothing is committed.** The report lists:
- the conflicts left to resolve, and every file that holds conflict markers (where two renames met in one file git
  writes them longer than seven characters: search with `^<<<<<<<+`);
- old paths still named in the product's own files;
- the new database migrations (for a server that runs none, each needs its SQL by hand).

**Class names stored in the database.** A sign-in token, a notification or a media row stores its model's class name. When a folder is renamed, the migration `2026_12_07_000001_rename_stored_class_names` updates every column whose name ends in `_type`. Let the queue empty before deploying, because a queued job holds class names too, and run `php artisan optimize:clear` after. A server that runs no migrations needs the same as SQL, for each `_type` column (`personal_access_tokens.tokenable_type` and the rest):

```sql
UPDATE personal_access_tokens SET tokenable_type = REPLACE(tokenable_type, 'App\\Modules\\Core\\People\\', 'App\\Modules\\Core\\Users\\');  -- glossary: allow
UPDATE personal_access_tokens SET tokenable_type = REPLACE(tokenable_type, 'App\\Modules\\Kernel\\Tenancy\\', 'App\\Modules\\Kernel\\Organizations\\');  -- glossary: allow
```
MySQL reads `\\` as one backslash, so each is doubled.

Without it, every user is signed out.

It also reminds you to reinstall each app and run its brand step. Lock files are the product's own and are not merged:
`npm install` and `composer update` bring them up to the merged `package.json` and `composer.json` (`npm ci` and
`composer install` refuse a lock left behind); commit the new locks. The product's `README.md`, `CLAUDE.md` and records stay as they are.

The product's tracked files must be committed first. Untracked files are left alone. A product that renamed one of Bootbox's folders names it with `--path`, for example `--path MOBILE_APP=mobile`. An old generator that asks something `product.json` doesn't answer falls back to Bootbox's files laid out as that generator placed them.

A product may be a folder of a larger repository, for example a phone app kept in `MOBILE_APP/` of a web product's repository, with its own `product.json` and `kit.json`. Migrate each one with its own `product.json`. The outer product's migration leaves the inner one alone and says so. Until the inner one is migrated, it still builds with its own copy of the shared package.

`bash tools/examples/migrate.sh` checks the tool. It makes a full product, a phone app alone, a web app alone, a product with `MOBILE_APP/`, and a phone app kept in `MOBILE_APP/` of a web product's repository at an older commit, each with a module of its own and an edit to a moved Bootbox file. It migrates each to `HEAD`, and requires the result to be a product made at `HEAD` file for file, plus the product's own work.

## Choosing the parts (P136)

A product picks any set of **api** (the server), **web** (the web app) and **phone** (the phone app); all three is the
default (`--shape full`). One part alone sits at the repository's root; two or more keep Bootbox's
folders. No code is shared between the parts: each app has its own API client.

```
python3 tools/new-product/new_product.py --parts api --name "Example Server" ...                                   # a headless server
python3 tools/new-product/new_product.py --parts web --api-url https://api.example.com/api --name "Example Desk" ...  # a web app for another server
python3 tools/new-product/new_product.py --parts phone --api-url https://api.example.com/api --name "Example Field" ...  # a phone app for another server (--shape phone)
python3 tools/new-product/new_product.py --parts api,phone --name "Example Route" ...                               # a server and its phone app
```

- **Without the api**, each app is for another server (`--api-url`): its adapter stub in `src/backend/index.ts` (P105, <!-- guide-paths: allow (a product's adapter) -->
  P117) has every capability off until the adapter says the server has it, the sidebar is what its `menus` returns,
  and its modules are written by hand (generated modules call Bootbox's endpoints). A phone app's data is connected or
  on the phone (sync needs a Bootbox API). The apps keep their no-server start test (`npm run test:shell`) and drop
  Bootbox's API suites.
- **Without the web app**, the api is headless (`APP_HEADLESS=true`: nothing outside `/api` is served) and
  `composer run deploy` deploys the api alone. The engine generates a module's api side and the phone's screens when there is a phone app,
  and leaves the web screens out.
- **Each part stays self-contained in Bootbox**: what a part reads outside its folder is guarded (skipped, or found in
  either place) and listed in `tools/examples/reaches.txt`; `bash tools/examples/parts.sh` makes a product of each single
  part (and an api with the phone app) from the current commit and runs that part's own checks.
- **Taking Bootbox's later changes**, in any layout:
  `python3 ../bootbox/tools/new-product/new_product.py --take product.json | git apply` writes the patch since
  `bootbox_commit` at the product's own paths and in its words (lock files, pictures, `docs/` and `kit.json` are left
  to you). A product with all three parts can use it too, in place of the path list above.

## A product's own packages and plugins

A product never edits `api/composer.json` or `phone/composer.json`: Bootbox changes them (a new package, a version), and a product's edits would stop its patches applying. Its own packages go in **`composer.product.json`** beside each, which Bootbox ships empty and never changes; `composer install` and `composer update` merge it in (`wikimedia/composer-merge-plugin`). A phone plugin is switched on in the same file, by its service provider under `extra.native-plugins`:

```json
{
    "require": { "nativephp/mobile-camera": "^1.1" },
    "extra": { "native-plugins": ["Native\\Mobile\\Providers\\CameraServiceProvider"] }
}
```

`new_product.py` writes it for you, from the catalog of plugins Bootbox knows (`tools/new-product/plugins.json`) or any package on Packagist by name:

```
python3 ../bootbox/tools/new-product/new_product.py --find-plugin "wake lock"            # the catalog, then Packagist (--plugin-part api|phone)
python3 ../bootbox/tools/new-product/new_product.py --add-plugin product.json camera,s3   # or vendor/package
python3 tools/new-product/new_product.py --name … --plugins camera,s3                    # while making the product
```

Each plugin goes into its app's `composer.product.json` (with its provider, for a phone plugin read from Packagist), its settings into that app's `.env.example` (`s3` sets `MEDIA_DISK=s3`; fill in the `AWS_` keys), and its key into `product.json`; then run the `composer update <package>` it prints. A package every app already carries is refused (it is in Bootbox's `composer.json`; `retired` in `plugins.json` lists the plugins that moved there). `--json` answers in JSON, for a generator's own screens. `python3 tools/new-product/check_plugins.py` checks the catalog and the picker.

## When the API already exists (P105)

A product can be a new web app for a system whose Laravel API already runs (and keeps serving its old screens). The web app then reaches that API through an adapter in product code, `web/src/backend/index.ts`; `api/` and `phone/` stay as generated, unused, so Bootbox's later changes still apply. <!-- guide-paths: allow (a product's adapter) -->

```ts
import { defineBackend } from '@/app/backend'

export default defineBackend({
  contextHeaders: (ctx) => ({ 'X-Org-Key': ctx.organization ?? '' }), // in place of X-Organization / X-Location-Id
  login, confirm, resend, logout, profile, organizations, enter, menus, list, ping, // what differs from Bootbox's API
  check: (status, json) => null, // an ApiError for an answer that says it failed inside a 200
  forgotPasswordUrl: '/forgot-password', // recovery stays in the existing app
  capabilities: { serverDrafts: false, media: false, search: false, notifications: false, viewAs: false, accessRequests: false, securitySettings: false, createOrganizations: false },
})
```

Every part left out stays Bootbox's own (`kitBackend` in `web/src/app/backend/index.ts`; the shapes are in `types.ts`). The adapter turns the API's answers into the shapes the app uses: the list contract (P87), `ApiError` with field errors, the menu tree (`ApiMenu`), organizations (`MyOrg`). Shell parts whose capability is off are left out; with `serverDrafts` off, drafts stay in the browser. Module pages call the existing API's endpoints from their own `api.ts`.

Served from the existing app's own address under a path (so no CORS): leave `VITE_API_URL` unset (it defaults to `/api` on the same address). Keep the pages and the files under different paths, so no folder in the web root answers the pages' address itself: `VITE_ROUTER_BASE=/v2/ npm run build -- --base=/v2-static/` puts the files under `/v2-static/` and the pages under `/v2/`; the existing app returns the built `index.html` for every `/v2/…` address.

### The phone app on the existing API

The phone app has the same adapter, in `phone/ui/src/backend/index.ts`. Besides sign-in, the profile, organizations, notifications, push, the app's version and sync, it may serve the records of the product's modules when connected (`data`) and the files of media columns (`media`). Give only the parts that differ; the rest speak to Bootbox's API: <!-- guide-paths: allow (a product's adapter) -->

```ts
export default defineBackend({
  data: {
    list: async (module, query) => toListContract(await erp(`/${module.toLowerCase()}?page=${query?.params?.page ?? 1}`)), // the list contract (P87)
    view, save, remove, action, // (module, id, …): the same calls the phone's screens make
  },
  media: { put, url }, // a picked file kept on its server; a URL to show one
})
```

Phone and sync modes keep the phone's own copy whatever the backend; sync reaches the server through `syncPush` and `syncChanges`. The example product's `tools/examples/scenarios/phone/otherServer.ts` is a whole one, for a server with its own paths and page shape.

### Core screens on the existing API (P106)

Logs and Queue read through module clients (`logsClient()` in `web/src/app/lib/logs.ts`, `queueClient()` in `web/src/app/lib/queue.ts`). The adapter supplies the parts that differ:

```ts
defineBackend({
  modules: { Logs: { list, error, request, activity, timeline, streamPath: null, archivePath: null }, Queue: { runs, stats, run, retry } },
  capabilities: { approvals: false, platformStats: false }, // Home: no approvals card, no platform figures
})
```

Answers keep the kit's shapes; `uuid` carries the record's key in the API's own terms (an integer id as a string is fine). A screen the kit cannot map is replaced: `defineModule({ key: 'LegacyMenus', replaces: ['Menus'], routes })` drops the kit's Menus module and takes `menus`. Extra Logs tabs come from `logsTabs: [{ key, label, component, permission }]`.

## A worked example: Example Tasks

Tasks (nested), Projects and Tickets become `Custom/Work/*` modules; Approvals stays off; connected data mode (writes are never queued). Its phone app follows Bootbox's phone platform (lock, app log, Background health, alarms, drafts, the editor), built in Bootbox first.
