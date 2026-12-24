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
└── help.json                 the articles as data, served by GET /api/help (the Help module's Config/help.php)
```

```bash
node tools/help/build.js                                   # after adding or changing an article (text outputs)
node tools/help/build.js --app http://localhost:5173 \
  --state web/tests/e2e/.run/owner.json --org kilima-retail  # also take the pictures from the running app (it needs a
                                                           # report export in My exports and a deleted record in Trash)
node tools/help/build.js --check                           # CI: outputs up to date, every picture present
tools/help/test/run.sh                                     # the tool's own test
```

The format is at the top of `tools/help/build.js` and in the kit's `docs/platform/P98-the-user-guide.md`. A screen's
`screens:` name is its route's name (`users`, `reports`, `locations`). These are the kit's core articles, pictured from Bootbox itself (a shot's route is Bootbox's; a record is reached by clicking its row, never by a fixed id). A module adds its own articles in its `Help/` folder; when its feature is switched off, `GET /api/help` leaves them out.

## On the phone (kit P165)

The phone app is its own app, with other screens, so an article's web steps are never shown there. An article whose task
can also be done on the phone ends with a section `## On the phone`: the phone's own steps, and `::: shot` blocks whose
`route=` is the phone app's route (`users`, `approvals`, `profile`). Those pictures are taken from the phone app:

```bash
node tools/help/build.js --phone http://127.0.0.1:<port> --phone-state <file> --org kilima-retail --only <id>
```

with the phone interface served in a browser, connected to a running API, and the storage state of a signed-in user. The
builder also writes the phone's copy into `phone/ui/src/app/help/` (`articles.json` and `shots/`), which the app's build
takes in: the phone lists only the articles with a phone section, each as its first paragraph, that section and See
also. **Everything you can do** (`docs/help/articles/en/everything-you-can-do.md`) is built from the articles themselves
by the line `::: everything`: every article by area, each with its first sentence; a module that is switched off loses its
lines. An article's `area:` is its heading there and on the Help page (else its module in words).

