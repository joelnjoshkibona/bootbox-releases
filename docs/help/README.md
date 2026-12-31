# The user guide (P98)

For the users who **use** a product: one article per task, with pictures where numbered markers ①②③ point at what the
text talks about. The app shows them in **Help and guides** (the sidebar's foot, `/<org>/help`) and under **How do I…**
(the top bar, the articles whose `screens:` name the screen's route), from `GET /api/help`.

```
api/app/Modules/…/<Module>/Help/<lang>/<id>.md
                              a module's articles, in its folder (its front matter's module is the folder's name)
docs/help/
├── articles/<lang>/<id>.md   the articles that serve no single module: lists, forms, exports (Markdown + front matter
│                             + ::: shot specs); another language = another folder
└── index.html                one page with every article and a search, to share or print
api/resources/help/           what the api serves, kept in the api so it is there when the api is deployed or used alone
├── shots/                    the marked pictures (desktop and phone, each light and dark): made by the tool, never edited by hand
│   └── index.json            what each picture was taken from: route, app, its modules (sources), fingerprint, steps, commit (kit P171)
└── help.json                 the articles as data, served by GET /api/help (the Help module's Config/help.php)
```

```bash
node tools/help/build.js                       # the text outputs, after adding or changing an article (no browser, no pictures)
node tools/help/build.js --check               # CI: outputs up to date (with --app, every marker finds its element);
                                               # lists the pictures to retake, never fails on them
node tools/help/build.js --stale               # only the pictures out of date, missing or unused (never fails)
node tools/help/build.js --shots --only-stale --app http://localhost:5173 \
  --state web/tests/e2e/.run/owner.json --org kilima-retail   # retake those from the running app, in a Help pictures
                                               # pull request (it needs a report export in My exports and a deleted record in Trash)
node tools/help/build.js --only invite-a-user --app …         # one article's pictures (several: --only <id>,<id>)
node tools/help/build.js --only invite-a-user-2 --phone …     # one picture of it, the second (here a phone section's), in its sizes and themes
node tools/help/build.js --module users --app … --phone …     # the pictures of one module's screens; add --only-stale for those out of date
tools/help/test/run.sh                         # the tool's own test
```

## The pictures have their own track (kit P171)

The words move with the screens; the pictures do not. A pull request that changes a screen carries its articles' text
(or says `Help: no change` and why) and takes no picture. A picture not taken yet shows "The picture for this step is
coming." (in the article's language) in the web's and the phone's Help and on the shared page, with its legend under it.

Each picture's entry in `shots/index.json` records the route, the app (`web`, or `phone` for an `## On the phone`
section's), the screen's module folders and their fingerprint, and the commit. The folders are only the screen's own: those
whose `routes.ts` declares the shot's routes (`web/src/modules/<m>`, `phone/ui/src/modules/<m>`; for the home page, `#/`,
the ones that declare an empty path). It also records what the article asked for (`steps`: the steps before the picture and
its markers, not their words). A picture is **out of date** when that fingerprint or those steps changed, or it has no entry;

**missing** when a shot has no picture; **unused** when no shot uses it.

The fingerprint is of what those files **draw**: templates (without listeners and comments), styles, words, and the texts in
their scripts (labels, icons, columns). A change to logic, imports or comments lists nothing. After an update that changes
this definition, `node tools/help/build.js --new-fingerprints` computes the manifest's fingerprints again from the commit each
picture was taken at; no picture changes.

A change to **shared parts** (`web/src/components`, `web/src/app/frame`, `web/src/app/styles`; `phone/ui/src/components`,
`phone/ui/src/app/layout`, `phone/ui/src/app/styles`) lists no picture, though some may then show the older look: `--stale`
and `--check` say in one line which of these folders changed since the oldest commit in the manifest. Nothing at all says
that a shared word (`app/i18n`) or a component borrowed from another module changed.

**Each picture is retaken on its own.** `--only` takes an article's id, or its id and a picture's number; `--module` a
module's folder; both take several, comma separated. They leave every other picture and entry as it was and remove nothing;
together, or with `--only-stale`, a picture must match them all; a name no picture matches is an error. No full retake is
required at any time, a release included (`--shots` alone still takes every picture).

The **Help pictures** pull request, in Bootbox run by the maintainer's session, in a product by the help writer
(`.claude/agents/help-writer.md`), on its own schedule: on a clean copy of the main branch, `--stale`; an empty list ends
it, and so does a list with only the line about shared parts. Seed the demo data, start the apps on free ports, sign in as
the demo user, then `--shots --only-stale --app … --state …` (and `--phone … --phone-state …` when a phone section is listed) and `--check`. Commit only the pictures,
`shots/index.json` and the phone app's copies (`phone/ui/src/app/help/shots/`), subject **Help pictures**, the list in the
body. A marker that finds nothing is not fixed there: its article's words change in a feature's pull request. Nothing
else retakes pictures: not CI, `tools/guide/check.sh`, `tools/ci/run.py`, the daily run or a release (whose notes list the
pictures still out of date).

The manifest is written only by a retake, never by hand.

The format is at the top of `tools/help/build.js` and in the kit's `docs/platform/P98-the-user-guide.md`. A screen's
`screens:` name is its route's name (`users`, `reports`, `locations`). These are the kit's core articles, pictured from Bootbox itself (a shot's route is Bootbox's; a record is reached by clicking its row, never by a fixed id). A module adds its own articles in its `Help/` folder; when its feature is switched off, `GET /api/help` leaves them out.

## On the phone (kit P165)

The phone app is its own app, with other screens, so an article's web steps are never shown there. An article whose task
can also be done on the phone ends with a section `## On the phone`: the phone's own steps, and `::: shot` blocks whose
`route=` is the phone app's route (`users`, `approvals`, `profile`). Those pictures are taken from the phone app:

```bash
node tools/help/build.js --only <id> --phone http://127.0.0.1:<port> --phone-state <file> --org kilima-retail
```

with the phone interface served in a browser, connected to a running API, and the storage state of a signed-in user. The
builder also writes the phone's copy into `phone/ui/src/app/help/` (`articles.json`, and in `shots/` a copy of each phone picture), which the app's build
takes in: the phone lists only the articles with a phone section, each as its first paragraph, that section and See
also. **Everything you can do** (`docs/help/articles/en/everything-you-can-do.md`) is built from the articles themselves
by the line `::: everything`: every article by area, each with its first sentence; a module that is switched off loses its
lines. An article's `area:` is its heading there and on the Help page (else its module in words).

