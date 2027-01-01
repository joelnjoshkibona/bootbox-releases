# The Bootbox guide

Bootbox is the starter every product on the platform begins from: an API, a web app and a phone app that already do what
every product needs, so a product builds only what is its own. This guide shows how to use it fully: what it gives you,
how to start a product from it, and how to build each part on it without building the platform again.

The design and the decisions behind it live in the [platform shell kit](https://github.com/joelnjoshkibona/platform-shell-kit);
Bootbox is them, built. A number in brackets, such as (P83), names the kit decision behind a rule. The guide always says
what the rule is, so you never need to open the kit to follow it.

## What Bootbox gives you

| A product gets | So it doesn't build | Where |
| --- | --- | --- |
| **Sign-in and accounts**: password and email codes, Google, two-step, sessions, confirmed email and password changes | its own sign-in | [5](5-access.md), [14](14-platform-modules.md#access) |
| **Organizations, users, roles and locations**: every record belongs to an organization; roles give permissions; a user reaches the locations they are assigned to and the ones below | its own access rules | [5](5-access.md), [14](14-platform-modules.md#users) |
| **A module per thing it manages**: a folder that registers itself (routes, tables, permissions, menu entry, search, tests), made by `php artisan bootbox:module` and `npm run make:module` | the wiring | [2](2-layout-and-auto-registration.md), [3](new-module.md) |
| **Lists**: search, filters, sort, saved views, counts, bulk actions, CSV export, import, reports | list screens and their endpoints | [7](7-lists-and-responses.md) |
| **Records**: details pages with tabs, links between records, drafts, files and pictures, statuses and workflows, trash, the history of every change | record screens | [3](new-module.md), [14](14-platform-modules.md#system) |
| **Approvals**: requests that go through steps before an action runs, delegation, acting for another user | an approval flow | [6](6-optional-modules.md), [14](14-platform-modules.md#approvals) |
| **Messages**: notifications in the app, by email and on the phone, announcements to many users at once | its own messaging | [12](12-emails.md), [14](14-platform-modules.md#messages) |
| **Work pages**: the dashboard, the calendar of every dated record, reports | overview pages | [14](14-platform-modules.md#work) |
| **The phone app**: the same modules on a phone, connected, on the phone alone, or offline with sync; updates and releases | a second app | [10](10-phone-app.md) |
| **Running it**: logs and their archive, the queue, scheduled tasks, settings, translations (English and Swahili), help articles, deployment | operations | [4](4-translations.md), [11](11-deploying.md), [14](14-platform-modules.md#system) |
| **Its look**: the kit's components and the product's mark, colors, icons and splash | a design system | [13](13-branding.md) |

Optional modules are switched on or off per product ([6](6-optional-modules.md)). Chapter 14 lists every platform module:
what it does, its screens, its data, and how a product uses it.

## From start to ship

1. **Run Bootbox** and look around as the demo users ([1](1-getting-started.md)).
2. **Learn where things live** and how a module is found without a registry ([2](2-layout-and-auto-registration.md)), and
   **what the platform already does** ([14](14-platform-modules.md)).
3. **Start the product** with `python3 tools/new-product/new_product.py`: its parts, name, switches, and its own records
   (plan, tracker, decision log, build guide) and background agents ([9](9-starting-a-product.md)).
4. **Have it approved, then plan a step** ([9](9-starting-a-product.md#the-products-records)): workflow, rough data,
   prototype, detailed design and the owner's review come first. Each step in the product's
   `docs/IMPLEMENTATION_PLAN.md` then has its design and data first, the rule that proves it, and what users can do.
5. **Build it as modules** ([3](new-module.md)): who may reach it ([5](5-access.md)), its words in English and Swahili
   ([4](4-translations.md)), its lists ([7](7-lists-and-responses.md)), its emails ([12](12-emails.md)), its phone screens
   ([10](10-phone-app.md)).
6. **Check it**: the tests of what changed while you work, the check groups it touches before you merge
   ([8](8-tests.md)).
7. **Brand it** ([13](13-branding.md)) and **deploy it** ([11](11-deploying.md)).
8. **Take Bootbox's later changes** as they come ([9](9-starting-a-product.md#taking-bootboxs-later-changes)).

## The chapters

| # | Chapter | Read it when |
| --- | --- | --- |
| 1 | [Getting started](1-getting-started.md) | You run Bootbox (or a product made from it) for the first time |
| 2 | [Layout and auto-registration](2-layout-and-auto-registration.md) | You want to know where things live and how modules are found (there is no registry file) |
| 3 | [Creating a module](new-module.md) | You add something to a product: tasks, tickets, projects… |
| 4 | [Translations](4-translations.md) | You add or change any text a user reads |
| 5 | [Who reaches what](5-access.md) | You add permissions, roles, or anything scoped to a location |
| 6 | [Optional modules](6-optional-modules.md) | A product turns Approvals, Reports, Announcements or Phone releases on or off |
| 7 | [Lists and the API's answers](7-lists-and-responses.md) | You write a list, a filter or a client call |
| 8 | [Tests and CI](8-tests.md) | Before every pull request |
| 9 | [Starting a product](9-starting-a-product.md) | You begin a new product (worked example: Example Tasks) |
| 10 | [The phone app](10-phone-app.md) | You add phone screens or ship the app |
| 11 | [Deploying to a server](11-deploying.md) | You put a product on a server, or update one |
| 12 | [Emails](12-emails.md) | You add or change an email the platform sends |
| 13 | [Branding a product](13-branding.md) | You give a product its mark, icons, splash and sign-in panel |
| 14 | [The platform's modules](14-platform-modules.md) | Before you build something: the platform may already do it |

The short version of the rules is in [`CLAUDE.md`](../../CLAUDE.md).
