# F14 role permission codes: the specification addition

Status: proposed. Authority: decision `DR-F14-ROLE-CODES-001`, recorded in
`docs/governance/approvals/AGENT_DECISION_DR-F14-ROLE-CODES-001_2026-12-13.md`, on the policy the owner
settled on 2026-12-13 (`ingressevent-01M9REBSKRTE9FGR1WZDY0WG8Y`). That record decides the shape; the policy
is his.

The gap it closes: F14-API-013 assigns `role_ids`, and nothing in the approved contract creates or edits a
role, so "grant this person what their job needs" had no write path.

## Contract

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F14-API-044` | PATCH | /admin/roles/{id} | `{permission_codes:string[]0,reason:s500}` | `Role` — 200 |

`F14-API-044` is the next free id in the F14 range: `F14-API-043` is the retired seeded-price writer, so
nothing is renumbered.

## The personal role

Staff creation (F14-API-009) also inserts one role for that person in the same transaction:

- `code` is `staff-role-<admin user id>`, which is at most 31 characters against `admin_roles.code
  VARCHAR(60)`; deriving it from the id rather than the username is what keeps a 120-character username from
  overflowing the column or colliding on the unique key. `name` is the display name truncated to 120
  characters, because `admin_roles.name` is `VARCHAR(120)` while F14-API-009 accepts 150: the role is a
  label, the account keeps the name in full, and a name the contract allows must not fail the account.
- `permission_codes` starts empty. That is the policy made structural: there is no preset catalogue, and a
  new account holds nothing.
- The assignment row carries `assigned_by` = the owner, which S01 makes `NOT NULL`. The
  `U(admin_user_id, role_id, active_marker)` check is a re-run guard, not a create-time one: the role is new in
  this transaction, so nothing can already hold it, and the check exists for a replayed create.
- The owner's own role is never touched by this path.

## Rules the operation keeps

- Owner only: the current `PERM-21` scope plus the operation's own code, and fresh MFA, because it changes
  what somebody can do.
- `reason` is required and is audited with the before and after codes, so a permission change is always
  explainable. A write that leaves the set as it was records nothing and does not advance the version:
  the comparison is by set, so the same codes in a different order are not a change, and the stored list
  keeps the order the owner sent.
- `If-Match` on the role's `version`. Missing is `428`, stale is `412`. The tag is `"v<version>-<code>"`, the
  two fields `GET /admin/roles` already states, because that list is the only role read here and a
  validator nobody can obtain would guard the write against everybody.
- Each code is validated by **shape** — `PERM-…` or `F<nn>-API-<nnn>` — and stored as given. A malformed
  code is `422`. A well-formed code this build does not read is stored and inert: the session projection
  honours only the codes it already reads, and this endpoint is deliberately not a second list of valid
  codes that could drift from them.
- The affected person's `auth_version` advances and their sessions are revoked, so a grant or a revocation
  takes effect immediately rather than at the next sign-in.
- The owner's own role is refused with `409 OWNER_ROLE_IMMUTABLE`, its own code because `403` on this
  surface already means "the caller lacks the grant" and the two are otherwise indistinguishable from
  outside. S02 line 33 enumerates every approved `409` code, so that row gains this one with the operation.
- Idempotent by `Idempotency-Key`, like every other admin command here, with `409 IDEMPOTENCY_CONFLICT` when
  the same key carries a different body.

## Not covered

F14-API-013 still needs the assignment command itself, and nothing here grants a permission to anybody. The
route, the code and the tests land in the implementation pull request that follows this record; this
document is the record alone and promises nothing about that commit.
