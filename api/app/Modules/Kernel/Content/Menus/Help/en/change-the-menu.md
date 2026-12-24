---
id: change-the-menu
title: Change the menu
module: Menus
area: Menus
screens: menus
who: The platform's developer
related: see-who-sees-a-menu
order: 1
---
The sidebar's sections and links can be renamed, hidden, reordered and moved without a new version of the app. You would open **Menu Management** to put the pages that users need most at the top, or to take a link out of the way. What you change here applies to every organization.

::: shot route=menus
1 = main button[aria-label^="Reorder "] >> nth=0  Drag to move a menu
2 = main button[aria-label^="Configure "] >> nth=0  Change one menu
:::

## Steps

1. Open **Configuration** in the sidebar, then **Menu Management**.
2. To change the order, drag a menu by its handle ①. You can drag a page onto another parent to move it there. The new order is saved at once, and a message says **Menu order saved**.
3. To change one menu, choose its gear ②.

::: shot route=menus
> click main button[aria-label="Configure Menu Management"]
> wait 600
1 = [role=dialog] #mc-l  Its name in the sidebar
2 = [role=dialog] [role=switch]  Show it or hide it
3 = [role=dialog] button:has-text("Save changes")  Save
:::

4. Change the **Name** ① or the **Icon**.
5. Turn **Show in sidebar** ② off to hide the menu from everyone. The **Configuration** menu cannot be hidden, so nobody locks themselves out.
6. Under **Placement**, choose the **Parent**, the **Position** and, for a page inside a parent, the **Group heading**. Choose **New group…** to type a new heading.
7. For a parent, choose under **Opens as** whether it is a **Dropdown**, a **Panel** or a **Section**, and its **Animation**.
8. For a page or a link, **Required permission** decides who sees it. A parent has none: users see it when they can see any of the menus inside it.
9. Choose **Save changes** ③.

## What happens next

The sidebar uses the change at once on your screen, and other users get it when the app next loads their menu. Hiding or moving a menu does not change anyone's permissions.

- Menus have two levels only: parents stay at the top level.
- On a phone's browser you cannot drag: use the gear to change the parent and the position.
- To find out why a user does not see a menu, [check who sees it](help:see-who-sees-a-menu).
