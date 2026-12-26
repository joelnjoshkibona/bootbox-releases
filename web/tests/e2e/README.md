# End-to-end tests

The real web app (Vite dev server) against the real API (PHP's built-in server) on a freshly migrated and seeded SQLite
database. Nothing is mocked; the specs only read the database to check the books.

## Run

```bash
cd web && npm run test:e2e
```

Needs PHP 8.3+ with pdo_sqlite, `composer install` in `api/`, `npm ci` in `web/` and Playwright's Chromium
(`npx playwright install chromium`). One run takes about a minute.

What a run does (`playwright.config.ts`):

- `start-api.mjs` creates `tests/e2e/.run/main.sqlite` and `logs.sqlite` (git-ignored, recreated every run; your own
  `api/.env` databases are never touched), runs `php artisan db:migrate --fresh --seed` (the system data and the demo
  organization, `DEMO_SEED=true`) and serves the API on **8121**. All its settings are real environment variables from `env.ts`
  (`APP_ENV=local`, so the emailed sign-in code is 123456; `SMS_DRIVER=log`, so SMS are logged, never sent).
- Vite serves the web on **4191** with `VITE_API_URL` pointing at the API.
- `auth.setup.ts` signs Amina Juma (owner, authenticator code) and Rehema Mrema (viewer at Arusha Branch, emailed code)
  in once through the sign-in pages and keeps both sessions. The owner turns quiet hours off, so notices go out at any
  hour of the run.
- The specs run in file order with one worker: they share the database.

Ports: free ones on this machine, chosen by `tests/ports.ts` (other projects run tests here too): each is reserved in
`~/.cache/test-ports` while the run lasts, and one in use moves up by 100. To choose them: `E2E_API_PORT=… E2E_WEB_PORT=… npm run test:e2e`. A failing step shows the locator and the call log;
add `--trace on` and open it with `npx playwright show-trace` for every step's DOM and network.

## What it covers

| Spec | Journey |
| --- | --- |
| `core.spec.ts` | Every core screen opens for the owner with no error and no "Coming soon"; the viewer at the branch reaches only what is hers and is refused the user and access screens. |
| `api-keys.spec.ts` | The avatar menu opens API keys; a new key is shown once, with Copy; another program calls the API with it (`GET /api-keys/me`); a route not opened to keys refuses it; once revoked it is refused. |
| `brand-color.spec.ts` | The owner picks a custom color in Settings › Brand color: a bright yellow is adjusted for readability (before → after), the app follows at once, the database holds the color with the tokens the API derived, the next load (boot curtain included) paints those; then a preset puts it back. Screenshots at 1280 light and 390 dark. |
| `record-dialog.spec.ts` | A related link opens the record's details page in a record dialog: dialogs stack with a trail, Esc closes the top one, a reload keeps them (`?open=`), Open full page goes to the page. Editing in the dialog saves; closing a changed form keeps a draft, and staged permission changes ask first. A module with no details page keeps the side sheet; a module adds a tab to another module's page. |
| `create-from-picker.spec.ts` | The owner adds a warehouse whose zone isn't there yet: the Parent picker's + Create "Southern Highlands" opens New location on top with the name filled, no Open full page and the link still the warehouse's, and no create row in its own picker; saved, the zone is the warehouse's Parent, the warehouse keeps what was typed, and the Locations list behind shows the zone without a Refresh. |
| `reports.spec.ts` | The owner uploads a picture, a PDF and a CSV on Media, then opens the Files report: its quick tabs with counts, the aggregate strip, Columns (hide, pin), a quick tab that filters; then group by kind, the chart builder, a saved default view that reopens, and a CSV export made in the background. |
| `help.spec.ts` | The owner opens Help and guides from the sidebar's foot: every article the API serves, by module, a search that needs every word (kept in the address), an article with its marked pictures and legend, See also, Back; How do I… in the top bar lists the screen's guides. On a phone in the dark, the phone pictures and no sideways scroll; the viewer reads the guide too. |
| `two-step-required.spec.ts` | Kilima Retail asks every user to use an authenticator app: the viewer, who has none, meets the setup step outside the shell before any page (the page she asked for waits, the server refuses the organization's data), sets the app up with its key, saves her recovery codes and lands on that page, where stopping the app is not offered; her app gone while she works, the next request brings the step back. |
| `lists-never-cut-text.spec.ts` | The owner reads Permissions (searched for its longest group, one long word), Users, Locations, Roles and the example Tasks (when generated, after adding a task with a long name) at 1200px and 390px: nothing in a list card ends in "…" or is clamped, no text runs out of its box, every header cell starts where its column's cells start, nothing scrolls sideways; at 1200px the group's column takes the spare width and shows it on one line, at 390px it is whole on the meta line or in "+N more". |
| `invitation.spec.ts` | A user invited by phone opens the link, sets a password and signs in with their phone number. |
| `new-password.spec.ts` | The owner sends the demo admin a reset: his account waits for a new password; he opens the emailed link signed out, a password that breaks a rule is refused on the screen, a good one is set and signs him in; the link then says it was used. |
| `generated-module.spec.ts` | The local CI's `e2e` job makes a Tasks module with `bootbox:module` and `make:module` first: it shows in the sidebar, lists, creates through its form (with a draft), opens its details page and deletes. Skipped when no Tasks module was generated. |

Each journey fails on any console error or warning, and on any uncaught page error, in either user's browser.
