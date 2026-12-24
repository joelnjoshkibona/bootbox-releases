---
id: create-a-role
title: Create a role
module: Roles
screens: roles
who: Users who can create roles
related: give-a-role-its-permissions, change-a-users-main-role
order: 1
---
A role is a bundle of permissions you can give to several users at once. Every user has one main role for the whole organization (Owner, Admin, Editor or Viewer). A role you create yourself is a custom role: you give it to a user at a location, and it adds to their main role there and at everything under that location.

::: shot route=roles
1 = main [role=tab]:has-text("Custom")  Show only the custom roles
2 = main button:has-text("New")  Start a new role
:::

::: shot route=roles
> click main button:has-text("New")
1 = [role=dialog] input[placeholder="Branch manager"]  Name the role
2 = [role=dialog] [aria-label="Start from"]  Copy the permissions of a role you already have
3 = [role=dialog] button:has-text("Create role")  Make the role
:::

## Steps

1. Open **Roles** from the menu. The **Custom** tab ① shows the roles made in your organization; **Main** shows the four every user holds.
2. Choose **New role** ② (on a phone, **New**).
3. Type the **Role name** ①. It needs at least 2 characters, and no other role may have the same name. Add a **Description** if it helps others see who gets it and what it is for.
4. Under **Start from** ②, choose **Start empty (the dashboard only)**, or choose an existing role to copy its permissions. The copy is made once: later changes to that role do not reach yours.
5. Choose **Create role** ③.

## What happens next

The new role opens on its **Permissions** tab, so you can tick what it needs: see [Give a role its permissions](help:give-a-role-its-permissions). A role starting empty shows the dashboard only until you do.

Nobody holds the new role yet. Give it to a user at a location from the location's **Users** tab: see [Put a user at a location](help:put-a-user-at-a-location). Main roles are never made here; a user's main role is changed on **Users**.
