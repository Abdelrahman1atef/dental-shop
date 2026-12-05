# 06 — NFR-SEC-DR-01: Security & Disaster Recovery Analysis (GAP-17 Q21)

| Control | Value |
|---|---|
| Version / date | `SEC-DR-2026-11-22.01` / 2026-11-22 |
| Status | `DRAFT / REQUIREMENTS-ANALYSIS ONLY / NOT OWNER-APPROVED BACKUP POLICY` |
| Provenance | `GOV-001` (owner approved **classification**, NOT a backup solution) + `GAP-17 Q21` (`UNANSWERED`) |
| Decision baseline | `PILOT-DECISIONS-2026-11-22.19`; financial Q1–Q20 unchanged |
| Change summary | New Security/DR placeholder and candidate acceptance/evidence; no RPO/RTO/cadence/retention fixed |
| Next action | Tech/Security risk review and solution assessment, then owner decision only if a business trade-off is material |

## 1. Exact decision boundary

**APPROVED:** إدارة GAP وحفظ الحالات منفصلة، ونقل موضوع Q21 إلى Security/Disaster Recovery (`GOV-001`).

**UNANSWERED / NOT APPROVED:** أي اختيار من Q21 A/B/C/D السابق، مكان أو تقنية النسخ، Frequency/Cadence، `RPO`، `RTO`، مدة الاحتفاظ، سياسة التشفير/العزل المحددة، أي اعتماد إطلاق أو طلب شراء مزود. يجب عدم ترقية أي اختيار تقني لمجرد وجوده في هذا المستند.

## 2. Goal / scope for assessment (draft, not policy)

Assess feasible protection and recoverability of **orders, financial payments, COD receivables, provider/bank settlements, refunds, reversals, dispute outcomes, accounting reconciliation, audit logs, and actor/approval links**, consistent with approved GAP-17 Q1–Q20 and applicable retention rules. Ensure plan includes prevention of silent financial corrections and evidence continuity after incident. Scope must be confirmed by Tech, Finance, Security and legal/accounting specialists as needed.

## 3. Design investigations (implementation/research tickets, not BA questions)

| ID | Workstream | Required evidence | Owner/role | State |
|---|---|---|---|---|
| `SEC-DR-E01` | Data map | data classes, transaction and audit relationships, sensitivity/retention | Tech Lead + Finance | `NOT_STARTED` (evidence placeholder) |
| `SEC-DR-E02` | Risks | failure modes, unauthorized access, ransomware/accidental deletion, legal retention impact | Tech/Security | `NOT_STARTED` |
| `SEC-DR-E03` | Provider/hosting | documented backup features, separation, key/access controls, exports, restore mechanics | Tech/Infrastructure | `NOT_STARTED` |
| `SEC-DR-E04` | Business risk | impact of data lost/downtime, volume, financial exposure, compliance limits | Owner + Finance + Security | `DEFERRED` pending impact study |
| `SEC-DR-E05` | Operational recovery | draft runbook, responsibilities and test environment | Tech/Security + Ops | `NOT_STARTED` |
| `SEC-DR-E06` | Legal/contractual | actual retention and access duties for chosen product, contracts and organization | Legal/Accounting | `DEFERRED` pending external review |

## 4. Candidate acceptance checks — not an agreed implementation design

1. **Traceability:** non-production recovery sample links orders↔payment attempts↔settlements↔COD↔refunds↔chargebacks↔financial corrections↔audit/approvals with unchanged attribution.
2. **Evidence:** recorded test ID, timestamp, environment, data baseline, recovered totals, actor, discrepancies, remediation and approval by responsible reviewer.
3. **Controlled access:** document whether protected copies are isolated and inaccessible to inappropriate users; define least-privilege and incident-recovery access once architecture selected.
4. **Failure handling:** identify detection/reporting for missed backups or failed restore trials, escalation and remediation requirements for review.
5. **Risk sign-off:** compare feasible options against cost, legal obligations, loss tolerance and downtime impact; present only material commercial trade-offs to owner.

**These are candidate checks to prepare the technical backlog**; actual control design, test frequency, backup cadence, restoration objectives and retention rules **are not yet approved**.

## 5. Unresolved values and trigger

| Item | Current | What unlocks it | Decision-maker |
|---|---|---|---|
| Backup approach/cadence | `UNANSWERED` | architecture/hosting provider assessment + exposure analysis | Tech/Security propose; owner if business trade-off |
| RPO | `TBD / NOT APPROVED` | finance/ops business impact + architecture cost | owner approves actual acceptable risk if material |
| RTO | `TBD / NOT APPROVED` | downtime impact and realistic recovery pathways | owner if material business trade-off |
| Retention duration | `TBD / NOT APPROVED` | valid legal/accounting advice + actual data type | Legal/Accounting + owner if policy discretion |
| Production restore test | `NOT VERIFIED` | representative environment/test and signed evidence | Tech/Security/Finance |

## 6. BA / implementation / launch separation

- **Decision:** Q21 backup-policy question = `UNANSWERED`, classification = `APPROVED`, concrete security/DR requirement design = `RECOMMENDED_ONLY` until reviewed.
- **Implementation:** `NOT_STARTED` is placeholder for no evidence provided, not proof nobody has written code.
- **Launch:** `BLOCKING` for real money/records until actual protective/recovery approach and any legally required retention safeguards are verified, with accountable sign-off.

## 7. Checkpoint

- **Next:** gather evidence tickets `SEC-DR-E01…E06`, propose written design and a test plan; do **not** automatically start a `GAP-17 Q21` multiple-choice quiz.
- **Change control:** Any new owner-approved risk or recovery trade-off changes `01`, `02`, `04`, `00`, `README`, and this NFR; record approval verbatim and archive prior NFR versions.
