# 11 · Deploying to a server

One Linux server runs everything: nginx, PHP 8.4-FPM, MySQL or MariaDB, a queue worker under supervisor and Laravel's scheduler. Laravel serves both the API (`/api`) and the web build (every other path returns `public/index.html`). The layout is the aaPanel one: a site root `SITE_DIR` (for example `/www/wwwroot/app.example.com`), the API unzipped into `SITE_DIR/system`, and nginx's root `SITE_DIR/system/public`. Deploys run `composer run deploy` in `api/` from your machine (`api/scripts/deploy.sh`); the server's own files are in `api/deploy/`. Everything for the deploy lives in the API's folder, so an API taken alone deploys the same way, headless.

The main database connection reads what is committed (`isolation_level` READ COMMITTED, set in `api/app/Platform/config.php`), so a save that waited its turn for a locked record adds up today's figures, not the ones from before its turn. It needs nothing on a server with MySQL 8 or MariaDB as installed (row-based or mixed binary logging); a server set to statement-based binary logging refuses writes under it.

## Before the first deploy (on your machine)

1. **The domain**: an A record (or Cloudflare proxy) pointing at the server, with a certificate.
2. **SSH**: `ssh user@server` works with a key.
3. **Deploy settings**: in `api/`, `cp .env.deploy.example .env.deploy` and fill it in (server, `SITE_DIR`, supervisor, queue name, `DB_BACKUP`). It is git-ignored. A second server: `.env.deploy.staging`, used with `DEPLOY_TARGET=staging composer run deploy`.
4. **Rehearse**: `composer run deploy -- --build-only` builds `api/build.zip` without uploading; `unzip -l build.zip` shows what would ship (committed files only: never a `.env`, logs or uploads). <!-- guide-paths: allow (the build writes it) -->

## One-time server setup

With aaPanel: make the site (PHP 8.4, running directory `/system/public`), two databases (`<slug>_main` and `<slug>_logs`) with one user that has rights on both, and the certificate. Then the queue worker (Supervisor Manager, from `deploy/supervisor.conf`) and the scheduler (Cron, from `deploy/crontab`). Install `deploy/backup.sh` as `/usr/local/bin/<slug>-backup` (its header says how); `DB_BACKUP` runs it before every migration. `deploy/nginx.conf` is the same thing for a server without a panel. With aaPanel, also add `fastcgi_intercept_errors off;` to the site's own config (its nginx turns it on for every site, and with the panel's `error_page 404` an API 404 comes back as "The GET method is not supported…" instead of the API's own message).

**The first deploy** uploads the code and installs its packages, then stops because `SITE_DIR/system/.env` does not exist yet:

```
composer run deploy
```

Then on the server:

```
cd SITE_DIR/system
cp /path/to/api/deploy/env.production.example .env     # fill in every empty value
php artisan key:generate
php artisan db:migrate --seed          # the system data only (roles, permissions, menus, settings); never the demo
php artisan bootbox:developer-password # the developer account's own password (it asks for it)
php artisan storage:link
chown -R www:www .                      # WEB_USER
```

Deploy once more (`composer run deploy`) so the queue starts and the site comes up.

**Give PHP's opcache enough room.** It keeps the compiled code in memory, for all sites that share one PHP-FPM together. PHP's defaults (128 MB, 10,000 files) are too small for a server with several sites: the API with its packages has over 12,000 files. When the cache is full, every request compiles part of the app again. On one such server a list took 0.56 s, and 0.17 s after this change in `php.ini`:

```
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=30000
```

Restart PHP-FPM afterwards; it affects every site on that PHP version. When the cache is full, the developer's Scheduled tasks page says so and gives the lines to use (`php_cache` in `GET /api/scheduled-tasks/health`). It asks the PHP that answers the site: `php` on the command line has a cache of its own.

**Never run `php artisan db:migrate --fresh` on a server.** It wipes every table without asking. The deploy never does.

## Every deploy after that

```
git switch main && git pull
cd api && composer run deploy        # everything; -- --ui only the web, -- --backend only the API
```

The script:

- ships only a clean `main` that matches `origin/main`, as `git archive` of that commit, so nothing uncommitted can leak;
- builds the web with `VITE_API_URL=/api` (the same origin as the API);
- keeps every upload in `SITE_DIR/backups` (the newest 15) and writes the commit to `SITE_DIR/VERSION`;
- for the API: shows "Service unavailable" (`artisan down`), stops the queue worker, runs `DB_BACKUP`, unzips, removes the code files the build no longer has (in `app`, `bootstrap` but its cache, `config`, `database`, `lang`, `resources`, `routes`, `tests` and `packages`; so a deleted, renamed or moved module never lingers; `.env`, `storage`, `vendor` and `public` are left), runs `composer install --no-dev`, `db:migrate --seed` (new migrations and the system data; running it twice changes nothing), clears the caches, checks that the app reaches its database, restarts the queue and brings the site back up;
- leaves older web files in place for 14 days, so a tab still open on the previous build keeps working.

A module added since the last deploy needs nothing more: the deploy's seed creates its permissions and gives every main role what the module's `role_defaults` give it, organizations' own copies of a role included, without undoing their edits ([Creating a module](new-module.md#who-gets-it-by-default)). Seeding only the module's own seeder (`db:seed --class=...`) does not: run the whole seed, as the deploy does.

## The first start

1. **The developer account: its address and its password.** It holds every permission, so a server never keeps the password in Bootbox's seed file, which anyone who has Bootbox knows: the seed gives it a random one, and replaces the published one on a server seeded before. Set `DEVELOPER_EMAIL` in the server's `.env` (every deploy's seed gives the account that address: system error alerts and any emailed sign-in code for it go there), and set its password with `php artisan bootbox:developer-password`, which asks for it. **A deploy keeps the site down until both are done** (`php artisan bootbox:developer-password --check` says what is missing); then run `php artisan up`. A server deployed some other way (a hosting panel's own steps) gets the random password all the same, but nothing stops it: run `php artisan bootbox:developer-password` by hand after its first seed, and add `php artisan bootbox:developer-password --check` before its `artisan up` if its steps allow. A developer's own machine (`APP_ENV=local` or `e2e`, served from `localhost`, `127.0.0.1` or a `.test`, `.localhost` or `.local` address) and the tests keep the seeded account.
2. **The first organization and its owner**, as the product's guide says.
3. **Phone releases.** `npm run release` in `phone/` copies each signed APK to the same server (`SERVER` and `SITE_DIR` in the phone app's own `.env.release`; copy `.env.release.example`) and publishes it with `php artisan phone:publish`; chapter 10 covers the signing key (keep a copy of it somewhere safe: every update must be signed with the same one).
4. **Backups.** Install `api/deploy/backup.sh` as described in its header (set its `SITE`, so it also copies the log archives) and copy its folder off the server regularly: a backup on the same disk does not survive the disk.

## Old logs are archived, never deleted (P156, P158)

Every night `logs:archive` (01:30, in Scheduled tasks) moves old entries to one compressed file per log and month. A month moves once all of it is over 90 days old.

| Entries | Where they end up |
| --- | --- |
| Changes to records, access changes, view-as sessions | They stay in the database for good, so every record's history is whole |
| Requests, sign-ins, errors, technical lines (`AppLog`) | `log-archives/<year>/<log>-<month>.jsonl.gz`: a JSON object per line, every column |
| Finished background jobs (Queue's history) and scheduled task runs | The same, as the logs `jobs` and `scheduled`. Waiting and running jobs stay. A failed job that was archived can be retried again once its month is loaded back |

- **Where the files are kept:** on the server, in `storage/app/private/log-archives`, or on the disk named in `LOG_ARCHIVE_DISK` (`s3` with the `AWS_` keys, or any private disk). A public disk is refused, because the files hold IP addresses and devices. Changing the disk affects new files only; each file remembers its own.
- **Nothing is lost on a failure.** An entry leaves the database only after it was read back from its file. A month that fails stays in the database, shows as a failed run in Scheduled tasks, and is tried again the next night.
- **Back the files up.** They are no longer in the database dumps. `api/deploy/backup.sh` copies them when its `SITE` is set; with cloud storage, use that storage's own backups.
- **To read a month:** download it from **Logs › Archives** (the developer account only), or load it back on the server for 30 days, so the Logs pages and reports show it again:

```bash
php artisan logs:restore 2026-08                  # every log of that month
php artisan logs:restore 2026-08 --log=requests   # or one: requests, sign_ins, errors, app, jobs, scheduled
```

The Logs, Queue and Scheduled tasks pages, and the reports on sign-ins and user activity, cover only what is in the database.

## When something goes wrong

- **Logs**: `storage/logs/laravel-*.log` and `storage/logs/queue.log`; the app's own Logs and Queue pages work too. An entry that is no longer on the Logs page may be archived (below).
- **Every page is slow**, also with little data: PHP's opcache may be full: the Scheduled tasks page then says so ("Give PHP's opcache enough room", above).
- **The site shows "Service unavailable"** after a failed deploy: run `php artisan up` in `SITE_DIR/system`.
- **Roll back**: push a revert to main and deploy, or unzip an earlier upload from `SITE_DIR/backups` into `SITE_DIR/system` and run `php artisan optimize:clear && php artisan up`. A migration that already ran stays: restore the dump `DB_BACKUP` made, or write a migration that undoes it, never `--fresh`.
