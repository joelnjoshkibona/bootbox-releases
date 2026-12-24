# 6 · Optional modules

Every Core feature can be switched off per product, in `api/.env` (read by `api/config/modules.php`). Kernel modules (sign-in, access, the organization and what every module uses) have no switch.

| Switch | Modules | Default | When it is off |
| --- | --- | --- | --- |
| `MODULE_APPROVALS` | RequestTypes, RequestTypeSteps, Requests, RequestItems, RequestApprovals, ApprovalDelegations, ActingAs | **off** | |
| `MODULE_REPORTS` | Reports, Imports | on | A batch action runs at once instead of in the background; there is no import |
| `MODULE_ANNOUNCEMENTS` | Announcements | on | |
| `MODULE_PHONE_RELEASES` | PhoneReleases, PhoneReleaseChangelogEntries | on | |
| `MODULE_CALENDAR` | Calendar | on | |
| `MODULE_DASHBOARD` | Dashboard | on | The organization opens on the first page its menu offers |
| `MODULE_INVITATIONS` | UserInvitations | on | Add user makes an active member and sends nothing; they set a password with Forgot password (or sign in with Google when it is on) |
| `MODULE_API_KEYS` | ApiKeys | on | The user menu has no API keys |
| `MODULE_OFFLINE` | Sync | on | The phone app cannot use sync mode (`new_product.py` refuses `--data-mode sync --offline off`) |
| `MODULE_VIEW_AS` | ViewAs | on | No View as on Users, a location's Users tab or Roles |
| `MODULE_WARDS` | Wards | **off** | A location's form and page have no ward (the Wards module adds it through a declaration, chapter 2) |

Nothing in Kernel names a Core feature (chapter 2, "Imports go one way"), so a switched-off feature leaves no gap: Kernel asks its contracts, which answer "feature absent" (nobody acts on anyone's behalf, nobody previews a role, nothing is sent, nothing waits for an approval), and its declarations are not read.

A switched-off module **keeps its tables** (every module's migrations always run, so turning it on later needs no migration step) and leaves everything else: its routes, menu links, search entry, scheduled jobs, seeder, commands and providers. The demo data skips approvals when they are off.

The web app learns which features are on from the profile (`features` in `GET /profile`) and asks `auth.feature('view_as')` before it offers one; a feature the profile does not name counts as on.

A product module can join a switch with `"switch": "<name>"` in its `module.json` and an entry in `config/modules.php`. A module that should never load is `"enabled": false`.

`--migrate` reports a switch whose default changed since the product's Bootbox commit: a product that does not set it in `api/.env` changes with it (a product that uses wards sets `MODULE_WARDS=true`).

`tests/Conventions/ModulesSwitchTest.php` holds this: every Core module has a switch, and each switch's default is the one above. A module's own tests skip when it is switched off, and a test elsewhere that leans on a feature says so with `$this->needsModule('Reports')`. The local CI job `api-features-off` runs the whole API suite with every switch off.
