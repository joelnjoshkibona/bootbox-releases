# Bootbox: agent guide

Bootbox is the platform's code: the platform core (Kernel and Core modules) built to the platform shell kit's decisions. Products start from a copy of it. Read `README.md` first for the layout, then `docs/guide/` (chapter 2 explains how modules register themselves; `new-module.md` how to add one with `php artisan bootbox:module` and `npm run make:module`).

## Sources of truth

| Question | Answer lives in |
| --- | --- |
| What is each thing called? | The kit's `CONTEXT.md` (P139): one word per thing, the words to avoid, American spelling |
| How does it look and behave? | The platform shell kit: prototype, `docs/PLATFORM_DECISIONS.md` (what Bootbox does not build yet is listed under "Owed to the kit" below), `docs/FRONTEND_RULES.md`, `docs/COMPONENTS.md` |
| How is the code laid out and wired? | The kit's `docs/architecture/MODULES.md` (P80–P90) |
| Which kit version is this? | `kit.json` |

A disagreement between Bootbox and the kit is a bug in Bootbox, unless the kit is changed first (a new P).

## Owed to the kit

`kit.json` records the kit version Bootbox follows (its number is said only there). Decisions that are made in the kit and not built here yet are listed below; a PR that builds one removes its line.

Nothing is owed now.

## Rules

- **A module owns its files (P80).** Nothing about a module lives outside its folder: routes, migrations, seeders, permissions, search entry, commands, providers, views, tests. No registry, no central list.
- **A module's `module.json` key is its folder's name**, and its tier is the folder it sits in (Kernel, Core or Custom). The loader fails loudly on a repeated key.
- **Kernel and Core never import a Custom module**, and a Core module never knows a product's records. A product's behavior reaches Core through declarations (`approval_actions`, `search`), events (`OrganizationCreated`) and container bindings (P83).
- **Services are container instances** (P83): `app(XService::class)->execute($data)`, never static, never `new`. A new service extends `App\Platform\Services\BaseService` (rules → process, in a transaction).
- **Models take validated data only** (P83, D37): `$guarded = []`, no `$fillable`, never `$request->all()` outside a controller.
- **Translations**: English is the default and the fallback; every key needs English (tests fail otherwise); missing Swahili shows English (docs/guide/4-translations.md).
- **The guide and the help move with the code (P92)**: a PR that changes code updates `docs/guide/`, and one that changes a screen updates `docs/help/`, or says why not with a commit line `Guide: no change` / `Help: no change`; `bash tools/guide/check.sh` before opening it (docs/guide/8-tests.md).
- **Tests stay green, and are worth keeping**: a test follows a workflow or a business rule, not a single control; a fix is proven with a throwaway test, kept only if the bug could return unnoticed and would block work or affect money, data or access. A test goes at the cheapest place that can catch the bug: a rule's cases in the API as one table (both sides of each condition, the value on the limit), a calculation or a screen's logic in a unit test, a whole task once in the browser, a phone only for what a browser cannot show, two users at the same moment in the API on MySQL; each test makes its own data and checks the result, not the message. The API, web and phone lanes each run alone (`python3 tools/ci/run.py --lane api`). Before merging run `python3 tools/ci/run.py --changed`; everything (`python3 tools/ci/full.py`, in its own folder; it steps aside for a merge's checks) once a day and, in the background, after each release, which never waits for it (docs/guide/8-tests.md).
- **Never write a product's name into Bootbox.** Bootbox speaks only in Bootbox and kit terms: comments, docs, tests, fixtures and identifiers describe the platform, never a product built on it (no "from product X", no product decision numbers). Examples use neutral names ("Example Tasks"); demo data is the kit prototype's (Kilima Retail; Amina, Omari, Rehema). Enforced by `api/tests/Conventions/SpeaksInBootboxTermsTest.php`: the names live only in `tools/product-names.json`, where a word that is legitimate in another sense (Swahili `fomu`, `jumla`; a real ward) is allowed by path, or on one line with the marker `bootbox-terms: allow`. <!-- bootbox-terms: allow (names the Swahili words fomu and jumla as examples) -->

## Git

- One PR per part, from a branch; merged after it is verified.
- Commit messages are plain: a short subject, then an optional body. No `Co-Authored-By` or other trailers.
