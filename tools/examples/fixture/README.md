# The capability fixture

Ten modules for the generator to write in one go (P123), ported from the engine's integration fixture (its
`super-suite`): every scope, a foreign key to a generated module of each scope, a foreign key to Users, labels other
than `name`, enums, decimals, integers, dates and datetimes, a switch, text, and two P47 workflows (the fixture's
status constants become workflows). The number in front of each file is the order they are generated in: a module
comes after the ones it points at.

`GENERATOR_ENGINE=/path/to/generator-engine bash tools/examples/check.sh --fixture` generates them in a throwaway
worktree and runs their tests, the web checks and `fixture.spec.ts`, which creates, opens and deletes one record of
each through its own form.

Left out of the fixture, because the example modules (tools/examples/) already cover them: tabs on a parent (P86,
TaskNotes), actions (P84, Tasks), document lines (P115, Quotes), media columns (P131, Tasks) and a set of columns no
two records share (TaskNotes). Left out because the target does not write them yet: morphs, json columns and their
rules, wizards, import, a unique foreign key, a location that may be empty, and a location column that does not limit
who sees a row.
