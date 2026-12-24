---
id: see-a-users-page
title: See everything about a user
module: Users
screens: users, user
who: Anyone who can see Users
related: find-records-in-a-list, send-a-reset-link
order: 1
---
Each user has a page of their own. Open it by choosing the user's row on **Users**.

## What the page shows

On a computer you can also choose a user's name anywhere in the app: it opens the page in a window over the screen you are on.

- **Overview**: how to reach the user (email, phone, username), when they were last active, their main role, their primary location and, where the app has it, whether two-step sign-in is on. Anything else your organization keeps about a user appears here as well, and someone who may edit users can change it with **Edit**.
- **Locations**: every location the user belongs to, with their role at each. The primary one is marked.
- **History**: who changed what about this user, and when.

To change a user's main role, or to see the app as they see it, use the buttons on their row on **Users**. **More actions** on their page sends them a link to set a new password, or removes them from the organization.

## On the phone

::: shot route=users
> click button:has-text("Rehema Mrema")
> wait 1000
1 = [data-row="mainrole"]  The user's main role
2 = [data-testid="user-location"] >> nth=0  A location they belong to
3 = [data-testid="user-reset"]  Send them a link to set a new password
4 = [data-testid="user-remove"]  Remove them from the organization
:::

1. Tap the menu button at the top left, then **Users**, and tap the user's row.
2. The top shows the main role, two-step verification and when they were last active, with **Call** and **Email** when there is a phone number or email.
3. Below are the **Main role** ① and how they sign in.
4. Then come their locations ② with the role at each, and their recent activity.
5. At the bottom are **Send a reset link** ③ and **Remove from the organization** ④, when you may use them. A user who has not joined yet also has **Resend invitation** near the top.
