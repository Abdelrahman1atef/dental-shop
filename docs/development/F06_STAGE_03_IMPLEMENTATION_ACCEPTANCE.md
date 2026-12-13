# F06 Stage 3 implementation acceptance evidence crosswalk

**Purpose:** records the evidence visible for the owner-selected implementation line, [PR #3](https://github.com/Abdelrahman1atef/dental-shop/pull/3). This is an evidence crosswalk, not an acceptance decision.

**Authority:** [2026-12-11 bounded Stage 3 implementation authorization](../governance/approvals/OWNER_DECISIONS_2026-12-11_F06_STAGE_3_IMPLEMENTATION_AND_WORKFLOW.md), followed by [2026-12-12 branch-selection direction](../governance/approvals/OWNER_DECISIONS_2026-12-12_F06_STAGE_3_BRANCH_SELECTION.md).

**Evidence snapshot:** review notes observed head `4797716429a398d253e7633b69b40f292848c11f`; PR #3 later reached head `61aa777434a8d69ccce0c29efda01cc363215366` and was merged at `b0d6fa321a586776896232364064779754ef4963` on 2026-12-12. Recorded CI check runs and local results below are source-reported evidence; this port did not independently repeat them.

**Disposition:** merge and branch selection do not establish independent implementation acceptance, owner acceptance, F06 completion or operational readiness. No operational gate is closed.

## Selected workflow and scope

PR #3 implements a count-line dispute model. A dispute is a review state on a count line, not a lot hold: it creates no stock movement, changes no physical quantity or `lots.blocked`, and cannot raise or clear a QC hold. A count with an unresolved dispute cannot close. This is the owner-selected Stage 3 line; the parallel count-dispute lot-hold implementation on `feat/f06-stage3-implementation` is excluded from this port.

The PR covers count and adjustment reads (F06-API-010/011/016/017), maker commands (012/013/014/018), independent checker commands (015/019/020), and count-line dispute operations (021/022). F06-003 remains denied; F06-008 remains deferred; F06-009 remains absent/default-deny. Release, reinspection, reservations, costing, production grants, deployment and successor-stage work remain excluded.

## Evidence crosswalk

| Area | Recorded evidence | Boundary |
| --- | --- | --- |
| Count creation, observations, recount and submission | `F06CountMySqlTest::test_maker_flow_creates_a_count_recounts_and_submits_for_review`; duplicate/malformed observations; missing precondition/grant; stale recount after balance movement. | Recorded PASS for these cases in the PR evidence. Does not prove the full request/filter/permission matrix. |
| Adjustment derivation and posting | `test_adjustment_is_derived_by_the_server_and_posts_one_movement`; `test_a_ledger_that_moved_after_the_request_disputes_instead_of_posting`; `test_a_positive_released_correction_stays_policy_blocked`. | Recorded PASS for the listed cases; not exhaustive across buckets, rejection or fault injection. |
| Count-line dispute | `test_count_dispute_is_raised_and_resolved_without_moving_stock`; `test_stage3_count_lifecycle_smoke`. | Recorded PASS for the listed cases. Dispute evidence upload is not implemented. |
| DTOs and ETags | `F06CountProjectionTest` covers summary/detail shape, line and recount projections, string delta, null links, UTC and aggregate ETags. | Unit-vector evidence only; not the full route, filter or auth matrix. |
| Authorization and independent roles | MySQL maker/checker paths and synthetic preview identity provisioning. | PARTIAL: named synthetic Inventory maker and Stock checker are exercised; not the full role, same-human, cross-role, revocation or evidence-grant matrices. |
| Admin Web | `CountsPanel.test.tsx` has three focused tests for grant-gated reads, dispute request shape/count ETag, and disabling submit for a review count. | PARTIAL: no full UI journey, delayed scope/principal response, multipart transport or browser/rendered evidence. |
| Migration and MySQL | PR checks include Laravel PHP 8.3 and MySQL 8.4 integration. | Recorded CI PASS for those checks. This does not prove every baseline fingerprint, rollback fault point or migration preservation case. |
| CI and local suite reports | At the earlier observed head `4797716429a398d253e7633b69b40f292848c11f`: recorded Laravel/MySQL `48913653103`, Admin `48913649230`, Customer `48913653085`. At the final PR head `61aa777434a8d69ccce0c29efda01cc363215366`: Laravel PHP 8.3 and MySQL 8.4 passed in [run `48921399368`](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/48921399368); Admin and Customer Web passed in [run `48921399326`](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/48921399326). Agent-reported local Laravel: 139/140 pass, one Firebase emulator skip, 3,625 assertions; Admin: 119 pass with three reported pre-existing failures (two DraftCatalog and one DistributorPanel). | Source-reported only. CI and local results are distinct; this port did not independently execute or reclassify them. |

## Remaining limits

- The reported Admin suite had three failures on a clean checkout with Stage 3 work stashed; this record does not independently reproduce them.
- No browser journey or executed Windows launcher/PowerShell evidence is claimed.
- Actual typed-evidence upload transport for dispute resolution is not implemented or evidenced.
- Independent implementation review and explicit owner acceptance remain separate gates. No F06 DONE, deployment, operational readiness or successor-stage authority follows.

## Port boundary

This crosswalk and the 2026-12-11 authorization were transferred from `feat/f06-stage3-implementation`; the 2026-12-12 owner-selection record preserves the later direction. They are submitted together in a standalone records/workflow PR after the owner selected PR #3. The older Stage 3 branch snapshot compared here was `b0bd0521b6a5ee725ecd2fbecc5b791e9c23f221`. They document PR #3 only and do not change or amend PR #3 or its former branch. The alternate branch's count-hold migration, service, routes, UI, OpenAPI and direct hold-FK tests are deliberately excluded because they implement a different dispute model.
