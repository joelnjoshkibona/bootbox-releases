# Bootbox

Bootbox is the platform's code, from which every product on the platform is copied. It is the platform core, built and working:

- signing in (email, phone or username), password reset, two-step sign-in and trusted devices, organizations;
- Users, Roles, Permissions, Locations, Settings, Menus and Media;
- Notifications and Announcements, Approvals, Logs, the Queue, Scheduled tasks and Trash;
- Reports, Drafts, background jobs and Help.

The design and the decisions come from the **platform shell kit** ([joelnjoshkibona/platform-shell-kit](https://github.com/joelnjoshkibona/platform-shell-kit)). It holds the glossary (`CONTEXT.md`), the platform decisions, the prototype, the frontend rules and the component library. Bootbox is that kit built as code. `kit.json` says which kit version it follows.

A product does not edit Bootbox. It starts from a copy (`tools/new-product`) and adds its own modules under `Custom/`. A product changes core behavior by binding its own class in its own provider (P83), never by editing a core file:
`$this->app->bind(UsersCreateService::class, ProductUsersCreateService::class)`.

An organization is the root of its location tree (P103): a user's place in it and their main role live on `user_locations`.

The phone app runs in one of three data modes (P102): **connected** (the API), **on the phone** (no server; backups to a file) or **sync** (works without signal; changes wait in a queue). In the last two, every module's records live in one generic store on the phone, with a way out per module (P104). A debug build has a read-only database viewer that a release never contains. See `docs/guide/10-phone-app.md`.

## Layout

A module owns its files (P80): everything about one thing sits in one folder, under the same name on every side.

```
bootbox/
  README.md  CLAUDE.md  kit.json                  kit.json: the kit version Bootbox follows
  ci.yml  tools/ci/                                the checks, on this machine: python3 tools/ci/run.py runs these and each part's ci.yml
  api/                                             Laravel 13, PHP 8.4
    app/
      Platform/                                    not a module: the plumbing every module uses
        Modules/    ModuleRegistry (finds every module.json), ApplicationServiceProvider (loads them, P82),
                    ModuleResolver, SystemSeeder
        Services/   BaseService (execute → validate → process in a transaction, P83), ListServiceTrait (the list
                    contract, P87), BaseActivityListService, DocumentNumberService
        Http/       SelectController + SelectTrait (pickers), ListCountsController
        Models/     BaseModel, UnloggedModel, Concerns/ (HasActivityHistory)
        Support/    Helpers, ApplicationException, BatchOutcome, Export/, Search/, Notify/, Sms/, …
        Console/    platform commands (migrate:multiple, geoip:update)
        Rules/
      Modules/
        Kernel/                                    sign-in, access, the organization, and what every module uses
          Access/     Auth, Permissions, Roles
          Organizations/ Organizations
          Users/      Users, UserLocations, UserDeviceTokens
          Places/     Locations, LocationTypes, LocationClosures, Countries
          Content/    Media, Menus, Statuses, Help
          Messages/   Notifications, NotificationActions, NotificationMappings, NotificationSubscriptions
          System/     Logs, Queue, ScheduledTasks, ActionRuns, Settings, Drafts, Trash, WorkflowStatuses,
                      Translations (not in production)
        Core/                                      one feature each, which a product has or leaves out (P142)
          Access/     ApiKeys, ViewAs
          Users/      UserInvitations
          Places/     Wards
          Messages/   Announcements*
          Approvals/  RequestTypes, RequestTypeSteps, Requests (+ Engine/), RequestItems, RequestApprovals,
                      ApprovalDelegations, ActingAs*                          (* can be switched off)
          Offline/    Sync
          Work/       Calendar, Dashboard, Reports*, Imports*
          Phone/      PhoneReleases*, PhoneReleaseChangelogEntries*
        Custom/                                    the product's own modules (empty here)
    tests/          Feature/, Unit/, Support/ (WorksInOrganizations, WorksWithApprovals, ApprovalDoubles/)
  web/                                             Vue 3.5, strict TypeScript, Tailwind
    src/app/        start-up, modules.ts (defineModule + the loader), router, stores, the frame, i18n
    src/components/ the component library (ui/ and app/)
    src/modules/    auth, dashboard, users, roles, locations, approvals, notifications, settings, menus,
                    media, logs, activity, queue, scheduled-tasks, design (dev only)
    tests/          unit/ (vitest) and e2e/ (Playwright, the real app against the real API)
  phone/                                           the phone app, its own app (P93): NativePHP 4, its interface in ui/
    ui/src/{app,components,modules}                modules: auth, home, approvals, notifications, users, profile,
                                                   settings, updates; app/data is the P102 data layer
  docs/guide/                                      the guide: getting started, layout, creating a module, translations,
                                                   access, optional modules, lists, tests, starting a product
  tools/new-product/                               start a product from Bootbox
```

Inside every module folder (example: `api/app/Modules/Kernel/Access/Roles/`):

```
module.json                 the manifest (P81): key (= the folder's name), tier, group, enabled, description,
                            and optionally menu (its sidebar links), schedule (its cron jobs), search,
                            approval_actions, reports, location_bearing, production
RolesController.php         thin: hands each request to a service
RolesModel.php  RolesFactory.php
Routes/api.php              loaded under /api by the module loader
Migrations/                 loaded by the module loader
Seeders/RolesSeeder.php     its permissions (and data); the system seeder runs every module's seeder
Services/                   one class per operation (P83): RolesListService, RolesCreateService, …
                            container instances: app(RolesCreateService::class)->execute($data)
Commands/  Providers/       registered by the module loader when present
Views/                      the module's mail views, as the view namespace of its key ("roles::…")
Tests/                      found by phpunit
```

Adding a module is adding a folder with a `module.json`.

**Optional modules.** Approvals (off by default), Reports, Announcements and Phone releases are switched in `api/.env` (`MODULE_APPROVALS=true`, …; `config/modules.php`). A switched-off module keeps its tables and loses its routes, menu links, search, schedule, seeder, commands and providers.
 Switching one off is `"enabled": false`: its routes, migrations, seeders, search and pickers go, and its tables stay. There is no registry file and no central route, menu, schedule or search list. The Menus module keeps only the sidebar's section headings; each module's `menu` entries hang under them.

## Who reaches what

- **Developer** (the platform account only) holds every permission and reaches every organization and location. Its role can never be given to anyone, and no organization sees or edits it.
- **Admin** holds every permission an organization may hold: everything except the platform tools (Menu management, Logs, Queue, Scheduled tasks). **Owner** is the same, plus owning the organization.
- **The location tree decides the records**: a user assigned at a location reaches its records and those of every location below it. Someone at the top (the organization itself) reaches everything; someone at a branch reaches only that branch and what is under it: the Locations screen, its pickers, and opening, editing, deleting or adding under a location all follow the same rule (403 outside it).

## Start here

- **Run it:** [docs/guide/1-getting-started.md](docs/guide/1-getting-started.md)
- **Each part's tasks:** the Commands table at the top of [api/README.md](api/README.md), [web/README.md](web/README.md) and [phone/README.md](phone/README.md)
- **Add a module:** `composer run make:module -- Tasks --group=Work` in `api/`, then `npm run make:module -- tasks` in `web/` and `phone/` — [docs/guide/new-module.md](docs/guide/new-module.md)
- **Start a product:** `python3 tools/new-product/new_product.py` — [docs/guide/9-starting-a-product.md](docs/guide/9-starting-a-product.md)

## Run it

```
cd api
composer install
cp .env.example .env && php artisan key:generate     # MySQL by default; SQLite works too (see .env.example)
php artisan migrate:multiple                         # the main and the logs databases
php artisan db:seed                                  # the platform seed (+ the demo organization locally)
composer run test                                    # SQLite, no setup needed
cd ../web && npm ci
cd .. && ./start.sh                                  # the API, its queue, scheduler and logs, and the web app
```

`./start.sh` runs every part on this machine, each pointed at the others: the API (also on the network address, for a
phone) with its queue worker, scheduler, logs (`pail`) and Mailpit; the web app; the phone app's screens in a browser.
Ctrl+C stops all of it; `PARTS=api,web` runs only those. Ports come from `.devhost.env` when there is one (git-ignored),
otherwise 8000, 5173 and 5174 ([guide chapter 1](docs/guide/1-getting-started.md)).

Demo sign-in (local only): `amina.juma@kilimaretail.example` / `password`, organization *Kilima Retail*.

## Where it came from

Bootbox's API is the platform core the earlier products ran on, with their own modules removed and reshaped into the kit's layout (P80–P83). Its approval engine knows no product's actions: a module declares its own in `module.json` (`approval_actions`).

## License

Apache License 2.0: see `LICENSE`, and `NOTICE` for what Bootbox includes under other licenses.
