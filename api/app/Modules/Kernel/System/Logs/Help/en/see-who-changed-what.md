---
id: see-who-changed-what
title: See who changed what in your organization
module: Logs
screens: activity, activity-entry
who: Owners and admins, for their own organization
related: find-records-in-a-list, export-a-list
order: 1
---
Activity is the organization's record of changes: who created, edited or deleted which record, and when. Use it to answer "who changed this?" or "what did it say before?". It shows only your organization.

::: shot route=activity
1 = header input[aria-label^="Search"] || header button[aria-label^="Search"]  Search the activity
2 = main button[aria-label^="Filters"]  Filter by who did it, the kind of record and more
3 = main table tbody tr:first-child || main ul li:first-child button  Open an entry
:::

## Find the change

1. Open **Activity** from the menu (under **System**, then **Monitoring**). The newest changes come first. Each line says who did it, what they did and to which record, with the kind of record and how long ago. Changes the system made itself show **System** as the user.
2. Type a word in the search box ① (on a phone, tap the magnifier first) to find a record's name or a user.
3. Open **Filters** ② to choose who did it or the kind of record. **Sort** puts the lines in order of **When**, **Record type**, **Action** or **Who**.
4. Tap a line ③ to see what changed. Hover over "how long ago" to see the exact time.

## Read an entry

::: shot route=activity
> click main table tbody tr:first-child, main ul li:first-child button
> waitfor [data-testid=activity-entry]
1 = main [data-testid=activity-entry] > :first-child  Who, when, which kind of record and the action
2 = main [data-testid=activity-changes] || main [data-testid=activity-entry] > :nth-child(2)  What changed
:::

1. The top ① names the user, the time, the kind of record and the action (created, updated or deleted).
2. **Changes** ② lists each field that changed, with **Before** and **After**. A field that had no value shows "empty". For a long value, tap **Show full value** to read all of it, and **Hide full value** to fold it again.
3. When an entry has no field changes, such as a creation or a deletion, it shows **New data** or **Data before deletion** instead.
4. Tap **All activity** at the top to go back to the list, with your search and filters as you left them.

> Nothing here can be edited or deleted: the history is there to be trusted. If a screen says "No activity yet", nothing has been changed in your organization.
