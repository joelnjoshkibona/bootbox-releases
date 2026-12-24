# {{name}}: agent guide

{{name}} is a server built on **Bootbox** with only its api (P136): at the repository root, headless. Read
`README.md`, then `docs/bootbox/guide/` (chapter 2: how modules register themselves; `new-module.md`: how to add one).

## Sources of truth

| Question | Answer lives in |
| --- | --- |
| How does the platform behave? | The platform shell kit (joelnjoshkibona/platform-shell-kit): the P-decisions |
| How does Bootbox work? | `docs/bootbox/` |
| Which versions? | `kit.json` (kit version, Bootbox commit) |

## Rules

- **{{name}}'s code lives in its own modules**: `app/Modules/Custom/`. A module owns its files (P80): routes,
  migrations, seeders, permissions, search entry, commands, tests.
- **Never edit a Kernel or Core module.** Change platform behavior by binding your own class in your module's provider
  (P83). A fix the platform needs goes to Bootbox first, then comes here.
- **Services are container instances** extending `App\Platform\Services\BaseService`; models take validated data only.
- **Translations**: English is the default and the fallback; every key needs English (tests fail otherwise).
- **Tests stay green**: `php artisan test` and `vendor/bin/pint --test`; `composer run ci` runs the CI (`ci.yml`) on this machine, never on a hosted CI service.

{{flow}}
## Git

- One PR per step, from a branch; merged after it is verified.
- Commit messages are plain: a short subject, then an optional body. No `Co-Authored-By` or other trailers.
