# Ownership and synchronization

The authority order in [governance](../governance/authority.md) applies before every technical representation. A primary location owns maintenance; this does not turn a proposed contract into an approved design.

| Content | Primary maintained location | Supporting representations |
|---|---|---|
| FR and BR behavior, acceptance criteria | Owning `features/FNN.md` section; index in `audit/requirement-ownership.json` | Source model and workbook FR/BR sheets are frozen provenance |
| Entity definitions and fields | Owning feature's Data requirements section | XLSX dictionary and ERD are frozen candidate schema evidence |
| Relationships | `architecture/relationships.json` | ERD PDF/SVG; differences require documented reconciliation |
| Role catalogue, permissions, RACI, separation of duties | `architecture/permissions.md` | Original role/permission workbooks are frozen source snapshots |
| API transport, proposed route inventory, events, integration contracts | `architecture/supporting/08_API_Integration_Specs.md` | Feature API lists and test references are indexes; aliases are not additional deployed endpoints |
| Candidate lifecycle states | Guarded feature transitions and shared axes in `architecture/contracts.md` | Feature summaries and workflows do not authorize new transitions |
| Workflows | Owning feature's workflow section, subject to business rules | Editable drawio is supporting; PDF is a frozen rendering |
| Functional UI behavior | Owning feature requirements, rules and acceptance criteria | Legacy screen identifiers are traceability aliases only |
| Visual design | No current baseline; see `design/README.md` | All earlier visual artifacts are LEGACY / SUPERSEDED; future design follows business corrections |
| Dependency evidence requirements | `delivery/dependencies.md` | Readiness matrix is derived planning, not approval |
| Stage gates | `governance/gates.md` and referenced gate review | Readiness matrix applies gates per feature |
| Approval evidence | Immutable files in `governance/approvals` and original v39 ZIP | Governance summaries cannot amend signed/approved source decisions |

Preserve original IDs. Change the owning section first, record the source decision and affected consumers, then reconcile every derived representation before accepting the change. Never edit frozen evidence to conceal a discrepancy. Exported workbooks/models must be labelled source snapshots until regenerated and compared field by field. Lifecycle changes require a reviewed feature transition table and update to the shared axes and API contract; do not infer valid transitions from enum names alone.

`audit/consolidate.py` is a historical migration script, not a regeneration command. Running it can overwrite reviewed feature content. `audit/cleanup.py` is a guarded one-time migration. Readiness and evidence checks do not execute commerce acceptance scenarios.

Known imported aliases are resolved in [shared contracts](contracts.md#contract-aliases-and-reference-corrections). F12 owns the documented minimum SupportCase/CaseEvent proposal; final assignment/resolution/reopening policy remains CS-01. Frozen evidence is never edited to conceal differences. The active feature contract and corrections take precedence over stale source indexes. Application code and Figma tooling are excluded from this documentation release.
Known imported aliases are resolved in [shared contracts](contracts.md#contract-aliases-and-reference-corrections). F12 owns the documented minimum SupportCase/CaseEvent proposal; final assignment/resolution/reopening policy remains CS-01. Frozen evidence is never edited to conceal differences. The active feature contract and corrections take precedence over stale source indexes. Application code and Figma tooling are excluded from this documentation release.
