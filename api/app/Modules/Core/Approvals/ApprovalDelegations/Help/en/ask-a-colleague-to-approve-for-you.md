---
id: ask-a-colleague-to-approve-for-you
title: Ask a colleague to approve in your place while you are away
module: ApprovalDelegations
screens: delegations
who: Users who can create delegations; Owners and Admins can delegate for anyone
related: approve-or-reject-a-request, read-your-notifications
order: 1
---
While you are away, requests that wait for you should not wait for weeks. You can ask a colleague to approve for you for a set time. They approve with their own name, marked as acting for you, so every decision shows both names. It only counts once your colleague accepts.

::: shot route=delegations
> click main button:has-text("New delegation")
> wait 500
1 = [role=dialog] button:has-text("All request types")  Every kind of request, or choose some
2 = [role=dialog] input#dg-r  Why you are away
3 = [role=dialog] button:has-text("Save delegation")  Send the request
:::

## Steps

1. Open **Delegations** from the menu (under **Approvals**) and choose **New delegation**.
2. Under **Go to**, choose the colleague who will approve for you. (Owners and Admins also choose whose approvals, under **Approvals of**.)
3. Under **For**, keep **All request types** ① or choose only some kinds of request.
4. Choose the dates **From** and **Until** (the end date is required) and, if you wish, a **Reason** ②, such as annual leave.
5. Choose **Save delegation** ③.

## What happens next

- Your colleague is asked, and the delegation shows as **Asked** until they answer. If they decline it shows as **Declined** and nothing changes.
- Once accepted it shows as **Upcoming** until its first day, then **Active**, then **Expired**.
- To stop early, choose **End now** on its row. You, the colleague, an Owner or an Admin can end it.
- When you are the one asked, see [Accept or decline a delegation](help:accept-or-decline-a-delegation).

## On the phone

::: shot route=delegations
> click [data-testid="ask-colleague"]
> wait 800
1 = [role=dialog] button[data-user] >> nth=0  Who approves for you
2 = [role=dialog] [data-testid="ask-until"]  The last day
3 = [role=dialog] [data-testid="ask-send"]  Send your question
:::

1. Tap your initials at the top right to open **Profile**, then **Delegations**.
2. Tap **Ask a colleague** at the bottom.
3. Tap the colleague who will approve for you ①.
4. Choose the dates **From** and **Until** ②, and add **A note** if you wish, such as annual leave.
5. Tap the button at the bottom, which says **Ask** and the colleague's name ③. The delegation shows as **Asked** until your colleague answers, then as **Accepted** or **Declined**. To stop it, tap **End** on its row.

> On the phone, a delegation is for your own approvals and covers every kind of request.
