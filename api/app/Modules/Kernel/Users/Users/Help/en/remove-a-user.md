---
id: remove-a-user
title: Remove a user from your organization
module: Users
screens: users
who: Owners and admins
related: see-a-users-page, change-a-users-main-role, ask-for-approval-to-delete
order: 5
---
When someone stops working with you, take away their access. Their account stays, so they can still use any other organization they belong to, and what they did here stays in the history.

::: shot route=users phone=no
> click main [role=link]:has-text("Rehema Mrema") >> text="Rehema Mrema"
> click main button[aria-label="More actions"]
1 = [role=menuitem]:has-text("Remove from the organization")  Take away their access here
:::

## Steps

1. Open **Users** and choose the user.
2. Choose **More actions**, then **Remove from the organization** ①.
3. Type **YES** and choose **Remove**.

## What happens next

- They lose their access at once, at all of your locations. To take them off one location only, open that location's **Users** tab instead.
- If your organization asks for approval first, the menu says **Request to remove**, and nothing changes until it is approved.
- You cannot remove yourself here. Only an Owner can remove another Owner, and the only Owner cannot be removed: make another user an Owner first.
- To bring them back, invite them again.

## On the phone

::: shot route=users
> click button:has-text("Rehema Mrema")
> wait 1000
1 = [data-testid="user-remove"]  Remove them from your organization
:::

1. Tap the menu button at the top left, then **Users**, and tap the user's row.
2. At the bottom of their page, tap **Remove from the organization** ①.
3. Read what happens and tap **Remove**. Their account stays, and you can invite them again.
4. If your organization asks for approval first, the button says **Request to remove**. Tap it, write a note and tap **Send for approval**. The page then says the removal waits for approval.

> The Owner cannot be removed, and you cannot remove yourself.
