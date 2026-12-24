# Queue Driver Migration: priority-database → Redis

This document is the step-by-step guide for any developer migrating a SYSTEM_SHELL project from the custom `priority-database` queue driver to Laravel's built-in Redis driver with persistent history tracking.

---

## Why

The `priority-database` driver polled a MySQL/SQLite table for jobs. Under high job throughput this created DB lock contention. Redis eliminates polling entirely while the new `QueueHistoryListener` writes the same audit trail (`queue_job_runs` / `queue_job_logs`) that the old driver wrote inline, so the Queue Manager dashboard is unaffected.

---

## Prerequisites

- Redis server running (local or remote)
- `phpredis` PHP extension installed (`php -m | grep redis`)  
  OR the `predis/predis` Composer package (`composer require predis/predis`)
- Existing `queue_job_runs` and `queue_job_logs` tables (created by the original migration)

---

## Migration Steps

### 1. Run the new migration

Adds the `raw_payload` column to both queue tables. This column stores the full serialized job command on failure so failed jobs can be retried without losing their original arguments.

```bash
cd BACKEND
php artisan migrate --path=app/Modules/Kernel/System/Queue/Migrations/Logs
```

### 2. Set the queue connection

In `.env`:

```env
# Before
QUEUE_CONNECTION=priority-database

# After
QUEUE_CONNECTION=redis
```

Redis connection values (already present in `.env.example`):

```env
REDIS_CLIENT=phpredis       # or: predis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### 3. Update the worker command

In `start.sh` (or your process manager / Supervisor config):

```bash
# Before
php artisan queue:listen --tries=1 --name=system_worker

# After
php artisan queue:work redis \
  --queue=high,notifications,logs,default \
  --name=system_worker \
  --sleep=3 \
  --timeout=90
```

**Queue priority order** (left = highest priority):

| Queue name    | Job types that use it                        |
|---------------|----------------------------------------------|
| `high`        | Any job type with `default_queue = 'high'`   |
| `notifications` | `notification.send` and related            |
| `logs`        | `log.activity`, `log.error`, `log.request`   |
| `default`     | Everything else                              |

### 4. Clear the config cache

```bash
php artisan config:clear
php artisan cache:clear
```

### 5. Restart the worker

```bash
# If using start.sh
./start.sh

# If using Supervisor
supervisorctl restart system_worker:*
```

---

## What Changed in the Codebase

| File | Change |
|---|---|
| `BaseQueueJob.php` | Added `$trackingUuid`, `$dispatchedById`, `$requestId` properties. Overrides `dispatch()` to inject these + retry config from `QueueJobTypesModel`. `__clone()` refreshes tracking for retried jobs. |
| `Listeners/QueueHistoryListener.php` | **New.** Writes queue lifecycle events to `queue_job_runs` / `queue_job_logs`. Replaces what `PriorityDatabaseQueue` did inline. |
| `Services/QueueJobRetryService.php` | Rewired to query `queue_job_logs` (where FAILED jobs now live) and re-dispatch via `raw_payload`. |
| `Migrations/Logs/2026_06_01_..._add_raw_payload_to_queue_tables.php` | **New.** Adds `raw_payload longText` to both tables for retry support. |
| `ApplicationServiceProvider.php` | Registers the four queue event listeners in `registerQueueHistoryListeners()`. |
| `.env` / `.env.example` | `QUEUE_CONNECTION=redis` |
| `start.sh` | Worker command updated to `queue:work redis --queue=high,notifications,logs,default`. |

---

## Retry Behavior

With `priority-database` the retry service reset the FAILED row to PENDING in-place. With Redis, FAILED jobs are archived to `queue_job_logs`. Retry re-dispatches the original job via the stored `raw_payload`:

```
queue_job_logs.raw_payload  →  unserialize  →  clone  →  dispatch()
```

`__clone()` on `BaseQueueJob` generates a fresh `trackingUuid` and captures the retrying user's identity, so each retry appears as a distinct row in the Queue Manager history rather than overwriting the original.

> **Note:** Jobs that failed *before* this migration lack a `raw_payload` value. The retry service returns a clear 422 explaining this so operators know to re-trigger via the original business action.

---

## Priority Routing (formerly 3-tier, now named queues)

The old driver ordered jobs with:
```sql
ORDER BY channel_priority ASC, priority ASC, id ASC
```

The Redis driver uses the `--queue` flag order instead. Job types map to named queues via the `default_queue` column in `queue_job_types`. The `dispatch()` override in `BaseQueueJob` sets `$job->queue` from this column automatically — no changes to individual job classes are needed.

To add a new priority tier, add a new queue name to `default_queue` in `QueueSeederData.json` and prepend it to the `--queue` list in the worker command.

---

## Rollback

To revert to `priority-database`:

1. Set `QUEUE_CONNECTION=priority-database` in `.env`
2. Revert the worker command to `queue:listen --tries=1`
3. The `raw_payload` columns are harmless — no need to roll back the migration
