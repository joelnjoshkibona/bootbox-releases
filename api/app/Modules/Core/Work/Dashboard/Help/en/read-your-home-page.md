---
id: read-your-home-page
title: Read your home page
module: Dashboard
screens: dashboard
who: Every signed-in user; the figures and cards you see depend on what you may open
related: find-records-in-a-list
order: 1
---
The home page is the first page you see after signing in. It greets you, names the organization you are working in, and shows what needs you today: cards for the things waiting on you, and figures for the organization.

::: shot route=#/
1 = main [data-testid=dashboard] :text-matches("Good (morning|afternoon|evening)")  Your greeting
2 = main [data-testid=dashboard] :text-is("Users")  A figure: how many users are active
:::

## Steps

1. Sign in, or choose **Dashboard** at the top of the menu. The line above your greeting ① is the organization you are in.
2. Look at the cards under the greeting first. **Waiting for you** lists what is waiting for your approval; tap one to open it. **Asked of you** shows a colleague who asked you to approve for them: choose **Accept** or **Decline**. A card is there only when something needs you.
3. Read the figures below the cards. **Users** ② shows how many users are active and how many joined this week. **Roles** shows how many roles the organization has. **Notifications waiting** shows how many are waiting to be sent and how many failed. Your product may add figures of its own.
4. Tap a card's row to go straight to the work. To see a whole list, open it from the menu.

You see a figure only if you may open the list behind it, so two users can see different figures on the same page. When a user views the organization as someone else, the line above the greeting reads "As" followed by that name.
