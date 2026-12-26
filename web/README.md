# Bootbox web

The web app: Vue 3.5, strict TypeScript, Tailwind 3.4, reka-ui (shadcn-style components), vue-router, vue-i18n (English and Swahili), Pinia. It talks to the API in `../api`.

## Commands

Every task runs through `npm run`; the files behind them sit in `scripts/`.

| Command | What it does |
| --- | --- |
| `npm run dev` | The web app at http://localhost:5173 (sign in as amina.juma@kilimaretail.example / password) |
| `npm run check` | Types, lint and unit tests side by side, then the visual tests: what to run before a pull request |
| `npm run typecheck` | vue-tsc, strict |
| `npm run lint` | ESLint |
| `npm run test:unit` | The unit tests (vitest) |
| `npm run i18n:check` | Every English string has its Swahili, and the language rules hold |
| `npm run test:shell` | The shell in a browser with no server |
| `npm run test:e2e` | The real app against the real API (PHP and SQLite); needs `npx playwright install chromium` |
| `npm run test:e2e:halves` | The same tests in two halves at once (`tests/e2e/README.md`) |
| `npm run build` | The production build, into `dist/` |
| `npm run preview` | Serve that build at http://localhost:4173 |
| `npm run make:module -- tasks --label Task` | A module's screens, for an API module of the same key (`docs/guide/new-module.md`) |
| `npm run brand` | Draw the mark, the favicon, the boot curtain and the default accent's tokens from `brand/` (`brand/README.md`); the API's favicon too when the API sits beside it |
| `npm run ci` | This part's CI on this machine (`ci.yml`), in a fresh worktree of the last commit with fresh installs; `-- --list` names the jobs. Never on a hosted service |
| `npm run export:strings` | Copy the lists' export headers into the API's `lang/` (when the API sits beside it) |

## First run

```
npm ci
cp .env.example .env.local          # VITE_API_URL=http://127.0.0.1:8000 (the API's `composer run dev`)
npm run dev
```

## Layout (P80)

```
src/
  app/            not a module: start-up (main.ts), modules.ts (defineModule + the loader), router/, stores/,
                  lib/ (api client, connection, menus, push…), composables/, i18n/ (+ the app's own locales),
                  frame/ (OrgLayout: sidebar, top bar, bell), pages/ (Not found, Coming soon), styles/
  components/     the component library: ui/ (buttons, dialogs…) and app/ (ListCard, filters, pickers, …)
  modules/<name>/ one folder per module:
    module.ts     defineModule({ key, routes, rootRoutes?, setup? })
    routes.ts     its pages under /:org
    pages/        its screens and their helpers
    locales/      en/<namespace>.json and sw/<namespace>.json
```

The router, the languages and the related-record previews read what the modules declare (`src/app/modules.ts` finds every `modules/*/module.ts` by glob). Adding a module is adding a folder; see `../docs/guide/new-module.md`.
