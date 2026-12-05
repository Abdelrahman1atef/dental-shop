# S01 — Database Design and Engineering Rules

**Dental Shop Egypt | v1.1 | 2026-12-04**  
**Status: REVIEWED / PROPOSED — export authorized; TECH-006 owner acceptance not explicitly recorded.**  
**Scope:** Customer Web, Customer Mobile as API consumer, Super Admin; 1P Laravel monolith, MySQL/InnoDB. No implementation or launch approval.

## 0. Review outcome and authority

تمت مراجعة تقرير Deep Research S01 وإعادة بناء تصميمه مع تصحيح مشكلات سلامة البيانات. هذا الملف هو مرجع S01 الموحّد؛ يتضمن physical dictionary، ERD، transaction rules، سجل الفجوات، traceability، checklist وقواعد Agents. طلب المالك: “review and then export md file as the goal of this session” — إذن صريح بالتصدير، لا نص صريح باعتماد كل قرار تقني جديد؛ لذلك لا يحمل APPROVED. TECH-001..003 تبقى APPROVED. كل الاختيارات الجديدة أدناه مقترحات هندسية، ولا تغيير لقواعد الأعمال. لا تعديل للملفات الأصلية أو Flutter.

مصادر المشروع: Master Handoff v1.0 AR §§1–4,8–11؛ Business Baseline v1.0 (`docs/features/F01.md`–`F14.md`, `docs/governance/authority.md`, `business-rules.md`, `gates.md`, `docs/architecture/contracts.md`, `permissions.md`, `non-functional.md`, `supporting/model.json`, `relationships.json`, `docs/audit/requirements-traceability.json`, `test-traceability.json`, `docs/delivery/open-decisions.json`, `readiness-matrix.md`)، Tech Stack v1.0؛ تقرير Deep Research الظاهر في المحادثة. تمت قراءة النموذج وقواعد BR/FR والعقود ومراجعة الفجوات مقابلها؛ ليس تدقيقًا قانونيًا. لم يتوفر historical Technical System Design ZIP أو `.agents.rar`؛ ليسا سلطة معتمدة، وتوافق Flutter الفعلي يُفحص في S02. baseline مرشح لا اعتماد تنفيذ. أرقام traceability الأصلية محفوظة؛ الربط أدناه مراجعة مرشحة وليس إثبات تنفيذ.

### Inherited business controls

- DR-GAP14-COD-001: one successful COD checkout, stock commitment and fixed price, self-cancel <=30 minutes from confirmation; no second confirmation or 24-hour expiry for its absence. Online hold 15 minutes; verify actual PSP state before release. No guest order, split shipment, silent substitute, saved addresses or customer standalone analytics.
- DR-C02-CONTACT-001: Egyptian mobile required, optional email; no OTP/provider/marketing inference. Legal SKU × buyer class eligibility independent.
- BR-024–035: every PO and price/discount approved by owner; actual receipt and QC release, FEFO, weekly count, recount and independent checker, no below-cost sale without approved loss budget and specific approval.
- BR-039–060: return quarantine and QC within 3 business days, owner-approved traceable refunds, daily review and weekly reconciliation, escalation of unresolved differences after 2 business days, late receivable next business day after due, separate carrier custody/company receipt, append-only financial corrections, named admin and finance 2FA, daily security review. No invented SLA, policies, legal values or DR targets.

## 1. Review corrections / technical decision register

| ID | Finding in report / baseline | Corrected design / stage |
|---|---|---|
| S01-R01 | Checkout idempotency only described, no persisted key | `idempotency_records` unique scoped key + request hash; unique orders.cart_id; atomic result before response. BUILD test |
| S01-R02 | Required lot conflicts with untracked SKU; nullable unique would permit duplicates | Internal lot per receipt layer including untracked items, manufacturer lot/expiry optional only where permitted; no false external batch. No nullable stock key. BUILD test |
| S01-R03 | Single lot QC state + on_hand permits mixed accepted/rejected/returns leakage | Separate physical buckets released/quarantine/blocked plus reserved subset; per-quantity QC; blocked lot exclusion and reservation exception. BUILD test |
| S01-R04 | Returns not tied to actual sold lot | return_lines → pick_pack_lines → reservation → lot; partial return cap under order lock. RTS intake same stock quarantine without customer return entitlement. BUILD test |
| S01-R05 | Refund missing COD and orphan source; approval required even in draft; no cumulative cap | Exclusive original source; approval nullable until execution; cumulative refund liability under source lock; refund_attempts distinct; unknown not retried blindly. BUILD test |
| S01-R06 | Webhook hash only cannot recover event after crash; duplicate key insufficient for financial effect | Verified inbox safe replayable payload, processing recovery, unique financial operation key. No raw sensitive payload; PSP contract INTEGRATION gate |
| S01-R07 | Active assignment uniqueness included assigned_at; same active role could duplicate | nullable generated active marker with unique pair; revocation invalidates existing sessions/access. BUILD test |
| S01-R08 | Historical children CASCADE; confirmed amendment overwrites originals | RESTRICT for history; append revisions of address/lines and before/after totals; version-bound approval and assent. Only draft cart line cascade |
| S01-R09 | Tax/fees defaults zero contradict unknown-cost rule | NULL for unknown, checkout confirmation blocked if required price/tax/fee unresolved; 0 only explicit approved no charge. DG-03/07 |
| S01-R10 | Settlement and company cash conflated; no partial receipts | company_receipts + allocations; gross, allowed fees, reported net and actual distinct; reconciliation line evidence; provider contracts OPEN |
| S01-R11 | Eligibility matrix absent, media and fixed costs missing | draft SKU rules, public media metadata, operating expenses evidence; DG-05/06 gates. No new business feature |
| S01-R12 | Lock order inconsistent and migration circular dependencies | deterministic aggregate/SKU/lot order; create tables first then add FKs; no disabled integrity. BUILD test |
| S01-R13 | Approval by ID alone permits approval of edited content | subject type/id/version/hash; check actor and exact approved revision; independently check inventory maker/checker |
| S01-R14 | Cost snapshot per order line loses differing lot costs | pick allocation actual lot cost; NULL until evidence; correction entries not historical price mutation; DG-05 |
| S01-R15 | Provider event, movement and finance dedupe too weak | scoped provider identifiers + unique operation key for every posting; reject mismatching replay |
| S01-R16 | Source reference arbitrary, global document hash uniqueness loses provenance | explicit allowlists for polymorphic exceptions, typed FK elsewhere; independent evidence records with indexed (not unique) hash |
| S01-R17 | PO receipt cached quantity ambiguous; cost allocation header can double count | sum actual receipt lines under PO lock; landed cost allocated to specific receipt line with original correction and source proof; DG-05/DEP-013 |
| S01-R18 | No recoverable external handoff after DB commit | pending domain record is durable work; DB queue after commit + scheduler scan, no generic event-sourcing/outbox platform |
| S01-R19 | Report overstated DB checklist PASS despite missing cases/schema | status reduced to REVIEWED / OPEN / NOT RUN; 144 source rows and 90 original tests mapped below; no runtime claim |
| S01-R20 | Catalog/admin identity and consumer details unresolved | public IDs, named principals and roles; actual account verification/recovery, data retention, media policy and permission matrix gated. No password/OTP mechanism approval inferred |

**Decision register:** S01-R01–20 are proposed routine engineering corrections, not owner-approved business changes. Prior DB-001..012: confirmed issues 001–010/012 addressed in schema or transactions, 011 eligibility policy remains DG-06. Report S01-GAP-013–023: 013 movements R15/R03; 014 totals R09; 015 payment identifiers R15; 016 refund R05; 017 QC R03; 018 actual allocations R04/R14; 019 reconciliation R10; 020 polymorphism R13/R16; 021 campaigns DG-04; 022 returns DEP-010; 023 retention and recovery Q21/DEP-017. No gate closed by adding a field.

## 2. Physical standards and notation

- MySQL/InnoDB single DB; exact version pin later (8.4 LTS candidate, compatibility test required). `utf8mb4`, candidate `utf8mb4_0900_ai_ci` for text; exact binary/ASCII comparison for case-sensitive external identifiers, hashes, tokens; normalize business codes only by explicit contract. AR/EN collation tests NOT RUN. Strict SQL mode and UTC connection/app; DATETIME(6) for instants, DATE for expiry, Africa/Cairo for local business-day calendar, no hardcoded offset. DATE expiry cutoff remains DEP-012.
- PK BIGINT UNSIGNED internal; public_id CHAR(26) random/ULID opaque reference (not authorization). API serializes IDs as strings in S02 candidate; no JS numeric overflow. All required fields without DEFAULT must be set by server; nullable means unknown/not applicable as documented, never zero substitution. Explicit booleans; use check 0/1 where supported. QTY INT UNSIGNED for indivisible sell units; review assortment before fractional sale. Signed BIGINT for stock deltas.
- MONEY DECIMAL(14,2); COST DECIMAL(18,6) for intermediate unit costs. Decimal strings or integer minor units at PSP boundary with exact conversion; no float in PHP/JS calculations. Validate decimal scale and overflow before persistence; final tax, allocation and rounding policy OPEN DG-04/05/07. EGP only. No automatic monetary default except explicitly known zero.
- Tables list each field, types, null/default, indexes and constraints. U = UNIQUE, I = INDEX, C = CHECK. Inline `CHECK value` means named per-column check with actual column substituted. Explicit FK ON UPDATE RESTRICT by default; delete RESTRICT unless marked draft cascade. Every FK gets suitable leading index (reuse existing); each FK references unique PK. CHECK on FK-involved columns may conflict with MySQL referential-action limitations: enforce cross-field guards in transaction + negative tests, verify DDL in actual MySQL. No unsupported DDL claimed. Enum notation lists candidate technical states; transition matrix in §5, no arbitrary PATCH status. Generated nullable markers enforce one active row; NULLs intentionally repeat only for inactive rows. Operational statuses `V30/V40` without fixed enum are gated or defined by owning domain in S02/S03; no arbitrary user text. All table lifecycle retention DEP-017; historical rows do not hard-delete. Evidence access private, public media separate; permissions checked at server.
- All column FK `@` expanded below; physical relationship cardinality from FK: parent 1→many unless UNIQUE child FK (0..1), nullable means 0..1 parent, mandatory means exactly 1; child ownership/domain guards in §5. Financial/stock history A = append only; M = mutable only through guarded transitions, no destructive delete. All timestamps supplied by server, not trusted client.

## 3. Entity inventory (original mapping and proposed additions)


| Source entity | Physical target / disposition | Source GAP |
|---|---|---|
| CustomerAccount | KEEP / refine `customers` | GAP-21/GAP-06 |
| BuyerEligibility | KEEP / refine `buyer_eligibilities` | GAP-06 |
| AdminUser | KEEP / refine `admin_users` | GAP-11/GAP-17 |
| AdminRole | KEEP / refine `admin_roles` | GAP-11/GAP-17 |
| AdminRoleAssignment | KEEP / refine `admin_role_assignments` | GAP-17 Q17–Q19 |
| AuthFactor | KEEP / refine `auth_factors` | GAP-17 Q19 |
| SKU | KEEP / refine `skus` | GAP-03/GAP-06/GAP-23 |
| Category | KEEP / refine `categories` | GAP-03/GAP-32 |
| ProductDocument | KEEP / refine `product_documents` | GAP-03/GAP-06 |
| DocumentEvidence | KEEP / refine `document_evidence` | GAP-01/GAP-05/GAP-17 |
| Distributor | KEEP / refine `distributors` | GAP-05/GAP-36 |
| DistributorQuote | KEEP / refine `distributor_quotes` | GAP-36 |
| PurchaseOrder | KEEP / refine `purchase_orders` | GAP-15 |
| POLine | KEEP / refine `purchase_order_lines` | GAP-15 |
| GoodsReceipt | KEEP / refine `goods_receipts` | GAP-15 |
| ReceiptLine | KEEP / refine `receipt_lines` | GAP-15 |
| QCRecord | KEEP / refine `qc_records` | GAP-13/GAP-15 |
| Lot | KEEP / refine `lots` | GAP-14 |
| StockBalance | KEEP / refine `stock_balances` | GAP-14 |
| StockMovement | KEEP / refine `stock_movements` | GAP-14 |
| StockCount | KEEP / refine `stock_counts` | GAP-14 |
| StockAdjustment | KEEP / refine `stock_adjustments` | GAP-14 |
| Reservation | KEEP / refine `reservations` | GAP-14 |
| Cart | KEEP / refine `carts` | GAP-26 |
| CartLine | KEEP / refine `cart_lines` | GAP-14/GAP-26 |
| DeliveryAddress | KEEP / refine `order_addresses` | GAP-30 |
| Order | KEEP / refine `orders` | GAP-07/GAP-14/GAP-21 |
| OrderLine | KEEP / refine `order_lines` | GAP-14/GAP-16 |
| OrderAmendment | KEEP / refine `order_amendments` | GAP-24 |
| PickPack | KEEP / refine `pick_packs` | GAP-25/GAP-14 |
| Shipment | KEEP / refine `shipments` | GAP-25 |
| DeliveryAttempt | KEEP / refine `delivery_attempts` | GAP-12 |
| PaymentAttempt | KEEP / refine `payment_attempts` | GAP-07/GAP-17 |
| ProviderWebhook | KEEP / refine `provider_webhooks` | GAP-17 |
| CODCollection | KEEP / refine `cod_collections` | GAP-17 Q5–Q7 |
| Settlement | KEEP / refine `settlements` | GAP-17 Q1–Q8 |
| UnappliedReceipt | KEEP / refine `unapplied_receipts` | GAP-17 Q8/Q14 |
| Refund | KEEP / refine `refunds` | GAP-13/GAP-17 Q9–Q11 |
| Chargeback | KEEP / refine `chargebacks` | GAP-17 Q12–Q13 |
| Reconciliation | KEEP / refine `reconciliations` | GAP-17 Q1–Q4 |
| FinanceVariance | KEEP / refine `finance_variances` | GAP-17 Q3–Q4 |
| FinanceEntry | KEEP / refine `finance_entries` | GAP-17 Q16 |
| Approval | KEEP / refine `approvals` | GAP-14/GAP-15/GAP-16/GAP-17 |
| ReturnCase | KEEP / refine `return_cases` | GAP-13 |
| ReturnPolicy | KEEP / refine `return_policies` | GAP-13 |
| DistributorClaim | KEEP / refine `distributor_claims` | GAP-34 |
| CreditNote | KEEP / refine `credit_notes` | GAP-34 |
| PriceChange | KEEP / refine `price_changes` | GAP-16 |
| LandedCostAllocation | KEEP / refine `landed_cost_allocations` | GAP-15/GAP-32 |
| Bundle | KEEP / refine `bundles` | GAP-35 |
| BundleLine | KEEP / refine `bundle_lines` | GAP-35 |
| Campaign | KEEP / refine `campaigns` | GAP-35/GAP-16 |
| LogisticsCost | KEEP / refine `shipment_costs` | GAP-31 |
| OrderContribution | DERIVED reporting (DG-05) | GAP-16/GAP-32 |
| AdminAlert | KEEP / refine `admin_alerts` | GAP-29/GAP-33 |
| RestockInterest | KEEP / refine `restock_interests` | GAP-23 |
| PushSubscription | KEEP / refine `push_subscriptions` | GAP-28 |
| NotificationEvent | KEEP / refine `notification_events` | GAP-12/GAP-28 |
| CODReviewCase | KEEP / refine `cod_review_cases` | GAP-19 |
| AuditEvent | KEEP / refine `audit_events` | GAP-17 Q16–Q20 |
| SecurityReview | KEEP / refine `security_reviews` | GAP-17 Q20 |
| BackupJob | DEFERRED operational evidence (Q21) | GOV-001/GAP-17 Q21 |
| RestoreTest | DEFERRED operational evidence (Q21) | GOV-001/GAP-17 Q21 |
| OperatingHours | KEEP / refine `operating_hours` | GAP-20 |

New tables (including the two F12 draft entities): `sku_media`, `sku_eligibility_rules`, `stock_count_lines`, `pick_pack_lines`, `settlement_lines`, `company_receipts`, `receipt_allocations`, `reconciliation_lines`, `return_lines`, `refund_attempts`, `distributor_claim_lines`, `operating_expenses`, `support_cases`, `case_events`, `idempotency_records`. No table count target.

## 4. Physical data dictionary

### `customers` — F01

حساب المشتري؛ تعطيل لا حذف عشوائي. Source: `CustomerAccount`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `mobile` | `VARCHAR(20) NOT NULL` |
| `email` | `VARCHAR(254) NULL DEFAULT NULL` |
| `display_name` | `VARCHAR(150) NULL DEFAULT NULL` |
| `password_hash` | `VARCHAR(255) NULL DEFAULT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('active', 'disabled') NOT NULL` |
| `public_id` | `CHAR(26) NOT NULL` |
| `locale` | `VARCHAR(40) ; CHECK value IN ('ar', 'en') NULL DEFAULT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(mobile)`, `U(public_id)`.

### `buyer_eligibilities` — F01

دليل أهلية العميل، لا تفعيل قبل DG-06. Source: `BuyerEligibility`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `customer_id` | `BIGINT UNSIGNED NOT NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `buyer_class` | `VARCHAR(80) NOT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `verified_by` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `verified_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `valid_until` | `DATE NULL DEFAULT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('pending', 'verified', 'rejected', 'revoked') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `I(customer_id,status,buyer_class)`.

### `admin_users` — F14

حساب موظف مسمى، لا مشاركة. Source: `AdminUser`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `username` | `VARCHAR(120) NOT NULL` |
| `display_name` | `VARCHAR(150) NOT NULL` |
| `password_hash` | `VARCHAR(255) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('active', 'disabled') NOT NULL` |
| `auth_version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |
| `last_login_at` | `DATETIME(6) NULL DEFAULT NULL` |

Constraints / query indexes: `U(username)`.

### `admin_roles` — F14

أدوار capability المعتمدة؛ لا اختراع صلاحيات. Source: `AdminRole`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `code` | `VARCHAR(60) NOT NULL` |
| `name` | `VARCHAR(120) NOT NULL` |
| `permission_codes` | `JSON NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(code)`.

### `admin_role_assignments` — F14

سجل منح وإلغاء، صف نشط واحد لكل زوج. Source: `AdminRoleAssignment`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `admin_user_id` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `role_id` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_roles(id) ON DELETE RESTRICT` |
| `assigned_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `assigned_at` | `DATETIME(6) NOT NULL` |
| `revoked_by` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `revoked_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `active_marker` | `TINYINT GENERATED ALWAYS AS (IF(revoked_at IS NULL,1,NULL)) STORED NULL` |

Constraints / query indexes: `U(admin_user_id,role_id,active_marker)`, `I(admin_user_id,revoked_at)`.

### `auth_factors` — F14

هيكل محجوب DEP-018؛ ليس MFA مكتملًا. Source: `AuthFactor`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `admin_user_id` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `factor_type` | `VARCHAR(40) NOT NULL` |
| `secret_reference` | `VARCHAR(255) NULL DEFAULT NULL` |
| `enrollment_state` | `VARCHAR(30) NOT NULL` |
| `verified_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `revoked_at` | `DATETIME(6) NULL DEFAULT NULL` |

Constraints / query indexes: `I(admin_user_id,enrollment_state)`.

### `categories` — F02

تصنيف ثنائي اللغة. Source: `Category`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `parent_id` | `BIGINT UNSIGNED NULL REFERENCES categories(id) ON DELETE RESTRICT` |
| `name_ar` | `VARCHAR(180) NOT NULL` |
| `name_en` | `VARCHAR(180) NOT NULL` |
| `regulatory_class` | `VARCHAR(80) NULL DEFAULT NULL` |
| `active` | `BOOLEAN NOT NULL DEFAULT 0` |

Constraints / query indexes: `I(parent_id,active)`.

### `skus` — F02

وحدة البيع وبيانات العرض؛ لا publish قبل الأدلة. Source: `SKU`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `sku_code` | `VARCHAR(80) NOT NULL` |
| `public_id` | `CHAR(26) NOT NULL` |
| `category_id` | `BIGINT UNSIGNED NOT NULL REFERENCES categories(id) ON DELETE RESTRICT` |
| `name_ar` | `VARCHAR(255) NOT NULL` |
| `name_en` | `VARCHAR(255) NOT NULL` |
| `description_ar` | `TEXT NULL DEFAULT NULL` |
| `description_en` | `TEXT NULL DEFAULT NULL` |
| `brand` | `VARCHAR(120) NULL DEFAULT NULL` |
| `shade` | `VARCHAR(80) NULL DEFAULT NULL` |
| `pack_variant` | `VARCHAR(180) NOT NULL` |
| `pack_units` | `INT UNSIGNED NULL DEFAULT NULL` |
| `tracking_mode` | `VARCHAR(40) ; CHECK value IN ('batch', 'untracked') NOT NULL` |
| `expiry_required` | `BOOLEAN NOT NULL` |
| `min_remaining_days` | `INT UNSIGNED NULL DEFAULT NULL` |
| `low_stock_threshold` | `INT UNSIGNED NULL DEFAULT NULL` |
| `near_expiry_days` | `INT UNSIGNED NULL DEFAULT NULL` |
| `publication_status` | `VARCHAR(40) ; CHECK value IN ('draft', 'review', 'published', 'disabled') NOT NULL` |
| `current_price` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(sku_code)`, `U(public_id)`, `I(category_id,publication_status,id)`, `C(pack_units IS NULL OR pack_units>0)`, `C(current_price IS NULL OR current_price>=0)`.

### `document_evidence` — F14

دليل خاص وprovenance مستقل ولو hash مكرر. Source: `DocumentEvidence`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `storage_key` | `VARCHAR(500) NOT NULL` |
| `sha256` | `CHAR(64) NOT NULL` |
| `mime_type` | `VARCHAR(100) NOT NULL` |
| `byte_size` | `BIGINT UNSIGNED NOT NULL` |
| `document_type` | `VARCHAR(60) NOT NULL` |
| `original_name` | `VARCHAR(255) NULL DEFAULT NULL` |
| `provided_by_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `provided_by_customer_id` | `BIGINT UNSIGNED NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `source_label` | `VARCHAR(180) NULL DEFAULT NULL` |

Constraints / query indexes: `U(storage_key)`, `I(sha256)`.

### `product_documents` — F02

ربط دليل بالصنف ومراجعته. Source: `ProductDocument`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `document_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `approval_state` | `VARCHAR(40) ; CHECK value IN ('pending', 'approved', 'rejected') NOT NULL` |
| `reviewed_by` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `reviewed_at` | `DATETIME(6) NULL DEFAULT NULL` |

Constraints / query indexes: `U(sku_id,document_id)`.

### `sku_media` — F02

صور العرض فقط؛ الفصل عن الأدلة الخاصة. Source: `ADD`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `storage_key` | `VARCHAR(500) NOT NULL` |
| `alt_ar` | `VARCHAR(255) NULL DEFAULT NULL` |
| `alt_en` | `VARCHAR(255) NULL DEFAULT NULL` |
| `sort_order` | `INT UNSIGNED NOT NULL DEFAULT 0` |

Constraints / query indexes: `U(storage_key)`, `I(sku_id,sort_order,id)`.

### `sku_eligibility_rules` — F01/F02

مصفوفة SKU × buyer class، draft فقط DG-06. Source: `ADD`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `buyer_class` | `VARCHAR(80) NOT NULL` |
| `decision` | `VARCHAR(40) ; CHECK value IN ('allow', 'deny') NOT NULL` |
| `proof_required` | `BOOLEAN NOT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `effective_from` | `DATETIME(6) NULL DEFAULT NULL` |
| `effective_to` | `DATETIME(6) NULL DEFAULT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'active', 'retired') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `I(sku_id,buyer_class,status)`.

### `approvals` — F14

قرار مرتبط بمحتوى وإصدار محدد، append-only. Source: `Approval`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `subject_type` | `VARCHAR(40) NOT NULL` |
| `subject_id` | `BIGINT UNSIGNED NOT NULL` |
| `subject_version` | `INT UNSIGNED NOT NULL` |
| `subject_hash` | `CHAR(64) NOT NULL` |
| `decision` | `VARCHAR(40) ; CHECK value IN ('approved', 'rejected') NOT NULL` |
| `approver_id` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `requested_by` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `reason` | `VARCHAR(500) NULL DEFAULT NULL` |
| `decided_at` | `DATETIME(6) NOT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(subject_type,subject_id,subject_version)`.

### `distributors` — F07

موزع خارجي فقط دون حساب. Source: `Distributor`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `legal_name` | `VARCHAR(255) NOT NULL` |
| `contact_details` | `VARCHAR(255) NULL DEFAULT NULL` |
| `terms_document_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('pending', 'approved', 'disabled') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / indexes: PK and FK indexes only.

### `distributor_quotes` — F07

مقارنة سعر وشروط وجودة بشرية. Source: `DistributorQuote`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `distributor_id` | `BIGINT UNSIGNED NOT NULL REFERENCES distributors(id) ON DELETE RESTRICT` |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `unit_cost` | `DECIMAL(18,6) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `quote_date` | `DATE NOT NULL` |
| `valid_until` | `DATE NULL DEFAULT NULL` |
| `terms_document_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `quality_document_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `pack_basis` | `VARCHAR(180) NOT NULL` |

Constraints / query indexes: `I(sku_id,quote_date,distributor_id)`, `C(unit_cost>=0)`.

### `purchase_orders` — F07

اعتماد قبل الالتزام الخارجي. Source: `PurchaseOrder`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `po_number` | `VARCHAR(50) NOT NULL` |
| `distributor_id` | `BIGINT UNSIGNED NOT NULL REFERENCES distributors(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'submitted', 'approved', 'committed', 'partially_received', 'received', 'cancelled') NOT NULL` |
| `owner_approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `committed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `created_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(po_number)`, `I(distributor_id,status)`.

### `purchase_order_lines` — F07

تكلفة شراء أصلية وكميات؛ لا تعديل بعد الالتزام إلا مسار معتمد. Source: `POLine`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `purchase_order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES purchase_orders(id) ON DELETE RESTRICT` |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `ordered_qty` | `INT UNSIGNED NOT NULL` |
| `unit_cost` | `DECIMAL(18,6) NOT NULL` |

Constraints / query indexes: `U(purchase_order_id,sku_id)`, `C(ordered_qty>0)`, `C(unit_cost>=0)`.

### `goods_receipts` — F06/F07

استلام جزئي مادي ودليل. Source: `GoodsReceipt`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `receipt_number` | `VARCHAR(50) NOT NULL` |
| `purchase_order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES purchase_orders(id) ON DELETE RESTRICT` |
| `source_document_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `received_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `received_at` | `DATETIME(6) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'received', 'qc_pending', 'completed', 'disputed') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(receipt_number)`, `I(purchase_order_id,received_at)`.

### `lots` — F06

وحدة مخزون داخلية لكل طبقة استلام؛ رقم المصنع ليس PK. Source: `Lot`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `internal_code` | `VARCHAR(80) NOT NULL` |
| `manufacturer_lot` | `VARCHAR(100) NULL DEFAULT NULL` |
| `expiry_date` | `DATE NULL DEFAULT NULL` |
| `manufactured_date` | `DATE NULL DEFAULT NULL` |
| `blocked` | `BOOLEAN NOT NULL DEFAULT 0` |
| `block_reason` | `VARCHAR(500) NULL DEFAULT NULL` |

Constraints / query indexes: `U(internal_code)`, `I(sku_id,blocked,expiry_date,id)`, `I(sku_id,manufacturer_lot)`, `U(id,sku_id)`.

### `receipt_lines` — F06

كل طبقة استلام لها lot مستقل حتى لو رقم المصنع مكرر. Source: `ReceiptLine`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `goods_receipt_id` | `BIGINT UNSIGNED NOT NULL REFERENCES goods_receipts(id) ON DELETE RESTRICT` |
| `po_line_id` | `BIGINT UNSIGNED NOT NULL REFERENCES purchase_order_lines(id) ON DELETE RESTRICT` |
| `lot_id` | `BIGINT UNSIGNED NOT NULL REFERENCES lots(id) ON DELETE RESTRICT` |
| `received_qty` | `INT UNSIGNED NOT NULL` |
| `unit_cost` | `DECIMAL(18,6) NOT NULL` |
| `accepted_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `rejected_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |

Constraints / query indexes: `U(lot_id)`, `C(received_qty>0)`, `C(accepted_qty+rejected_qty<=received_qty)`, `C(unit_cost>=0)`.

### `stock_balances` — F06

projection لكل lot؛ مخزون فعلي منفصل إلى buckets. Source: `StockBalance`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `lot_id` | `BIGINT UNSIGNED NOT NULL REFERENCES lots(id) ON DELETE RESTRICT` |
| `released_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `quarantine_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `blocked_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `reserved_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(lot_id)`, `C(reserved_qty<=released_qty)`.

### `stock_movements` — F06

دفتر تغييرات buckets المادية immutable. Source: `StockMovement`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `lot_id` | `BIGINT UNSIGNED NOT NULL REFERENCES lots(id) ON DELETE RESTRICT` |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `movement_type` | `VARCHAR(40) NOT NULL` |
| `released_delta` | `BIGINT NOT NULL DEFAULT 0` |
| `quarantine_delta` | `BIGINT NOT NULL DEFAULT 0` |
| `blocked_delta` | `BIGINT NOT NULL DEFAULT 0` |
| `source_type` | `VARCHAR(40) NOT NULL` |
| `source_id` | `BIGINT UNSIGNED NOT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |
| `actor_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `occurred_at` | `DATETIME(6) NOT NULL` |
| `reason` | `VARCHAR(500) NULL DEFAULT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(lot_id,occurred_at,id)`, `I(sku_id,occurred_at,id)`, `I(source_type,source_id)`, `C(released_delta<>0 OR quarantine_delta<>0 OR blocked_delta<>0)`.

### `stock_counts` — F06

جرد أسبوعي، snapshot وتدقيق. Source: `StockCount`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `reference` | `VARCHAR(50) NOT NULL` |
| `counted_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `started_at` | `DATETIME(6) NOT NULL` |
| `completed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('open', 'review', 'closed') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(reference)`.

### `stock_count_lines` — F06

الجرد لكل lot وbucket. Source: `ADD`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `stock_count_id` | `BIGINT UNSIGNED NOT NULL REFERENCES stock_counts(id) ON DELETE RESTRICT` |
| `lot_id` | `BIGINT UNSIGNED NOT NULL REFERENCES lots(id) ON DELETE RESTRICT` |
| `bucket` | `VARCHAR(40) ; CHECK value IN ('released', 'quarantine', 'blocked') NOT NULL` |
| `system_qty` | `INT UNSIGNED NOT NULL` |
| `counted_qty` | `INT UNSIGNED NOT NULL` |
| `recount_qty` | `INT UNSIGNED NULL DEFAULT NULL` |
| `balance_version` | `INT UNSIGNED NOT NULL` |

Constraints / query indexes: `U(stock_count_id,lot_id,bucket)`.

### `stock_adjustments` — F06

تسوية لا أثر قبل موافقة checker مستقل. Source: `StockAdjustment`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `count_line_id` | `BIGINT UNSIGNED NOT NULL REFERENCES stock_count_lines(id) ON DELETE RESTRICT` |
| `quantity_delta` | `BIGINT NOT NULL` |
| `requested_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `checker_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('pending', 'approved', 'rejected', 'posted', 'disputed') NOT NULL` |
| `movement_id` | `BIGINT UNSIGNED NULL REFERENCES stock_movements(id) ON DELETE RESTRICT` |
| `reason` | `VARCHAR(500) NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(movement_id)`, `C(quantity_delta<>0)`.

### `landed_cost_allocations` — F07

مصدر تكلفة direct/shared على طبقة استلام؛ لا فرض معادلة. Source: `LandedCostAllocation`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `receipt_line_id` | `BIGINT UNSIGNED NOT NULL REFERENCES receipt_lines(id) ON DELETE RESTRICT` |
| `cost_type` | `VARCHAR(40) NOT NULL` |
| `amount` | `DECIMAL(18,6) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `allocation_basis` | `VARCHAR(120) NOT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `original_allocation_id` | `BIGINT UNSIGNED NULL REFERENCES landed_cost_allocations(id) ON DELETE RESTRICT` |
| `operation_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(receipt_line_id,cost_type)`, `C(amount<>0)`.

### `operating_hours` — F03

ساعات منشورة، دون منع checkout. Source: `OperatingHours`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `channel` | `VARCHAR(40) NOT NULL` |
| `weekday` | `INT UNSIGNED NOT NULL` |
| `opens_at` | `TIME NULL DEFAULT NULL` |
| `closes_at` | `TIME NULL DEFAULT NULL` |
| `effective_from` | `DATE NOT NULL` |
| `effective_to` | `DATE NULL DEFAULT NULL` |
| `is_closed` | `BOOLEAN NOT NULL` |

Constraints / query indexes: `C(weekday BETWEEN 1 AND 7)`, `I(channel,weekday,effective_from)`.

### `carts` — F03

سلة مسجلة؛ reorder مصدر مرجعي. Source: `Cart`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `customer_id` | `BIGINT UNSIGNED NOT NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `source_order_id` | `BIGINT UNSIGNED NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `state` | `VARCHAR(40) ; CHECK value IN ('draft', 'converted', 'abandoned') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |
| `active_marker` | `TINYINT GENERATED ALWAYS AS (IF(state='draft',1,NULL)) STORED NULL` |

Constraints / query indexes: `U(customer_id,active_marker)`.

### `cart_lines` — F03

SKU واحد بالسلة؛ سعر معروض ليس سعر نهائي. Source: `CartLine`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `cart_id` | `BIGINT UNSIGNED NOT NULL REFERENCES carts(id) ON DELETE CASCADE (draft only)` |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `quantity` | `INT UNSIGNED NOT NULL` |
| `last_seen_unit_price` | `DECIMAL(14,2) NULL DEFAULT NULL` |

Constraints / query indexes: `U(cart_id,sku_id)`, `C(quantity>0)`, `C(last_seen_unit_price IS NULL OR last_seen_unit_price>=0)`.

### `orders` — F04

ثلاثة محاور حالة؛ عقد تجاري بإصدارات. Source: `Order`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_number` | `VARCHAR(50) NOT NULL` |
| `public_id` | `CHAR(26) NOT NULL` |
| `customer_id` | `BIGINT UNSIGNED NOT NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `cart_id` | `BIGINT UNSIGNED NOT NULL REFERENCES carts(id) ON DELETE RESTRICT` |
| `payment_method` | `VARCHAR(40) ; CHECK value IN ('cod', 'online') NOT NULL` |
| `order_state` | `VARCHAR(40) ; CHECK value IN ('created', 'awaiting_payment', 'confirmed', 'picking', 'packed', 'handed_to_carrier', 'delivered', 'cancelled', 'return_to_sender', 'return_in_progress', 'closed', 'exception') NOT NULL` |
| `payment_state` | `VARCHAR(30) NOT NULL` |
| `delivery_state` | `VARCHAR(30) NOT NULL` |
| `confirmed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `self_cancel_until` | `DATETIME(6) NULL DEFAULT NULL` |
| `subtotal` | `DECIMAL(14,2) NOT NULL` |
| `discount_total` | `DECIMAL(14,2) NOT NULL` |
| `tax_total` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `delivery_fee` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `grand_total` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `price_assent_hash` | `CHAR(64) NOT NULL` |
| `price_assented_at` | `DATETIME(6) NOT NULL` |
| `current_revision` | `INT UNSIGNED NOT NULL DEFAULT 1` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(order_number)`, `U(public_id)`, `U(cart_id)`, `I(customer_id,created_at,id)`, `I(order_state,created_at,id)`, `C(subtotal>=0 AND discount_total>=0 AND grand_total>=0)`, `C(tax_total IS NULL OR tax_total>=0)`, `C(delivery_fee IS NULL OR delivery_fee>=0)`.

### `order_addresses` — F03

عنوان لكل طلب، يحفظ الإصدار الأصلي عند تعديل معتمد. Source: `DeliveryAddress`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `revision` | `INT UNSIGNED NOT NULL` |
| `recipient_name` | `VARCHAR(180) NOT NULL` |
| `mobile` | `VARCHAR(20) NOT NULL` |
| `street_details` | `VARCHAR(500) NOT NULL` |
| `region_code` | `VARCHAR(80) NOT NULL` |
| `region_label` | `VARCHAR(180) NULL DEFAULT NULL` |
| `delivery_notes` | `VARCHAR(500) NULL DEFAULT NULL` |

Constraints / query indexes: `U(order_id,revision)`, `C(revision>0)`.

### `order_lines` — F04

إصدارات immutable لبنود الطلب؛ الربط بالحجز والإرجاع. Source: `OrderLine`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `line_key` | `CHAR(26) NOT NULL` |
| `revision` | `INT UNSIGNED NOT NULL` |
| `sku_code_snapshot` | `VARCHAR(80) NOT NULL` |
| `name_ar_snapshot` | `VARCHAR(255) NOT NULL` |
| `name_en_snapshot` | `VARCHAR(255) NOT NULL` |
| `pack_snapshot` | `VARCHAR(180) NOT NULL` |
| `quantity` | `INT UNSIGNED NOT NULL` |
| `unit_price` | `DECIMAL(14,2) NOT NULL` |
| `discount_amount` | `DECIMAL(14,2) NOT NULL` |
| `tax_amount` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `line_total` | `DECIMAL(14,2) NOT NULL` |

Constraints / query indexes: `U(order_id,line_key,revision)`, `I(order_id,revision)`, `C(quantity>0 AND unit_price>=0 AND discount_amount>=0 AND line_total>=0)`.

### `order_amendments` — F04

طلب وتقييم وموافقة العميل وأثر مالي وإصدارات كاملة. Source: `OrderAmendment`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `base_revision` | `INT UNSIGNED NOT NULL` |
| `applied_revision` | `INT UNSIGNED NULL DEFAULT NULL` |
| `request_payload` | `JSON NOT NULL` |
| `before_snapshot` | `JSON NULL DEFAULT NULL` |
| `after_snapshot` | `JSON NULL DEFAULT NULL` |
| `requested_by_customer_id` | `BIGINT UNSIGNED NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `requested_by_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `customer_assent_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `assent_evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `assessment` | `TEXT NULL DEFAULT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('requested', 'review', 'awaiting_assent', 'approved', 'rejected', 'applied') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `I(order_id,status)`.

### `reservations` — F03

allocation لكل order line وlot، hold/commit/consume منفصلة. Source: `Reservation`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_line_id` | `BIGINT UNSIGNED NOT NULL REFERENCES order_lines(id) ON DELETE RESTRICT` |
| `lot_id` | `BIGINT UNSIGNED NOT NULL REFERENCES lots(id) ON DELETE RESTRICT` |
| `quantity` | `INT UNSIGNED NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('held', 'committed', 'consumed', 'released', 'exception') NOT NULL` |
| `expires_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `committed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `released_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(status,expires_at,id)`, `I(lot_id,status)`, `I(order_line_id,status)`, `C(quantity>0)`.

### `pick_packs` — F05

تجهيز واحد مع سجل إعادة مراجعة. Source: `PickPack`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `operator_id` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('picking', 'exception', 'packed', 'validated') NOT NULL` |
| `validated_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(order_id)`.

### `pick_pack_lines` — F05

الـlot الفعلي وتكلفته وقت تخصيصه. Source: `ADD`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `pick_pack_id` | `BIGINT UNSIGNED NOT NULL REFERENCES pick_packs(id) ON DELETE RESTRICT` |
| `reservation_id` | `BIGINT UNSIGNED NOT NULL REFERENCES reservations(id) ON DELETE RESTRICT` |
| `quantity` | `INT UNSIGNED NOT NULL` |
| `unit_landed_cost` | `DECIMAL(18,6) NULL DEFAULT NULL` |

Constraints / query indexes: `U(reservation_id)`, `C(quantity>0)`, `C(unit_landed_cost IS NULL OR unit_landed_cost>=0)`.

### `shipments` — F05

شحنة موحدة لكل طلب؛ RTS لنفس الشحنة. Source: `Shipment`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `shipment_number` | `VARCHAR(50) NOT NULL` |
| `carrier_code` | `VARCHAR(60) NULL DEFAULT NULL` |
| `carrier_reference` | `VARCHAR(150) NULL DEFAULT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('ready', 'handed_over', 'in_delivery', 'delivered', 'rts_pending', 'rts_received') NOT NULL` |
| `handover_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `final_outcome` | `VARCHAR(30) NULL DEFAULT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(order_id)`, `U(shipment_number)`, `U(operation_key)`, `U(carrier_code,carrier_reference)`.

### `notification_events` — F13

سجل إرسال durable، إثبات إخطار مستقل عن push. Source: `NotificationEvent`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `customer_id` | `BIGINT UNSIGNED NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `event_type` | `VARCHAR(40) NOT NULL` |
| `channel` | `VARCHAR(30) NULL DEFAULT NULL` |
| `source_type` | `VARCHAR(40) NOT NULL` |
| `source_id` | `BIGINT UNSIGNED NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('pending', 'processing', 'sent', 'failed', 'unknown') NOT NULL` |
| `dedupe_key` | `VARCHAR(120) NOT NULL` |
| `sent_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `provider_reference` | `VARCHAR(150) NULL DEFAULT NULL` |

Constraints / query indexes: `U(dedupe_key)`, `I(status,created_at)`, `I(source_type,source_id)`.

### `delivery_attempts` — F05

حد محاولتين ودليل إخطار قبل الثانية. Source: `DeliveryAttempt`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `shipment_id` | `BIGINT UNSIGNED NOT NULL REFERENCES shipments(id) ON DELETE RESTRICT` |
| `attempt_number` | `INT UNSIGNED NOT NULL` |
| `attempted_at` | `DATETIME(6) NOT NULL` |
| `result` | `VARCHAR(30) NOT NULL` |
| `reason` | `VARCHAR(500) NULL DEFAULT NULL` |
| `pre_notice_event_id` | `BIGINT UNSIGNED NULL REFERENCES notification_events(id) ON DELETE RESTRICT` |
| `evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |

Constraints / query indexes: `U(shipment_id,attempt_number)`, `C(attempt_number IN (1,2))`.

### `payment_attempts` — F08

طلب دفع مقيد ونتيجة PSP مستقلة. Source: `PaymentAttempt`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `order_id` | `BIGINT UNSIGNED NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `provider_code` | `VARCHAR(60) NOT NULL` |
| `merchant_scope` | `VARCHAR(80) NOT NULL` |
| `provider_reference` | `VARCHAR(150) NULL DEFAULT NULL` |
| `idempotency_key` | `VARCHAR(120) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('initiated', 'pending', 'succeeded', 'failed', 'unknown') NOT NULL` |
| `requested_amount` | `DECIMAL(14,2) NOT NULL` |
| `confirmed_amount` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `initiated_at` | `DATETIME(6) NOT NULL` |
| `confirmed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `provider_status` | `VARCHAR(80) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(provider_code,merchant_scope,idempotency_key)`, `U(provider_code,merchant_scope,provider_reference)`, `I(order_id,status)`, `C(requested_amount>0)`, `C(confirmed_amount IS NULL OR confirmed_amount>=0)`.

### `provider_webhooks` — F08

inbox متين بعد التحقق من التوقيع. Source: `ProviderWebhook`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `provider_code` | `VARCHAR(60) NOT NULL` |
| `merchant_scope` | `VARCHAR(80) NOT NULL` |
| `event_id` | `VARCHAR(180) NOT NULL` |
| `payload_hash` | `CHAR(64) NOT NULL` |
| `safe_payload` | `JSON NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('received', 'processing', 'processed', 'failed', 'conflict') NOT NULL` |
| `received_at` | `DATETIME(6) NOT NULL` |
| `processed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `payment_attempt_id` | `BIGINT UNSIGNED NULL REFERENCES payment_attempts(id) ON DELETE RESTRICT` |
| `error_code` | `VARCHAR(80) NULL DEFAULT NULL` |

Constraints / query indexes: `U(provider_code,merchant_scope,event_id)`, `I(status,received_at,id)`.

### `cod_collections` — F08

واقعة تحصيل carrier منفصلة عن النقد بالشركة. Source: `CODCollection`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `shipment_id` | `BIGINT UNSIGNED NOT NULL REFERENCES shipments(id) ON DELETE RESTRICT` |
| `gross_collected` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `collected_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `remittance_due_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('pending', 'collected', 'disputed') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(shipment_id)`, `C(gross_collected IS NULL OR gross_collected>=0)`.

### `settlements` — F08

كشف PSP/carrier gross/fees/net وليس إثبات وصول المال وحده. Source: `Settlement`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `provider_type` | `VARCHAR(40) ; CHECK value IN ('psp', 'courier') NOT NULL` |
| `provider_code` | `VARCHAR(60) NOT NULL` |
| `merchant_scope` | `VARCHAR(80) NOT NULL` |
| `reference` | `VARCHAR(150) NOT NULL` |
| `gross_amount` | `DECIMAL(14,2) NOT NULL` |
| `allowed_fee_amount` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `reported_net_amount` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `due_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('open', 'verified', 'disputed') NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(provider_type,provider_code,merchant_scope,reference)`.

### `settlement_lines` — F08

تخصيص على واقعة مالية، يدعم جزئيات. Source: `ADD`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `settlement_id` | `BIGINT UNSIGNED NOT NULL REFERENCES settlements(id) ON DELETE RESTRICT` |
| `finance_entry_id` | `BIGINT UNSIGNED NOT NULL REFERENCES finance_entries(id) ON DELETE RESTRICT` |
| `gross_amount` | `DECIMAL(14,2) NOT NULL` |
| `allowed_fee` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `reported_net` | `DECIMAL(14,2) NOT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(settlement_id,finance_entry_id)`.

### `company_receipts` — F08

حقيقة قبض الشركة من بنك/نقد وليس carrier collection. Source: `ADD`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `reference` | `VARCHAR(120) NOT NULL` |
| `received_at` | `DATETIME(6) NOT NULL` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `receipt_method` | `VARCHAR(40) NOT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `recorded_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |

Constraints / query indexes: `U(reference)`, `C(amount>0)`.

### `receipt_allocations` — F08

ربط قبض مثبت بتسوية جزئية؛ المتبقي suspense. Source: `ADD`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `company_receipt_id` | `BIGINT UNSIGNED NOT NULL REFERENCES company_receipts(id) ON DELETE RESTRICT` |
| `settlement_id` | `BIGINT UNSIGNED NOT NULL REFERENCES settlements(id) ON DELETE RESTRICT` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(settlement_id)`, `C(amount>0)`.

### `unapplied_receipts` — F08

مبالغ غير مخصصة أو زائدة/يتيمة. Source: `UnappliedReceipt`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `payment_attempt_id` | `BIGINT UNSIGNED NULL REFERENCES payment_attempts(id) ON DELETE RESTRICT` |
| `company_receipt_id` | `BIGINT UNSIGNED NULL REFERENCES company_receipts(id) ON DELETE RESTRICT` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `reason` | `VARCHAR(40) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('open', 'investigating', 'resolved') NOT NULL` |
| `received_at` | `DATETIME(6) NOT NULL` |
| `resolution_approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `resolution_reference` | `VARCHAR(255) NULL DEFAULT NULL` |
| `resolved_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(operation_key)`, `C(amount>0)`.

### `chargebacks` — F08

نزاع principal/fee ومواعيد وأدلة. Source: `Chargeback`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `payment_attempt_id` | `BIGINT UNSIGNED NOT NULL REFERENCES payment_attempts(id) ON DELETE RESTRICT` |
| `provider_dispute_ref` | `VARCHAR(150) NOT NULL` |
| `principal_amount` | `DECIMAL(14,2) NOT NULL` |
| `fee_amount` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `status` | `VARCHAR(30) NOT NULL` |
| `opened_at` | `DATETIME(6) NOT NULL` |
| `response_due_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `resolved_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `outcome` | `VARCHAR(40) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(payment_attempt_id,provider_dispute_ref)`, `C(principal_amount>0)`.

### `finance_entries` — F08

دفتر وقائع مالية تشغيلية، ليس GL محاسبي كامل. Source: `FinanceEntry`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `entry_type` | `VARCHAR(40) NOT NULL` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `direction` | `VARCHAR(40) ; CHECK value IN ('increase', 'decrease') NOT NULL` |
| `source_type` | `VARCHAR(40) NOT NULL` |
| `source_id` | `BIGINT UNSIGNED NOT NULL` |
| `original_entry_id` | `BIGINT UNSIGNED NULL REFERENCES finance_entries(id) ON DELETE RESTRICT` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `posted_at` | `DATETIME(6) NOT NULL` |
| `actor_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `operation_key` | `VARCHAR(120) NOT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `reason` | `VARCHAR(500) NULL DEFAULT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(source_type,source_id)`, `I(posted_at,id)`, `C(amount>0)`.

### `reconciliations` — F08

يومية وأسبوعية مع إصدارات مراجعة ودليل. Source: `Reconciliation`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `period_type` | `VARCHAR(40) ; CHECK value IN ('daily', 'weekly') NOT NULL` |
| `period_start` | `DATE NOT NULL` |
| `period_end` | `DATE NOT NULL` |
| `revision` | `INT UNSIGNED NOT NULL` |
| `prepared_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `approved_by` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'submitted', 'approved', 'reopened') NOT NULL` |
| `prepared_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `approved_at` | `DATETIME(6) NULL DEFAULT NULL` |

Constraints / query indexes: `U(period_type,period_start,period_end,revision)`, `C(period_end>=period_start)`.

### `reconciliation_lines` — F08

مطابقة تفصيلية لواقعة أو فرق مع دليل. Source: `ADD`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `reconciliation_id` | `BIGINT UNSIGNED NOT NULL REFERENCES reconciliations(id) ON DELETE RESTRICT` |
| `finance_entry_id` | `BIGINT UNSIGNED NOT NULL REFERENCES finance_entries(id) ON DELETE RESTRICT` |
| `expected_amount` | `DECIMAL(14,2) NOT NULL` |
| `actual_amount` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `variance_amount` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `match_status` | `VARCHAR(40) ; CHECK value IN ('matched', 'unmatched', 'variance', 'unknown') NOT NULL` |

Constraints / query indexes: `U(reconciliation_id,finance_entry_id)`.

### `finance_variances` — F08

فرق وتحقيق وتصعيد وتسوية موثقة. Source: `FinanceVariance`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `reconciliation_line_id` | `BIGINT UNSIGNED NOT NULL REFERENCES reconciliation_lines(id) ON DELETE RESTRICT` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `description` | `VARCHAR(500) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('open', 'investigating', 'escalated', 'resolved', 'closed') NOT NULL` |
| `discovered_at` | `DATETIME(6) NOT NULL` |
| `escalated_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `resolved_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `resolution_entry_id` | `BIGINT UNSIGNED NULL REFERENCES finance_entries(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `I(status,discovered_at)`.

### `return_policies` — F09

قواعد draft دون افتراض المدة أو الأهلية. Source: `ReturnPolicy`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `buyer_class` | `VARCHAR(80) NULL DEFAULT NULL` |
| `category_id` | `BIGINT UNSIGNED NULL REFERENCES categories(id) ON DELETE RESTRICT` |
| `package_condition` | `VARCHAR(60) NULL DEFAULT NULL` |
| `reason_code` | `VARCHAR(60) NULL DEFAULT NULL` |
| `window_days` | `INT UNSIGNED NULL DEFAULT NULL` |
| `legal_evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'active', 'retired') NOT NULL` |
| `effective_from` | `DATE NULL DEFAULT NULL` |
| `effective_to` | `DATE NULL DEFAULT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / indexes: PK and FK indexes only.

### `return_cases` — F09

مرتجع مستقل عن رد المال. Source: `ReturnCase`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `return_number` | `VARCHAR(50) NOT NULL` |
| `public_id` | `CHAR(26) NOT NULL` |
| `order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `intake_kind` | `VARCHAR(40) ; CHECK value IN ('customer_return', 'rts') NOT NULL` |
| `reason_code` | `VARCHAR(60) NOT NULL` |
| `policy_id` | `BIGINT UNSIGNED NULL REFERENCES return_policies(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('requested', 'eligibility_review', 'approved', 'rejected', 'arrived_quarantine', 'qc_pending', 'qc_disposition', 'closed') NOT NULL` |
| `arrived_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(return_number)`, `U(public_id)`, `I(order_id,status)`.

### `return_lines` — F09

ربط الكمية بمصدر pick/lot؛ تحقق مجموع المرتجع. Source: `ADD`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `return_case_id` | `BIGINT UNSIGNED NOT NULL REFERENCES return_cases(id) ON DELETE RESTRICT` |
| `pick_pack_line_id` | `BIGINT UNSIGNED NOT NULL REFERENCES pick_pack_lines(id) ON DELETE RESTRICT` |
| `requested_qty` | `INT UNSIGNED NOT NULL` |
| `received_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `released_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `disposition` | `VARCHAR(30) NULL DEFAULT NULL` |

Constraints / query indexes: `U(return_case_id,pick_pack_line_id)`, `C(requested_qty>0 AND received_qty<=requested_qty AND released_qty<=received_qty)`.

### `qc_records` — F06/F09

دليل فحص محدد الكمية والسبب؛ لخط استلام أو مرتجع. Source: `QCRecord`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `receipt_line_id` | `BIGINT UNSIGNED NULL REFERENCES receipt_lines(id) ON DELETE RESTRICT` |
| `return_line_id` | `BIGINT UNSIGNED NULL REFERENCES return_lines(id) ON DELETE RESTRICT` |
| `quantity` | `INT UNSIGNED NOT NULL` |
| `result` | `VARCHAR(40) ; CHECK value IN ('release', 'reject', 'block') NOT NULL` |
| `reason` | `VARCHAR(500) NULL DEFAULT NULL` |
| `inspected_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `inspected_at` | `DATETIME(6) NOT NULL` |
| `operation_key` | `VARCHAR(120) NOT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |

Constraints / query indexes: `U(operation_key)`, `C(quantity>0)`.

### `refunds` — F09

اقتراح ثم اعتماد ثم التنفيذ؛ المصدر online أو COD أو suspense. Source: `Refund`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `refund_reference` | `VARCHAR(80) NOT NULL` |
| `order_id` | `BIGINT UNSIGNED NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `return_case_id` | `BIGINT UNSIGNED NULL REFERENCES return_cases(id) ON DELETE RESTRICT` |
| `original_payment_attempt_id` | `BIGINT UNSIGNED NULL REFERENCES payment_attempts(id) ON DELETE RESTRICT` |
| `original_cod_collection_id` | `BIGINT UNSIGNED NULL REFERENCES cod_collections(id) ON DELETE RESTRICT` |
| `unapplied_receipt_id` | `BIGINT UNSIGNED NULL REFERENCES unapplied_receipts(id) ON DELETE RESTRICT` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `reason` | `VARCHAR(500) NOT NULL` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('proposed', 'owner_approved', 'submitted', 'pending', 'unknown', 'failed', 'confirmed_completed', 'rejected') NOT NULL` |
| `idempotency_key` | `VARCHAR(120) NOT NULL` |
| `payout_route` | `VARCHAR(40) NULL DEFAULT NULL` |
| `completed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(refund_reference)`, `U(idempotency_key)`, `C(amount>0)`.

### `refund_attempts` — F09/F08

retry خارجي منفصل عن طلب refund؛ يحتفظ بكل نتيجة. Source: `ADD`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `refund_id` | `BIGINT UNSIGNED NOT NULL REFERENCES refunds(id) ON DELETE RESTRICT` |
| `attempt_no` | `INT UNSIGNED NOT NULL` |
| `provider_code` | `VARCHAR(60) NOT NULL` |
| `merchant_scope` | `VARCHAR(80) NOT NULL` |
| `provider_reference` | `VARCHAR(150) NULL DEFAULT NULL` |
| `external_key` | `VARCHAR(120) NOT NULL` |
| `state` | `VARCHAR(40) ; CHECK value IN ('initiated', 'pending', 'unknown', 'failed', 'succeeded') NOT NULL` |
| `submitted_at` | `DATETIME(6) NOT NULL` |
| `resolved_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |

Constraints / query indexes: `U(refund_id,attempt_no)`, `U(provider_code,merchant_scope,external_key)`, `U(provider_code,merchant_scope,provider_reference)`.

### `distributor_claims` — F09

نزاع/إرجاع للموزع مستقل من العميل. Source: `DistributorClaim`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `claim_reference` | `VARCHAR(80) NOT NULL` |
| `distributor_id` | `BIGINT UNSIGNED NOT NULL REFERENCES distributors(id) ON DELETE RESTRICT` |
| `purchase_order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES purchase_orders(id) ON DELETE RESTRICT` |
| `return_case_id` | `BIGINT UNSIGNED NULL REFERENCES return_cases(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(30) NOT NULL` |
| `submitted_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `disputed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `due_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `closed_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(claim_reference)`, `I(distributor_id,status)`.

### `distributor_claim_lines` — F09

تفاصيل صنف/طبقة وكمية وcredit دون خلط بالعميل. Source: `ADD`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `claim_id` | `BIGINT UNSIGNED NOT NULL REFERENCES distributor_claims(id) ON DELETE RESTRICT` |
| `receipt_line_id` | `BIGINT UNSIGNED NOT NULL REFERENCES receipt_lines(id) ON DELETE RESTRICT` |
| `quantity` | `INT UNSIGNED NOT NULL` |
| `returned_qty` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `requested_credit` | `DECIMAL(14,2) NULL DEFAULT NULL` |

Constraints / query indexes: `U(claim_id,receipt_line_id)`, `C(quantity>0 AND returned_qty<=quantity)`.

### `credit_notes` — F09

ائتمان موزع مثبت ومنفصل عن استرداد العميل. Source: `CreditNote`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `claim_id` | `BIGINT UNSIGNED NOT NULL REFERENCES distributor_claims(id) ON DELETE RESTRICT` |
| `reference` | `VARCHAR(100) NOT NULL` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `issued_at` | `DATE NOT NULL` |
| `verified_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `verified_by` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |

Constraints / query indexes: `U(claim_id,reference)`, `C(amount>0)`.

### `price_changes` — F10

مسودة ثم موافقة على إصدار ومبلغ قبل التفعيل. Source: `PriceChange`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `old_price` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `new_price` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'submitted', 'approved', 'activated', 'rejected') NOT NULL` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `effective_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `created_by` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `I(sku_id,status,effective_at)`, `C(new_price>=0)`.

### `bundles` — F10

draft فقط DG-04. Source: `Bundle`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `code` | `VARCHAR(60) NOT NULL` |
| `name_ar` | `VARCHAR(180) NOT NULL` |
| `name_en` | `VARCHAR(180) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'submitted', 'approved', 'active', 'retired') NOT NULL` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(code)`.

### `bundle_lines` — F10

مكونات draft؛ لا allocation policy مفترضة. Source: `BundleLine`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `bundle_id` | `BIGINT UNSIGNED NOT NULL REFERENCES bundles(id) ON DELETE RESTRICT` |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `quantity` | `INT UNSIGNED NOT NULL` |

Constraints / query indexes: `U(bundle_id,sku_id)`, `C(quantity>0)`.

### `campaigns` — F10

draft فقط؛ لا تفعيل أو حساب حتى DG-04. Source: `Campaign`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `code` | `VARCHAR(60) NOT NULL` |
| `name_ar` | `VARCHAR(180) NOT NULL` |
| `name_en` | `VARCHAR(180) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('draft', 'submitted', 'approved', 'active', 'retired') NOT NULL` |
| `starts_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `ends_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(code)`.

### `shipment_costs` — F11

تكلفة مثبتة/غير معروفة؛ نوع وواقعة. Source: `LogisticsCost`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `shipment_id` | `BIGINT UNSIGNED NOT NULL REFERENCES shipments(id) ON DELETE RESTRICT` |
| `delivery_attempt_id` | `BIGINT UNSIGNED NULL REFERENCES delivery_attempts(id) ON DELETE RESTRICT` |
| `cost_type` | `VARCHAR(40) NOT NULL` |
| `amount` | `DECIMAL(14,2) NULL DEFAULT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `operation_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(shipment_id,cost_type)`.

### `operating_expenses` — F11

مصاريف ثابتة ومتغيرة غير ممثلة بمصدر آخر؛ DG-05. Source: `ADD`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `expense_type` | `VARCHAR(40) NOT NULL` |
| `classification` | `VARCHAR(40) ; CHECK value IN ('fixed', 'variable', 'unclassified') NOT NULL` |
| `order_id` | `BIGINT UNSIGNED NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `amount` | `DECIMAL(14,2) NOT NULL` |
| `currency` | `CHAR(3) ; CHECK value = 'EGP' NOT NULL DEFAULT 'EGP'` |
| `incurred_on` | `DATE NOT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `operation_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `C(amount>0)`.

### `admin_alerts` — F13

تنبيه داخلي stock/expiry مع acknowledgement. Source: `AdminAlert`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `alert_type` | `VARCHAR(30) NOT NULL` |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `lot_id` | `BIGINT UNSIGNED NULL REFERENCES lots(id) ON DELETE RESTRICT` |
| `triggered_at` | `DATETIME(6) NOT NULL` |
| `acknowledged_by` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `acknowledged_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('open', 'acknowledged', 'closed') NOT NULL` |
| `dedupe_key` | `VARCHAR(120) NOT NULL` |

Constraints / query indexes: `U(dedupe_key)`, `I(alert_type,status,triggered_at)`.

### `restock_interests` — F02

اهتمام غير ملزم؛ لا cart أو payment؛ DEP-023. Source: `RestockInterest`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `sku_id` | `BIGINT UNSIGNED NOT NULL REFERENCES skus(id) ON DELETE RESTRICT` |
| `customer_id` | `BIGINT UNSIGNED NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `consent_reference` | `VARCHAR(255) NULL DEFAULT NULL` |
| `submitted_at` | `DATETIME(6) NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('active', 'withdrawn', 'closed') NOT NULL` |

Constraints / query indexes: `I(sku_id,status)`.

### `push_subscriptions` — F13

اختياري، encrypted token مع fingerprint، integration gate. Source: `PushSubscription`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `customer_id` | `BIGINT UNSIGNED NOT NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `token_ciphertext` | `TEXT NOT NULL` |
| `token_fingerprint` | `CHAR(64) NOT NULL` |
| `permission_state` | `VARCHAR(40) ; CHECK value IN ('granted', 'denied', 'revoked') NOT NULL` |
| `revoked_at` | `DATETIME(6) NULL DEFAULT NULL` |

Constraints / query indexes: `U(token_fingerprint)`.

### `cod_review_cases` — F05

مراجعة بشرية بقرار مالك قابل للعكس. Source: `CODReviewCase`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `customer_id` | `BIGINT UNSIGNED NOT NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `incident_evidence_id` | `BIGINT UNSIGNED NOT NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `reason` | `VARCHAR(500) NOT NULL` |
| `approval_id` | `BIGINT UNSIGNED NULL REFERENCES approvals(id) ON DELETE RESTRICT` |
| `status` | `VARCHAR(40) ; CHECK value IN ('open', 'review', 'closed') NOT NULL` |
| `restriction_state` | `VARCHAR(30) NULL DEFAULT NULL` |
| `effective_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `lifted_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `I(customer_id,status)`.

### `support_cases` — F12

طلب خدمة دون تأثير مستقل على المال أو المخزون. Source: `SupportCase`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `case_number` | `VARCHAR(50) NOT NULL` |
| `public_id` | `CHAR(26) NOT NULL` |
| `order_id` | `BIGINT UNSIGNED NOT NULL REFERENCES orders(id) ON DELETE RESTRICT` |
| `customer_id` | `BIGINT UNSIGNED NOT NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `case_type` | `VARCHAR(40) ; CHECK value IN ('complaint', 'cancellation', 'return') NOT NULL` |
| `description` | `TEXT NOT NULL` |
| `state` | `VARCHAR(40) ; CHECK value IN ('open', 'in_review', 'awaiting_customer', 'awaiting_internal', 'resolved', 'closed', 'review_requested') NOT NULL` |
| `assigned_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `linked_action_type` | `VARCHAR(40) NULL DEFAULT NULL` |
| `linked_action_id` | `BIGINT UNSIGNED NULL DEFAULT NULL` |
| `submitted_at` | `DATETIME(6) NOT NULL` |
| `version` | `INT UNSIGNED ; CHECK value >= 1 NOT NULL DEFAULT 1` |

Constraints / query indexes: `U(case_number)`, `U(public_id)`, `I(customer_id,submitted_at)`, `I(state,assigned_admin_id)`.

### `case_events` — F12

تاريخ غير قابل للتعديل؛ رسائل داخلية منفصلة. Source: `CaseEvent`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `case_id` | `BIGINT UNSIGNED NOT NULL REFERENCES support_cases(id) ON DELETE RESTRICT` |
| `actor_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `actor_customer_id` | `BIGINT UNSIGNED NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `event_type` | `VARCHAR(40) NOT NULL` |
| `previous_state` | `VARCHAR(30) NULL DEFAULT NULL` |
| `new_state` | `VARCHAR(30) NULL DEFAULT NULL` |
| `customer_message` | `TEXT NULL DEFAULT NULL` |
| `internal_note` | `TEXT NULL DEFAULT NULL` |
| `reason` | `VARCHAR(500) NULL DEFAULT NULL` |
| `evidence_id` | `BIGINT UNSIGNED NULL REFERENCES document_evidence(id) ON DELETE RESTRICT` |
| `operation_key` | `VARCHAR(120) NOT NULL` |
| `occurred_at` | `DATETIME(6) NOT NULL` |

Constraints / query indexes: `U(operation_key)`, `I(case_id,occurred_at,id)`.

### `audit_events` — F14

append-only للأفعال الحساسة والمرفوضة والـsystem. Source: `AuditEvent`. Lifecycle: append-only; corrections linked, no UPDATE/DELETE in normal runtime؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `actor_type` | `VARCHAR(40) ; CHECK value IN ('admin', 'customer', 'system', 'provider') NOT NULL` |
| `actor_admin_id` | `BIGINT UNSIGNED NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `actor_customer_id` | `BIGINT UNSIGNED NULL REFERENCES customers(id) ON DELETE RESTRICT` |
| `event_type` | `VARCHAR(80) NOT NULL` |
| `subject_type` | `VARCHAR(40) NULL DEFAULT NULL` |
| `subject_id` | `BIGINT UNSIGNED NULL DEFAULT NULL` |
| `correlation_id` | `VARCHAR(120) NOT NULL` |
| `safe_metadata` | `JSON NULL DEFAULT NULL` |
| `occurred_at` | `DATETIME(6) NOT NULL` |

Constraints / query indexes: `I(subject_type,subject_id,occurred_at)`, `I(actor_admin_id,occurred_at)`, `I(event_type,occurred_at)`.

### `security_reviews` — F14

مراجعة يومية وتصعيد موثق. Source: `SecurityReview`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `reviewer_id` | `BIGINT UNSIGNED NOT NULL REFERENCES admin_users(id) ON DELETE RESTRICT` |
| `review_date` | `DATE NOT NULL` |
| `status` | `VARCHAR(40) ; CHECK value IN ('open', 'completed', 'escalated') NOT NULL` |
| `notes` | `TEXT NULL DEFAULT NULL` |
| `suspicious_event_id` | `BIGINT UNSIGNED NULL REFERENCES audit_events(id) ON DELETE RESTRICT` |
| `escalated_at` | `DATETIME(6) NULL DEFAULT NULL` |
| `completed_at` | `DATETIME(6) NULL DEFAULT NULL` |

Constraints / query indexes: `U(reviewer_id,review_date)`.

### `idempotency_records` — F03/F04/F08/F09/F12

حفظ نتيجة العملية المنطقية قبل الاستجابة؛ scope مفصول. Source: `ADD`. Lifecycle: mutable only through guarded commands; preserve posted facts؛ retention: DEP-017 OPEN.

| Column | Physical type / null / default |
|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY |
| `created_at` | DATETIME(6) NOT NULL, supplied by server |
| `updated_at` | DATETIME(6) NOT NULL, supplied by server |
| `actor_scope` | `VARCHAR(100) NOT NULL` |
| `operation` | `VARCHAR(80) NOT NULL` |
| `request_key` | `VARCHAR(120) NOT NULL` |
| `request_hash` | `CHAR(64) NOT NULL` |
| `state` | `VARCHAR(40) ; CHECK value IN ('processing', 'completed') NOT NULL` |
| `result_type` | `VARCHAR(40) NULL DEFAULT NULL` |
| `result_id` | `BIGINT UNSIGNED NULL DEFAULT NULL` |
| `response_status` | `INT UNSIGNED NULL DEFAULT NULL` |
| `safe_result` | `JSON NULL DEFAULT NULL` |

Constraints / query indexes: `U(actor_scope,operation,request_key)`.


### Framework infrastructure (not business entity count)

Use version-pinned Laravel/Sanctum stock migrations for database queue `jobs`, `failed_jobs`, optional `job_batches` only if actually used, DB sessions if selected, `personal_access_tokens` for approved mobile authentication, cache/cache_locks if database-backed locks needed, password reset records only after DEP-022 recovery decision. Do not duplicate framework token hashes or sessions in business tables. Ensure polymorphic token identity maps to distinct authorized principal types. No Redis required. Exact columns follow chosen Laravel version and must be reviewed in S03. Auth mechanism remains OPEN, password_hash nullable until chosen, disabled/no-login if missing credential. Never treat factor enrollment as current-session MFA proof.

### Physical ERD — generated from declared FK list

The full FK diagram follows; dashed/optional not implied beyond null/unique markers. The two derived/deferred candidates have no initial business tables. Generic source references intentionally omitted from FK graph; their guards follow.

```mermaid
erDiagram

    customers ||--o{ buyer_eligibilities : customer_id
    document_evidence o|--o{ buyer_eligibilities : evidence_id
    admin_users o|--o{ buyer_eligibilities : verified_by
    admin_users ||--o{ admin_role_assignments : admin_user_id
    admin_roles ||--o{ admin_role_assignments : role_id
    admin_users ||--o{ admin_role_assignments : assigned_by
    admin_users o|--o{ admin_role_assignments : revoked_by
    admin_users ||--o{ auth_factors : admin_user_id
    categories o|--o{ categories : parent_id
    categories ||--o{ skus : category_id
    admin_users o|--o{ document_evidence : provided_by_admin_id
    customers o|--o{ document_evidence : provided_by_customer_id
    skus ||--o{ product_documents : sku_id
    document_evidence ||--o{ product_documents : document_id
    admin_users o|--o{ product_documents : reviewed_by
    skus ||--o{ sku_media : sku_id
    skus ||--o{ sku_eligibility_rules : sku_id
    document_evidence ||--o{ sku_eligibility_rules : evidence_id
    admin_users ||--o{ approvals : approver_id
    admin_users o|--o{ approvals : requested_by
    document_evidence o|--o{ distributors : terms_document_id
    distributors ||--o{ distributor_quotes : distributor_id
    skus ||--o{ distributor_quotes : sku_id
    document_evidence o|--o{ distributor_quotes : terms_document_id
    document_evidence o|--o{ distributor_quotes : quality_document_id
    distributors ||--o{ purchase_orders : distributor_id
    approvals o|--o{ purchase_orders : owner_approval_id
    admin_users ||--o{ purchase_orders : created_by
    purchase_orders ||--o{ purchase_order_lines : purchase_order_id
    skus ||--o{ purchase_order_lines : sku_id
    purchase_orders ||--o{ goods_receipts : purchase_order_id
    document_evidence ||--o{ goods_receipts : source_document_id
    admin_users ||--o{ goods_receipts : received_by
    skus ||--o{ lots : sku_id
    goods_receipts ||--o{ receipt_lines : goods_receipt_id
    purchase_order_lines ||--o{ receipt_lines : po_line_id
    lots ||--o| receipt_lines : lot_id
    lots ||--o| stock_balances : lot_id
    lots ||--o{ stock_movements : lot_id
    skus ||--o{ stock_movements : sku_id
    admin_users o|--o{ stock_movements : actor_admin_id
    admin_users ||--o{ stock_counts : counted_by
    stock_counts ||--o{ stock_count_lines : stock_count_id
    lots ||--o{ stock_count_lines : lot_id
    stock_count_lines ||--o{ stock_adjustments : count_line_id
    admin_users ||--o{ stock_adjustments : requested_by
    admin_users o|--o{ stock_adjustments : checker_id
    approvals o|--o{ stock_adjustments : approval_id
    stock_movements o|--o| stock_adjustments : movement_id
    receipt_lines ||--o{ landed_cost_allocations : receipt_line_id
    document_evidence ||--o{ landed_cost_allocations : evidence_id
    landed_cost_allocations o|--o{ landed_cost_allocations : original_allocation_id
    customers ||--o{ carts : customer_id
    orders o|--o{ carts : source_order_id
    carts ||--o{ cart_lines : cart_id
    skus ||--o{ cart_lines : sku_id
    customers ||--o{ orders : customer_id
    carts ||--o| orders : cart_id
    orders ||--o{ order_addresses : order_id
    orders ||--o{ order_lines : order_id
    skus ||--o{ order_lines : sku_id
    orders ||--o{ order_amendments : order_id
    customers o|--o{ order_amendments : requested_by_customer_id
    admin_users o|--o{ order_amendments : requested_by_admin_id
    document_evidence o|--o{ order_amendments : assent_evidence_id
    approvals o|--o{ order_amendments : approval_id
    order_lines ||--o{ reservations : order_line_id
    lots ||--o{ reservations : lot_id
    orders ||--o| pick_packs : order_id
    admin_users ||--o{ pick_packs : operator_id
    pick_packs ||--o{ pick_pack_lines : pick_pack_id
    reservations ||--o| pick_pack_lines : reservation_id
    orders ||--o| shipments : order_id
    customers o|--o{ notification_events : customer_id
    admin_users o|--o{ notification_events : admin_id
    document_evidence o|--o{ notification_events : evidence_id
    shipments ||--o{ delivery_attempts : shipment_id
    notification_events o|--o{ delivery_attempts : pre_notice_event_id
    document_evidence ||--o{ delivery_attempts : evidence_id
    orders o|--o{ payment_attempts : order_id
    document_evidence o|--o{ payment_attempts : evidence_id
    payment_attempts o|--o{ provider_webhooks : payment_attempt_id
    shipments ||--o| cod_collections : shipment_id
    document_evidence o|--o{ cod_collections : evidence_id
    document_evidence ||--o{ settlements : evidence_id
    settlements ||--o{ settlement_lines : settlement_id
    finance_entries ||--o{ settlement_lines : finance_entry_id
    document_evidence ||--o{ company_receipts : evidence_id
    admin_users ||--o{ company_receipts : recorded_by
    company_receipts ||--o{ receipt_allocations : company_receipt_id
    settlements ||--o{ receipt_allocations : settlement_id
    payment_attempts o|--o{ unapplied_receipts : payment_attempt_id
    company_receipts o|--o{ unapplied_receipts : company_receipt_id
    approvals o|--o{ unapplied_receipts : resolution_approval_id
    payment_attempts ||--o{ chargebacks : payment_attempt_id
    document_evidence o|--o{ chargebacks : evidence_id
    finance_entries o|--o{ finance_entries : original_entry_id
    approvals o|--o{ finance_entries : approval_id
    admin_users o|--o{ finance_entries : actor_admin_id
    document_evidence o|--o{ finance_entries : evidence_id
    admin_users ||--o{ reconciliations : prepared_by
    admin_users o|--o{ reconciliations : approved_by
    approvals o|--o{ reconciliations : approval_id
    document_evidence o|--o{ reconciliations : evidence_id
    reconciliations ||--o{ reconciliation_lines : reconciliation_id
    finance_entries ||--o{ reconciliation_lines : finance_entry_id
    document_evidence o|--o{ reconciliation_lines : evidence_id
    reconciliation_lines ||--o{ finance_variances : reconciliation_line_id
    approvals o|--o{ finance_variances : approval_id
    finance_entries o|--o{ finance_variances : resolution_entry_id
    categories o|--o{ return_policies : category_id
    document_evidence o|--o{ return_policies : legal_evidence_id
    orders ||--o{ return_cases : order_id
    return_policies o|--o{ return_cases : policy_id
    document_evidence o|--o{ return_cases : evidence_id
    return_cases ||--o{ return_lines : return_case_id
    pick_pack_lines ||--o{ return_lines : pick_pack_line_id
    receipt_lines o|--o{ qc_records : receipt_line_id
    return_lines o|--o{ qc_records : return_line_id
    admin_users ||--o{ qc_records : inspected_by
    document_evidence o|--o{ qc_records : evidence_id
    orders o|--o{ refunds : order_id
    return_cases o|--o{ refunds : return_case_id
    payment_attempts o|--o{ refunds : original_payment_attempt_id
    cod_collections o|--o{ refunds : original_cod_collection_id
    unapplied_receipts o|--o{ refunds : unapplied_receipt_id
    approvals o|--o{ refunds : approval_id
    document_evidence o|--o{ refunds : evidence_id
    refunds ||--o{ refund_attempts : refund_id
    document_evidence o|--o{ refund_attempts : evidence_id
    distributors ||--o{ distributor_claims : distributor_id
    purchase_orders ||--o{ distributor_claims : purchase_order_id
    return_cases o|--o{ distributor_claims : return_case_id
    document_evidence o|--o{ distributor_claims : evidence_id
    distributor_claims ||--o{ distributor_claim_lines : claim_id
    receipt_lines ||--o{ distributor_claim_lines : receipt_line_id
    distributor_claims ||--o{ credit_notes : claim_id
    admin_users o|--o{ credit_notes : verified_by
    document_evidence ||--o{ credit_notes : evidence_id
    skus ||--o{ price_changes : sku_id
    approvals o|--o{ price_changes : approval_id
    admin_users ||--o{ price_changes : created_by
    approvals o|--o{ bundles : approval_id
    bundles ||--o{ bundle_lines : bundle_id
    skus ||--o{ bundle_lines : sku_id
    approvals o|--o{ campaigns : approval_id
    shipments ||--o{ shipment_costs : shipment_id
    delivery_attempts o|--o{ shipment_costs : delivery_attempt_id
    document_evidence o|--o{ shipment_costs : evidence_id
    orders o|--o{ operating_expenses : order_id
    document_evidence ||--o{ operating_expenses : evidence_id
    skus ||--o{ admin_alerts : sku_id
    lots o|--o{ admin_alerts : lot_id
    admin_users o|--o{ admin_alerts : acknowledged_by
    skus ||--o{ restock_interests : sku_id
    customers o|--o{ restock_interests : customer_id
    customers ||--o{ push_subscriptions : customer_id
    customers ||--o{ cod_review_cases : customer_id
    document_evidence ||--o{ cod_review_cases : incident_evidence_id
    approvals o|--o{ cod_review_cases : approval_id
    orders ||--o{ support_cases : order_id
    customers ||--o{ support_cases : customer_id
    admin_users o|--o{ support_cases : assigned_admin_id
    support_cases ||--o{ case_events : case_id
    admin_users o|--o{ case_events : actor_admin_id
    customers o|--o{ case_events : actor_customer_id
    document_evidence o|--o{ case_events : evidence_id
    admin_users o|--o{ audit_events : actor_admin_id
    customers o|--o{ audit_events : actor_customer_id
    admin_users ||--o{ security_reviews : reviewer_id
    audit_events o|--o{ security_reviews : suspicious_event_id
```


## 5. Integrity and transactional contracts (normative proposed rules)

### 5.1 Locking, retries and durable effect

Use short `DB::transaction`, indexed `lockForUpdate` or conditional atomic updates. All writers obey the same order: scoped idempotency row → customer/cart or existing order aggregate → related financial/PO aggregate if needed (stable ID order) → SKU ascending → lot/balance ascending numeric ID → reservation/pick/return/receipt detail ascending → append movements/finance/audit. FEFO selection by expiry is distinct from lock acquisition order. Inventory-only writers start SKU then lot; never acquire order lock after SKU. Payment/refund/expiry jobs resolve IDs without locking then acquire order first (if exists) and re-read current state; orphan attempts lock payment root. Finance allocations spanning sources lock source roots ascending before settlement/reconciliation target, no reverse path; finalize per-operation lock map in S03 and test. Do not use nonlocking snapshot reads for current guards; MySQL default RR candidate. No external calls while holding locks. Retry entire transaction on deadlock/timeout after rollback, bounded retry (initial candidate max 3 attempts with jitter; not business SLA); no external charge in retry closure. Check affected rows and versions. On stale conflict return safe 409 candidate. Audit success atomically; denial/rollback audit via separate safe transaction. No phantom reliance: SKU row guards concurrent lot creation; source aggregate guards cumulative caps.

Idempotency: canonical hash of operation + authenticated scope + normalized business inputs including accepted quote/version. Unique(actor_scope,operation,request_key). Same hash returns same authorized logical result, differing hash conflict; concurrent duplicate waits/re-reads or returns processing, never duplicates. For local operations create row, business effect and result in same transaction; rollback leaves none. Crash after commit before response → same result. Async payment/refund creates durable record before call; external idempotency key stable per attempt. Recheck ownership/permission on replay; don't persist tokens or full PII in safe_result. TTL/retention gated; no removal while replay can affect money/stock. Unique posting keys scoped to business source + effect + allocation/sequence (not random per retry). Provider identity includes merchant scope. Use queue after commit; scheduler scans pending/unknown domain records and verified inbox to recover crash between commit and enqueue. Worker claims by guarded state + lease/recovery strategy in S03; never mark complete merely enqueued. Provider signatures verified on raw bytes per provider; persist safe replayable required fields and hash only after verification; invalid signatures audit without occupying verified event unique key. Different hash for same authenticated event ID → quarantine/conflict, investigate. Dedup does not imply success; processing marks processed atomically with effect. Never log PAN/CVV/secrets.

### 5.2 Inventory and QC

For each internal lot (per receipt layer, even for nontracked SKU), SKU/lot association is immutable; manufacturer_lot repeated across receipts allowed and quarantined across all matching layers if systemic issue. Each stock_balance row unique lot_id and precreated with receipt; all movement SKU must equal lot.sku_id. Physical on hand = released + quarantine + blocked. Sellable = released − reserved ONLY when lot is unblocked, SKU is eligible for sale, expiry cutoff valid, policy satisfied. Reserved subset of released; never subtract quarantine twice. Each posted stock_movement has bucket deltas and source, idempotency key; projection updated atomically, all buckets nonnegative; sum ledger matches projection. Reservation is separate active claim (held/committed) with sum equal reserved. Rebuild/reconciliation compares, never silently edits. Reserve only current released quantities; FEFO dated lots ascending expiry, then internal ID; undated eligible only if tracking/expiry policy explicitly allows. Unknown expiry on required-expiry SKU blocks sale. QC inspection quantity bounded by uninspected quantity; receipt inserts quarantine + actual physical quantity, release transfers quarantine→released only accepted units, reject remains isolated or moves to blocked according to disposition. Rejected/expired/suspect not sellable. Suspect lot or consignment stops allocation immediately; under SKU lock mark blocked, flag affected reservations exception, do not release uncertain payment blindly; reserve quantity remains protected until domain resolution. Move buckets only if reservation invariant maintained. No implicit substitute. Weekly count compares snapshot balance version; if movements occurred, reconcile intervening movements/recount before posting. Checker != maker even owner-created and for small adjustments; check named authorized independent actor, actual recount, approval exact delta; rejected/disputed never posts. Damage, disposal, supplier return and RTS need source/evidence, stock movement and finance consequence as applicable; no invented disposition policy.

### 5.3 Orders, checkout, amendments, dispatch

Order root has `current_revision` distinct from optimistic `version`. Cart unique active marker; one order per converted cart. Checkout validates signed-in principal, eligible active SKU, lawful coverage, cart version, available quantity and complete authoritative quote. Buyer assent binds current cart, prices/discounts/tax/fees/address/payment option, not timestamp alone; changed quote rejected with new values for explicit assent (not second COD confirmation). Create order+initial revision line/address snapshots, reserve actual lot per line, convert cart atomically; reservation cannot exist without order line. COD commits immediately, expires_at NULL; confirmed_at server UTC, self_cancel_until +30 minutes. Online creates awaiting_payment and held rows expires_at +15 minutes, durable attempt; charge immediately after commit per provider. At 15m inspect provider outside lock, reacquire order/source/SKU locks and revalidate; unknown/pending requiring verification stays protected exception, no blind release. Confirm success only if amount/currency/ref match and hold valid. Late success or orphan charge records verified money in suspense, never creates order or reinstates expired hold without new buyer assent/stock/price and authorized path, otherwise owner-approved refund. Once online confirmation occurs set its 30-min clock. Legitimate cancellation checks server time <= boundary and state/hand-over rules; releases committed/held quantities atomically only as safe, refund separately; after boundary support review. No 24h COD job. Reorder fresh cart, current price/eligibility, explicit checkout, no old address book.

Amendments prehandover only, support assessment, customer assent to exact revised snapshot and financial feasibility/approval; retain prior revision rows, append all new revision lines/address, update current_revision and totals atomically with reservation changes and finance records. No mutation of prior quantities or price. `before_snapshot`/`after_snapshot` audited totals; reference exact lines, version and reason. No direct changes after handover; DG-02 shortage/nonresponse behavior remains OPEN, pause and record exception, no partial shipment or auto cancellation. Pick/pack records allocation from reservations, actual lot and cost; corrections prehandover by explicit authorized reversal of unused allocation (append audit; if need replacement allocation add new reservation, preserve old row). At handover only complete validated pick quantities equal current order lines; one shipment/order; atomically consume reservations and decrement released quantity, record stock movement, handover evidence; no external booking inside lock. Physical return from RTS or customer enters quarantine from shipped pick rows only; no availability on RTS label. Shipment attempts unique 1/2, chronological, attempt 2 requires failed attempt 1 plus evidence of prior buyer notice for same shipment (not mere push queued); C-14 integration gate. After second failure RTS, no automatic COD ban. CODReviewCase owner-approved manual reversible restriction.

### 5.4 Procurement, prices and approvals

PO header/lines versioned before commitment; approval subject hash includes amounts, SKU quantities, source documents and exact revision. Commitment requires approved owner decision before external timestamp; invoice excess prior owner approval; cumulative actual received by PO line checked under PO root lock (excess receipt recorded as dispute/evidence, never silently accepted). Receipt line PO belongs to same header and SKU as lot. QC release independent of physical receipt; direct/shared landed costs linked to receipt layer, sum allocations reconcile source invoices; no duplicate expense counting, missing cost NULL. PriceChange draft can be edited before submission, approval binds new amount/version, activation locked SKU, one current price projection matching activated history, no backdated rewrite. Bundle/campaign draft metadata only; DG-04 allocation/stack/returns/loss budget required before activating, no arbitrary JSON rule engine. Price floor enforcement DG-05/DEP-015, loss only with approved budget and specific owner approval. Approval generic subject allowlist (PO, price, refund, adjustment, reconciliation, variance, COD case, bundle/campaign, other approved source) + assert existing record/version/hash, actor permission and owner/independent checker as applicable; approval ID alone never sufficient. No one approves own count correction. Revoke roles immediately, invalidate auth_version/session and enforce current role + session MFA proof on every finance access; no UI-only security.

### 5.5 Finance and returns

Payment state is provider truth (verified receipt/evidence), order state is commercial truth, delivery state reflects carrier evidence. Payment attempts maintain requested vs confirmed amount; unknown != failed; no regression from successful capture on late failure notification; chargeback separate. Verified capture posts financial fact once; duplicate/overpay suspense liability, not revenue. COD gross collected != company received. COD outstanding = verified collected less verified remittance allocations and approved documented deductions according to agreed provider rules; reported net vs expected net vs actual cash remain separate. `settlement_lines` link finance entries representing provider source facts; only compatible scope/currency/type; partial allocations cumulative guarded, separate allowed fees. `company_receipts` immutable evidence of actual bank/cash arrival; allocate partial amounts to settlements, residual suspense; no receipt guessed from statement. Daily staff review, weekly full owner approval, append new revision if reopen; variance actual−expected (signed) only when known. Open unresolved after 2 business days escalated; late next business day after due; calendar policy explicit, no invented weekends/holidays. All writeoffs/corrections owner-approved original-linked compensating entries; no DELETE/UPDATE to posted ledger. Operational finance_entries not double-entry statutory GL; entry types/direction and report formulas under DG-05/07, no new accounting regime. Each real effect has deterministic operation_key, original reference and evidence. No duplicate allocation of same money between settlement, suspense and revenue. Report derived from facts (including fixed vs variable expenses), incomplete when missing, no fabricated values. Counts of delivered+paid separate from company receipt.

Returns: own order, legal policy DG-06/DEP-010; no universal window. Return request → review → approved/rejected → arrived quarantine → QC → disposition; each return line references actual shipped pick; total requested active + received cannot exceed original shipped qty, lock order and pick root; record returned lot identity, if mismatched isolate and record exception, never substitute inventory. Arrival records stock movement to quarantine; QC within 3 business days, inspection by qty; release only accepted original traceable goods; RTS uses intake_kind and bypasses customer eligibility only for physical recovery (no automatic refund entitlement). Defective/wrong product company covers return shipping according to BR-041. Supplier claim/credit separate, proof before verified credit, claim lines connect original receipt. Refund source exactly one of original PSP attempt, COD collection, unapplied receipt; if suspense linked to same captured payment, resolve to shared underlying liability root so cannot refund twice across branches. Under source root + order lock sum owner-approved, submitted, pending, unknown and completed refund amounts plus chargeback principal/other corrective liability as applicable; never exceed verified refundable original net principal; reserve liability during pending/unknown. Failed attempt frees capacity only verified not executed and authorized decision; original source amount/evidence and currency must match, owner approval exact amount/reason/route before external request; alternate COD payout integration/legal review OPEN; refund_attempts append new external reference only if previous attempt proven not executed; confirmed_completed only actual provider/bank evidence, append finance entry once. No automatic refund on complaint closure or supplier credit.

### 5.6 Shared relationship and access guards

Required app-level guards (test negative cases): same order for order_line/reservation/pick/return/claim or amendment as applicable; same SKU for lot and reservation/order line/receipt line/movement; QC exactly one source (receipt_line XOR return_line), cumulative qty within source; refund exactly one liability source; suspense source at least one verified original record (if both references, prove same receipt); notification exactly intended recipient(s) per event policy, no generic recipient leakage; customer support case order owner matches customer; actor type matches exactly one actor for human or neither for system/provider; no cross-order pre-notice; role active assignment, exact approval subject and immutable content. Generic `source_type/id`, approval subject, idempotency result, notification source, case linked action and audit subject allowlist specific domain models; verify existence, ownership, source identity and prevent hard deletion; audit external denied/unknown IDs may preserve redacted reference without implying FK. No catch-all generic CRUD. Use composite FK where justified in migration review (e.g. lot_id,sku_id); no duplicate FK merely for report. `CHECK` not substitute for cross-row invariants; test `NULL` logic and referential actions. Version-based optimistic concurrency on mutable aggregates; append-only details corrected through explicit compensating domain records. Permission deny by default, separate customer/public/admin fields; cost, provider, evidence and private support notes never customer-visible. Auth/recovery, exact role grants, invoice/privacy and scope policies remain gated.

## 6. Migration, security and runtime acceptance

1. Pin compatible MySQL/Laravel/PHP versions and collation tests; test database same engine/version/sql_mode as prod. Migrations create all tables with PK/types/indexes, then add named FKs in dependency order (cycles such as cart source_order ↔ order cart are handled by ALTER after both exist, no disabling FK checks); insert parents in correct order because MySQL checks immediately. Test `SHOW CREATE TABLE`, information_schema, negative FK/check/unique. Review actual generated SQL for CHECK/FK restrictions. No deployed migration rewrite. DDL may implicitly commit; plan expand/backfill/validate/contract with backups, forward repair or tested rollback, not pretend atomic DDL. Never run destructive production commands without authorization.
2. Seed only approved system role codes and neutral technical values; fixtures synthetic. No real credentials, tax, return days, stock thresholds, eligibility classes, delivery zones, fees, discount or loss budget, provider, backup cadence seeded as production policy. Factories cover multi-lot, untracked, mixed QC, returns, partial payment/settlement, missing costs, unknown callbacks, stale versions, named staff, approval mismatch.
3. Runtime DB user least privilege (no global grants, DDL/admin); migration account separate; restrict UPDATE/DELETE on immutable tables; private network/TLS as applicable, backups encrypted and access controlled. Password hash via Laravel secure adaptive hasher, never plaintext; 2FA secrets encrypted/isolated with reviewed key handling, hash recovery codes, no raw secrets or PAN/CVV in evidence/logs. Sensitive files private with metadata, path safety, type/size validation and access checks; redact audit, maintain trace/correlation. Separate dev/test/prod, no real PII in nonprod. Retention, deletion/anonymization, key rotation, RPO/RTO, backup scope/cadence and restore exercise OPEN Q21/DEP-016/017; include local files and keys, prove DB/file referential integrity and money/stock totals after restore, not just backup command. Operational `BackupJob` / `RestoreTest` evidence may be outside DB; do not drop requirement.
4. EXPLAIN / EXPLAIN ANALYZE on representative MySQL: catalog/category/publication/search AR/EN; FEFO eligible stock; reservation expiry; customer order history; admin state queue; PO outstanding; reconciliation source lookup; open variance; refund; support; audit actor/time. Check lock predicates indexed, avoid redundant indexes, test query counts. No Elasticsearch or speculative infra. EXPLAIN ANALYZE only safe read workload.
5. All runtime tests NOT RUN. MySQL multi-connection barrier tests (not SQLite) for last unit, duplicate checkout with different/same keys, crash after commit, stale prices, COD no 24h cancellation, 15m expiry/payment race, late/orphan capture, duplicate/out-of-order webhook, concurrent refund cap, repeated external unknown, duplicate stock/ledger movement, partial receipt cap, QC mixed buckets and expired lot, same manufacturer batch multiple receipts, independent checker, count version, return cumulative cap, amendment original snapshot preservation, shipment attempt notice, partial settlement allocation, role revocation and FK/check/generator behavior. Failure injection after each write, rollback no orphan, after-commit worker recovery; restore and perf tests under Q21/target gate. Test actual source requirements below as well.

## 7. Scenario review (SC-01–40)

Design status REVIEWED means proposed guard specified, not executed PASS. OPEN where policy/contract incomplete. Every test below NOT RUN. Actors: customer owns own data; staff named and explicitly authorized; owner approval as above; provider events verified; system jobs scoped. Audit success/denial, reason, correlation, source and before/after state for all sensitive transitions. API/UI behavior indicative for S02, not approved transport contract.

| SC | Actor / precondition → DB effect and failure guard | API/UI expected | Status |
|---|---|---|---|

| SC-01 | customer, two carts last unit → SKU/lot lock, one reserve, other rollback | 409 insufficient stock, refresh | REVIEWED / NOT RUN |
| SC-02 | same cart retry → unique scoped request and cart | same result, mismatch 409 | REVIEWED / NOT RUN |
| SC-03 | commit before network loss → read persisted result | return same order | REVIEWED / NOT RUN |
| SC-04 | changed quote → no reserve/commit before explicit assent | show revised quote | REVIEWED / NOT RUN |
| SC-05 | quantity changed → recheck locked balances | 409 / update cart | REVIEWED / NOT RUN |
| SC-06 | COD eligible → committed once, no second expiry | confirmed order once | REVIEWED / NOT RUN |
| SC-07 | online hold 15m → verify before release; unknown protected | pending/expired actual status | REVIEWED / affected gate OPEN / NOT RUN |
| SC-08 | late capture → suspense, no auto stock | show review/actual payment | REVIEWED / affected gate OPEN / NOT RUN |
| SC-09 | orphan charge → unapplied receipt | support/finance review | REVIEWED / affected gate OPEN / NOT RUN |
| SC-10 | verified duplicate event → unique event and posting key | ack same effect | REVIEWED / NOT RUN |
| SC-11 | out-of-order callback → state guard and verify | no false regression | REVIEWED / NOT RUN |
| SC-12 | own confirmed <=30m and valid state → release safe claims | cancelled, refund separate | REVIEWED / NOT RUN |
| SC-13 | after 30m → no self mutation, support | case request | REVIEWED / NOT RUN |
| SC-14 | pre-handover support + assent → new revision and financial check | show actual revised order | REVIEWED / affected gate OPEN / NOT RUN |
| SC-15 | disable SKU → immutable history | old order remains | REVIEWED / NOT RUN |
| SC-16 | new purchase price → new receipt layer | history unchanged | REVIEWED / NOT RUN |
| SC-17 | partial PO receipt → sum actual, QC separately | remaining accurately | REVIEWED / NOT RUN |
| SC-18 | QC reject → quarantine/blocked not released | not sellable | REVIEWED / NOT RUN |
| SC-19 | expiry invalid → no reserve/dispatch | unavailable; cutoff gate | REVIEWED / affected gate OPEN / NOT RUN |
| SC-20 | multiple eligible lots → FEFO with actual trace | pick actual lot | REVIEWED / NOT RUN |
| SC-21 | count difference → recount + independent checker | pending until approved | REVIEWED / NOT RUN |
| SC-22 | damage → movement/source + verified cost | audit and inventory update | REVIEWED / NOT RUN |
| SC-23 | short pick → pause exception, no split | support flow DG-02 | REVIEWED / affected gate OPEN / NOT RUN |
| SC-24 | first fail → attempt 1 evidence | notify before retry | REVIEWED / affected gate OPEN / NOT RUN |
| SC-25 | second fail → notice guard, RTS | actual RTS, quarantine on arrival | REVIEWED / affected gate OPEN / NOT RUN |
| SC-26 | COD refused → manual review only | no auto ban | REVIEWED / NOT RUN |
| SC-27 | courier collected → receivable not company receipt | separate statuses | REVIEWED / affected gate OPEN / NOT RUN |
| SC-28 | short transfer → variance and investigation | show unmatched | REVIEWED / affected gate OPEN / NOT RUN |
| SC-29 | customer return → eligibility/quantity check | review no automatic approval | REVIEWED / affected gate OPEN / NOT RUN |
| SC-30 | return arrived → quarantine exact pick lot | QC pending | REVIEWED / affected gate OPEN / NOT RUN |
| SC-31 | refund repeated → scoped unique + liability cap | same result or conflict | REVIEWED / affected gate OPEN / NOT RUN |
| SC-32 | refund unknown → verify before retry | pending not complete | REVIEWED / affected gate OPEN / NOT RUN |
| SC-33 | supplier claim → distinct credit evidence | customer refund unaffected | REVIEWED / affected gate OPEN / NOT RUN |
| SC-34 | staff stale version → reject lost update | 409 refresh | REVIEWED / NOT RUN |
| SC-35 | unauthorized finance → reject and audit | 403, no sensitive fields | REVIEWED / affected gate OPEN / NOT RUN |
| SC-36 | foreign order → deny ownership | 404/403 consistent contract | REVIEWED / NOT RUN |
| SC-37 | unapproved discount → inactive | no activation DG-04 | REVIEWED / affected gate OPEN / NOT RUN |
| SC-38 | cost missing → incomplete not zero | show incomplete | REVIEWED / affected gate OPEN / NOT RUN |
| SC-39 | provider fails → durable pending/unknown | recoverable, no false success | REVIEWED / affected gate OPEN / NOT RUN |
| SC-40 | restore → verify stock/finance/evidence/keys | Q21 targets open | REVIEWED / affected gate OPEN / NOT RUN |

## 8. DB-01..64 checklist — individual status

| ID | Check | Review result / evidence |
|---|---|---|
| DB-01 | Business Purpose | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-02 | Requirement Mapping | OPEN / proposed structure, dependent policy or detailed verification remains; §10 traceability (candidate mapping) |
| DB-03 | Entity Boundaries | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-04 | Cardinality | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-05 | Optional Relationships | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-06 | Normalization | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-07 | Historical Snapshots | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-08 | Source of Truth | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-09 | Entity Lifecycle | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-10 | Scope Control | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-11 | Primary Keys | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-12 | Foreign Keys | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-13 | Unique Constraints | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-14 | Data Types | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-15 | Nullability | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-16 | Default Values | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-17 | Check Constraints | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-18 | Money Precision | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-19 | Quantity & Units | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-20 | Date & Time | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-21 | Unicode & Collation | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-22 | Delete Behavior | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-23 | Atomic Operations | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-24 | Row Locking | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-25 | Isolation | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-26 | Deadlock Handling | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-27 | Idempotency Constraints | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-28 | Inventory Consistency | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-29 | Financial Consistency | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-30 | State Integrity | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-31 | Concurrent Updates | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-32 | Rollback | REVIEWED / runtime NOT RUN; §4 dictionary / §5 guards |
| DB-33 | SKU & Variants | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-34 | Batch Tracking | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-35 | Stock Movements | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-36 | Reservations | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-37 | Purchase History | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-38 | Price History | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-39 | Order Snapshots | REVIEWED / design only; §4 dictionary / §5 guards |
| DB-40 | Payment Attempts | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-41 | Refund History | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-42 | COD Reconciliation | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-43 | Shipping Attempts | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-44 | Returns & QC | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-45 | Approvals | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-46 | Audit History | OPEN / proposed structure, dependent policy or detailed verification remains; §4 dictionary / §5 guards |
| DB-47 | Index Strategy | REVIEWED / design only; §6 migration/security/tests |
| DB-48 | Composite Indexes | REVIEWED / design only; §6 migration/security/tests |
| DB-49 | Query Plans | REVIEWED / runtime NOT RUN; §6 migration/security/tests |
| DB-50 | Redundant Indexes | REVIEWED / runtime NOT RUN; §6 migration/security/tests |
| DB-51 | Reporting Queries | OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests |
| DB-52 | Migrations | REVIEWED / runtime NOT RUN; §6 migration/security/tests |
| DB-53 | Seeders & Factories | REVIEWED / runtime NOT RUN; §6 migration/security/tests |
| DB-54 | Schema Documentation | OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests |
| DB-55 | Least Privilege | OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests |
| DB-56 | Password Hashing | OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests |
| DB-57 | Sensitive Data | OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests |
| DB-58 | Secrets Management | OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests |
| DB-59 | Financial Record Protection | REVIEWED / design only; §6 migration/security/tests |
| DB-60 | Data Retention | OPEN / proposed structure, dependent policy or detailed verification remains; §9 DEP-016/017, Q21 |
| DB-61 | Backups | OPEN / proposed structure, dependent policy or detailed verification remains; §9 DEP-016/017, Q21 |
| DB-62 | Restore Testing | OPEN / proposed structure, dependent policy or detailed verification remains; §9 DEP-016/017, Q21 |
| DB-63 | Environment Separation | OPEN / proposed structure, dependent policy or detailed verification remains; §6 migration/security/tests |
| DB-64 | Integrity Testing | REVIEWED / runtime NOT RUN; §6 migration/security/tests |

## 9. Gate register — only affected work blocked

| Gate | Classification / stage | Affected DB contract and exit evidence |
|---|---|---|
| DG-01 | DESIGN-BLOCKING | publication actor matrix, approved grants / source evidence; no unauthorized publish |
| DG-02 | DESIGN-BLOCKING | shortage/nonresponse disposition; exception recorded, no auto outcome |
| DG-03 | DESIGN-BLOCKING | zones/address/fees, covered acceptance; no production checkout before approved coverage |
| DG-04 | DESIGN-BLOCKING | draft bundle/campaign only; approved allocation, stacking, loss, partial return and quote rules |
| DG-05 | BUILD-BLOCKING | cost allocation, contribution/margin/reporting, verified formulas and rounding |
| DG-06 | DESIGN-BLOCKING | actual legal SKU×buyer proof, restricted products default deny, approved matrix |
| DG-07 | DESIGN-BLOCKING affected | invoice, privacy, finance and security; legal/tax evidence and sensitive contracts |
| CS-01 | DESIGN/BUILD-BLOCKING affected | service authority/assignment/closure/reopen/escalation; intake and own tracking unaffected |
| C-14 | INTEGRATION-BLOCKING | channel and evidence before second delivery attempt |
| GAP-17 Q21 | BUILD/LAUNCH-BLOCKING affected | BIA, RPO/RTO, backup/restore/retention and proof; no assumed targets |
| S01-VERIFY | BUILD-BLOCKING affected | actual migrations, state/permission cross-row validation, lock map, schema fixtures, tests; technical team responsibility |

### Source dependencies (classification as recorded in baseline, not changed)

| ID | Source / dependency | Classification | Evidence / owner |
|---|---|---|---|

| DEP-001 | Entity/registration/invoicing regime | LAUNCH-BLOCKING | Legal entity, tax registration, licensed sales and invoice template / Owner + Legal/Tax |
| DEP-002 | SKU×buyer-class sale legality & proof | DESIGN-BLOCKING | Per-SKU classification and permitted buyer/evidence matrix / Regulatory + Legal + Owner |
| DEP-003 | Physical storage and quality model | LAUNCH-BLOCKING | Premises and environmental evidence, QC/SOP / Owner + Ops + Regulatory |
| DEP-004 | Real pilot assortment and distributor provenance | LAUNCH-BLOCKING | 20–40 SKUs with invoices, source and legal status / Purchasing + Quality + Owner |
| DEP-005 | Delivery zones and address validation policy | DESIGN-BLOCKING | Coverage/rate/field examples and proof procedure / Ops + Courier + Privacy |
| DEP-006 | Electronic payment provider and collection behavior | INTEGRATION-BLOCKING | PSP contract, one-charge lifecycle, auth/capture/refund documentation / Owner + PSP + Tech + Finance |
| DEP-007 | COD collector and settlement formats | INTEGRATION-BLOCKING | COD agreement, actual remittance times, gross/fees/net sample / Courier + Finance + Owner |
| DEP-008 | Courier dispatch/returns and 2-attempt evidence | INTEGRATION-BLOCKING | Contract, rate card, handover/POD and second-attempt notice path / Ops + Courier + Owner |
| DEP-009 | Stock capital and loss/promo budget | LAUNCH-BLOCKING | Approved working-capital cap and downside budget / Owner + Finance |
| DEP-010 | Return eligibility windows/matrix | BUILD-BLOCKING | Product/buyer/cause/package legal matrix / Legal + Quality + Owner |
| DEP-011 | Refund deadline and alternate COD payout | INTEGRATION-BLOCKING | Per-method legal/provider timing, secure verified recipient process / Finance + PSP + Legal |
| DEP-012 | Expiry min remaining shelf life and warning points | BUILD-BLOCKING | SKU/lot rules + threshold source + example / Quality + Regulatory + Ops |
| DEP-013 | Shared landed cost allocation and tax | BUILD-BLOCKING | Written allocation/tax policy with sample PO + GRN / Accounting + Owner |
| DEP-014 | Independent approver for owner-drafted POs and counts | LAUNCH-BLOCKING | Named reviewer/exception control and recorded proof / Owner + Finance/Ops |
| DEP-015 | Price floors and campaign loss/stacking rules | BUILD-BLOCKING | Approved thresholds or blocked changes, conflict/stacking decision / Owner + Finance + Product |
| DEP-016 | Backups, restore, RPO, RTO | BUILD-BLOCKING | Threat/BIA/hosting assessment and reviewed restore plan / Tech Lead + Security + Owner |
| DEP-017 | Financial/PII audit retention and privacy | BUILD-BLOCKING | Approved records schedule, data rights and disposal model / Legal/Privacy + Security + Finance |
| DEP-018 | Admin auth/2FA/recovery technical route | BUILD-BLOCKING | Threat model, chosen 2FA solution and recovery SOP / Security + Tech |
| DEP-019 | Bilingual clinical/catalog terminology | LAUNCH-BLOCKING | Reviewed AR/EN glossary, screens and legal copy / Product + Regulatory + UX |
| DEP-020 | Manual COD restriction review & lawful notices | LAUNCH-BLOCKING | Documented incident checklist, owner approval and reversibility / Support + Legal + Owner |
| DEP-021 | Staffing business hours and SLA disclosures | LAUNCH-BLOCKING | Published hours and checkout/help copy / Ops + Owner |
| DEP-022 | Customer account authentication | BUILD-BLOCKING | Auth architecture and legal personal data fields / Security + Tech + Privacy |
| DEP-023 | Restock interest consent/data & notification channel | DESIGN-BLOCKING | Signed-off consent, data minimization, contact mechanism / Privacy + Product + Owner |
| DEP-024 | Post-payment amendment feasibility | INTEGRATION-BLOCKING | Supported partial adjustments, cutoff & SOP / PSP + Courier + Finance + Support |
| DEP-025 | Reorder unavailable items UX | BUILD-BLOCKING | User-visible delta/preservation and eligibility test scenarios / Product + UX + QA |
| DEP-026 | Mobile push platform/consent/event catalogue | INTEGRATION-BLOCKING | Notification permission, event truth, token handling, provider / Mobile Tech + Privacy + Product |
| DEP-027 | Expiry alert cadence/acknowledgement | BUILD-BLOCKING | Approved trigger event, dedupe and owner SOP / Quality + Tech + Ops |
| DEP-028 | Delivery-area report grain & formula | BUILD-BLOCKING | Actual fee/attempt/region examples and reviewed metrics / Finance + Ops + Product |
| DEP-029 | SKU/category margin dashboard calculation | BUILD-BLOCKING | Finance-signed metrics, cost attribution, returns/discount data / Accounting + Product |
| DEP-030 | Low-stock alert threshold and repeat cadence | BUILD-BLOCKING | SKU trigger policy with actual demand/lead times / Inventory + Purchasing + Owner |
| DEP-031 | Distributor credit claim documents and financial events | BUILD-BLOCKING | Actual contracts, credit note/return samples, disputed status / Purchasing + Finance + Legal |
| DEP-032 | Bundle composition, stock/repricing/partial return | DESIGN-BLOCKING | Written bundle price, stock atomicity, refunds and conflict decisions / Product + Finance + Quality + Owner |
| DEP-033 | Distributor offer comparable unit & quality evidence | BUILD-BLOCKING | Actual quotes, comparable packs, quality documents / Purchasing + Quality + Finance |
| DEP-034 | Provider report extracts and settlement signoff | INTEGRATION-BLOCKING | Real weekly recon statements with supported proof / Finance + Owner + PSP/Courier |
| DEP-035 | Payer of failed-delivery fees | INTEGRATION-BLOCKING | Actual courier terms and lawful customer disclosure / Owner + Courier + Legal |
| DEP-036 | Products visibility/privacy / ad claims | LAUNCH-BLOCKING | Per-SKU claims rights, media and publication evidence / Regulatory + Legal + Content |
| DEP-037 | Evidence/data measurement definitions | BUILD-BLOCKING | Distinct-paying-buyer, delivered+paid and contribution reconciliation fixtures / PO + Finance + Analytics |
| DEP-038 | Daily log review & security incident response ownership | LAUNCH-BLOCKING | Named reviewer, immediate escalation SOP, incident test / Owner + Security + Ops |
| DEP-039 | Return courier method/packing/inspection SOP | LAUNCH-BLOCKING | Product-class rules and evidence of QC within 3 business days / Quality + Ops + Courier |
| DEP-040 | Campaign offer customer-facing legal copy/consent | LAUNCH-BLOCKING | Approved terms/targeting and documented owner review / Owner + Legal + Pricing |
| CS-01 |  | DESIGN-BLOCKING | Reviewed permission/transition proposal; no invented SLA / Product + Ops + Security; owner for new policy |

## 10. Requirements traceability — all 144 source FR/BR rows

This is a candidate DB mapping using maintained entity aliases from `requirements-traceability.json`, supplemented with domain tables for ownership. Source `record_status`/GAP/FR/BR remain authoritative; scope-only and UI requirements have no direct table requirement. Feature group expansions are broad coverage pointers, not proof every field/acceptance criterion is verified. Cross-layer API/test mapping finalized in S02/S05. Exact source row and test reference below. All runtime NOT RUN.

| ID | Feature | Source decisions | DB target(s) / applicability | Source test(s) | Source statement |
|---|---|---|---|---|---|

| FR-WEB-SS01 | F02 | GAP-03/GAP-06/GAP-14/GAP-23 | skus, stock_balances, sku_media, sku_eligibility_rules | TC-FR-WEB-SS01 | تصفح/بحث سلع 1P المفحوصة فقط بالاسم والفئة والشيد/العبوة. |
| FR-WEB-SS02 | F02 | GAP-06/GAP-14/GAP-18 | skus, product_documents, lots, sku_media, sku_eligibility_rules, stock_balances | TC-FR-WEB-SS02 | تفاصيل صنف وسعر وعمر صلاحية/قيود مشتري معلنة حسب انطباقها. |
| FR-WEB-SS03 | F03 | GAP-06/GAP-21/GAP-30 | customers, buyer_eligibilities, order_addresses, orders, idempotency_records, reservations | TC-FR-WEB-SS03 | إدخال معلومات مشتري وعنوان ومستلم واختبار أهلية عند الحاجة. |
| FR-WEB-SS04 | F03 | GAP-07/GAP-14/GAP-16/GAP-35 | carts, cart_lines, order_lines, order_addresses, idempotency_records, reservations | TC-FR-WEB-SS04 | سلة واحدة من مخزون الشركة بها سعر/كمية وشحن/ضرائب معلنة قبل التأكيد. |
| FR-WEB-SS05 | F03 | GAP-07/GAP-14/GAP-17 | orders, reservations, payment_attempts, idempotency_records, order_addresses | TC-FR-WEB-SS05 | تأكيد طلب وحجز مخزون وخيار دفع مفعّل حسب تعاقد الشركة. |
| FR-WEB-SS06 | F12 | GAP-12/GAP-13/GAP-19/GAP-24 | orders, return_cases, refunds, support_cases, case_events, idempotency_records | TC-FR-WEB-SS06 | عرض حالة الطلب وفتح إلغاء/رد/شكوى برقم وتاريخ. |
| FR-MOB-SS01 | F02 | GAP-06/GAP-14/GAP-18/GAP-23 | skus, stock_balances, product_documents, sku_media, sku_eligibility_rules | TC-FR-MOB-SS01 | عرض نفس كتالوج الشركة ومواصفات العبوة والأهلية. |
| FR-MOB-SS02 | F03 | GAP-07/GAP-14/GAP-17/GAP-21/GAP-30 | customers, carts, orders, reservations, payment_attempts, order_addresses, idempotency_records | TC-FR-MOB-SS02 | إتمام طلب من مخزون 1P مع السعر والشحن والاختيار الفعلي للدفع. |
| FR-MOB-SS03 | F12 | GAP-12/GAP-13/GAP-24/GAP-28 | orders, return_cases, refunds, support_cases, case_events, idempotency_records | TC-FR-MOB-SS03 | متابعة الطلب وفتح إلغاء/مرتجع/شكوى. |
| FR-ADM-SS01 | F07 | GAP-05/GAP-15 | purchase_orders, distributor_quotes, approvals, receipt_lines, landed_cost_allocations | TC-FR-ADM-SS01 | تسجيل أمر شراء موزع خارجي (PO)، تكاليفه وحالته واعتماده. |
| FR-ADM-SS02 | F06 | GAP-14/GAP-15 | goods_receipts, receipt_lines, lots, qc_records, stock_count_lines, stock_movements, stock_balances | TC-FR-ADM-SS02 | استلام وحدات حقيقية مع فحص/QC وLot/Expiry وحجر. |
| FR-ADM-SS03 | F06 | GAP-14 | stock_balances, stock_counts, stock_adjustments, stock_movements, stock_count_lines, qc_records | TC-FR-ADM-SS03 | رصيد أصناف Available/Reserved/Quarantine وجرود وتصحيح موثق. |
| FR-ADM-SS04 | F02 | GAP-03/GAP-06/GAP-15 | skus, product_documents, qc_records, sku_media, sku_eligibility_rules, stock_balances | TC-FR-ADM-SS04 | مراجعة مواصفات الصنف وأدلة المصدر وTier ثم الموافقة على نشره. |
| FR-ADM-SS05 | F10 | GAP-14/GAP-16 | price_changes, landed_cost_allocations, approvals, bundle_lines | TC-FR-ADM-SS05 | تحديد/تعديل سعر بيع الشركة وتاريخ سريانه وربطه بتكلفة. |
| FR-ADM-SS06 | F05 | GAP-14/GAP-25/GAP-12 | orders, pick_packs, lots, shipments, pick_pack_lines, delivery_attempts, notification_events | TC-FR-ADM-SS06 | مراجعة الطلب وتجهيز وقائمة Pick/Pack وLot الحقيقي. |
| FR-ADM-SS07 | F05 | GAP-08/GAP-12/GAP-25 | shipments, delivery_attempts, notification_events, pick_pack_lines | TC-FR-ADM-SS07 | تسجيل دليل التسليم/الفشل ومحاولات إعادة التوصيل. |
| FR-ADM-SS08 | F08 | GAP-07/GAP-17 | payment_attempts, cod_collections, settlements, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-ADM-SS08 | إثبات الدفع الإلكتروني أو COD فقط عند الواقعة المالية الحقيقية. |
| FR-ADM-SS09 | F08 | GAP-17 Q1–Q20 | reconciliations, finance_variances, settlements, cod_collections, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-ADM-SS09 | مطابقة يومية للمقبوضات/الرسوم/الردود مع الطلبات وتوثيق الفرق. |
| FR-ADM-SS10 | F09 | GAP-13/GAP-17/GAP-34 | return_cases, refunds, distributor_claims, credit_notes, return_lines, refund_attempts, distributor_claim_lines | TC-FR-ADM-SS10 | إدارة قضايا المرتجعات ورد العميل ورد موزع الجملة كحالتين منفصلتين. |
| FR-ADM-SS11 | F14 | GAP-11/GAP-14/GAP-15/GAP-17 | admin_users, admin_role_assignments, approvals, audit_events | TC-FR-ADM-SS11 | صلاحيات مهام فريق الشركة وسجل من وافق على شراء/جرد/رد. |
| FR-ADM-SS12 | F11 | GAP-10/GAP-16/GAP-17 | DERIVED, orders, finance_entries, stock_counts, shipments, operating_expenses, shipment_costs, pick_pack_lines | TC-FR-ADM-SS12 | سجل يومي للتكاليف والطلبات والجرد والتسليم والتحصيل والأخطاء. |
| FR-ACC-001 | F01 | GAP-21/GAP-06 | customers, buyer_eligibilities, sku_eligibility_rules, admin_users | TC-FR-ACC-001 | Web/Mobile must require valid signed-in buyer for checkout, with public browsing where lawful |
| FR-ACC-002 | F03 | GAP-30 | order_addresses, orders, idempotency_records, reservations | TC-FR-ACC-002 | Capture delivery address on each order; do not implement saved addresses/branches |
| FR-ACC-003 | F13 | GAP-18 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-ACC-003 | Allow AR/EN switching in Web & Mobile with correct RTL/LTR |
| FR-ACC-004 | F13 | GAP-22 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-ACC-004 | Switch Super Admin AR/EN without changing entered business values |
| FR-CAT-001 | F02 | GAP-23/GAP-14 | skus, stock_balances, sku_media, sku_eligibility_rules | TC-FR-CAT-001 | Keep eligible published zero-stock product visible but disable buy/cart |
| FR-CAT-002 | F02 | GAP-23 | restock_interests, sku_media, sku_eligibility_rules, stock_balances | TC-FR-CAT-002 | Record explicitly nonbinding SKU interest separately from any order/charge |
| FR-CAT-003 | F02 | GAP-03/GAP-06/GAP-15 | skus, product_documents, sku_media, sku_eligibility_rules, stock_balances | TC-FR-CAT-003 | Keep SKU unlisted/unpurchasable until per-SKU evidence and quality release |
| FR-ORD-001 | F04 | GAP-12 | orders, order_amendments, order_lines, order_addresses, idempotency_records | TC-FR-ORD-001 | Allow self-service cancellation <=30 minutes after confirmation, thereafter support review |
| FR-ORD-002 | F04 | GAP-24 | order_amendments, orders, order_lines, order_addresses, idempotency_records | TC-FR-ORD-002 | Support manually reviewed amendment to product/qty/address before carrier handover |
| FR-ORD-003 | F05 | GAP-25 | shipments, pick_packs, pick_pack_lines, delivery_attempts, notification_events | TC-FR-ORD-003 | Enforce single consolidated handover event per order, block silent split shipment |
| FR-ORD-004 | F04 | GAP-26/GAP-37 | carts, orders, order_amendments, order_lines, order_addresses, idempotency_records | TC-FR-ORD-004 | Reorder creates new cart from order history, revalidates prices/qty/eligibility |
| FR-ORD-005 | F03 | GAP-20 | orders, operating_hours, idempotency_records, order_addresses, reservations | TC-FR-ORD-005 | Accept purchase and payment 24/7; disclose published processing hours |
| FR-ORD-006 | F03 | GAP-14 | orders, reservations, idempotency_records, order_addresses | TC-FR-ORD-006 | COD confirmed once on successful Checkout; immediate stock reservation and price snapshot; no second-confirmation or 24h missing-confirmation expiry |
| FR-ORD-007 | F03 | GAP-14/GAP-16 | cart_lines, order_lines, carts, idempotency_records, order_addresses, reservations | TC-FR-ORD-007 | Require explicit assent to changed cart prices before confirming |
| FR-ORD-008 | F03 | GAP-14/GAP-17 | reservations, payment_attempts, idempotency_records, order_addresses | TC-FR-ORD-008 | Hold eligible stock for 15m before payment, check provider state before release |
| FR-PAY-001 | F08 | GAP-17 Q14 | payment_attempts, unapplied_receipts, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-001 | Post paid/no-order event as suspense then investigate; no auto order without assent |
| FR-PAY-002 | F08 | GAP-17 Q15 | payment_attempts, reservations, refunds, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-002 | On late paid callback, verify stock/price/customer before order or refund approval |
| FR-PAY-003 | F09 | GAP-13/GAP-17 Q9–Q11 | refunds, approvals, payment_attempts, return_lines, refund_attempts, distributor_claim_lines | TC-FR-PAY-003 | Record original payment, reason and owner signoff before execution; confirm provider receipt |
| FR-PAY-004 | F08 | GAP-17 Q12–Q13 | chargebacks, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-004 | Capture dispute evidence, provider result and fee separately |
| FR-PAY-005 | F08 | GAP-17 Q5–Q7 | cod_collections, settlements, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-005 | Separate cash at courier, company bank/cash receipt and open courier receivable |
| FR-PAY-006 | F08 | GAP-17 Q1–Q4 | reconciliations, finance_variances, finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-006 | Capture daily staff review and weekly comprehensive owner approval with open discrepancies |
| FR-PAY-007 | F08 | GAP-17 Q16 | finance_entries, approvals, audit_events, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-007 | Approved financial records corrected through linked offset/corrective entry |
| FR-INV-001 | F06 | GAP-14/GAP-15 | goods_receipts, lots, qc_records, stock_count_lines, stock_movements, stock_balances | TC-FR-INV-001 | Receipt from approved PO; QC release individual lots only when accepted |
| FR-INV-002 | F06 | GAP-14 | lots, reservations, stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-002 | Pick eligible shortest remaining expiry first within SKU and safe-life rule |
| FR-INV-003 | F06 | GAP-14 | stock_counts, stock_adjustments, stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-003 | Record weekly count and independently approve all balance corrections |
| FR-INV-004 | F06 | GAP-29 | lots, admin_alerts, stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-004 | Show near-expiry badge and proactive Super Admin alert |
| FR-INV-005 | F06 | GAP-33 | stock_balances, admin_alerts, stock_count_lines, stock_movements, qc_records | TC-FR-INV-005 | Show low-stock indicators and proactive in-app staff notification |
| FR-PUR-001 | F07 | GAP-15 | purchase_orders, approvals, receipt_lines, landed_cost_allocations | TC-FR-PUR-001 | Every distributor PO signed by owner before supplier commitment |
| FR-PUR-002 | F07 | GAP-36 | distributor_quotes, receipt_lines, landed_cost_allocations, approvals | TC-FR-PUR-002 | Compare documented price, terms, quality in internal admin, no auto choice |
| FR-PUR-003 | F09 | GAP-34 | distributor_claims, credit_notes, return_lines, refund_attempts, distributor_claim_lines | TC-FR-PUR-003 | Track returned stock, credits, disputed and delayed supplier cases separately |
| FR-PUR-004 | F07 | GAP-15 | landed_cost_allocations, goods_receipts, receipt_lines, approvals | TC-FR-PUR-004 | Record base price and direct/shared landed costs by batch with approved allocation |
| FR-RET-001 | F09 | GAP-13 | return_cases, qc_records, lots, return_lines, refund_attempts, distributor_claim_lines | TC-FR-RET-001 | Every customer return quarantined; complete QC within 3 business days of arrival |
| FR-RET-002 | F09 | GAP-13 | return_policies, return_cases, return_lines, refund_attempts, distributor_claim_lines | TC-FR-RET-002 | Decide case eligibility from verified buyer/product/package/cause matrix |
| FR-RET-003 | F09 | GAP-13/GAP-34/GAP-17 | distributor_claims, refunds, return_lines, refund_attempts, distributor_claim_lines | TC-FR-RET-003 | Keep distributor credits and customer refunds distinct but linked to evidence |
| FR-PRC-001 | F10 | GAP-16 | price_changes, approvals, bundle_lines | TC-FR-PRC-001 | Only approved prices/discounts can be activated |
| FR-PRC-002 | F10 | GAP-16 | price_changes, campaigns, approvals, bundle_lines | TC-FR-PRC-002 | Block below-landed-cost price unless loss budget and owner per-case approval |
| FR-PRC-003 | F10 | GAP-35 | bundles, bundle_lines, approvals, price_changes | TC-FR-PRC-003 | Draft multi-SKU bundles and require reviewed stock/pricing/returns rules before activation |
| FR-PRC-004 | F10 | GAP-35/GAP-16 | campaigns, approvals, price_changes, bundle_lines | TC-FR-PRC-004 | Draft campaigns internally; owner approves discounts, no unapproved stacking |
| FR-ANL-001 | F11 | GAP-16 | DERIVED, landed_cost_allocations, operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-001 | Compute product margin/order contribution/project result separately |
| FR-ANL-002 | F11 | GAP-10 | orders, customers, operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-002 | Count distinct paid buyers and delivered+paid orders over six operating weeks |
| FR-ANL-003 | F11 | GAP-31 | shipments, delivery_attempts, shipment_costs, operating_expenses, pick_pack_lines, finance_entries | TC-FR-ANL-003 | Display verified costs, attempts and outcomes by region with UNKNOWN gaps |
| FR-ANL-004 | F11 | GAP-32/GAP-16 | DERIVED, skus, return_cases, operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-004 | Compare actual margin effect of approved discounts and verified returns |
| FR-AUD-001 | F14 | GAP-17 Q17–Q19 | admin_users, auth_factors, audit_events, admin_role_assignments, approvals | TC-FR-AUD-001 | Require unique account and two-factor for owner and every financial-record access user |
| FR-AUD-002 | F14 | GAP-17 Q20 | audit_events, security_reviews, admin_role_assignments, approvals | TC-FR-AUD-002 | Log login attempts/sensitive finance events, staff daily review, suspicious alerts owner immediately |
| FR-AUD-003 | F14 | GOV-001/GAP-17 Q21 | DEFERRED, audit_events, admin_role_assignments, approvals | TC-FR-AUD-003 | Assess and validate recoverability; business RPO/RTO and retention unapproved |
| FR-AUD-004 | F14 | GAP-17/GAP-15 | approvals, admin_users, audit_events, admin_role_assignments | TC-FR-AUD-004 | Enforce owner approval for refunds, writeoff, financial corrections; staff prepare only |
| FR-NTF-001 | F13 | GAP-28 | push_subscriptions, notification_events, admin_alerts | TC-FR-NTF-001 | Optional push for validated own-order status changes, preserving permission/opt-out |
| FR-NTF-002 | F13 | GAP-12 | notification_events, delivery_attempts, admin_alerts | TC-FR-NTF-002 | Notify buyer before carrier second delivery attempt, channel pending validation |
| FR-NTF-003 | F13 | GAP-17 Q10–Q11 | refunds, notification_events, admin_alerts | TC-FR-NTF-003 | Communicate failed/delayed/refund pending accurately; no false completed state |
| FR-COD-001 | F05 | GAP-19 | cod_review_cases, approvals, pick_pack_lines, delivery_attempts, notification_events | TC-FR-COD-001 | Allow staff review of repeat unjustified refusals then owner decision; reversible, nonautomatic |
| FR-OUT-001 | F01 | GAP-27 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-OUT-001 | Do not expose assistant subaccounts or delegated order drafting in pilot |
| FR-OUT-002 | F11 | GAP-37 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-OUT-002 | Do not expose separate Customer Web purchase analytics page in pilot; keep history/reorder |
| FR-OUT-003 | F07 | GAP-00/SCOPE | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-OUT-003 | Do not add third-party offers, supplier dashboard, commissions or split seller payments |
| FR-ACC-005 | F01 | DR-C02-CONTACT-001/GAP-21 | customers, sku_eligibility_rules, admin_users | TC-FR-ACC-005 | Egyptian mobile required on customer account; email optional; operational contact not marketing consent |
| BR-001 | F07 | SCOPE | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-OUT-003 | 1P-only model; company owns sale and stock, external distributors are off-platform |
| BR-002 | F01 | GAP-21 | sku_eligibility_rules, admin_users | TC-FR-ACC-001 | Anonymous browsing allowed where lawful; account+sign-in required before any order |
| BR-003 | F01 | GAP-06 | sku_eligibility_rules, admin_users | TC-FR-CAT-003 | Buyer access for restricted SKU is based on legally reviewed SKU×buyer-type evidence |
| BR-004 | F02 | GAP-03/GAP-15 | sku_media, sku_eligibility_rules, stock_balances | TC-FR-CAT-003 | Only QC released, legally eligible SKU offered for purchase |
| BR-005 | F02 | GAP-23 | sku_media, sku_eligibility_rules, stock_balances | TC-FR-CAT-001 | Approved out-of-stock SKU remains visible but cannot be bought |
| BR-006 | F02 | GAP-23 | sku_media, sku_eligibility_rules, stock_balances | TC-FR-CAT-002 | Restock interest is neither order nor preorder nor reservation nor promise |
| BR-007 | F03 | GAP-30 | idempotency_records, order_addresses, reservations | TC-FR-ACC-002 | Buyer address is entered per order, without saved address/branch management |
| BR-008 | F13 | GAP-18 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-ACC-003 | Customer Web and Mobile bilingual AR+EN and RTL/LTR |
| BR-009 | F13 | GAP-22 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-ACC-004 | Super Admin bilingual AR+EN; language switch not data change |
| BR-010 | F03 | GAP-20 | idempotency_records, order_addresses, reservations | TC-FR-ORD-005 | Client checkout 24/7, staff handling during published staffed hours |
| BR-011 | F03 | GAP-14 | idempotency_records, order_addresses, reservations | TC-FR-ORD-007 | Cart price change requires explicit buyer acceptance pre confirmation |
| BR-012 | F03 | GAP-14 | idempotency_records, order_addresses, reservations | TC-FR-ORD-007 | Order-confirmation price snapshot remains fixed |
| BR-013 | F03 | GAP-14 | idempotency_records, order_addresses, reservations | TC-FR-ORD-008 | Online hold lasts 15 min; verify payment status prior to release |
| BR-014 | F03 | GAP-07 | idempotency_records, order_addresses, reservations | TC-FR-PAY-001 | Electronic payment captured immediately at checkout after stock verification/hold |
| BR-015 | F03 | GAP-14 | idempotency_records, order_addresses, reservations | TC-FR-ORD-006 | COD stock reservation on successful single Checkout; no second customer confirmation or 24h missing-confirmation expiry |
| BR-016 | F04 | GAP-12 | order_amendments, order_lines, order_addresses, idempotency_records | TC-FR-ORD-001 | Customer may self-cancel within 30 min confirmation; later support review |
| BR-017 | F04 | GAP-24 | order_amendments, order_lines, order_addresses, idempotency_records | TC-FR-ORD-002 | Confirmed order modification is support-reviewed only before courier handover |
| BR-018 | F04 | GAP-24/GAP-25 | order_amendments, order_lines, order_addresses, idempotency_records | TC-FR-ORD-002 | No silently substituted SKU/quantity/address or auto repricing after confirmation |
| BR-019 | F05 | GAP-25 | pick_pack_lines, delivery_attempts, notification_events | TC-FR-ORD-003 | One consolidated dispatch per order; no staged/split shipment |
| BR-020 | F05 | GAP-12 | pick_pack_lines, delivery_attempts, notification_events | TC-FR-NTF-002 | At most two delivery attempts, buyer informed before second |
| BR-021 | F05 | GAP-12 | pick_pack_lines, delivery_attempts, notification_events | TC-FR-ORD-003 | After two failed attempts return shipment to warehouse |
| BR-022 | F05 | GAP-19 | pick_pack_lines, delivery_attempts, notification_events | TC-FR-COD-001 | Repeated COD refusal only manually investigated; owner-reviewed per customer; no auto threshold |
| BR-023 | F04 | GAP-26 | order_amendments, order_lines, order_addresses, idempotency_records | TC-FR-ORD-004 | Order history Reorder creates fresh cart, validates all and needs new explicit buyer confirmation |
| BR-024 | F07 | GAP-15 | receipt_lines, landed_cost_allocations, approvals | TC-FR-PUR-001 | Every PO approved by owner BEFORE final distributor commitment regardless amount |
| BR-025 | F06 | GAP-15 | stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-001 | Only actual received, QC-passed quantities enter saleable stock |
| BR-026 | F06 | GAP-15 | stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-001 | Suspect lot quarantined; systematic quality issue blocks whole consignment |
| BR-027 | F07 | GAP-15 | receipt_lines, landed_cost_allocations, approvals | TC-FR-PUR-004 | Maintain original purchase unit cost and landed cost per batch with direct/shared allocations |
| BR-028 | F07 | GAP-15 | receipt_lines, landed_cost_allocations, approvals | TC-FR-PUR-001 | PO-vendor invoice excess requires prior owner approval |
| BR-029 | F06 | GAP-14 | stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-002 | Eligible dated lots picked FEFO with SKU-specific safe-life gate |
| BR-030 | F06 | GAP-14 | stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-003 | Weekly physical count with immediate recorded movements |
| BR-031 | F06 | GAP-14 | stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-003 | Every stock adjustment needs recount, independently approved checker, dispute blocked |
| BR-032 | F06 | GAP-29 | stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-004 | Near-expiry visual warning + proactive internal admin notification |
| BR-033 | F06 | GAP-33 | stock_count_lines, stock_movements, stock_balances, qc_records | TC-FR-INV-005 | Low-stock visual warning + proactive internal admin replenishment alert |
| BR-034 | F10 | GAP-16 | approvals, price_changes, bundle_lines | TC-FR-PRC-001 | Only owner-approved price changes and discounts take effect |
| BR-035 | F10 | GAP-16 | approvals, price_changes, bundle_lines | TC-FR-PRC-002 | Below landed cost sales prohibited until numerical loss budget and specific owner approval |
| BR-036 | F11 | GAP-16 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-001 | Profit metrics distinguish SKU margin, order contribution, project result after fixed cost |
| BR-037 | F11 | GAP-16 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-001 | Pilot aggregate order contributions positive target, not necessarily fixed-cost break-even |
| BR-038 | F11 | GAP-10 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-002 | Pilot size: 20–40 SKUs; 10–20 purchasing buyers; 20–30 paid+delivered orders; six operating weeks |
| BR-039 | F09 | GAP-13 | return_lines, refund_attempts, distributor_claim_lines | TC-FR-RET-002 | Return eligibility based on buyer/item/packaging/reason and legal override |
| BR-040 | F09 | GAP-13 | return_lines, refund_attempts, distributor_claim_lines | TC-FR-RET-001 | All returned items quarantined pending QC, inspected within 3 business days of arrival |
| BR-041 | F09 | GAP-13 | return_lines, refund_attempts, distributor_claim_lines | TC-FR-RET-002 | If defective or wrong product, company covers return shipping per approved principle |
| BR-042 | F09 | GAP-17 Q9–Q11 | return_lines, refund_attempts, distributor_claim_lines | TC-FR-PAY-003 | Customer refund owner approval, original-reference tie, proof before COMPLETE |
| BR-043 | F09 | GAP-13 | return_lines, refund_attempts, distributor_claim_lines | TC-FR-PAY-003 | COD refund uses suitable traceable route such as bank/wallet subject to legal/partner review |
| BR-044 | F08 | GAP-17 Q1–Q2 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-006 | Daily cash/payment review and weekly full reconciliation; staff prepare, owner approve |
| BR-045 | F08 | GAP-17 Q3–Q4 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-006 | All discrepancies logged/investigated; unresolved after two business days escalated owner |
| BR-046 | F08 | GAP-17 Q5 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-005 | COD at carrier remains receivable until company bank credit or documented physical cash |
| BR-047 | F08 | GAP-17 Q6 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-005 | Reconcile COD gross, separately documented allowed fees/deductions, actual net |
| BR-048 | F08 | GAP-17 Q7 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-005 | Late receivable starts next business day after agreed remittance due date |
| BR-049 | F08 | GAP-17 Q8 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-001 | Unidentified receipts remain suspense; not allocated as revenue until proved |
| BR-050 | F08 | GAP-17 Q9 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-003 | Duplicate/overpayment liability not revenue; owner-approved traceable correction |
| BR-051 | F09 | GAP-17 Q10–Q11 | return_lines, refund_attempts, distributor_claim_lines | TC-FR-PAY-003 | Unknown/failed refund cannot auto reattempt without proof prior attempt not executed |
| BR-052 | F08 | GAP-17 Q12–Q13 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-004 | Chargeback distinct case, provider deadline evidence, result and fees matched separately |
| BR-053 | F08 | GAP-17 Q14 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-001 | Successful charge without order is suspense, only reconstruct with customer assent/stock/price |
| BR-054 | F08 | GAP-17 Q15 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-002 | Late paid after expired hold requires verification and new customer assent or approved refund |
| BR-055 | F08 | GAP-17 Q16 | finance_entries, settlement_lines, company_receipts, receipt_allocations, reconciliation_lines | TC-FR-PAY-007 | Financial correction append-only offset with original record retained, owner approved |
| BR-056 | F14 | GAP-17 Q17–Q18 | audit_events, admin_role_assignments, approvals | TC-FR-AUD-001 | Individual financial accounts, immediate revocation when no longer needed |
| BR-057 | F14 | GAP-17 Q19 | audit_events, admin_role_assignments, approvals | TC-FR-AUD-001 | 2FA for owner and ALL financial-access admin users with secure recovery |
| BR-058 | F14 | GAP-17 Q20 | audit_events, admin_role_assignments, approvals | TC-FR-AUD-002 | Log login and sensitive finance events; staff daily review, immediate suspicious report to owner |
| BR-059 | F14 | GOV-001/GAP-17 Q21 | audit_events, admin_role_assignments, approvals | TC-FR-AUD-003 | Backup RPO/RTO/retention NOT APPROVED; DR workstream classification only |
| BR-060 | F09 | GAP-34 | return_lines, refund_attempts, distributor_claim_lines | TC-FR-PUR-003 | Distributor credits distinct from customer refund; no financial completion without evidence |
| BR-061 | F07 | GAP-36 | receipt_lines, landed_cost_allocations, approvals | TC-FR-PUR-002 | Compare distributor offers by documented price, terms, quality; no automatic choice |
| BR-062 | F10 | GAP-35/GAP-16 | approvals, price_changes, bundle_lines | TC-FR-PRC-003;TC-FR-PRC-004 | Bundle/campaign feature in admin; publishing and discount logic dependent on reviewed rules |
| BR-063 | F11 | GAP-31 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-003 | Delivery cost/attempt/outcome dashboard by region included; metrics rely on verified evidence |
| BR-064 | F11 | GAP-32 | operating_expenses, shipment_costs, pick_pack_lines, finance_entries | TC-FR-ANL-004 | SKU/category margin dashboard includes discount and return impacts without synthetic values |
| BR-065 | F13 | GAP-28 | notification_events, admin_alerts | TC-FR-NTF-001 | Optional mobile order-status push, no marketing or guaranteed delivery |
| BR-066 | F01 | GAP-27 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-OUT-001 | Delegated clinic assistant carts excluded from initial Pilot |
| BR-067 | F11 | GAP-37 | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-OUT-002 | Standalone Customer Web purchase analytics excluded; order history/reorder preserved |
| BR-068 | F07 | SCOPE | N/A direct schema: scope/UI guard; history/reorder retained where applicable | TC-FR-OUT-003 | No supplier dashboard, 3P commissions/payouts or multi-seller cart |
| BR-069 | F01 | DR-C02-CONTACT-001/GAP-21 | sku_eligibility_rules, admin_users | TC-FR-ACC-005 | Customer account requires Egyptian mobile, email optional; operational contact does not infer marketing consent |

### Original test cases — source IDs and intent, execution NOT RUN

| Test | Feature | Source intent | Status |
|---|---|---|---|
| TC-FR-WEB-SS01 | F02 | Browse lists include eligible published OOS SKU marked unavailable, but quarantine SKU is unavailable for publication/purchase. | NOT RUN |
| TC-FR-WEB-SS02 | F02 | Correct pack, variant and per-SKU eligibility, no generic cutoff or auto-publish. | NOT RUN |
| TC-FR-WEB-SS03 | F03 | Anonymous customer cannot confirm; signed-in buyer enters distinct shipping address in each order. | NOT RUN |
| TC-FR-WEB-SS04 | F03 | Show actual verified components and price-change assent, exclude 3P and unapproved promo stacking. | NOT RUN |
| TC-FR-WEB-SS05 | F03 | Prove no double charge, no oversell and orphan/late callback recovery. | NOT RUN |
| TC-FR-WEB-SS06 | F12 | Offer rightful 30-min cancellation and case tracking without invented service deadline. | NOT RUN |
| TC-FR-MOB-SS01 | F02 | Parity across languages, pack/variants, restriction and stock state. | NOT RUN |
| TC-FR-MOB-SS02 | F03 | One order/charge for client retry, accurate state and price acceptance. | NOT RUN |
| TC-FR-MOB-SS03 | F12 | Case ownership and status consistent with web, push failure does not invalidate status. | NOT RUN |
| TC-FR-ADM-SS01 | F07 | Date-stamped owner approval plus PO, vendor offer and audit evidence; no silent bypass. | NOT RUN |
| TC-FR-ADM-SS02 | F06 | Partial GRN trace from PO, block bad lot and do not sell pre-QC. | NOT RUN |
| TC-FR-ADM-SS03 | F06 | Every adjustment has recount, independent review and quarantines disputed quantity. | NOT RUN |
| TC-FR-ADM-SS04 | F02 | Published SKU has legal/product proof and approved quality status. | NOT RUN |
| TC-FR-ADM-SS05 | F10 | Old confirmed order retains immutable price, staff cannot activate pending price. | NOT RUN |
| TC-FR-ADM-SS06 | F05 | Packing verifies all accepted lines and one carrier handover event; no partial dispatch. | NOT RUN |
| TC-FR-ADM-SS07 | F05 | Manual carrier reference/photo/manifest reconciled; 2 fails RTS, customer notified prior to attempt 2. | NOT RUN |
| TC-FR-ADM-SS08 | F08 | Record custody, merchant cash receipt, fees, provider evidence separately. | NOT RUN |
| TC-FR-ADM-SS09 | F08 | Signed daily and weekly matched sources, owner approval, open variance controls, no auto writeoff. | NOT RUN |
| TC-FR-ADM-SS10 | F09 | Quarantine before availability, distinct customer refund and distributor credit states and evidence. | NOT RUN |
| TC-FR-ADM-SS11 | F14 | Enforce maker-checker, no shared admin users, 2FA for financial access, revoked access immediate. | NOT RUN |
| TC-FR-ADM-SS12 | F11 | Accurate 20–30 delivered+paid, 10–20 distinct buyers/6 weeks and positive contribution, unknown values explicit. | NOT RUN |
| TC-FR-ACC-001 | F01 | Anonymous checkout is blocked; reauthenticated eligible buyer can proceed. | NOT RUN |
| TC-FR-ACC-002 | F03 | Two orders may contain distinct addresses, with no address-book feature. | NOT RUN |
| TC-FR-ACC-003 | F13 | All checkout/product/order messages work in both languages. | NOT RUN |
| TC-FR-ACC-004 | F13 | PO, QC, reconciliation maintain amounts on language switch. | NOT RUN |
| TC-FR-CAT-001 | F02 | OOS not purchasable or reservable in both clients. | NOT RUN |
| TC-FR-CAT-002 | F02 | Interest never creates order/payment/stock hold; consent reviewed before activation. | NOT RUN |
| TC-FR-CAT-003 | F02 | Bad/QC-hold/missing-required evidence prevents publish. | NOT RUN |
| TC-FR-ORD-001 | F04 | At boundary <=30 min allowed, >30 min enters request workflow; payment effects tracked. | NOT RUN |
| TC-FR-ORD-002 | F04 | No automatic modification; customer assent and finance authorizations logged. | NOT RUN |
| TC-FR-ORD-003 | F05 | Missing SKU pauses dispatch and prompts manual customer contact. | NOT RUN |
| TC-FR-ORD-004 | F04 | No charge/order unless new explicit confirmation; unavailable items flagged. | NOT RUN |
| TC-FR-ORD-005 | F03 | After-hours order accepted but no 24-hour fulfillment SLA represented. | NOT RUN |
| TC-FR-ORD-006 | F03 | COD Checkout submits once, creates one order and stock reservation; no automatic expiry/release after 24h due to absent second buyer confirmation; clock starts on checkout success. | NOT RUN |
| TC-FR-ORD-007 | F03 | No order created on price delta until re-accepted. | NOT RUN |
| TC-FR-ORD-008 | F03 | Late payment routed to exception; no double sale/charge. | NOT RUN |
| TC-FR-PAY-001 | F08 | Cannot recognize suspense as revenue before evidence. | NOT RUN |
| TC-FR-PAY-002 | F08 | No inventing active inventory hold after 15m expiry. | NOT RUN |
| TC-FR-PAY-003 | F09 | Pending status until verifiable payout; ambiguous attempt never blindly retried. | NOT RUN |
| TC-FR-PAY-004 | F08 | Chargeback not mistaken for completed refund; owner approves losses. | NOT RUN |
| TC-FR-PAY-005 | F08 | Delivered COD not marked company cash received until documentary proof. | NOT RUN |
| TC-FR-PAY-006 | F08 | Unexplained difference escalated after two business days; no silent close. | NOT RUN |
| TC-FR-PAY-007 | F08 | Old row remains audit-visible with reason, staff and owner approval. | NOT RUN |
| TC-FR-INV-001 | F06 | Partially accepted delivery traceable to PO; rejected lot quarantined. | NOT RUN |
| TC-FR-INV-002 | F06 | FEFO does not choose expired/blocked/too-short lot. | NOT RUN |
| TC-FR-INV-003 | F06 | Self-approval prohibited and disputed units blocked. | NOT RUN |
| TC-FR-INV-004 | F06 | Trigger only when supported SKU threshold configured; no automatic disposal. | NOT RUN |
| TC-FR-INV-005 | F06 | No automatic PO/purchasing; configurable per-SKU threshold. | NOT RUN |
| TC-FR-PUR-001 | F07 | No external commitment recorded as authorized without owner decision. | NOT RUN |
| TC-FR-PUR-002 | F07 | Non-comparable entries visibly marked; no PO generated automatically. | NOT RUN |
| TC-FR-PUR-003 | F09 | Claim request not recognized as received cash/credit without proof. | NOT RUN |
| TC-FR-PUR-004 | F07 | Unknown shared amount remains UNKNOWN; no silent zero. | NOT RUN |
| TC-FR-RET-001 | F09 | No returned unit sellable until quality release with evidence. | NOT RUN |
| TC-FR-RET-002 | F09 | No universal return window hardcoded; legally mandatory exception upheld. | NOT RUN |
| TC-FR-RET-003 | F09 | No double-count or auto offset without accountant-reviewed evidence. | NOT RUN |
| TC-FR-PRC-001 | F10 | Staff draft stays inactive until owner approves. | NOT RUN |
| TC-FR-PRC-002 | F10 | Until loss budget exists, all below-cost cases rejected, even if manually requested. | NOT RUN |
| TC-FR-PRC-003 | F10 | No activation/checkout calculation without approved composition/price/returns policies. | NOT RUN |
| TC-FR-PRC-004 | F10 | No customer-visible discount without owner approval and valid loss checks. | NOT RUN |
| TC-FR-ANL-001 | F11 | Sum order contribution >0 target; fixed costs reported outside contribution. | NOT RUN |
| TC-FR-ANL-002 | F11 | Targets 20–40 SKU, 10–20 buyers, 20–30 delivered+paid; refunds handled consistently. | NOT RUN |
| TC-FR-ANL-003 | F11 | Aggregates tie to underlying events; not fictitious routes/rates. | NOT RUN |
| TC-FR-ANL-004 | F11 | Missing landed cost shown as UNKNOWN, never assumed zero. | NOT RUN |
| TC-FR-AUD-001 | F14 | Blocked if 2FA not passed; recorded change of role revokes access immediately. | NOT RUN |
| TC-FR-AUD-002 | F14 | Every sensitive event linked user/time; suspicious incident has immediate escalation evidence. | NOT RUN |
| TC-FR-AUD-003 | F14 | Design decision tracked; only marked verified after restore test and approved objectives. | NOT RUN |
| TC-FR-AUD-004 | F14 | Staff cannot self-authorize owner-only operations. | NOT RUN |
| TC-FR-NTF-001 | F13 | No marketing push; delivery failure does not change truth of order status. | NOT RUN |
| TC-FR-NTF-002 | F13 | Attempt 2 cannot proceed without recorded notification evidence. | NOT RUN |
| TC-FR-NTF-003 | F13 | Unknown provider result remains pending and communicates accurately. | NOT RUN |
| TC-FR-COD-001 | F05 | No auto-ban or preset count, justified declines do not trigger restrictions. | NOT RUN |
| TC-FR-OUT-001 | F01 | No delegate/assistant account creation or confirmation flows. | NOT RUN |
| TC-FR-OUT-002 | F11 | No personal-analytics view; history and reorder remain. | NOT RUN |
| TC-FR-OUT-003 | F07 | Single merchant-of-record company inventory only. | NOT RUN |
| TC-X001 | F06 | Maker attempts to approve own adjustment; rejected, audit logged | NOT RUN |
| TC-X002 | F03 | Callback arrives after hold timeout; verify before released and no oversell | NOT RUN |
| TC-X003 | F05 | Repeated refusal remains manual; no automatic buyer ban | NOT RUN |
| TC-X004 | F08 | Delivered not collected; no false receipts | NOT RUN |
| TC-X005 | F10 | Unapproved campaign below cost cannot activate | NOT RUN |
| TC-X006 | F11 | No customer Web purchase analytic dashboard; order history remains | NOT RUN |
| TC-X007 | F09 | Provider timeout: refund not marked COMPLETE until verified | NOT RUN |
| TC-X008 | F07 | Unapproved PO cannot be committed, even under minor amount | NOT RUN |
| TC-X009 | F05 | No split shipment created when short-picked | NOT RUN |
| TC-X010 | F09 | Return held in quarantine; 3-business-day QC timer evidence | NOT RUN |
| TC-FR-ACC-005 | F01 | Mobile missing => reject registration with specific field error; valid Egyptian mobile, email absent => account can register | NOT RUN |
| TC-C02-EMAIL-OPTIONAL | F01 | Email omitted must not block account; no forced OTP or marketing consent | NOT RUN |
| TC-COD-ONE-STEP | F03 | One Checkout confirmation generates one order number, locks price/reserves stock, no buyer second-step | NOT RUN |
| TC-COD-24H-NOEXPIRE | F03 | After 24h (incl closed hours), COD remains valid unless independently valid cancellation; no release for missing second confirm | NOT RUN |
| TC-COD-CANCEL-30M | F04 | Self-cancel at/before 30min from Checkout confirmed; later support review, not auto-refund | NOT RUN |
| TC-COD-CONCURRENT | F03 | Concurrent/retried COD Checkout never creates duplicate orders or oversells reserved quantity | NOT RUN |

F12 extension CS-T01..06: retry intake, foreign-order denial, attributed workflow, no assumed deadline, stale update/channel failure, linked domain cancellation/refund without independent money mutation — all NOT RUN. Source traceability aliases preserved, see contracts.md for corrections. No claim of 144 requirements executed.

## 11. AI Agent Database Engineering Rules — proposed until TECH-006 approval

- MUST read governance latest decisions, Master Handoff, current approved session outputs and actual code/migrations before edits. Business rules override technical convenience; no silent scope changes. Use source FR/BR/GAP/SC IDs in plan, PR and tests. Do not treat PROPOSED as approved.
- MUST use one MySQL/InnoDB database, conventional Laravel migrations/Eloquent. No repository layer mandatory, DB-per-module, Redis correctness dependency, event sourcing/CQRS, marketplace/supplier dashboard/commission, guest checkout, saved address book, split shipment, customer purchase analytics, or Flutter architecture changes.
- MUST use exact decimal, UTC, explicit FK/index/delete/null/check constraints, immutable commercial snapshots and separate financial/stock/payment/shipment/reconciliation states. No float, arbitrary enum state update, unapproved tax/rounding/fee default or synthetic cost.
- MUST preserve ledgers, per-receipt lots, released/quarantine/blocked separation, reservation invariant, FEFO and evidence; no sale of quarantined or expired units. No manual balance edit; use authorized idempotent movement with independent checker if count correction.
- MUST use one COD confirmation and 30-minute cancellation clock; no second confirmation or 24-hour expiry job. Online 15-minute hold, verify PSP state; unknown != failed; late/orphan capture suspense. No external calls inside locks, no blind charge/refund retry. Scope idempotency by actor/operation/request and payload hash; post unique effect. Durable pending rows, DB queue after commit, recover crash via scan.
- MUST validate ownership, role, financial 2FA session proof, state, version, source identity, amount/quantity caps and version-bound approval on server. No generic admin CRUD allowing raw state changes. Never expose internal costs, private notes, credentials or evidence to customers. Named actors and audit; no shared admin.
- MUST preserve original records and corrective entries; no destructive production changes. All refunds owner-approved with original source and actual evidence; no inferred receipt from delivery. No duplicate liability/settlement allocations, no unknown as zero. Supplier credit separate.
- MUST write migration with safe forward/backfill/rollback plan; use real MySQL test suite (not SQLite for locking/constraints); multi-connection race, duplicate, rollback, boundary, access/ownership, partial receipt/return, financial and restore tests. Verify EXPLAIN and indexes against actual workloads. Do not fabricate PASS or close gates because a table exists.
- MUST use least privilege, separate environments, private file storage, redacted logs, no secrets in Git or plaintext passwords; retention/DR open until approved. No speculative policies/roles/OTP/provider. If policy missing, disable only affected behavior and document gate; continue unaffected work.
- Definition of Done: source requirement linked, schema/contract/permission/transaction/test reviewed; migration and negative/race tests actually run; report failures/NOT RUN, gate status, and owner approval scope. Any breaking change uses explicit decision/delta, never silently modifies approved schema. S02 consumes this file as REVIEWED candidate, not final contract; must resolve DB/API mismatches before affected implementation.

## 12. Official engineering references

Deep Research references plus targeted verification of unique nullable indexes, FK checks, and after-commit queues:
- MySQL exact decimals: https://dev.mysql.com/doc/refman/8.4/en/fixed-point-types.html
- MySQL unique indexes (NULL semantics): https://dev.mysql.com/doc/refman/8.4/en/create-index.html
- MySQL FK and CHECK restrictions: https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html ; https://dev.mysql.com/doc/refman/8.4/en/create-table-check-constraints.html
- MySQL immediate FK checks: https://dev.mysql.com/doc/refman/8.4/en/ansi-diff-foreign-keys.html
- MySQL locking/isolation/deadlocks: https://dev.mysql.com/doc/refman/8.4/en/innodb-locking.html ; https://dev.mysql.com/doc/refman/8.4/en/innodb-transaction-isolation-levels.html ; https://dev.mysql.com/doc/refman/8.4/en/innodb-deadlocks.html
- MySQL time types and EXPLAIN: https://dev.mysql.com/doc/refman/8.4/en/datetime.html ; https://dev.mysql.com/doc/refman/8.4/en/using-explain.html
- Laravel database/migrations/queues (documentation examples, not version approval): https://laravel.com/docs/12.x/database ; https://laravel.com/docs/12.x/migrations ; https://laravel.com/docs/12.x/queues
- OWASP: https://cheatsheetseries.owasp.org/cheatsheets/Database_Security_Cheat_Sheet.html ; https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html ; https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html ; https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html

## 13. Acceptance and handoff

Export authorized by latest user request; TECH-006 remains PROPOSED pending explicit approval of reviewed design. Gates above retained. This is not executable DDL, actual MySQL validation, complete legal/finance policy, or proof of implementation. Review of full FR/BR field-level semantics and permissions remains a candidate mapping; no blanket PASS. Actual version, exact state code registry for gated V fields, lifecycle/retention, provider contracts, full invoice/tax and promo calculation, deployment/restore remain open. Historical draft/Flutter archive unavailable; mobile network compatibility must be verified in S02. No code, Project Files or source archives modified. S02 may use reviewed design for unaffected API drafts, and should record any changes as deltas rather than silently treating it as approved. Final accepted filename only after explicit owner approval: `01_Database_Design_and_Rules_APPROVED.md`.
