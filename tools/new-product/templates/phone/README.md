# {{name}}

{{name}} is a phone app (NativePHP + Vue) built on **Bootbox**, the platform's code (commit `{{commit}}`, kit
{{kit_version}}), in its phone-only shape (P136): only the phone app, at the repository root, for a server that is not
a Bootbox API: `{{api_url}}`. Bootbox gives it the phone's frame: the start, sign-in, home, notifications, settings,
updates, the app lock and its data modes (here `{{data_mode}}`).

{{commands}}

| Path | What |
| --- | --- |
| `app/ routes/ config/` | The phone's own Laravel: serves the interface (`routes/web.php`) and the phone's own work (`/api/local/*`). |
| `ui/src/backend/index.ts` | **The adapter** to {{name}}'s server (P117): what the server answers instead of a Bootbox API, and what it does not offer (capabilities turned off). |
| `ui/src/modules/<name>/` | {{name}}'s screens, written by hand against its server. |
| `ui/src/app/` `src/components/` | Bootbox's phone shell and components, the API client and the native bridge (`src/app/lib/`) included: taken from Bootbox, not edited here. |
| `packages/` | Native plugins. |
| `brand/` | The mark and the start; `npm run brand` draws the icon, the splash and the start animation. |
| `docs/bootbox/` | The platform guide for the phone app. |
| `product.json`, `kit.json` | What was chosen when {{name}} was made, and the Bootbox commit and kit version it follows. |

## Start

```
npm run setup
./start.sh                                           # the interface in a browser at http://localhost:5174 (a phone-sized window), against {{api_url}}
```

On a phone: `php artisan native:install`, then `php artisan native:run`.

## Check

```
npm run check
npm run test:shell                                   # the app starts to its first screen, with no server
```

(`test:e2e` and `test:emulator` are Bootbox's own runs against a Bootbox API: a phone-only product has neither.)

## Release

`npm run release` builds a signed APK and publishes it through the update feed (`APP_UPDATE_FEED`, a static page:
see `.env.example`).

## Taking Bootbox's later changes

With Bootbox checked out beside {{name}}:

```
python3 ../bootbox/tools/new-product/new_product.py --take product.json | git apply
```

`--take` writes the patch of Bootbox's phone app since `bootbox_commit` (in `kit.json`), at
{{name}}'s own paths and in its words. Lock files, pictures, the start's animations and the platform pages are left to
you (`docs/bootbox/` by hand, `composer install` and `npm install` after a dependency changes). `git apply --reject`
applies what it can and leaves `*.rej` files for the rest.

Then run every check, set `bootbox_commit` in `kit.json` to Bootbox's new commit, and commit it as one change.
