# {{name}}: agent guide

{{name}} is a phone app built on **Bootbox** in its phone-only shape (P136): the phone app at the repository root, for
its own server (`{{api_url}}`), which is not a Bootbox API. Read `README.md`, then `docs/bootbox/guide/10-phone-app.md`.

## Sources of truth

| Question | Answer lives in |
| --- | --- |
| How does the platform look and behave? | The platform shell kit (joelnjoshkibona/platform-shell-kit): the P-decisions, the frontend rules |
| How does the phone app work? | `docs/bootbox/` |
| What does {{name}}'s server answer? | Its own API; the adapter `ui/src/backend/index.ts` is the only place that knows it |
| Which versions? | `kit.json` (kit version, Bootbox commit) |

## Rules

- **{{name}}'s code is its adapter and its modules**: `ui/src/backend/` and `ui/src/modules/`.
  Bootbox's shell (`src/app/`, `src/components/`) is not edited here: a fix it needs goes to Bootbox first,
  then comes here (README: taking Bootbox's later changes).
- **Only the adapter knows the server's paths**: screens call the adapter (or app/data), never `fetch` a URL.
- **What the server does not offer is turned off** in the adapter's `capabilities`, so the shell hides it.
- **No generated modules**: they call a Bootbox API. Modules are written by hand against the server.
- **Translations**: English is the default and the fallback; every key needs English (tests fail otherwise).
- **Tests stay green**: `npm run check` and `npm run test:shell`; `npm run ci` runs the CI (`ci.yml`) on this machine, never on a hosted CI service.

{{flow}}
## Git

- One PR per step, from a branch; merged after it is verified.
- Commit messages are plain: a short subject, then an optional body. No `Co-Authored-By` or other trailers.
