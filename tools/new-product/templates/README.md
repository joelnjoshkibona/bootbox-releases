# {{name}}

{{name}} is built on **Bootbox**, the platform's code (commit `{{commit}}`, kit {{kit_version}}). Bootbox gives it the platform core: sign-in, organizations, users, roles, locations, settings, menus, media, notifications, approvals, logs, the queue, reports and the phone app's frame. {{name}}'s own modules sit under `api/app/Modules/Custom/` and `web/src/modules/`.

| Path | What |
| --- | --- |
[[api]]| `api/` | Laravel API. Product modules: `app/Modules/Custom/<Group>/<Module>/`. |
[[web]]| `web/` | Vue web app. Product modules: `src/modules/<name>/`. |
[[phone]]| `phone/` | The phone app (NativePHP); data mode `{{data_mode}}`. Product modules: `ui/src/modules/<name>/`. |
| `docs/bootbox/` | **The platform guide**: how Bootbox works, how to add a module (`docs/bootbox/guide/new-module.md`), translations, access, tests, the phone app. |
| `product.json`, `kit.json` | What was chosen when {{name}} was made, and the Bootbox commit and kit version it follows. |

## Start

```
[[api]]cd api && composer install && cp .env.example .env && php artisan key:generate
[[api]]php artisan db:migrate --fresh && php artisan db:seed && php artisan test
[[web]]cd ../web && npm ci
[[phone]]cd ../phone && npm run setup
```

Then `./start.sh` from the root runs it on this machine, each part pointed at the others (Ctrl+C stops all of it;
`PARTS=api,web ./start.sh` runs only those):

[[api]]- the api, with its queue worker, scheduler, logs and Mailpit;
[[web]]- the web app;
[[phone]]- the phone's screens in a browser (on a phone: `php artisan native:run` in `phone/`).

## Add a module

```
[[api]]cd api && php artisan bootbox:module Tasks --group=Work --label=Task
[[web]]cd ../web && npm run make:module -- tasks --label Task
[[phone]]cd ../phone && npm run make:module -- tasks --label Task        # if the phone shows it
```
