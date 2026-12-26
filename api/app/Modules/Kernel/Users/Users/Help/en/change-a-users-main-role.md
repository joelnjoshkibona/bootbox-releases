---
id: change-a-users-main-role
title: Change a user's main role
module: Users
screens: users, user
who: Users with "Manage User Roles"
related: invite-a-user, create-a-role, see-a-users-page
order: 3
---
Every user has exactly one main role for the whole organization: Owner, Admin, Editor or Viewer. It decides most of what they can see and do. Custom roles given at a location add to it, and are not touched when you change it.

::: shot route=users
1 = main [aria-label^="Main role of"]  The user's main role, on their row
:::

::: shot route=users
> click main [data-list-row] >> nth=0 >> .font-medium >> nth=0
> waitfor [data-testid=user-overview]
1 = [data-section=access]  The main role, as shown on the user's page
2 = main [role=tab]:has-text("Locations")  Their locations and the roles they hold there
:::

## Steps

1. Open **Users** from the menu. Find the user with the search box or the list.
2. On their row, choose the role ①. On a computer it is a menu on the row; on a phone it is the role chip under their name.
3. Choose the new role from the list.

## What happens next

The change is saved at once, and a message says **Role updated** and who is now what. The list shows the new role. To check it, open the user's page by choosing their row: the **Access** card ① shows their **Main role**, and the **Locations** tab ② shows the roles they hold at each location. The page only shows the role; it is changed from the list.

> The Owner's role is shown but cannot be changed here, and only an owner can make another user an owner. If you do not see a menu on a row, only a label, you do not have the permission to change roles. In batch mode, rows also show a label.

> Your organization can ask for approval of this change. Then **This needs approval** opens when you choose the role, with the role now and the new one. Choose **Send for approval**: the user keeps their role until the request is approved. While this approval is on, a role cannot be changed from any other form, and only the Owner can invite someone as an Admin: others invite them as an Editor, then change the role here.

To see the app as the user with their new role, use **View as** on their row: see [See the app as another user or role](help:see-the-app-as-another-user-or-role).

## On the phone

::: shot route=users
> click button:has-text("Rehema Mrema")
> wait 1000
1 = [data-row="mainrole"]  The main role on the user's page
:::

::: shot route=users
> click button:has-text("Rehema Mrema")
> wait 1000
> click [data-row="mainrole"]
> wait 800
> click [role=dialog] [data-role="editor"]
1 = [role=dialog] [role=radiogroup]  The main roles to choose from
2 = [role=dialog] button:has-text("Save")  Save the new role
:::

1. Tap the menu button at the top left, then **Users**, and tap the user's row to open their page.
2. Tap **Main role** ①.
3. Tap the new role ①.
4. Tap **Save** ②. A message says **Role updated**, and their page shows the new role.

> An Owner's role is not changed here, and only an Owner can make another Owner. If your organization asks for approval, the button says **Request to save**: the user keeps their role until the request is approved.
