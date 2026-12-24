# 1 · Getting started

## What you need

PHP 8.4 (with `pdo_sqlite`, `intl`, `gd`, `zip`), Composer, Node 22.12 or newer (Vite 8 and Vitest 5 need it). MySQL for production; SQLite is enough locally and for every test. Chromium for the end-to-end tests (`npx playwright install chromium`).

## Run the API

```
cd api
composer install
cp .env.example .env && php artisan key:generate
```

`.env.example` points at MySQL (`bootbox_main` and `bootbox_logs`). For SQLite locally set:

```
DB_DRIVER=sqlite
DB_CONNECTION=sqlite
DB_DATABASE=database/main_database.sqlite
LOGS_DB_CONNECTION=sqlite
LOGS_DB_DATABASE=database/logs_database.sqlite
```

and create the two files (`touch database/main_database.sqlite database/logs_database.sqlite`). Then:

```
php artisan db:migrate --fresh     # both databases (main and logs), every module's migrations
php artisan db:seed                # the platform seed; locally also the demo organization
php artisan serve                  # http://127.0.0.1:8000
```

## Run the web app

```
cd web
npm ci
echo "VITE_API_URL=http://127.0.0.1:8000/api" > .env.local
npm run dev                        # http://localhost:5173
```

## Or all of it at once

```
./start.sh                         # from the root
```

`start.sh` runs every part the folder has, each pointed at the others:

- **the API**: the server (also on the machine's network address, so a phone on the same network reaches it), its queue
  worker (all four queues), the scheduler, the logs (`php artisan pail`) and Mailpit for the mail;
- **the web app**, with `VITE_API_URL` set to the local API (no `.env.local` needed);
- **the phone app's screens** in a browser at http://localhost:5174, against the local API (without one, its server:
  `BOOTBOX_API_URL` in `phone/.env`; or `PHONE_API_URL=…` for another). When its data is on the phone
  (`APP_DATA_MODE=phone` or `sync`), the phone's own Laravel answers `/api/local` beside it.

Ctrl+C stops all of it; a run closed some other way is cleaned up the next time (it frees its ports first).
`PARTS=api,web ./start.sh` runs only those parts. Ports come from `.devhost.env` (`DEVHOST_BACKEND_PORT`,
`DEVHOST_VITE_PORT`, `DEVHOST_PHONE_PORT`, `DEVHOST_MAILPIT_*`) when there is one, otherwise 8000, 5173, 5174, 8025 and
1025. Locally the API lets any `localhost` origin call it (`CORS_ALLOWED_ORIGINS_PATTERN`, set by `start.sh` only).
Every product made from Bootbox has it, whichever parts it has (P136): it finds them itself.

## Sign in to the demo

| Who | Sign in with | Password | Second step |
| --- | --- | --- | --- |
| Amina Juma, Owner (top of the tree) | `amina.juma@kilimaretail.example` or `amina.j` | `password` | authenticator (secret in `UsersFactory::TWO_FACTOR_SECRET`) |
| Omari Mwinyi, Admin | `omari.m` | `password` | authenticator |
| Rehema Mrema, Viewer at Arusha Branch | `rehema.m` | `password` | emailed code; locally always `123456` |

The organization is **Kilima Retail** (`/kilima-retail`), with one branch, **Arusha Branch**.

## Check everything

Each part runs every task through its own runner: `composer run` in `api/`, `npm run` in `web/` and in `phone/`. Its
README opens with a **Commands** table that names them all, and a test in each part fails when the table and the
runner differ.

```
cd api && composer run check       # code style and every test
cd ../web && npm run check         # types, lint, unit tests, then the visual tests
cd ../web && npm run test:e2e      # starts its own API on a fresh SQLite database
cd ../phone && npm run check       # the phone's Laravel, the interface's types and unit tests, its build
```
