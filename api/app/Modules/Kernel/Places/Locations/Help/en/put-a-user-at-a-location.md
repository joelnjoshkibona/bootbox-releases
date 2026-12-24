---
id: put-a-user-at-a-location
title: Put a user at a location
module: Locations
screens: location
who: Users with "Manage User Roles"
related: add-a-location, create-a-role, change-a-users-main-role
order: 3
---
A user's main role covers the whole organization. Putting them at a location says where they work, and lets you give them custom roles that apply at that location and everything under it. A user at a location above can already reach the locations below it.

::: shot route=locations
> click main [data-list-row] >> nth=0
> waitfor main [role=tab]
> click main [role=tab]:has-text("Users")
1 = main [role=tab]:has-text("Here")  Users here, or reaching here from above
2 = main button[aria-label="Assign user"]  Put a user here
:::

::: shot route=locations
> click main [data-list-row] >> nth=0
> waitfor main [role=tab]
> click main [role=tab]:has-text("Users")
> click main button[aria-label="Assign user"]
1 = [role=dialog] [role=combobox]  Who
2 = [role=dialog] [role=switch]  Make it their primary location
3 = [role=dialog] button:has-text("Assign")  Put them here
:::

## Steps

1. Open **Locations** and choose the location. Open its **Users** tab. **Here** ① lists the users put at this location, **From above** the ones who reach it from a location above, and **All** both.
2. Choose **Assign user** ②.
3. Under **User** ①, choose who. Users already here are not offered.
4. Under **Roles here**, tick any custom roles they should hold at this location. Each shows how many permissions it gives. Leave all unticked to give no extra role. Main roles (Owner, Admin, Editor, Viewer) cannot be given per location: change those on **Users**.
5. Turn on **Make this their primary location** ② if this is where they start after signing in. A user has one primary location; turning it on moves it here.
6. Choose **Assign** ③.

## What happens next

The user is added to the list, with a message that says **User assigned**. They now see this location and everything under it.

To change it later, open the row's **⋯** menu: **Edit roles and overrides** changes their roles here and their primary location (and, for users with permission to manage permissions, grants or denies single permissions at this location only); **Remove from location** takes them off, and they keep their main role and their other locations.

> There is no custom role to tick until one exists: see [Create a role](help:create-a-role).
