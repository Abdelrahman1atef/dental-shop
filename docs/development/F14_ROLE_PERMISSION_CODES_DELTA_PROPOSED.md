# F14 role permission codes: the specification addition

Status: proposed. Authority: the owner decisions of 2026-12-13, recorded in
`docs/governance/approvals/OWNER_DECISIONS_2026-12-13_IDENTITY_GRANTS_AND_SECURITY_REVIEW.md`, which lands
with the security review slice (#167). Until that file is on main this record cites it by path.

DEP-018 settles the policy: a staff account starts with no permissions, each person is granted only what
their job needs, and sensitive administrative permissions stay with the owner. The approved contract had no
operation that gives anybody a permission — F14-API-013 assigns `role_ids`, and nothing creates or edits a
role — so the policy had no write path. This document records the addition that closes it. The operation
row, the route and the code land in the same commit as this record; until they do, F14-API-013 stays
closed.

## The addition

| Id | Method and path | Flags | Request | Response |
| --- | --- | --- | --- | --- |
| F14-API-044 | `PATCH /admin/roles/{id}` | A; I,V | `{permission_codes:string[]0, reason:s500}` | `Role` — 200 |

`F14-API-044` is the next free id in the F14 range: `F14-API-043` is retired (the historical seeded-price
writer), so the new row does not renumber anything.

## The personal role

Staff creation (F14-API-009) also creates one role for that person, inside the same transaction:

- `code` is `staff-<username>`, `name` is the display name, and `permission_codes` starts empty. That is the
  policy made structural: there is no preset catalogue, and a new account holds nothing.
- The role is assigned to the person at creation, so the assignment exists before any permission does.
- The owner role is untouched. A staff account can never be given the owner's codes by this path, because
  the owner's own role is not the role being edited.

Why a role per person rather than codes straight on the user: the role row is already the grant container,
every existing grant check reads role codes, and one place per person is what the owner asked for. This
choice is recorded as the agent's engineering decision under the owner's policy, not as his instruction.

## Rules the operation must keep

- Owner only, with the current `PERM-21` scope plus the operation's own code, and fresh MFA: it changes
  what somebody can do.
- `reason` is required and is written to the audit row with the before and after codes, so a permission
  change is always explainable.
- `If-Match` on the role's version; a stale version is refused rather than overwriting a change the owner
  has not seen.
- A code that this build does not know is refused, not stored. The set of valid codes is the union the
  grant checker already reads.
- The affected person's `auth_version` advances and their sessions are revoked, so a grant or a revocation
  takes effect immediately rather than at the next login.
- The owner's own role cannot be edited through this operation: self-escalation is out of scope, and the
  owner's codes are managed by the grant migrations that name them.
- Idempotent by `Idempotency-Key`, like every other admin command here.

## Not covered

F14-API-013 still needs the assignment command itself; this addition only makes the thing it assigns
possible. Nothing in this addition grants a permission to anybody by itself.
