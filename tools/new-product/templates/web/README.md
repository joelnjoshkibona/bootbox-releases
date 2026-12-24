# {{name}}

{{name}} is a web app (Vue) built on **Bootbox**, the platform's code (commit `{{commit}}`, kit {{kit_version}}),
with only its web app (P136): at the repository root, for a server that is not a Bootbox API: `{{api_url}}`. Bootbox
gives it the web shell: sign-in, the organization frame, the sidebar, home, settings and the components.

{{commands}}

| Path | What |
| --- | --- |
| `src/backend/index.ts` | **The adapter** to {{name}}'s server (P105): what the server answers instead of a Bootbox API, its menus, and what it does not offer (capabilities turned off). |
| `src/modules/<name>/` | {{name}}'s screens, written by hand against its server. |
| `src/app/` `src/components/` | Bootbox's web shell and components, the API client (`src/app/lib/api.ts`) included: taken from Bootbox, not edited here. |
| `brand/` | The mark and the optional loaders; `npm run brand` draws the favicon, the boot curtain and the default accent. |
| `docs/bootbox/` | The platform guide. |
| `product.json`, `kit.json` | What was chosen when {{name}} was made, and the Bootbox commit and kit version it follows. |

## Start

```
npm ci
./start.sh                   # the dev server; VITE_API_URL in .env (copy .env.example): {{api_url}}
```

The server must allow the web app's origin (CORS) and its sign-in.

## Check

```
npm run check
npm run test:shell           # the app starts to Sign in, with no server
```

(`test:e2e` is Bootbox's own run against a Bootbox API: a product with only the web app has none.)

## Deploy

`npm run build` writes `dist/`: static files. Serve them with every path that is not a file answered by `index.html`
(the app routes in the browser), and `VITE_API_URL` set to the server when building.

## Taking Bootbox's later changes

With Bootbox checked out beside {{name}}:

```
python3 ../bootbox/tools/new-product/new_product.py --take product.json | git apply
```

`--take` writes the patch of Bootbox's web app since `bootbox_commit` (in `kit.json`), at {{name}}'s
own paths and in its words. Lock files, pictures and the platform pages are left to you. `git apply --reject` applies
what it can and leaves `*.rej` files for the rest. Then run every check, set `bootbox_commit` in `kit.json` to
Bootbox's new commit, and commit it as one change.
