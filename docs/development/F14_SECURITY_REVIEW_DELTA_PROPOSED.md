# F14 security review: controlled delta to S01 `security_reviews`

Status: proposed with the F14-API-018..021 slice. Source decision:
[owner decisions 2026-12-13](../governance/approvals/OWNER_DECISIONS_2026-12-13_IDENTITY_GRANTS_AND_SECURITY_REVIEW.md)
(DEP-038). S01 `security_reviews` remains the source; this records three additions and why each exists.

## Physical schema (effective S01 overlay)

Migration `2026_12_13_000029_create_security_reviews` creates the S01 table — `reviewer_id`, `review_date`,
`status`, `notes`, `suspicious_event_id`, `escalated_at`, `completed_at`, timestamps, and the source's
`U(reviewer_id, review_date)` — and adds:

| Column | Type | Why |
| --- | --- | --- |
| `version` | `INT UNSIGNED NOT NULL DEFAULT 1`, CHECK `>= 1` | F14-API-021 is flagged `V`: completion is a guarded command that must not overwrite a review somebody else already finished. The version is the ETag. |
| `escalation_target_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` | The recipient of an escalation. DEP-038 names the owner, and today it is always the reviewer; the column is the seam a second recipient or a fallback is added through without reshaping the record. |
| `escalation_delivery_state` | `VARCHAR(20) NULL`, CHECK `IN ('queued','delivered','failed')` | F13 has no transport yet. Without a delivery state, a review marked `escalated` reads as if the owner had been told. This slice can only write `queued`. |

Two CHECKs bind status to its timestamps: `escalated_at` is present exactly when the status is `escalated`,
and `completed_at` is present exactly when the review is finished, escalated or not.

## Rules

- A review belongs to its reviewer. Every read and write is scoped to the signed-in owner, so a second
  reviewer added later sees only their own rows.
- One review per reviewer per day is the source's unique key. A repeated create for the same day returns
  the existing review (200); a different body for a recorded day conflicts (409) rather than opening a
  second review.
- Completion requires `If-Match`. A review that carries a suspicious event is escalated, never closed as
  `completed`: DEP-038 says the owner hears about it, and F14-API-021 says an unresolved event is escalated.
- `queued` means recorded and waiting. Nothing in this slice delivers a notification, and no code path
  writes `delivered`.

## Not covered

Retention for this table stays under DEP-017. The incident test that DEP-038 also requires is launch
evidence, not a migration.
