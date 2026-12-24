---
id: give-a-role-its-permissions
title: Give a role its permissions
module: Roles
screens: role, roles
who: Users with "Create and edit roles"
related: create-a-role, see-the-app-as-another-user-or-role
order: 2
---
A role's permissions say what the users who hold it can see and do. You tick them on the role's **Permissions** tab, check the change, and save it once. Everyone who holds the role gets the change on their next request.

::: shot route=roles
1 = main [data-list-row]:has-text("Editor")  Open a role
2 = main button[aria-label="Actions for Editor"]  Or go straight to its permissions from here
:::

::: shot route=roles
> click main [data-list-row]:has-text("Editor")
> click main [role=tab]:has-text("Permissions")
> waitfor main [aria-label^="Toggle all"]
> click main section ul li label
1 = main input[placeholder="Search permissions"]  Find a permission
2 = main [aria-label^="Toggle all"]  Tick a whole module
3 = button:has-text("Save changes")  Save what you ticked
:::

## Steps

1. Open **Roles** and choose the role ①. Or open the row's **⋯** menu ② and choose **Permissions**.
2. On the **Permissions** tab, the permissions are grouped by module. Tick a permission to give it. Use **Search permissions** ① to find one, or the **All**, **Applied** and **Not applied** buttons to see only some. The tick beside a module's name ② gives or takes away all of its permissions.
3. Your ticks are only staged. A bar at the foot of the screen says how many you added and removed, and how many users it affects. Choose **Save changes** ③ to apply them, or **Discard** to start over.

## Good to know

- The **Menus** tab shares the same staged ticks. Ticking a menu's item gives the permission behind it, and the menu above it shows as soon as one item under it is ticked.
- To start from another role's set, open the role's **⋯** menu and choose **Copy permissions from…**. It replaces every tick with that role's, and nothing is saved until you choose **Save changes**.
- Leaving the screen with unsaved ticks asks whether to save, discard or stay.
- The Owner role always has every permission and cannot be changed. If you cannot edit roles, the tab is read-only and says which permission you need.
- To see the result, view the app as someone with this role: see [See the app as another user or role](help:see-the-app-as-another-user-or-role).
