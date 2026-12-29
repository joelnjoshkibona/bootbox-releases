---
id: export-a-list
title: Export a list to Excel, CSV or PDF
module: Exports
screens: users, location, locations, my-jobs, job, report-run
who: Users allowed to export that list
related: find-records-in-a-list, total-and-group-a-report
order: 1
---
A list's **Export** gives you its rows as a CSV file at once. A report exports to Excel, CSV or PDF in the background, so you can keep working while it is made; when it is ready, you get a notification that opens its page, where you download it.

::: shot route=locations
> click main [data-list-row]:has-text("Arusha")
> click main [role=tab]:has-text("Users")
> click main [data-testid=list-more]
1 = [role=menuitem]:has-text("Export")  Export: the list as a CSV file
:::

## Start the export

1. Filter and sort the list the way you want it in the file (see [Find what you need in a list](help:find-records-in-a-list)). The export uses the same rows and columns.
2. Tap **More** (⋯), then **Export** ①. A list downloads its CSV file at once. A report has its own **Export** button: choose Excel, CSV or PDF, and a message says the export has started.

## Download a report's export

::: shot route=my-jobs
> click [data-testid=my-runs-list] li button >> nth=0
1 = main button:has-text("Download")  Download the file
2 = main button:has-text("Run again")  Make it again with the same settings
:::

1. When the notification arrives, open it. You can also find every export under your picture, top right, in **My exports and reports**.
2. Tap **Download** ①. The page also shows the first rows and how many rows the file has.
3. Files are kept for 7 days. After that, tap **Run again** ② to make a fresh one with the same settings.

> If an export fails, its page says so in plain words, with one line for each problem. Fix the causes, then tap **Run again**.

> Changed your mind? Tap **Cancel** on the export's page while it waits or is being made. Nothing is kept, and you can run it again later.
