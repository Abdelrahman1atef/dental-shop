# S03 — Laravel Backend Architecture and Engineering Rules

**Dental Shop Egypt | v1.0 | 2026-12-04 | TECH-004B — APPROVED (design baseline only)**

**Owner approval:** “ok make sure all done and then export the file” — following the S03 final candidate and its 14 engineering corrections. Scope: approval of BE-D01–16 and S03 engineering direction, authorization to export this single file. Technical clarifications below implement that direction; neither new business policy nor approval of an unresolved gate is inferred. No application implementation, deployment, database migration or runtime test was performed.

## 0. Authority and scope

Source priority: latest explicit owner decisions → Governance v39 + DR-CLOSE-001/002, DR-GAP14-COD-001, DR-C02-CONTACT-001 → TECH-001..003 → S01 v1.1 with S02-R01..18 → S02 TECH-005 → S03 TECH-004B. S03 deltas in §11 clarify the approved technical baseline; use them only within delegated engineering scope; any incompatible consumer change or new business policy requires controlled review, not silent modification. S01/S02 source files remain unchanged.

Reviewed inputs: `Dental_Shop_Technical_Design_Master_Handoff_v1.0_AR.md` §§3,4,6,9–11; `Dental_Shop_Tech_Stack_v1.0.md` (TECH-002 overrides older proposals); `01_Database_Design_and_Rules_PROPOSED.md` v1.1 (SHA-256 `a88d704b08ab0fe44e4930afaa47f1ec0bff86a2329748ea19dfc1ba012dd437`, matches S02); `02_API_Design_and_Rules_APPROVED.md` v1.0 (SHA-256 `cbefd7bb53f4981491a9fd0537c41046ee446f09f45f46fbb7899f1e31ac9b24`), especially §§1–8,10–14; business baseline ZIP governance/gates/owner decisions and feature/traceability references. Original `.agents.rar` is unavailable; use the documented philosophy in Handoff §3.3, not a claim of direct archive or Flutter parser verification. No change to Flutter architecture. S01 retains its original filename/status; S02 records technical-baseline delegation, not wholesale business approval.

Pilot = single seller 1P, Customer Web React, Customer Mobile Flutter and Super Admin React only. No marketplace, supplier dashboard, guest checkout, split shipment, saved addresses, silent substitution, standalone customer purchase analytics. COD one confirmation at successful checkout, no 24h expiry for second confirmation; 30-minute inclusive self-cancel from confirmation subject to valid state/no handover; online reservation 15 minutes, actual PSP verification before safe release. Egyptian mobile required, email optional; no assumed OTP, provider, marketing consent or legal eligibility. Named staff, financial MFA and independent stock checker retained. Administrative gap closure does not mean ready to build or launch.

## 1. Approved engineering decision register

| ID | Decision | Status / bounds |
|---|---|---|
| BE-D01 | Conventional Laravel folder structure, feature grouping within standard directories | APPROVED |
| BE-D02 | Thin transport, direct Eloquent for simple authorized operations; services for business workflows | APPROVED |
| BE-D03 | PSR-4, typing, PHP naming, Laravel Pint | APPROVED |
| BE-D04 | Short local transaction owned by outer command service | APPROVED |
| BE-D05 | InnoDB current locking reads/atomic guards, ordered locks, ETag | APPROVED design; MySQL evidence pending |
| BE-D06 | Durable scoped idempotency and independent posting dedupe | APPROVED design; replay ambiguity §11 |
| BE-D07 | Separate Customer/Admin principals, Sanctum, policies, session MFA | APPROVED architecture; DEP-018/022 remain |
| BE-D08 | Central API envelope and exceptions per S02 | APPROVED |
| BE-D09 | Technical logs vs immutable audit vs ledger | APPROVED |
| BE-D10 | Database Queue + scheduler + durable recovery | APPROVED; operational defaults subject to tests |
| BE-D11 | Localized notifications, channel-independent business rules | APPROVED; provider/evidence gates |
| BE-D12 | Thin provider clients and verified inbox | APPROVED; no provider selected |
| BE-D13 | Local public/private storage, fail-closed scan | APPROVED; scanner/retention verification pending |
| BE-D14 | Config/secrets separation, no silent business config changes | APPROVED |
| BE-D15 | PHPUnit, actual MySQL for integrity/concurrency, contract/adapter tests | APPROVED design; all NOT RUN |
| BE-D16 | Scoped AI agent rules, skills and workflows | APPROVED backend rules; S05 unified tooling discovery pending |

Owner approval above covers candidate design; additions to physical schema and precise replay/ETag rules in §11 are controlled technical deltas, not a claim of revised source files. Version/scanner selection, job parameters and migration grouping are engineering starting points, not SLA or procurement approval.

## 2. Architecture, runtime and dependencies

One Laravel REST/JSON application, one MySQL/InnoDB database, Nginx, PHP workers, database queue, scheduler, local storage. Separate app dependencies in Simple Monorepo. HTTP is transport, service is command coordination, Eloquent is persistence, resource is response projection. Same customer API for React/Flutter, separate admin permissions. Never rely on UI to validate price, stock, eligibility or access.

```mermaid
flowchart TD
 CW[Customer Web React] --> API[Laravel REST API v1]
 M[Customer Mobile Flutter] --> API
 A[Super Admin React] --> API
 API --> DB[(MySQL InnoDB)]
 API --> FS[Local public/private storage]
 API --> Q[Database Queue and Scheduler]
 Q --> DB
 API --> P[Provider clients when approved]
 Q --> P
```

Version target for scaffolding (technical recommendation, not installed/pinned): Laravel 13.x with PHP 8.4.x, MySQL 8.4 LTS, compatible Sanctum and PHPUnit; confirm supported patches, extensions, OS/hosting compatibility and security support before actual install. Laravel 13 release documentation lists PHP 8.3+; do not automatically upgrade a working repository. Commit composer.lock, record exact PHP/MySQL/Nginx versions and extensions (`pdo_mysql`, `bcmath`, `mbstring`, OpenSSL, fileinfo, image decoder, pcntl for Linux worker where applicable), validate `composer check-platform-reqs`, `composer audit`, and run test suite on pinned versions. Exact patch pin/installation is BUILD foundation gate, not verified here. No Redis Server, Horizon, Elasticsearch, Kafka, RabbitMQ, GraphQL, microservices, Kubernetes, API gateway, CQRS, event sourcing, internal modular framework, mandatory Repository, DDD hierarchy or DI interfaces for each class. Use native framework before external packages. No unnecessary Docker/CI/hosting decisions before S05.

## 3. Folder structure and feature ownership (BE-D01)

```text
dental-shop/
├── backend/
│   ├── app/
│   │   ├── Console/Commands/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/{Customer,Admin,Webhooks}/
│   │   │   ├── Requests/          # feature groups, audience subgroups if needed
│   │   │   ├── Resources/         # explicit customer/admin/finance projections
│   │   │   └── Middleware/
│   │   ├── Models/              # flat Eloquent classes, Customer and AdminUser
│   │   ├── Services/            # feature groups
│   │   ├── Policies/            # flat, explicit mapping if needed
│   │   ├── Enums/               # feature groups if needed
│   │   ├── Exceptions/
│   │   ├── Jobs/
│   │   ├── Notifications/
│   │   ├── Integrations/{Payments,Shipping,Notifications}/
│   │   ├── Providers/
│   │   └── Support/{Api,Database}/  # plus Decimal.php, BusinessCalendar.php if used
│   ├── bootstrap/
│   ├── config/
│   ├── database/{migrations,factories,seeders}/
│   ├── lang/{ar,en}/
│   ├── public/
│   ├── resources/
│   ├── routes/
│   │   ├── api.php
│   │   ├── api/{customer,admin,webhooks}.php
│   │   ├── web.php
│   │   └── console.php
│   ├── storage/
│   ├── tests/{Unit,Feature,Integration}/
│   ├── AGENTS.md
│   ├── .env.example
│   ├── .gitignore
│   ├── artisan
│   ├── composer.json
│   ├── composer.lock
│   ├── phpunit.xml
│   └── pint.json
├── customer-web/
├── admin-web/
├── customer-mobile/       # unchanged
└── docs/
```

Braces are shorthand for folders/files; not literal names. Create folders only when needed. In `routes/api.php` register `v1` once (Laravel adds `api` prefix); audience includes prefix `admin`, `webhooks` only once; name routes using exact Operation ID; do not add old candidate routes. `/sanctum/csrf-cookie` framework bootstrap outside v1. `route:list` compare method/path/operation IDs with Appendix A; gated routes not enabled in production until authorized. No dynamic routing that bypasses policy.

| Feature | Controller/Request/Resource group | Service ownership (create only when used) | Models / domain examples |
|---|---|---|---|
| F01 Identity & eligibility | Auth, Eligibility | CustomerAuth, Eligibility | Customer, BuyerEligibility |
| F02 Catalog | Catalog | CatalogPublishing, SkuManagement | Sku, Category, SkuMedia, ProductDocument |
| F03 Cart/checkout | Cart, Checkout | CartService, CheckoutService, CheckoutQuoteService | Cart, CartLine, Order |
| F04 Orders | Orders | OrderCancellation, OrderAmendment, Reorder | Order, OrderLine, OrderAddress, OrderAmendment |
| F05 Fulfillment | Fulfillment | PickPack, Dispatch, DeliveryAttempt, CodReview | PickPack, PickPackLine, Shipment, DeliveryAttempt |
| F06 Inventory | Inventory | InventoryReservation, StockMovement, StockCount, QualityControl | Lot, StockBalance, StockMovement, Reservation, StockAdjustment |
| F07 Purchasing | Purchasing | PurchaseOrder, GoodsReceipt, LandedCost | Distributor, DistributorQuote, PurchaseOrder, ReceiptLine |
| F08 Finance | Payments, Finance | Payment, Settlement, Reconciliation, FinanceAdjustment, Chargeback | PaymentAttempt, ProviderWebhook, CompanyReceipt, FinanceEntry, Reconciliation |
| F09 Returns | Returns | Return, Refund, DistributorClaim | ReturnCase, ReturnLine, Refund, RefundAttempt, CreditNote |
| F10 Pricing | Pricing | Pricing, PriceApproval, Campaign | PriceChange, Bundle, Campaign |
| F11 Reports | Reports | Reporting, Contribution (gated formula) | derived queries, OperatingExpense, ShipmentCost |
| F12 Customer service | SupportCases | SupportCase | SupportCase, CaseEvent |
| F13 Notifications | Notifications, Operations | NotificationDelivery, InventoryAlert | NotificationEvent, AdminAlert, OperatingHour |
| F14 Security | Security, Audit, Evidence | AdminAuth, AccessControl, Audit, Evidence | AdminUser, AdminRole, Approval, AuditEvent, DocumentEvidence |

Names are implementation conventions not an exhaustive class inventory; map Eloquent explicitly to physical names (`PurchaseOrderLine` etc.). Example F04: `Http/Controllers/Api/V1/Customer/Orders/OrderController.php`, `.../Admin/Orders/OrderAmendmentController.php`, `Http/Requests/Orders/CancelOrderRequest.php`, `Http/Resources/Orders/OrderResource.php`, `Services/Orders/OrderCancellationService.php`, `Models/Order.php`, `Policies/OrderPolicy.php`, `Enums/Orders/OrderStatus.php`, `tests/Feature/Orders/OrderCancellationTest.php`. No duplicated business logic in audience controllers. Cross-feature service calls are allowed in one monolith, no circular dependency.

## 4. Layer responsibilities and coding conventions (BE-D02/03)

| Component | Required | Forbidden |
|---|---|---|
| Route/Middleware | exact method, group, operation ID, JSON, principal, locale, correlation, limits, CSRF | generic business workflow |
| Form Request | allowlisted fields, strict type/shape, scoped policy, normalize only contract fields | writes or expensive external calls |
| Controller | typed input, authorize, delegate, response/status | complex logic, raw model, broad catch |
| Service | command validation from current state, transaction, cross-model orchestration | HTTP response/request globals, vendor calls inside tx |
| Model | casts, relations, scopes, local invariants, explicit fillable fields | entire checkout/finance workflow, hidden write observers |
| Resource | explicit DTO, stable types, localized fields, no lazy unbounded loading | mutations, policy bypass, raw serialization |
| Policy/Gate | actor/capability/ownership/evidence scope | mutation, implicit owner bypass |
| Job/Command | retrieve fresh state, claim and call same service, recovery | duplicate domain rules, serialize secrets/PII |
| Integration | provider request, auth/signature, timeout, verified mapping | business authorization, state transition by itself |
| Notification | render/send allowed message | change order status or infer consent |
| Exception renderer | S02 code/status/locale, safe report | expose stack traces/SQL or swallow faults |

Simple reads or non-sensitive descriptive CRUD may use Eloquent directly in controller after auth/validation (with version and transaction if contract requires). Complex or reused business action belongs in service; avoid god service or one-class-per-trivial-method. Application classes PascalCase, methods/variables camelCase, tables/columns snake_case, model singular; URL kebab-case plural per S02; constants UPPER_SNAKE_CASE, backed enums explicit string values. English code/identifiers/comments; AR/EN localized messages. PSR-4, strict types in new app files, PHP type/return declarations, readonly DI when appropriate; no unnecessary interface, inheritance, generic repository or abstract BaseService. Laravel Pint formatting. No hidden money/stock updates in observers, accessors or UI. Use Eloquent `$fillable` or explicit assignment; never `$request->all()` into model. Use parameter-bound queries and allowlisted sort/filters, select only needed fields, eager load bounded relations, pagination capped by S02, aggregate SQL with correct decimal types, EXPLAIN critical queries. Test N+1 and index usage; no fabricated throughput targets.

Shared helpers only when used: `Support/Api/ApiResponse`, `ApiExceptionRenderer`, `VersionGuard`, `Support/Database/TransactionRunner`, `Decimal`, `BusinessCalendar`; services `IdempotencyService`, `ApprovalService`, `AuditService`. No new internal framework. BusinessCalendar depends on approved working-day rules; no assumed Egyptian weekend/holiday policy for finance.

## 5. API transport, validation and error handling (BE-D08)

S02 §1/4/5 is canonical. HTTPS JSON UTF-8; Accept application/json; Accept-Language ar/en default/fallback ar; IDs strings, opaque public ID for customers/skus/orders/return_cases/support_cases, scoped line_key, controlled decimal IDs elsewhere. Do not cast unsigned BIGINT identifier to PHP int or float; use string handling, decimal numeric comparison, custom key handling if Eloquent hydration/insert casts overflow; exercise upper-bound IDs via actual PDO/MySQL and model create/read/binding (no claim supported by default). PK still AUTO_INCREMENT; no global ULID conversion. Internal DB references use internal ID; Resource maps every FK to target public representation where applicable. Dates UTC ISO8601 up to six decimals, DATE as date only, Cairo business day. Money DECIMAL(14,2) output fixed two-decimal strings; Cost DECIMAL(18,6) fixed six; BCMath exact strings with sufficient intermediate precision, no float, no scientific notation; do not truncate intermediate results or invent rounding/tax/allocation formulas; provider minor-unit conversion only adapter. Unknown null, not zero. Qty integer positive within UINT32/domain cap, signed stock deltas decimal strings as defined. Public mobile normalized Egyptian E.164 +201[0125][0-9]{8}, email optional, no OTP assumption.

Success `{status:true,message:string,data:T|null}`; list adds top-level `pagination:{current_page,per_page,last_page,total,has_more}`. Error `{status:false,message:string,code:string,data:null,errors?:{field:[string]}}`. No 204 for JSON; binary, framework CSRF, provider ACK exceptions. No raw `JsonResource` wrapper, no `meta` extra required. `X-Request-ID` server generated on every response; normalize even infrastructure errors where possible (Nginx limits/custom error location, no HTML body for API). `page>=1`, `per_page` 1..100 default 20, empty array beyond last, last_page min1, stable sort ID tie, filter/sort/search exact S02 per route, escape LIKE wildcard and parameter bind, no arbitrary query column. Query/multipart typed lexical parse only where contract permits; JSON strict actual number/bool/string/object/array, not numeric strings for ints. Reject unknown keys (top-level and nested), malformed JSON 400, unsupported content-type 415, preserve absent vs explicit null, trim only declared strings, disable/target ConvertEmptyStringsToNull as required. Reject duplicate ambiguous JSON keys before canonical hash or use parser policy tested, no unapproved input coercion. Validate path/header and body before effect. Same scope for list/detail/exists and route binding.

| HTTP | code(s) per S02 |
|---|---|
| 200/201/202 | contract-specific success; 202 durable accepted, not paid/refunded |
| 400 | BAD_REQUEST |
| 401 | UNAUTHENTICATED; Bearer challenge when relevant |
| 403 | FORBIDDEN / MFA_REQUIRED / CSRF_FAILED (normalize Laravel 419) |
| 404 | RESOURCE_NOT_FOUND incl foreign scope |
| 405 | METHOD_NOT_ALLOWED + Allow |
| 409 | INVALID_STATE_TRANSITION, INSUFFICIENT_STOCK, PRICE_CHANGED_RECONFIRM, HOLD_EXPIRED, IDEMPOTENCY_CONFLICT, REQUEST_IN_PROGRESS, OWNER_APPROVAL_REQUIRED, POLICY_NOT_APPROVED, QUALITY_HOLD, PAYMENT_UNKNOWN, SKU_NOT_ELIGIBLE, ALLOCATION_EXCEEDED, DUPLICATE_REFERENCE, CANCEL_WINDOW_CLOSED, CARRIER_EVENT_UNVERIFIED, NOT_CONFIGURED |
| 412 | VERSION_CONFLICT |
| 413 | FILE_TOO_LARGE |
| 415 | UNSUPPORTED_MEDIA_TYPE |
| 422 | VALIDATION_ERROR + field errors |
| 428 | PRECONDITION_REQUIRED |
| 429 | RATE_LIMIT_EXCEEDED + Retry-After |
| 500 | INTERNAL_ERROR |
| 503 | SERVICE_UNAVAILABLE only before durable acceptance |

One central exception renderer in bootstrap/app.php per pinned Laravel; report separately, safe locale messages (lang/ar,en), stable codes; business exception takes code/context, not HTTP response. Domain rejection 409, stale precondition 412, missing 428; no blanket 200 or exposing debug stack. S02 route-specific status dominates generic table. Read GET never creates cart or changes state. API contract check fixtures in §13. No independent API change by AI agents.

## 6. Authentication, authorization and security (BE-D07)

Separate authenticatable `Customer` (`customers`) and `AdminUser` (`admin_users`); configure `password_hash` mapping to native Laravel hash API once mechanisms selected; disabled/missing credential denied. Separate web guards/providers, session namespaces/cookie isolation; test coexistence on same browser, distinct session/CSRF context; do not merely add both guards to global Sanctum list and accept whichever first. Customer web cookie guard + CSRF; admin cookie guard only (no bearer); mobile customer bearer via dedicated route, token returned once, only customer morph type. If using Sanctum's session-first behavior on customer routes explicitly validate principal type and credential channel; admin route never fallback to bearer; reject ambiguous credentials rather than leaking. Use route-scoped session/cookie middleware or isolated same-site origins/config verified at build; no invented hostnames. HTTPS Secure HttpOnly session cookie, appropriate SameSite, exact CORS allowlist credentials; no wildcard, no token in URL/localStorage. Session ID regenerate on login, logout revoke applicable credential and session/CSRF proof, not unrelated account. Check active and auth_version each protected request including replay. Role grant/revoke and disable invalidate relevant sessions/tokens, recheck current grant under mutation serialization for sensitive operations; no stale cached grants. Add customers.auth_version per §11; token version binding via revoke on credential changes and verified current auth state; no duplicated plaintext token. No admin role escalation/last authorized owner lockout. Owner protected admin routes require current MFA except explicit bootstrap/challenge/enrollment/logout as authorized in S02; all finance reads/writes/exports/reports/financial evidence/audit require F and current MFA; factor enrollment not proof. Challenge bound to actor+session+auth_version, single-use, limited attempts, short expiry; no bypass via admin bearer or owner Gate::before. DEP-018/022 decide recovery/verification/MFA mechanism; gated commands fail closed, never assume OTP or force a provider.

P public browse, C customer own scope, A named staff with operation grant, F A+finance MFA, W verified provider only; internal job actor System with explicit command and originating authorized operation reference, never grant arbitrary admin. Each S02 row includes PERM/source, role mappings not invented. Scope queries before binding or use parent scoped bindings; authorize again inside sensitive service, recheck state under lock; out-of-scope 404, insufficient grant 403. Maker/checker independent for every stock adjustment including owner maker; owner approves PO before commitment (owner-created still recorded approval and required review), price/discount before active, loss-budget + specific below-cost approval, refund before execute, weekly finance review and write-off per rules. Approval record subject type/id/version/hash, immutable decision + evidence; compare canonical approved content on apply, not current optimistic version after approval bump; content change invalidates approval. Actor/time server-controlled. Field-level DTOs distinct; no costs, margins, provider refs, private notes or other identity in customer/ordinary ops; finance permission for rows, filters, exports and evidence.

Rate initial S02: public IP 120/min, principal 120/min, login 5/min identity+IP and aggregate IP limiter, checkout 10/min, sensitive commands 20/min, uploads 10/min; tune S05. Generic auth errors, no enumeration; no sensitive body in logs, no secrets in git; APP_DEBUG false; password native hashing configured after policy; no PAN/CVV in application. Nginx TLS and trusted proxies configured explicitly. Test revoked permissions during replay, foreign parent-child ID, MFA proof expiry/revocation, separate login/logout, CSRF, admin bearer rejection. OWASP reference in §17.

## 7. Transactions, concurrency, money and idempotency (BE-D04/05/06)

Outer command owns DB::transaction; nested helpers do not independently commit. All local writes, required audit and idempotent result atomic. Only short indexed locks; resolve IDs without locks then acquire in canonical order and re-read actual relationships, current state, versions, grants and quantities. Use current locking reads, not stale RR snapshot for guards. No external I/O, file scan, notification or provider call under tx. MySQL RR default candidate, test real isolation; no assumption of snapshot correctness. Use one bounded retry loop max 3 total on confirmed concurrency errors after rollback (including configured lock timeout only when full rollback verified), jitter, not nested retry; never retry business rejection or an unknown external charge. Audit success atomic; denied/security event separately after rollback with safe fields. No cache-only dedupe, no distributed lock needed. Use unique constraints and guarded update affected-row checks.

Lock ranks: I scoped idempotency row → actor authorization guard (customer/admin row for mutable grants, if needed before business roots) → customer then cart then existing order roots → liability/source financial/PO roots → SKU IDs numerical ascending → lots by ID then balances by lot ID → detail rows by stable type and ID → append ledger/audit/event. Where additional nonfinancial aggregates (category tree, count, support, shipment, pick, return) serve as root/version guard, resolve their parent first; acquire root before SKU if operation reads its version, otherwise acquire detail after SKU; all writers of same record follow one rank. Appendix A supplies per-operation lock groups; group semantics in §7.1 are authoritative, verify actual SQL query plans and FK implicit locks at BUILD. Avoid acquiring Order after SKU (inventory-only flags exception then schedules separate order task). Acquire SKU locks by individual indexed PK reads in ascending numeric order when query optimizer order is not guaranteed; FEFO selection after locks by expiry then ID, not lock order. All lot creation/eligibility changes serialize via SKU, customer eligibility via customer root plus SKU for rule edits. Financial source ordering canonical by root type rank then ID: payment_attempts, cod_collections, company_receipts, unapplied_receipts (resolve canonical underlying payment/company first), finance_entries, purchase_orders, settlements, reconciliations, refunds/variances/adjustments and child details; never reverse source→target. Order exists: lock order before any source. New rows insert under parent/root serialization; no lock for nonexistent PK alone; unique constraints backstop. Cross-source workflow resolves all sources before lock; never discover a new lower rank then lock it, abort/replan. Evidence records immutable, check scoped access; source proofs append, no locking every audit row. For role assignment/disable lock active owner-capable admin rows in ascending order under same authorization control, prevent concurrent last-owner removal; category cycle check serialize topology changes (lock relevant ancestry in ascending order and re-evaluate; if no stable root use all categories for small Pilot during topology edit), test phantom/creation. For routine noncritical single-row V edits atomic compare-and-update in transaction.

### 7.1 Command lock group definitions (used in Appendix A)

| Group | Roots and effects (I prefix when flagged I; V check under root locks) |
|---|---|
| AUTH-C | customer by normalized identity, auth challenge if applicable; unique mobile; regenerate/revoke outside tx safely; no business checkout; gated proof |
| AUTH-A | admin root/session proof, active grant check; gated MFA; role/disable use ACCESS |
| CUSTOMER | customer root, eligibility/restock/push as named; SKU lock if changing eligibility/rule dependency, no stock changes |
| CATEGORY | category topology serialization as above; version, no auto SKU publish |
| SKU | SKU root, evidence/media/rule/price child; price/eligibility/publish guarded; no external calls |
| CART | customer→active cart; referenced SKU if validating current purchase rules; no reservation; cart version |
| PREVIEW | read-only authorized consistent calculation; no hold, quote only complete; commit will re-evaluate |
| CHECKOUT | customer→cart→SKU→lot/balance→new order/revision/reservations/attempt; unique cart_id; commit cart converted; no external charge inside |
| ORDER | existing order→financial roots if cancellation/amendment affects money→SKU/lot→reservation/amendment; lock all affected SKU; safe release, exact assent |
| REORDER | customer→active cart→read owned historical order (lock order before SKU if needed)→SKU; fresh current quote, no history overwrite |
| PICK | order→pick root (version)→SKU→lot/balance→pick/reservations; correction append reversal, dispatch consumes on actual evidence only |
| DELIVERY | order→shipment root→attempt/notice; related collection root before shipment detail if financial fact; no third attempt |
| RTS | order→shipment/return root→SKU→lot→return intake; quarantine only |
| COD-REVIEW | customer→COD review root, approved reversible restriction; no auto penalty |
| RECEIPT | PO→receipt root→SKU→lot/balance→receipt lines/QC; actual arrival and accepted qty separate |
| LOT | SKU→lot/balance→reservations; flag exception, do not acquire order afterward |
| COUNT | count root/adjustment version→SKU→lot/balance→count line; independent approval, current balance version/recount; no order lock |
| PO | PO/distributor roots (distributor before PO when both needed; no SKU→PO path)→SKU→PO line/proof; exact owner approval before commit |
| PAYMENT | order if any→canonical payment liability→SKU/lot when holds affected→details; provider query outside tx |
| COD | order→COD source→shipment/collection details; verified gross not company receipt |
| SETTLEMENT | finance source roots→settlement→lines; actual fees/evidence, no implicit payment |
| CASH | company receipt/source proof; unique bank/cash reference; append fact |
| ALLOCATION | company receipt/source finance roots→settlement→allocations; net cap, signed approved reversal only |
| SUSPENSE | order if resolved to one→underlying liability→unapplied receipt; exact proof/approval; no new order auto |
| RECON | finance sources→reconciliation root→lines; version/revision distinct; no overwrite approved revision |
| VARIANCE | original finance source→reconciliation→variance; append correction and approval |
| FIN-ADJUST | original finance entry/source→adjustment root→reversal/new entry; evidence/approval exact |
| CHARGEBACK | order if any→payment liability→chargeback; cap shared with refund; evidence not guessed |
| WEBHOOK | verified inbox insert/claim in short tx; release before external query; domain rank then inbox fencing check last, apply effect+processed atomically |
| RETURN | order→return root→SKU/lot if intake/QC→pick/return lines; cap across active/received and RTS |
| RETURN-POLICY | policy root/scope serialize activation/retirement; gated legal policy; no live defaults |
| REFUND | order if any→canonical liability→refund→attempt; owner approval/cumulative cap; execute outside tx |
| CLAIM | PO→claim root→receipt/SKU/lot if physical return→details, separate credit/refund |
| CREDIT | PO/claim→credit root/finance source as applicable, append verified credit; no customer refund |
| PROMOTION | bundle/campaign root→SKU sorted; draft only until DG-04; no invented formula |
| REPORT-FACT | order/shipment or expense source root if applicable, immutable evidence and cost; missing cost null |
| CASE | order→support case root→event; separate authorized command for stock/finance, no implicit effect |
| ALERT | alert root (SKU first if stock-related)→ack/close; no automatic PO |
| HOURS | operating schedule scope/root sorted; prevent overlap only per approved hours policy |
| ACCESS | lock relevant named admin roots sorted, role assignments; invalidate auth_version, enforce last-owner guard |
| SECURITY-REVIEW | review root, immutable audit references; complete/escalate evidence |
| EVIDENCE | scan outside tx, actor/source authorization, append evidence after clean file staged; idempotency cleanup |
| READ | no write locks; authorized scope, bounded projection; consistent snapshot for report if needed |

Rank refinement: any group using an aggregate both as version root and detail must always lock it at the same earlier rank across competing writers (e.g. order→shipment/return/pick roots before SKU, then their details). Financial roots before inventory; for combinations with claim/credit or return/pick roots, resolve complete set and preserve source rank; no path locks detail then parent. Inventory-only commands never lock order-associated return/pick/shipment roots. Validate this with SQL-level tests, especially mixed groups, FK and locks on source types. This is a design lock map, not proof of actual acquisition by SQL engine.

### 7.2 Idempotency and ETag

S02 I operations require UUID v4 `Idempotency-Key`; unique `(actor_scope,operation,request_key)` in `idempotency_records`. Scope principal kind+ID; canonical normalized inputs plus method/operation/path IDs, original If-Match, quote/assent hash, multipart content SHA256 and metadata; object keys sorted, semantic array order preserved, exclude locale/request correlation only, no secrets logged. Claim inside same tx as local effect, unique insert with duplicate-key handling (do not use updateOrCreate to overwrite). If unique insert conflict, read existing current row safely after rollback/retry as needed; same hash completed => fresh authorization then safe replay (before checking current precondition); mismatch 409 IDEMPOTENCY_CONFLICT; processing 409 REQUEST_IN_PROGRESS and Retry-After when known; local concurrent request may wait bounded time then replay; rollback leaves no completed result. Different key still cannot create second order for same cart or duplicate posting via domain uniqueness. Keep safe_result minimal logical IDs, status/version/result facts; no full PII, token or payment URL, expiry must never permit duplicate effect (retention DEP-017). External operation persisted first, stable provider key per attempt, no new attempt after unknown. Reconstruct exact allowed DTO or block affected route until S03-G06 replay contract verified. For immutable snapshots use original revision; for mutable DTO current authorized projection with original result identity/status and fresh GET guidance is proposed clarification, not byte-for-byte old state; see §11 for consumer gate. No silently shortened response.

V operations require exact strong If-Match received from relevant aggregate; ETag `"vN-<variant>"`, variant collision-resistant fingerprint of resource type+public/internal identity+principal/representation variant+full representation data (incl locale, permission, derived fields and content coding if relevant). No weak tag or wildcard for V; reject malformed according S02. Generate deterministic canonical serialized representation; if time-dependent action/link changes, strong tag must change too; use stable or null ephemeral fields as contract allows, never label different representation with same strong ETag. Use fresh authorized representation under root locks, compare exact opaque tag, bump root version on relevant child changes; if aggregate representation derived from payment/refund/etc update relevant root version transactionally or include fresh projection in tag. Cross-resource/actor reject 412, missing 428; do not accept body version substitute. For I+V check replay first after fresh auth; replay must not carry historical ETag as current. Approval uses separate content hash/revision from optimistic version.

## 8. Business workflows and invariants (F01–F14)

- Identity/catalog: account required at checkout; lawful published SKU can remain visible out of stock, no order/reserve from restock interest. Restricted SKU default deny pending DG-06. No price/stock/eligibility computed by UI as authority. Category activation ≠ SKU publish; legal/quality evidence and approved actor/price gate DG-01/06. Product tracking/pack history immutable. No saved addresses.
- Checkout F03-API-007 preview read-only POST; complete authoritative quote token via Laravel Crypt authenticated encryption, initial 5 min. Bind customer/cart ID+version, normalized address hash, payment method, full price breakdown hash, policy/version, issued/expires; no plaintext PII, no quote table. F03-API-008 validates exact token and current cart/price/coverage/eligibility/stock under locks; price conflict 409 PRICE_CHANGED_RECONFIRM then fresh preview and assent, not a second COD confirmation. Create order/current_revision 1, line/address snapshots, reservations and converted cart in one transaction. COD `confirmed`, `committed`, expires_at NULL, confirmed_at UTC, self_cancel_until +30m, payment unpaid until actual collection. Online `awaiting_payment`, held expires +15m, pending/initiated durable attempt before external call; 201 or 202 per S02, no claim paid. At 15m verify provider outside lock, reacquire order/source/SKU locks and revalidate. Definitive unpaid release; unknown/pending protected exception; verified success only if valid hold+ref/amount/currency; late/orphan receipt suspense, no automatic order/stock resurrection. User redirect never confirms payment. Late payment reallocation path gated; otherwise owner-approved refund.
- Orders: order_state created/awaiting_payment/confirmed/picking/packed/handed_to_carrier/delivered/cancelled/return_to_sender/return_in_progress/closed/exception. payment_state unpaid/pending/unknown/paid/failed/review_required, delivery_state not_dispatched/handed_over/in_delivery/delivered/rts_pending/rts_received/exception, refund_state none/pending/partial/completed/review_required; distinct verified projections, do not flatten. State transition commands only, no arbitrary PATCH. Self cancel inclusive 30m state/no handover guard; after via support, refund separate. Reorder fresh cart current price/eligibility, explicit versioned assent to replace cart, no saved address. Amendment prehandover only, exact customer assent after_snapshot and finance approval when required; append revision/address/lines and update totals/reservations atomically; preserve history. DG-02 shortage/nonresponse pause+evidence, no silent substitution/cancel or split dispatch.
- Inventory: per receipt layer internal lot even untracked, manufacturer lot not invented. Physical = released+quarantine+blocked; reserved=sum held+committed+exception, subset released; sellable = released-reserved only if unblocked/eligible/unexpired/safe shelf life. Quarantine/blocked not double subtracted. FEFO dated expiry then ID (undated only approved tracking policy); lock by numeric ID separate from FEFO. Reserve updates reservation+reserved_qty in same tx, not physical movement. Consume on evidenced full handover only: decrease released+reserved, append movement, mark consumed. Receipt quarantine, QC per uninspected quantity release/reject/block; no QC bypass. Blocking lot stops sale immediately even if released remains to protect reservation; flag exceptions and coordinate separately. Weekly count snapshot balance version, recount and independent checker even owner maker, no post rejected/disputed, movement and projection atomic. Damage/disposal correction under approved SOP or count/recount only. No direct balance/status patch or financial history erasure.
- Purchasing: owner-approved PO and proof before commitment, source quote/document must match supplier/SKU/pack/cost or approved deviation, hash includes proof; partial actual receipt vs accepted quantity, discrepancy/excess not accepted before approved exception; actual receipt evidence and quarantined stock, cost snapshots per receipt/pick; landed costs per receipt line, no double count. Supplier comparison human, no auto-selection. Historical prices unchanged.
- Fulfillment: one shipment/order, complete validated pick, immutable pick lines + reversal prehandover only, reserve replacement safe, no handover after incomplete QC/stock. Carrier booking external outside locks; unknown booking not blindly duplicated. Attempt2 only after failure1 and verified same-shipment notice prior; max two; failure2 RTS, actual returned goods quarantine. COD refusal manual reversible owner review, no automatic ban. Delivery and money custody separate facts.
- Finance: verified PSP receipt once with provider scope/reference and posting key, unknown not failure, late/orphan suspense shared underlying liability. COD gross collection ≠ settlement statement ≠ actual company receipt ≠ allocation ≠ reconciliation. Daily review, weekly owner approval; investigate all differences, escalate after two business days, overdue next business day after contractual due; no invented calendar/fee. Append corrections, exact approval/evidence, no destructive ledger change. Refund exactly one source, shared underlying liability lock, cumulative owner-approved/submitted/pending/unknown/completed and chargeback effects cap, verified completion only; no automatic refund from cancellation/complaint/RTS/credit. Failed retry only definitive and authorized. Alternate COD payout gated. Cost/margin/contribution/expenses separate, unknown null and incomplete; no invented rounding or below-cost authorization.
- Returns: customer line_key mapped to actual shipped pick lines; active+received caps across returns+RTS, actual lot evidence, quarantine on arrival; QC within 3 business days, mismatch separately isolated, no false lot. Wrong/defective return shipping company covers (BR-041); operational method DEP-010/039 gated. Supplier claim and credit independent of customer refund; no automatic credit acceptance.
- Pricing: owner price/discount approval before activation, below cost only approved numeric loss budget + specific approval. Bundles/campaigns draft until DG-04, no cart bundle table/formula or automatic active endpoint. Reports F only where sensitive, derived with null incomplete inputs, no customer analytics. Customer service case intake/tracking separate from approval/financial commands; CS-01 assignment/closure/reopen/authority gate, private notes staff only. Notifications localized AR/EN, optional push independent marketing consent, failure doesn't reverse order; C-14 evidence before attempt2. F14 individual accounts, financial MFA, review logs daily and escalate suspicious events, backup/restore Q21 pending.

## 9. Queues, integration, logging and audit (BE-D09–12)

Use Database Queue with supervised worker, scheduler `schedule:run` each minute in hosting chosen later, restart workers on deployment. `afterCommit()` dispatch only after durable record; crash between commit and dispatch recovered via scheduler scan of pending domain records (not generic outbox framework). Each Job accepts IDs, resolves fresh state, invokes same service; no duplicate business rules. `provider_webhooks`, `notification_events`, payment/refund attempts own durable intent; claim/fence lease as §11. Each successful provider event domain effect + processed marker one tx, no external request while locked. Worker short claim transaction, external verify/call outside locks, re-acquire domain then event lease token and apply; if expired/stale abort write, recover via authoritative provider. Duplicate same event hash ACK per provider after durable persistence, differing hash conflict quarantine/audit without erasing processed fact. Signature raw bytes before parsing, provider/merchant allowlist, timestamp/replay guard per contract, IP only defense in depth. Invalid signatures audited without consuming verified inbox key. Safe replayable normalized event only (no PAN/CVV, tokens, raw PII); out of order query PSP authoritative, confirmed capture not regressed by failure. Wrong amount/currency/reference/merchant exception and verified money suspense. Payment/ship notifications provider clients isolate mapping/timeout/auth; interface only when useful (mocking or multi-provider actual need), no generic plugin platform. External reference unique scope kind+provider+merchant; provider ACK exact contract, no app session/CSRF blanket bypass. Browser redirect navigation only, poll own payment endpoint. Stable provider idempotency key, verify unknown before retry; if no status inquiry/idempotency, manual authorized reconciliation; not blind retry.

| Setting | Initial engineering default / verification |
|---|---|
| HTTP connect / total outbound | 5s / 15s per attempt (S02) |
| Interactive client read deadline | 30s (S02; not SLA) |
| Safe GET retries | max 2, jitter, Retry-After 429/503/transport; no other 4xx |
| Job timeout | 60s; per job adjusted if justified |
| Database queue retry_after | 90s, always greater than worker timeout |
| Work lease | 120s initial; longer than job execution, renewal only if safe |
| Safe job attempts | 3 total, backoff 10s then 30s; no blind financial retries |
| Recovery scan | every minute candidate, bounded batches by status/next_attempt_at |

| Job/command | trigger / durable source and effect |
|---|---|
| InitiatePaymentJob | committed payment attempt, provider key; verify after ambiguous call |
| VerifyPaymentJob / ReviewExpiredPaymentHoldJob | pending/unknown/15m due; verify external then lock current order/source/stock |
| ProcessProviderWebhookJob | verified inbox, fenced claim; apply exactly once |
| ExecuteRefundJob / VerifyRefundJob | approved durable refund_attempt, provider proof, same key and shared liability cap |
| SendNotificationJob | notification_events dedupe_key, locale/channel preference, no duplicate proof |
| ScanInventoryAlertsJob | approved per-SKU thresholds, bounded; no auto procurement |
| ActivateApprovedPriceJob | exact approved effective price/version/hash, re-evaluate policy |
| EscalateFinanceVarianceJob / overdue scan | approved business calendar, unresolved differences/receivable, no auto write-off |
| ReviewSecurity / reconciliation / count / return QC reminders | daily/weekly/3 business days as applicable; humans review, no automatic approval |
| Backup/restore | schedule/retention/RPO/RTO Q21 OPEN |

Scheduler `withoutOverlapping()` with DB cache lock only if needed, not replacement for domain locks, stale lock recovery. Recovery job scans indexed bounded pages and claims only due/stale records; no unbounded retries; failed_jobs monitoring/escalation, manual retry only through authorized safe path. Notification failure does not cancel order; if provider send result unknown do not assert sent; C-14 must have verified actual proof, not enqueue or push assumption. No COD 24h expiry job. S05 monitoring alerts (queue age, failed count, recovery backlog, correlation) thresholds pending.

Logging: structured request ID, operation ID, actor/subject safe IDs, result code, duration, retry/conflict/queue state, provider scope; levels DEBUG local, INFO meaningful, WARNING recoverable, ERROR failed operation, CRITICAL integrity/finance/security. No full request body, passwords, tokens, auth headers, phone/address/notes, PAN/CVV, private payload. `APP_DEBUG=false` production. Audit events append-only, actor type+ID, action/subject, approved reason, safe previous/new state, approver and version/hash, time UTC, correlation, evidence ID typed and authorized; success within local tx, denial outside rollback; avoid sensitive content in audit payload, financial evidence protected. No ledger replacing logs or logs replacing ledger. Daily security review with immediate owner escalation per source. Linked corrections rather than overwrite. If audit write fails during required command, rollback. Audit access scoped to source incl financial MFA.

## 10. File storage, configuration, migrations (BE-D13/14)

Local disks: `storage/app/public/{products,categories,banners}` for published approved public content only; draft product image private until publication, prevent disclosure via predictable public URL. `storage/app/private/{eligibility,purchasing,invoices,finance,returns,staging}` outside webroot; only approved public link mapping, never symlink entire storage. Verify actual MIME/magic/decode, allowlist PDF/JPEG/PNG for evidence candidate, image JPEG/PNG, 10 MiB evidence / 5 MiB image S02, reject executable/SVG/archive, size before storing, pixel/decompression limits, random path, sanitize display name, hash/provenance, scan private staging before evidence reference, fail closed if scanner unavailable; ClamAV candidate only, not selected/deployed; re-encode public images strip metadata. No customer upload feature beyond approved proof workflow. Private download every time authorized by source+F when financial; attachment/nosniff, no raw path or persistent public signed URL, safe streaming/size/range limits. File+DB not atomic: scan and stage outside tx, durable file before commit, delete only orphan after safe reference check, never delete evidence merely after timeout; reconcile orphan/stale files, retention DEP-017. Back up DB and files consistently, test restore integrity and evidence hashes before launch Q21.

Use config/*.php, services.php and env only via config, `.env.example` placeholders, secrets external restricted, rotate and never log. commerce config for stable approved technical constants only, e.g. quote validity; commercial policy values centrally controlled and versioned per decision; no mutable prices/roles/taxes via env. Separate local/test/staging/production; DB least privilege runtime no DDL, migration credentials separate, secrets/test fixtures not prod; config cache safe; Nginx PHP-FPM workers tuned in S05. Test migrations under actual supported MySQL strict mode, utf8mb4 collation AR/EN and binary IDs, UTC DATETIME(6); explicit PK/FK/unique/check/restrict and indexes from S01+delta. Phases: identity/evidence/approvals → catalog → distributor/PO → receipt/lots/balances → carts/order/reservations → pick/shipment → payment/finance → return/claims → pricing/notification/support/report → cross-table constraints. Actual FK dependency topological ordering; cycles add FK after tables; never disable checks to hide violation, MySQL DDL implicit commit not transaction rollback guarantee; forward-safe migration and tested backup/restore, no destructive production rollback. Framework stock migrations `jobs`, `failed_jobs`, DB sessions, `personal_access_tokens` customer-only, DB cache/cache_locks if needed, job_batches only used, recovery/reset table only after DEP-022; exact stock migration columns from pinned Laravel/Sanctum, no speculative framework schema. No hard delete history, targeted draft cascade only per S01, no global SoftDeletes.

## 11. Controlled reconciliation register (S02-R01–18 and S03-G01–14)

The following technical deltas are applied to the effective design, not edits to source files. All migrations, data backfill, constraint tests and consumer tests NOT RUN. New schema/contract clarifications are disclosed explicitly. Never introduce a live route or permission because a supporting table exists.

| S02 delta | Implementation obligation / acceptance evidence |
|---|---|
| R01 | Resource string IDs, scoped public binding and line_key; no leaked internal IDs, large-ID fixture (§5) |
| R02 | DECIMAL and BCMath, fixed scale and PSP conversion; exact arithmetic test (§5) |
| R03 | Central envelope/error/pagination and consumer fixture (§5,13) |
| R04 | Separate order/payment/delivery/refund projections and enum transitions (§8) |
| R05 | Authenticated encrypted quote binding, 5m, no quote table; stale/tamper/foreign test |
| R06 | Protected exception included reserved_qty; reconcile balance and reservation sum |
| R07 | `pick_pack_line_reversals`: bigint PK, pick_pack_line_id UNIQUE FK RESTRICT, reason VARCHAR(500), actor_admin_id FK, occurred_at DATETIME(6), operation_key VARCHAR(120) UNIQUE, created_at; append only, no reversal after handover; effective picks exclude reversed |
| R08 | INT UNSIGNED version NOT NULL DEFAULT 1 CHECK >=1 on categories/lots/admin_users/admin_alerts/operating_hours/credit_notes/security_reviews/reconciliations as missing; buyer_eligibilities already versioned; child SKU/count version; no duplicate auth_version or revision; test stale/child changes |
| R09 | Approval immutable subject_version/hash; content separate from concurrency version, verify canonical payload/proof on execution, revoke effective approval if content changes |
| R10 | idempotency_records scoped unique + deterministic posting keys; underlying liability shared with suspense |
| R11 | `finance_adjustment_requests`: bigint PK, original_entry_id FK finance_entries, amount DECIMAL(14,2)>0, direction increase/decrease, reason VARCHAR(500), evidence_id FK, requested_by FK admin_users, status draft/submitted/approved/rejected/posted, nullable approval_id FK, version UINT >=1, posted_entry_id UNIQUE nullable FK finance_entries, created_at/updated_at; append posted correction, DG-07 evidence gate |
| R12 | line_key maps shipped pick rows, cap active/received across returns+RTS, actual lot evidence G11 |
| R13 | no active bundle/campaign calculations before DG-04; draft only |
| R14 | PO line nullable distributor_quote_id FK, source_document_id FK; proof required before submit/commit (at least one), verify supplier/SKU/pack/cost and approved deviation; include hash |
| R15 | provider_webhooks `provider_kind` VARCHAR(20) payment/carrier; UNIQUE(kind,provider_code,merchant_scope,event_id), safe normalized carrier payload+validated shipment ref, no fake payment link; provider-specific booking persistence gated |
| R16 | auth framework migrations and proof mechanism DEP-018/022, no plaintext/assumed OTP; customer auth_version G04 |
| R17 | damage/disposal no generic direct movement outside approved source; count/recount flow until SOP; mismatch isolated G11 |
| R18 | receipt_allocations original_allocation_id nullable self FK, signed amount nonzero, evidence link to approved adjustment or variance; reconciliation revision immutable; landed_cost_allocations retains original link; G12 |

### S03 engineering findings and disposition

| ID | Decision / required change | Stage / evidence |
|---|---|---|
| G01 | BIGINT unsigned cannot assume PHP int; string key handling and numerical sort; if framework insert/hydrate cannot preserve full range implement explicit lossless adapter for affected key paths, not silent truncation | BUILD: PDO/Eloquent upper-bound tests |
| G02 | BCMath ext, validated decimal strings, exact precision, explicit approved rounding only | BUILD test; DG-04/05/07 formulas open |
| G03 | Customer and AdminUser distinct guards, session context, no admin bearer | BUILD: simultaneous login/logout, token type, CSRF tests; mechanisms DEP-018/022 |
| G04 | Add `customers.auth_version` INT UNSIGNED NOT NULL DEFAULT 1 CHECK >=1 (separate version); invalidation of sessions/tokens at disable/credential change | BUILD migration/session proof |
| G05 | Resource/principal/representation-bound strong ETag per §7.2; clients treat as opaque. S02 `"vN"` bare form insufficient cross-resource; variant allowed by S02, require on all V roots | BUILD cross-resource/locale/role/content tests; S04 opaque handling |
| G06 | Replay full declared DTO not partial JSON; original HTTP/status of logical operation + identity, original immutable snapshot where possible; current authorized projection for mutable state only as explicit technical clarification, not claim of original state. No token/secret/link persisted; `payment_action:null` if expired/unavailable; GET refresh. For DTO requiring original mutable fields which cannot be reconstructed safely, finalize route-specific replay fixture and compatibility BEFORE enabling; no arbitrary DTO change, no new route assumed. | BUILD-BLOCKING affected I routes until S02-V02/03 fixtures and contract delta validated |
| G07 | Laravel Crypt encrypted token, bound cart/actor/address hash/payment/price/policy/version/expiry; no quote table | BUILD tamper/expiry/price race test |
| G08 | Durable lease for provider_webhooks/notification_events and payment/refund attempts where external initiation can race. Add nullable processing_token CHAR(36), processing_until DATETIME(6), attempt_count INT UNSIGNED NOT NULL DEFAULT 0, next_attempt_at DATETIME(6) NULL; indexes (status or state,next_attempt_at,id) and (status or state,processing_until,id); guarded claim/fencing; no blind repeat unknown. | BUILD migration, worker crash and duplicate effect tests; external provider gate |
| G09 | reserved=sum held+committed+exception; blocked lot sellable=0 even if released>0 | BUILD MySQL invariant tests |
| G10 | Separate FEFO from numeric lock acquisition, Appendix A map | BUILD deadlock/current-read tests |
| G11 | Minimal return intake evidence for mismatch: candidate `return_receipt_lines` append-only PK, return_line_id FK, received_quantity UINT>0, observed_manufacturer_lot VARCHAR(100) nullable, observed_expiry_date DATE nullable, identity_match_status matched/mismatch/unknown, evidence_id FK, received_at DATETIME(6), received_by FK admin_users, operation_key UNIQUE, created_at. Mismatch/unknown segregated physical custody, not posted against sold lot; matched only enters verified lot quarantine; reconcile total intake and normal stock ledger without double counting. | BUILD-BLOCKING affected mismatch path until exact physical quarantine/actual-lot association and QC/disposition DEP-010/012/039 resolved; no false lot or sale |
| G12 | receipt_allocations.amount DECIMAL(14,2) signed nonzero; original_allocation_id self FK: original positive, reversal negative linked to positive original, same receipt+settlement, net cap 0..original; add nullable `finance_adjustment_request_id` FK and/or variance_id typed FK with exactly one approved correction source on reversal (verify domain evidence), positive original has no reversal proof; unique posting key; no negative input ordinary allocation endpoint. Allocation DTO amount SignedMoney supersedes conflicting money type only for approved reversal projection. | BUILD-BLOCKING affected until DG-07 proof/rounding, migration, response fixture; no API for unapproved new workflow |
| G13 | Scan staging before evidence ID, fail closed; no scanning state needed for synchronous accepted file; if async required contract review, don't return usable evidence early | BUILD scanner verification/limits, DEP-017 privacy/retention |
| G14 | Strict JSON field/type allowlists, preserve absent/null; validation and canonicalization centrally | BUILD fixture incl malformed/unknown fields/duplicate keys |

G08: Lease claim uses atomic conditional update on eligible state and expired/null processing_until, unique token. If provider event status previously processed, never regress to processing. On processing timeout, query provider where external effect possible, then reapply only verified local effect using deterministic posting key. For notification without query support, unknown delivery requires approved fallback/evidence; no blind resend claiming verified notice. Clear token and lease on terminal state; use server UTC. `attempt_count` tracks processing claims, not automatic charges. Distinguish provider-event duplicate conflict from already applied valid event; preserve original record/effect and append safe audit/conflict evidence, do not overwrite payload. G12 proof link exact FK selection may be narrowed to one typed route per S02/DG-07 before implementation; no dual ledger. G11 candidate table is a technical design direction but exact intake/disposition and existing return_lines.received_qty/QC cap mapping remain affected gate, not deployable DDL. New evidence relations require immutable typed source links, e.g. audit source and document ID (not arbitrary client metadata); S02-V01 validation remains open.

## 12. Reference PHP patterns (illustrative, not complete or executed code)

Examples refer to approved contracts, helper names indicate responsibilities and require implementation with real schema, permissions and tests; no claim of compilable complete application. No copy/paste implementation of gated workflows. Namespace/imports omitted for brevity.

```php
// F03-API-008, after scoped customer guard and strict validation.
final class CheckoutController extends Controller
{
    public function store(PlaceOrderRequest $request, CheckoutService $service): JsonResponse
    {
        $result = $service->placeOrder(
            customer: $request->customer(), // typed Customer from scoped guard
            input: $request->validated(),
            key: $request->idempotencyKey(),
        );
        return ApiResponse::orderResult($result); // 201/202 or safe replay
    }
}

final class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof Customer
            && $this->user()->can('create', Order::class);
    }
    public function rules(): array
    {
        return [
            'cart_version' => ['required', 'integer:strict', 'min:1', 'max:4294967295'],
            'quote_token' => ['required', 'string', 'max:4096'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'address' => ['required', 'array:recipient_name,mobile,street_details,region_code,delivery_notes'],
            'address.recipient_name' => ['required', 'string', 'max:180'],
            'address.mobile' => ['required', new EgyptianMobile()],
            'address.street_details' => ['required', 'string', 'max:500'],
            'address.region_code' => ['required', 'string', 'max:80'],
            'address.delivery_notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
// Also apply strict root keys, actual JSON string/object rules, UUID header, etc.
// Use version-compatible integer strict rule or explicit is_int validation.
```

```php
// Outer transaction runner retries whole closure only on confirmed concurrency fault.
public function placeOrder(Customer $customer, array $input, string $key): CheckoutResult
{
    return $this->transactions->run(function () use ($customer, $input, $key) {
        $operation = $this->idempotency->claim($customer, 'F03-API-008', $key, $input);
        $this->access->assertCurrentCustomer($customer); // fresh under guard
        if ($operation->isCompleted()) {
            return $this->replay->authorizedOrderResult($operation, $customer);
        }
        $cart = $this->carts->lockActiveFor($customer);
        $stock = $this->inventory->lockSkuAndLotBalancesInNumericOrder($cart);
        $quote = $this->quotes->assertCurrentAcceptedQuote($customer, $cart, $input);
        $this->eligibility->assertEligible($customer, $cart, $stock);
        $order = $this->orders->createInitialSnapshot($cart, $quote, $input);
        $payment = null;
        if ($input['payment_method'] === 'cod') {
            $this->inventory->reserveCommitted($order, $stock);
            $this->orders->confirmCodOnce($order); // 30 min, no 24h expiry
        } else {
            $this->inventory->reserveHeldForOnline($order, $stock); // 15 min
            $payment = $this->payments->createDurableAttempt($order);
        }
        $this->carts->convert($cart);
        $this->audit->recordOrderCreated($order, $customer);
        $event = $this->notifications->recordOrderEvent($order); // durable
        $result = CheckoutResult::fromOrderAndPayment($order, $payment);
        $this->idempotency->complete($operation, $result->safeIdentity());
        SendNotificationJob::dispatch($event->id)->afterCommit();
        if ($payment !== null) {
            InitiatePaymentJob::dispatch($payment->id)->afterCommit();
        }
        return $result;
    });
}
```

The outer runner owns the entire tx; reauthorization before replay and scoped claim cannot expose result until current principal verified. AfterCommit dispatch failure cannot convert durable order to nonexistent; recover via scan and return accepted result when possible. Checkout quote and lock helpers must cover pricing changes, eligibility, stock caps and immutable snapshots, not just placeholders in actual code.

```php
// Inventory reservation inside caller-owned tx after SKU/lot/balance locks.
$protected = ['held', 'committed', 'exception'];
$available = $eligible && !$lot->blocked
    ? $balance->released_qty - $balance->reserved_qty : 0;
if ($quantity > $available) {
    throw BusinessRuleException::code('INSUFFICIENT_STOCK');
}
// Insert reservation and increment reserved_qty/version atomically;
// do not append physical stock_movement until physical effect.
// Allocate FEFO after locks, re-check sum protected <= released.

// Exact decimal arithmetic example (no rounding policy assumed).
$subtotal = bcmul('125.50', '3', 2);
$total = bcadd($subtotal, '20.00', 2); // 396.50
```

```php
final class OrderPolicy
{
    public function view(Customer $customer, Order $order): bool
    {
        return $customer->status === 'active'
            && (string) $order->customer_id === (string) $customer->getKey();
    }
    public function cancel(Customer $customer, Order $order): bool
    {
        return $this->view($customer, $order);
    }
}
// Admin policy methods separate; scope foreign order to 404 before policy.
// Cancellation service checks time, state and handover under order lock.
// Finance permission checks actual operation capability and current MFA session;
// never rely on enrollment flag or owner wildcard.
```

```php
final class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentWebhookService $service): Response
    {
        $event = $service->verifyAndNormalize(
            $request->getContent(), $request->headers->all()
        ); // exact raw bytes signature before parse
        $inbox = $service->persistVerifiedInbox($event); // unique scope, safe payload
        // Durable ACK only after successful persistence, per provider contract.
        // Worker queries provider outside tx, locks domain then fences inbox,
        // posts once and marks processed atomically.
        return $service->acknowledge($inbox);
    }
}
Schedule::command('payments:review-expired-holds')->everyMinute()->withoutOverlapping();
```

```php
// Contract-level tests (illustrative; use exact fixture setup).
public function test_customer_cannot_view_foreign_order(): void
{
    $customer = Customer::factory()->create();
    $foreign = Order::factory()->create();
    $this->actingAs($customer, 'customer')
        ->getJson('/api/v1/orders/'.$foreign->public_id)
        ->assertNotFound()->assertJsonPath('code', 'RESOURCE_NOT_FOUND');
}
```

## 13. Testing, acceptance, quality gates (BE-D15)

`tests/Unit/{Pricing,Finance,Inventory,Support}`, `tests/Feature/{Auth,Catalog,Cart,Checkout,Orders,Fulfillment,Inventory,Purchasing,Payments,Finance,Returns,Pricing,Reports,CustomerService,Notifications,Security}`, `tests/Integration/{Database,Concurrency,ApiContracts,Providers}`. Register Integration suite in phpunit.xml. Unit pure calculations/rules (including invalid inputs and boundaries), feature HTTP + auth + real DB projection, integration external sandbox/fake and actual MySQL concurrency. SQLite not proof of MySQL locks, unsigned keys, DECIMAL, checks, isolation or FK. Use separate connections/processes, barrier before competing transaction, committed setup (not hidden transaction wrapper), assert actual counts, row versions, ledger sums and rollback; failure injection before/after commit, worker and lost ACK. Test provider adapter fake for deterministic local behavior then actual sandbox gated. No production credential/data in tests.

For every operation Appendix A use S02 exact schema+guard and source test IDs: success/status/DTO, invalid/missing/unknown input, 401/403/404 + cross-scope, 409 states, 412/428 V, I same/different key and concurrent, empty pagination, AR/EN, data leaks, rollback, appropriate boundary. Fixtures: string IDs incl > JS safe range and max UINT64, decimal strings, dates UTC/Cairo DST/business dates, null vs missing, errors map, unknown enum safe display, pagination top-level, no 204, ETag opaque, safe replay original logical ID/current projection distinction, payment action expiry, provider ACK/binary exceptions. Verify React and actual Flutter GenericResponse/Dio parser without changing mobile architecture (V02). OpenAPI conversion/validation V03 is required BEFORE affected implementation and client integration: use S02 §§1,4,5 and deltas to generate 3.1 schemas including required/nullability and distinct projections, security schemes+I/V headers/error registry, pagination/binary/ACK, operation IDs, tags and examples; validate via pinned linter/consumer fixtures and compare route:list. Appendix A is a traceable route inventory, NOT an OpenAPI specification. Full machine-readable OpenAPI not generated in this session; gated placeholder schemas cannot be completed without policy/provider. Do not use unvalidated generated spec as authority.

Quality commands at build: `composer validate --strict`, `composer check-platform-reqs`, `composer audit`, `vendor/bin/pint --test`, `php artisan test`; PHPStan/Larastan optional if justified. Review migrations on fresh MySQL and upgrade path, compare indexes and EXPLAIN, verify rollback/restore strategy; no arbitrary coverage threshold, cover all relevant FR/BR and negative paths. Record actual commands/results and exact versions, do not claim unrun tests passed. Feature acceptance requires no hidden blocker and all relevant code/test/doc updates. Source 144 FR/BR records, 90 source tests and 40 scenarios are preserved in S01/S02; do not overwrite with new IDs. Appendix B maps 40 scenarios; exact semantic source→operation→test trace verification remains V06 before affected build. Critical extra tests: duplicate checkout different key same cart, crash after commit, stale cross-resource tag, role revoked during replay, separate guard sessions, blocked lot with protected reservation, mismatch return no false lot, signed allocation cap, worker stale fence, malformed JSON duplicate keys, scan failure, exact decimal bounds and big IDs.

## 14. Mandatory AI Agent rules, skills and workflows (BE-D16)

Root `AGENTS.md` references latest Governance, S01 + S02 delta, S02 contract, S03; `backend/AGENTS.md` scoped. Proposed directory organization adopted for backend: `.agents/rules/laravel/`, `.agents/skills/laravel/<skill>/SKILL.md`, `.agents/workflows/laravel/`. Do not assume agent automatically loads `.agents`; configure/verify discovery S05, preserve mobile rules unchanged. Do not create these files now; this Markdown contains their substantive instructions. No duplicate sources of truth.

| Rule file | Binding content |
|---|---|
| 00_global_rules.md | Read latest approved decisions first; preserve 1P scope, no changes to Flutter; record deltas, gates and test evidence |
| 01_role_and_workflow.md | Discover → analyze → design → plan → implement → test → review → document, minimal change, only approved scope |
| 02_architecture.md | Conventional Laravel, feature groups, no speculative layers/packages, reuse existing code (§2–3) |
| 03_controllers_requests_resources.md | Thin HTTP, strict Request, Policy, exact S02 Resource and error response, no raw models (§4–5) |
| 04_business_services.md | One business rule source, explicit state commands, outer service coordinates local tx (§8) |
| 05_eloquent_and_database.md | Physical S01+delta, exact decimal/ID/UTC, constraints and immutable history, indexed queries (§5,10,11) |
| 06_transactions_and_concurrency.md | Canonical lock map, FEFO distinct, I/V, rollback/retry, no external calls inside locks (§7) |
| 07_auth_and_security.md | Separate principals, policy and scoped lookup, finance MFA, current grant, maker-checker, fail closed (§6) |
| 08_errors_logging_audit.md | Central S02 codes, no PII/secrets, success audit atomic, denial separate (§5,9) |
| 09_jobs_and_scheduler.md | DB queue, durable intent, lease/fencing, safe retry and recovery, no 24h COD (§9,11) |
| 10_external_integrations.md | Verified provider signature/merchant, inbox and posting dedupe, unknown verification, adapter contracts (§9) |
| 11_storage_and_configuration.md | Private staging, scan before reference, authorized download, secret config, env separation (§10) |
| 12_coding_standards.md | English, PSR-4, types, Pint, simple names and direct Eloquent where suitable (§4) |
| 13_testing_standards.md | Exact route fixture, MySQL concurrency, authorization, boundary, failure, no fabricated PASS (§13) |
| 14_definition_of_done.md | Requirements, contract, evidence, review, blocker and traceability checklist below |

Skills: each is a bounded set of steps, not a framework abstraction. Read governing files and existing code first; if blocked, report and implement only independent approved slice.

| Skill | Inputs → steps → deliverables / checks |
|---|---|
| laravel-feature | FR/BR/SC+Operation IDs → map files, states, permissions, gates → smallest coherent implementation, feature tests+trace |
| laravel-api-endpoint | S02 exact row → route/name, typed Request/Policy, service as needed, Resource/envelope → contract fixture incl negative/I/V tests |
| laravel-service | domain workflow/state → reuse existing service, lock plan+atomic effect → typed result, rollback/state tests |
| laravel-migration | S01+delta → FK topology, types, checks, indexes, safe backfill → reviewed migration and MySQL up/upgrade integrity proof |
| laravel-inventory | SKU/lot rules → lock order, FEFO, protected reserves/QC/movement → invariant+concurrency tests |
| laravel-finance | source liability/approval/evidence → canonical root, exact decimals, posting key, append correction → cap/MFA/duplicate/unknown tests |
| laravel-integration | approved provider contract → adapter/signature, durable record, lease, status inquiry → sandbox success/failure/duplicate/lost ACK tests |
| laravel-security | role/principal/ownership/MFA → deny by default, current grant, private evidence → cross-scope/revocation/CSRF/no leak tests |
| laravel-testing | source acceptance and risks → pure/HTTP/MySQL/adapter tests with negative paths → actual test log and limitations |
| laravel-review | diff+contracts → BE/SC/gates, reuse, dependency/security/quality check → fix real defects, report unresolved and test evidence |

| Workflow file | Ordered steps |
|---|---|
| implement-feature.md | discover source/FR → analyze dependency/state → plan minimal files → implement authorized slice → test and review → trace update |
| create-api-endpoint.md | exact row and auth flags → validate request/route → policy/service/resource → I/V/status and fixture → route inventory compare |
| modify-business-rule.md | identify approved decision → obtain explicit new decision if needed → delta impact DB/API/BE/Web/tests → implement only approved change → regression and trace |
| create-database-migration.md | compare S01+delta → assess data/FKs → migration safe ordering → actual MySQL test/backup plan → record schema delta |
| fix-bug.md | reproduce → locate violated invariant → smallest fix → regression negative+happy test → review no unrelated refactor |
| integrate-provider.md | verify approved scope/contract → secrets and adapter → durable operation, signature, timeout/unknown handling → sandbox tests → C-14/PCI/etc evidence |
| review-security.md | list routes/grants → test principal/ownership/MFA/CSRF/file/privacy → correct exposures → record evidence, gates |
| review-backend.md | compare diff against S01/S02/S03 and BE checks → inspect SQL/transactions/jobs → run quality+tests → report status and evidence |

Definition of Done: approved requirement and explicit operation ID; no scope expansion; matching schema/contract; auth, ownership and current permission; one business-rule implementation; transaction/concurrency/idempotency where applicable; safe logs/audit; actual negative/boundary/regression tests; formatting; updated docs and traceability; no hidden blocker. If tests NOT RUN report why, never mark PASS. No destructive Git/production actions without authorization. No adding dependency because fashionable; justify actual need. No business-policy change, direct balance/ledger mutation, arbitrary status PATCH, raw model response, float money, blind PSP retry, external I/O in transaction, owner wildcard, fake evidence, shared staff account, duplicate rules across app/job, cache-only money safety, nonvalidated schema or mock behavior in production. Do not implement gated contracts other than isolated nonproduction test mocks.

## 15. BE-01–24 individual design review

REVIEWED = design coverage, not runtime pass. OPEN affected gate or verification explicitly indicated. All executable tests NOT RUN.

| ID | Review outcome / evidence | Remaining acceptance |
|---|---|---|
| BE-01 | REVIEWED §2–3 conventional layout | scaffolding/version pin |
| BE-02 | REVIEWED §4,12 thin Controller | endpoint implementation |
| BE-03 | REVIEWED §5,12 strict Requests | G14 fixture |
| BE-04 | REVIEWED §4,8 services as needed | state regression |
| BE-05 | REVIEWED §4 Eloquent direct | G01 upper-bound/SQL |
| BE-06 | REVIEWED §5 Resources | OPEN G06 replay/consumer |
| BE-07 | REVIEWED §6 policies | OPEN grant/MFA gates |
| BE-08 | REVIEWED §4 DI | container implementation |
| BE-09 | REVIEWED §8 separate enums | gated provider/legal enum mapping |
| BE-10 | REVIEWED §8 explicit transitions | actual transition tests |
| BE-11 | REVIEWED §7 outer local transaction | MySQL atomic rollback |
| BE-12 | REVIEWED §7/Appendix A lock map | OPEN SQL order and concurrency proof |
| BE-13 | REVIEWED §7.2 persistent I | OPEN replay fixture, unique constraints |
| BE-14 | REVIEWED §5 central exceptions | exact HTTP/error fixtures |
| BE-15 | REVIEWED §9 logging redaction | no-leak tests |
| BE-16 | REVIEWED §9 audit atomic/append | OPEN typed evidence and privacy mapping |
| BE-17 | REVIEWED §9 queue/recovery | G08 crash/fence test |
| BE-18 | REVIEWED §9 scheduler | overlap and actual calendar |
| BE-19 | REVIEWED §10 storage | OPEN scanner/retention proof |
| BE-20 | REVIEWED §4 bounded query | EXPLAIN/N+1 tests |
| BE-21 | REVIEWED §10 config | actual env/secret setup |
| BE-22 | REVIEWED §9 adapters | OPEN provider contracts/sandbox |
| BE-23 | REVIEWED §4 naming/Pint | run format/dependency checks |
| BE-24 | REVIEWED §13 test design | OPEN all runtime tests NOT RUN |

## 16. Remaining gates and handoff

No gate closed by architecture or new column. Only affected stage blocked. S02 §12 and S01 §9 remain binding; carry the complete dependency register, not just the summarized gates. S04 can proceed using customer/admin DTOs and error/ETag/permission patterns, no frontend business-rule duplication, no Flutter change; do not represent gated features as enabled. S05 integrated audit and agent discovery; implementation only after relevant conditions.

### Inherited gate register (verbatim S02 §12; status not changed)

### S01 gate register — only affected work blocked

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

### Source dependencies (preserved) (classification as recorded in baseline, not changed)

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

### Explicitly gated contracts requiring further source evidence (no silent implementation)
- BR-028 invoice excess: approved PO cannot be silently altered. Record actual receipt discrepancy as dispute, quarantine if applicable, preserve original quantity/cost/evidence. Exact approved excess amendment proposal/version and prior owner approval need DEP-014/004 and S03 persistence; no posting beyond approved quantity/cost without that approval. No automatic writeoff. This remains an affected build gate, not closed by receipt endpoint.
- BR-053/054 orphan/late PSP success: suspense first. Authorized assisted resolution can either link to a newly customer-assented valid order after stock/price review or route to an owner-approved traceable refund. Exact new order/receipt allocation contract depends on PSP evidence and legal/finance policy; no generic resolve endpoint can fabricate an order or capture again. Use blocked resolution until exact approved link and consent exist. No automatic reconstruction.
- DG-04 active promotions: draft contracts only, not sufficient for live campaign/return policy. DG-07 invoice/credit/tax contract: no statutory invoice issuance route assumed until approved legal template and authority. Admin recovery, buyer verification proof, supported payment retry after definitive failure and external booking interfaces depend on actual approved security/provider contracts. These are open on purpose; no mock behavior in production.
- Evidence/audit link for handover, QC and corrections: preserve typed source and verified document ID in immutable audit or domain evidence association, not arbitrary safe metadata. S03 finalize relation and constraints; no false evidence. Separate permissions for list/detail/draft/approve/execute; source capability mapping may narrow access only until owner/role review.

### S02 remaining work / acceptance conditions
| ID | Classification | Owner / required evidence |
|---|---|---|
| S02-V01 | BUILD-BLOCKING affected | S03 real migrations/constraints for R07/R08/R11/R14/R15/R18 and exact lock map; test all transaction and rollback cases. No claim schema implemented. |
| S02-V02 | BUILD-BLOCKING affected | S03/S04 actual Flutter GenericResponse and Dio fixtures plus React tests; `.agents.rar` not present; preserve architecture and resolve transport only; no new mobile framework decision. |
| S02-V03 | BUILD-BLOCKING affected | Build OpenAPI from explicit contracts and validate route uniqueness, operation schemas, required/nullability, examples, pagination, security and error responses; tighten enum/type filters and all operation-specific tests. Some gate placeholders not complete (auth/recovery/MFA, bundles, campaigns, provider raw schemas, legal invoice/retention, monetary formulas, late payment reallocation and excess PO approval). |
| S02-V04 | DESIGN/BUILD-BLOCKING affected | DG-01/02/03/04/06/07 and CS-01; prepare exact business decision only when affected work requires it; no invented rights or policy. |
| S02-V05 | INTEGRATION-BLOCKING | Signed PSP/carrier/push/etc contracts, verified evidence format and fallback, actual PCI scope, sandbox tests, C-14. |
| S02-V06 | DOCUMENTATION-FIX / BUILD verification | Verify source FR/BR semantic links and map original test IDs to operation-specific cases before implementation; no invented requirement IDs. |
| S02-V07 | LAUNCH-BLOCKING affected | Q21/DEP-016/017/038 actual security/DR and operational evidence, privacy retention and legal signoff, no assumed targets. |



S03-specific limitations: exact framework patch/version lock and compatibility, actual migrations/constraints, full OpenAPI, replay and consumer fixtures, typed evidence/QC mismatch mapping, security mechanisms, external provider and recovery targets are NOT complete; the design approval covers standards and controlled corrections, not these proofs. The original `.agents.rar` remains absent; use Handoff summary only. No runtime test, source file update or Project Files upload. S03-S04 handoff: preserve S02 endpoint inventory, IDs strings and money strings, separate admin/customer guards, opaque ETag and fresh auth on replay, central error envelope, no silent business changes; S04 uses same state semantics and gates. S05 performs integrated verification and determines implementation readiness.

## 17. Official engineering references (verification, not new business authority)

- Laravel 13.x release notes: https://laravel.com/docs/13.x/releases — compatibility target, not installed version.
- Laravel Sanctum: https://laravel.com/docs/13.x/sanctum — first-party sessions/CSRF and mobile tokens; separation requires explicit application guards.
- Laravel database: https://laravel.com/docs/13.x/database — transactions and bounded deadlock handling.
- Laravel queues: https://laravel.com/docs/13.x/queues — after commit, retry_after vs timeout; durable recovery is project design.
- Laravel validation: https://laravel.com/docs/12.x/validation — array keys, strict types, default trim/null conversion; verify chosen version.
- Laravel encryption: https://laravel.com/docs/13.x/encryption — authenticated encryption for quote design.
- MySQL InnoDB deadlocks: https://dev.mysql.com/doc/refman/8.4/en/innodb-deadlocks.html — short transactions and consistent order.
- PHP BCMath: https://www.php.net/manual/en/book.bc.php — decimal arithmetic; PHP integers https://www.php.net/manual/en/language.types.integer.php — unsigned overflow caution.
- RFC 9110: https://www.rfc-editor.org/rfc/rfc9110 — strong ETag/If-Match semantics.
- OWASP File Upload: https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html — allowlist, scan, isolated storage.
- OWASP Session Management: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html — session security.
- OpenAPI: https://spec.openapis.org/oas/latest.html — later machine-readable contract conversion/validation.

## Appendix A — Canonical operation-to-backend lock map

Generated from S02 §5 exact method/path and controls, assigned engineering lock groups per §7.1. All routes inherit S02 schemas, source grants, conditions and errors; the following is not a second API contract. GET READ group has no business write lock. I/V/G flags preserved exactly; gate-dependent operation remains disabled when policy/evidence unavailable. Controller groups per §3, operation ID route name, service for command group as appropriate; test family `AT-<Operation ID>-nn` plus source acceptance case (do not renumber source tests). These are review assignments, not executed code or SQL proof.

| Feature | Operations |
|---|---:|
| F01 | 16 |
| F02 | 25 |
| F03 | 8 |
| F04 | 19 |
| F05 | 19 |
| F06 | 20 |
| F07 | 19 |
| F08 | 44 |
| F09 | 29 |
| F10 | 23 |
| F11 | 8 |
| F12 | 9 |
| F13 | 11 |
| F14 | 24 |
| Total | 274 |

### F01

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F01-API-001 | `POST /auth/register` | P; G | AUTH-C |
| F01-API-002 | `POST /auth/session` | P; G | AUTH-C |
| F01-API-003 | `POST /auth/mobile-token` | P; G | AUTH-C |
| F01-API-004 | `DELETE /auth/session` | C; - | AUTH-C |
| F01-API-005 | `GET /me` | C; - | READ |
| F01-API-006 | `PATCH /me` | C; V | CUSTOMER |
| F01-API-007 | `POST /auth/recovery-requests` | P; G | AUTH-C |
| F01-API-008 | `POST /auth/recovery-completions` | P; G | AUTH-C |
| F01-API-009 | `POST /me/mobile-change-requests` | C; G | AUTH-C |
| F01-API-010 | `POST /me/mobile-change-completions` | C; I,G | AUTH-C |
| F01-API-011 | `GET /admin/customers` | A; L | READ |
| F01-API-012 | `GET /admin/customers/{id}` | A; - | READ |
| F01-API-013 | `GET /admin/customers/{customer_id}/eligibilities` | A; L | READ |
| F01-API-014 | `GET /admin/customers/{customer_id}/eligibilities/{id}` | A; - | READ |
| F01-API-015 | `POST /admin/customers/{customer_id}/eligibilities` | A; I | CUSTOMER |
| F01-API-016 | `POST /admin/customers/{customer_id}/eligibilities/{id}/decide` | A; I,V,G | CUSTOMER |

### F02

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F02-API-001 | `GET /catalog/categories` | P; L | READ |
| F02-API-002 | `GET /catalog/skus` | P; L | READ |
| F02-API-003 | `GET /catalog/skus/{id}` | P; - | READ |
| F02-API-004 | `POST /restock-interests` | C; I,G | CUSTOMER |
| F02-API-005 | `POST /restock-interests/{id}/withdraw` | C; I | CUSTOMER |
| F02-API-006 | `GET /admin/restock-interests` | A; L | READ |
| F02-API-007 | `GET /admin/categories` | A; L | READ |
| F02-API-008 | `GET /admin/categories/{id}` | A; - | READ |
| F02-API-009 | `POST /admin/categories` | A; I | CATEGORY |
| F02-API-010 | `PATCH /admin/categories/{id}` | A; V | CATEGORY |
| F02-API-011 | `GET /admin/skus` | A; L | READ |
| F02-API-012 | `GET /admin/skus/{id}` | A; - | READ |
| F02-API-013 | `POST /admin/skus` | A; I | SKU |
| F02-API-014 | `PATCH /admin/skus/{id}` | A; V | SKU |
| F02-API-015 | `POST /admin/skus/{id}/submit-review` | A; I,V | SKU |
| F02-API-016 | `POST /admin/skus/{id}/publish` | A; I,V,G | SKU |
| F02-API-017 | `POST /admin/skus/{id}/unpublish` | A; I,V | SKU |
| F02-API-018 | `POST /admin/skus/{id}/documents` | A; I,V | SKU |
| F02-API-019 | `POST /admin/skus/{id}/documents/{document_id}/review` | A; I,V,G | SKU |
| F02-API-020 | `POST /admin/skus/{id}/media` | A; I,V | SKU |
| F02-API-021 | `DELETE /admin/skus/{id}/media/{media_id}` | A; I,V | SKU |
| F02-API-022 | `GET /admin/skus/{sku_id}/eligibility-rules` | A; L | READ |
| F02-API-023 | `POST /admin/skus/{sku_id}/eligibility-rules` | A; I,V | SKU |
| F02-API-024 | `POST /admin/skus/{sku_id}/eligibility-rules/{id}/activate` | A; I,V,G | SKU |
| F02-API-025 | `POST /admin/skus/{sku_id}/eligibility-rules/{id}/retire` | A; I,V,G | SKU |

### F03

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F03-API-001 | `GET /cart` | C; - | READ |
| F03-API-002 | `POST /cart` | C; I | CART |
| F03-API-003 | `PUT /cart/items/{sku_id}` | C; I,V | CART |
| F03-API-004 | `DELETE /cart/items/{sku_id}` | C; I,V | CART |
| F03-API-005 | `GET /checkout/delivery-areas` | C; - | READ |
| F03-API-006 | `GET /operating-hours` | P; - | READ |
| F03-API-007 | `POST /checkout/preview` | C; G | PREVIEW |
| F03-API-008 | `POST /orders` | C; I,G | CHECKOUT |

### F04

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F04-API-001 | `GET /orders` | C; L | READ |
| F04-API-002 | `GET /orders/{id}` | C; - | READ |
| F04-API-003 | `GET /orders/{id}/payment` | C; - | READ |
| F04-API-004 | `POST /orders/{id}/cancel` | C; I,V | ORDER |
| F04-API-005 | `POST /orders/{id}/reorder-cart` | C; I | REORDER |
| F04-API-006 | `POST /orders/{id}/amendment-requests` | C; I,V | ORDER |
| F04-API-007 | `GET /orders/{id}/amendment-requests` | C; L | READ |
| F04-API-008 | `GET /orders/{order_id}/amendment-requests/{id}` | C; - | READ |
| F04-API-009 | `POST /orders/{order_id}/amendment-requests/{id}/assent` | C; I,V | ORDER |
| F04-API-010 | `GET /admin/orders` | A; L | READ |
| F04-API-011 | `GET /admin/orders/{id}` | A; - | READ |
| F04-API-012 | `POST /admin/orders/{id}/cancel` | A; I,V,G | ORDER |
| F04-API-013 | `GET /admin/amendments` | A; L | READ |
| F04-API-014 | `GET /admin/amendments/{id}` | A; - | READ |
| F04-API-015 | `POST /admin/orders/{id}/amendment-requests` | A; I,V | ORDER |
| F04-API-016 | `POST /admin/amendments/{id}/assess` | A; I,V | ORDER |
| F04-API-017 | `POST /admin/amendments/{id}/approve` | F; I,V,G | ORDER |
| F04-API-018 | `POST /admin/amendments/{id}/reject` | A; I,V | ORDER |
| F04-API-019 | `POST /admin/amendments/{id}/apply` | A; I,V,G | ORDER |

### F05

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F05-API-001 | `GET /admin/picks` | A; L | READ |
| F05-API-002 | `GET /admin/picks/{id}` | A; - | READ |
| F05-API-003 | `POST /admin/picks` | A; I,V | PICK |
| F05-API-004 | `POST /admin/picks/{id}/exceptions` | A; I,V | PICK |
| F05-API-005 | `POST /admin/picks/{id}/reversals` | A; I,V | PICK |
| F05-API-006 | `POST /admin/picks/{id}/allocations` | A; I,V | PICK |
| F05-API-007 | `POST /admin/picks/{id}/pack` | A; I,V | PICK |
| F05-API-008 | `POST /admin/picks/{id}/validate` | A; I,V | PICK |
| F05-API-009 | `POST /admin/orders/{id}/dispatch` | A; I,V,G | PICK |
| F05-API-010 | `GET /admin/shipments` | A; L | READ |
| F05-API-011 | `GET /admin/shipments/{id}` | A; - | READ |
| F05-API-012 | `POST /admin/shipments/{id}/notice-evidence` | A; I,V,G | DELIVERY |
| F05-API-013 | `POST /admin/shipments/{id}/attempts` | A; I,V,G | DELIVERY |
| F05-API-014 | `POST /admin/shipments/{id}/return-receipt` | A; I,V,G | RTS |
| F05-API-015 | `GET /admin/cod-reviews` | A; L | READ |
| F05-API-016 | `GET /admin/cod-reviews/{id}` | A; - | READ |
| F05-API-017 | `POST /admin/cod-reviews` | A; I | COD-REVIEW |
| F05-API-018 | `POST /admin/cod-reviews/{id}/approve` | A; I,V,G | COD-REVIEW |
| F05-API-019 | `POST /admin/cod-reviews/{id}/reverse` | A; I,V,G | COD-REVIEW |

### F06

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F06-API-001 | `GET /admin/inventory/lots` | A; L | READ |
| F06-API-002 | `GET /admin/inventory/lots/{id}` | A; - | READ |
| F06-API-003 | `GET /admin/stock-movements` | A; L | READ |
| F06-API-004 | `GET /admin/receipts` | A; L | READ |
| F06-API-005 | `GET /admin/receipts/{id}` | A; - | READ |
| F06-API-006 | `POST /admin/receipts` | A; I,V,G | RECEIPT |
| F06-API-007 | `POST /admin/receipts/{id}/qc` | A; I,V,G | RECEIPT |
| F06-API-008 | `POST /admin/inventory/lots/{id}/block` | A; I,V | LOT |
| F06-API-009 | `POST /admin/inventory/lots/{id}/unblock` | A; I,V,G | LOT |
| F06-API-010 | `GET /admin/stock-counts` | A; L | READ |
| F06-API-011 | `GET /admin/stock-counts/{id}` | A; - | READ |
| F06-API-012 | `POST /admin/stock-counts` | A; I | COUNT |
| F06-API-013 | `POST /admin/stock-counts/{id}/recount` | A; I,V | COUNT |
| F06-API-014 | `POST /admin/stock-counts/{id}/submit` | A; I,V | COUNT |
| F06-API-015 | `POST /admin/stock-counts/{id}/close` | A; I,V | COUNT |
| F06-API-016 | `GET /admin/stock-adjustments` | A; L | READ |
| F06-API-017 | `GET /admin/stock-adjustments/{id}` | A; - | READ |
| F06-API-018 | `POST /admin/stock-adjustments` | A; I,V | COUNT |
| F06-API-019 | `POST /admin/stock-adjustments/{id}/approve` | A; I,V | COUNT |
| F06-API-020 | `POST /admin/stock-adjustments/{id}/reject` | A; I,V | COUNT |

### F07

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F07-API-001 | `GET /admin/distributors` | A; L | READ |
| F07-API-002 | `GET /admin/distributors/{id}` | A; - | READ |
| F07-API-003 | `POST /admin/distributors` | A; I | PO |
| F07-API-004 | `PATCH /admin/distributors/{id}` | A; V | PO |
| F07-API-005 | `POST /admin/distributors/{id}/review` | A; I,V,G | PO |
| F07-API-006 | `GET /admin/distributor-quotes` | F; L | READ |
| F07-API-007 | `GET /admin/distributor-quotes/{id}` | F; - | READ |
| F07-API-008 | `POST /admin/distributor-quotes` | F; I | PO |
| F07-API-009 | `GET /admin/distributor-quotes/compare` | F; L | READ |
| F07-API-010 | `GET /admin/purchase-orders` | F; L | READ |
| F07-API-011 | `GET /admin/purchase-orders/{id}` | F; - | READ |
| F07-API-012 | `POST /admin/purchase-orders` | F; I | PO |
| F07-API-013 | `PATCH /admin/purchase-orders/{id}` | F; V | PO |
| F07-API-014 | `POST /admin/purchase-orders/{id}/submit` | F; I,V | PO |
| F07-API-015 | `POST /admin/purchase-orders/{id}/approve` | F; I,V,G | PO |
| F07-API-016 | `POST /admin/purchase-orders/{id}/reject` | F; I,V | PO |
| F07-API-017 | `POST /admin/purchase-orders/{id}/commit` | F; I,V | PO |
| F07-API-018 | `GET /admin/landed-costs` | F; L | READ |
| F07-API-019 | `POST /admin/landed-costs` | F; I,G | PO |

### F08

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F08-API-001 | `GET /admin/payments` | F; L | READ |
| F08-API-002 | `GET /admin/payments/{id}` | F; - | READ |
| F08-API-003 | `POST /admin/payments/{id}/verify` | F; I,V,G | PAYMENT |
| F08-API-004 | `GET /admin/cod-collections` | F; L | READ |
| F08-API-005 | `GET /admin/cod-collections/{id}` | F; - | READ |
| F08-API-006 | `POST /admin/cod-collections` | F; I,G | COD |
| F08-API-007 | `GET /admin/settlements` | F; L | READ |
| F08-API-008 | `GET /admin/settlements/{id}` | F; - | READ |
| F08-API-009 | `POST /admin/settlements` | F; I,G | SETTLEMENT |
| F08-API-010 | `GET /admin/company-receipts` | F; L | READ |
| F08-API-011 | `GET /admin/company-receipts/{id}` | F; - | READ |
| F08-API-012 | `POST /admin/company-receipts` | F; I | CASH |
| F08-API-013 | `GET /admin/company-receipts/{id}/allocations` | F; L | READ |
| F08-API-014 | `POST /admin/company-receipts/{id}/allocations` | F; I | ALLOCATION |
| F08-API-015 | `POST /admin/settlements/{id}/verify` | F; I,V | SETTLEMENT |
| F08-API-016 | `GET /admin/unapplied-receipts` | F; L | READ |
| F08-API-017 | `GET /admin/unapplied-receipts/{id}` | F; - | READ |
| F08-API-018 | `POST /admin/unapplied-receipts/{id}/investigate` | F; I,V | SUSPENSE |
| F08-API-019 | `POST /admin/unapplied-receipts/{id}/resolve` | F; I,V,G | SUSPENSE |
| F08-API-020 | `GET /admin/reconciliations` | F; L | READ |
| F08-API-021 | `GET /admin/reconciliations/{id}` | F; - | READ |
| F08-API-022 | `POST /admin/reconciliations` | F; I | RECON |
| F08-API-023 | `POST /admin/reconciliations/{id}/submit` | F; I,V | RECON |
| F08-API-024 | `POST /admin/reconciliations/{id}/approve` | F; I,V | RECON |
| F08-API-025 | `POST /admin/reconciliations/{id}/reopen` | F; I,V,G | RECON |
| F08-API-026 | `GET /admin/finance-variances` | F; L | READ |
| F08-API-027 | `GET /admin/finance-variances/{id}` | F; - | READ |
| F08-API-028 | `POST /admin/finance-variances/{id}/investigate` | F; I,V | VARIANCE |
| F08-API-029 | `POST /admin/finance-variances/{id}/resolve` | F; I,V | VARIANCE |
| F08-API-030 | `POST /admin/finance-variances/{id}/write-off` | F; I,V | VARIANCE |
| F08-API-031 | `GET /admin/finance-entries` | F; L | READ |
| F08-API-032 | `GET /admin/finance-entries/{id}` | F; - | READ |
| F08-API-033 | `GET /admin/finance-adjustments` | F; L | READ |
| F08-API-034 | `GET /admin/finance-adjustments/{id}` | F; - | READ |
| F08-API-035 | `POST /admin/finance-adjustments` | F; I | FIN-ADJUST |
| F08-API-036 | `POST /admin/finance-adjustments/{id}/submit` | F; I,V | FIN-ADJUST |
| F08-API-037 | `POST /admin/finance-adjustments/{id}/approve` | F; I,V,G | FIN-ADJUST |
| F08-API-038 | `POST /admin/finance-adjustments/{id}/reject` | F; I,V | FIN-ADJUST |
| F08-API-039 | `GET /admin/chargebacks` | F; L | READ |
| F08-API-040 | `GET /admin/chargebacks/{id}` | F; - | READ |
| F08-API-041 | `POST /admin/chargebacks` | F; I,G | CHARGEBACK |
| F08-API-042 | `POST /admin/chargebacks/{id}/events` | F; I,V,G | CHARGEBACK |
| F08-API-043 | `POST /webhooks/payments/{provider}` | W; G | WEBHOOK |
| F08-API-044 | `POST /webhooks/carriers/{provider}` | W; G | WEBHOOK |

### F09

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F09-API-001 | `GET /returns` | C; L | READ |
| F09-API-002 | `GET /returns/{id}` | C; - | READ |
| F09-API-003 | `POST /returns` | C; I | RETURN |
| F09-API-004 | `GET /admin/returns` | A; L | READ |
| F09-API-005 | `GET /admin/returns/{id}` | A; - | READ |
| F09-API-006 | `POST /admin/returns/{id}/review` | A; I,V,G | RETURN |
| F09-API-007 | `POST /admin/returns/{id}/receive` | A; I,V | RETURN |
| F09-API-008 | `POST /admin/returns/{id}/qc` | A; I,V,G | RETURN |
| F09-API-009 | `POST /admin/returns/{id}/close` | A; I,V,G | RETURN |
| F09-API-010 | `GET /admin/return-policies` | A; L | READ |
| F09-API-011 | `GET /admin/return-policies/{id}` | A; - | READ |
| F09-API-012 | `POST /admin/return-policies` | A; I | RETURN-POLICY |
| F09-API-013 | `POST /admin/return-policies/{id}/activate` | A; I,V,G | RETURN-POLICY |
| F09-API-014 | `POST /admin/return-policies/{id}/retire` | A; I,V,G | RETURN-POLICY |
| F09-API-015 | `GET /admin/refunds` | F; L | READ |
| F09-API-016 | `GET /admin/refunds/{id}` | F; - | READ |
| F09-API-017 | `POST /admin/refunds` | F; I | REFUND |
| F09-API-018 | `POST /admin/refunds/{id}/approve` | F; I,V,G | REFUND |
| F09-API-019 | `POST /admin/refunds/{id}/reject` | F; I,V | REFUND |
| F09-API-020 | `POST /admin/refunds/{id}/execute` | F; I,V,G | REFUND |
| F09-API-021 | `POST /admin/refunds/{id}/verify` | F; I,V,G | REFUND |
| F09-API-022 | `GET /admin/distributor-claims` | F; L | READ |
| F09-API-023 | `GET /admin/distributor-claims/{id}` | F; - | READ |
| F09-API-024 | `POST /admin/distributor-claims` | F; I | CLAIM |
| F09-API-025 | `POST /admin/distributor-claims/{id}/events` | F; I,V,G | CLAIM |
| F09-API-026 | `GET /admin/credit-notes` | F; L | READ |
| F09-API-027 | `GET /admin/credit-notes/{id}` | F; - | READ |
| F09-API-028 | `POST /admin/credit-notes` | F; I | CREDIT |
| F09-API-029 | `POST /admin/credit-notes/{id}/verify` | F; I,V,G | CREDIT |

### F10

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F10-API-001 | `GET /admin/prices` | F; L | READ |
| F10-API-002 | `GET /admin/prices/{id}` | F; - | READ |
| F10-API-003 | `POST /admin/prices` | F; I | SKU |
| F10-API-004 | `POST /admin/prices/{id}/submit` | F; I,V,G | SKU |
| F10-API-005 | `POST /admin/prices/{id}/approve` | F; I,V,G | SKU |
| F10-API-006 | `POST /admin/prices/{id}/reject` | F; I,V | SKU |
| F10-API-007 | `POST /admin/prices/{id}/activate` | F; I,V,G | SKU |
| F10-API-008 | `GET /admin/bundles` | F; L | READ |
| F10-API-009 | `GET /admin/bundles/{id}` | F; - | READ |
| F10-API-010 | `POST /admin/bundles` | F; I | PROMOTION |
| F10-API-011 | `PATCH /admin/bundles/{id}` | F; V | PROMOTION |
| F10-API-012 | `POST /admin/bundles/{id}/submit` | F; I,V,G | PROMOTION |
| F10-API-013 | `POST /admin/bundles/{id}/approve` | F; I,V,G | PROMOTION |
| F10-API-014 | `POST /admin/bundles/{id}/activate` | F; I,V,G | PROMOTION |
| F10-API-015 | `POST /admin/bundles/{id}/retire` | F; I,V,G | PROMOTION |
| F10-API-016 | `GET /admin/campaigns` | F; L | READ |
| F10-API-017 | `GET /admin/campaigns/{id}` | F; - | READ |
| F10-API-018 | `POST /admin/campaigns` | F; I | PROMOTION |
| F10-API-019 | `PATCH /admin/campaigns/{id}` | F; V | PROMOTION |
| F10-API-020 | `POST /admin/campaigns/{id}/submit` | F; I,V,G | PROMOTION |
| F10-API-021 | `POST /admin/campaigns/{id}/approve` | F; I,V,G | PROMOTION |
| F10-API-022 | `POST /admin/campaigns/{id}/activate` | F; I,V,G | PROMOTION |
| F10-API-023 | `POST /admin/campaigns/{id}/retire` | F; I,V,G | PROMOTION |

### F11

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F11-API-001 | `GET /admin/reports/pilot` | F; G | READ |
| F11-API-002 | `GET /admin/reports/contribution` | F; G | READ |
| F11-API-003 | `GET /admin/reports/delivery` | F; L,G | READ |
| F11-API-004 | `GET /admin/reports/margins` | F; L,G | READ |
| F11-API-005 | `GET /admin/shipment-costs` | F; L | READ |
| F11-API-006 | `POST /admin/shipment-costs` | F; I | REPORT-FACT |
| F11-API-007 | `GET /admin/operating-expenses` | F; L | READ |
| F11-API-008 | `POST /admin/operating-expenses` | F; I,G | REPORT-FACT |

### F12

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F12-API-001 | `GET /support-cases` | C; L | READ |
| F12-API-002 | `GET /support-cases/{id}` | C; - | READ |
| F12-API-003 | `POST /support-cases` | C; I | CASE |
| F12-API-004 | `GET /support-cases/{id}/events` | C; L | READ |
| F12-API-005 | `GET /admin/support-cases` | A; L | READ |
| F12-API-006 | `GET /admin/support-cases/{id}` | A; - | READ |
| F12-API-007 | `POST /admin/support-cases` | A; I | CASE |
| F12-API-008 | `GET /admin/support-cases/{id}/events` | A; L | READ |
| F12-API-009 | `POST /admin/support-cases/{id}/events` | A; I,V,G | CASE |

### F13

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F13-API-001 | `POST /mobile/push-subscriptions` | C; I,G | CUSTOMER |
| F13-API-002 | `DELETE /mobile/push-subscriptions/{id}` | C; I | CUSTOMER |
| F13-API-003 | `GET /admin/notifications` | A; L | READ |
| F13-API-004 | `GET /admin/alerts` | A; L | READ |
| F13-API-005 | `GET /admin/alerts/{id}` | A; - | READ |
| F13-API-006 | `POST /admin/alerts/{id}/acknowledge` | A; I,V | ALERT |
| F13-API-007 | `POST /admin/alerts/{id}/close` | A; I,V,G | ALERT |
| F13-API-008 | `GET /admin/operating-hours` | A; L | READ |
| F13-API-009 | `GET /admin/operating-hours/{id}` | A; - | READ |
| F13-API-010 | `POST /admin/operating-hours` | A; I | HOURS |
| F13-API-011 | `PATCH /admin/operating-hours/{id}` | A; V | HOURS |

### F14

| Operation ID | HTTP path (under /api/v1) | Principal / controls | Lock group |
|---|---|---|---|
| F14-API-001 | `POST /admin/auth/login` | P; G | AUTH-A |
| F14-API-002 | `POST /admin/auth/logout` | A; - | AUTH-A |
| F14-API-003 | `GET /admin/me` | A; - | READ |
| F14-API-004 | `POST /admin/auth/mfa/challenges` | A; G | AUTH-A |
| F14-API-005 | `POST /admin/auth/mfa/challenges/{id}/verify` | A; G | AUTH-A |
| F14-API-006 | `POST /admin/auth/mfa/enrollment` | A; G | AUTH-A |
| F14-API-007 | `GET /admin/users` | A; L | READ |
| F14-API-008 | `GET /admin/users/{id}` | A; - | READ |
| F14-API-009 | `POST /admin/users` | A; I,G | ACCESS |
| F14-API-010 | `PATCH /admin/users/{id}` | A; V | ACCESS |
| F14-API-011 | `POST /admin/users/{id}/disable` | A; I,V | ACCESS |
| F14-API-012 | `GET /admin/roles` | A; L | READ |
| F14-API-013 | `PUT /admin/users/{id}/roles` | A; I,V,G | ACCESS |
| F14-API-014 | `GET /admin/audit-events` | A; L | READ |
| F14-API-015 | `GET /admin/audit-events/{id}` | A; - | READ |
| F14-API-016 | `GET /admin/approvals` | A; L | READ |
| F14-API-017 | `GET /admin/approvals/{id}` | A; - | READ |
| F14-API-018 | `GET /admin/security-reviews` | A; L | READ |
| F14-API-019 | `GET /admin/security-reviews/{id}` | A; - | READ |
| F14-API-020 | `POST /admin/security-reviews` | A; I | SECURITY-REVIEW |
| F14-API-021 | `POST /admin/security-reviews/{id}/complete` | A; I,V | SECURITY-REVIEW |
| F14-API-022 | `POST /admin/documents` | A; I | EVIDENCE |
| F14-API-023 | `GET /admin/documents/{id}` | A; - | READ |
| F14-API-024 | `GET /admin/documents/{id}/download` | A; - | READ |

## Appendix B — SC-01–40 acceptance scenarios

Exact scenario/expected API behavior inherited from S02 §10, backend group assigned for review; preconditions/actors/permissions in S02 operation row and §6–8 above. Tests NOT RUN; verify DB effect, HTTP, UI behavior, permission, audit per affected operation; S04 handles web UI and mobile parser only.

| SC | Source scenario | API / expected effect | Test status | Backend group |
|---|---|---|---|---|
| SC-01 | عميلان يطلبان آخر قطعة | `POST /orders` — two carts last unit; one 201, other 409 INSUFFICIENT_STOCK, no oversell | NOT RUN | CHECKOUT |
| SC-02 | ضغط Checkout مرتين | `POST /orders` — same key+cart one order, same result; changed key same cart no second order | NOT RUN | CHECKOUT |
| SC-03 | انقطاع الشبكة بعد إنشاء الطلب | `POST /orders` — lost response after commit; same key safe original logical result | NOT RUN | CHECKOUT |
| SC-04 | تغير السعر أثناء Checkout | `POST /checkout/preview → POST /orders` — changed quote → 409 PRICE_CHANGED_RECONFIRM; new explicit assent, no reserve | NOT RUN | CHECKOUT |
| SC-05 | تغير كمية متاحة في السلة | `PUT /cart/items/{sku_id} → POST /orders` — changed quantity under lock → 409, refresh | NOT RUN | CART/CHECKOUT |
| SC-06 | COD ناجح | `POST /orders` — COD confirmed once, committed stock, no 24h expiry job | NOT RUN | CHECKOUT |
| SC-07 | انتهاء حجز الدفع 15 دقيقة | `GET /orders/{id}/payment + expiry job` — 15m definitive unpaid release; unknown protected exception | NOT RUN | PAYMENT |
| SC-08 | وصول الدفع بعد انتهاء الحجز | `POST /webhooks/payments/{provider}` — late success suspense, no auto order/hold resurrection | NOT RUN | PAYMENT/WEBHOOK |
| SC-09 | خصم مال دون إنشاء طلب | `POST /webhooks/payments/{provider}` — orphan charge records verified suspense, no new order | NOT RUN | PAYMENT/WEBHOOK |
| SC-10 | Payment webhook مكرر | `POST /webhooks/payments/{provider}` — duplicate ACK, one effect; mismatch hash conflict | NOT RUN | WEBHOOK |
| SC-11 | أحداث الدفع بترتيب خاطئ | `POST /webhooks/payments/{provider}` — out-of-order authoritative query, no regression | NOT RUN | WEBHOOK/PAYMENT |
| SC-12 | إلغاء خلال 30 دقيقة | `POST /orders/{id}/cancel` — 30:00 inclusive and valid state cancel/release; refund separate | NOT RUN | ORDER |
| SC-13 | إلغاء بعد المهلة | `POST /orders/{id}/cancel` — 30:01 → 409 CANCEL_WINDOW_CLOSED, support case | NOT RUN | ORDER/CASE |
| SC-14 | تعديل طلب مؤكد | `POST /admin/amendments/{id}/apply` — exact assent/current revision and finance guard, append history | NOT RUN | ORDER |
| SC-15 | حذف/تعطيل منتج مباع | `POST /admin/skus/{id}/unpublish` — historic order snapshots unchanged | NOT RUN | SKU |
| SC-16 | تغير سعر شراء موزع | `POST /admin/receipts` — new lot/cost layer; old pick cost unchanged | NOT RUN | RECEIPT |
| SC-17 | استلام جزئي لأمر شراء | `POST /admin/receipts` — partial actual received, remaining computed, excess dispute | NOT RUN | RECEIPT |
| SC-18 | رفض QC | `POST /admin/receipts/{id}/qc` — reject/block no available quantity | NOT RUN | RECEIPT |
| SC-19 | انتهاء صلاحية Batch | `POST /orders` — expired/insufficient shelf life excluded | NOT RUN | CHECKOUT/LOT |
| SC-20 | عدة Batches لنفس SKU | `POST /admin/picks` — FEFO valid actual lot, trace reservation | NOT RUN | PICK |
| SC-21 | فرق الجرد | `POST /admin/stock-adjustments/{id}/approve` — independent checker, recount, stale balance no post | NOT RUN | COUNT |
| SC-22 | تلف المخزون | `POST /admin/inventory/lots/{id}/block` — protect claim, no availability; approved damage movement via correction flow | NOT RUN | COUNT/LOT |
| SC-23 | نقص عند تجهيز الطلب | `POST /admin/picks/{id}/exceptions` — pause, DG-02 no split or auto cancel | NOT RUN | PICK/ORDER |
| SC-24 | فشل أول توصيل | `POST /admin/shipments/{id}/attempts` — attempt1 failure evidence, required prior notice for #2 | NOT RUN | DELIVERY |
| SC-25 | فشل ثاني توصيل | `POST /admin/shipments/{id}/attempts` — attempt2 valid prior notice, RTS after fail; no #3; quarantine on actual arrival | NOT RUN | RTS/DELIVERY |
| SC-26 | رفض استلام COD | `POST /admin/cod-reviews` — manual review only; owner reversible decision | NOT RUN | COD-REVIEW |
| SC-27 | تحصيل شركة الشحن دون تحويل | `POST /admin/cod-collections` — actual collection not company receipt; overdue per contract | NOT RUN | COD/SETTLEMENT |
| SC-28 | تحويل أقل من المتوقع | `POST /admin/company-receipts/{id}/allocations` — partial actual; variance and investigate/escalate | NOT RUN | RECON/VARIANCE |
| SC-29 | طلب مرتجع | `POST /returns` — own delivered order, policy and qty cap, no auto entitlement | NOT RUN | RETURN |
| SC-30 | مرتجع وصل المخزن | `POST /admin/returns/{id}/receive` — actual traceable lot quarantine; QC separate | NOT RUN | RETURN |
| SC-31 | تكرار طلب استرداد | `POST /admin/refunds/{id}/execute` — duplicate across keys liability cap; one provider effect | NOT RUN | REFUND |
| SC-32 | استرداد فاشل/غير معروف | `POST /admin/refunds/{id}/verify` — unknown not completion; no new attempt until verified | NOT RUN | REFUND |
| SC-33 | إرجاع للموزع | `POST /admin/credit-notes/{id}/verify` — separate supplier credit, no automatic customer refund | NOT RUN | CLAIM/CREDIT |
| SC-34 | موظفان يعدلان سجلًا | `PATCH /admin/skus/{id}` — two admins same ETag, second 412; missing 428 | NOT RUN | V groups |
| SC-35 | إجراء مالي دون صلاحية | `GET /admin/finance-entries` — 403 without finance MFA/grant; no data leak; audit | NOT RUN | ACCESS / F |
| SC-36 | عميل يفتح طلب عميل آخر | `GET /orders/{id}` — other customer 404; ID guessing no access | NOT RUN | READ/ORDER |
| SC-37 | خصم غير مستوفٍ للقواعد | `POST /admin/prices/{id}/activate` — missing owner approval/cost/loss budget → 409, no activation | NOT RUN | PROMOTION/SKU |
| SC-38 | تكلفة مفقودة بتقرير الربحية | `GET /admin/reports/margins` — missing actual cost null, data_complete false | NOT RUN | READ / REPORT-FACT |
| SC-39 | فشل مزود شحن أو دفع | `POST /admin/refunds/{id}/execute` — provider timeout durable pending/unknown, verify via scheduler | NOT RUN | WEBHOOK/PAYMENT/REFUND |
| SC-40 | استعادة Backup | `S05 restore drill (no API)` — restore ledger/projection, source evidence, idempotency uniqueness; Q21 gate | NOT RUN | Restore verification (Q21) |

### Additional cross-domain acceptance (NOT RUN)
- AT-X01: same order different idempotency keys, canonical hash normalization, crash before commit rollback and after commit same result; auth revoked before replay deny. AT-X02: simultaneous refund from PSP and linked suspense same underlying liability; cannot exceed principal. AT-X03: two separate partial return requests on same shipped lot, cap under order lock. AT-X04: QC partial release/reject/block; reserved not double counted; exception protected. AT-X05: pick reversal before handover retains original, after handover denied. AT-X06: approval hash changed after submission → no commit; exact approved content plus updated optimistic version. AT-X07: owner-maker stock correction denied; separate named checker required. AT-X08: duplicate settlement allocation and reversal, source cap, no inferred company receipt. AT-X09: corrupt/untrusted upload, private file path, foreign evidence; reject and audit. AT-X10: CS case private note hidden, no automatic finance effect; CS-01 gates. AT-X11: AR/EN envelope and React/Flutter fixtures including null, empty lists, high IDs, decimal precision, unknown enums. AT-X12: MFA expired, role revoked mid-session, customer/admin identity crossover denied. AT-X13: bundle draft not purchasable, DG-04 prevents activation, no price stacking assumed. AT-X14: delivery attempt2 before notice, out-of-order evidence, third attempt denied. AT-X15: quote expiry/changed tax/fee/region/cart version/policy denies before reservation. AT-X16: held reservation exception during expiry+callback race. AT-X17: worker crash after commit before enqueue, verified inbox recovery, external idempotency, no double posting. AT-X18: price/PO change no mutation historical order/receipt facts. AT-X19: daily and weekly reconciliation, unresolved variance after 2 business days, actual company receipt unknown. AT-X20: 24/7 intake no hours gate; no guest order; excluded scope no routes.


## Appendix C — source traceability index

Source S02 §11 contains all FR/BR and original tests; preserve exact source intent and IDs. Following operation links inherited from that section are included for backend work; implementation evidence remains NOT RUN.

### S02 source FR/BR and test traceability (inherited)
Preserve all 144 source requirement records and 90 original test IDs. Source `requirements-traceability.json` and `test-traceability.json` remain authority for clauses/source row; mapping below is reconciliation index not evidence of passing. Where source path is alias, resolve to actual canonical operations; BR-001–069 are explicitly linked by business semantics. Source feature fallback, if any, is domain-level mapping and must be refined before endpoint-specific implementation, not claimed one-to-one. N/A only for explicitly excluded scope/manual operational obligations, not missing API. For each source feature read actual FR/BR statement and acceptance before implementing. 
| Source ID | Owning feature | Source maintained contract(s) → canonical ID or coverage | Status |
|---|---|---|---|
| FR-WEB-SS01 | F02 | GET /catalog/skus → F02-API-002 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS02 | F02 | GET /catalog/skus/{skuId} → F02-API-003 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS03 | F03 | POST /auth/register; POST /orders → F01-API-001, F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS04 | F03 | POST /orders → F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS05 | F03 | POST /checkout/holds; POST /orders; POST /webhooks/payment → F03-API-008, F08-API-043 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS06 | F12 | GET /orders/{id}; POST /orders/{id}/cancel; POST /returns; POST /support-cases; GET /support-cases/{id} → F04-API-002, F04-API-004, F09-API-003, F12-API-003, F12-API-002 | REVIEWED mapping / NOT RUN |
| FR-MOB-SS01 | F02 | GET /catalog/skus; GET /catalog/skus/{skuId} → F02-API-002, F02-API-003 | REVIEWED mapping / NOT RUN |
| FR-MOB-SS02 | F03 | POST /checkout/holds; POST /orders; POST /webhooks/payment → F03-API-008, F08-API-043 | REVIEWED mapping / NOT RUN |
| FR-MOB-SS03 | F12 | GET /orders/{id}; POST /orders/{id}/cancel; POST /returns; POST /support-cases; GET /support-cases/{id} → F04-API-002, F04-API-004, F09-API-003, F12-API-003, F12-API-002 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS01 | F07 | POST /admin/purchase-orders; POST /admin/purchase-orders/{id}/approve → F07-API-012, F07-API-015 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS02 | F06 | POST /admin/receipts → F06-API-006 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS03 | F06 | POST /admin/stock-adjustments/{id}/approve → F06-API-019 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS04 | F02 | POST /admin/skus/{id}/publish → F02-API-016 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS05 | F10 | POST /admin/prices/{id}/approve → F10-API-005 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS06 | F05 | POST /admin/picks; POST /admin/orders/{id}/dispatch → F05-API-003, F05-API-009 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS07 | F05 | POST /admin/shipments/{id}/attempts → F05-API-013 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS08 | F08 | POST /webhooks/payment; POST /admin/reconciliations → F08-API-043, F08-API-022 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS09 | F08 | POST /admin/reconciliations → F08-API-022 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS10 | F09 | POST /returns; POST /admin/returns/{id}/qc; POST /admin/refunds; POST /admin/distributor-claims → F09-API-003, F09-API-008, F09-API-017, F09-API-024 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS11 | F14 | POST /admin/auth/login; POST /admin/approvals/{id}/approve; GET /admin/audit-events → F14-API-001, F14-API-016, F14-API-014 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS12 | F11 | GET /admin/reports/pilot → F11-API-001 | REVIEWED mapping / NOT RUN |
| FR-ACC-001 | F01 | POST /auth/session; POST /orders → F01-API-002, F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-ACC-002 | F03 | POST /orders → F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-ACC-003 | F13 | §1/7 Accept-Language and PATCH /me; UI RTL/LTR S04; no separate API required | REVIEWED design mapping / NOT RUN |
| FR-ACC-004 | F13 | §1/7 Accept-Language, UI-only admin locale; no business data change | REVIEWED design mapping / NOT RUN |
| FR-CAT-001 | F02 | GET /catalog/skus → F02-API-002 | REVIEWED mapping / NOT RUN |
| FR-CAT-002 | F02 | POST /restock-interests → F02-API-004 | REVIEWED mapping / NOT RUN |
| FR-CAT-003 | F02 | POST /admin/skus/{id}/publish → F02-API-016 | REVIEWED mapping / NOT RUN |
| FR-ORD-001 | F04 | POST /orders/{id}/cancel → F04-API-004 | REVIEWED mapping / NOT RUN |
| FR-ORD-002 | F04 | POST /orders/{id}/amendment-requests → F04-API-006 | REVIEWED mapping / NOT RUN |
| FR-ORD-003 | F05 | POST /admin/orders/{id}/dispatch → F05-API-009 | REVIEWED mapping / NOT RUN |
| FR-ORD-004 | F04 | POST /orders/{id}/reorder-cart → F04-API-005 | REVIEWED mapping / NOT RUN |
| FR-ORD-005 | F03 | POST /orders → F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-ORD-006 | F03 | POST /orders → F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-ORD-007 | F03 | POST /orders → F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-ORD-008 | F03 | POST /checkout/holds → F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-PAY-001 | F08 | POST /webhooks/payment → F08-API-043 | REVIEWED mapping / NOT RUN |
| FR-PAY-002 | F08 | POST /webhooks/payment → F08-API-043 | REVIEWED mapping / NOT RUN |
| FR-PAY-003 | F09 | POST /admin/refunds/{id}/approve → F09-API-018 | REVIEWED mapping / NOT RUN |
| FR-PAY-004 | F08 | POST /admin/chargebacks → F08-API-041 | REVIEWED mapping / NOT RUN |
| FR-PAY-005 | F08 | POST /admin/reconciliations → F08-API-022 | REVIEWED mapping / NOT RUN |
| FR-PAY-006 | F08 | POST /admin/reconciliations → F08-API-022 | REVIEWED mapping / NOT RUN |
| FR-PAY-007 | F08 | POST /admin/finance-adjustments → F08-API-035 | REVIEWED mapping / NOT RUN |
| FR-INV-001 | F06 | POST /admin/receipts → F06-API-006 | REVIEWED mapping / NOT RUN |
| FR-INV-002 | F06 | POST /admin/picks → F05-API-003 | REVIEWED mapping / NOT RUN |
| FR-INV-003 | F06 | POST /admin/stock-adjustments/{id}/approve → F06-API-019 | REVIEWED mapping / NOT RUN |
| FR-INV-004 | F06 | GET /admin/alerts → F13-API-004 | REVIEWED mapping / NOT RUN |
| FR-INV-005 | F06 | GET /admin/alerts → F13-API-004 | REVIEWED mapping / NOT RUN |
| FR-PUR-001 | F07 | POST /admin/purchase-orders/{id}/approve → F07-API-015 | REVIEWED mapping / NOT RUN |
| FR-PUR-002 | F07 | GET /admin/distributor-quotes/compare → F07-API-009 | REVIEWED mapping / NOT RUN |
| FR-PUR-003 | F09 | POST /admin/distributor-claims → F09-API-024 | REVIEWED mapping / NOT RUN |
| FR-PUR-004 | F07 | POST /admin/landed-costs → F07-API-019 | REVIEWED mapping / NOT RUN |
| FR-RET-001 | F09 | POST /admin/returns/{id}/qc → F09-API-008 | REVIEWED mapping / NOT RUN |
| FR-RET-002 | F09 | POST /returns → F09-API-003 | REVIEWED mapping / NOT RUN |
| FR-RET-003 | F09 | POST /admin/distributor-claims → F09-API-024 | REVIEWED mapping / NOT RUN |
| FR-PRC-001 | F10 | POST /admin/prices/{id}/approve → F10-API-005 | REVIEWED mapping / NOT RUN |
| FR-PRC-002 | F10 | POST /admin/promotions/{id}/approve → F10-API-021 | REVIEWED mapping / NOT RUN |
| FR-PRC-003 | F10 | POST /admin/bundles → F10-API-010 | REVIEWED mapping / NOT RUN |
| FR-PRC-004 | F10 | POST /admin/campaigns → F10-API-018 | REVIEWED mapping / NOT RUN |
| FR-ANL-001 | F11 | GET /admin/reports/pilot → F11-API-001 | REVIEWED mapping / NOT RUN |
| FR-ANL-002 | F11 | GET /admin/reports/pilot → F11-API-001 | REVIEWED mapping / NOT RUN |
| FR-ANL-003 | F11 | GET /admin/reports/delivery → F11-API-003 | REVIEWED mapping / NOT RUN |
| FR-ANL-004 | F11 | GET /admin/reports/margins → F11-API-004 | REVIEWED mapping / NOT RUN |
| FR-AUD-001 | F14 | POST /admin/auth/login → F14-API-001 | REVIEWED mapping / NOT RUN |
| FR-AUD-002 | F14 | GET /admin/audit-events → F14-API-014 | REVIEWED mapping / NOT RUN |
| FR-AUD-003 | F14 | N/A business endpoint; S05 restore drill and GAP-17 Q21 | REVIEWED design mapping / NOT RUN |
| FR-AUD-004 | F14 | POST /admin/approvals/{id}/approve → F14-API-016 | REVIEWED mapping / NOT RUN |
| FR-NTF-001 | F13 | POST /mobile/push-subscriptions → F13-API-001 | REVIEWED mapping / NOT RUN |
| FR-NTF-002 | F13 | POST /admin/shipments/{id}/attempts → F05-API-013 | REVIEWED mapping / NOT RUN |
| FR-NTF-003 | F13 | POST /admin/refunds → F09-API-017 | REVIEWED mapping / NOT RUN |
| FR-COD-001 | F05 | POST /admin/cod-reviews/{id}/approve → F05-API-018 | REVIEWED mapping / NOT RUN |
| FR-OUT-001 | F01 | No explicit source route → Scope §0; N/A | EXCLUDED; no route for excluded capability; normal order history remains |
| FR-OUT-002 | F11 | GET /orders → Scope §0; F04-API-001 | EXCLUDED; no route for excluded capability; normal order history remains |
| FR-OUT-003 | F07 | No explicit source route → Scope §0; N/A | EXCLUDED; no route for excluded capability; normal order history remains |
| FR-ACC-005 | F01 | POST /auth/register → F01-API-001 | REVIEWED mapping / NOT RUN |
| BR-001 | F07 | scope exclusion §0; GET /admin/distributors; POST /admin/purchase-orders; IDs F07-API-001, F07-API-012 | REVIEWED control mapping / NOT RUN |
| BR-002 | F01 | GET /catalog/skus; POST /orders; IDs F02-API-002, F03-API-008 | REVIEWED control mapping / NOT RUN |
| BR-003 | F01 | POST /orders; POST /admin/customers/{customer_id}/eligibilities/{id}/decide; POST /admin/skus/{sku_id}/eligibility-rules/{id}/activate; IDs F03-API-008, F01-API-016, F02-API-024 | REVIEWED control mapping / NOT RUN |
| BR-004 | F02 | GET /catalog/skus; POST /admin/skus/{id}/publish; POST /admin/receipts/{id}/qc; POST /orders; IDs F02-API-002, F02-API-016, F06-API-007, F03-API-008 | REVIEWED control mapping / NOT RUN |
| BR-005 | F02 | GET /catalog/skus; PUT /cart/items/{sku_id}; POST /orders; IDs F02-API-002, F03-API-003, F03-API-008 | REVIEWED control mapping / NOT RUN |
| BR-006 | F02 | POST /restock-interests; POST /restock-interests/{id}/withdraw; IDs F02-API-004, F02-API-005 | REVIEWED control mapping / NOT RUN |
| BR-007 | F03 | POST /checkout/preview; POST /orders; IDs F03-API-007, F03-API-008 | REVIEWED control mapping / NOT RUN |
| BR-008 | F13 | PATCH /me; shared Accept-Language §1/7; UI RTL/LTR in S04/mobile unchanged; IDs F01-API-006 | REVIEWED control mapping / NOT RUN |
| BR-009 | F13 | GET /admin/me; Accept-Language §1/7; UI language switch not business mutation; IDs F14-API-003 | REVIEWED control mapping / NOT RUN |
| BR-010 | F03 | GET /operating-hours; POST /orders; POST /admin/operating-hours; IDs F03-API-006, F03-API-008, F13-API-010 | REVIEWED control mapping / NOT RUN |
| BR-011 | F03 | POST /checkout/preview; POST /orders; IDs F03-API-007, F03-API-008 | REVIEWED control mapping / NOT RUN |
| BR-012 | F03 | POST /orders; GET /orders/{id}; POST /admin/prices/{id}/activate; IDs F03-API-008, F04-API-002, F10-API-007 | REVIEWED control mapping / NOT RUN |
| BR-013 | F03 | POST /orders; GET /orders/{id}/payment; expiry worker §6; IDs F03-API-008, F04-API-003 | REVIEWED control mapping / NOT RUN |
| BR-014 | F03 | POST /orders; POST /webhooks/payments/{provider}; POST /admin/payments/{id}/verify; IDs F03-API-008, F08-API-043, F08-API-003 | REVIEWED control mapping / NOT RUN |
| BR-015 | F03 | POST /orders; no COD expiry task; IDs F03-API-008 | REVIEWED control mapping / NOT RUN |
| BR-016 | F04 | POST /orders/{id}/cancel; POST /support-cases; IDs F04-API-004, F12-API-003 | REVIEWED control mapping / NOT RUN |
| BR-017 | F04 | POST /orders/{id}/amendment-requests; POST /admin/amendments/{id}/apply; IDs F04-API-006, F04-API-019 | REVIEWED control mapping / NOT RUN |
| BR-018 | F04 | POST /orders/{order_id}/amendment-requests/{id}/assent; POST /admin/amendments/{id}/apply; POST /admin/picks/{id}/exceptions; IDs F04-API-009, F04-API-019, F05-API-004 | REVIEWED control mapping / NOT RUN |
| BR-019 | F05 | POST /admin/picks/{id}/validate; POST /admin/orders/{id}/dispatch; IDs F05-API-008, F05-API-009 | REVIEWED control mapping / NOT RUN |
| BR-020 | F05 | POST /admin/shipments/{id}/notice-evidence; POST /admin/shipments/{id}/attempts; IDs F05-API-012, F05-API-013 | REVIEWED control mapping / NOT RUN |
| BR-021 | F05 | POST /admin/shipments/{id}/attempts; POST /admin/shipments/{id}/return-receipt; IDs F05-API-013, F05-API-014 | REVIEWED control mapping / NOT RUN |
| BR-022 | F05 | POST /admin/cod-reviews; POST /admin/cod-reviews/{id}/approve; POST /admin/cod-reviews/{id}/reverse; IDs F05-API-017, F05-API-018, F05-API-019 | REVIEWED control mapping / NOT RUN |
| BR-023 | F04 | POST /orders/{id}/reorder-cart; POST /orders; IDs F04-API-005, F03-API-008 | REVIEWED control mapping / NOT RUN |
| BR-024 | F07 | POST /admin/purchase-orders/{id}/approve; POST /admin/purchase-orders/{id}/commit; IDs F07-API-015, F07-API-017 | REVIEWED control mapping / NOT RUN |
| BR-025 | F06 | POST /admin/receipts; POST /admin/receipts/{id}/qc; IDs F06-API-006, F06-API-007 | REVIEWED control mapping / NOT RUN |
| BR-026 | F06 | POST /admin/inventory/lots/{id}/block; POST /admin/receipts/{id}/qc; systematic block all affected lots §3; IDs F06-API-008, F06-API-007 | REVIEWED control mapping / NOT RUN |
| BR-027 | F07 | POST /admin/purchase-orders; POST /admin/receipts; POST /admin/landed-costs; IDs F07-API-012, F06-API-006, F07-API-019 | REVIEWED control mapping / NOT RUN |
| BR-028 | F07 | POST /admin/receipts; POST /admin/purchase-orders/{id}/approve; invoice excess blocked pending documented approval workflow (see §12); IDs F06-API-006, F07-API-015 | OPEN affected gate / NOT RUN |
| BR-029 | F06 | POST /orders; POST /admin/picks; POST /admin/picks/{id}/validate; IDs F03-API-008, F05-API-003, F05-API-008 | REVIEWED control mapping / NOT RUN |
| BR-030 | F06 | POST /admin/stock-counts; POST /admin/stock-counts/{id}/close; GET /admin/stock-movements; IDs F06-API-012, F06-API-015, F06-API-003 | REVIEWED control mapping / NOT RUN |
| BR-031 | F06 | POST /admin/stock-counts/{id}/recount; POST /admin/stock-adjustments/{id}/approve; POST /admin/stock-adjustments/{id}/reject; IDs F06-API-013, F06-API-019, F06-API-020 | REVIEWED control mapping / NOT RUN |
| BR-032 | F06 | GET /admin/alerts; expiry scheduler §6; DEP-027; IDs F13-API-004 | REVIEWED control mapping / NOT RUN |
| BR-033 | F06 | GET /admin/alerts; stock threshold scheduler §6; DEP-030; IDs F13-API-004 | REVIEWED control mapping / NOT RUN |
| BR-034 | F10 | POST /admin/prices/{id}/approve; POST /admin/prices/{id}/activate; POST /admin/campaigns/{id}/approve; POST /admin/bundles/{id}/approve; IDs F10-API-005, F10-API-007, F10-API-021, F10-API-013 | REVIEWED control mapping / NOT RUN |
| BR-035 | F10 | POST /admin/prices/{id}/activate; DG-04/05 explicit loss budget guard; IDs F10-API-007 | REVIEWED control mapping / NOT RUN |
| BR-036 | F11 | GET /admin/reports/margins; GET /admin/reports/contribution; POST /admin/operating-expenses; IDs F11-API-004, F11-API-002, F11-API-008 | REVIEWED control mapping / NOT RUN |
| BR-037 | F11 | GET /admin/reports/pilot; GET /admin/reports/contribution; IDs F11-API-001, F11-API-002 | REVIEWED control mapping / NOT RUN |
| BR-038 | F11 | GET /admin/reports/pilot; IDs F11-API-001 | REVIEWED control mapping / NOT RUN |
| BR-039 | F09 | POST /returns; POST /admin/returns/{id}/review; POST /admin/return-policies/{id}/activate; IDs F09-API-003, F09-API-006, F09-API-013 | REVIEWED control mapping / NOT RUN |
| BR-040 | F09 | POST /admin/returns/{id}/receive; POST /admin/returns/{id}/qc; IDs F09-API-007, F09-API-008 | REVIEWED control mapping / NOT RUN |
| BR-041 | F09 | POST /admin/returns/{id}/review; POST /admin/shipment-costs; company covers wrong/defective return shipping, fee implementation DEP-010/039; IDs F09-API-006, F11-API-006 | REVIEWED control mapping / NOT RUN |
| BR-042 | F09 | POST /admin/refunds/{id}/approve; POST /admin/refunds/{id}/execute; POST /admin/refunds/{id}/verify; IDs F09-API-018, F09-API-020, F09-API-021 | REVIEWED control mapping / NOT RUN |
| BR-043 | F09 | POST /admin/refunds; POST /admin/refunds/{id}/verify; DEP-011; IDs F09-API-017, F09-API-021 | REVIEWED control mapping / NOT RUN |
| BR-044 | F08 | POST /admin/reconciliations; POST /admin/reconciliations/{id}/submit; POST /admin/reconciliations/{id}/approve; IDs F08-API-022, F08-API-023, F08-API-024 | REVIEWED control mapping / NOT RUN |
| BR-045 | F08 | POST /admin/finance-variances/{id}/investigate; POST /admin/finance-variances/{id}/resolve; escalation scheduler; IDs F08-API-028, F08-API-029 | REVIEWED control mapping / NOT RUN |
| BR-046 | F08 | POST /admin/cod-collections; POST /admin/company-receipts; POST /admin/company-receipts/{id}/allocations; IDs F08-API-006, F08-API-012, F08-API-014 | REVIEWED control mapping / NOT RUN |
| BR-047 | F08 | POST /admin/settlements; POST /admin/reconciliations; POST /admin/company-receipts/{id}/allocations; IDs F08-API-009, F08-API-022, F08-API-014 | REVIEWED control mapping / NOT RUN |
| BR-048 | F08 | GET /admin/cod-collections; GET /admin/settlements; overdue scheduler §6; IDs F08-API-004, F08-API-007 | REVIEWED control mapping / NOT RUN |
| BR-049 | F08 | GET /admin/unapplied-receipts; POST /admin/unapplied-receipts/{id}/resolve; IDs F08-API-016, F08-API-019 | REVIEWED control mapping / NOT RUN |
| BR-050 | F08 | POST /webhooks/payments/{provider}; POST /admin/refunds; POST /admin/finance-adjustments/{id}/approve; IDs F08-API-043, F09-API-017, F08-API-037 | REVIEWED control mapping / NOT RUN |
| BR-051 | F09 | POST /admin/refunds/{id}/execute; POST /admin/refunds/{id}/verify; IDs F09-API-020, F09-API-021 | REVIEWED control mapping / NOT RUN |
| BR-052 | F08 | POST /admin/chargebacks; POST /admin/chargebacks/{id}/events; IDs F08-API-041, F08-API-042 | REVIEWED control mapping / NOT RUN |
| BR-053 | F08 | POST /webhooks/payments/{provider}; POST /admin/unapplied-receipts/{id}/resolve; no silent reconstruction; IDs F08-API-043, F08-API-019 | OPEN affected gate / NOT RUN |
| BR-054 | F08 | POST /webhooks/payments/{provider}; POST /admin/refunds/{id}/approve; late payment assent route gated; IDs F08-API-043, F09-API-018 | OPEN affected gate / NOT RUN |
| BR-055 | F08 | POST /admin/finance-adjustments/{id}/approve; GET /admin/finance-entries; IDs F08-API-037, F08-API-031 | REVIEWED control mapping / NOT RUN |
| BR-056 | F14 | POST /admin/users; POST /admin/users/{id}/disable; PUT /admin/users/{id}/roles; IDs F14-API-009, F14-API-011, F14-API-013 | REVIEWED control mapping / NOT RUN |
| BR-057 | F14 | POST /admin/auth/login; POST /admin/auth/mfa/challenges/{id}/verify; shared guard §1/7; recovery DEP-018; IDs F14-API-001, F14-API-005 | OPEN affected gate / NOT RUN |
| BR-058 | F14 | GET /admin/audit-events; POST /admin/security-reviews; POST /admin/security-reviews/{id}/complete; IDs F14-API-014, F14-API-020, F14-API-021 | REVIEWED control mapping / NOT RUN |
| BR-059 | F14 | N/A business API; S05 DR/Q21 proof | OPEN affected gate / NOT RUN |
| BR-060 | F09 | POST /admin/distributor-claims; POST /admin/credit-notes/{id}/verify; IDs F09-API-024, F09-API-029 | REVIEWED control mapping / NOT RUN |
| BR-061 | F07 | GET /admin/distributor-quotes/compare; IDs F07-API-009 | REVIEWED control mapping / NOT RUN |
| BR-062 | F10 | POST /admin/bundles; POST /admin/campaigns; both activation gates DG-04; IDs F10-API-010, F10-API-018 | OPEN affected gate / NOT RUN |
| BR-063 | F11 | GET /admin/reports/delivery; POST /admin/shipment-costs; IDs F11-API-003, F11-API-006 | REVIEWED control mapping / NOT RUN |
| BR-064 | F11 | GET /admin/reports/margins; GET /admin/reports/contribution; IDs F11-API-004, F11-API-002 | REVIEWED control mapping / NOT RUN |
| BR-065 | F13 | POST /mobile/push-subscriptions; DELETE /mobile/push-subscriptions/{id}; optional notifications; IDs F13-API-001, F13-API-002 | REVIEWED control mapping / NOT RUN |
| BR-066 | F01 | N/A excluded delegated assistants; §0 | REVIEWED control mapping / NOT RUN |
| BR-067 | F11 | GET /orders; POST /orders/{id}/reorder-cart; no customer analytics; IDs F04-API-001, F04-API-005 | REVIEWED control mapping / NOT RUN |
| BR-068 | F07 | N/A excluded marketplace; §0 | REVIEWED control mapping / NOT RUN |
| BR-069 | F01 | POST /auth/register; PATCH /me; mobile verification/recovery gated DEP-022; IDs F01-API-001, F01-API-006 | REVIEWED control mapping / NOT RUN |

### Preserved source test cases (original intent, NOT RUN)

| Test ID | Feature | Source acceptance | Status |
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


## Verification and exit record

- Structurally checked 274 unique operation IDs and method/path pairs, 157 non-GET mapped individually and 117 GET read operations; all mapped to groups, exact flags extracted from S02. This does not prove every SQL acquisition order or provider schema.
- 18 S02 reconciliation items; 14 S03 engineering findings; 16 BE decisions; 24 BE checks; 40 SC scenarios; source traceability copied from S02. All runtime tests NOT RUN. OpenAPI full conversion, actual migrations, consumer fixture, and original Flutter archive inspection remain OPEN. No source files edited or uploaded.
- Status: TECH-004B APPROVED design baseline under owner confirmation, affected gates remain OPEN; next S04. No launch/build sign-off.
