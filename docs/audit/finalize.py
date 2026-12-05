raise SystemExit('Retired migration: owner design reset supersedes generated visual navigation. Maintain active docs directly.')
from pathlib import Path
import json,hashlib,zipfile
R=Path(__file__).resolve().parents[1]
def write(p,t): (R/p).write_text(t,encoding='utf-8')
write('README.md','''# Dental Shop developer entry point

Dental Shop is an Egypt-based single-seller Pilot: buy company-owned stock from off-platform distributors, receive/QC, sell eligible products, fulfill, collect and reconcile. Read [business scope](business/product.md). Customer Web, Customer Mobile and Super Admin support Arabic/English. Six operating weeks target 20–40 SKUs, 10–20 purchasing buyers and 20–30 paid-and-delivered orders.

## Start a feature assignment

1. Read [authority and the four approved owner addenda](governance/authority.md).
2. Select the primary specification from the [14-feature index](features/README.md).
3. Read its declared upstream contracts and walkthrough in the [dependency and readiness matrix](delivery/readiness-matrix.md), with [independent machine-readable dimensions](delivery/readiness-matrix.json).
4. Apply [shared contracts](architecture/contracts.md), [roles and permissions](architecture/permissions.md), and [representation ownership and synchronization](architecture/representation-policy.md).
5. Use the feature acceptance scenarios and [open dependencies](delivery/dependencies.md). Source scenarios remain NOT RUN.

Recommended sequencing begins with security/access contracts, identity, procurement/inventory and catalog, then pricing/checkout/orders, finance/fulfillment/returns/support, and reporting. Localization and audit controls apply from the first slice. The matrix gives the full sequence and cycles requiring interface agreement.

## Scope and gates

GAP28–36 remain in Pilot: optional status push, expiry/stock alerts, distributor comparisons and claims, bundles/campaigns and internal analytics. Marketplace, supplier self-service, assistant delegation, saved address/branch profiles and standalone customer purchase analytics are excluded. Read [stage-specific gates](governance/gates.md) before freezing affected designs or calculations.

COD confirms once at successful Checkout, reserves stock, freezes price and starts the 30-minute self-cancellation window. Egyptian mobile is mandatory; email is optional. These decisions are settled. GAP-17 Q21, recovery/retention objectives, product-specific legal/return/expiry policies, calculations, permissions and integration evidence remain open at their applicable stages. Administrative closure of the 62-finding review does not approve implementation or launch.

## Design and architecture

- [Proposed screen content/design](design/screen-plan.md): 16 Web + 16 Mobile + 32 Admin = 64 proposed layouts.
- [Screen owners and SRS correspondence](design/screen-ownership.md): SCR and UI namespaces remain distinct.
- [API/event contracts](architecture/supporting/08_API_Integration_Specs.md): draft engineering input; partner decisions pending.
- [Relationships](architecture/relationships.json); supporting XLSX dictionary, editable drawio and SVG/PDF in `architecture/supporting/`.
- [Requirement ownership](audit/requirement-ownership.json): 75 FR and 69 BR primary locations; feature specifications preserve 90 scenarios.
- [Design tooling](figma-builder/README.md): local Figma builder and mock harness.

Screen counts, navigation, colors, typography, components and layouts remain proposed. This restructuring grants no new approval.

## Maintenance and acceptance

Edit each requirement, field or rule only at its owning location, preserve stable IDs and immutable approvals, then synchronize derived representations using the [maintenance policy](architecture/representation-policy.md). Frozen source workbooks/models are provenance.

The active tree has been reduced and recovery verified. Final semantic acceptance remains incomplete: see [acceptance results and exact remaining operations](audit/checkpoint.md). Documentation checks do not certify implementation or launch readiness.

Historical evidence is outside normal feature reading: [original backup](archive/pre-restructure-backup.zip), [pre-cleanup recovery](archive/consolidation-recovery.zip), [file dispositions](audit/cleanup-disposition.json), and [source comparison evidence](audit/source-review-evidence.zip). Original v39 and owner approvals remain immutable in `governance/`.
''')
# State exactly what was verified, without treating generated comparisons as reviewed decisions.
write('audit/checkpoint.md','''# Consolidation acceptance checkpoint

Status: actual active-tree cleanup and preservation validation complete; final semantic acceptance INCOMPLETE. Continue from the operations below, not from initial inventory or feature generation.

## Verified operations

- Read all 14 feature specifications; identified complaint-specific schema/lifecycle/API gap in F12 and inherited coarse references across features.
- Original inventory 539 files; continuation backup has 543 members (four earlier audit/index additions). All 539 original hashes verified against recoverable backup, ZIP CRC passed.
- Created byte-verified pre-cleanup recovery ZIP for 601 files excluding audit/archive. Removed 557 recoverable source copies from active paths; promoted 52 supporting/approval files. Dispositions: 472 archived evidence, 33 superseded development files, 29 retained active documentation, 67 supporting/tooling records. These figures describe the pre-cleanup accounting, not current file totals.
- Recursively compared unique sources by hash; 370 unique payloads; 181 automated content diffs generated. No identical PDF was processed twice. Six unique PDFs, 73 pages, extracted and rendered into source-review-evidence.zip.
- Reviewed v1.1 workflow PDF text on all 13 pages and visually inspected page 2. Page 2 retains superseded COD pending/second-confirmation/24h expiry; page 13 supplies the controlling delta. WF-07 retains stale DEP-027; corrected feature reference to DEP-015/032/040. Originals preserved.
- Preservation validation: 75 FR, 69 BR, 90 scenarios, 64 entities, 353 fields, all source field attributes equal, 50 relationships, 37 GAP model records, four addenda, 40 dependencies, 64 unique proposed screen owners (16/16/32). Literal FR/BR attribute checks pass. This is record preservation, not exhaustive narrative acceptance.
- Active navigation target checks pass. Immutable evidence retains historical links in original context; use original packages/recovery archive for those links.
- Figma build and mock harness passed foundations, Web 16, Mobile 16, Admin 32, dark/light switching and repeated foundations. All 15 tooling files hash-checked unchanged before build; validate again after rebuild. No commerce acceptance tests executed.
- Added independent readiness dimensions, feature walkthroughs, shared representation ownership and developer entry point. Scope/business decisions preserved; no launch approval.

## Exact remaining operations

1. Adjudicate each of 181 generated diffs in historical-comparisons.json. Record unique rule/decision, approved successor or historical-only rationale, and owning feature/standard. Diff generation alone is not semantic review.
2. Review the remaining rendered PDF pages visually (72 pages not yet visually inspected), all ERD relationships/cardinalities/annotations, wireframe contents and supplementary aliases. Workflow PDF text was reviewed; five other PDFs still need complete text/table comparison. Render/text evidence is in source-review-evidence.zip.
3. Review all substantive v39 narrative decisions against feature meaning, beyond model FR/BR equality. Retain governance package as immutable supporting evidence until every unique clause has a maintained owner. Current evidence-v39 is supporting, not a second editable requirements baseline.
4. Finish SRS/API/RTM/workbook semantic reconciliation, including state transition guards, all permission grants, formulas and legacy aliases. F12 complaint persistence and permission contracts are absent and cannot be invented. Resolve technical design with declared gates; retain genuine business decisions.
5. Enrich feature narratives with uniquely identified source clauses, then independently walk through each feature again. Record actual per-clause evidence; do not substitute counts or generic readiness notes.
6. Complete exhaustive screen-to-FR/BR/workflow/gate/test semantic crosswalk; current screen ownership and legacy correspondence preserve mappings but do not prove all behavior covered.
7. Rerun validate_docs.py after changes, audit all supporting links in their intended package context, refresh exports/provenance, and only then consider semantic acceptance complete.

## Recovery and repeatability

Do not rerun cleanup.py (guarded one-time migration) or consolidate.py (can overwrite manual feature changes). acceptance_audit.py reads original backup but its old sources-directory scan is optional after cleanup. validate_docs.py is the repeatable preservation check. readiness.py regenerates planning matrix from current references. finalize.py refreshes entry point/checkpoint/export and must be reviewed before reuse because this checkpoint records review progress.

All four owner addenda remain immutable; COD/mobile decisions remain settled. GAP-17 Q21, DG-01–07, C-14, financial/legal/security/partner evidence remain open at their stages. No implementation or launch readiness is claimed.
''')
# Clarify frozen supporting artifacts and migration status at the shared entry.
p=R/'architecture/contracts.md';t=p.read_text(encoding='utf-8');t+='\n\nRepresentation ownership and synchronization are defined in [maintenance policy](representation-policy.md). The supporting XLSX/model/PDF/drawio files are frozen provenance snapshots; primary feature requirements override stale labels under approved owner decisions. Final semantic acceptance remains pending as detailed in the [checkpoint](../audit/checkpoint.md).\n';p.write_text(t,encoding='utf-8')
write('archive/README.md','''# Historical recovery

`pre-restructure-backup.zip` preserves all 543 continuation files, including the 539 originally inventoried files. `consolidation-recovery.zip` preserves the 601 pre-cleanup non-audit/non-archive files with RECOVERY_MANIFEST.json. Extract into a separate review folder to recover original relative paths. Do not extract over active documentation. Audit source-review-evidence.zip contains rendered PDF pages, text/annotations and content diffs. All archives are historical evidence; use active feature specifications for development.
''')
print('Updated developer entry and precise acceptance checkpoint.')
