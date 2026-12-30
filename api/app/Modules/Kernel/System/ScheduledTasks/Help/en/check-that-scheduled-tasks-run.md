---
id: check-that-scheduled-tasks-run
title: Check that scheduled tasks run
module: ScheduledTasks
area: System
screens: scheduled-tasks, scheduled-run
who: The platform's developer
related: see-and-retry-background-work, send-an-announcement
order: 2
---
The server does some work on a timer, such as clearing out old records or sending an announcement that was set for later. The **Scheduled Tasks** page shows that this work is running. You would open it when something that should happen by itself did not.

::: shot route=scheduled-tasks
1 = main [data-testid=scheduler-ok], main [data-testid=scheduler-stale]  Whether the timer is running
2 = main [data-testid=upcoming-task] >> nth=0  What runs next
:::

## Steps

1. Open **System** in the sidebar, then **Scheduled Tasks** under **Monitoring**.
2. Look at the top ①. A green dot with **Scheduler last ran** means all is well. A warning **The scheduler isn't running** means the server is not starting any task: give whoever looks after the server the line under **Crontab entry**.
3. Under **Upcoming** ②, see when each task runs next and how its last run went.
4. Under **Runs**, find what already ran.

::: shot route=scheduled-tasks
1 = main [role=tablist]  Show only one status
2 = main tbody tr >> nth=0 || main ul li:has(> button) >> nth=0  Open a run
:::

5. Choose **Failed** ① to see only the runs that went wrong. You can also search the runs.
6. Choose a run ② to open it. You see when it started and ended, how long it took, what it wrote under **Output**, and its **Error** if it failed.

## What happens next

This page only shows what ran: you cannot start or retry a task here. A task that failed runs again at its next time, so fix the cause and check that run.

- The top of the page and the **Upcoming** list update every minute.
- If the page also warns that **PHP has no room left for the app's code**, every page is slow because of how the server is set up. Give whoever looks after the server the lines under **php.ini settings**.
- Runs move to **Logs**, under **Archives**, after 90 days.
- Work that a user's action starts, such as an email, is on the [Queue](help:see-and-retry-background-work) page.
