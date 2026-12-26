---
id: add-a-location
title: Add a location
module: Locations
screens: locations
who: Users who can create locations
related: set-where-a-location-is, put-a-user-at-a-location
order: 2
---
Locations are the places your organization works from: branches, warehouses, offices, zones. They sit in a tree under the organization. A new location inherits its users and roles from the location above it (its parent).

::: shot route=locations
1 = main button:has-text("New")  Add a location anywhere in the tree
2 = main button[aria-label^="Actions for"]  Or add one under this location
:::

::: shot route=locations
> click main button:has-text("New")
1 = [role=dialog] input[placeholder="Dodoma Branch"]  Its name
2 = [role=dialog] input[placeholder="DOD-01"]  Its code
3 = [role=dialog] button:has-text("Create location")  Make it
:::

## Steps

1. Open **Locations** from the menu and choose **New location** ① (on a phone, **New**). To add one under a particular location, open its **⋯** menu ② and choose **Add child location**: its parent is then filled in and cannot be changed.
2. Type the **Name** ①, for example Dodoma Branch.
3. Type a **Code** ②, for example DOD-01. It is shown in capitals.
4. Check the **Type**. It starts as Branch; other types are Warehouse, Office, Zone and Company.
5. Choose the **Parent**: the location it sits under. It is required. A location at the top of the tree is an organization, and is made elsewhere.
   If the parent isn't there yet, type its name in the list and choose **+ Create "…"** at its foot (or **+ New location**). Its form opens on top with the name filled in; once you create it, it is chosen as the parent, and what you typed for this location stays. If creating a location waits for approval, the request is sent and the Parent stays empty until it is approved.
6. Choose **Create location** ③.

## What happens next

The new location is active, and opens on its **Details** tab so you can add its address, contacts and opening hours. Set its place on the map as well: see [Set where a location is on the map](help:set-where-a-location-is). Then give users access there: see [Put a user at a location](help:put-a-user-at-a-location).

> A half-filled form is kept as a draft if you close the window. To stop using a location without deleting it, choose **Deactivate** in its **⋯** menu: users keep their roles.
