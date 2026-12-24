---
id: see-the-app-as-another-user-or-role
title: See the app as another user or role
module: ViewAs
screens: users, roles
who: Users with "View as another user"
related: give-a-role-its-permissions, change-a-users-main-role
order: 1
---
**View as** shows you the menus, locations and forms exactly as another user, or anyone holding a role, would see them. Use it to check that a user can reach what they need, or that a role is set up as you meant. It is read-only: nothing you do is saved, and no emails or codes are sent. Each session is written to the audit log with who, what was viewed, the location and how long it lasted.

::: shot route=users
1 = main button[aria-label^="View as "]  View as this user
:::

::: shot route=users phone=no
> click button[aria-label="View as someone"]
1 = [role=dialog] [role=tab]:has-text("A role")  Choose a user or a role
2 = [role=dialog] input[aria-label="Find a user"]  Find the user
3 = [role=dialog] button:has-text("Start viewing")  Start
:::

## See the app as a user

1. Open **Users** and choose **View as** ① on the user's row (on a phone, open the row's actions first). You cannot do this on your own row, or for a user who has been invited and not joined yet.
2. Or choose the eye in the top bar (**View as someone**; on a phone it is in your account menu). In the window, stay on **A user**, find them with **Find a user** ②, choose them and choose **Start viewing** ③. If the user works at several locations, you can pick which one to **Start at location**.

## See the app as a role

1. In the same window, choose **A role**. Pick a **Main role**, and if you want to check a custom role, pick it under **Custom role** and the location it is given at (**At location**). Its permissions apply there and at everything under it.
2. The box under the choices says how many permissions it gives, what it covers and which menus it shows. Choose **Preview role**.

You can also open **Roles**, open a role's **⋯** menu and choose **Preview this role** (a custom role asks for a main role and a location first). The Owner role cannot be previewed.

## What happens next

You land on the dashboard with a bar across the top: **Viewing as** the user's name (or **Previewing role**), with **read-only** beside it. Move around as they would. Choose **Exit** in the bar, or **Exit view** in the top bar, to come back to your own view.
