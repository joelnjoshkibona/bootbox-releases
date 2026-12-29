# Bootbox phone app

The phone app is its own app (P93): NativePHP 4 (`nativephp/mobile`, Laravel 13) for what only a phone does, and its own interface in `ui` (Vue 3.5, strict TypeScript). It shares no code with the web app: its API client and native bridge are its own (`ui/src/app/lib/`), and so is its notifications client (in its notifications module).

## Commands

Every task runs through `npm run` in `phone/`; the files behind them sit in `scripts/`, and the interface's own tasks
are passed on into `ui/` (which holds its packages).

| Command | What it does |
| --- | --- |
| `npm run setup` | Composer's packages, `.env` and its key, and the interface's packages |
| `npm run dev` | The interface in a browser at http://localhost:5174 (use a phone-sized window; `VITE_API_URL` names the API) |
| `npm run check` | The phone's Laravel tests, the interface's types and unit tests, and its build: what to run before a pull request |
| `npm run test` | The phone's Laravel tests |
| `npm run typecheck` | The interface's types (vue-tsc, strict) |
| `npm run test:unit` | The interface's unit tests (vitest) |
| `npm run test:shell` | The app starting with no server, in a phone-sized browser |
| `npm run test:e2e` | The interface in a phone-sized browser against the real API, in each data mode (`E2E_DATA_MODE`) |
| `npm run test:emulator` | The real app on an Android emulator, against the real API |
| `npm run make:module -- tasks --label Task` | A module's screens and its rules on the phone (`app/Local/Modules/`) |
| `npm run build` | The interface built into `public/spa` with this `.env`'s API, version and data mode |
| `npm run release` | A signed APK (or `-- --bundle "What changed"`: a bundle update), published |
| `npm run brand` | Draw the icon, the splash, the start's animation and the default accent's tokens from `brand/` (`brand/README.md`) |
| `npm run ci` | This part's CI on this machine (`ci.yml`), in a fresh worktree of the last commit with fresh installs; `-- --list` names the jobs. Never on a hosted service |
| `npm run trace -- 1.2.0-7 "<the error>"` | Turns an error's places in the app log into files and lines, with the release's source maps (on the machine that made it) |
| `npm run emulator -- <mode> <api>` | A debug APK for one data mode, installed on the emulator |

## Layout

```
phone/
  app/ routes/ config/            the phone's own Laravel: serves the interface (routes/web.php) and the phone's work
  app/Local/                      P102, P104: the phone's store (LocalStore), the sync queue (SyncQueue), backups, and
                                  Modules/{Key}.php (a module's own rules or table on the phone); routes/api.php: /api/local/*
  packages/                       native plugins: push (FCM), the shared updater (`nativephp-mobile-updater`: in-app updates, from GitHub), share-file, and devserver
                                  (P104: the read-only database viewer, DEBUG BUILDS ONLY; see docs/guide/10-phone-app.md)
  scripts/                        build-web.sh (builds the interface into public/spa), release.sh, make-module.mjs (a module
                                  that works in every data mode), emulator-build.sh, and what release.sh calls
  ui/
    src/app/                      start-up, modules.ts (defineModule + the loader), router/, i18n/, stores/, lib/
                                  (session, navigation, Back, connection, push, updates), layout/ (PhoneShell),
                                  data/ (P102: the one data layer), sync/ (the sync run, the sync line, the first sync), styles/
    src/components/               the phone kit (ui/: Btn, Header, Sheet, Seg, Row, …) and the pieces it keeps
    src/modules/<name>/           module.ts · routes.ts · screens/ · sheets/ · locales/ — only the modules the phone shows:
                                  auth, home, approvals, notifications, users, profile, settings, updates, sync,
                                  trail (location recording and its map, P73/P77: off unless the app switches it on)
    tests/unit/                   conventions (its own app; modules declare themselves) and language rules
    tests/e2e/                    the interface in a phone-sized browser, in each data mode (E2E_DATA_MODE)
```

## First run

```
npm run setup
VITE_API_URL=http://127.0.0.1:8000/api npm run dev
```

On a phone: `php artisan native:install` then `php artisan native:run` (NativePHP); `npm run release` builds a signed APK, and refuses to while `APP_DEBUG=true` (a debug build carries the database viewer). It publishes to the server in the phone app's `.env.release` (copy `.env.release.example`), or `.env.release.<target>` with `DEPLOY_TARGET=<target>`, and builds with `APP_ENV=production`.

Bundle updates (P138): `npm run release -- --bundle "What changed"` ships only the app's own files (screens and PHP) to
phones on the APK last released, recorded in `release-shell.json` by every APK release (commit it); it is refused when the
native side changed since (`scripts/shell-fingerprint.sh --list`), and published on the download page (`latest.json`
`bundle`, a GitHub Release `v<version>-bundle<n>`) or on the server (`php artisan phone:publish-bundle`). Phones offer
it on the Updates page: the user taps Download, then Restart to finish. `--bundle-rollback` sends them back to the APK's own files. To try it on
an emulator: a debug build with a real version (not `DEBUG`) applies bundles; a reinstall with the same version code keeps
the old files (clear the app's data). NativePHP core is pinned to 4.6.x: from 4.9 core applies a bundle only with its
own Bifrost-only OTA plugin (see the guide, "Bundle updates").

## The emulator tests

```
npm run test:emulator                        # connected: the real app on an Android emulator, against the real API
E2E_DATA_MODE=sync npm run test:emulator     # the phone's store and queue against the API (needs a Tasks module on both sides)
E2E_DATA_MODE=phone npm run test:emulator    # on the phone, no server: backup and restore (needs the Tasks phone module)
```

The end-to-end tests run **on an emulator, in the app** (start one first: `emulator -avd <name>`; `adb devices` lists
it, `ANDROID_SERIAL` picks one). For each run `scripts/emulator-build.sh` builds a debug APK for the data mode, pointed
at the test API through `adb reverse`, and installs it fresh (your `.env` is put back afterwards); the specs then drive
the app's WebView (`tests/e2e/phone-test.ts`: its data is cleared before each test, a cold start really closes the app,
and a failure keeps the phone's screen). `E2E_SKIP_BUILD=1` reuses the app already installed for the same mode.
`npm run test:e2e` runs the same specs in a phone-sized browser: quicker while you work, never the check.
Bootbox runs the connected specs on the emulator once a day, with its example modules' (`tools/examples/check.sh --screens`).

**In groups.** `npm run test:emulator:groups` runs every data mode; after `--` it takes what to run:

| | |
| --- | --- |
| `sign-in users` | only these groups (`--list` names them) |
| `--changed` | only the groups the branch's committed changes touch; a shared file runs them all |
| `--failed` | only the spec files that failed the last time they ran |

`tests/e2e/emulator-groups.yml` says which specs and which files belong to each group: give a new module's spec and folder
a line there. A file under `phone/` that no group names runs every group. A failure does not end the run: the other groups
and data modes still run, and the summary names each. In Bootbox, `bash tools/examples/check.sh --phone` takes the same words
and installs the example modules first (the groups `modules`, `on-the-phone` and `sync` need them).

**Under WSL** NativePHP refuses to build for Android (it reads `/proc/version`). `NATIVE_ARTISAN` names the command
that runs its build steps instead of `php artisan`, in `emulator-build.sh` (so the emulator tests) and `release.sh`:
a wrapper that runs `php artisan "$@"` with `/proc/version` hidden in a private mount namespace (`unshare --user
--map-root-user --mount`, bind-mounting a copy without "Microsoft" or "WSL" over it), for example
`NATIVE_ARTISAN=nphp npm run test:emulator`. Nothing in `vendor/` changes. The tests take free ports on this machine
(`tests/ports.ts`; the phone's API is the test API's port + 10); `E2E_API_PORT` and the others choose them.

The local packages (`packages/*`) are copied into `vendor/`, never linked: the APK carries no symlink. After changing
one, `composer update <its name>`.

To run the interface in `phone` or `sync` mode in a browser, serve the phone's Laravel too and send `/api/local` to it:

```
APP_DATA_MODE=sync php artisan serve --port 8001
VITE_DATA_MODE=sync E2E_LOCAL_URL=http://127.0.0.1:8001 VITE_API_URL=http://127.0.0.1:8000/api npm run dev
```

## Add a screen for a module

`npm run make:module -- tasks --label Task` writes `src/modules/tasks/` (`module.ts` with its menu link, `routes.ts`, a list screen and a form sheet, English and Swahili) and `app/Local/Modules/Tasks.php`. Screens read and write through `@/app/data` (`data.list('Tasks', …)`), not the API directly, so they work in every data mode. The router and the drawer find the module by themselves.

## Data modes (P102)

`APP_DATA_MODE` in `.env`: **connected** (the API is the truth), **phone** (the phone's own Laravel and SQLite; no server, no sign-in; backups to a file) or **sync** (a working copy plus a queue sent when the signal returns). `scripts/build-web.sh` bakes it into the interface. How each works: `docs/guide/10-phone-app.md`.
