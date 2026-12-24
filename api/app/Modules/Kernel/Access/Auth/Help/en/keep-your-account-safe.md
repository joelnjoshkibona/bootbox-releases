---
id: keep-your-account-safe
title: Keep your account safe
module: Auth
area: Your account
screens: profile
who: Everyone
related: change-your-password
order: 2
---
Every time you sign in, you type a code after your password. The code comes by email, or from an authenticator app on your phone once you set one up. We also email you after every sign-in, so you know if someone else used your account.

## Continue with Google

If your organization has it on, **Continue with Google** shows under the sign-in form and on your invitation. Choose it and pick the Google account with the email you were invited with: you are signed in at once, with no code, because Google has already checked it is you. A Google account with another email is not let in; ask your administrator to invite that email.

In the phone app it shows under the sign-in form too. Google opens in your phone's browser, and once you pick the account the app opens again, signed in.

## Use an authenticator app

1. Choose your picture at the top right, then **Two-step verification**.
2. Choose **Use an authenticator app**, and scan the QR code with the app on your phone. If you cannot scan it, type the key shown under it into the app.
3. Type the 6-digit code the app shows and choose **Turn on**.
4. Keep the recovery codes somewhere safe. Each one signs you in once if your phone is not at hand. They are shown only this once.

To make new recovery codes, or to go back to codes by email, type your password and choose **New recovery codes** or **Stop using the app**.

## When your organization asks for an authenticator app

An Owner or Admin can ask every user of the organization to use an authenticator app. If you sign in with a password and do not have one yet, **Set up two-step verification** opens before anything else of that organization, with nothing else of it around:

1. Scan the QR code with the authenticator app on your phone, or choose **Copy** and type the key into the app.
2. Type the 6-digit code the app shows and choose **Turn on**. A wrong code says so and empties the boxes: type the new one the app shows.
3. Keep your recovery codes with **Copy** or **Download**, then choose **I have saved them**. The organization opens, at the page you were going to.

Until then you can only **Sign out** or, if you belong to other organizations, **Open another organization**. If the organization starts asking while you are working, the next thing you open shows this page. Signing in with Google counts as two-step, so you do not see it then. While the organization asks for the app, **Stop using the app** is not offered on your profile.

## Trusted devices

When you sign in you can tick **Remember this device for 30 days**, and that browser or phone skips the code until then. Choose your picture, then **Trusted devices** to see them. **Forget** one and it asks for the code next time.

## The email after each sign-in

It says when you signed in, the IP address, where, the browser or phone, and whether it was a trusted device. If it was you, there is nothing to do. If not:

- **Sign this device out** ends that sign-in and forgets the device.
- **It wasn't me** signs out every device, forgets them all, and emails you a link to set a new password.

Both open a page that shows the sign-in and asks you to confirm. Each link works once, for 7 days.

## Set a new password from the email

After **It wasn't me**, or when an administrator asks you to choose a new password, your old password no longer signs you in, and **Forgot password?** cannot help until you have set a new one. Look for the email with the link:

1. Open the link. **Set a new password** opens in your browser, signed in or not.
2. Type your new password twice. The rules under it tick as they are met: the length shown, upper and lower case letters, a number and a symbol.
3. Choose **Set the new password**. You are back on the sign-in page: sign in with the new password.

The link works once, for 7 days. If the page says it has expired or does not work, ask your administrator to send a new link; only the latest one works. On the phone, the link opens in the phone's browser.

## On the phone

::: shot route=profile
1 = [data-row="twoStep"]  How your sign-in code reaches you
2 = [data-row="trustedDevices"]  Phones and browsers that skip the code
:::

::: shot route=profile/two-step
1 = [data-testid="twostep-how"]  By email, or from an authenticator app
:::

1. Tap your initials at the top right to open **Profile**, then **Two-step verification** ①. The page says how your code reaches you now.
2. To use an authenticator app, tap **Use an authenticator app**, then **Open in authenticator app**, or copy the key into the app. Tap **Next**, type the code the app shows and tap **Turn on**.
3. Keep the recovery codes somewhere safe, with **Copy** or **Share**, then tap **I have saved them**. They are shown only this once.
4. Once you use the app, **New recovery codes** and **Stop using the app** are on the same page. Both ask for your password.
5. To see the devices that skip the code, open **Profile**, then **Trusted devices** ②. Tap **Forget** on one, or **Forget all others**, and it asks for the code next time.

> If your organization asks every user to use an authenticator app, you cannot stop using it, and if you do not have one yet the app shows its setup before anything else of the organization.
