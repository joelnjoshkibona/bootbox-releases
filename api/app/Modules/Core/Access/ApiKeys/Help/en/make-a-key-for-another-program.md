---
id: make-a-key-for-another-program
title: Make a key for another program, and revoke it
module: ApiKeys
screens: api-keys
who: Users who can see, make and revoke API keys
related: give-a-role-its-permissions
order: 1
---
An API key lets another program, such as a script or a nightly sync, use this app as you, with only the permissions you give it. The program sends the key each time it asks for something. A key can never do more than you can: you can only give it permissions you hold yourself.

::: shot route=api-keys
1 = main [data-testid=api-keys-new]  Make a new key
:::

::: shot route=api-keys
> click main [data-testid=api-keys-new]
1 = [role=dialog] input >> nth=0  Say what will use it
2 = [role=dialog] fieldset  Choose what it can do
3 = [role=dialog] button:has-text("Make key")  Make it
:::

## Make a key

1. Open your account menu (your picture, top right) and choose **API keys**. The page lists your keys.
2. Choose **New key** ①.
3. Under **Name** ①, write what will use it, for example Nightly sync, so you know it later.
4. Under **What it can do** ②, tick the permissions the program needs, grouped by module. Only permissions you hold appear. Give as few as it needs.
5. Set **Requests a minute** (60 to start; 600 at most), and, if you want, a date under **Expires**. Without a date the key lasts until you revoke it.
6. Choose **Make key** ③.

The key is shown once, under **Your new key**, with a warning: copy it now, because it will not be shown again. Copy it into the program, then choose **I have copied it**. If you lose it, revoke the key and make another.

## Revoke a key

1. Open **API keys**.
2. Find the key by its name and the first characters of it (**Starts with**), and see when it was **Last used** and when it **Expires**.
3. Choose **Revoke** on its row and confirm.

The key stops working at once and leaves the list. The program using it will be refused until you give it a new key. Revoking cannot be undone.

> Users who may manage everyone's keys see every key in the organization, with the name of the user each one acts as. Everyone else sees only their own.
