# The example modules

`tasks/` is a complete module written by hand to the kit: what a code generator's output for the same definition is
compared with (P123). It is an example for the guide too. It is not installed: `app/Modules/Custom` stays empty for
products.

| Part | Where it goes when installed |
| --- | --- |
| `tasks/api/` | `api/app/Modules/Custom/Work/Tasks/` |
| `tasks/web/` | `web/src/modules/tasks/` |
| `tasks/example-tasks.spec.ts` | `web/tests/e2e/` |
| `task-notes/phone-example-create-from-picker.spec.ts` | `phone/ui/tests/e2e/`, once per data mode (`example-`, `phone-example-`, `sync-example-create-from-picker.spec.ts`): a task made from a task note's Task picker, on the emulator |

What it shows: a location-scoped module (`--scope=location`) with a P47 workflow status (`task_statuses`, the status
pill, quick tabs with their counts), a due date, an assignee who must work in the organization, the record page with
related links and History, a form with drafts, filters and sorts, English and Swahili.

`bash tools/examples/check.sh` installs it into a throwaway worktree of the current commit and runs its API tests, pint,
types, lint, strings, unit tests, the build and its browser test. Everything runs locally.

`tasks/generator.json` is the same module as a definition. `GENERATOR_ENGINE=/path/to/generator-engine bash
tools/examples/check.sh --generated` generates the API and the web side from it in the worktree (`php artisan generator:module`, the
engine installed there only), compares every file with `tasks/api/` and `tasks/web/` (`compare.py`: markers removed, Pint run on both,
migration dates ignored, JSON as data), adds the example's hand-written files (its own extra test), and runs the same
checks. A difference fails the run and prints the diff.


`fixture/` holds ten more modules of other shapes for the generator to write together (`check.sh --fixture`; see its
README). Before a release of the generator or of Bootbox, the generator's `bin/release-check` runs this package's three
checks after its own tests.

## The example product's changes to the platform

`scenarios/` is a product's own changes to the platform, made the way a product makes them: a module of its own in
each app (key Scenarios) and its words, never a Kernel, Core or platform file. Its users have a badge number and its
locations a gate code; it signs in with a staff ID and a gate field, sends sign-in codes over a chat channel, prints ID
cards, adds a report, a Home figure and card, a Settings tab, Profile and account-menu items, draws its own Users page,
leaves out Media, Logs, Approvals (phone) and phone updates, rewords one English message and adds Portuguese.

`scenarios.json` lists every change the audit of what products ask for found (28 in the API, 25 on the web, 19 on the
phone), each with how it is made and the test that proves it, or as a known gap with why. `scenarios/check.py` keeps the
list whole and true (each named test exists; each scenario test is listed).

| Part | Where it goes when installed |
| --- | --- |
| `scenarios/api/` | `api/app/Modules/Custom/Work/Scenarios/` |
| `scenarios/web/` | `web/src/modules/scenarios/` |
| `scenarios/phone/` | `phone/ui/src/modules/scenarios/` |
| `scenarios/phone-scenarios.spec.ts` | `phone/ui/tests/unit/example-scenarios.spec.ts` |
| `scenarios/product/api/*.json` | `api/lang/product/` |
| `scenarios/product/web/*.json`, `scenarios/product/phone/*.json` | `src/product/words/` of each app |

`check.sh` installs it with the example modules, fails if the install changed or added any platform file, then runs
its tests with theirs.
