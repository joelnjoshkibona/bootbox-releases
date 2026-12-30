---
id: switch-organization-or-start-one
title: Switch to another organization or start one
module: Organizations
screens: orgs
who: Anyone who is signed in
related: invite-a-user
order: 1
---
You can belong to more than one organization. Each has its own users, locations and settings, and your role can differ in each. The organization switcher sits at the top of the menu and shows the one you are in, your role there and its address.

::: shot route=#/ phone=no
> click button[aria-label^="Organization:"]
1 = button[aria-label^="Organization:"]  The organization you are in
2 = [role=dialog][aria-label="Organizations"] [role=option]  Choose another one
3 = [role=dialog][aria-label="Organizations"] button:has-text("Create organization")  Start a new one
:::

::: shot route=#/ desktop=no
> click button:has-text("Menu")
> click button[aria-label^="Organization:"]
1 = button[aria-label^="Organization:"]  The organization you are in
2 = [role=dialog][aria-label="Organizations"] [role=option]  Choose another one
3 = [role=dialog][aria-label="Organizations"] button:has-text("Create organization")  Start a new one
:::

## Switch to another organization

1. Open the switcher ①. On a phone, open the menu first.
2. Choose the organization ②. With more than four, **Find organization** helps you search. On a keyboard, Alt and the number beside it switch at once.

You arrive on the same screen you were on if your role in the other organization may open it, and on the dashboard if not. A message says which organization you are in and what you are there. After you sign in, the organization picker shows the same list; there you can also choose to open the last one you used next time.

## Start a new organization

::: shot route=#/ phone=no
> click button[aria-label^="Organization:"]
> click [role=dialog][aria-label="Organizations"] button:has-text("Create organization")
1 = [role=dialog] #no-n  Its name
2 = [role=dialog] #no-s  Its address
3 = [role=dialog] button:has-text("Create organization")  Make it
:::

1. Open the switcher and choose **Create organization** ③.
2. Type its **Name** ①. The **Address** ② is filled in from the name, after the web address you open the app at. You can change it; it is checked as you type, and if it says it is already used, try another.
3. Pick a **Brand color**, then choose **Create organization** ③.

You become its owner and are taken into it. It is separate from your other organizations: it starts with no users but you, so invite your team from **Users** (see [Invite a user](help:invite-a-user)). The option is not there while you are viewing the app as someone else.
