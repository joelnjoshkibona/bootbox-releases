---
id: open-another-records-tab
title: See another record's tab without leaving your page
module: Lists
screens: request, location, role
who: Anyone who can open that record
related: find-records-in-a-list
order: 2
---
A link to another record opens that record in a window over your page, so you can look something up and come straight back. It opens on the record's **Overview**, or on the tab the link names.

::: shot route=users phone=no
1 = main a[data-opens=dialog]  Opens the user's location, over this page
:::

## Steps

1. Tap a link with the window icon ①. On **Users**, a user's location opens over your page, on its **Overview**.

::: shot route=users phone=no
> click main a[data-opens=dialog]
1 = [data-testid=app-dialog] header [role=tablist]  The record's other tabs
2 = [data-testid=dialog-footer] button:has-text("Close")  Back to your page
3 = [data-testid=dialog-footer] button:has-text("Open full page")  Go to the record itself, on this tab
:::

2. Switch to another of its tabs ① if you need to. A link inside opens another window on top; each one closes on its own.
3. Tap **Close** ② (or press Esc, or the phone's Back) to return to your page, exactly as you left it.
4. Tap **Open full page** ③ to go to the record itself, on the same tab. Back brings you back.

> The window only closes with its buttons, never by tapping outside it, so you can't lose your place by accident.

> A few kinds of record (an approval request, for example) open a short preview at the side instead, with **View full page**.

> A name with a lock is a record you can't open: point at it to see why (you don't have permission, or it is outside your locations). A name struck through with **Deleted** is in the Trash, and **No longer exists** means the record is gone.

> If a shared link or a button leads to records your role doesn't include, a message says **You can't open this** and nothing opens. Ask an Owner or Admin of your organization.
