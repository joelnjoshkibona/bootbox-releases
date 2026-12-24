---
id: see-and-retry-background-work
title: See and retry background work
module: Queue
area: System
screens: queue, queue-run
who: The platform's developer
related: check-that-scheduled-tasks-run, see-who-changed-what
order: 1
---
Slow work, such as sending an email or building a report, runs in the background, and the **Queue** page lists every one of these jobs. You would open it when a report seems stuck or an email did not go. It shows the jobs of every organization.

::: shot route=queue?f[status][operator]=in&f[status][value][]=FAILED
1 = main [data-testid=queue-kpis]  How the queue is doing
2 = main [role=tablist]  Show only one status
3 = main [data-testid=queue-retry]  Retry a failed job
:::

## Steps

1. Open **System** in the sidebar, then **Queue** under **Monitoring**.
2. Read the figures ①: how many jobs are **Pending** and **Running**, and how many failed or completed in the last 24 hours.
3. Choose a status ②, such as **Failed**. You can also search by job name, error or request id.
4. Choose a job to open it. You see when it was queued, started and ended, who started it, and for a failed job the **Error** and the **Stack trace**. A job that made a file may open the file's own page instead.
5. To see what else happened in the same request, choose **See this request in Logs**.
6. When the cause is fixed, choose **Retry** ③ on the job's row or on its page, then **Retry** again to confirm.

## What happens next

The job is queued again with the same details, and the new run opens. The old run stays in the list and links to the new one.

- Only a failed job can be retried, and only once. If it was already retried, open the new run and retry that one if it failed too.
- Some failed jobs have no **Retry**, or say they cannot be retried.
- A job that stays **Pending** is waiting for a worker: check that the server is running its workers.
- Jobs that are pending or running update by themselves. Finished jobs move to **Logs**, under **Archives**, after 90 days.
