---
id: invite-a-user
title: Invite a user
module: Users
screens: users
who: Users who can invite users
related: change-a-users-main-role, see-a-users-page
order: 2
---
Invite a user to give them their own sign-in to your organization. You say how to reach them, what their main role is, and where they work. They get a link to set a password and finish signing in.

::: shot route=users
> click main button:has-text("Invite")
1 = [role=dialog] input[placeholder*="+255"]  How to reach them
2 = [role=dialog] [aria-label="Main role"]  What they may do
3 = [role=dialog] button[role=combobox]:has-text("Pick where they work")  Where they work
:::

## Steps

1. Open **Users** from the menu and choose **Invite**.
2. Type their email address or phone number under **Email or phone** ①.
3. Choose their **Main role** ②. Editors do the day-to-day work, Viewers look but do not change anything, and Admins also manage users and settings. Only an owner can make another owner; for anyone else that choice is grayed out. If your organization asks for approval to change a main role, only the Owner can invite an Admin: invite them as an Editor, then [change their main role](help:change-a-users-main-role).
4. Under **Locations** ③, pick where they work. You must pick at least one, and the first you pick is their primary location. Roles that apply at a single location are set later from that location's **Users** tab: see [Put a user at a location](help:put-a-user-at-a-location).
5. Choose **Send invite**.

## What happens next

The invitation goes by email or text message, and a message on the screen says **Invitation sent**. The user sets a password, and turns on two-step sign-in if your organization asks for it, the first time they sign in. Until they do, their row on **Users** shows them as invited.

- If no way to send text messages is set up, you are shown an invitation link instead: choose **Copy link** and send it to them yourself. It works for 7 days.
- If your organization has invitations switched off, the button reads **Add a user**, nothing is sent, and the user chooses **Forgot password** on the sign-in screen to set their password.
- To send an invitation again, open **More** (⋯) on **Users**, tap **Select many rows**, tick the user and choose **Resend the invitation**. It skips anyone who has already joined.
- A half-filled invitation is kept as a draft if you close the window.

## On the phone

::: shot route=users
> click button[aria-label="Invite someone"]
> wait 800
1 = [role=dialog] input[aria-label="Email or phone"]  How to reach them
2 = [role=dialog] [role=tablist]  Their main role
3 = [role=dialog] [role=checkbox] >> nth=0  Where they work
:::

1. Tap the menu button at the top left, then **Users**.
2. Tap the round **Invite someone** button at the bottom right.
3. Type their email address or phone number ① and choose their main role ②. Only an Owner can make another Owner.
4. If you have more than one location, tap where they work ③. The first you tap is their primary location.
5. Tap **Send invite**. The user gets a link to set a password, and shows as **Invited** until then.

> If no way to send text messages is set up for an invitation by phone, you see a link instead: tap **Copy link** and send it yourself. If your organization asks for approval to change a main role, only the Owner can invite an Admin.
