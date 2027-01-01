---
id: build-a-chart
title: Build a chart from a report
module: Reports
screens: report, reports
who: Anyone who can open the report
related: total-and-group-a-report, export-a-list
order: 2
---
Every report has a chart above its table. The chart follows the report's filters: filter the report and the chart changes with it.

::: shot route=reports
> click main a[href*="/reports/"], main [data-report-row], main [data-list-row]
> waitfor [data-testid=chart] .highcharts-container
> click [data-testid=chart-says]
> wait 600
1 = [data-testid=chart-builder] [aria-label="Chart type"]  The kind of chart
2 = [data-testid=chart-builder] label:has-text("X axis")  What goes along the bottom
3 = [data-testid=chart-builder] [aria-label="Total of measure 1"]  How the number is counted
:::

## Steps

1. Tap the line above the chart, for example **Size by kind**. The chart's settings open beside the report, or from the bottom on a phone. What you change shows at once.
2. Choose the kind of chart ①: column, bar, line, area, pie, scatter, or one big number.
3. Choose what goes along the bottom ②, for example the branch, or the date by day, week or month.
4. Choose the number to show and how to count it ③: the sum of the totals, the average price, how many records. Add another measure to compare more than one.
5. Optionally split each bar by another field (**Split by**), or show only the top few.
6. Close the settings. Tap **Export** for the chart as a picture (PNG, SVG or PDF) or its numbers as a CSV file.

> Not interested in the chart? Switch off **Show the chart**. Tap **Save** at the top to keep your chart with the report's view, so it is there next time.
