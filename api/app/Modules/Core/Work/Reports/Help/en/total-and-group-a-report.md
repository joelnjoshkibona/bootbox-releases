---
id: total-and-group-a-report
title: Total and group a report
module: Reports
screens: report, reports
who: Anyone who can open the report
related: build-a-chart, export-a-list, find-records-in-a-list
order: 1
---
A report is a list with totals. You choose its columns, which ones stay pinned on the left, how each number column is totalled, and whether rows are gathered into groups.

::: shot route=reports
> click main a[href*="/reports/"], main [data-report-row], main [data-list-row]
> waitfor [data-testid=report-panel-open]
> click [data-testid=report-panel-open]
> click [data-testid=panel-table]
> wait 600
1 = [data-testid=table-settings] label:has-text("Group by")  Group rows by a field, with subtotals
2 = [data-testid=columns-list] li:first-child  Show, order, pin and total the columns
3 = [data-testid=table-settings] [aria-label="Totals of every matching row, above it"]  Totals of every row the filters match
4 = [data-testid=table-settings] [aria-label="Totals of this page, under the table"]  A totals row for the rows on screen
:::

## Steps

1. Tap **Chart and table** (the gear on a phone), then **Table**.
2. Under **Group by** ① choose a field, for example **Branch**. Each group shows how many rows it has and their subtotals; tap a group to fold or unfold it. **Grouped by branch** shows above the table; tap its × to stop grouping.
3. Under **Columns** ② tick the columns you want, move them up or down, pin them so they stay on the left while you scroll, and choose each number column's total: sum, average, count, smallest or largest.
4. Switch on **Totals of every matching row** ③ to see, above the table, the totals of everything your filters match, on every page.
5. **Totals of this page** ④ adds a row under the table with the totals of the rows on screen.

> The table's header, pinned columns and totals row stay in place while you scroll. Tap **Save** at the top to keep all of this in the view you opened, or save it as a new view for you or for your team.
