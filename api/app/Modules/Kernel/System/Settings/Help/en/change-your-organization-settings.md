---
id: change-your-organization-settings
title: Change your organization's settings
module: Settings
screens: settings
who: Owners and admins, for the whole organization; other users who can open Settings see it read-only
related: rename-a-status, find-records-in-a-list
order: 1
---
Settings are the choices that apply to everyone in your organization: its name and address, time zone, logo and color, when notifications may wake users, and how strict sign-in is.

::: shot route=settings
1 = main [role=tablist]  One tab for each group of settings
2 = main #w-n, main label:has-text("Organization name")  The organization's name
3 = main #w-s  Its address
:::

## Steps

1. Open **Settings** (under **Configuration** in the menu). Choose a tab ①: **General**, any tabs that your modules add, **Statuses**, **Notifications** or **Security**.
2. Change a value. Each change is saved as soon as you make it (a text box when you leave it): there is no Save button. A message says "Saved". If it cannot be saved, the last value comes back and the reason shows under the box.
3. If the page says "Only owners and admins can change these settings", you can read the settings but not change them.

## General

- **Organization name** ②: shown at the top of the menu and in invitations.
- **Address** ③: the web address of your organization. Changing it asks you to confirm with **Change address**, because links that use the old address stop working. You are then taken to the new address.
- **Time zone**: the one your organization's dates and times follow.
- **Logo** and **Invitation email footer**: shown on sign-in and in invitations. The logo is an image of up to 2 MB; the footer takes up to 400 characters, such as contact details or office hours.
- **Brand color**: pick a color and the whole app recolors at once, for everyone in the organization.

## Notifications

**Quiet hours for SMS and push**: turn it on, then choose **From** and **to** times. Texts and push notifications wait until the window ends. In-app notifications and email still go, and steps marked required ignore quiet hours.

## Security

::: shot route=settings?tab=security
1 = main #w-2fa  Ask everyone for two-step verification
2 = main [aria-label="Sign out after inactivity"]  Sign users out after a time away
3 = main [aria-label="Lock the phone app"]  Lock the phone app after a time away
:::

- **Require two-step verification** ①: users without an authenticator app are asked to set it up before they can continue. The page tells you how many users still need to. A new organization starts with it off. Switching it on signs nobody out: each user meets the setup the next time they open the organization. Users who sign in with Google are never stopped.
- **Sign out after inactivity** ②: 30 minutes, 2 hours or 8 hours, on the website and the phone app.
- **Lock the phone app** ③: Off, or after 1, 5 or 15 minutes away, the phone app asks for a fingerprint or PIN again.

## Statuses

The **Statuses** tab renames, recolors and reorders the statuses of your records: see [Rename, recolor and reorder statuses](help:rename-a-status).

## On the phone

::: shot route=settings
1 = label:has-text("Organization name") input  The organization's name
2 = input#set-slug  Its web address
3 = button:has-text("Time zone")  Its time zone
:::

::: shot route=settings
1 = [role=switch][aria-label="Require two-step verification"]  Ask everyone for two-step verification
2 = [role=tablist]:has-text("30 minutes")  Sign users out after a time away
3 = [role=tablist]:has-text("1 min")  Lock the phone app after a time away
:::

1. Tap the menu button at the top left, then **Settings**. Only Owners and Admins can change these settings.
2. Change the **Organization name** ①, the **Address** ② or the **Time zone** ③. Below them, pick the organization's color.
3. Under **Security**, set **Require two-step verification** ①, **Sign out after inactivity** ②, **Lock the app** ③ and the quiet hours.
4. Each change is saved as soon as you make it (a text box when you leave it). Changing the address asks you to confirm with **Change address**.

> Under the address and time zone, **Notification rules**, **Statuses** and **Locations** open their own pages. The logo and the invitation email footer are changed on the website.
