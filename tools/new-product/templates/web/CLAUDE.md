# {{name}}: agent guide

{{name}} is a web app built on **Bootbox** with only its web app (P136): at the repository root, for its own server
(`{{api_url}}`), which is not a Bootbox API. Read `README.md`, then `docs/bootbox/`.

## Sources of truth

| Question | Answer lives in |
| --- | --- |
| How does the platform look and behave? | The platform shell kit (joelnjoshkibona/platform-shell-kit): the P-decisions, the frontend rules |
| How does the web app work? | `docs/bootbox/` |
| What does {{name}}'s server answer? | Its own API; the adapter `src/backend/index.ts` is the only place that knows it |
| Which versions? | `kit.json` (kit version, Bootbox commit) |

## Rules

- **{{name}}'s code is its adapter and its modules**: `src/backend/` and `src/modules/<its own>/`. Bootbox's shell
  (`src/app/`, `src/components/`) is not edited here: a fix it needs goes to Bootbox first, then comes here
  (README: taking Bootbox's later changes).
- **Only the adapter knows the server's paths**: screens call the adapter or their module's own client.
- **What the server does not offer is turned off** in the adapter's `capabilities`, and the sidebar is what its
  `menus` lists, so the shell shows nothing broken.
- **No generated modules**: they call a Bootbox API. Modules are written by hand against the server.
- **Translations**: English is the default and the fallback; every key needs English (tests fail otherwise).
- **Tests stay green**: `npm run typecheck && npm run lint && npm run test:unit && npx vite build`, `npm run test:shell`. `npm run ci` runs the CI (`ci.yml`) on this machine, never on a hosted CI service.

{{flow}}
## Git

- One PR per step, from a branch; merged after it is verified.
- Commit messages are plain: a short subject, then an optional body. No `Co-Authored-By` or other trailers.
