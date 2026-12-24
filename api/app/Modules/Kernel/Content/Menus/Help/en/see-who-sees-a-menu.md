---
id: see-who-sees-a-menu
title: See who sees a menu and give access
module: Menus
area: Menus
screens: menus
who: The platform's developer
related: change-the-menu, give-a-role-its-permissions, see-who-holds-a-permission
order: 2
---
**Menu Management** shows which menus a role or a user sees, and can give the permission that is missing. You would open it when a user says a page is not in their sidebar.

::: shot route=menus
> click [aria-label="Check access for"]
> click [role=option]:has-text("Viewer")
> wait 800
1 = main [aria-label="Check access for"]  Pick a role or a user
2 = main button:has-text("Stop checking")  Stop checking
3 = main button[aria-label^="Configure "] >> nth=0  Open a menu to give access
:::

## Steps

1. Open **Configuration** in the sidebar, then **Menu Management**.
2. Under **Check access for** ①, pick a role or a user. A line says how many of the top menus they see, and each menu is marked **Sees** or **Hidden**.
3. Choose the gear ③ of a hidden menu. Under **Access** it says whether they can see it.
4. Choose **Grant access**, if it is offered.
5. For a user, choose **Add to the role** to give it to everyone with their role, or **Give only** followed by their name, with a **Reason** if you want to note one. For a role, it is added to the role. The **Owner** role is locked.
6. Choose **Grant 1 permission** at the bottom (the button says how many you are giving).
7. When you are done, choose **Stop checking** ②.

## What happens next

The permission is given and the menu is marked **Sees**. It lets them use what the permission covers, not only see the link. A permission given to one user stays with them even if their role changes. If a change to a role needs approval, the app says so and nothing changes until it is approved.

- The **Who sees it** column lists the roles that see each menu, without checking anyone.
- A menu marked **Off** is hidden from everyone, whatever their permissions. See [Change the menu](help:change-the-menu).
