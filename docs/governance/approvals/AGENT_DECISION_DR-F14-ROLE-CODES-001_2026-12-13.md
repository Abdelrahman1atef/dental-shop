# Decision — how a staff account is given permissions (DR-F14-ROLE-CODES-001)

**Date:** 2026-12-13
**Authority:** the owner's answer to the two questions put to him on 2026-12-13, message
`ingressevent-01M9REBSKRTE9FGR1WZDY0WG8Y`, 21:34:04 EET ("اه تمام فى دول"), which settled the policy: a
staff account starts with no permissions, each person is granted only what their job needs, sensitive
administrative permissions stay with him, and there is no preset role catalogue to hand out. The *shape*
below — a personal role per person and one operation that edits its codes — is this record's decision, not
his, confirmed by the main agent on 2026-12-13 22:24 EET. Nothing here spends money or commits the shop to a
third party.
**Closes:** the gap the policy exposed. F14-API-013 (`PUT /admin/users/{id}/roles`) assigns `role_ids`, and
the approved contract has no operation that creates or edits a role, so "grant this person what their job
needs" had no write path at all.

## The rule this departs from

IDENTITY-02 line 288 says "No role CRUD", and the S02 contract has no role-writing row: F14-API-012 reads
roles, F14-API-013 assigns them. The departure is one new operation that edits the permission codes of a
role the owner may edit, and one system act inside staff creation. There is no create-role, rename-role or
delete-role operation, and the owner cannot make a role of his own through this surface.

## The shape

- **Staff creation (F14-API-009)** also inserts one role for that person, in the same transaction, with an
  empty `permission_codes`, and assigns it to them. `code` is `staff-role-<admin user id>`: the id is at most
  20 digits, so the code is at most 31 characters against `admin_roles.code VARCHAR(60)`, and deriving it
  from the id rather than the username means a 120-character username cannot overflow the column or collide
  on the unique key. `name` is the person's display name. The assignment row carries `assigned_by` = the
  owner, which S01 makes `NOT NULL`, and it is inserted only after checking S01's
  `U(admin_user_id, role_id, active_marker)` is not already satisfied.
- **`F14-API-044`** is the one new operation, and its row is in the delta document. It replaces the
  `permission_codes` of one role, and it refuses the owner's own role.

## Two questions the earlier draft got wrong

**Which codes are valid.** The draft said "the union the grant checker reads", which cannot be implemented:
the grant checker is a document audit, while the runtime reads per-feature constants in
`AdminIdentity.php` that mix `PERM-*` codes with operation ids, and there is no single runtime set to
compare against. This record decides the narrower, honest rule: the endpoint validates the **shape** of each
code (`PERM-…` or `F<nn>-API-<nnn>`) and stores what passes, and the session projection continues to honour
only the codes it already reads. A well-formed code this build does not read is stored and inert; a
malformed one is a `422`. That keeps the endpoint from becoming a second, drifting list of valid codes.

**How the refusals read.** Missing `If-Match` is `428`; a stale one is `412`; an unknown field or a malformed
code is `422`; and an attempt to edit the owner's own role is `409 OWNER_ROLE_IMMUTABLE`, with its own code
because `403` on this surface already means "the caller lacks the grant" and nothing outside could tell the
two apart. S02 line 33 enumerates every approved `409` code, so that row gains `OWNER_ROLE_IMMUTABLE`; it
lands with the implementation or with this record, and until it does the code exists only in this document.

## What this does not decide

F14-API-013 itself: the assignment command still has to ship before a person can hold anything but their
personal role. Nothing here grants a permission to anybody. The delta document carries the operation row;
the route, the code and the tests land in the implementation pull request that follows this record, not with
it.
