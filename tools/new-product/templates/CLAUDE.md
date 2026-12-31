# {{name}}: agent guide

{{name}} is a product built on **Bootbox** (the platform starter). Read `README.md`, then `docs/bootbox/guide/` (chapter 2: how modules register themselves; `new-module.md`: how to add one).

## Sources of truth

| Question | Answer lives in |
| --- | --- |
| How does the platform look and behave? | The platform shell kit (joelnjoshkibona/platform-shell-kit): the P-decisions, the frontend rules (`docs/FRONTEND_RULES.md`), the component library (`docs/COMPONENTS.md`), at the version `kit.json` pins |
| How does Bootbox work? | `docs/bootbox/` |
| What does {{name}} decide for itself? | `docs/DECISIONS.md` (the D-log) |
| Which versions? | `kit.json` (kit version, Bootbox commit) |

## Rules

- **{{name}}'s code lives in its own modules**: {{module_dirs}}. A module owns its files (P80): routes, migrations, seeders, permissions, search entry, commands, tests.
- **Never edit a Kernel or Core module.** Change platform behavior by binding your own class in your module's provider (P83): `$this->app->bind(UsersCreateService::class, MyUsersCreateService::class)`. A fix the platform needs goes to Bootbox first, then comes here.
- **Services are container instances** extending `App\Platform\Services\BaseService`; models take validated data only (`$guarded = []`, no `$fillable`).
- **Translations**: English is the default and the fallback; every key needs English (tests fail otherwise); missing Swahili shows English.
- **Tests stay green, and are worth keeping**: a test follows a workflow or a business rule, not a single control; a fix's test is kept only if the bug could return unnoticed and would block work or affect money, data or access. A test goes at the cheapest place that can catch the bug: a rule's cases in the API as one table (both sides of each condition, the value on the limit), a calculation or a screen's logic in a unit test, a whole task once in the browser, a phone only for what a browser cannot show, two users at the same moment in the API on MySQL; each test makes its own data and checks the result, not the message. The API, web and phone lanes each run alone (`python3 tools/ci/run.py --lane api`). Before merging: `python3 tools/ci/run.py --changed` (the jobs your changes touch); daily: `python3 tools/ci/run.py`, which runs every part's CI here, on this machine (never on a hosted CI service; a part's own: `composer run ci` / `npm run ci` in it); `cd api && php artisan test` for the api alone.

{{flow}}
## Git

- One PR per step, from a branch; merged after it is verified.
- Commit messages are plain: a short subject, then an optional body. No `Co-Authored-By` or other trailers.
