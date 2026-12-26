# End-to-end tests

The real web app (Vite dev server) against the real API (PHP's built-in server) on a freshly migrated and seeded SQLite
database. Nothing is mocked; the specs only read the database to check the books.

## Run

```bash
cd web
npm run test:e2e                      # every spec, one after the other
npm run test:e2e -- reports help      # some specs, by name
npm run test:e2e:halves               # every spec, in two halves at once (what the local CI runs)
E2E_HALF=2 npm run test:e2e           # one half
```

Needs PHP 8.3+ with pdo_sqlite, `composer install` in `api/`, `npm ci` in `web/` and Playwright's Chromium
(`npx playwright install chromium`). One after the other the specs take about four minutes, in two halves at once about two and a half.

What a run does (`playwright.config.ts`):

- `start-api.mjs` creates `tests/e2e/.run/main.sqlite`, `logs.sqlite` and a `storage` folder (git-ignored, recreated every run; your own
  `api/.env` databases are never touched), runs `php artisan db:migrate --fresh --seed` (the system data and the demo
  organization, `DEMO_SEED=true`) and serves the API on **8121**. All its settings are real environment variables from `env.ts`
  (`APP_ENV=local`, so the emailed sign-in code is 123456; `SMS_DRIVER=log`, so SMS are logged, never sent).
- Vite serves the web on **4191** with `VITE_API_URL` pointing at the API.
- `auth.setup.ts` signs Amina Juma (owner, authenticator code), Omari Mwinyi (admin, authenticator code) and Rehema
  Mrema (viewer at Arusha Branch, emailed code) in once through the sign-in pages and keeps their sessions. The owner turns quiet hours off, so notices go out at any
  hour of the run.
- The specs run with one worker: they share the database. Each one stands on its own: it makes what it needs and puts back
  what it changed, so it passes alone, in any order and in either half.

**The two halves** (`run-halves.mjs`). Each is a Playwright run of its own with `E2E_HALF=1` or `2`: its own ports, its own
databases, sign-ins and storage (`.run-1`, `.run-2`), results (`test-results/e2e-1`), report (`playwright-report/e2e-1`) and
Vite cache, so nothing is shared. `halves.ts` puts every spec file in exactly one half, by the seconds each took when last
measured; a new spec needs no entry. The output starts each line with its half, both halves run to their end, and the last
lines name the half and the tests that failed. Together they need about 3.5 GB of memory. With less than 5 GB available they
run one after the other and say so; `E2E_ONE_BY_ONE=1` asks for that.

**A user whose password or access changes** is made for that journey (`addUser` in `server.ts`), never one of the demo's three:
their kept sessions serve the other journeys.

Ports: free ones on this machine, chosen by `tests/ports.ts` (other projects run tests here too): each is reserved in
`~/.cache/test-ports` while the run lasts, and one in use moves up by 100. To choose them: `E2E_API_PORT=… E2E_WEB_PORT=… npm run test:e2e`. A failing step shows the locator and the call log;
add `--trace on` and open it with `npx playwright show-trace` for every step's DOM and network.

**In a product.** The specs come with Bootbox and test Bootbox's own modules, so they pass whatever the product chose:

- a test of an optional module skips itself when that module is switched off (`moduleOn` in `env.ts` reads the switch the
  API under test has, `api/.env` included);
- a test of the module the generators make runs only with `E2E_GENERATED_TASKS=1`, which `ci.yml` sets after making it. A
  Tasks module of the product's own is never taken for it.

A product's own spec that reads a file the API writes (its log, an upload) finds it in the run's own `RUN_DIR/storage`, not in
`api/storage`. One that opens a row clicks the record's name: the middle of a row may be a link to another record.

## What belongs here

A journey a user takes through the real app, or a rule that only shows with the web and the API together (an approval that
holds a change back, a page that needs a session). Not here: whether one control works, how many rows a list shows, what an
empty state says. A rule the API holds is an API test, a component's own behavior is a unit test (`tests/unit`): both are
faster and say more precisely what broke. A test takes no screenshot unless it reads it: a failed run keeps Playwright's trace.

## What it covers

| Spec | Journey |
| --- | --- |
| `core.spec.ts` | Every core screen opens for the owner with no error and no "Coming soon"; the viewer at the branch reaches only what is hers and is refused the user and access screens. |
| `api-keys.spec.ts` | The avatar menu opens API keys; a new key is shown once, with Copy; another program calls the API with it (`GET /api-keys/me`); a route not opened to keys refuses it; once revoked it is refused. |
| `brand-color.spec.ts` | The owner picks a custom color in Settings › Brand color: a bright yellow is adjusted for readability (before → after), the app follows at once, the database holds the color with the tokens the API derived, the next load (boot curtain included) paints those; then a preset puts it back. |
| `record-dialog.spec.ts` | A related link opens the record's details page in a record dialog: dialogs stack with a trail, Esc closes the top one, a reload keeps them (`?open=`), Open full page goes to the page. Editing in the dialog saves; closing a changed form keeps a draft, and staged permission changes ask first. A module with no details page keeps the side sheet; a module adds a tab to another module's page. |
| `create-from-picker.spec.ts` | The owner adds a warehouse whose zone isn't there yet: the Parent picker's + Create "Southern Highlands" opens New location on top with the name filled, no Open full page and the link still the warehouse's, and no create row in its own picker; saved, the zone is the warehouse's Parent, the warehouse keeps what was typed, and the Locations list behind shows the zone without a Refresh. |
| `reports.spec.ts` | The owner uploads a picture, a PDF and a CSV on Media, then opens the Files report: it lists the three with the right totals, and narrowed to PDFs it lists the PDF with its own; then group by kind, the chart builder, a saved default view that reopens, and a CSV export made in the background. |
| `help.spec.ts` | The owner opens Help and guides from the sidebar's foot, searches for a task, opens its article, sees its picture (fetched with the session) and follows a related guide; How do I… on Users opens that screen's guide. On a phone in the dark, an article shows its picture and doesn't scroll sideways; the viewer reads the guide too. |
| `two-step-required.spec.ts` | Kilima Retail asks every user to use an authenticator app: the viewer, who has none, meets the setup step outside the shell before any page (the page she asked for waits, the server refuses the organization's data), sets the app up with its key, saves her recovery codes and lands on that page, where stopping the app is not offered; her app gone while she works, the next request brings the step back. |
| `lists-never-cut-text.spec.ts` | The owner reads Permissions (searched for its longest group, one long word), Users, Locations, Roles and the example Tasks (with `E2E_GENERATED_TASKS=1`, after adding a task with a long name) at 1200px and 390px: nothing in a list card ends in "…" or is clamped, no text runs out of its box, every header cell starts where its column's cells start, nothing scrolls sideways; at 1200px the group's column takes the spare width and shows it on one line, at 390px it is whole on the meta line or in "+N more". |
| `invitation.spec.ts` | A user invited by phone opens the link, sets a password and signs in with their phone number. |
| `new-password.spec.ts` | The owner sends an admin a reset: his account waits for a new password; he opens the emailed link signed out, a password that breaks a rule is refused on the screen, a good one is set and signs him in; the link then says it was used. |
| `generated-module.spec.ts` | The local CI's `e2e` job makes a Tasks module with `bootbox:module` and `make:module` first: it shows in the sidebar, lists, creates through its form (with a draft), opens its details page and deletes. Skipped unless `E2E_GENERATED_TASKS=1` says so. |

Each journey fails on any console error or warning, and on any uncaught page error, in either user's browser.
