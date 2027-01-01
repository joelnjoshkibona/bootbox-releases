# {{name}}: implementation plan

{{name}} is built in **numbered steps**, each small enough to finish and check in a day or two. A pull request that
changes the code names its step here (and corrects the step if the work differed), updates its row in `docs/PROGRESS.md`
and carries its guide chapter (`bash tools/guide/check.sh` stops it otherwise).

A module's steps are written once the owner approved its review (`docs/product/REVIEW.md`); an approved prototype approves
the screens only.

How to write a step, **before** its code:

- **Goal**: one sentence, what works when it is done.
- **Design**: how it works and why, and its data (tables, fields, statuses, what happens on delete). It becomes the
  chapter's "The design" and "Its data".
- **Files**: what it creates or changes (paths).
- **Rule**: the workflow or business rule that proves it ("a task moved to another location keeps its history"); the
  tester writes its tests from this, not from the code.
- **Users can**: for a step that adds or changes a screen, the tasks done on it; the help writer writes an article for each.
- **Check**: how else to prove it (a manual check with the expected result).
- **Guide**: the chapter in `docs/guide/chapters/` that explains it.

Once a step's code is committed, the four agents in `.claude/agents/` run in the background: the guide writer, the help
writer, the tester and the reviewer. What they report is reproduced before it is fixed.

---

## Phase 0: Foundation

### 0.1 Made from Bootbox
- **Goal**: {{name}} starts from Bootbox {{commit}} (kit {{kit_version}}): users, roles, locations, menus, approvals and the
  rest of the platform core work, with their tests.
- **Files**: everything listed in `bootbox-files.txt`; `product.json`, `kit.json`.
- **Rule**: the platform's own tests pass here (`python3 tools/ci/run.py`).
- **Guide**: `chapters/02-setting-up.md`.

## Phase 1: {{name}}'s first module

### 1.1 (the first module)
- **Goal**: (one sentence)
- **Design**: (how it works and why; its data)
- **Files**: (the module's folders)
- **Rule**: (the workflow or business rule that proves it)
- **Users can**: (the tasks done on its screens)
- **Guide**: `chapters/10-<module>.md`, from `docs/guide/module-template.md`.
