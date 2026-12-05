# Decision & Document Change Log — Dental e-commirical

**Version:** `DOCCTRL-2026-11-22.24`  
**Date:** 2026-11-22  
**Status:** `ACTIVE DOCUMENT CONTROL REGISTER`  
**Change summary:** Owner approved GAP37/Q1/A: exclude Customer Web personal purchase statistics/dashboard from first Pilot; retain order history and Reorder. Original v38 active files archived unchanged.
**Next action:** Reconcile proposed BA 21 P0 requirements and manual execution cases with owner decisions and evidence, without opening an unverified GAP38 question.

## Approved decision inventory (new since .18)

| Decision ID | Date | Owner's explicit instruction | Approved scope | Exclusions | Result |
|---|---|---|---|---|---|
| `GOV-001` | 2026-11-22 | «أعتمد الخيار A: أوافق على منهج إدارة الفجوات المقترح، وعلى إعادة تصنيف موضوع GAP-17 Q21 إلى Security/Disaster Recovery، مع بقائه UNANSWERED وعدم اعتماد أي سياسة نسخ احتياطي أو مواعيد تقنية تلقائيًا. حدّث الوثائق وفق قواعد التحكم في الإصدارات» | فصل القرار/التنفيذ/الإطلاق، مسار أسئلة غير مكرر، reclass `GAP-17 Q21 → NFR-SEC-DR-01` | لم يعتمد أي بديل Q21 أو backup schedule/RPO/RTO/retention؛ لم يوافق على بدء البيع | `APPROVED` governance, `UNANSWERED` Q21 policy |

## Historical active canonical files snapshot at `.19` (SUPERSEDED; see current README and MANIFEST)

| File | New version | Status | Change | Next action |
|---|---|---|---|---|
| `README.md` | `PILOT-DECISIONS-2026-11-22.19` | `ACTIVE` | Index & precedence/GOV checkpoint | Gather evidence |
| `00_START_HERE_SESSION_HANDOFF.md` | `HANDOFF-2026-11-22.04` | `ACTIVE` | Session entry point with approved management method | Product/Legal research |
| `01_scope_and_approved_decisions.md` | `PILOT-DECISIONS-2026-11-22.19` | `ACTIVE` | Add `GOV-001` without rewriting Q1–Q20 | Traceability mapping |
| `02_open_items_and_launch_gates.md` | `OPEN-ITEMS-2026-11-22.04` | `ACTIVE` | Q21 Security/DR open entry & evidence gate | Obtain category/provider evidence |
| `03_gap17_financial_reconciliation_and_next_question.md` | `GAP17-RECON-2026-11-22.02` | `ACTIVE` | Q21 classified; original question preserved historically, not to ask automatically | Draft recovery evaluation |
| `04_GAP_CLOSURE_TRACKER_WORKING.md` | `GAP-MATRIX-2026-11-22.04` | `ACTIVE TRACKER` | Separate 3 statuses for 17 GAPs; analytical ratings still evidence-dependent | Update on evidence |
| `05_GAP_CLOSURE_AUDIT_WORKING_2026-11-22.md` | `BA-GAP-AUDIT-2026-11-22.02` | `WORKING AUDIT` | Recognize `GOV-001` without accepting audit suggestions wholesale | Execute research queue |
| `06_NFR_SEC_DR_01_WORKING.md` | `SEC-DR-2026-11-22.01` | `DRAFT` | Candidate security recovery assessment, no policy approved | Tech/Security evidence |
| `CHANGELOG.md` | `DOCCTRL-2026-11-22.03` | `ACTIVE` | Approval + archive + manifest | Verify upload |

## Retained history and provenance

- `Archive/2026-11-22_pre_GOV-001/`: **unaltered originals** of seven Markdown source documents, including previous v0.1 audit. Read-only for context, **not active**.
- `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip`: copied intact, `SS-PILOT/0.9`, **PROPOSED**, not policy source; nested Hybrid reference remains historical.
- Prior approved business rules remain in active `.19` exactly as documented in `.18`; no new legal/commercial/profit/backup target silently inferred.
- Any newly approved policy: (a) record new owner reply and decision ID, (b) update canonical active `01`, (c) update `02` and evidence state, (d) update `04` and technical appendix if applicable, (e) update `00`/`README`, (f) archive superseded versions, (g) verify Project Files upload before claiming sync.

## Project Files sync status

`NOT VERIFIED / NO PROJECT FILES REPLACEMENT CLAIMED`. These are generated/downloadable files in this chat, not proof that the ChatGPT Project Files attachments were updated. The owner needs to add/replace the active set in Project Files and verify by listing/reading the new versions. Never say synced absent verification.

## 2026-11-22 — RC-001 (reconfirmation, not a new decision)

| Event | Source | Summary | Decision | Implementation | Launch | Next action |
|---|---|---|---|---|---|---|
| `RC-001 / GAP-01` | owner A, 2026-11-22 | Confirmed still no trade registry/tax file; legal choices remain deferred | `DEFERRED (RECONFIRMED)` | `NOT_STARTED* (no evidence supplied)` | `BLOCKING` | Reconfirm `GAP-02` only |

Updated: `README` (rev R1); `00` (rev .03); `01` (reconfirmation annotation, decision baseline `.19` unchanged); `02` (.03); `04` (.03); `CHANGELOG` (.02); new active `07_GAP_RECONFIRMATION_LOG.md`. Other substantive docs unchanged. Preserved pre-change files under `Archive/2026-11-22_pre_GAP01_reconfirmation/`, plus earlier archive. No Project Files upload asserted.

## 2026-11-22 — RC-002 (reconfirmation, not a new business decision)

| Event | Source | Summary | Decision | Implementation | Launch | Next action |
|---|---|---|---|---|---|---|
| `RC-002 / GAP-02` | owner A, 2026-11-22 | Confirmed no warehouse and no selected storage model; category, budget, storage requirements and cost evidence remain pending | `DEFERRED (RECONFIRMED)` | `NOT_STARTED*` (no evidence supplied) | `BLOCKING` | Reconfirm `GAP-03` only |

Updated active `README` (`README-R2`); `00` (`HANDOFF-.04`); `01` (`RECONF-R2`, baseline `.19` unchanged); `02` (`OPEN-ITEMS-.04`); `04` (`GAP-MATRIX-.04`); `07` (`RECONF-LOG-.02`); and this `CHANGELOG` (`DOCCTRL-.03`). Unmodified: `03` GAP-17 financial rules; `05` audit; `06` Security/DR draft. Previous versions retained intact in `Archive/2026-11-22_pre_GAP02_reconfirmation/` and earlier archives. No upload or replacement of Project Files verified.


## 2026-11-22 — RC-003 (bulk reconfirmation / no policy change)

| Event | Source | Scope | Decision | Implementation | Launch | Next |
|---|---|---|---|---|---|---|
| `RC-003` | Owner explicit message: “from 1 gap to 17 gap the status as it no chnage cont from gap 18 if no new q in old gaps” | GAP-01…17, with RC-001/RC-002 preserved | **NO CHANGE** for each existing status | **NO CHANGE**, no new evidence | **NO CHANGE**, no new evidence | Open new decision-series GAP-18 |

- **Document revisions:** README R3; handoff `.05`; decisions reconciliation annotation R3 (business baseline `.19` unchanged); open-items `.05`; matrix `.05`; reconfirmation log `.03`; changelog `.04`; NEW `08_GAP18_LANGUAGE_DECISION_WORKING.md` v01.
- **Unmodified substantive source:** GAP-17 Q1–Q20 document `03`, audit `05`, NFR Security/DR `06`, proposed BA ZIP.
- **Archive:** pre-update copies of each revised active file under `Archive/2026-11-22_pre_RC003_bulk_reconfirmation/`; pre-existing archives preserved.
- **New topic provenance:** proposal D-SS10 is *not* approved; do **not** confuse with legacy Hybrid GAP-18 (supplier/admin conflict, inapplicable in 1P). `GAP-18 Q1` is `UNANSWERED`.
- **Project Files sync:** `NOT VERIFIED`; local ZIP generation alone is not Project Files replacement.


## 2026-11-22 — GAP18-Q1 / Option B — owner-approved business language choice

| Field | Recorded value |
|---|---|
| Decision ID | `GAP18-Q1` |
| Source | Owner explicit answer in this conversation: “GAP-18 Q1: أختار B — واجهات العملاء بالعربي والإنجليزي من البداية…” |
| Scope | Customer Web and Customer Mobile **Arabic + English** from start of Pilot; Super Admin language not included |
| Approved | `Decision=APPROVED` (B) |
| Former recommendation | PROPOSED `D-SS10` Arabic-first **superseded**, not an older approved policy |
| Implementation | `NOT_STARTED*` / no evidence supplied; UX translation/RTL-LTR testable work items |
| Launch | `CONDITIONAL`, must show bilingual product/safety content and UAT evidence; all other gates preserved |
| Baseline | `PILOT-DECISIONS-2026-11-22.20` (new business decision) |
| Next | `GAP-19 Q1` as one new business trade-off, from *proposed* `D-SS23`; no limits or bans decided |

**Document versions changed:** README R4; handoff `.06`; `01` `.20`; open-items `.06`; tracker `.06`; GAP18 detail `.02`; CHANGELOG `.05`; NEW GAP19 working `.01`; regenerated `MANIFEST.json`. **Unmodified live content:** `03` GAP-17 Q1–20, `05` original audit through GAP-17, `06` Security/DR draft, `07` original RC-001…003 log and Reference PROPOSED ZIP.

**Archive:** Previous complete root active documents and previous MANIFEST are stored byte-for-byte in `Archive/2026-11-22_pre_GAP18_Q1_bilingual_approval/`; all earlier archives preserved. Current downloadable package does **not** prove files have been attached or replaced in ChatGPT Project Files.


## 2026-11-22 — `GAP19-Q1 / B` — owner-approved policy; v21

| Field | Confirmed owner decision |
|---|---|
| Decision ID | `GAP19-Q1` / choice **B** |
| Owner message | «GAP-19 Q1: أختار B — التحقق من أسباب رفض COD المتكرر، والمراجعة اليدوية والتواصل مع العميل، ثم إمكانية تقييد COD أو طلب الدفع مقدمًا لكل حالة بمراجعة المالك، مع فرصة تصحيح الأخطاء وبدون حظر تلقائي أو حدود عددية معتمدة.» |
| Approved | Investigate repeated unjustified COD refusals manually, staff/customer contact, owner review **per case** before COD restriction or advance-payment requirement, opportunity to correct errors |
| Not approved | No auto-ban; no count/window/duration; proposed D-SS23 two refusals/30 days still PROPOSED; no automatic customer-data retention rules |
| Unchanged | GAP-12 two delivery attempts per order; GAP-01…17 RC-003/no change; GAP-18 bilingual AR+EN; GAP-17 Q21 UNANSWERED Security/DR |
| Implementation | `NOT_STARTED*` (no documented evidence), requires SOP, logging, false-positive tests, owner sign-off |
| Launch | `CONDITIONAL` for individual COD restrictions; Legal/Privacy review/verified QA; other commercial gates remain `BLOCKING` |
| New baseline | `PILOT-DECISIONS-2026-11-22.21` |
| Next | Consider `GAP-20 Q1` new order intake outside staffed hours; proposed `D-SS16` not approved; no actual operating hours chosen |

**Document revisions:** 00 handoff .07; 01 decisions `.21`/R5; 02 open-items .07; 04 tracker .07; 09 GAP19 .02; README R5; CHANGELOG .06; new 10 GAP20 .01; regenerated manifest. **Unchanged byte-for-byte live docs:** 03 GAP-17 financial decisions, 05 GAP01–17 audit, 06 Security/DR draft, 07 reconfirmation log, 08 GAP18 owner decision, `Reference/` proposed BA. Previous active root files + previous manifest archived intact under `Archive/2026-11-22_pre_GAP19_Q1_B_manual_COD_approval/`; historical archives untouched. **Project Files upload/replace not verified**.


## 2026-11-22 — `GAP20-Q1 / A` owner-approved 24/7 customer order intake; new baseline `.22`

| Field | Approved / control |
|---|---|
| Source / Owner choice | «GAP-20 Q1: أختار A — استقبال وإتمام طلبات العملاء والدفع عبر Web/Mobile في أي وقت 24/7، مع تنفيذ المراجعة والتجهيز والتسليم للناقل خلال ساعات التشغيل المعلنة، ودون اعتماد ساعات عمل رقمية أو تغيير قواعد الحجز السابقة.» / choice **A** |
| Approved | Customer Web + Customer Mobile can complete orders and payment anytime 24/7; human review, picking/packing and carrier handover in **announced staffed hours** |
| Not approved | No actual staffing clock/days, holiday cover, service/fulfillment/delivery SLA, PSP/COD handover schedule, automatic processing outside hours, or technical 100% availability guarantee |
| Preserved | GAP14 electronic reservation 15 minutes, unconfirmed COD 24 hours; GAP01–17 no change, GAP18 bilingual B, GAP19 manual COD B, GAP17 Q21 UNANSWERED Security/DR |
| Decision status | `APPROVED` for principle; staff schedules/SLAs `DEFERRED` |
| Implementation | `NOT_STARTED*` evidence absent; needs AR/EN messages, UAT after-hours/holidays, payment and stock exceptions |
| Launch | `CONDITIONAL` for this feature; other launch blockers retained |
| Next new owner candidate | `GAP-21 Q1` registered vs guest checkout (new discovery, no prior approved policy); no answer assumed |
| Baseline | `PILOT-DECISIONS-2026-11-22.22` |

**Document control:** Archive byte-for-byte prior root files + MANIFEST at `Archive/2026-11-22_pre_GAP20_Q1_A_24x7_order_intake_approval/`; previous Archive/ and proposed BA unchanged. New working `11_GAP21_GUEST_CHECKOUT_WORKING.md`; current MANIFEST/ZIP recomputed/tested. **Project Files sync NOT VERIFIED**. Latest entry supersedes any older 'next GAP20' pointers.

## 2026-11-22 — `GAP21-Q1 / A` owner-approved account prerequisite; baseline `.23`

| Field | Evidence / result |
|---|---|
| Decision | `GAP21-Q1 / A` `APPROVED` — owner explicitly: «GAP-21 Q1: أختار A — إنشاء حساب عميل وتسجيل الدخول إلزاميان قبل إتمام الطلب في Customer Web/Mobile، مع إتاحة التصفح دون حساب حيثما يسمح القانون. سجّل الإجابة وفق حالتها، وحدّث الوثائق والأرشيف، وانتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.» |
| Business rule | Registered customer account and login **mandatory before order completion on Customer Web/Mobile**; public browsing without account where law permits; **NO guest checkout** |
| Unchanged | GAP01–17 RC-003; GAP06 SKU eligibility; GAP18 Customer AR+EN; GAP19 COD manual owner review; GAP20 24/7 checkout; GAP17 Q21 still UNANSWERED Security/DR |
| Not approved | No OTP/auth technology, identity-verification technique, personal-data retention, guest exceptions, or default admin language |
| Implementation | `NOT_STARTED*` (no documentary verification), needs FR/UAT login gates, API checks, account-order linking, identity/eligibility and privacy scenarios |
| Launch | `CONDITIONAL` for registration and purchase; other legal/contractual launch blockers remain `BLOCKING` |
| Next candidate | New `GAP-22 Q1` language of **Super Admin** only, excluded from customer language GAP18; A/B/C/D undecided |
| Baseline | `PILOT-DECISIONS-2026-11-22.23` |

**Control & preservation:** Previous active root `.md` files and MANIFEST copied byte-for-byte to `Archive/2026-11-22_pre_GAP21_Q1_A_account_required_approval/`; previous Archive tree and PROPOSED reference unaffected. Updated root copies: README R7, handoff .09, decisions .23, open .09, tracker .09, GAP21 .02, CHANGELOG .08; added new GAP22 .01; regenerated manifest/ZIP. Earlier next-question text is historical. **Project Files sync NOT VERIFIED**.


## 2026-11-22 — `GAP22-Q1 / C` owner approved Super Admin AR+EN; decision baseline `.24`

| Item | Value |
|---|---|
| Owner direct answer | «GAP-22 Q1: أختار C — واجهة Super Admin بالعربي والإنجليزي من أول إصدار، مع إمكانية التبديل بين اللغتين.» |
| Business decision | `APPROVED`: Super Admin Arabic + English from Pilot launch, switchable; customer Web/Mobile AR+EN from GAP18 remains |
| Preserved decisions | RC-003 GAP01–17 no change; GAP17 Q1–20 approved, GAP17 Q21 **UNANSWERED** under Security/DR; GAP19 manual case-by-case COD; GAP20 24/7 intake; GAP21 account before checkout |
| Not approved | No new seller app, 3P feature, framework/vendor, other languages, medical/legal auto-translation, staffing hours, DR policy or launch permission |
| Implementation / launch | `NOT_STARTED*` documentary evidence absent; `CONDITIONAL` admin-language QA/training; overall legal/operational gates unchanged |
| Next candidate | New **GAP23-Q1**: out-of-stock SKU catalogue visibility. Existing stock availability rule **does not** decide visibility. No approved choice; `13` documents A/B/C/D |
| Version | `PILOT-DECISIONS-2026-11-22.24` |
| Project Files upload | **NOT VERIFIED** — downloadable local artifact does not replace Project Files |

**Updated active docs:** `README.md` (R8; streamlined current index), `00` (.10; streamlined handoff), `01` (.24/R8), `02` (.10), `04` (.10), `12` (.02), `CHANGELOG.md` (.09); new working `13` (.01). Unchanged byte-for-byte in active roots: `03`, `05`, `06`, `07`, `08`, `09`, `10`, `11` and `Reference/` proposed ZIP. Previous root `.md` files plus previous manifest archived byte-for-byte at `Archive/2026-11-22_pre_GAP22_Q1_C_admin_bilingual_approval/`. New manifest SHA-256 recalculated; ZIP integrity checked.


## 2026-11-22 — `GAP23-Q1 / C` owner approved out-of-stock restock-interest principle; baseline `.25`

| Item | Controlled outcome |
|---|---|
| Explicit owner answer | «GAP-23 Q1: أختار C — عرض المنتجات غير المتوفرة مع إتاحة تسجيل اهتمام غير ملزم وإشعار محتمل بالتوفر، دون إنشاء طلب أو دفع مقدم، وتظل تفاصيل القناة والخصوصية والتنفيذ بحاجة مراجعة.» |
| Decision | `APPROVED / C`: zero-available-for-sale SKU stays visible; customer can express **non-binding** restock interest |
| Not approved | NO preorder/backorder, order placement, checkout, reservation, advance payment, supply timeline or guaranteed notification. No channel/vendor/automatic alerts/consent/retention rule or interest-login policy implicitly approved |
| Privacy & operation | `DEFERRED`: Legal/Privacy + Operations/PO to verify lawful data basis/consent/withdrawal/retention, permitted message channel and feasible workflow before contacting customers |
| Unchanged | GAP01–17 owner RC-003 no change; GAP17 Q1–20 approved and Q21 **UNANSWERED** Security/DR; GAP18 B customer bilingual, GAP19 B manual COD review, GAP20 A 24/7 customer orders, GAP21 A account before buying, GAP22 C admin bilingual, GAP14 no overselling |
| Decision / Implementation / Launch | `APPROVED` business principle; `NOT_STARTED*` no evidence; `CONDITIONAL` for verified stockout/interest + privacy QA; prior `BLOCKING` legal/commercial launch gates unchanged |
| Next question candidate | `GAP24-Q1`: request to amend an already confirmed order, distinct from GAP12 30-minute self cancellation; **UNANSWERED** |
| Baseline | `PILOT-DECISIONS-2026-11-22.25` |
| Document control | Active changes: README R9, handoff .11, 01 decisions .25/R9, 02 open .11, 04 tracker .11, 13 GAP23 .02, CHANGELOG .10; new working 14 GAP24 .01. Other active docs unchanged byte-for-byte, including 03 GAP17 Q1–20 and Reference proposed BA. Previous v24 root files and manifest archived at `Archive/2026-11-22_pre_GAP23_Q1_C_restock_interest_approval/`. Project Files upload **NOT VERIFIED** |

Older entries mentioning GAP23 as `NEEDS_OWNER_DECISION` reflect historical pre-approval checkpoints and are superseded by this entry.


## 2026-11-22 — `GAP24-Q1 / A` owner approved manual order-amendment requests; baseline `.26`

| Item | Controlled value |
|---|---|
| Exact owner instruction | «GAP-24 Q1: أختار A — السماح للعميل بطلب تعديل يدوي للمنتجات أو الكميات أو عنوان التوصيل قبل تسليم الشحنة للناقل، بعد مراجعة الدعم للمخزون وحالة الطلب والدفع وإمكانية التنفيذ، مع موافقات التغيير المالي المطلوبة، ودون ضمان قبول الطلب.» |
| Approved | `APPROVED / A`: customer can request manual item, quantity or delivery-address amendment after order confirmation and before carrier handover; support checks stock, state, payment and feasibility; acceptance not guaranteed; existing financial approvals and customer agreement on impacts apply |
| Explicitly not approved | No guaranteed acceptance, self-service/automatic edits, after-handover amendments, new rate/fee/SLAs, modification of cancellation/refund rules, PSP/carrier technical capability, new unauthorized financial approvals |
| Evidence-gated | `DEFERRED`: courier label/handover modification feasibility, PSP adjustment/refund and settlement mechanisms, responsible staff SOP and privacy/access. Need provider agreements and QA evidence before implementation completion |
| Prior baseline unchanged | GAP01–17 `RC-003` no change, GAP17 Q1–20 unchanged and Q21 **UNANSWERED** Security/DR; GAP18/B, 19/B, 20/A, 21/A, 22/C, 23/C remain active; existing legal/commercial BLOCKING gates unchanged |
| Stage statuses | Decision `APPROVED`, Implementation `NOT_STARTED*` (no evidence), Launch `CONDITIONAL` for amendment workflow |
| Next owner question candidate | `GAP25-Q1`: split dispatch of a **single customer order** into shipments sent at different times, not GAP15 partial distributor receipts and not GAP24 customer amendment. **UNANSWERED**, no split policy approved |
| Baseline | `PILOT-DECISIONS-2026-11-22.26` |
| Control | v25 active root `.md` and manifest archived byte-for-byte at `Archive/2026-11-22_pre_GAP24_Q1_A_manual_order_amendment_approval/`; historic archives and PROPOSED BA source unchanged. Active changed README R10, handoff .12, decisions .26/R10, open .12, tracker .12, GAP24 .02 and CHANGELOG .11; new working GAP25 .01. `03` GAP17 financial Q1–20 preserved unchanged. Project Files sync NOT VERIFIED |

Earlier `GAP24-Q1 NEEDS_OWNER_DECISION` sections in current files are historical states superseded by owner's A. `GAP25-Q1` question is a **candidate**, not approved policy.


## 2026-11-22 — GAP25-Q1 / Option A — owner-approved single consolidated dispatch, baseline `.27`

| Control | Value |
|---|---|
| Decision ID | `GAP25-Q1` (choice **A**) |
| Owner exact response | «GAP-25 Q1: أختار A — شحنة واحدة مجمّعة لكل طلب عميل خلال الـPilot، ولو ظهر نقص أو مشكلة تتم مراجعة الحالة والتواصل مع العميل قبل الشحن وفق قواعد GAP-24 وGAP-12، دون شحن جزئي افتراضي.» |
| Approved policy | One customer order goes out in **one consolidated dispatch** during Pilot. If shortage/issue arises, stop and review with the customer before shipment per GAP24/GAP12. No default partial or later dispatch. Multiple cartons in one handover not treated as separate dispatches |
| Not approved | Split shipment at different dates, automatic substitution, future restock/delivery promise, new courier fee or SLA, default cancellation or unilateral financial adjustment |
| Unchanged | GAP01–17 `RC-003 NO CHANGE`; GAP17 Q1–Q20 preserved, Q21 `UNANSWERED` under Security/DR; GAP18 B, GAP19 B, GAP20 A, GAP21 A, GAP22 C, GAP23 C, GAP24 A; existing legal/commercial BLOCKING launch gates |
| Stage | Decision `APPROVED / A`; Implementation `NOT_STARTED*` no evidence; Launch `CONDITIONAL` for feature, not launch clearance |
| Research | Courier process/label/consignment, costs, return path, staff SOP and inventory QC; evidence-gated `DEFERRED` and test tasks, not unapproved policy changes |
| Next candidate | `GAP26-Q1`: optional Web/Mobile one-click **reorder from past purchases** in initial Pilot. `WEB-SS07` and `MOB-SS04` in PROPOSED BA were P1/P2 and never approved by inclusion. No owner answer yet |
| Updated active files | README R11, handoff .13, decisions `.27` / R11, open-items .13, tracker .13, GAP25 .02, CHANGELOG .12, new GAP26 .01, regenerated MANIFEST |
| Archive | Exact v26 root files and old manifest preserved in `Archive/2026-11-22_pre_GAP25_Q1_A_one_consolidated_dispatch_approval/`; earlier archives and PROPOSED BA ZIP preserved |
| Sync | Project Files upload/replacement **NOT VERIFIED** |

Prior active text containing `GAP25-Q1 NEEDS_OWNER_DECISION` is historical and **superseded** by owner's A. The new `GAP26-Q1` question is **unanswered**, without any silent scope approval.


## 2026-11-22 — GAP26-Q1 / Option B — owner-approved repeat order via new cart, baseline `.28`

| Control | Value |
|---|---|
| Decision ID | `GAP26-Q1 / B` |
| Exact owner response | «GAP-26 Q1: أختار B — إضافة إعادة الطلب من سجل المشتريات في Customer Web/Mobile ضمن الـPilot، بحيث يتم إنشاء سلة جديدة والتحقق من البيانات والأسعار والمخزون والأهلية ثم تأكيد العميل، دون طلب أو دفع تلقائي.» |
| Current approved | Include past-purchases reorder in initial Customer Web and Customer Mobile Pilot; copy item selections to a **new cart**, validate current product/pack/price/stock/buyer eligibility; customer must explicitly confirm a new order. No automatic order or payment |
| Superseded proposal | BA `WEB-SS07` and `MOB-SS04` were Priority P1, Phase P2 PROPOSED. Only this selected feature is promoted into approved Pilot scope; other P1/P2 still proposals |
| No new assumptions | No old price preservation, automatic recurring charge, stock guarantee, auto-substitution, OTP method, additional app, assistant access, explicit notifications or vendor commitments |
| Stages | Decision `APPROVED / B`; Implementation `NOT_STARTED*` (no proof); Launch `CONDITIONAL` for tested reorder and prior global `BLOCKING` gates unchanged |
| Unchanged | GAP01–17 `RC-003 NO CHANGE`; GAP17 Q1–20 approved, Q21 Security/DR **UNANSWERED**; GAP18 B, GAP19 B, GAP20 A, GAP21 A, GAP22 C, GAP23 C, GAP24 A, GAP25 A |
| New unanswered candidate | `GAP27-Q1`: limited **clinic assistant draft delegation** (proposal `WEB-SS08` P1/Phase P2), **no business approval** yet; distinct from approved buyer sign-in and reorder |
| Updated active files | `README` R12, `HANDOFF` .14, decisions `.28` / R12, open .14, tracker .14, GAP26 .02, `CHANGELOG` .13; new GAP27 .01; regenerated manifest |
| Archive | Exact v27 root files and manifest: `Archive/2026-11-22_pre_GAP26_Q1_B_reorder_approved/`. All older archives and proposed BA bytes preserved |
| Project Files sync | NOT VERIFIED |

Prior `GAP26-Q1 NEEDS_OWNER_DECISION` references are historical pre-approval. This **does not** approve `GAP27-Q1` or any other proposed BA item.


## 2026-11-22 — GAP27-Q1 / Option A — owner-approved Pilot exclusion of assistant delegated drafts, baseline `.29`

| Control | Value |
|---|---|
| Decision ID | `GAP27-Q1 / A` |
| Exact owner response | «GAP-27 Q1: أختار A — تأجيل خاصية تفويض مساعد العيادة وإعداد المسودات داخل النظام إلى ما بعد الـPilot؛ العميل المخول يجهز ويؤكد الطلب بنفسه.» |
| Approved scope | No in-system clinic assistant subaccount/delegation for purchase draft cart in initial Pilot. Authorized eligible customer prepares and confirms own order. Preserve `WEB-SS08` as a possible post-Pilot feature only, with no obligation/timing |
| Not approved | Any assistant draft/checkout/payment/confirmation rights or app, automatic sharing of purchase history, delegation authentication setup, post-Pilot budget or delivery date |
| Old source | `WEB-SS08` was P1/Phase P2 in PROPOSED BA ZIP; it is not an active Pilot requirement. Other P1/P2 unchanged unless separately explicitly approved |
| Status | Decision `APPROVED / A` (negative feature-scope decision), Implementation `NOT_STARTED*` (no proof), Launch `NON_BLOCKING` for this excluded feature. Existing global `BLOCKING` launch gates remain |
| Unchanged | `GAP01–17 RC-003` no-change, GAP17 Q1–20 approved and Q21 UNANSWERED Security/DR; GAP18–26 approved decisions preserved |
| New unapproved candidate | `GAP28-Q1`: optional proactive Mobile Push order-status alerts, proposed `MOB-SS05` P1/Phase P2. No channel, customer opt-in method, provider or delivery SLA approved |
| Updated active files | README R13, HANDOFF .15, decisions `.29`/R13, open-items .15, matrix .15, GAP27 .02, CHANGELOG .14, new GAP28 .01, regenerated MANIFEST |
| Archive | Exact v28 original root files and old MANIFEST in `Archive/2026-11-22_pre_GAP27_Q1_A_assistant_delegation_postpilot/`; pre-existing archives unchanged |
| Project Files sync | NOT VERIFIED |

Earlier references to `GAP27-Q1 UNANSWERED` are **historical**, superseded by explicit owner option A. `GAP28-Q1` is the only current candidate and is **UNANSWERED**. No technical/implementation/launch claims were advanced without evidence.


## 2026-11-22 — GAP28-Q1 / Option B — optional Customer Mobile Push order-status notifications approved in first Pilot, baseline `.30`

| Control | Value |
|---|---|
| Decision ID | `GAP28-Q1 / B` |
| Exact owner answer | «GAP-28 Q1: أختار B — إضافة إشعارات Push اختيارية على Customer Mobile لتغيّرات حالة الطلب خلال الـPilot، مع عدم اعتماد مزود أو أحداث تفصيلية أو مواعيد إرسال أو آلية موافقة قبل الدراسة والتنفيذ.» |
| Approved business scope | Include opt-in proactive **Customer Mobile** Push notifications when order status changes during initial Pilot. Do not infer implementation or guaranteed delivery |
| Proposed baseline effect | `MOB-SS05` from PROPOSED BA (P1/Phase P2) becomes a first-Pilot **scope requirement** by explicit owner approval only; other proposed P1/P2 items remain unapproved unless separately decided |
| Still unapproved or `DEFERRED` | Provider and terms, specific event triggers, delivery schedules/SLA, consent mechanism/legal basis, retention, exact UX and third-party integration, alternate channels, marketing messages |
| Decision / implementation / launch | `APPROVED / B`; `NOT_STARTED*` = build evidence absent; `CONDITIONAL` for feature pending functioning, safe and lawful tests; global launch gates remain `BLOCKING` where they were |
| Unchanged | GAP01–17 RC003 no change; GAP17 Q1–Q20 approved and Q21 `UNANSWERED` Security/DR; all GAP18–27 decisions unchanged, including GAP12 second-delivery attempt notice and GAP23 restock interest |
| Current question candidate | `GAP29-Q1`: near-expiry warning feature in Super Admin, sourced to proposed `ADM-SS13` P1/Phase P2; distinct from GAP14 FEFO/Lot tracking and expiry thresholds pending regulatory evidence; `UNANSWERED`, not approved |
| Document control | Updated decisions `.30`/R14, open `.16`, matrix `.16`, handoff `.16`, README R14, GAP28 dedicated `.02`, new GAP29 `.01`, CHANGELOG `.15`, regenerated MANIFEST |
| Archive | Original v29 root files and original manifest preserved byte-for-byte at `Archive/2026-11-22_pre_GAP28_Q1_B_optional_mobile_order_status_push/`; earlier archives and proposed BA source unchanged |
| Project Files sync | NOT VERIFIED |

Earlier mentions of `GAP28-Q1 UNANSWERED` in historical document sections are superseded by explicit owner B. No automatic permission to send push notifications, no provider agreement or launch evidence is granted by this decision.


## 2026-11-22 — GAP29-Q1 / REVISED B — visual + proactive internal Super Admin expiry alerts, baseline `.31`

| Control | Value |
|---|---|
| Decision ID | `GAP29-Q1 / B (revised merged B+C, supersedes historic B passive-only option)` |
| Exact owner answer | «GAP-29 Q1 — بعد توضيح الفرق بين التحذيرات والتنبيهات، أختار B: دمج تحذيرات الصلاحية الظاهرة على الدفعات مع التنبيهات الاستباقية داخل Super Admin خلال الـPilot، بدون اعتماد حدود زمنية أو آلية تكرار أو إجراءات تلقائية. سجّل القرار، وحدّث الوثائق والأرشيف، وانتقل لسؤال أعمال جديد واحد فقط إن لم يكن مكررًا.» |
| Approved business scope | Within first Pilot, Super Admin must show **visual lot near-expiry warning** and **proactive internal notification** to responsible admin; human review follows established authority. Not two separate options anymore |
| Proposed source effect | Expiry alert portion of proposed `ADM-SS13` P1/Phase P2 now explicitly **included** in initial Pilot. Proposal's restocking part is **NOT approved** and no purchase automation follows |
| Still `DEFERRED`/unapproved | Numerical SKU expiry thresholds, trigger schedule/frequency/repetition, routing implementation details, additional channels/provider, restocking, automatic buying, write-off, return, disposal, discounts and legal quality authorizations |
| Decision / implementation / launch | `APPROVED / merged B`; `NOT_STARTED*` (build proof absent); `CONDITIONAL` for feature until quality/regulatory evidence and verified UAT. Original launch `BLOCKING` gates unaffected |
| Unchanged | `RC-003` GAP01–17 no change; GAP17 Q1–Q20 approved and Q21 Security/DR `UNANSWERED`; GAP18–28 decisions and deferred dependencies preserved |
| Next new candidate | `GAP30-Q1`: one-account multiple saved shipping addresses / optional clinic branch profiles, sourcing proposed `MOB-SS06`/`WEB-SS09` P2/Phase P3, independent from GAP21 login and GAP24 manual address correction. `UNANSWERED` |
| Files changed | Decisions `.31`, open items `.17`, tracker `.17`, handoff `.17`, README R15, GAP29 dedicated `.02`, new GAP30 `.01`, CHANGELOG `.16`, refreshed MANIFEST |
| Archive | Exact previous v30 top-level `.md` and `MANIFEST.json` preserved byte-for-byte under `Archive/2026-11-22_pre_GAP29_Q1_B_merged_visual_and_proactive_expiry_alerts`; prior archives and proposed BA ZIP untouched |
| Project Files sync | NOT VERIFIED |

Older document sections reporting `GAP29-Q1` as unanswered describe historical states and are **superseded** by this entry. No implementation, legal authorization, alert timing or external notifications inferred from the owner answer.


## 2026-11-22 — GAP30-Q1 / A — per-order delivery address; no saved addresses/branch profiles — baseline `.32`

| Control | Value |
|---|---|
| Owner's exact answer | «GAP-30 Q1: أختار A — عنوان توصيل يُدخل لكل طلب خلال الـPilot، ويمكن أن يختلف من طلب لآخر، دون دفتر عناوين محفوظة أو إدارة فروع. سجّل القرار أو التأجيل وفق حالته، وحدّث الوثائق والأرشيف ونقطة الاستئناف، وانتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض تفاصيل إضافية.» |
| Decision ID / status | `GAP30-Q1 / A` — **OWNER APPROVED** first-Pilot scope, no previous decision overwritten |
| Approved rule | Customer Web/Mobile require entry of a delivery address for each distinct new order. A buyer may use different addresses on different orders; first Pilot excludes saved multiple-address book, clinic branch profiles or their own permissions |
| Explicitly not excluded | Storage of the **address on the actual confirmed order** as needed for delivery/audit, subject to privacy/legal and retention requirements. GAP24 manual amendment after confirmation remains available by its original conditions |
| Not approved / evidence needed | Delivery geography, courier coverage/prices, address field schema/maps/autocomplete, address retention/sharing policy, branch accounts and permanent saved-address feature |
| Decision / implementation / launch | `APPROVED / A`; `NOT_STARTED*` (implementation evidence absent, not proof of no coding); `CONDITIONAL` for core address checkout; `NON_BLOCKING` for excluded advanced features; prior underlying launch `BLOCKING` gates remain |
| Reference | Proposed `MOB-SS06` / `WEB-SS09` still **PROPOSED**, not part of pilot after owner A; active dedicated `20_GAP30_CUSTOMER_MULTIPLE_ADDRESSES_BRANCH_PROFILES_WORKING.md` revision `.02` |
| Next candidate only | `GAP31-Q1` concerning optional Super Admin in-app region/attempt delivery-cost report; source `ADM-SS16` P1/Phase P2, **UNANSWERED**, separate from approved GAP16 per-order margin / GAP17 reconciliation |
| Updated files | `00` handoff `.18`, `01` decisions `.32`, `02` open items `.18`, `04` tracker `.18`, `20` GAP30 `.02`, new `21` GAP31 `.01`, README R16, CHANGELOG `.17`, refreshed integrity manifest |
| Archive | Exact previous v31 top-level files and `MANIFEST.json` retained byte-for-byte at `Archive/2026-11-22_pre_GAP30_Q1_A_per_order_delivery_address`; all older archives and BA source ZIP unchanged |
| Project Files sync | NOT VERIFIED |

Older sections listing `GAP30-Q1 UNANSWERED` were historical and are superseded by this explicit approval. No newly verified implementation, legal license, courier SLA or launch-readiness evidence.


## 2026-11-22 — GAP31-Q1 / C — detailed delivery area analytics approved — baseline `.33`

| Control | Value |
|---|---|
| Owner exact reply | «GAP-31 Q1: أختار C — إضافة لوحة تحليل تفصيلية داخل Super Admin لمصاريف التوصيل والمحاولات ونتائج التسليم حسب المناطق خلال الـPilot، مع بقاء تصميم المؤشرات والتكلفة الفنية للدراسة. سجّل الإجابة وفق حالتها، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة الإغلاق ونقطة الاستئناف والإصدارات والأرشيف، وانتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون اعتماد تفاصيل إضافية بالافتراض.» |
| Business decision | `GAP31-Q1 / C` — `APPROVED`: include in-Pilot Super Admin detailed analytics of actual delivery expenses, attempts, and delivery outcomes segmented by region |
| Prior proposed scope | `ADM-SS16`, `P1 / P2` in BA PROPOSED; promoted **only** for this chosen Pilot functionality |
| Not approved | Regions, rates, cost-allocation or aggregation formulas, complete KPIs, refresh schedules, technical build budget, courier API/settlement periods, launch readiness |
| Evidence/review | Real courier contracts/data, failure/retry records, accounting and per-order contribution definitions GAP16, cash reconciliation GAP17, QA evidence of regional comparisons and missing-data handling |
| Status | `Decision=APPROVED / C`; specifics `DEFERRED/IMPLEMENTATION_TASK`; `Implementation=NOT_STARTED*` no evidence; feature `Launch=CONDITIONAL`, preexisting `BLOCKING` gates unchanged |
| Next candidate | `GAP32-Q1` — extra dedicated SKU/category margin, discounts and returns impact analytical view from `ADM-SS14` PROPOSED P1/P2, not resolved by GAP16's existing **calculation rule** or GAP31 geography dashboard; **UNANSWERED** |
| Files modified | `00`, `01`, `02`, `04`, `21` GAP31, `README`, `CHANGELOG`, `MANIFEST`; new `22` GAP32 `WORKING / UNANSWERED`; unmodified earlier decision docs kept at root |
| Archived snapshot | `Archive/2026-11-22_pre_GAP31_Q1_C_detailed_delivery_region_dashboard` exact prior v32 top-level files incl previous `MANIFEST.json` |
| Upload | Project Files NOT VERIFIED |

Old paragraphs saying GAP31 was unanswered are preserved as historical logs and superseded by owner's C approval; GAP17 Q21 remains Security/DR `UNANSWERED`, prior GAP01–30 unchanged.


## 2026-11-22 — GAP32-Q1 / C approved — baseline `.34`

| Control | Value |
|---|---|
| Exact owner answer | «GAP-32 Q1: أختار C — إضافة لوحة تحليل تفصيلية داخل Super Admin لهوامش SKU والفئات وتأثير الخصومات والمرتجعات خلال الـPilot، مع إبقاء المؤشرات والتكلفة الفنية للدراسة. سجّل القرار أو التأجيل حسب حالته، وحدّث السجلات والأرشيف ونقطة الاستئناف، ثم انتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون اعتماد تفاصيل أخرى بالافتراض.» |
| Decision | `APPROVED / C`: first-Pilot Super Admin **detailed SKU/category margin and discount/returns impact analytics** |
| Proposed source | `ADM-SS14` from BA `PROPOSED P1/P2`; only chosen feature is promoted to first-Pilot requirements |
| Not approved | KPI definitions/indicators, financial formula changes, real products/prices/costs, charts layout, data provider, expense allocations, implementation budget, readiness |
| Evidence and roles | Finance/Accounting validated landed cost and product margin rules GAP16; purchasing/inventory categories; discounts, returns/refunds; UX/Tech/QA data tests/UAT; Owner/PO decision |
| Status | Decision `APPROVED`, implementation `NOT_STARTED*` (no build evidence), feature launch `CONDITIONAL` subject to tests/data, original blocking gates unchanged |
| Next candidate | `GAP33-Q1` **UNANSWERED**: separate alert functionality for **low available stock / need to replenish**, grounded in remainder of proposed `ADM-SS13`; GAP29 only approved expiry warnings |
| Files changed | `00`, `01`, `02`, `04`, `22` GAP32, `README`, `CHANGELOG`, `MANIFEST`; new `23` GAP33 `WORKING/UNANSWERED` |
| Archived snapshot | `Archive/2026-11-22_pre_GAP32_Q1_C_SKU_category_profit_analytics` — exact prior v33 active top-level files including `MANIFEST.json` |
| Upload | Project Files upload NOT VERIFIED |

Old append-only records showing GAP32 as unanswered are historical and now superseded by this explicit C approval. The owner has not approved GAP33, technical thresholds, finance data or launch status.


## 2026-11-22 — GAP33-Q1 / C — visible + proactive low-stock warnings APPROVED — baseline `.35`

| Control | Value |
|---|---|
| Exact owner reply | «GAP-33 Q1: أختار C — إضافة علامات تحذير مرئية وتنبيهات استباقية داخل Super Admin عند انخفاض المخزون، مع بقاء حدود التنبيه وتوقيته للدراسة، ودون إنشاء أوامر شراء تلقائيًا. سجّل الاختيار حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP والإصدارات والأرشيف ونقطة الاستئناف، ثم انتقل لسؤال أعمال واحد جديد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.» |
| Decision / status | `GAP33-Q1 / C` — `APPROVED`; visual low-stock warnings AND proactive internal Super Admin alerts for replenishment review in first Pilot; no automatic PO or inventory changes |
| Evidentiary status | Per-SKU warning quantities, reorder thresholds, alert timing/repeat, data inputs and routing `DEFERRED`; no numeric assumption approved |
| Scope source | Proposed `ADM-SS13` P1/P2 includes expiry/replenishment. GAP29 already approved expiry; this GAP33 owner C separately approves low-stock/replenishment alert **feature only**, not entire proposal |
| Impact / boundary | GAP14 FEFO/inventory calculations and GAP15 owner sign-off of every PO unchanged; no automatic purchasing, provider integrations or outbound notifications authorized |
| Decision / implementation / launch | `APPROVED / C`, `NOT_STARTED*` evidence unavailable, `CONDITIONAL` feature readiness, original `BLOCKING` launch gates unchanged |
| Next candidate | `GAP34-Q1` `UNANSWERED` — optional Super Admin supplier-side return/refund claims and credit note monitoring (`ADM-SS15` PROPOSED) as distinct from GAP13/15/17 core rules |
| Files | Updated `00`, `01`, `02`, `04`, `23` GAP33, README, CHANGELOG, MANIFEST; new `24` GAP34 draft |
| Archive | Exact v34 active files and prior `MANIFEST.json` stored byte-for-byte at `Archive/2026-11-22_pre_GAP33_Q1_C_visible_and_proactive_low_stock_alerts` |
| Project Files | Upload/replacement NOT VERIFIED |

Older GAP33 `UNANSWERED` statements in archival or append-only historical entries are superseded by the latest owner decision. GAP17 Q21 remains `UNANSWERED` in Security/DR; no implementation, launch gate, threshold or provider evidence has been assumed.


## 2026-11-22 — GAP34-Q1 / C — detailed supplier return/credit claims, disputes and delay analysis — baseline `.36`

| Control | Value |
|---|---|
| Exact owner reply | «GAP-34 Q1: أختار C — إضافة نظام متابعة وتحليل تفصيلي داخل Super Admin لمطالبات رد الموزعين والإشعارات الدائنة والنزاعات والتأخيرات، مع تأجيل تفاصيل المدد والمؤشرات والتكلفة الفنية للدراسة. سجّل الاختيار حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP ونقطة الاستئناف والإصدارات والأرشيف، ثم انتقل لسؤال أعمال جديد واحد فقط إن كان غير محسوم وغير مكرر، دون افتراض أي قرارات إضافية.» |
| Owner decision | `GAP34-Q1/C` `APPROVED`: include detailed in-Pilot Super Admin supplier claims, credit-note, dispute and delay tracking/analytics. Not supplier dashboard, no supplier portal, no 3P |
| Proposed source | `ADM-SS15` P1/P2 in BA ZIP `PROPOSED`; this choice promotes only selected feature scope, not terms or assumptions |
| Not approved | Supplier contract terms, claim timelines/aging thresholds, metric dictionary, financial treatment, actual amounts, return right, integrations, detailed UI, technical budget, auto credit/posting/write-off |
| Evidence/roles | Owner/PO scope; Purchasing/Operations actual claims/PO/returns; Finance reconciliation and proof of credit/refund; Legal contracts; Tech/UX/QA FR/UAT and authorization testing |
| Status | `Decision=APPROVED/C`; details `DEFERRED`; `Implementation=NOT_STARTED*` (no build verification); `Launch=CONDITIONAL` for feature, mandatory pre-existing gates remain `BLOCKING` |
| Next candidate | `GAP35-Q1` **UNANSWERED**: optional bundles/promotional campaign functionality (`ADM-SS18` PROPOSED P2/P3) distinct from approved limited discounts GAP16 |
| Files modified | `00`, `01`, `02`, `04`, `24` GAP34, README, CHANGELOG, MANIFEST; new `25` GAP35. No existing approval changed |
| Archived snapshot | `Archive/2026-11-22_pre_GAP34_Q1_C_detailed_supplier_claims_and_credits/` containing byte-for-byte active v35 files including prior `MANIFEST.json`, plus all prior archives and BA PROPOSED source kept intact |
| Upload | Project Files upload/replacement **NOT VERIFIED** |

**Supersession:** Prior `GAP34 UNANSWERED` or `ADM-SS15 P1/P2` lines are historic candidate/proposed statements. Owner `C` is now authoritative **for in-Pilot feature scope only**. GAP35 is not answered. GAP17/Q21 remains Security/DR `UNANSWERED` and GAP01–33 are unchanged.


## 2026-11-22 — GAP35-Q1/C — bundled offers + campaign management — baseline `.37`

| Control | Value |
|---|---|
| Owner explicit reply | «GAP-35 Q1: أختار C — إضافة نظام لإدارة باقات المنتجات والحملات الترويجية داخل Super Admin خلال الـPilot، مع إبقاء شروط الحملات والميزانية والخصومات التفصيلية والتكلفة الفنية غير معتمدة لحين الدراسة. سجّل القرار أو التأجيل حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP ونقطة الاستئناف والإصدارات والأرشيف، ثم انتقل إلى سؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون اعتماد تفاصيل أخرى بالافتراض.» |
| Decision | `GAP35-Q1 / C` — **APPROVED**: include management of multi-item product bundles and promotional campaigns **inside Super Admin** in first Pilot |
| Previous proposal | `ADM-SS18` in BA **PROPOSED**, `P2 / Phase P3`; only this selected feature scope moved into Pilot |
| Not approved | Offer composition, promotional channels, price/discount/coupon amounts, campaigns' calendar, targeting/eligibility, discount stacking, approved loss budget, fixed margin thresholds, inventory/return formulas, technical budget or provider integration |
| Preserve existing rules | GAP16 Owner authorizes all sale prices/discounts; GAP14 inventory and FEFO; GAP13 returns; GAP17 financial reconciliation; no automatic purchase/posting or unapproved loss-making sale |
| Evidence and roles | Owner/PO feature+prices; Finance/Pricing and Merchandising actual SKUs and landed costs, Legal promotional compliance, UX/Tech/QA FR/UAT |
| Status | `Decision=APPROVED/C` feature only; technical/financial terms `DEFERRED/IMPLEMENTATION TASK`; `Implementation=NOT_STARTED*` no verified build proof; `Launch=CONDITIONAL` feature, underlying `BLOCKING` gates unchanged |
| Files modified | `00`, `01`, `02`, `04`, `25`, `README`, `CHANGELOG`, regenerated `MANIFEST`; new candidate `26` GAP36; GAP17 `03` and other older active substantive files unchanged |
| Archive | Original v36 active files including old `MANIFEST.json` preserved byte-for-byte at `Archive/2026-11-22_pre_GAP35_Q1_C_bundles_and_campaign_management/`; previous archives and BA proposal intact |
| Next new candidate | `GAP36-Q1` **UNANSWERED**: optional in-Pilot Super Admin comparison of distributor quotes and purchase planning alternatives (proposed `ADM-SS17 P2/P3`). Not a restatement of GAP05 supplier choice or GAP15 Owner PO authorization |
| Project Files | Upload/replacement **NOT VERIFIED** |

**Supersession:** Historical `GAP35-Q1 UNANSWERED` entries remain provenance only and are now superseded by Owner `C`; all earlier GAP01–34 and `GAP17 Q21 Security/DR UNANSWERED` unchanged.

## 2026-11-22 — GAP36-Q1/B — basic documentary distributor quote comparison — baseline `.38`

| Control | Value |
|---|---|
| Owner explicit reply | «GAP-36 Q1: أختار B — إضافة مقارنة أساسية داخل Super Admin لعروض الموزعين بناءً على السعر والشروط والجودة الموثقة، دون اختيار أو شراء تلقائي. سجّل الإجابة حسب حالتها، وحدّث الوثائق والأرشيف ونقطة الاستئناف، وانتقل إلى سؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.» |
| Decision | `APPROVED / B` — **basic internal quote comparison** by documented price, terms, quality inside Super Admin during Pilot |
| Proposal reconciliation | Source `ADM-SS17 P2/P3 PROPOSED`; choose B limited comparison only, NOT proposed rich supplier switching/planning automation |
| Not approved | Real distributor contracts/quotes, prices, quality scoring, formulas, automatic vendor choice/PO/payment, supplier portal, technical cost or SLA |
| Preserved decisions | GAP05 market/vendor evidence deferred; GAP15 **Owner approves every PO**, GAP14/33 inventory and low-stock, GAP34 supplier claims, GAP17 reconciliations |
| Classification | `Decision=APPROVED/B` feature; evidence-dependent details `DEFERRED`; FR/UX/QA `IMPLEMENTATION TASKS`; `Implementation=NOT_STARTED*` no verified build proof; `Launch=CONDITIONAL` for feature; baseline legal/sourcing gates `BLOCKING` |
| Modified files | `00`, `01`, `02`, `04`, `26`, `README`, `CHANGELOG`, regenerated `MANIFEST.json` and new `27` GAP37 candidate; other active domain files unchanged |
| Archive | v37 active root files including original `MANIFEST.json` preserved byte-for-byte in `Archive/2026-11-22_pre_GAP36_Q1_B_distributor_comparison/`; earlier Archive and BA PROPOSED remain |
| New, unanswered scope candidate | `GAP37-Q1` personal aggregated purchasing analytics on Customer Web only, per proposed `WEB-SS09`, **no branch profiles** (GAP30 excludes), not already-approved order history/reorder |
| Project Files | Upload/replacement **NOT VERIFIED** |

**Supersession:** Any prior `GAP36-Q1 UNANSWERED` statement in historical append-only sections is superseded by latest explicit Owner choice B. `GAP37-Q1` is **UNANSWERED**, and GAP17 Q21 remains Security/DR **UNANSWERED**.

## 2026-11-22 — GAP37-Q1/A — Customer personal purchase analytics excluded from Pilot — baseline `.39`

| Control | Value |
|---|---|
| Owner explicit reply | «GAP-37 Q1: أختار A — الاكتفاء بسجل الطلبات وخاصية إعادة الطلب المعتمدين خلال الـPilot، واستبعاد لوحة إحصاءات مشتريات العميل الشخصية من الإصدار الأول. سجّل القرار أو التأجيل حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP ونقطة الاستئناف والإصدارات والأرشيف، ثم انتقل إلى سؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.» |
| Decision | `APPROVED / A` — **no separate personal purchase analytics/dashboard in Customer Web Pilot**; normal order history and Reorder remain |
| Proposal reconciliation | `WEB-SS09 P2/P3 PROPOSED`: customer statistics part **OUT OF PILOT**; branch part already excluded by GAP30/A. No analytics scope invented for Customer Mobile |
| Not approved | Analytics KPIs/totals/tax basis, branches, future release date, extra account roles or implementation costs |
| Classification | `Decision=APPROVED/A` scope exclusion; excluded feature needs **no Pilot implementation** and `Launch=NON_BLOCKING`; approved history/Reorder and core launch gates still need separate UAT/evidence |
| Preserved | GAP01–36 and GOV001; GAP17-Q21 Security/DR `UNANSWERED`; earlier legal/provider and product dependencies unresolved |
| Changed current files | `00`, `01`, `02`, `04`, `27`, `README`, `CHANGELOG`, new `28` requirements alignment workplan, regenerated `MANIFEST.json` |
| Archive | v38 active root copies, including original `MANIFEST.json`, saved **byte-for-byte** in `Archive/2026-11-22_pre_GAP37_Q1_A_purchase_analytics_excluded/`; earlier archives and PROPOSED BA untouched |
| Next action | P0 requirement/owner-decision traceability review and deferred evidence collection; **no GAP38 opened** just to continue numbering |
| Project Files | Upload/replacement **NOT VERIFIED** |

**Supersession:** Earlier GAP37 `UNANSWERED` entries are prior candidate snapshots only; Owner A is current. Do not treat this decision as product/technical/launch sign-off.
