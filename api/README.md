# Bootbox API

The Laravel 13 API of Bootbox: the platform core every product starts from. See the [root README](../README.md) for the layout and the rules.

## Commands

Every task runs through `composer run`; the files behind them are Artisan commands in the modules, and `scripts/`.

| Command | What it does |
| --- | --- |
| `composer run dev` | The API at http://127.0.0.1:8000, with its queue and its logs |
| `composer run test` | Every API test (SQLite, no setup) |
| `composer run test:mysql` | Every API test on MySQL 8, on a private server it starts and stops (below); skipped without `mysqld` |
| `composer run check` | Code style and every test, as CI runs them |
| `composer run format` | Fix the code style (Pint) |
| `composer run make:module -- Tasks --group=Work` | A new module (`docs/guide/new-module.md`) |
| `composer run ci` | This part's CI on this machine (`ci.yml`), in a fresh worktree of the last commit with fresh installs; `-- --list` names the jobs. Never on a hosted service |
| `composer run deploy` | Build and ship to the server named in `.env.deploy` (copy `.env.deploy.example`): the API, with the web app beside it when there is one; `-- --build-only` stops before the upload (`docs/guide/11-deploying.md`) |

## First run

```
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate:multiple      # the main database and the logs database
php artisan db:seed               # the platform seed; locally also the demo organization (Kilima Retail)
composer run dev
```

Two databases: `main` (everything) and `logs` (request, error and activity logs, queue history, drafts, sessions). MySQL in production; SQLite works locally.

## Tests

The tests use SQLite (`database/testing_main.sqlite` and `testing_logs.sqlite`), with no setup. They live next to what they test: `app/Modules/**/Tests/` and `app/Platform/**/Tests/`, plus `tests/Feature` and `tests/Unit` for what spans modules. `tests/Support/` holds the shared helpers: `WorksInOrganizations` (organizations, branches, users, roles) and `WorksWithApprovals` (an organization with seven sample approval-gated actions).

### Tests on MySQL

Production runs MySQL, and a few things only MySQL does: an UPDATE that changes nothing counts 0 rows unless the connections ask for the rows found (`PDO::MYSQL_ATTR_FOUND_ROWS`, set in `app/Platform/config.php`; without it a short export stayed "running"). `composer run test:mysql` (`scripts/test-mysql.sh`) runs the Feature suite on MySQL 8 in 4 processes, with `phpunit.mysql.xml`: it starts a server of its own (`mysqld --initialize-insecure`, a data folder in a temp folder, the first free port from 3417 up, reserved as the other test ports are) and stops and removes it at the end, so it never touches a MySQL already running here. `-- --filter=ListExport` runs some of it; `MYSQL_TEST_PORT` picks the port. Without `mysqld` and `mysqladmin` it says so and stops with success. The CI job `api-mysql` runs it (`ci.yml`). Run it once a day, and before a deploy that changes migrations or queries.

## Add a module

1. Make the folder `app/Modules/Custom/{Group}/{Module}/` with a `module.json`:

   ```json
   { "key": "Tasks", "tier": "Custom", "group": "Work", "enabled": true, "description": "Tasks with nested subtasks" }
   ```

2. Put the module's files inside it: `TasksController.php`, `TasksModel.php`, `TasksFactory.php`, `Routes/api.php`, `Migrations/`, `Seeders/TasksSeeder.php` (permissions), `Services/` (one class per operation), `Tests/`.
3. Optional: `Commands/`, `Providers/`, `Views/`, and in `module.json`:
   - `"search"` to show in the global search;
   - `"approval_actions"` to gate actions behind approval workflows;
   - `"location_bearing": false` when the module's rows have a location but are not scoped by it.

The loader (`app/Platform/Modules`) finds it. Nothing else is edited.
