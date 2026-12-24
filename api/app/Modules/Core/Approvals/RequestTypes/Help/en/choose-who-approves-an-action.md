---
id: choose-who-approves-an-action
title: Choose which actions need approval, and who approves
module: RequestTypes
screens: approval-workflows
who: The Owner, and users who can edit approval workflows
related: ask-for-approval-to-delete, ask-for-approval-to-save, approve-or-reject-a-request, choose-your-notifications
order: 1
---
**Approval workflows** lists everything a user can do to a record, by module: create or change a location, close a task, delete a location, remove a user from a location or from the organization. Switch one on and it waits for sign-off before it runs. Switched off, it runs at once for anyone with the permission. An Owner's own actions always run at once.

::: shot route=approval-workflows
1 = main [data-action] [role=switch]  Switch an approval on or off
2 = main [role=tablist]  See only what needs approval
:::

## Steps

1. Open **Approval workflows** from the menu (under **Configuration**). Search at the top, or choose **Needs approval** ② to see what is on.
2. Switch on the action that should wait ①. It is on at once, and the Owner approves it.
3. To choose others, open the action. For each step, name it and choose **Who can approve**: roles or users, as many as you need. Choose **Any of these** or **All of these**, and set **Approvals needed**. Use **Add step** for more steps and the arrows to put them in order. **Would go to** shows who would receive it at a chosen location.
4. Choose **Applies to**: everything, or only what belongs to a location.
5. Under **Notifications**, choose how approvers are told (in-app always goes; email, SMS or push are optional), whether to remind them and how often. A step can use its own channels with **Override for this step**.
6. Choose **Save workflow**.

## What happens next

- The action's button now says **Request to …** for everyone but the Owner; see [Ask for approval to delete](help:ask-for-approval-to-delete) and [Ask for approval to create or change a record](help:ask-for-approval-to-save).
- While creating or changing records waits, a file of them cannot be imported: the import says so before it starts.
- Requests already open keep the steps they started with, and are still decided when you switch the action off. Its steps are kept for the next time.
- A step that asks for more approvals than there are users who can give them cannot be saved or switched on: add approvers or lower the number, because a requester cannot approve their own request.
- A form that takes a password or a key, such as inviting a user, is never listed, because a request must not keep one. Signing in, a user's own settings and approvals themselves are not listed either, and a user who removes themselves does not wait.
- Approvers are asked in **Approvals**; see [Approve or reject a request](help:approve-or-reject-a-request).
