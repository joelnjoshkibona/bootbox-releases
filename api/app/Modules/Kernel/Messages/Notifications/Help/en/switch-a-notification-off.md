---
id: switch-a-notification-off
title: Switch a notification off for your organization
module: Notifications
screens: notifications
who: Owners and admins, for the whole organization
related: choose-how-notifications-reach-you, choose-your-notifications
order: 4
---
Your organization's notification rules list every notification the platform sends: what it is for, the channels it goes out on, and who else follows it. Switch one off and nobody in your organization gets it; other organizations are not affected.

::: shot route=notifications?tab=rules
1 = main [data-testid="notification-rules"] [role=switch] >> nth=0  Switch a notification off or on
2 = main [data-testid="notification-rules"] li:has-text("Always on") >> nth=0  Sign-in messages are always on
:::

## Steps

1. Open **Notifications** and choose the **Rules** tab.
2. Find the notification, and switch it off ①. It's saved at once.
3. To send it again, switch it back on.

## What happens next

- Sign-in codes and account messages show **Always on** ② and can't be switched off: users need them to get in.
- A notification switched off is not sent at all, by any channel, until it's switched back on. Nothing switched off earlier is sent later.

## On the phone

::: shot route=settings/notification-rules
1 = [data-rule]:has([role=switch]:not([disabled])) [role=switch] >> nth=0  Switch a notification off or on
2 = [data-rule]:has([role=switch]:not([disabled])) > button >> nth=0  Who gets it, and by which channels
:::

1. Tap the menu button at the top left, then **Settings**, then **Notification rules**.
2. Find the notification and tap its switch ①. It is saved at once, for your organization only.
3. To see what it is, who gets it and by which channels, tap the rule ②. It has the same switch.
4. To send it again, tap the switch once more.

> Sign-in and account messages are always on, and their switches cannot be changed.
