# {{name}}

{{name}} is a server (Laravel) built on **Bootbox**, the platform's code (commit `{{commit}}`, kit
{{kit_version}}), with only its api (P136): at the repository root and headless (no web app is served:
`APP_HEADLESS=true`). Bootbox gives it the platform core: sign-in, organizations, users, roles, locations, settings,
menus, media, notifications, approvals, logs, the queue, reports and phone releases.

{{commands}}

| Path | What |
| --- | --- |
| `app/Modules/Custom/<Group>/<Module>/` | {{name}}'s modules. |
| `app/Modules/Kernel/`, `app/Modules/Core/`, `app/Platform/` | Bootbox's platform: taken from Bootbox, not edited here. |
| `resources/help/` | The user guide the api serves (`GET /api/help`). |
| `scripts/deploy.sh`, `deploy/` | Deploying the api (`composer run deploy`, settings in `.env.deploy`). |
| `docs/bootbox/` | **The platform guide**: how Bootbox works, how to add a module, access, tests. |
| `product.json`, `kit.json` | What was chosen when {{name}} was made, and the Bootbox commit and kit version it follows. |

## Start

```
composer install && cp .env.example .env && php artisan key:generate
php artisan db:migrate --fresh && php artisan db:seed && composer run check
./start.sh        # the api with its queue worker, scheduler, logs and Mailpit (Ctrl+C stops all)
```

## Add a module

```
composer run make:module -- Tasks --group=Work --label=Task
```

The clients that use it (another team's web or phone app) call its endpoints under `/api`.

## Taking Bootbox's later changes

With Bootbox checked out beside {{name}}:

```
python3 ../bootbox/tools/new-product/new_product.py --take product.json | git apply
```

`--take` writes the patch of Bootbox's api since `bootbox_commit` (in `kit.json`), at {{name}}'s own paths and in its
words. Lock files and the platform pages are left to you (`composer install` after a dependency changes).
`git apply --reject` applies what it can and leaves `*.rej` files for the rest. Then run every check, set
`bootbox_commit` in `kit.json` to Bootbox's new commit, and commit it as one change.
