# Effective S01 v1.2 database authority

Read the original [S01 v1.1](../01_Database_Design_and_Rules_PROPOSED.md) physical inventory together with [S02 §2](../02_API_Design_and_Rules_APPROVED.md), [S03 §11](../03_Laravel_Backend_Architecture_and_Rules_APPROVED.md) and [S05 §3](../05_Final_Technical_Review_and_Agent_Rules_APPROVED.md). Apply the controlled corrections in that order, retaining the source schema and evidence. An affected open decision blocks its migration.

## Physical overlays

Use the field definitions, cardinalities, indexes and lifecycle constraints in S01 §§3–5 for unchanged entities. Apply these controlled overlays before deriving DDL.

| Authority | Affected physical mapping |
| --- | --- |
| S02 R01–R05, S03 G01/G02/G07 | Use existing scoped public and line identifiers and lossless BIGINT handling. Keep exact money and cost scales and separate lifecycle axes. The encrypted quote stays outside the physical schema. |
| S02 R06–R08, S03 G09/G10 | Include exception reservations in the protected sum. Add append-only pick reversals and versions on the named mutable aggregate roots. Keep FEFO selection independent of numeric lock ordering. |
| S02 R09/R10, S03 G05/G06 | Preserve exact approval subject version/hash and the unique idempotency scope and posting keys. Use the aggregate for ETag checks. Retain safe replay state and verify current grants before replay. |
| S02 R11–R13, S03 G11/G12 | Preserve the typed finance adjustment draft mapping and append-only history. Gate return mismatch intake, allocation reversals and active bundle/campaign effects until the required evidence is approved. |
| S02 R14/R15, S03 G08 | Apply PO-line provenance FKs with the approved submit/commit guards. Scope provider inbox uniqueness by kind, provider, merchant and event. Apply the durable lease fields and indexes only to the approved tables. |
| S02 R16/R17, S03 G03/G04/G13/G14 | Add the approved customer auth version in its migration slice. Require separate principals, strict validation and verified evidence. Keep verification, recovery, MFA and affected stock corrections gated. |
| S02 R18, S05 R10/R11/R14 | Preserve allocations and revisions. Retain typed reversal evidence, actual-lot custody and loss-budget design as affected gates. |
| F06 lotless receipt migration `2026_12_13_000007` | Supersedes the original S01 `receipt_lines.lot_id NOT NULL`: use `BIGINT UNSIGNED NULL REFERENCES lots(id) ON DELETE RESTRICT`. Batch-tracked receipt lines have a lot; untracked receipt lines have NULL. The existing unique key still prevents reuse of a non-null lot and permits multiple NULLs. |
| [F02 pilot catalogue pricing](../development/F02_CATALOG_PRICE_EDITOR_CONTROLLED_DELTA_PROPOSED.md#physical-schema-effective-s01-overlay) | Adds nullable `skus.compare_at_price` and append-only `receipt_pricing_costs` with restricted receipt, evidence and actor references. See linked DDL and rules for both cost bases. |
| [F14 security review delta](../development/F14_SECURITY_REVIEW_DELTA_PROPOSED.md) | Adds S01 `security_reviews` with `version` for the guarded completion, plus `escalation_target_admin_id` and `escalation_delivery_state` so an escalation records where it is going and that it is only queued until F13 exists. DEP-038 names the owner as the only recipient (owner decision `ingressevent-01M9REBSKRTE9FGR1WZDY0WG8Y`, 2026-12-13); see the linked delta for the DDL and rules. |
| Order reference `2026_12_13_000032` | **His decision**, in his words: "اه خلى الرقم صغير و معبر" (`ingressevent-01M9RN21THNBXJW21MYT82P2GC`, 2026-12-13 23:31:05 EET). **The shape he was told**, in the agent reply he answered to (`chatevent-01M9RN27DK0000000000000000`, 23:31:11 EET): six characters, no letters that get confused on the phone such as O, 0, I and 1, the ULID kept inside the system, shown everywhere the customer looks, and accepted by admin search. **What this slice fills in beyond that reply**, as the agent's implementation detail confirmed by the reviewer: the alphabet `23456789ABCDEFGHJKMNPQRSTVWXYZ`, which also drops L and U - L reads as 1, and without U a random string cannot spell something unfortunate; the fixed `ORD-` prefix rather than a date segment; and nullable `orders.legacy_order_number` (unique) holding the value each order showed before, so a reference already handed to a customer still resolves. `U(order_number)` stays and the generator checks the table before use. If he disputes the format, this row is the line between what he decided and what we read into it. |

## Migration dependencies

1. Inventory the tables and keys from the physical inventory and overlay the correction register before writing each slice.
2. Start each slice with its referenced principals and evidence, then roots, then owned details and append-only records. For example, identity and evidence precede buyer eligibility; distributors, SKU and evidence precede PO-line provenance; pick rows precede reversals; and finance entries and approval/evidence roots precede finance adjustment references.
3. Add cyclic or self-referencing foreign keys after their endpoints exist. Keep historical references restricted and verify both clean installation and upgrades on MySQL.
4. Exercise constraints, transaction boundaries and ordered concurrent locks on independent connections before approving the slice.

Executable consolidated DDL remains open. Resolve contradictions through the controlled register and keep gated schema out of migrations.

## IDENTITY-01 physical definitions

Apply the S01 §4 physical inventory with S02 R08 and S03 G03/G04 and G01.
This definition covers four tables. All use an unsigned BIGINT auto-increment
primary key `id` and non-null `created_at` and `updated_at` DATETIME(6).
Timestamps are server-supplied with no database default. Non-null fields below
have no default unless listed. Nullable fields default to NULL unless generated.

| Table | Other columns | Constraints and indexes |
| --- | --- | --- |
| `customers` | `mobile` VARCHAR(20) NOT NULL; `public_id` CHAR(26) NOT NULL; `email` VARCHAR(254) NULL; `display_name` VARCHAR(150) NULL; `password_hash` VARCHAR(255) NULL; `locale` VARCHAR(40) NULL; `status` VARCHAR(40) NOT NULL; `version` and `auth_version` INT UNSIGNED NOT NULL DEFAULT 1 | Unique mobile and public ID. Normalize mobile before storage. CHECK locale IN ('ar','en'), status IN ('active','disabled'), and each counter >= 1. |
| `admin_users` | `username` VARCHAR(120), `display_name` VARCHAR(150), `password_hash` VARCHAR(255), `status` VARCHAR(40), all NOT NULL; `last_login_at` DATETIME(6) NULL; `version` and `auth_version` INT UNSIGNED NOT NULL DEFAULT 1 | Unique username. CHECK status IN ('active','disabled') and each counter >= 1. |
| `admin_roles` | `code` VARCHAR(60), `name` VARCHAR(120) and `permission_codes` JSON, all NOT NULL; `version` INT UNSIGNED NOT NULL DEFAULT 1 | Unique code. CHECK version >= 1. Approved grants and role seed contents remain gated. |
| `admin_role_assignments` | `admin_user_id`, `role_id`, `assigned_by` BIGINT UNSIGNED NOT NULL; `revoked_by` BIGINT UNSIGNED NULL; `assigned_at` DATETIME(6) NOT NULL; `revoked_at` DATETIME(6) NULL; `active_marker` TINYINT GENERATED ALWAYS AS (IF(revoked_at IS NULL,1,NULL)) STORED NULL | RESTRICT deletion of referenced admin user, role, assigning admin and revoking admin. Unique (admin_user_id, role_id, active_marker). Index (admin_user_id, revoked_at). MySQL supplies any required supporting FK index not covered by these keys. |

Use the S01 §1 InnoDB, UTC and strict-mode rules. Preserve exact comparison for
case-sensitive identifiers and hashes under the effective collation policy.
The environment-wide MySQL and text-collation pins require compatibility evidence.
Assignment FKs use MySQL's default restrictive update behavior.

Create the two principals and roles before assignments. The unique key admits
one active assignment per admin and role and multiple revoked rows with NULL
markers. Preserve historical rows. The customer hash and display-name nullability
come from S01 §4. Credential requirements and session storage remain gated.

Before affected migrations, verify clean install and upgrade in isolated MySQL,
unique normalized mobile and public ID, unique username and role code, missing
defaults, allowed statuses/locales, independent positive version counters, restricted
FKs, repeated revoke/reassign history, and lossless reads at the unsigned BIGINT
maximum. DEP-017, DEP-018 and DEP-022 remain open.

## IDENTITY-03 customer identity delta (approved 2026-12-06)

Migration `2026_12_06_000001_create_customer_identity_tables.php` is the
controlled implementation delta for the customer mapping and Web session
boundary. It preserves local customer primary/public IDs and existing
ownership references. `customers` stores required case-sensitive
`firebase_project_id`/`firebase_uid`, a required verified identity email with
case-insensitive canonical uniqueness, required normalized contact mobile
with a non-unique lookup index, nullable UTC `auth_valid_after`, and existing
status/locale/version/auth-version fields. It has no customer password storage;
AdminUser password fields are unchanged. The migration also creates isolated
server-side customer Web session and identity-scoped idempotency records.
Historical customer-row upgrades remain a controlled gate; no Firebase UID is
fabricated and existing commercial records are not reassigned. See actual
MySQL evidence in [TEST_EVIDENCE](../development/TEST_EVIDENCE.md).

## F07 Stage 1 procurement evidence and quote delta (DR-F07-PROC-001, synthetic only)

The owner-approved, bounded synthetic migration `2026_12_08_000002_create_procurement_quote_tables` adds canonical `distributor_quotes` and the narrow `procurement_evidence_staging` association. This is not production migration authorization and does not close DEP-017 or any operational gate.

`distributor_quotes` uses unsigned BIGINT `id`, `distributor_id`, and `sku_id`; `unit_cost DECIMAL(18,6)`; `currency CHAR(3)` constrained to EGP; `quote_date DATE`; nullable `valid_until DATE`; `pack_basis VARCHAR(180)`; nullable restricted `terms_document_id` and `quality_document_id`; and DATETIME(6) timestamps. It has RESTRICT FKs to distributors, SKUs and typed evidence; a composite `(sku_id, quote_date, distributor_id)` lookup index; nonnegative cost, EGP, pack-basis length and date-order checks. Quotes are append-only.

`procurement_evidence_staging` associates one immutable `document_evidence` row to a one-way `handle_hash CHAR(64)`, exact allowlisted `document_type`, owner actor/session identifiers and hashes, `expires_at`, and staged/consumed state with nullable `consumed_at`. It has unique evidence/hash constraints, actor-session and state-expiry indexes, restricted FKs and checks for type, expiry and state coherence. No raw handle, cleanup claim, deletion worker, retention rule or physical expiry deletion is stored or authorized. Existing `document_evidence` bytes/rows remain retained; expired staging is denied. Migration rollback is accepted only while both new tables are empty.

The clean install, populated identity/F02/F07 upgrade, empty down/up and populated rollback refusal were executed on isolated loopback MySQL 8.4; exact results are in [TEST_EVIDENCE](../development/TEST_EVIDENCE.md#f07-stage-01-controlled-procurement-evidence-and-quotes-2026-12-09). The effective approved owner decision is [DR-F07-PROC-001](../governance/approvals/OWNER_DECISIONS_2026-12-09_F07_PROCUREMENT.md). No operational gate or production rollout is implied.

## F07 Stage 1 PO & Approvals delta (DR-F07-PO-001, bounded synthetic only)

The owner-approved v2 overlay is recorded in [DR-F07-PO-001](../governance/approvals/OWNER_DECISIONS_2026-12-09_F07_PO.md). The migrations `2026_12_09_000001_create_purchase_order_tables` and `2026_12_09_000002_extend_procurement_evidence_for_po` create the canonical shared `approvals`, `purchase_orders`, and `purchase_order_lines` tables; append-only `purchase_order_revisions` and `purchase_order_line_evidence_history`; and extend the existing staging type CHECK only for `po_line_source`, `po_owner_decision`, and `po_commitment`. The schema uses unsigned BIGINT identifiers and restricted FKs, `DECIMAL(18,6)` EGP line costs, UTF-8 canonical revision bytes with SHA-256, and no `received_qty` storage or stock effects. Approval and commitment evidence fields are nullable restricted FKs. Populated destructive rollback refuses; migration code is synthetic-test-profile guarded and is not production migration authorization.

Local MySQL 8.4 migration and application evidence is in [TEST_EVIDENCE](../development/TEST_EVIDENCE.md#f07-stage-1-po--approvals-bounded-implementation-2026-12-09). This session applied the migrations to disposable clean and populated profiles, but did not capture numeric before/after populated row counts or rerun empty down/up. Those cases are not claimed here. DEP-004/014/017/033 and all operational gates remain open; F07-005, receiving, QC, stock, retention/deletion and production grants are outside this overlay.

## F02-DRAFT-01 — approved synthetic implementation delta (2026-12-07)

Stage A adds `categories`, `skus` and the canonical S01 `idempotency_records` through the forward migration `2026_12_07_000001_create_catalog_draft_tables`. Category administrative projections include nullable `regulatory_class` and `version`; SKU public IDs remain opaque 26-character strings, price is unset and currency is EGP. Categories/SKUs are draft management data only. No media, evidence, eligibility or review tables are created. The migration's `down()` is a local rollback facility; production data rollback is not authorized.

The migration is verified against the isolated MySQL 8.4 test database. It was exercised as an upgrade from the existing synthetic identity schema; a clean blank-database install, high unsigned key fixture and independent-connection race suite remain NOT RUN. The approved schema and constraints remain governed by S01 v1.2 and the integrated design §9; historical S01 source is unchanged.

### Stage B private catalog evidence/media delta (synthetic only)

Migration `2026_12_07_000002_create_catalog_evidence_tables` adds `document_evidence`, `product_documents`, and `sku_media` with unsigned internal identifiers, restricted foreign keys, unique evidence/media storage keys, case-sensitive ASCII private keys, and constrained pending/approved/rejected document state. Runtime only permits `catalog_product_evidence` and currently creates links in `pending`; no approval operation is enabled. `sku_media.unlinked_at` is an additive retention-safe technical field: unlink removes an image from the SKU projection while preserving the row and private file because physical retention/disposal policy remains open. Scanner fixtures accept only in the isolated testing profile; other environments bind a fail-closed scanner. Private files are stored under `storage/app/private/catalog`, outside the public web root. This does not authorize production storage/scanner activation or close DEP-017/DEP-018/S04-G01.
