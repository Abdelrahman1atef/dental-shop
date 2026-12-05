# S05 — Final Technical Review and AI Agent Engineering Rules

**Dental Shop Egypt | v1.0 | 2026-12-05 | TECH-007 APPROVED — design baseline only**

## 0. Owner acceptance and authority

أعتمد Session S05 — TECH-007 وجميع القرارات الهندسية S05-D01–24 وقواعد AI Agents، مع اعتماد توحيد S01 وتعديلاته ضمن النطاق التقني المعتمد، والحفاظ على جميع Business Rules والبوابات المفتوحة وعدم تغيير Flutter Architecture. أفوضك بمعالجة التصحيحات الهندسية الروتينية الموثقة دون تغيير الأعمال، وأصرح بتصدير ملف S05 والحزمة التقنية النهائية الموحدة، مع الإفصاح عن جميع النقاط والاختبارات غير المكتملة.

Scope: S05-D01–24, consolidation of S01 and engineering corrections only. No approval of unresolved business gate, implementation, tests or launch; no Flutter Architecture change. Original sources preserved. Business baseline candidate, latest owner/Governance decisions controlling. Read `README_START_HERE.md` in unified package. Sources: S01 v1.1, S02, S03, S04, Handoff, Tech Stack, business baseline ZIP. Direct `.agents.rar` and historical technical ZIP unavailable; Handoff §3.3 is organizational summary only. Native agent discovery and actual Flutter parser NOT VERIFIED. No application repo provided.

## 1. Integrated review results

Structural checks executed during export on actual files: hashes of S01/S02/S03 match recorded S04 values; exact 274 unique operation IDs, method/path and principal/control strings match S02/S03/S04; 158 individual check rows, 40 scenario rows per layer, 144 FR/BR source records (75 FR, 69 BR), 90 source tests and 41 dependency records. These checks do not prove schema semantics or runtime behavior.

| Layer | Reviewed design | Open/conditional | Runtime |
|---|---:|---:|---|
| DB | 32 | 32 | NOT RUN |
| API | 30 | 18 | NOT RUN |
| BE | 16 | 8 | NOT RUN |
| WEB | 18 | 4 | NOT RUN |



Cross-layer agreement: BIGINT/public string IDs; EGP DECIMAL→decimal string→BCMath→exact UI; UTC instants and Cairo business display; envelope with top-level pagination; distinct order/payment/delivery/refund states; server authority; durable stock/financial transactions; explicit permissions and private evidence. Session isolation, ETag, replay, exact grants, DDL and provider behavior remain conditional. S01 physical delta applied to deterministic fields and two supporting tables; G11 candidate included but gated. No code implementation.

## 2. Approved S05-D01–24 register

### S05-D01 — Final technology stack

اعتماد TECH-001–003 وS02–04؛ React/TS/Vite/Tailwind/shadcn/Router/TanStack/Axios/RHF/Zod/i18next؛ Laravel/Eloquent/Sanctum/Policies/BCMath؛ MySQL/InnoDB، Nginx/PHP-FPM، DB queue/scheduler، local storage؛ Flutter دون تغيير. OpenAPI مطلوب كتمثيل قابل للتحقق، لم يُنشأ بعد. تثبيت إصدارات مدعومة ومتوافقة في Foundation؛ لا microservices/Redis/Kubernetes/ES/Kafka/Repository إلزامي.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D02 — Unified traceability

ربط Governance/GAP → FR/BR → DB → operation → backend group → web owner → SC/TC. جميع 144 سجلًا و90 اختبارًا محفوظة؛ الفهرس المستخرج ليس إثبات المعنى التفصيلي. قبل تنفيذ كل feature، راجع source acceptance criterion وحدد اختبارًا فعليًا. Mobile API consumer فقط.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D03 — Security baseline

Deny by default، named admins، Sanctum guards منفصلة وadmin cookie only، customer mobile bearer؛ fresh authorization وownership وauth_version؛ current MFA لكل وصول مالي وللمالك حسب S02. HTTPS/CSRF/CORS exact origins، HttpOnly session، no secrets/PAN/CVV/PII in logs، scan and private evidence؛ independent checker. حدود أولية public IP/principal 120/min، login 5/min identity+IP plus aggregate IP، checkout 10/min، sensitive 20/min، uploads 10/min. آليات MFA/recovery/verification وrole mapping/retention مفتوحة.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D04 — Integration architecture

Adapters Payments/Shipping/Notifications داخل monolith. Durable local intent قبل الاتصال، verified inbox/signature/merchant، dedupe، fenced claim، external I/O خارج DB tx؛ timeout unknown لا fail؛ reconcile قبل retry، لا client redirect payment proof. Initial connect 5s, total 15s, client 30s; GET retries 2 additional, DB concurrency max 3 total; job timeout 60s, retry_after 90s, lease 120s, safe attempts 3, scan 1 min. تحقق من القيم والعقد الفعلي، لا إعادة خصم مجهول. PSP/courier/notice/invoice/refund contracts gated.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D05 — Single-server pilot deployment direction

VPS/VM واحدة للإنتاج: Linux LTS، Nginx TLS، static React builds على origins معزولة، API Laravel/PHP-FPM، MySQL private، worker تحت systemd/Supervisor، cron scheduler، storage public/private؛ backup مشفر خارج الخادم. نطاق بدء الاختبار 2–4 vCPU، 4–8GB RAM، 80–160GB SSD وليس شراء أو SLA. Single point of failure؛ اعتماد الإنتاج النهائي مشروط Q21 وload/security evidence. لا expose MySQL أو evidence path. Same-origin proxy لكل web app؛ mobile API origin مستقل، أسماء النطاقات لم تُحدد.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D06 — Environment separation

Development local synthetic data، Testing/Staging isolated synthetic and sandbox، Production real only authorized. DB/storage/secrets/provider accounts منفصلة، debug local only، APP_DEBUG=false staging/prod، لا بيانات حقيقية خارج الإنتاج افتراضيًا. Docker Compose dev/test حيث مفيد؛ ليس إلزاميًا في الإنتاج ولا تعديل Flutter. .env.example placeholders only، Vite public config ليس secret.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D07 — Backup/recovery engineering standards

نسخ consistent DB+files+audit/ledger، manifest/checksums، encrypted off-site، independent access and protected key recovery، source+lockfiles لإعادة البناء. Restore isolated، أوقف workers/outbound effects، تحقق من integrity and ledger/stock، reconcile provider effects بعد نقطة الاستعادة، ثم استعادة بإذن. لا RPO/RTO/frequency/retention/provider/restore drill cadence أو مسؤول مفترض: Q21/DEP-016/017 OPEN. Actual restore drill required before launch.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D08 — Simple Git workflow

GitHub Flow: protected main، short feature/fix/refactor/docs/hotfix branches، PR required، review authorized human، no direct/force push أو secrets. Commits مثل feat(checkout): implement approved COD confirmation. PR يذكر IDs، scope، risks، tests، gates؛ high/critical يمنع merge. لا develop دائم.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D09 — GitHub Actions CI/CD

PR install pinned locks، lint/format/typecheck، unit/feature، actual MySQL/contract، changed-app build، consumer checks عند API change؛ block failed checks. Merge → staging deploy → smoke/E2E → authorized manual production approval → deploy and health check، worker restart، record release. Laravel composer install/check-platform-reqs/audit، Pint، artisan test؛ React npm ci/lint/format:check/typecheck/test/build/Playwright بعد تأسيس scripts. Review migration/backup، application rollback ≠ DB rollback؛ لا destructive rollback. No Flutter CI change. Pipeline not configured/executed.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D10 — Unified Agent structure

Root AGENTS.md + backend/customer-web/admin-web scoped AGENTS.md؛ .agents/rules/global/react/laravel/api/database، skills and workflows. Explicit references; native discovery not verified؛ original .agents.rar unavailable, Handoff §3.3 organizational philosophy only. No mobile file generated.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D11 — Global rules

GL-01–20: source precedence، preserve 1P and business decisions، inspect/reuse/extend، minimum architecture، backend authority، no invented schema/routes، gates، English code AR/EN UI، no Flutter change، tests evidence and traceability.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D12 — React rules

RE-01–20 / WEB-D01–22: independent apps، feature-based Page/Section/Component/Hook/typed service/Axios، TanStack Query scoped cache، local state، RHF/Zod، TS strict، no cross-app imports/optimistic money، full UI states/RTL/a11y، no persisted secrets. S04 authoritative.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D13 — Laravel rules

LA-01–20 / BE-D01–16: conventional structure، thin controller، Form Request، Policy، Eloquent simple reads/CRUD، Service command، explicit Resource/Enums، central exception، short transactions/lock order/idempotency، afterCommit durable queue/recovery، private storage، no raw models or external I/O in tx.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D14 — API rules

AP-ENG-01–18: exact S02 operation/DTO/auth/I/V/G/L، REST JSON /api/v1، string IDs، decimal strings، UTC، status/message/data + pagination، stable error codes/HTTP، strict allowlists، ETag opaque، replay fresh auth and full DTO، verified webhook and safe retries. S03 controlled deltas; OpenAPI and actual consumer fixtures pending.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D15 — Database rules

DB-ENG-01–20: effective S01 v1.2، FK/index/check، BIGINT IDs، DECIMAL money/cost، UTC/utf8mb4، null unknown، stock reservations/lot QC/FEFO، history snapshots and append-only corrections، controlled migrations and actual MySQL tests، backup standards. No fabricated lot or policy.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D16 — Coding standards

PSR-4/PHP types/Pint، TS strict/ESLint/Prettier، PascalCase classes/components، camelCase functions، UPPER_SNAKE_CASE constants، snake_case DB/JSON، English code/comments؛ no unnecessary abstractions/file size quota or speculative dependencies.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D17 — Forbidden practices

No invented business rule/feature/route/provider، architecture/Flutter change، arbitrary state patch، raw model، float money، direct balance/ledger edits، blind refund retry، external I/O in tx، QC bypass، shared accounts/owner wildcard/UI-only security، secret logging، fake PASS، destructive git/production changes، mock success in production.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D18 — Testing standards

PHPUnit، actual MySQL constraints/concurrency independent connections، OpenAPI/fixtures، Vitest/RTL/MSW/Playwright، provider sandbox، existing Flutter fixtures، security negative cases، load and isolated restore. Cover happy/negative/boundary/permission/foreign/duplicate/stale/rollback/unknown and localization as applicable. No arbitrary coverage percentage. Record command/result, all tests NOT RUN at export.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D19 — Skills catalog

21 skill files: project-context، feature-analysis، feature-implementation، react-page/component/form/api-integration/ui-review، laravel-feature/api-endpoint/service، database-migration، inventory-safety، finance-safety، provider-integration، security-review، testing، code-review، documentation، bug-fixing، release-review. Each has trigger, inputs, reading, steps, validation and deliverable.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D20 — Development workflows

Discover → Analyze → Plan → Implement → Test → Review → Document. 15 workflows with concrete steps. Routine engineering decisions in scope; explicit owner approval for business/scope/architecture/incompatible contract change; stop affected blocked work only. Vertical slices rather than entire stack in isolation.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D21 — Code review workflow

Actual Git diff، requirements/architecture/contract/schema/permissions/locks/UX/quality/tests/docs; CRITICAL financial/security/data loss, HIGH major functional/architecture, MEDIUM quality/failure, LOW minor. Unresolved CRITICAL/HIGH block affected PR; review own code not substitute for authorized review.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D22 — Documentation rules

Single effective authority index; preserve original evidence; no divergent duplicate contracts. Decision/change ID/date/exact approval/status/rationale/affected FR/BR/DB/API/BE/Web/tests/gates/superseded reference; trace evidence separate from execution. Business baseline remains candidate with controlling owner decisions.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D23 — Definition of Done

Approved requirement+operation، no affected blocker، inspected code/minimal diff، exact contract/schema، authorization/ownership/validation، transactions and idempotency، UI states/AR/EN/RTL/a11y، actual unit/feature/contract/concurrency/negative tests as relevant، lint/build، reviewed PR، updated traceability and evidence. Partial gated slice is not full DONE.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

### S05-D24 — Feature implementation sequence

Foundation → F14/F01 identity/security → F02 draft catalog → F07/F06 purchasing/receipts/QC/stock → F10/F02 pricing/publication → F03/F04/F08 checkout/orders/payment foundations → F05/F08 fulfillment/finance → F09/F12 returns/support → F13/F11 notifications/reporting and remaining approved pricing → integrated acceptance. F13 localization/F14 security and financial/stock history begin at foundation; no delayed core safeguards.

Status: APPROVED engineering direction; explicit gates and verification limitations apply.

## 3. Cross-layer corrections / controlled changes

| ID | Finding | Disposition | Stage/status |
|---|---|---|---|
| S05-R01 | S01 status/deltas | Consolidated effective S01 v1.2 including physical fields and S03 §11. Original unchanged; ERD delta documented, executable DDL pending. | DOCUMENTATION-FIX resolved for package; S02-V01 OPEN |
| S05-R02 | Old stack | Effective 00 stack overrides historical proposals. | DOCUMENTATION-FIX resolved |
| S05-R03 | OpenAPI | 274 operation index exact; full executable OpenAPI not generated; validate before affected build. | BUILD-BLOCKING affected |
| S05-R04 | Replay | Full route-specific DTO and safe replay fixtures; immutable original snapshot or reviewed authorized projection; no partial DTO. | BUILD-BLOCKING G06 |
| S05-R05 | Reload recovery | In-memory intent; verify persisted resource or result; if ambiguous block affected command; no guessed new key or new route. | BUILD-BLOCKING S04-G04 |
| S05-R06 | ETag | Require correct resource/principal/representation-bound opaque ETag; map exact source GET per V operation and fixtures. | BUILD-BLOCKING G05 |
| S05-R07 | Grants | Operation-level role mapping not equivalent to role_codes; deny by default; approved mapping or reviewed additive projection. | DESIGN/BUILD affected |
| S05-R08 | Web sessions | Same-origin preference, isolated cookies/session/CSRF; simultaneous browser test. | BUILD-BLOCKING G03 |
| S05-R09 | Physical DDL | S02-R01–18/S03-G01–14 merged where determinate; real migrations/constraints, FK order and enum tests still required. | BUILD-BLOCKING affected |
| S05-R10 | Allocation reversal | Signed nonzero amount, original positive link, net cap, typed evidence; ordinary positive input, SignedMoney reversal projection only. G12 remains gated. | BUILD-BLOCKING DG-07/G12 |
| S05-R11 | Mismatched returned lot | Candidate return_receipt_lines custody evidence; no false lot or release; exact intake/QC mapping open. | BUILD-BLOCKING DEP-010/012/039 |
| S05-R12 | Catalog search | Existing F02-API-002 search includes name/code/shade/pack; category filter. No extra request key; escaped bound matching and test. | DOCUMENTATION-FIX direction; BUILD test |
| S05-R13 | Expiry display | FR-WEB-SS02 needs disclosure per product policy; DTO exact additive design not finalized; no false expiry. | DESIGN/BUILD DEP-012/DG-06 |
| S05-R14 | Loss-budget | BR owner-approved numeric budget+specific approval; evidence and consumption cap must be designed; no invented budget amount/schema. | BUILD/LAUNCH affected |
| S05-R15 | Flutter parser | Original archive and actual parser unavailable; fixtures required, no architecture change. | BUILD-BLOCKING affected consumer |
| S05-R16 | Runtime proof | No repo/runtime/migrations/tests. | NOT RUN |
| S05-R17 | Traceability | 144 links with exact source IDs and operation/backend/web references; semantic mapping per criterion remains. | BUILD-BLOCKING affected S02-V06 |
| S05-R18 | DR | Engineering standard adopted; Q21 BIA/targets, retention/provider, restore drill open. | BUILD/LAUNCH affected |

## 4. Deployment and recovery topology

```mermaid
flowchart TD
 CW[Customer React origin] --> N[Nginx TLS]
 AW[Admin React origin] --> N
 M[Flutter existing API consumer] --> N
 N --> L[Laravel PHP-FPM]
 L --> DB[(MySQL private)]
 L --> S[Local public/private storage]
 L --> J[DB queue and scheduler]
 J --> DB
 DB -. encrypted consistent backup .-> B[Off-site backup]
 S -.-> B
```

No HA claim; one server is a single failure domain. Monitoring: HTTP health and uptime, error rate, queue age/failed/unknown operations, DB/disk, TLS expiry and backup outcomes, safe alerts to authorized operators; no invented SLA. Production hardening and actual configuration are still pending. Recovery replays must not reissue PSP/refund effects; reconcile external authoritative state before starting workers.

## 5. Approved feature sequence and readiness

Foundation: monorepo, independent app dependencies, pinned runtime, MySQL test, API envelope/contract, safe logs/auth foundations, CI and agent instructions. No empty speculative framework. Follow S05-D24.

| Feature | Can proceed in independent scope | Gated work |
|---|---|---|
| F01 | Identity/account foundations | Verification/recovery/restricted eligibility |
| F02 | Draft catalog/media | Publication/legal rules and expiry disclosure |
| F03 | Cart/quote foundations | Coverage/fees/tax/final checkout, replay |
| F04 | History/lifecycle | Shortage/amendment exceptions |
| F05 | Pick/pack foundations | Courier/C-14 |
| F06 | Lots/balances/movements | Expiry/SOP, MySQL proof |
| F07 | Draft PO/receipts | Excess approval/landed cost |
| F08 | Ledger/liability foundations | PSP, settlement, MFA, correction proofs |
| F09 | Intake/traceability | Eligibility/mismatch/payout |
| F10 | Draft price/approval | Campaign formulas/loss budget |
| F11 | Report facts | Contribution/margin formulas |
| F12 | Intake/own case | CS-01 authority/closure |
| F13 | Localization/events | Channel/consent/notice evidence |
| F14 | Policy/audit foundation | MFA/recovery/DR/retention |

## 6. Open business and technical gates

DG-01 publication; DG-02 shortage/non-response; DG-03 delivery coverage/address/fees; DG-04 bundles/campaigns; DG-05 contribution/reporting; DG-06 restricted eligibility; DG-07 invoices/privacy/finance/security; CS-01 support authority/closure; C-14 prior notice proof; GAP-17 Q21 BIA/recovery targets. All remain OPEN. Preserve source classification, block only affected scope. Below exact source dependency name, classification and evidence.

| ID | Classification | Name | Evidence required | Owner |
|---|---|---|---|---|
| DEP-001 | LAUNCH-BLOCKING | Entity/registration/invoicing regime | Legal entity, tax registration, licensed sales and invoice template | Owner + Legal/Tax |
| DEP-002 | DESIGN-BLOCKING | SKU×buyer-class sale legality & proof | Per-SKU classification and permitted buyer/evidence matrix | Regulatory + Legal + Owner |
| DEP-003 | LAUNCH-BLOCKING | Physical storage and quality model | Premises and environmental evidence, QC/SOP | Owner + Ops + Regulatory |
| DEP-004 | LAUNCH-BLOCKING | Real pilot assortment and distributor provenance | 20–40 SKUs with invoices, source and legal status | Purchasing + Quality + Owner |
| DEP-005 | DESIGN-BLOCKING | Delivery zones and address validation policy | Coverage/rate/field examples and proof procedure | Ops + Courier + Privacy |
| DEP-006 | INTEGRATION-BLOCKING | Electronic payment provider and collection behavior | PSP contract, one-charge lifecycle, auth/capture/refund documentation | Owner + PSP + Tech + Finance |
| DEP-007 | INTEGRATION-BLOCKING | COD collector and settlement formats | COD agreement, actual remittance times, gross/fees/net sample | Courier + Finance + Owner |
| DEP-008 | INTEGRATION-BLOCKING | Courier dispatch/returns and 2-attempt evidence | Contract, rate card, handover/POD and second-attempt notice path | Ops + Courier + Owner |
| DEP-009 | LAUNCH-BLOCKING | Stock capital and loss/promo budget | Approved working-capital cap and downside budget | Owner + Finance |
| DEP-010 | BUILD-BLOCKING | Return eligibility windows/matrix | Product/buyer/cause/package legal matrix | Legal + Quality + Owner |
| DEP-011 | INTEGRATION-BLOCKING | Refund deadline and alternate COD payout | Per-method legal/provider timing, secure verified recipient process | Finance + PSP + Legal |
| DEP-012 | BUILD-BLOCKING | Expiry min remaining shelf life and warning points | SKU/lot rules + threshold source + example | Quality + Regulatory + Ops |
| DEP-013 | BUILD-BLOCKING | Shared landed cost allocation and tax | Written allocation/tax policy with sample PO + GRN | Accounting + Owner |
| DEP-014 | LAUNCH-BLOCKING | Independent approver for owner-drafted POs and counts | Named reviewer/exception control and recorded proof | Owner + Finance/Ops |
| DEP-015 | BUILD-BLOCKING | Price floors and campaign loss/stacking rules | Approved thresholds or blocked changes, conflict/stacking decision | Owner + Finance + Product |
| DEP-016 | BUILD-BLOCKING | Backups, restore, RPO, RTO | Threat/BIA/hosting assessment and reviewed restore plan | Tech Lead + Security + Owner |
| DEP-017 | BUILD-BLOCKING | Financial/PII audit retention and privacy | Approved records schedule, data rights and disposal model | Legal/Privacy + Security + Finance |
| DEP-018 | BUILD-BLOCKING | Admin auth/2FA/recovery technical route | Threat model, chosen 2FA solution and recovery SOP | Security + Tech |
| DEP-019 | LAUNCH-BLOCKING | Bilingual clinical/catalog terminology | Reviewed AR/EN glossary, screens and legal copy | Product + Regulatory + UX |
| DEP-020 | LAUNCH-BLOCKING | Manual COD restriction review & lawful notices | Documented incident checklist, owner approval and reversibility | Support + Legal + Owner |
| DEP-021 | LAUNCH-BLOCKING | Staffing business hours and SLA disclosures | Published hours and checkout/help copy | Ops + Owner |
| DEP-022 | BUILD-BLOCKING | Customer account authentication | Auth architecture and legal personal data fields | Security + Tech + Privacy |
| DEP-023 | DESIGN-BLOCKING | Restock interest consent/data & notification channel | Signed-off consent, data minimization, contact mechanism | Privacy + Product + Owner |
| DEP-024 | INTEGRATION-BLOCKING | Post-payment amendment feasibility | Supported partial adjustments, cutoff & SOP | PSP + Courier + Finance + Support |
| DEP-025 | BUILD-BLOCKING | Reorder unavailable items UX | User-visible delta/preservation and eligibility test scenarios | Product + UX + QA |
| DEP-026 | INTEGRATION-BLOCKING | Mobile push platform/consent/event catalogue | Notification permission, event truth, token handling, provider | Mobile Tech + Privacy + Product |
| DEP-027 | BUILD-BLOCKING | Expiry alert cadence/acknowledgement | Approved trigger event, dedupe and owner SOP | Quality + Tech + Ops |
| DEP-028 | BUILD-BLOCKING | Delivery-area report grain & formula | Actual fee/attempt/region examples and reviewed metrics | Finance + Ops + Product |
| DEP-029 | BUILD-BLOCKING | SKU/category margin dashboard calculation | Finance-signed metrics, cost attribution, returns/discount data | Accounting + Product |
| DEP-030 | BUILD-BLOCKING | Low-stock alert threshold and repeat cadence | SKU trigger policy with actual demand/lead times | Inventory + Purchasing + Owner |
| DEP-031 | BUILD-BLOCKING | Distributor credit claim documents and financial events | Actual contracts, credit note/return samples, disputed status | Purchasing + Finance + Legal |
| DEP-032 | DESIGN-BLOCKING | Bundle composition, stock/repricing/partial return | Written bundle price, stock atomicity, refunds and conflict decisions | Product + Finance + Quality + Owner |
| DEP-033 | BUILD-BLOCKING | Distributor offer comparable unit & quality evidence | Actual quotes, comparable packs, quality documents | Purchasing + Quality + Finance |
| DEP-034 | INTEGRATION-BLOCKING | Provider report extracts and settlement signoff | Real weekly recon statements with supported proof | Finance + Owner + PSP/Courier |
| DEP-035 | INTEGRATION-BLOCKING | Payer of failed-delivery fees | Actual courier terms and lawful customer disclosure | Owner + Courier + Legal |
| DEP-036 | LAUNCH-BLOCKING | Products visibility/privacy / ad claims | Per-SKU claims rights, media and publication evidence | Regulatory + Legal + Content |
| DEP-037 | BUILD-BLOCKING | Evidence/data measurement definitions | Distinct-paying-buyer, delivered+paid and contribution reconciliation fixtures | PO + Finance + Analytics |
| DEP-038 | LAUNCH-BLOCKING | Daily log review & security incident response ownership | Named reviewer, immediate escalation SOP, incident test | Owner + Security + Ops |
| DEP-039 | LAUNCH-BLOCKING | Return courier method/packing/inspection SOP | Product-class rules and evidence of QC within 3 business days | Quality + Ops + Courier |
| DEP-040 | LAUNCH-BLOCKING | Campaign offer customer-facing legal copy/consent | Approved terms/targeting and documented owner review | Owner + Legal + Pricing |
| CS-01 | DESIGN-BLOCKING |  | Reviewed permission/transition proposal; no invented SLA | Product + Ops + Security; owner for new policy |



Classification totals: DESIGN 5; BUILD 16; INTEGRATION 8; LAUNCH 12. Overlaps DG/technical gates; do not sum as independent blockers.

### Technical gates (inherited, not closed by consolidation)

S02-V01 schema/migrations; V02/V03 API/consumer fixtures; V04 policy contracts; V05 integration; V06 semantic trace; V07 legal/security/DR. S03-G01–14: BIGINT, decimal, sessions, auth_version, ETag, replay, quote, leases, reserved invariants, locks, return mismatch, reversals, scan, strict validation. S04-G01 capability map, G02 SEO, G03 sessions, G04 recovery, G05 actual contract, G06 archive/discovery, G07 runtime pins. See exact S02 §12, S03 §11/16, S04 §27 and Appendix C. No gate closed by merely adding a field or rule.

### HOLD / POST-PILOT

Marketplace/supplier dashboard excluded; assistant delegation HOLD; saved addresses/branch profiles and customer standalone purchase analytics excluded; unapproved credit HOLD. Flutter architecture and Cubit/Bloc/GetIt vs Riverpod HOLD. No visual design or Figma changes.

## 7. Engineering rules and deliverables

The approved rules, skills and workflows are actual files under `.agents/` in the package; scoped entrypoints and exact contracts guide each task. They must be read explicitly if a tool does not auto-discover them. No mobile-specific file created.

### Mandatory global and scoped rules

#### global/00-global-and-authority

GL-01–20: latest explicit owner decision > Governance v39 + approved deltas > effective technical baseline > implementation evidence. Candidate and historical files never authorize features. Read `docs/business-baseline/docs/governance/authority.md`, owner register and relevant F01–14. Preserve 1P Customer Web/Mobile/Super Admin. No guest checkout, split shipment, saved addresses, supplier dashboard, third-party marketplace, silent substitution, standalone buyer purchase analytics. COD one successful confirmation; no second confirmation/24h expiry; self-cancel within inclusive 30 minutes subject to state; online hold 15m with verified PSP before release. Egyptian mobile mandatory, email optional; no invented OTP/marketing/eligibility. Discover code, reuse→extend→create; minimal diff; no unapproved architecture/scope changes. English identifiers/comments; AR/EN UI. Flutter existing architecture/rules unchanged. Mark OPEN/HOLD/NOT RUN faithfully; no gate bypass. Read S05 correction/gate register and scoped instructions. Use FR/BR/SC/TC/Operation IDs and update traceability.

#### global/01-agent-workflow

Discover existing code and applicable requirements → Analyze normal and exception paths, gates and security → Plan smallest coherent vertical slice (files/contracts/tests) → Implement authorized scope → Test actual changes → Review Git diff → Document evidence. Stop only the affected blocked work; proceed independently. Do not ask owner for routine engineering details; explicit decision required for business, scope, architecture or incompatible contract changes. A proposed correction is not evidence of execution. Never edit secrets or deploy without authorization. Use relevant skills/workflows; check their discovery in actual tool.

#### global/02-security-and-permissions

Deny by default. Distinct customer/admin principals, exact credential channels; admin cookie only, mobile customer bearer only. Sanctum, policy per operation/record, fresh active/auth_version/grant on every request including replay; scope nested resources and return 404 for foreign resources. MFA current session for finance and protected owner operations (except approved bootstrap/challenge/logout). No owner wildcard or self-check stock adjustment. Session/CSRF isolation, regenerate session, HTTPS, Secure HttpOnly cookie, exact CORS, no tokens in browser storage. Fail closed for DEP-018/022 and G03. Scan uploads before usable evidence ID, private authorized streaming, no public sensitive links. Parameter binding; field allowlists; no PAN/CVV, secrets or sensitive PII logs. Initial S02 limits (120/min public IP/principal, login 5/min identity+IP plus aggregate IP, checkout 10/min, sensitive 20/min, upload 10/min). Verify current permission under mutation lock; deny stale revocation and prevent last-owner lockout. Do not invent roles. Read S02 §1/8, S03 §6/10/11 and S04 §12.

#### global/03-errors-logging

Central stable localized API error codes, correlation X-Request-ID; no raw SQL/stack or provider payload. HTTP semantics per S02, 202 durable accepted not completed, timeout unknown not failed. Logs safe actor/scope/operation/outcome/duration; separate immutable audit and financial/stock ledgers. Audit successful sensitive effects within transaction; denial outside rollback with redaction. Never log credentials, card, phone/address, evidence or request payload. Monitor queue delay, failed jobs, unknown provider operations, backup failure, DB/disk/TLS. No invented SLA or notification policy.

#### global/04-testing-and-quality

PHPUnit backend, real MySQL independent connections for constraints/locking/concurrency, actual route/DTO contract fixtures, provider sandbox; Vitest/RTL/MSW/Playwright web, existing Flutter contract fixtures only. Test happy/negative/boundary/permission/foreign/duplicate/stale/unknown/rollback paths and AR/EN where applicable. Seed synthetic data; never use live credentials or mock payment success in production. Run pinned linters/typechecks/build, record command/environment/result. NOT RUN with reason if unavailable; no fake PASS or deletion of failing tests. Critical money/stock/security risks need direct negative and race evidence. No arbitrary coverage percentage.

#### global/05-coding-standards

English code/comments; meaningful PascalCase classes/components, camelCase methods/functions, UPPER_SNAKE_CASE constants, snake_case DB/JSON, kebab-case routes. PSR-4, PHP typed signatures and Pint; TypeScript strict, ESLint, Prettier. Minimal cohesive modules; no artificial line quota, redundant base classes, blanket any, or copying features. Use native framework first. Pin dependencies and justify additions; do not silently upgrade working repository.

#### global/06-forbidden-practices

No invented business rules, unapproved feature/provider, unauthorized architecture change, arbitrary status patch, raw model, float money, direct stock/ledger edits, destructive historical deletes, QC bypass, blind PSP retry, external I/O under DB lock, cache-only financial safety, shared staff accounts, owner wildcard, UI-only authorization, stored browser secrets, unapproved production migration/deployment, direct/force push main, mock success in production, fake test evidence, or Flutter architecture change.

#### global/07-definition-of-done

A feature is DONE only with approved FR/BR/operation IDs and no affected unresolved blocking gate; coherent DB/API/BE/UI scope; explicit auth/ownership/input; money/stock transactions, idempotency and concurrency where relevant; UI loading/empty/error/pending/unknown/conflict and AR/EN/RTL/a11y when relevant; actual happy/negative/boundary/contract/integration/regression tests, applicable linters/typecheck/build; reviewed diff/PR; updated docs/traceability and recorded evidence. A partially implemented gated slice is not full DONE. NOT RUN is not PASS; report limitations.

#### global/08-documentation

Read effective design, not superseded proposal. Maintain source decision, requirement, business rule, DB, operation, service, web owner and test links; `docs/traceability/requirements-cross-layer.json` is a pointer not semantic proof. Update one authoritative contract and controlled deltas, never duplicate divergent rules. Record date, ID, exact authority, reason, scope, affected layers/tests, gate and superseded content. Do not change source evidence; mark status APPROVED/PROPOSED/OPEN/HOLD/DEFERRED/SUPERSEDED separately from runtime.

#### global/09-real-business-scenarios

Read `docs/testing/business-scenarios.md` (SC-01–40) and `docs/testing/technical-checks.md`. For affected scenario identify source FR/BR, actor, precondition, current state, effect, rollback, errors, audit, UI and expected tests. Cross-layer scenario design is not actual acceptance evidence. Do not infer policy for OPEN scenarios.

#### react/00-architecture

WEB-D01–22 / RE-01–20. Independent apps, feature-based app→features→core (core never imports feature). Page routing/composition; Section presentation orchestration; Component props/events; Hook server state and interaction; service typed contract; central Axios. Simple page may omit redundant wrapper. No cross-app imports, Nx/Turborepo, mandatory global store, speculative shared package. Follow S04 §2–5; use existing components before adding.

#### react/01-ui-components-localization

Use Tailwind/shadcn and existing tokens; do not approve new visual identity. Separate primitives, feedback, form/data-display and feature-specific components. Render initial/loading/empty/error/paused/pending/unknown/success/conflict, retain filters and accessible focus, keyboard, labels, responsive. Use RHF/Zod, server errors by field; no duplicated business logic. i18next AR/EN; RTL/LTR including portals, localized money/date null distinct from zero. WCAG 2.2 AA target, actual evidence required. Customer catalog public SEO CSR first, test crawlability/status/canonical/hreflang; no SSR architecture without review.

#### react/02-state-networking

S04 §7–12: central Axios fixed trusted path, strict request and runtime response schemas, preserve HTTP/ETag/X-Request-ID/Retry-After/Location, no raw response. TanStack Query per scope/epoch/locale, cancel/detach old callbacks on login/logout/revoke, no stale protected data or persistent cache. localState/form/URL only appropriate non-sensitive fields. GET retries ≤2 network/503/429; no auto mutation retries/offline replay. I same immutable intent UUID and original If-Match; on timeout or reload verify known resource, no guessed new intent, affected recovery gate if ambiguous. Opaque ETag; 412/428 fresh GET and review. No optimistic financial/stock effects. 202 pending; never imply paid. Backend controls permissions; no invented effective grant from role_codes. No credentials, PII, quote or private data in browser persistent stores/URLs.

#### laravel/00-architecture

BE-D01–16 / LA-01–20. Conventional Laravel app/Http Controllers/Requests/Resources/Middleware, Models, Services, Policies, Enums, Jobs, Integrations. Route exact operation ID; controller thin; Form Request allowlist and Policy scope; direct Eloquent for simple authorized CRUD/read; Service for nontrivial business transactions. Resources explicit DTO; no raw models, hidden observers or duplicate business logic. Jobs invoke same Service with durable IDs, no independent rules. Provider adapter handles transport/verification only. No mandatory Repository/DDD framework. S03 §3–5 canonical.

#### laravel/01-business-services

S03 §7–11: outer command owns short transaction; current locked reread, idempotency → actor → customer/cart/order → liability/PO → SKU numerical ascending → lot/balance → detail → append ledger/audit. Follow per-operation lock group, no order lock after SKU. FEFO selection separate from lock order. Rollback before bounded retry max 3 total on verified concurrency error, no external calls in closure. Durable payment/refund/inbox/notification intent, afterCommit queue and scheduler recovery, fenced leases; verify provider before unknown retry. Worker timeout 60s, retry_after 90s, lease 120s, initial safe attempts 3, scan every minute; verify operational settings. Separate COD collection/settlement/receipt/allocation/recon; never auto refund. Approvals bind exact content not version alone; recheck scope.

#### api/00-contracts

AP-ENG-01–18: S02 §1/4/5 exact operation/method/path/request/DTO/flags; S03 controlled deltas and S05 correction register. REST JSON `/api/v1`, string IDs, exact EGP decimal string, UTC ISO, date-only distinct; unknown null not zero. Success status:true,message,data; lists top-level pagination (page>=1, per_page 1..100 default20, last_page min1, [] empty); failure status:false,message,code,data:null,errors?; no JSON 204; binary/CSRF/webhook ACK exceptions. Strict types, nested allowlists and null/absent semantics. Stable errors 401/403/404/409/412/422/428/429/503 etc as S02. I UUID scoped key/hash, fresh authorization before replay, full DTO verified; V strong opaque ETag on correct aggregate, stale 412 missing 428. No new route or required field without controlled review. Filter/sort/search allowlists; F02-API-002 existing search covers name/code/shade/pack. Validate OpenAPI and React/Flutter fixtures before affected operation; no Flutter architecture change.

#### database/00-physical-schema

DB-ENG-01–20: use effective S01 v1.2 and S03 §11, not historical v1.1 alone. One MySQL/InnoDB, utf8mb4, strict mode, UTC, internal BIGINT, public IDs only approved, no PHP/JS overflow, DECIMAL(14,2) money/DECIMAL(18,6) costs, exact BCMath, null unknown. FKs RESTRICT history; appropriate indexes; no disabling integrity. Migrations create dependency-safe tables then FKs, test clean + upgrade on real MySQL. Protect reservations (held/committed/exception subset released); physical=released+quarantine+blocked, eligible available=released−reserved; block expired/quality hold; consume on evidenced handover; preserve snapshots, append stock/financial corrections. G11 mismatch and G12 reversal remain affected gates. No fabricated lot or unapproved loss-budget schema. Retention/Q21 open.

### Skills catalog and concrete procedures

#### project-context

Trigger: New task or unfamiliar repository. Required reading: global/00-global-and-authority.

Steps: Read README, latest owner register, relevant Fxx and effective technical design; inspect actual repo; locate open gates and scope.

Deliverable: Source IDs, authority and scoped file list; no assumptions from historical proposals.

#### feature-analysis

Trigger: New or changed feature. Required reading: global/09-real-business-scenarios.

Steps: Extract FR/BR and source TC; map operation IDs, DB roots, service and web owner; inspect normal/negative scenarios; classify each unresolved decision.

Deliverable: Trace matrix and smallest feasible vertical slice; no gate closure without evidence.

#### feature-implementation

Trigger: Approved vertical slice. Required reading: global/01-agent-workflow.

Steps: Verify authority, plan DB/API/BE/Web/test changes; implement only unaffected scope; run regression and review diff; update traceability.

Deliverable: PR-ready slice; actual evidence, remaining gates; no full DONE if blocked.

#### react-page

Trigger: Create or change route/page. Required reading: react/00-architecture.

Steps: Inspect existing route/layout; compose thin Page with Section if needed; bind feature hook; implement states and permissions UX; translate and test.

Deliverable: Route, states, keyboard/RTL responsive evidence; no direct HTTP or invented screen policy.

#### react-component

Trigger: UI component change. Required reading: react/01-ui-components-localization.

Steps: Find existing primitive/feature component; extend props/variants if coherent; keep domain-specific UI in feature; use accessible semantics; test states.

Deliverable: Reusable component and component tests; no generic framework or cross-app import.

#### react-form

Trigger: Input or mutation form. Required reading: react/01-ui-components-localization.

Steps: Use exact S02 schema and RHF/Zod; map server field errors; preserve dirty draft/version; guard submit and I/V; handle unknown outcome.

Deliverable: Form tests for invalid, duplicate, stale and denied paths; no UI business authority.

#### react-api-integration

Trigger: Call approved API. Required reading: react/02-state-networking.

Steps: Locate operation ID; create typed service/DTO parser and scope keys; preserve headers; handle errors/empty/pending; invalidate relevant cache; verify fixture.

Deliverable: Exact contract and client tests; no raw Axios in component, new endpoint or persisted secrets.

#### react-ui-review

Trigger: Review React UI. Required reading: react/01-ui-components-localization.

Steps: Inspect actual diff, responsive widths, focus, labels, loading/error/empty/pending and RTL; verify no stale protected state; run component/E2E.

Deliverable: Severity findings and evidence; no visual approval assumed.

#### laravel-feature

Trigger: Implement backend feature. Required reading: laravel/00-architecture.

Steps: Map S02 operations to routes, requests, policy, DTO and services; inspect existing models; implement commands with required locks; add PHPUnit tests.

Deliverable: Exact routes and authorized effects; no hidden logic or duplicated rule.

#### laravel-api-endpoint

Trigger: Implement existing route. Required reading: api/00-contracts.

Steps: Read exact operation row and flags; validate strict inputs, ownership, grants; apply transaction and replay; resource projection and error mapping; route:list compare.

Deliverable: Contract + positive/negative tests; no unapproved endpoint or generic CRUD.

#### laravel-service

Trigger: Non-trivial business command. Required reading: laravel/01-business-services.

Steps: Locate aggregate/lock group; current-state guards, approval hash, idempotency; short atomic writes with audit; external I/O after commit; test rollback and race.

Deliverable: Service and state/lock tests; no HTTP globals or blind provider retry.

#### database-migration

Trigger: Schema change. Required reading: database/00-physical-schema.

Steps: Compare effective S01 and delta; inspect data, FKs/indexes and null/type changes; plan safe ordering, reversible app compatibility; test fresh and upgrade real MySQL.

Deliverable: Migration and constraints evidence; no destructive history or unapproved schema.

#### inventory-safety

Trigger: Stock/receipt/QC/reserve/pick. Required reading: database/00-physical-schema.

Steps: Check SKU/lot eligibility, physical buckets, reserve subset and FEFO; lock numeric IDs; append movement, verify independent checker and evidence; race two connections.

Deliverable: No oversell/QC bypass/false lot; prove rollback and protected exception.

#### finance-safety

Trigger: Payment/refund/settlement/financial report. Required reading: laravel/01-business-services.

Steps: Map canonical liability and sources; verify MFA/approval; exact decimal and net caps; immutable entries, verified provider evidence; test duplicate/unknown/variance.

Deliverable: No duplicate or unsupported posting, no fake zero; DG-05/07 gates respected.

#### provider-integration

Trigger: Approved external provider. Required reading: laravel/01-business-services.

Steps: Read actual contract and sandbox; scoped secrets, stable key, durable intent, verified webhook/inbox, fencing, timeouts; simulate failure and reconciliation.

Deliverable: Sandbox evidence and recovery runbook; no live provider or invented webhook semantics.

#### security-review

Trigger: Auth/permissions/privacy or release. Required reading: global/02-security-and-permissions.

Steps: Enumerate affected routes/grants/ownership and projections; test foreign resource, revocation/replay, MFA/CSRF, uploads, redacted logs; record findings.

Deliverable: Block high/critical issues; no role expansion or owner bypass.

#### testing

Trigger: Any implementation or verification. Required reading: global/04-testing-and-quality.

Steps: Select affected TC/SC and acceptance; synthetic fixtures, happy/negative/boundary and applicable race/contract/sandbox; execute real commands and retain results.

Deliverable: PASS/FAIL/NOT RUN per test with evidence, no fabricated results.

#### code-review

Trigger: Review PR/diff. Required reading: global/07-definition-of-done.

Steps: Inspect actual diff, scope, contract, permissions, locks, financial/stock invariants, UI states and tests; classify findings; block unresolved high/critical.

Deliverable: File/line evidence and suggested fix; no automatic approval of own code.

#### documentation

Trigger: Decision/contract/feature change. Required reading: global/08-documentation.

Steps: Identify authoritative source; preserve original; record controlled delta, date/approval/status and affected FR/BR/DB/API/BE/UI/TC; verify links.

Deliverable: Updated source-of-truth and traceability; no silent rewrite.

#### bug-fixing

Trigger: Defect report. Required reading: global/01-agent-workflow.

Steps: Reproduce with safe data; locate violated approved invariant; smallest fix; regression happy/negative; review side effects and report.

Deliverable: Reproduction and regression evidence; no unrelated refactor or business invention.

#### release-review

Trigger: Release candidate. Required reading: global/07-definition-of-done.

Steps: Check gate register, protected PR/CI, pinned build, migration/backup/restore, staging smoke/E2E, approved provider and security evidence; plan rollback/forward fix.

Deliverable: Explicit authorized release decision; no launch if gates or tests missing.

### Workflows

- implement-feature: feature-analysis → feature-implementation → testing → code-review → documentation

- create-api-endpoint: laravel-api-endpoint → laravel-service → testing → code-review

- create-page: react-page → react-api-integration → react-ui-review → testing

- create-component: react-component → react-ui-review → testing

- create-form: react-form → react-api-integration → testing

- create-database-migration: database-migration → testing → code-review → documentation

- integrate-provider: provider-integration → security-review → testing → release-review

- fix-bug: bug-fixing → testing → code-review

- review-code: code-review → testing

- review-security: security-review → testing

- review-architecture: project-context → feature-analysis → code-review

- modify-business-rule: project-context → feature-analysis → documentation → feature-implementation → testing

- update-documentation: documentation → code-review

- prepare-release: release-review → security-review → testing

- recover-incident: release-review → finance-safety → inventory-safety → documentation

### AGENTS.md structure

Root: scope, authority, mandatory reading, development process, business/security constraints, contract/DB standards, testing/change control/DoD. Scoped backend and two React entrypoints refer to global rules, appropriate tech docs, operation registry and actual commands. Existing mobile untouched.

## 8. Evidence limitations and acceptance

Document checks: executed structural extraction and comparison only. Full independent per-field/acceptance semantic audit not complete; per-operation OpenAPI executable artifact not created; no SQL DDL execution. All 158 check executions, 40 scenarios, 90 source tests, API execution, provider sandbox, real concurrency, security, React build/lint/tests, actual Flutter parser, load, restore drill, deployment and UAT NOT RUN. No repository or runtime. Approved baseline can proceed with unaffected foundation after appropriate actual setup; complete build conditional, integration gated, launch NOT READY. This package does not authorize production operations or close Q21.

## Appendix A. Individual technical checks

Inherited source review evidence plus S05 cross-layer structural verification. REVIEWED is not PASS; OPEN includes proof/policy dependencies. All execution NOT RUN. Source line numbers refer to unchanged source-references files.
## DB — 64
Source: `01_Database_Design_and_Rules_PROPOSED.md`. Original review rows (last column is source line).
- **DB-01** — Business Purpose — REVIEWED / design only; §4 dictionary / §5 guards (L1940; runtime NOT RUN).
- **DB-02** — Requirement Mapping — OPEN / proposed structure, dependent policy or detailed verification remains; §10 traceability (candidate mapping) (L1941; runtime NOT RUN).
- **DB-03** — Entity Boundaries — REVIEWED / design only; §4 dictionary / §5 guards (L1942; runtime NOT RUN).
- **DB-04** — Cardinality — REVIEWED / design only; §4 dictionary / §5 guards (L1943; runtime NOT RUN).
- **DB-05** — Optional Relationships — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1944; runtime NOT RUN).
- **DB-06** — Normalization — REVIEWED / design only; §4 dictionary / §5 guards (L1945; runtime NOT RUN).
- **DB-07** — Historical Snapshots — REVIEWED / design only; §4 dictionary / §5 guards (L1946; runtime NOT RUN).
- **DB-08** — Source of Truth — REVIEWED / design only; §4 dictionary / §5 guards (L1947; runtime NOT RUN).
- **DB-09** — Entity Lifecycle — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1948; runtime NOT RUN).
- **DB-10** — Scope Control — REVIEWED / design only; §4 dictionary / §5 guards (L1949; runtime NOT RUN).
- **DB-11** — Primary Keys — REVIEWED / design only; §4 dictionary / §5 guards (L1950; runtime NOT RUN).
- **DB-12** — Foreign Keys — REVIEWED / design only; §4 dictionary / §5 guards (L1951; runtime NOT RUN).
- **DB-13** — Unique Constraints — REVIEWED / design only; §4 dictionary / §5 guards (L1952; runtime NOT RUN).
- **DB-14** — Data Types — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1953; runtime NOT RUN).
- **DB-15** — Nullability — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1954; runtime NOT RUN).
- **DB-16** — Default Values — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1955; runtime NOT RUN).
- **DB-17** — Check Constraints — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1956; runtime NOT RUN).
- **DB-18** — Money Precision — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1957; runtime NOT RUN).
- **DB-19** — Quantity & Units — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1958; runtime NOT RUN).
- **DB-20** — Date & Time — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1959; runtime NOT RUN).
- **DB-21** — Unicode & Collation — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1960; runtime NOT RUN).
- **DB-22** — Delete Behavior — REVIEWED / design only; §4 dictionary / §5 guards (L1961; runtime NOT RUN).
- **DB-23** — Atomic Operations — REVIEWED / design only; §4 dictionary / §5 guards (L1962; runtime NOT RUN).
- **DB-24** — Row Locking — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1963; runtime NOT RUN).
- **DB-25** — Isolation — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1964; runtime NOT RUN).
- **DB-26** — Deadlock Handling — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1965; runtime NOT RUN).
- **DB-27** — Idempotency Constraints — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1966; runtime NOT RUN).
- **DB-28** — Inventory Consistency — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1967; runtime NOT RUN).
- **DB-29** — Financial Consistency — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1968; runtime NOT RUN).
- **DB-30** — State Integrity — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1969; runtime NOT RUN).
- **DB-31** — Concurrent Updates — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1970; runtime NOT RUN).
- **DB-32** — Rollback — REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards (L1971; runtime NOT RUN).
- **DB-33** — SKU & Variants — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1972; runtime NOT RUN).
- **DB-34** — Batch Tracking — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1973; runtime NOT RUN).
- **DB-35** — Stock Movements — REVIEWED / design only; §4 dictionary / §5 guards (L1974; runtime NOT RUN).
- **DB-36** — Reservations — REVIEWED / design only; §4 dictionary / §5 guards (L1975; runtime NOT RUN).
- **DB-37** — Purchase History — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1976; runtime NOT RUN).
- **DB-38** — Price History — REVIEWED / design only; §4 dictionary / §5 guards (L1977; runtime NOT RUN).
- **DB-39** — Order Snapshots — REVIEWED / design only; §4 dictionary / §5 guards (L1978; runtime NOT RUN).
- **DB-40** — Payment Attempts — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1979; runtime NOT RUN).
- **DB-41** — Refund History — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1980; runtime NOT RUN).
- **DB-42** — COD Reconciliation — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1981; runtime NOT RUN).
- **DB-43** — Shipping Attempts — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1982; runtime NOT RUN).
- **DB-44** — Returns & QC — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1983; runtime NOT RUN).
- **DB-45** — Approvals — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1984; runtime NOT RUN).
- **DB-46** — Audit History — OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards (L1985; runtime NOT RUN).
- **DB-47** — Index Strategy — REVIEWED / design only; §6 migration/security/tests (L1986; runtime NOT RUN).
- **DB-48** — Composite Indexes — REVIEWED / design only; §6 migration/security/tests (L1987; runtime NOT RUN).
- **DB-49** — Query Plans — REVIEWED / runtime NOT RUN; §6 migration/security/tests (L1988; runtime NOT RUN).
- **DB-50** — Redundant Indexes — REVIEWED / runtime NOT RUN; §6 migration/security/tests (L1989; runtime NOT RUN).
- **DB-51** — Reporting Queries — OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests (L1990; runtime NOT RUN).
- **DB-52** — Migrations — REVIEWED / runtime NOT RUN; §6 migration/security/tests (L1991; runtime NOT RUN).
- **DB-53** — Seeders & Factories — REVIEWED / runtime NOT RUN; §6 migration/security/tests (L1992; runtime NOT RUN).
- **DB-54** — Schema Documentation — OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests (L1993; runtime NOT RUN).
- **DB-55** — Least Privilege — OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests (L1994; runtime NOT RUN).
- **DB-56** — Password Hashing — OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests (L1995; runtime NOT RUN).
- **DB-57** — Sensitive Data — OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests (L1996; runtime NOT RUN).
- **DB-58** — Secrets Management — OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests (L1997; runtime NOT RUN).
- **DB-59** — Financial Record Protection — REVIEWED / design only; §6 migration/security/tests (L1998; runtime NOT RUN).
- **DB-60** — Data Retention — OPEN / proposed structure, dependent policy or detailed verification remains; §9 DEP-016/017, Q21 (L1999; runtime NOT RUN).
- **DB-61** — Backups — OPEN / proposed structure, dependent policy or detailed verification remains; §9 DEP-016/017, Q21 (L2000; runtime NOT RUN).
- **DB-62** — Restore Testing — OPEN / proposed structure, dependent policy or detailed verification remains; §9 DEP-016/017, Q21 (L2001; runtime NOT RUN).
- **DB-63** — Environment Separation — OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests (L2002; runtime NOT RUN).
- **DB-64** — Integrity Testing — REVIEWED / runtime NOT RUN; §6 migration/security/tests (L2003; runtime NOT RUN).
## API — 48
Source: `02_API_Design_and_Rules_APPROVED.md`. Original review rows (last column is source line).
- **API-01** — Purpose & Traceability — OPEN (affected) — §5 operation/source + §11 all source IDs; verify individual semantic links — NOT RUN (L693; runtime NOT RUN).
- **API-02** — HTTP Method — REVIEWED — §1 REST semantics and §5 routes — NOT RUN (L694; runtime NOT RUN).
- **API-03** — Resource Naming — REVIEWED — §5 plural routes, aliases superseded — NOT RUN (L695; runtime NOT RUN).
- **API-04** — API Versioning — REVIEWED — §1 v1 and breaking change rules — NOT RUN (L696; runtime NOT RUN).
- **API-05** — Request Schema — REVIEWED — §4/5 inline types, optional and required keys — NOT RUN (L697; runtime NOT RUN).
- **API-06** — Response Schema — REVIEWED — §4 DTO projections and nullability — NOT RUN (L698; runtime NOT RUN).
- **API-07** — Status Codes — REVIEWED — §1/5 common + operation statuses — NOT RUN (L699; runtime NOT RUN).
- **API-08** — Error Codes — REVIEWED — §1 stable errors + guard mapping — NOT RUN (L700; runtime NOT RUN).
- **API-09** — Examples — REVIEWED — §1 success/failure; consumer fixtures §7 — NOT RUN (L701; runtime NOT RUN).
- **API-10** — Documentation — OPEN (affected) — this contract prior to implementation; OpenAPI generation/validation S03 — NOT RUN (L702; runtime NOT RUN).
- **API-11** — Authentication — OPEN (affected) — §1/5 separate principal guards; auth method gate — NOT RUN (L703; runtime NOT RUN).
- **API-12** — Authorization — OPEN (affected) — §5/8 capabilities; actual grant map DG-01/DEP-018/CS-01 — NOT RUN (L704; runtime NOT RUN).
- **API-13** — Ownership — REVIEWED — §4/5 ownership incl nested IDs — NOT RUN (L705; runtime NOT RUN).
- **API-14** — Field-level Security — REVIEWED — §4/7 explicit projections and finance MFA — NOT RUN (L706; runtime NOT RUN).
- **API-15** — Mass Assignment — REVIEWED — §1/4 only allowlisted keys — NOT RUN (L707; runtime NOT RUN).
- **API-16** — Input Validation — REVIEWED — §1/4 types/limits/semantic guard — NOT RUN (L708; runtime NOT RUN).
- **API-17** — Rate Limiting — REVIEWED — §1 defaults, tune S05 — NOT RUN (L709; runtime NOT RUN).
- **API-18** — HTTPS — OPEN (affected) — §1/7 TLS, deployment S05 — NOT RUN (L710; runtime NOT RUN).
- **API-19** — Session & CSRF — OPEN (affected) — §1/7 web session CSRF, integration test — NOT RUN (L711; runtime NOT RUN).
- **API-20** — Financial 2FA — OPEN (affected) — §1/7 all finance access 2FA; DEP-018 — NOT RUN (L712; runtime NOT RUN).
- **API-21** — Secure Upload — OPEN (affected) — §7 secure upload; scanner/retention evidence gate — NOT RUN (L713; runtime NOT RUN).
- **API-22** — Privacy — OPEN (affected) — §7 redaction/retention; DEP-017 — NOT RUN (L714; runtime NOT RUN).
- **API-23** — Pagination — REVIEWED — §1 L, empty and bounds — NOT RUN (L715; runtime NOT RUN).
- **API-24** — Filtering — REVIEWED — §5 named filters — NOT RUN (L716; runtime NOT RUN).
- **API-25** — Sorting — REVIEWED — §1/5 stable order and allowed sorts — NOT RUN (L717; runtime NOT RUN).
- **API-26** — Search — REVIEWED — §1/5 supported search — NOT RUN (L718; runtime NOT RUN).
- **API-27** — Idempotency — REVIEWED — §1/R10 S01 persisted idempotency — NOT RUN (L719; runtime NOT RUN).
- **API-28** — Concurrency — REVIEWED — §1/R08/R09 locking + ETag — NOT RUN (L720; runtime NOT RUN).
- **API-29** — Transaction Boundaries — OPEN (affected) — §3 lock order and atomic effects; S03 per-operation lock map — NOT RUN (L721; runtime NOT RUN).
- **API-30** — State Validation — OPEN (affected) — §3/5 domain guard, enums and gates — NOT RUN (L722; runtime NOT RUN).
- **API-31** — Stale Data — REVIEWED — §2 quote token and revalidation — NOT RUN (L723; runtime NOT RUN).
- **API-32** — Timeouts — REVIEWED — §1/6 timeout and unknown — NOT RUN (L724; runtime NOT RUN).
- **API-33** — Safe Retries — REVIEWED — §1/6 retry safe keys — NOT RUN (L725; runtime NOT RUN).
- **API-34** — Webhook Verification — OPEN (affected) — §6 verified provider contract pending — NOT RUN (L726; runtime NOT RUN).
- **API-35** — External Failure — OPEN (affected) — §6 durable recovery; provider tests pending — NOT RUN (L727; runtime NOT RUN).
- **API-36** — Auditability — REVIEWED — §1/7 audit and correlation — NOT RUN (L728; runtime NOT RUN).
- **API-37** — Happy Path — REVIEWED — §4/5 AT happy paths — NOT RUN (L729; runtime NOT RUN).
- **API-38** — Invalid Input — REVIEWED — §4/5 AT validation — NOT RUN (L730; runtime NOT RUN).
- **API-39** — Boundary Values — REVIEWED — §10 quantity/time/price boundaries — NOT RUN (L731; runtime NOT RUN).
- **API-40** — Permission Denial — REVIEWED — §5/8 AT denial — NOT RUN (L732; runtime NOT RUN).
- **API-41** — Duplicate Requests — REVIEWED — §1/10 AT replay — NOT RUN (L733; runtime NOT RUN).
- **API-42** — Concurrent Requests — OPEN (affected) — §3/10 concurrency, real MySQL test pending — NOT RUN (L734; runtime NOT RUN).
- **API-43** — Empty Results — REVIEWED — §1/7 empty fixtures — NOT RUN (L735; runtime NOT RUN).
- **API-44** — Localization — REVIEWED — §1/7 AR/EN — NOT RUN (L736; runtime NOT RUN).
- **API-45** — Performance — OPEN (affected) — §7 query plan and load pending — NOT RUN (L737; runtime NOT RUN).
- **API-46** — Backward Compatibility — OPEN (affected) — §1/7 consumer compatibility pending — NOT RUN (L738; runtime NOT RUN).
- **API-47** — Logging & Monitoring — OPEN (affected) — §7 monitoring/audit, deployment pending — NOT RUN (L739; runtime NOT RUN).
- **API-48** — Acceptance Criteria — OPEN (affected) — §10/11 acceptance trace, runtime not run — NOT RUN (L740; runtime NOT RUN).
## BE — 24
Source: `03_Laravel_Backend_Architecture_and_Rules_APPROVED.md`. Original review rows (last column is source line).
- **BE-01** — REVIEWED §2–3 conventional layout — scaffolding/version pin (L553; runtime NOT RUN).
- **BE-02** — REVIEWED §4,12 thin Controller — endpoint implementation (L554; runtime NOT RUN).
- **BE-03** — REVIEWED §5,12 strict Requests — G14 fixture (L555; runtime NOT RUN).
- **BE-04** — REVIEWED §4,8 services as needed — state regression (L556; runtime NOT RUN).
- **BE-05** — REVIEWED §4 Eloquent direct — G01 upper-bound/SQL (L557; runtime NOT RUN).
- **BE-06** — REVIEWED §5 Resources — OPEN G06 replay/consumer (L558; runtime NOT RUN).
- **BE-07** — REVIEWED §6 policies — OPEN grant/MFA gates (L559; runtime NOT RUN).
- **BE-08** — REVIEWED §4 DI — container implementation (L560; runtime NOT RUN).
- **BE-09** — REVIEWED §8 separate enums — gated provider/legal enum mapping (L561; runtime NOT RUN).
- **BE-10** — REVIEWED §8 explicit transitions — actual transition tests (L562; runtime NOT RUN).
- **BE-11** — REVIEWED §7 outer local transaction — MySQL atomic rollback (L563; runtime NOT RUN).
- **BE-12** — REVIEWED §7/Appendix A lock map — OPEN SQL order and concurrency proof (L564; runtime NOT RUN).
- **BE-13** — REVIEWED §7.2 persistent I — OPEN replay fixture, unique constraints (L565; runtime NOT RUN).
- **BE-14** — REVIEWED §5 central exceptions — exact HTTP/error fixtures (L566; runtime NOT RUN).
- **BE-15** — REVIEWED §9 logging redaction — no-leak tests (L567; runtime NOT RUN).
- **BE-16** — REVIEWED §9 audit atomic/append — OPEN typed evidence and privacy mapping (L568; runtime NOT RUN).
- **BE-17** — REVIEWED §9 queue/recovery — G08 crash/fence test (L569; runtime NOT RUN).
- **BE-18** — REVIEWED §9 scheduler — overlap and actual calendar (L570; runtime NOT RUN).
- **BE-19** — REVIEWED §10 storage — OPEN scanner/retention proof (L571; runtime NOT RUN).
- **BE-20** — REVIEWED §4 bounded query — EXPLAIN/N+1 tests (L572; runtime NOT RUN).
- **BE-21** — REVIEWED §10 config — actual env/secret setup (L573; runtime NOT RUN).
- **BE-22** — REVIEWED §9 adapters — OPEN provider contracts/sandbox (L574; runtime NOT RUN).
- **BE-23** — REVIEWED §4 naming/Pint — run format/dependency checks (L575; runtime NOT RUN).
- **BE-24** — REVIEWED §13 test design — OPEN all runtime tests NOT RUN (L576; runtime NOT RUN).
## WEB — 22
Source: `04_React_Web_Architecture_and_Rules_APPROVED.md`. Original review rows (last column is source line).
- **WEB-01** — Feature-based Architecture — §3–4 — REVIEWED — NOT RUN (L887; runtime NOT RUN).
- **WEB-02** — TypeScript Strict Mode — §7,20 — REVIEWED — NOT RUN (L888; runtime NOT RUN).
- **WEB-03** — Thin Pages — §4,20.1 — REVIEWED — NOT RUN (L889; runtime NOT RUN).
- **WEB-04** — Reusable Components — §5 — REVIEWED — NOT RUN (L890; runtime NOT RUN).
- **WEB-05** — Central HTTP Client — §7; G03/G05 transport proof — REVIEWED design — NOT RUN (L891; runtime NOT RUN).
- **WEB-06** — Server State — §6,8 — REVIEWED — NOT RUN (L892; runtime NOT RUN).
- **WEB-07** — Local State — §6 — REVIEWED — NOT RUN (L893; runtime NOT RUN).
- **WEB-08** — Form Validation — §10 — REVIEWED — NOT RUN (L894; runtime NOT RUN).
- **WEB-09** — Authentication — §12, G03 DEP-018/022 — CONDITIONAL — NOT RUN (L895; runtime NOT RUN).
- **WEB-10** — Route Guards — §11–12, G01 — CONDITIONAL — NOT RUN (L896; runtime NOT RUN).
- **WEB-11** — UI States — §13 — REVIEWED — NOT RUN (L897; runtime NOT RUN).
- **WEB-12** — Error Boundary — §13 — REVIEWED — NOT RUN (L898; runtime NOT RUN).
- **WEB-13** — Pagination — §14 — REVIEWED — NOT RUN (L899; runtime NOT RUN).
- **WEB-14** — Cache Invalidation — §8,12 — REVIEWED — NOT RUN (L900; runtime NOT RUN).
- **WEB-15** — Design Tokens — §16 — REVIEWED structure — NOT RUN (L901; runtime NOT RUN).
- **WEB-16** — Localization — §15 — REVIEWED — NOT RUN (L902; runtime NOT RUN).
- **WEB-17** — Responsive Design — §17 — REVIEWED — NOT RUN (L903; runtime NOT RUN).
- **WEB-18** — Accessibility — §18 — REVIEWED target — NOT RUN (L904; runtime NOT RUN).
- **WEB-19** — SEO — §19 G02 — CONDITIONAL — NOT RUN (L905; runtime NOT RUN).
- **WEB-20** — Duplicate Submission — §9 G04/S03-G06 — CONDITIONAL — NOT RUN (L906; runtime NOT RUN).
- **WEB-21** — Code Quality — §20 — REVIEWED — NOT RUN (L907; runtime NOT RUN).
- **WEB-22** — Testing — §23 — REVIEWED PLAN — NOT RUN (L908; runtime NOT RUN).

## Appendix B. Individual real business scenarios

All 40 have source design evidence in each session; actual tests NOT RUN. S05 unresolved paths remain gated (see report).
## SC-01
- S01 L1895: customer, two carts last unit → SKU/lot lock, one reserve, other rollback — 409 insufficient stock, refresh — REVIEWED / NOT RUN
- S02 L746: عميلان يطلبان آخر قطعة — `POST /orders` — two carts last unit; one 201, other 409 INSUFFICIENT_STOCK, no oversell — NOT RUN
- S03 L1054: عميلان يطلبان آخر قطعة — `POST /orders` — two carts last unit; one 201, other 409 INSUFFICIENT_STOCK, no oversell — NOT RUN — CHECKOUT
- S04 L1344: عميلان يطلبان آخر قطعة — Checkout loser gets stock issue; refresh cart, no oversell claim. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-02
- S01 L1896: same cart retry → unique scoped request and cart — same result, mismatch 409 — REVIEWED / NOT RUN
- S02 L747: ضغط Checkout مرتين — `POST /orders` — same key+cart one order, same result; changed key same cart no second order — NOT RUN
- S03 L1055: ضغط Checkout مرتين — `POST /orders` — same key+cart one order, same result; changed key same cart no second order — NOT RUN — CHECKOUT
- S04 L1345: ضغط Checkout مرتين — Synchronous guard plus same I key; no second order. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-03
- S01 L1897: commit before network loss → read persisted result — return same order — REVIEWED / NOT RUN
- S02 L748: انقطاع الشبكة بعد إنشاء الطلب — `POST /orders` — lost response after commit; same key safe original logical result — NOT RUN
- S03 L1056: انقطاع الشبكة بعد إنشاء الطلب — `POST /orders` — lost response after commit; same key safe original logical result — NOT RUN — CHECKOUT
- S04 L1346: انقطاع الشبكة بعد إنشاء الطلب — Unknown outcome recovery; no new key on lost response. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-04
- S01 L1898: changed quote → no reserve/commit before explicit assent — show revised quote — REVIEWED / NOT RUN
- S02 L749: تغير السعر أثناء Checkout — `POST /checkout/preview → POST /orders` — changed quote → 409 PRICE_CHANGED_RECONFIRM; new explicit assent, no reserve — NOT RUN
- S03 L1057: تغير السعر أثناء Checkout — `POST /checkout/preview → POST /orders` — changed quote → 409 PRICE_CHANGED_RECONFIRM; new explicit assent, no reserve — NOT RUN — CHECKOUT
- S04 L1347: تغير السعر أثناء Checkout — Fresh preview and review new price, not second COD confirmation. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-05
- S01 L1899: quantity changed → recheck locked balances — 409 / update cart — REVIEWED / NOT RUN
- S02 L750: تغير كمية متاحة في السلة — `PUT /cart/items/{sku_id} → POST /orders` — changed quantity under lock → 409, refresh — NOT RUN
- S03 L1058: تغير كمية متاحة في السلة — `PUT /cart/items/{sku_id} → POST /orders` — changed quantity under lock → 409, refresh — NOT RUN — CART/CHECKOUT
- S04 L1348: تغير كمية متاحة في السلة — Invalidate quote, refresh cart and eligibility. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-06
- S01 L1900: COD eligible → committed once, no second expiry — confirmed order once — REVIEWED / NOT RUN
- S02 L751: COD ناجح — `POST /orders` — COD confirmed once, committed stock, no 24h expiry job — NOT RUN
- S03 L1059: COD ناجح — `POST /orders` — COD confirmed once, committed stock, no 24h expiry job — NOT RUN — CHECKOUT
- S04 L1349: COD ناجح — Confirmed COD unpaid; no second confirmation or 24h expiry. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-07
- S01 L1901: online hold 15m → verify before release; unknown protected — pending/expired actual status — REVIEWED / affected gate OPEN / NOT RUN
- S02 L752: انتهاء حجز الدفع 15 دقيقة — `GET /orders/{id}/payment + expiry job` — 15m definitive unpaid release; unknown protected exception — NOT RUN
- S03 L1060: انتهاء حجز الدفع 15 دقيقة — `GET /orders/{id}/payment + expiry job` — 15m definitive unpaid release; unknown protected exception — NOT RUN — PAYMENT
- S04 L1350: انتهاء حجز الدفع 15 دقيقة — Countdown advisory, GET actual order/payment, unknown protected. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-08
- S01 L1902: late capture → suspense, no auto stock — show review/actual payment — REVIEWED / affected gate OPEN / NOT RUN
- S02 L753: وصول الدفع بعد انتهاء الحجز — `POST /webhooks/payments/{provider}` — late success suspense, no auto order/hold resurrection — NOT RUN
- S03 L1061: وصول الدفع بعد انتهاء الحجز — `POST /webhooks/payments/{provider}` — late success suspense, no auto order/hold resurrection — NOT RUN — PAYMENT/WEBHOOK
- S04 L1351: وصول الدفع بعد انتهاء الحجز — Customer status and finance suspense separate; no auto resurrection. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-09
- S01 L1903: orphan charge → unapplied receipt — support/finance review — REVIEWED / affected gate OPEN / NOT RUN
- S02 L754: خصم مال دون إنشاء طلب — `POST /webhooks/payments/{provider}` — orphan charge records verified suspense, no new order — NOT RUN
- S03 L1062: خصم مال دون إنشاء طلب — `POST /webhooks/payments/{provider}` — orphan charge records verified suspense, no new order — NOT RUN — PAYMENT/WEBHOOK
- S04 L1352: خصم مال دون إنشاء طلب — Admin suspense evidence, no new order or retry charge. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-10
- S01 L1904: verified duplicate event → unique event and posting key — ack same effect — REVIEWED / NOT RUN
- S02 L755: Payment webhook مكرر — `POST /webhooks/payments/{provider}` — duplicate ACK, one effect; mismatch hash conflict — NOT RUN
- S03 L1063: Payment webhook مكرر — `POST /webhooks/payments/{provider}` — duplicate ACK, one effect; mismatch hash conflict — NOT RUN — WEBHOOK
- S04 L1353: Payment webhook مكرر — W backend only; UI GET shows verified single effect. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-11
- S01 L1905: out-of-order callback → state guard and verify — no false regression — REVIEWED / NOT RUN
- S02 L756: أحداث الدفع بترتيب خاطئ — `POST /webhooks/payments/{provider}` — out-of-order authoritative query, no regression — NOT RUN
- S03 L1064: أحداث الدفع بترتيب خاطئ — `POST /webhooks/payments/{provider}` — out-of-order authoritative query, no regression — NOT RUN — WEBHOOK/PAYMENT
- S04 L1354: أحداث الدفع بترتيب خاطئ — W backend only; UI never regresses by local callback order. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-12
- S01 L1906: own confirmed <=30m and valid state → release safe claims — cancelled, refund separate — REVIEWED / NOT RUN
- S02 L757: إلغاء خلال 30 دقيقة — `POST /orders/{id}/cancel` — 30:00 inclusive and valid state cancel/release; refund separate — NOT RUN
- S03 L1065: إلغاء خلال 30 دقيقة — `POST /orders/{id}/cancel` — 30:00 inclusive and valid state cancel/release; refund separate — NOT RUN — ORDER
- S04 L1355: إلغاء خلال 30 دقيقة — Use current ETag and allowed action, server inclusive boundary. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-13
- S01 L1907: after 30m → no self mutation, support — case request — REVIEWED / NOT RUN
- S02 L758: إلغاء بعد المهلة — `POST /orders/{id}/cancel` — 30:01 → 409 CANCEL_WINDOW_CLOSED, support case — NOT RUN
- S03 L1066: إلغاء بعد المهلة — `POST /orders/{id}/cancel` — 30:01 → 409 CANCEL_WINDOW_CLOSED, support case — NOT RUN — ORDER/CASE
- S04 L1356: إلغاء بعد المهلة — 409 cancel window closed, support path. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-14
- S01 L1908: pre-handover support + assent → new revision and financial check — show actual revised order — REVIEWED / affected gate OPEN / NOT RUN
- S02 L759: تعديل طلب مؤكد — `POST /admin/amendments/{id}/apply` — exact assent/current revision and finance guard, append history — NOT RUN
- S03 L1067: تعديل طلب مؤكد — `POST /admin/amendments/{id}/apply` — exact assent/current revision and finance guard, append history — NOT RUN — ORDER
- S04 L1357: تعديل طلب مؤكد — Exact proposal/hash, assent then separate apply, immutable snapshot. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-15
- S01 L1909: disable SKU → immutable history — old order remains — REVIEWED / NOT RUN
- S02 L760: حذف/تعطيل منتج مباع — `POST /admin/skus/{id}/unpublish` — historic order snapshots unchanged — NOT RUN
- S03 L1068: حذف/تعطيل منتج مباع — `POST /admin/skus/{id}/unpublish` — historic order snapshots unchanged — NOT RUN — SKU
- S04 L1358: حذف/تعطيل منتج مباع — Published catalog refresh; historical order names/price preserved. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-16
- S01 L1910: new purchase price → new receipt layer — history unchanged — REVIEWED / NOT RUN
- S02 L761: تغير سعر شراء موزع — `POST /admin/receipts` — new lot/cost layer; old pick cost unchanged — NOT RUN
- S03 L1069: تغير سعر شراء موزع — `POST /admin/receipts` — new lot/cost layer; old pick cost unchanged — NOT RUN — RECEIPT
- S04 L1359: تغير سعر شراء موزع — New receipt cost only; finance access MFA, history unchanged. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-17
- S01 L1911: partial PO receipt → sum actual, QC separately — remaining accurately — REVIEWED / NOT RUN
- S02 L762: استلام جزئي لأمر شراء — `POST /admin/receipts` — partial actual received, remaining computed, excess dispute — NOT RUN
- S03 L1070: استلام جزئي لأمر شراء — `POST /admin/receipts` — partial actual received, remaining computed, excess dispute — NOT RUN — RECEIPT
- S04 L1360: استلام جزئي لأمر شراء — Actual vs accepted quantities, remaining/dispute server projection. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-18
- S01 L1912: QC reject → quarantine/blocked not released — not sellable — REVIEWED / NOT RUN
- S02 L763: رفض QC — `POST /admin/receipts/{id}/qc` — reject/block no available quantity — NOT RUN
- S03 L1071: رفض QC — `POST /admin/receipts/{id}/qc` — reject/block no available quantity — NOT RUN — RECEIPT
- S04 L1361: رفض QC — QC reject/block never appears available. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-19
- S01 L1913: expiry invalid → no reserve/dispatch — unavailable; cutoff gate — REVIEWED / affected gate OPEN / NOT RUN
- S02 L764: انتهاء صلاحية Batch — `POST /orders` — expired/insufficient shelf life excluded — NOT RUN
- S03 L1072: انتهاء صلاحية Batch — `POST /orders` — expired/insufficient shelf life excluded — NOT RUN — CHECKOUT/LOT
- S04 L1362: انتهاء صلاحية Batch — Availability from server; no client batch expiry authority. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-20
- S01 L1914: multiple eligible lots → FEFO with actual trace — pick actual lot — REVIEWED / NOT RUN
- S02 L765: عدة Batches لنفس SKU — `POST /admin/picks` — FEFO valid actual lot, trace reservation — NOT RUN
- S03 L1073: عدة Batches لنفس SKU — `POST /admin/picks` — FEFO valid actual lot, trace reservation — NOT RUN — PICK
- S04 L1363: عدة Batches لنفس SKU — FEFO server pick, actual lot evidence. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-21
- S01 L1915: count difference → recount + independent checker — pending until approved — REVIEWED / NOT RUN
- S02 L766: فرق الجرد — `POST /admin/stock-adjustments/{id}/approve` — independent checker, recount, stale balance no post — NOT RUN
- S03 L1074: فرق الجرد — `POST /admin/stock-adjustments/{id}/approve` — independent checker, recount, stale balance no post — NOT RUN — COUNT
- S04 L1364: فرق الجرد — Recount and independent checker, stale ETag review. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-22
- S01 L1916: damage → movement/source + verified cost — audit and inventory update — REVIEWED / NOT RUN
- S02 L767: تلف المخزون — `POST /admin/inventory/lots/{id}/block` — protect claim, no availability; approved damage movement via correction flow — NOT RUN
- S03 L1075: تلف المخزون — `POST /admin/inventory/lots/{id}/block` — protect claim, no availability; approved damage movement via correction flow — NOT RUN — COUNT/LOT
- S04 L1365: تلف المخزون — Block/exception from server, no direct balance edit. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-23
- S01 L1917: short pick → pause exception, no split — support flow DG-02 — REVIEWED / affected gate OPEN / NOT RUN
- S02 L768: نقص عند تجهيز الطلب — `POST /admin/picks/{id}/exceptions` — pause, DG-02 no split or auto cancel — NOT RUN
- S03 L1076: نقص عند تجهيز الطلب — `POST /admin/picks/{id}/exceptions` — pause, DG-02 no split or auto cancel — NOT RUN — PICK/ORDER
- S04 L1366: نقص عند تجهيز الطلب — Pause and evidence; no split/auto cancel; DG-02. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-24
- S01 L1918: first fail → attempt 1 evidence — notify before retry — REVIEWED / affected gate OPEN / NOT RUN
- S02 L769: فشل أول توصيل — `POST /admin/shipments/{id}/attempts` — attempt1 failure evidence, required prior notice for #2 — NOT RUN
- S03 L1077: فشل أول توصيل — `POST /admin/shipments/{id}/attempts` — attempt1 failure evidence, required prior notice for #2 — NOT RUN — DELIVERY
- S04 L1367: فشل أول توصيل — Show failure evidence; attempt2 gated until prior notice. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-25
- S01 L1919: second fail → notice guard, RTS — actual RTS, quarantine on arrival — REVIEWED / affected gate OPEN / NOT RUN
- S02 L770: فشل ثاني توصيل — `POST /admin/shipments/{id}/attempts` — attempt2 valid prior notice, RTS after fail; no #3; quarantine on actual arrival — NOT RUN
- S03 L1078: فشل ثاني توصيل — `POST /admin/shipments/{id}/attempts` — attempt2 valid prior notice, RTS after fail; no #3; quarantine on actual arrival — NOT RUN — RTS/DELIVERY
- S04 L1368: فشل ثاني توصيل — No attempt3; RTS intake and QC separately. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-26
- S01 L1920: COD refused → manual review only — no auto ban — REVIEWED / NOT RUN
- S02 L771: رفض استلام COD — `POST /admin/cod-reviews` — manual review only; owner reversible decision — NOT RUN
- S03 L1079: رفض استلام COD — `POST /admin/cod-reviews` — manual review only; owner reversible decision — NOT RUN — COD-REVIEW
- S04 L1369: رفض استلام COD — Manual reversible owner review, no automatic restriction. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-27
- S01 L1921: courier collected → receivable not company receipt — separate statuses — REVIEWED / affected gate OPEN / NOT RUN
- S02 L772: تحصيل شركة الشحن دون تحويل — `POST /admin/cod-collections` — actual collection not company receipt; overdue per contract — NOT RUN
- S03 L1080: تحصيل شركة الشحن دون تحويل — `POST /admin/cod-collections` — actual collection not company receipt; overdue per contract — NOT RUN — COD/SETTLEMENT
- S04 L1370: تحصيل شركة الشحن دون تحويل — Collection separate from actual receipt; overdue per source. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-28
- S01 L1922: short transfer → variance and investigation — show unmatched — REVIEWED / affected gate OPEN / NOT RUN
- S02 L773: تحويل أقل من المتوقع — `POST /admin/company-receipts/{id}/allocations` — partial actual; variance and investigate/escalate — NOT RUN
- S03 L1081: تحويل أقل من المتوقع — `POST /admin/company-receipts/{id}/allocations` — partial actual; variance and investigate/escalate — NOT RUN — RECON/VARIANCE
- S04 L1371: تحويل أقل من المتوقع — Partial receipt/variance, no auto writeoff. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-29
- S01 L1923: customer return → eligibility/quantity check — review no automatic approval — REVIEWED / affected gate OPEN / NOT RUN
- S02 L774: طلب مرتجع — `POST /returns` — own delivered order, policy and qty cap, no auto entitlement — NOT RUN
- S03 L1082: طلب مرتجع — `POST /returns` — own delivered order, policy and qty cap, no auto entitlement — NOT RUN — RETURN
- S04 L1372: طلب مرتجع — Own order line_key and qty; policy/cap server authority. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-30
- S01 L1924: return arrived → quarantine exact pick lot — QC pending — REVIEWED / affected gate OPEN / NOT RUN
- S02 L775: مرتجع وصل المخزن — `POST /admin/returns/{id}/receive` — actual traceable lot quarantine; QC separate — NOT RUN
- S03 L1083: مرتجع وصل المخزن — `POST /admin/returns/{id}/receive` — actual traceable lot quarantine; QC separate — NOT RUN — RETURN
- S04 L1373: مرتجع وصل المخزن — Actual quarantine evidence; no release before QC. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-31
- S01 L1925: refund repeated → scoped unique + liability cap — same result or conflict — REVIEWED / affected gate OPEN / NOT RUN
- S02 L776: تكرار طلب استرداد — `POST /admin/refunds/{id}/execute` — duplicate across keys liability cap; one provider effect — NOT RUN
- S03 L1084: تكرار طلب استرداد — `POST /admin/refunds/{id}/execute` — duplicate across keys liability cap; one provider effect — NOT RUN — REFUND
- S04 L1374: تكرار طلب استرداد — One logical refund command, verify actual source/cap. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-32
- S01 L1926: refund unknown → verify before retry — pending not complete — REVIEWED / affected gate OPEN / NOT RUN
- S02 L777: استرداد فاشل/غير معروف — `POST /admin/refunds/{id}/verify` — unknown not completion; no new attempt until verified — NOT RUN
- S03 L1085: استرداد فاشل/غير معروف — `POST /admin/refunds/{id}/verify` — unknown not completion; no new attempt until verified — NOT RUN — REFUND
- S04 L1375: استرداد فاشل/غير معروف — Unknown distinct from failed/completed; no new attempt. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-33
- S01 L1927: supplier claim → distinct credit evidence — customer refund unaffected — REVIEWED / affected gate OPEN / NOT RUN
- S02 L778: إرجاع للموزع — `POST /admin/credit-notes/{id}/verify` — separate supplier credit, no automatic customer refund — NOT RUN
- S03 L1086: إرجاع للموزع — `POST /admin/credit-notes/{id}/verify` — separate supplier credit, no automatic customer refund — NOT RUN — CLAIM/CREDIT
- S04 L1376: إرجاع للموزع — Supplier credit does not imply customer refund. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-34
- S01 L1928: staff stale version → reject lost update — 409 refresh — REVIEWED / NOT RUN
- S02 L779: موظفان يعدلان سجلًا — `PATCH /admin/skus/{id}` — two admins same ETag, second 412; missing 428 — NOT RUN
- S03 L1087: موظفان يعدلان سجلًا — `PATCH /admin/skus/{id}` — two admins same ETag, second 412; missing 428 — NOT RUN — V groups
- S04 L1377: موظفان يعدلان سجلًا — 412 fresh GET/review, 428 missing tag; no overwrite. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-35
- S01 L1929: unauthorized finance → reject and audit — 403, no sensitive fields — REVIEWED / affected gate OPEN / NOT RUN
- S02 L780: إجراء مالي دون صلاحية — `GET /admin/finance-entries` — 403 without finance MFA/grant; no data leak; audit — NOT RUN
- S03 L1088: إجراء مالي دون صلاحية — `GET /admin/finance-entries` — 403 without finance MFA/grant; no data leak; audit — NOT RUN — ACCESS / F
- S04 L1378: إجراء مالي دون صلاحية — Guard + server denial, purge data, no financial cache leak. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-36
- S01 L1930: foreign order → deny ownership — 404/403 consistent contract — REVIEWED / NOT RUN
- S02 L781: عميل يفتح طلب عميل آخر — `GET /orders/{id}` — other customer 404; ID guessing no access — NOT RUN
- S03 L1089: عميل يفتح طلب عميل آخر — `GET /orders/{id}` — other customer 404; ID guessing no access — NOT RUN — READ/ORDER
- S04 L1379: عميل يفتح طلب عميل آخر — 404 foreign ID, no existence leak or prior private data. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-37
- S01 L1931: unapproved discount → inactive — no activation DG-04 — REVIEWED / affected gate OPEN / NOT RUN
- S02 L782: خصم غير مستوفٍ للقواعد — `POST /admin/prices/{id}/activate` — missing owner approval/cost/loss budget → 409, no activation — NOT RUN
- S03 L1090: خصم غير مستوفٍ للقواعد — `POST /admin/prices/{id}/activate` — missing owner approval/cost/loss budget → 409, no activation — NOT RUN — PROMOTION/SKU
- S04 L1380: خصم غير مستوفٍ للقواعد — No active discount without actual approval and budget. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-38
- S01 L1932: cost missing → incomplete not zero — show incomplete — REVIEWED / affected gate OPEN / NOT RUN
- S02 L783: تكلفة مفقودة بتقرير الربحية — `GET /admin/reports/margins` — missing actual cost null, data_complete false — NOT RUN
- S03 L1091: تكلفة مفقودة بتقرير الربحية — `GET /admin/reports/margins` — missing actual cost null, data_complete false — NOT RUN — READ / REPORT-FACT
- S04 L1381: تكلفة مفقودة بتقرير الربحية — Null missing cost, incomplete report and missing inputs. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-39
- S01 L1933: provider fails → durable pending/unknown — recoverable, no false success — REVIEWED / affected gate OPEN / NOT RUN
- S02 L784: فشل مزود شحن أو دفع — `POST /admin/refunds/{id}/execute` — provider timeout durable pending/unknown, verify via scheduler — NOT RUN
- S03 L1092: فشل مزود شحن أو دفع — `POST /admin/refunds/{id}/execute` — provider timeout durable pending/unknown, verify via scheduler — NOT RUN — WEBHOOK/PAYMENT/REFUND
- S04 L1382: فشل مزود شحن أو دفع — Accepted/pending/unknown, no blind retry provider. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.
## SC-40
- S01 L1934: restore → verify stock/finance/evidence/keys — Q21 targets open — REVIEWED / affected gate OPEN / NOT RUN
- S02 L785: استعادة Backup — `S05 restore drill (no API)` — restore ledger/projection, source evidence, idempotency uniqueness; Q21 gate — NOT RUN
- S03 L1093: استعادة Backup — `S05 restore drill (no API)` — restore ledger/projection, source evidence, idempotency uniqueness; Q21 gate — NOT RUN — Restore verification (Q21)
- S04 L1383: استعادة Backup — No direct React restore workflow; S05 restore evidence + smoke of preserved projections. — NOT RUN
- S05: check actual DB effect, HTTP, permissions, UI, audit and recovery as applicable. NOT RUN.

## Appendix C. Requirements traceability index

All 144 source records, source DB/API mappings and explicit operation group/web owners in package JSON; broad source coverage remains broad; no semantic certification. Below exact source IDs and pointers for standalone review.

| Source ID | DB mapping | API mapping | Source test IDs |
|---|---|---|---|
| FR-WEB-SS01 | skus, stock_balances, sku_media, sku_eligibility_rules | GET /catalog/skus → F02-API-002 | TC-FR-WEB-SS01 |
| FR-WEB-SS02 | skus, product_documents, lots, sku_media, sku_eligibility_rules, stock_balances | GET /catalog/skus/{skuId} → F02-API-003 | TC-FR-WEB-SS02 |
| FR-WEB-SS03 | customers, buyer_eligibilities, order_addresses, orders, idempotency_records, reservations | POST /auth/register; POST /orders → F01-API-001, F03-API-008 | TC-FR-WEB-SS03 |
| FR-WEB-SS04 | carts, cart_lines, order_lines, order_addresses, idempotency_records, reservations | POST /orders → F03-API-008 | TC-FR-WEB-SS04 |
| FR-WEB-SS05 | orders, reservations, payment_attempts, idempotency_records, order_addresses | POST /checkout/holds; POST /orders; POST /webhooks/payment → F03-API-008, F08-API-043 | TC-FR-WEB-SS05 |
| FR-WEB-SS06 | orders, return_cases, refunds, support_cases, case_events, idempotency_records | GET /orders/{id}; POST /orders/{id}/cancel; POST /returns; POST /support-cases; GET /support-cases/{id} → F04-API-002, F04-API-004, F09-API-003, F12-API-003, F12-API-002 | TC-FR-WEB-SS06 |
| FR-MOB-SS01 | skus, stock_balances, product_documents, sku_media, sku_eligibility_rules | GET /catalog/skus; GET /catalog/skus/{skuId} → F02-API-002, F02-API-003 | TC-FR-MOB-SS01 |
| FR-MOB-SS02 | customers, carts, orders, reservations, payment_attempts, order_addresses, idempotency_records | POST /checkout/holds; POST /orders; POST /webhooks/payment → F03-API-008, F08-API-043 | TC-FR-MOB-SS02 |
| FR-MOB-SS03 | orders, return_cases, refunds, support_cases, case_events, idempotency_records | GET /orders/{id}; POST /orders/{id}/cancel; POST /returns; POST /support-cases; GET /support-cases/{id} → F04-API-002, F04-API-004, F09-API-003, F12-API-003, F12-API-002 | TC-FR-MOB-SS03 |
| FR-ADM-SS01 | purchase_orders, distributor_quotes, approvals, receipt_lines, landed_cost_allocations | POST /admin/purchase-orders; POST /admin/purchase-orders/{id}/approve → F07-API-012, F07-API-015 | TC-FR-ADM-SS01 |
| FR-ADM-SS02 | goods_receipts, receipt_lines, lots, qc_records, stock_count_lines, stock_movements, stock_balances | POST /admin/receipts → F06-API-006 | TC-FR-ADM-SS02 |
| FR-ADM-SS03 | stock_balances, stock_counts, stock_adjustments, stock_movements, stock_count_lines, qc_records | POST /admin/stock-adjustments/{id}/approve → F06-API-019 | TC-FR-ADM-SS03 |
| FR-ADM-SS04 | skus, product_documents, qc_records, sku_media, sku_eligibility_rules, stock_balances | POST /admin/skus/{id}/publish → F02-API-016 | TC-FR-ADM-SS04 |
| FR-ADM-SS05 | price_changes, landed_cost_allocations, approvals, bundle_lines | POST /admin/prices/{id}/approve → F10-API-005 | TC-FR-ADM-SS05 |
| FR-ADM-SS06 | orders, pick_packs, lots, shipments, pick_pack_lines, delivery_attempts, notification_events | POST /admin/picks; POST /admin/orders/{id}/dispatch → F05-API-003, F05-API-009 | TC-FR-ADM-SS06 |
| FR-ADM-SS07 | shipments, delivery_attempts, notification_events, pick_pack_lines | POST /admin/shipments/{id}/attempts → F05-API-013 | TC-FR-ADM-SS07 |
| FR-ADM-SS08 | payment_attempts, cod_collections, settlements, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /webhooks/payment; POST /admin/reconciliations → F08-API-043, F08-API-022 | TC-FR-ADM-SS08 |
| FR-ADM-SS09 | reconciliations, finance_variances, settlements, cod_collections, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/reconciliations → F08-API-022 | TC-FR-ADM-SS09 |
| FR-ADM-SS10 | return_cases, refunds, distributor_claims, credit_notes, return_lines, refund_attempts, distributor_claim_lines | POST /returns; POST /admin/returns/{id}/qc; POST /admin/refunds; POST /admin/distributor-claims → F09-API-003, F09-API-008, F09-API-017, F09-API-024 | TC-FR-ADM-SS10 |
| FR-ADM-SS11 | admin_users, admin_role_assignments, approvals, audit_events | POST /admin/auth/login; POST /admin/approvals/{id}/approve; GET /admin/audit-events → F14-API-001, F14-API-016, F14-API-014 | TC-FR-ADM-SS11 |
| FR-ADM-SS12 | DERIVED, orders, finance_entries, stock_counts, shipments, operating_expenses, shipment_costs, pick_pack_lines | GET /admin/reports/pilot → F11-API-001 | TC-FR-ADM-SS12 |
| FR-ACC-001 | customers, buyer_eligibilities, sku_eligibility_rules, admin_users | POST /auth/session; POST /orders → F01-API-002, F03-API-008 | TC-FR-ACC-001 |
| FR-ACC-002 | order_addresses, orders, idempotency_records, reservations | POST /orders → F03-API-008 | TC-FR-ACC-002 |
| FR-ACC-003 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | §1/7 Accept-Language and PATCH /me; UI RTL/LTR S04; no separate API required | TC-FR-ACC-003 |
| FR-ACC-004 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | §1/7 Accept-Language, UI-only admin locale; no business data change | TC-FR-ACC-004 |
| FR-CAT-001 | skus, stock_balances, sku_media, sku_eligibility_rules | GET /catalog/skus → F02-API-002 | TC-FR-CAT-001 |
| FR-CAT-002 | restock_interests, sku_media, sku_eligibility_rules, stock_balances | POST /restock-interests → F02-API-004 | TC-FR-CAT-002 |
| FR-CAT-003 | skus, product_documents, sku_media, sku_eligibility_rules, stock_balances | POST /admin/skus/{id}/publish → F02-API-016 | TC-FR-CAT-003 |
| FR-ORD-001 | orders, order_amendments, order_lines, order_addresses, idempotency_records | POST /orders/{id}/cancel → F04-API-004 | TC-FR-ORD-001 |
| FR-ORD-002 | order_amendments, orders, order_lines, order_addresses, idempotency_records | POST /orders/{id}/amendment-requests → F04-API-006 | TC-FR-ORD-002 |
| FR-ORD-003 | shipments, pick_packs, pick_pack_lines, delivery_attempts, notification_events | POST /admin/orders/{id}/dispatch → F05-API-009 | TC-FR-ORD-003 |
| FR-ORD-004 | carts, orders, order_amendments, order_lines, order_addresses, idempotency_records | POST /orders/{id}/reorder-cart → F04-API-005 | TC-FR-ORD-004 |
| FR-ORD-005 | orders, operating_hours, idempotency_records, order_addresses, reservations | POST /orders → F03-API-008 | TC-FR-ORD-005 |
| FR-ORD-006 | orders, reservations, idempotency_records, order_addresses | POST /orders → F03-API-008 | TC-FR-ORD-006 |
| FR-ORD-007 | cart_lines, order_lines, carts, idempotency_records, order_addresses, reservations | POST /orders → F03-API-008 | TC-FR-ORD-007 |
| FR-ORD-008 | reservations, payment_attempts, idempotency_records, order_addresses | POST /checkout/holds → F03-API-008 | TC-FR-ORD-008 |
| FR-PAY-001 | payment_attempts, unapplied_receipts, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /webhooks/payment → F08-API-043 | TC-FR-PAY-001 |
| FR-PAY-002 | payment_attempts, reservations, refunds, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /webhooks/payment → F08-API-043 | TC-FR-PAY-002 |
| FR-PAY-003 | refunds, approvals, payment_attempts, return_lines, refund_attempts, distributor_claim_lines | POST /admin/refunds/{id}/approve → F09-API-018 | TC-FR-PAY-003 |
| FR-PAY-004 | chargebacks, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/chargebacks → F08-API-041 | TC-FR-PAY-004 |
| FR-PAY-005 | cod_collections, settlements, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/reconciliations → F08-API-022 | TC-FR-PAY-005 |
| FR-PAY-006 | reconciliations, finance_variances, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/reconciliations → F08-API-022 | TC-FR-PAY-006 |
| FR-PAY-007 | finance_entries, approvals, audit_events, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/finance-adjustments → F08-API-035 | TC-FR-PAY-007 |
| FR-INV-001 | goods_receipts, lots, qc_records, stock_count_lines, stock_movements, stock_balances | POST /admin/receipts → F06-API-006 | TC-FR-INV-001 |
| FR-INV-002 | lots, reservations, stock_count_lines, stock_movements, stock_balances, qc_records | POST /admin/picks → F05-API-003 | TC-FR-INV-002 |
| FR-INV-003 | stock_counts, stock_adjustments, stock_count_lines, stock_movements, stock_balances, qc_records | POST /admin/stock-adjustments/{id}/approve → F06-API-019 | TC-FR-INV-003 |
| FR-INV-004 | lots, admin_alerts, stock_count_lines, stock_movements, stock_balances, qc_records | GET /admin/alerts → F13-API-004 | TC-FR-INV-004 |
| FR-INV-005 | stock_balances, admin_alerts, stock_count_lines, stock_movements, qc_records | GET /admin/alerts → F13-API-004 | TC-FR-INV-005 |
| FR-PUR-001 | purchase_orders, approvals, receipt_lines, landed_cost_allocations | POST /admin/purchase-orders/{id}/approve → F07-API-015 | TC-FR-PUR-001 |
| FR-PUR-002 | distributor_quotes, receipt_lines, landed_cost_allocations, approvals | GET /admin/distributor-quotes/compare → F07-API-009 | TC-FR-PUR-002 |
| FR-PUR-003 | distributor_claims, credit_notes, return_lines, refund_attempts, distributor_claim_lines | POST /admin/distributor-claims → F09-API-024 | TC-FR-PUR-003 |
| FR-PUR-004 | landed_cost_allocations, goods_receipts, receipt_lines, approvals | POST /admin/landed-costs → F07-API-019 | TC-FR-PUR-004 |
| FR-RET-001 | return_cases, qc_records, lots, return_lines, refund_attempts, distributor_claim_lines | POST /admin/returns/{id}/qc → F09-API-008 | TC-FR-RET-001 |
| FR-RET-002 | return_policies, return_cases, return_lines, refund_attempts, distributor_claim_lines | POST /returns → F09-API-003 | TC-FR-RET-002 |
| FR-RET-003 | distributor_claims, refunds, return_lines, refund_attempts, distributor_claim_lines | POST /admin/distributor-claims → F09-API-024 | TC-FR-RET-003 |
| FR-PRC-001 | price_changes, approvals, bundle_lines | POST /admin/prices/{id}/approve → F10-API-005 | TC-FR-PRC-001 |
| FR-PRC-002 | price_changes, campaigns, approvals, bundle_lines | POST /admin/promotions/{id}/approve → F10-API-021 | TC-FR-PRC-002 |
| FR-PRC-003 | bundles, bundle_lines, approvals, price_changes | POST /admin/bundles → F10-API-010 | TC-FR-PRC-003 |
| FR-PRC-004 | campaigns, approvals, price_changes, bundle_lines | POST /admin/campaigns → F10-API-018 | TC-FR-PRC-004 |
| FR-ANL-001 | DERIVED, landed_cost_allocations, operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/pilot → F11-API-001 | TC-FR-ANL-001 |
| FR-ANL-002 | orders, customers, operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/pilot → F11-API-001 | TC-FR-ANL-002 |
| FR-ANL-003 | shipments, delivery_attempts, shipment_costs, operating_expenses, pick_pack_lines, finance_entries | GET /admin/reports/delivery → F11-API-003 | TC-FR-ANL-003 |
| FR-ANL-004 | DERIVED, skus, return_cases, operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/margins → F11-API-004 | TC-FR-ANL-004 |
| FR-AUD-001 | admin_users, auth_factors, audit_events, admin_role_assignments, approvals | POST /admin/auth/login → F14-API-001 | TC-FR-AUD-001 |
| FR-AUD-002 | audit_events, security_reviews, admin_role_assignments, approvals | GET /admin/audit-events → F14-API-014 | TC-FR-AUD-002 |
| FR-AUD-003 | DEFERRED, audit_events, admin_role_assignments, approvals | N/A business endpoint; S05 restore drill and GAP-17 Q21 | TC-FR-AUD-003 |
| FR-AUD-004 | approvals, admin_users, audit_events, admin_role_assignments | POST /admin/approvals/{id}/approve → F14-API-016 | TC-FR-AUD-004 |
| FR-NTF-001 | push_subscriptions, notification_events, admin_alerts | POST /mobile/push-subscriptions → F13-API-001 | TC-FR-NTF-001 |
| FR-NTF-002 | notification_events, delivery_attempts, admin_alerts | POST /admin/shipments/{id}/attempts → F05-API-013 | TC-FR-NTF-002 |
| FR-NTF-003 | refunds, notification_events, admin_alerts | POST /admin/refunds → F09-API-017 | TC-FR-NTF-003 |
| FR-COD-001 | cod_review_cases, approvals, pick_pack_lines, delivery_attempts, notification_events | POST /admin/cod-reviews/{id}/approve → F05-API-018 | TC-FR-COD-001 |
| FR-OUT-001 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | No explicit source route → Scope §0; N/A | TC-FR-OUT-001 |
| FR-OUT-002 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | GET /orders → Scope §0; F04-API-001 | TC-FR-OUT-002 |
| FR-OUT-003 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | No explicit source route → Scope §0; N/A | TC-FR-OUT-003 |
| FR-ACC-005 | customers, sku_eligibility_rules, admin_users | POST /auth/register → F01-API-001 | TC-FR-ACC-005 |
| BR-001 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | scope exclusion §0; GET /admin/distributors; POST /admin/purchase-orders; IDs F07-API-001, F07-API-012 | TC-FR-OUT-003 |
| BR-002 | sku_eligibility_rules, admin_users | GET /catalog/skus; POST /orders; IDs F02-API-002, F03-API-008 | TC-FR-ACC-001 |
| BR-003 | sku_eligibility_rules, admin_users | POST /orders; POST /admin/customers/{customer_id}/eligibilities/{id}/decide; POST /admin/skus/{sku_id}/eligibility-rules/{id}/activate; IDs F03-API-008, F01-API-016, F02-API-024 | TC-FR-CAT-003 |
| BR-004 | sku_media, sku_eligibility_rules, stock_balances | GET /catalog/skus; POST /admin/skus/{id}/publish; POST /admin/receipts/{id}/qc; POST /orders; IDs F02-API-002, F02-API-016, F06-API-007, F03-API-008 | TC-FR-CAT-003 |
| BR-005 | sku_media, sku_eligibility_rules, stock_balances | GET /catalog/skus; PUT /cart/items/{sku_id}; POST /orders; IDs F02-API-002, F03-API-003, F03-API-008 | TC-FR-CAT-001 |
| BR-006 | sku_media, sku_eligibility_rules, stock_balances | POST /restock-interests; POST /restock-interests/{id}/withdraw; IDs F02-API-004, F02-API-005 | TC-FR-CAT-002 |
| BR-007 | idempotency_records, order_addresses, reservations | POST /checkout/preview; POST /orders; IDs F03-API-007, F03-API-008 | TC-FR-ACC-002 |
| BR-008 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | PATCH /me; shared Accept-Language §1/7; UI RTL/LTR in S04/mobile unchanged; IDs F01-API-006 | TC-FR-ACC-003 |
| BR-009 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | GET /admin/me; Accept-Language §1/7; UI language switch not business mutation; IDs F14-API-003 | TC-FR-ACC-004 |
| BR-010 | idempotency_records, order_addresses, reservations | GET /operating-hours; POST /orders; POST /admin/operating-hours; IDs F03-API-006, F03-API-008, F13-API-010 | TC-FR-ORD-005 |
| BR-011 | idempotency_records, order_addresses, reservations | POST /checkout/preview; POST /orders; IDs F03-API-007, F03-API-008 | TC-FR-ORD-007 |
| BR-012 | idempotency_records, order_addresses, reservations | POST /orders; GET /orders/{id}; POST /admin/prices/{id}/activate; IDs F03-API-008, F04-API-002, F10-API-007 | TC-FR-ORD-007 |
| BR-013 | idempotency_records, order_addresses, reservations | POST /orders; GET /orders/{id}/payment; expiry worker §6; IDs F03-API-008, F04-API-003 | TC-FR-ORD-008 |
| BR-014 | idempotency_records, order_addresses, reservations | POST /orders; POST /webhooks/payments/{provider}; POST /admin/payments/{id}/verify; IDs F03-API-008, F08-API-043, F08-API-003 | TC-FR-PAY-001 |
| BR-015 | idempotency_records, order_addresses, reservations | POST /orders; no COD expiry task; IDs F03-API-008 | TC-FR-ORD-006 |
| BR-016 | order_amendments, order_lines, order_addresses, idempotency_records | POST /orders/{id}/cancel; POST /support-cases; IDs F04-API-004, F12-API-003 | TC-FR-ORD-001 |
| BR-017 | order_amendments, order_lines, order_addresses, idempotency_records | POST /orders/{id}/amendment-requests; POST /admin/amendments/{id}/apply; IDs F04-API-006, F04-API-019 | TC-FR-ORD-002 |
| BR-018 | order_amendments, order_lines, order_addresses, idempotency_records | POST /orders/{order_id}/amendment-requests/{id}/assent; POST /admin/amendments/{id}/apply; POST /admin/picks/{id}/exceptions; IDs F04-API-009, F04-API-019, F05-API-004 | TC-FR-ORD-002 |
| BR-019 | pick_pack_lines, delivery_attempts, notification_events | POST /admin/picks/{id}/validate; POST /admin/orders/{id}/dispatch; IDs F05-API-008, F05-API-009 | TC-FR-ORD-003 |
| BR-020 | pick_pack_lines, delivery_attempts, notification_events | POST /admin/shipments/{id}/notice-evidence; POST /admin/shipments/{id}/attempts; IDs F05-API-012, F05-API-013 | TC-FR-NTF-002 |
| BR-021 | pick_pack_lines, delivery_attempts, notification_events | POST /admin/shipments/{id}/attempts; POST /admin/shipments/{id}/return-receipt; IDs F05-API-013, F05-API-014 | TC-FR-ORD-003 |
| BR-022 | pick_pack_lines, delivery_attempts, notification_events | POST /admin/cod-reviews; POST /admin/cod-reviews/{id}/approve; POST /admin/cod-reviews/{id}/reverse; IDs F05-API-017, F05-API-018, F05-API-019 | TC-FR-COD-001 |
| BR-023 | order_amendments, order_lines, order_addresses, idempotency_records | POST /orders/{id}/reorder-cart; POST /orders; IDs F04-API-005, F03-API-008 | TC-FR-ORD-004 |
| BR-024 | receipt_lines, landed_cost_allocations, approvals | POST /admin/purchase-orders/{id}/approve; POST /admin/purchase-orders/{id}/commit; IDs F07-API-015, F07-API-017 | TC-FR-PUR-001 |
| BR-025 | stock_count_lines, stock_movements, stock_balances, qc_records | POST /admin/receipts; POST /admin/receipts/{id}/qc; IDs F06-API-006, F06-API-007 | TC-FR-INV-001 |
| BR-026 | stock_count_lines, stock_movements, stock_balances, qc_records | POST /admin/inventory/lots/{id}/block; POST /admin/receipts/{id}/qc; systematic block all affected lots §3; IDs F06-API-008, F06-API-007 | TC-FR-INV-001 |
| BR-027 | receipt_lines, landed_cost_allocations, approvals | POST /admin/purchase-orders; POST /admin/receipts; POST /admin/landed-costs; IDs F07-API-012, F06-API-006, F07-API-019 | TC-FR-PUR-004 |
| BR-028 | receipt_lines, landed_cost_allocations, approvals | POST /admin/receipts; POST /admin/purchase-orders/{id}/approve; invoice excess blocked pending documented approval workflow (see §12); IDs F06-API-006, F07-API-015 | TC-FR-PUR-001 |
| BR-029 | stock_count_lines, stock_movements, stock_balances, qc_records | POST /orders; POST /admin/picks; POST /admin/picks/{id}/validate; IDs F03-API-008, F05-API-003, F05-API-008 | TC-FR-INV-002 |
| BR-030 | stock_count_lines, stock_movements, stock_balances, qc_records | POST /admin/stock-counts; POST /admin/stock-counts/{id}/close; GET /admin/stock-movements; IDs F06-API-012, F06-API-015, F06-API-003 | TC-FR-INV-003 |
| BR-031 | stock_count_lines, stock_movements, stock_balances, qc_records | POST /admin/stock-counts/{id}/recount; POST /admin/stock-adjustments/{id}/approve; POST /admin/stock-adjustments/{id}/reject; IDs F06-API-013, F06-API-019, F06-API-020 | TC-FR-INV-003 |
| BR-032 | stock_count_lines, stock_movements, stock_balances, qc_records | GET /admin/alerts; expiry scheduler §6; DEP-027; IDs F13-API-004 | TC-FR-INV-004 |
| BR-033 | stock_count_lines, stock_movements, stock_balances, qc_records | GET /admin/alerts; stock threshold scheduler §6; DEP-030; IDs F13-API-004 | TC-FR-INV-005 |
| BR-034 | approvals, price_changes, bundle_lines | POST /admin/prices/{id}/approve; POST /admin/prices/{id}/activate; POST /admin/campaigns/{id}/approve; POST /admin/bundles/{id}/approve; IDs F10-API-005, F10-API-007, F10-API-021, F10-API-013 | TC-FR-PRC-001 |
| BR-035 | approvals, price_changes, bundle_lines | POST /admin/prices/{id}/activate; DG-04/05 explicit loss budget guard; IDs F10-API-007 | TC-FR-PRC-002 |
| BR-036 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/margins; GET /admin/reports/contribution; POST /admin/operating-expenses; IDs F11-API-004, F11-API-002, F11-API-008 | TC-FR-ANL-001 |
| BR-037 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/pilot; GET /admin/reports/contribution; IDs F11-API-001, F11-API-002 | TC-FR-ANL-001 |
| BR-038 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/pilot; IDs F11-API-001 | TC-FR-ANL-002 |
| BR-039 | return_lines, refund_attempts, distributor_claim_lines | POST /returns; POST /admin/returns/{id}/review; POST /admin/return-policies/{id}/activate; IDs F09-API-003, F09-API-006, F09-API-013 | TC-FR-RET-002 |
| BR-040 | return_lines, refund_attempts, distributor_claim_lines | POST /admin/returns/{id}/receive; POST /admin/returns/{id}/qc; IDs F09-API-007, F09-API-008 | TC-FR-RET-001 |
| BR-041 | return_lines, refund_attempts, distributor_claim_lines | POST /admin/returns/{id}/review; POST /admin/shipment-costs; company covers wrong/defective return shipping, fee implementation DEP-010/039; IDs F09-API-006, F11-API-006 | TC-FR-RET-002 |
| BR-042 | return_lines, refund_attempts, distributor_claim_lines | POST /admin/refunds/{id}/approve; POST /admin/refunds/{id}/execute; POST /admin/refunds/{id}/verify; IDs F09-API-018, F09-API-020, F09-API-021 | TC-FR-PAY-003 |
| BR-043 | return_lines, refund_attempts, distributor_claim_lines | POST /admin/refunds; POST /admin/refunds/{id}/verify; DEP-011; IDs F09-API-017, F09-API-021 | TC-FR-PAY-003 |
| BR-044 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/reconciliations; POST /admin/reconciliations/{id}/submit; POST /admin/reconciliations/{id}/approve; IDs F08-API-022, F08-API-023, F08-API-024 | TC-FR-PAY-006 |
| BR-045 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/finance-variances/{id}/investigate; POST /admin/finance-variances/{id}/resolve; escalation scheduler; IDs F08-API-028, F08-API-029 | TC-FR-PAY-006 |
| BR-046 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/cod-collections; POST /admin/company-receipts; POST /admin/company-receipts/{id}/allocations; IDs F08-API-006, F08-API-012, F08-API-014 | TC-FR-PAY-005 |
| BR-047 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/settlements; POST /admin/reconciliations; POST /admin/company-receipts/{id}/allocations; IDs F08-API-009, F08-API-022, F08-API-014 | TC-FR-PAY-005 |
| BR-048 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | GET /admin/cod-collections; GET /admin/settlements; overdue scheduler §6; IDs F08-API-004, F08-API-007 | TC-FR-PAY-005 |
| BR-049 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | GET /admin/unapplied-receipts; POST /admin/unapplied-receipts/{id}/resolve; IDs F08-API-016, F08-API-019 | TC-FR-PAY-001 |
| BR-050 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /webhooks/payments/{provider}; POST /admin/refunds; POST /admin/finance-adjustments/{id}/approve; IDs F08-API-043, F09-API-017, F08-API-037 | TC-FR-PAY-003 |
| BR-051 | return_lines, refund_attempts, distributor_claim_lines | POST /admin/refunds/{id}/execute; POST /admin/refunds/{id}/verify; IDs F09-API-020, F09-API-021 | TC-FR-PAY-003 |
| BR-052 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/chargebacks; POST /admin/chargebacks/{id}/events; IDs F08-API-041, F08-API-042 | TC-FR-PAY-004 |
| BR-053 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /webhooks/payments/{provider}; POST /admin/unapplied-receipts/{id}/resolve; no silent reconstruction; IDs F08-API-043, F08-API-019 | TC-FR-PAY-001 |
| BR-054 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /webhooks/payments/{provider}; POST /admin/refunds/{id}/approve; late payment assent route gated; IDs F08-API-043, F09-API-018 | TC-FR-PAY-002 |
| BR-055 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | POST /admin/finance-adjustments/{id}/approve; GET /admin/finance-entries; IDs F08-API-037, F08-API-031 | TC-FR-PAY-007 |
| BR-056 | audit_events, admin_role_assignments, approvals | POST /admin/users; POST /admin/users/{id}/disable; PUT /admin/users/{id}/roles; IDs F14-API-009, F14-API-011, F14-API-013 | TC-FR-AUD-001 |
| BR-057 | audit_events, admin_role_assignments, approvals | POST /admin/auth/login; POST /admin/auth/mfa/challenges/{id}/verify; shared guard §1/7; recovery DEP-018; IDs F14-API-001, F14-API-005 | TC-FR-AUD-001 |
| BR-058 | audit_events, admin_role_assignments, approvals | GET /admin/audit-events; POST /admin/security-reviews; POST /admin/security-reviews/{id}/complete; IDs F14-API-014, F14-API-020, F14-API-021 | TC-FR-AUD-002 |
| BR-059 | audit_events, admin_role_assignments, approvals | N/A business API; S05 DR/Q21 proof | TC-FR-AUD-003 |
| BR-060 | return_lines, refund_attempts, distributor_claim_lines | POST /admin/distributor-claims; POST /admin/credit-notes/{id}/verify; IDs F09-API-024, F09-API-029 | TC-FR-PUR-003 |
| BR-061 | receipt_lines, landed_cost_allocations, approvals | GET /admin/distributor-quotes/compare; IDs F07-API-009 | TC-FR-PUR-002 |
| BR-062 | approvals, price_changes, bundle_lines | POST /admin/bundles; POST /admin/campaigns; both activation gates DG-04; IDs F10-API-010, F10-API-018 | TC-FR-PRC-003;TC-FR-PRC-004 |
| BR-063 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/delivery; POST /admin/shipment-costs; IDs F11-API-003, F11-API-006 | TC-FR-ANL-003 |
| BR-064 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | GET /admin/reports/margins; GET /admin/reports/contribution; IDs F11-API-004, F11-API-002 | TC-FR-ANL-004 |
| BR-065 | notification_events, admin_alerts | POST /mobile/push-subscriptions; DELETE /mobile/push-subscriptions/{id}; optional notifications; IDs F13-API-001, F13-API-002 | TC-FR-NTF-001 |
| BR-066 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | N/A excluded delegated assistants; §0 | TC-FR-OUT-001 |
| BR-067 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | GET /orders; POST /orders/{id}/reorder-cart; no customer analytics; IDs F04-API-001, F04-API-005 | TC-FR-OUT-002 |
| BR-068 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | N/A excluded marketplace; §0 | TC-FR-OUT-003 |
| BR-069 | sku_eligibility_rules, admin_users | POST /auth/register; PATCH /me; mobile verification/recovery gated DEP-022; IDs F01-API-001, F01-API-006 | TC-FR-ACC-005 |

## Appendix D. Execution status

Every original test and every scenario remains NOT RUN. `docs/traceability/test-source-index.json` retains all 90 original test records. `docs/api/operation-index.json` retains all 274 exact route rows and source lines. Native agent discovery remains pending. No files uploaded to Project Files by this export.
