# Changelog

## v1.1.1 - 2026-12-24

Follows platform shell kit 2.30.0 and generator contract 18 (unchanged).

**Fixed**

- A product's glossary test no longer fails on Bootbox's own changelog, which a product keeps in `docs/bootbox/` and which names the words v1.1.0 renamed (#273). A product that took v1.1.0 takes `tools/glossary/check.json` from this release.
- The starter check now runs a new product's own convention tests, so a rule that fails in a product is found before a release (#273).

## v1.1.0 - 2026-12-24

Follows platform shell kit 2.30.0. **Generator contract 18** (was 17): the test helpers the generator writes into a module's tests are renamed.

**Changed**

- **User, never member, in the code** (#271). The kit's glossary avoids "member" and "membership" (kit 2.30.0), and Bootbox's glossary check now refuses them and the old names:
  - test helpers `makeMember` → `makeUserIn`, `asMember` → `asUserIn`, `makeMemberRow` → `makeUserRow`;
  - `Organizations::isMember` → `Organizations::hasUser`, `UsersMembership` → `UsersInOrganization` (`applyMembershipFilters` → `applyOrganizationFilters`);
  - `MemberInvitationMail` → `UserInvitationMail` (views `user-invitation`, words `user_invitation`), the rule `MemberOfOrganization` → `UserInThisOrganization`;
  - keys `members_without_2fa` → `users_without_2fa`, `members2fa` → `users2fa`, `view_as_not_a_member` → `view_as_not_in_organization`; the search group `members` → `users` (`?module=users`).
- "This user is already a member of this organization" says "This user is already in this organization" (#271).
- The release tool publishes a release to the public release repository, `joelnjoshkibona/bootbox-releases` (#270).

**For a product made before this release**

Rename the old names in the product's own files (its modules' tests use the helpers), from the product's folder:

```
git grep -lE 'makeMember|asMember|isMember|UsersMembership|applyMembershipFilters|MemberInvitationMail|member[-_]invitation|MemberOfOrganization|members_without_2fa|members2fa|view_as_not_a_member' -- ':!**/vendor/**' ':!**/node_modules/**' | xargs sed -i -E 's/\bmakeMemberRow\b/makeUserRow/g; s/\bmakeMember\b/makeUserIn/g; s/\basMember\b/asUserIn/g; s/Organizations::isMember\b/Organizations::hasUser/g; s/UsersMembership/UsersInOrganization/g; s/applyMembershipFilters/applyOrganizationFilters/g; s/MemberInvitationMail/UserInvitationMail/g; s/member-invitation/user-invitation/g; s/member_invitation/user_invitation/g; s/MemberOfOrganization/UserInThisOrganization/g; s/members_without_2fa/users_without_2fa/g; s/\bmembers2fa\b/users2fa/g; s/view_as_not_a_member/view_as_not_in_organization/g'
```

A product that asks search for the Users group by its key changes `members` to `users` there too. An invitation email still waiting in the queue under the old class name fails: send the invitation again.

## v1.0.1 - 2026-12-24

Follows platform shell kit 2.29.2 and generator contract 17 (unchanged).

**Changed**

- **License:** Bootbox is licensed under the Apache License 2.0 (`LICENSE`, `NOTICE`). Every package's license field says `Apache-2.0`. A product keeps `NOTICE` at its root, and Bootbox's `LICENSE` and `CHANGELOG.md` under `docs/bootbox/`; it chooses its own license (#266).
- **Demo data:** invented addresses (`.example` hosts, `bootbox.uzasystems.com`) and phone numbers (the unallocated `+255 70` range), the same as the kit's. That includes the seeded system and developer accounts' phones. A database seeded before keeps its old values until it is seeded again (#268).
- **Words:** the users list's first column is **User**; the Add and Invite dialogs say "Add a user" and "Invite a user"; two API messages say "doesn't belong to this organization" (#268).

**Fixed**

- A queued email (a sign-in code, for one) no longer fails on a mail connection the server closed while idle, and waits minutes for its next try (#267).
- At phone width, the organization's address field in Settings and the new organization dialog no longer pushes the page sideways (#268).

**.env settings**

- `MAIL_PING_THRESHOLD` (optional, default 10): seconds a mail connection may sit idle before it is checked (#267).

Bootbox's releases, newest first. Each says what changes for a product built from Bootbox: what was added, changed and fixed, new migrations and `.env` settings, and changes of the generator contract (`generator_contract` in `kit.json`). How releases are made: `docs/guide/9-starting-a-product.md`, "Bootbox's releases".

## v1.0.0 - 2026-12-24

The first numbered release. It follows platform shell kit 2.29.0 (decisions P1 to P168) and generator contract 17.

**What a product starts with**

- **Three parts, each a complete project:** the API (Laravel), the web app (Vue), and the phone app (NativePHP), connected or on its own (data on the phone, or synced). A product may take any one of them, or all three.
- **The platform core:** organizations as the top of their own location tree; users, main roles, roles and permissions; locations; sign-in with a password, an emailed code or Google, two-step verification (an organization can require it), trusted devices, sign-in emails with "It wasn't me", and a link to set a new password; approvals on any action, including edits, creations, many records at once and a user's main role; notifications, rules and announcements; reports, imports, exports, trash, menus, the queue and scheduled tasks; logs that are archived, never deleted.
- **Help and guides** for every screen, on the web and the phone, and the developer's guide (`docs/guide/`).
- **Generators** for new modules on both sides (`php artisan bootbox:module`, `npm run make:module`), and the tools to start a product and take Bootbox's later changes (`tools/new-product/new_product.py`, with `--take` and `--migrate`).
- **Checks** run on the developer's machine (`python3 tools/ci/run.py`), and the example product (`tools/examples/`) that every change is tried on.

**Setting up a server**

- `DEVELOPER_EMAIL` is required in the server's `.env`, and the developer account needs its own password: `php artisan bootbox:developer-password` (it asks). A server never keeps the seed file's password: the seed gives a random one, and replaces the published one on a server seeded before. `api/scripts/deploy.sh` keeps the site down until both are set (`php artisan bootbox:developer-password --check`). A server deployed by a hosting panel's own steps runs the command by hand after its first seed.

**For a product made before this release**

- Its `kit.json` has `bootbox_commit` only; the next `--migrate` adds `bootbox_version` when it moves the product to a release.
