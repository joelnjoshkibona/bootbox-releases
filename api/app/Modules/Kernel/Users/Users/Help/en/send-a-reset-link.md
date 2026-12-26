---
id: send-a-reset-link
title: Send a user a link to set a new password
module: Users
screens: users, user
who: Owners and admins
related: see-a-users-page, remove-a-user, reset-a-forgotten-password
order: 4
---
When someone else may know a user's password, or a phone was left signed in somewhere, send the user a link to set a new password. They are signed out everywhere until they set it.

::: shot route=users phone=no
> click main [role=link]:has-text("Rehema Mrema") >> text="Rehema Mrema"
> click main button[aria-label="More actions"]
1 = [role=menuitem]:has-text("Send a reset link")  Send them a link to set a new password
:::

## Steps

1. Open **Users** and choose the user.
2. Choose **More actions**, then **Send a reset link** ①.
3. Read what happens and choose **Send the link**.

## What happens next

- The user is signed out on every device, and can't sign in until they set a new password from the email. The link works once, for 7 days.
- Their page says **Waiting for a new password**, with when the link went out, and **Users** shows the same beside their name. Once they set the new password, it goes.
- **Send the link again** sends a new link; the one sent before stops working.
- If your organization asks for approval first, the menu says **Request to send a reset link**, and nothing changes until it is approved.
- It is not offered on yourself: change your own password in your account. It is shown but can't be chosen, with the reason under it, for a user whose main role is above yours, one who has not joined yet (resend the invitation instead) and one with no email.

## On the phone

::: shot route=users
> click button:has-text("Rehema Mrema")
> wait 1000
1 = [data-testid="user-reset"]  Send them a link to set a new password
:::

1. Tap the menu button at the top left, then **Users**, and tap the user's row.
2. At the bottom of their page, tap **Send a reset link** ①.
3. Read what happens and tap **Send the link**. Their page then says **Waiting for a new password**, and the button says **Send the link again**.
4. If your organization asks for approval first, the button says **Request to send a reset link**. Tap it, write a note and tap **Send for approval**.

> When the button can't be used, the reason is under it.
