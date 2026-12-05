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

## Migration dependencies

1. Inventory the tables and keys from the physical inventory and overlay the correction register before writing each slice.
2. Start each slice with its referenced principals and evidence, then roots, then owned details and append-only records. For example, identity and evidence precede buyer eligibility; distributors, SKU and evidence precede PO-line provenance; pick rows precede reversals; and finance entries and approval/evidence roots precede finance adjustment references.
3. Add cyclic or self-referencing foreign keys after their endpoints exist. Keep historical references restricted and verify both clean installation and upgrades on MySQL.
4. Exercise constraints, transaction boundaries and ordered concurrent locks on independent connections before approving the slice.

Executable consolidated DDL remains open. Resolve contradictions through the controlled register and keep gated schema out of migrations.
