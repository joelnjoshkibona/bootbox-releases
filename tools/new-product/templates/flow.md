## {{name}}'s records

| Record | What it holds | Who writes it |
| --- | --- | --- |
| `docs/product/WORKFLOW.md` | Each module's workflow and its rough data, one page each | You, before the prototype |
| `docs/product/REVIEW.md` | What the owner approved before it was built, and what was assumed | You; the owner answers |
| `docs/IMPLEMENTATION_PLAN.md` | Every step: goal, design, files, rule, what users can do, its chapter | You, before the code |
| `docs/PROGRESS.md` | Where each step stands: status, PR, date, how it was verified | You, in the step's pull request |
| `docs/DECISIONS.md` | What {{name}} decides for itself, and why (D1, D2, …) | You, when a step chooses |
| `docs/guide/` | The build guide: a chapter for each part, as it is now (`python3 tools/guide/build.py` makes `index.html`) | The guide writer |
| `docs/help/`, a module's `Help/` | The user guide: an article for each task done on a screen | The help writer |

The platform's own guide is in `docs/bootbox/`: read it before planning a step, so each step uses what the platform
already does instead of building it again.

## From idea to code

A new module, and any change that adds tables or changes a workflow, goes in this order (kit P186):

1. **Workflow**: who does what, in what order, and what happens when it is canceled, refused, corrected or refunded.
2. **Rough data**: the things kept and how they connect, in plain words.
3. **Prototype**: drawn from 1 and 2. What it shows to be missing goes back into them.
4. **Detailed design**: every table, field, rule, status and permission.
5. **Review**: the owner approves 1 to 4 in `docs/product/REVIEW.md`, short and in plain words, answering yes or no to what
   was assumed: money, access, deleting and canceling first. The answers go into `docs/DECISIONS.md`.
6. **Plan**, then code, as below.

An approved prototype approves the screens only: never go from it straight to the plan, even on "continue". Told to skip the
review, skip it and list what you assumed. A later change to an approved table, rule or workflow is approved again, only that
part. None of this is for a fix, a change of text or style, or a throwaway trial.

## How a step is built

You plan, code, fix and merge. Four agents in `.claude/agents/` (on Sonnet) write the rest in the background:

1. **Plan.** Write the step in `docs/IMPLEMENTATION_PLAN.md` first: its goal, its design and data, its files, the rule that
   proves it, and what users can do on its screens.
2. **Code.** Build it and commit.
3. **In the background.** Start the `guide-writer`, `help-writer`, `tester` and `reviewer`, each given the step's number and
   the commit, never your summary of it. They write only their own folders (the guide, the help, the tests; the reviewer
   nothing), so keep your edits out of them while they run.
4. **Verify.** Reproduce each failure and finding before you fix it. Read the chapter and the articles.
5. **Merge.** The docs are in the same pull request as the code; fill the step's row in `docs/PROGRESS.md`. One round of
   agents per step, not per commit.

Tests run only what a change can affect: none for whitespace, comments or docs; while working, the tests of what changed
(a module's own, `npx vitest related <files> --run`, a changed screen's end-to-end specs); before merging, once,
`python3 tools/ci/run.py --changed`. `bash tools/guide/check.sh` checks that the plan, the tracker, the guide and the help
moved with the code; a commit line `Guide: no change` or `Help: no change` says why one did not. A step carries its help
articles' text, never their pictures: the help writer retakes the ones `node tools/help/build.js --stale` lists in a Help
pictures pull request of its own, or the article, picture or module you name (kit P171).
