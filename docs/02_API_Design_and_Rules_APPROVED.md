# S02 — API Design and Engineering Rules
**Dental Shop Egypt | v1.0 | 2026-12-04 | TECH-005 — APPROVED (design baseline under owner delegation)**

**نص تفويض المالك:** “yes fix the gaps between both files and then give me the `02_API_Design_and_Rules_APPROVED.md` for next session”. ويسبقه قبول اعتماد تصميم S01 كأساس تقني وتفويض التصحيح الهندسي دون تغيير الأعمال أو Flutter. هذه موافقة على خط أساس التصميم وقواعده الهندسية، لا موافقة على السياسات المفتوحة أو تنفيذ/إطلاق أو مزودين. S01 v1.1 المرفق يبقى باسمه الأصلي PROPOSED؛ §2 هنا هو delta ملزم للتطابق في S03 ضمن التفويض، وليس ادعاء إعادة إصدار ملف S01. لا تغيّر ملفات المصدر.

## 0. Authority, scope and evidence
- أحدث قرارات المالك > Governance v39 + DR-CLOSE-001/002 وDR-GAP14-COD-001 وDR-C02-CONTACT-001 > TECH-001..003 > خط أساس S01 v1.1 مع delta هذا الملف > TECH-005 هنا. لا يعيد أي عقد API فتح قرار أعمال.
- 1P فقط: Customer Web React، Customer Mobile Flutter، Super Admin React؛ Laravel monolith، MySQL/InnoDB، Sanctum/Policies، Database Queue/Scheduler، Local Storage public/private. Simple Monorepo حسب Handoff §3. لا Supplier Dashboard أو marketplace أو analytics للعملاء أو guest checkout أو split dispatch أو saved addresses أو silent substitution. لا Redis Server/Kafka/GraphQL/ES/مضاعفة طبقات.
- مصادر مباشرة: `Dental_Shop_Technical_Design_Master_Handoff_v1.0_AR.md` §§3,4,7,9؛ `Dental_Shop_Tech_Stack_v1.0.md` (الخيارات القديمة تُقرأ وفق TECH-002)؛ `01_Database_Design_and_Rules_PROPOSED.md` v1.1 §§1–13؛ `Dental_Shop_Business_Documentation_Baseline_v1.0.zip`: `docs/features/F01.md`–`F14.md`, `architecture/contracts.md`, `permissions.md`, `non-functional.md`, `supporting/08_API_Integration_Specs.md`, `governance/authority.md`, `business-rules.md`, `gates.md`, `delivery/dependencies.md`, `audit/requirements-traceability.json`, `test-traceability.json`. التقرير السابق وDeep Research مدخل مراجعة، لا مصدر سلطة؛ ملفات S02 البحثية المنفصلة لم تتوفر، لذا أعيد بناء العقد هنا من المصادر الفعلية، ولا ندّعي مراجعة نصها أو نقل نتائجها كاملة. `.agents.rar` غير متوفر؛ توافق Flutter وفق ملخص Handoff فقط، fixture test واجب قبل دمج الشبكة. كل اختبار runtime NOT RUN.
- هذا الملف هو سجل routes وقواعد العقد؛ لا route من مرجع قديم يطبق بالتوازي. كل عملية محكومة بالسياسة والـstate، لا CRUD لدفتر مالي أو مخزون. API schemas أدناه inline، قابلة للترجمة إلى OpenAPI في S03؛ لا ملف YAML منفصل معتمد أو مدقق آليًا الآن.

## 1. Global transport and representation (S02-D01–D10)
- HTTPS JSON UTF-8، prefix `/api/v1` لكل المسارات أدناه (إلا `/sanctum/csrf-cookie` ومسارات framework اللازمة للتهيئة، لا business API خارج v1). nouns plural kebab-case؛ JSON snake_case؛ GET read only؛ POST commands/create؛ PATCH fields المسموح بها فقط؛ PUT replacement of named resource؛ DELETE فقط revoke/remove draft item. لا PATCH state أو mass assignment. `Accept: application/json`, `Accept-Language: ar|en` (default ar، fallback ar). `Content-Type: application/json` أو multipart المحدد. API version عند كسر عقد فعلي، لا تغيير type أو semantics تحت v1؛ إضافة optional fields فقط مع consumer tests؛ لا vendor enums خام.
- response success: `status:boolean=true`, `message:string`, `data:T|null`; list `data:T[]` مع `pagination` top-level required للـL فقط. failure `status:false,message:string,code:string,data:null,errors?:object<string,string[]>`؛ عند الحاجة لقيمة conflict structured `data` لا تُستخدم في v1 لتفادي parser failure؛ العميل يستدعي GET/preview مرة أخرى. `X-Request-ID` header يولده الخادم ويعيده في كل response؛ لا نضيف meta إلزامية غير متوافقة. لا 204 لـJSON. Exception binary download/CSRF/provider webhook ACK؛ ليست GenericResponse. JSON values typed؛ absent optional request field ≠ explicit null؛ response fields المحددة حاضرة حتى إذا null؛ لا keys إضافية خاصة أو raw model.
- ID: string دائمًا؛ public_id opaque CHAR(26) لـcustomers/skus/orders/return_cases/support_cases، line_key للـorder line داخل order، بقية الكيانات admin/controlled reference decimal digit string (BIGINT UNSIGNED 1..18446744073709551615) أو public reference المثبت؛ IDs ليست authorization. categories وcart customer-facing decimal strings scoped، لا expose primary id للكيانات ذات public_id. كل FK يتحول إلى نوع معرف الكيان الهدف. `version` integer >=1 (حد INT UNSIGNED)؛ `revision` تجاري مستقل. `Money` string fixed two decimals `[0-9]{1,12}\.[0-9]{2}` nonnegative unless SignedMoney declared; `Cost` string six decimals, <=12 integer digits; exact decimal arithmetic server؛ conversion to minor units only PSP adapter، no float، no scientific notation؛ EGP only. NULL unknown not zero؛ no synthetic totals. Quantity positive integer <=4294967295 وdomain caps؛ no fractions؛ deltas signed integer string if outside JS safe range؛ validate bounds. ISO 8601 UTC datetime (`2026-12-04T10:00:00Z`, up to 6 fractional digits)، dates YYYY-MM-DD؛ Africa/Cairo business calendar per approved schedule. Server-generated times for state changes؛ `occurred_at`/`received_at` evidence actual times explicitly validated (not future, provider clock review). Mobile Egyptian E.164 `+201[0125][0-9]{8}` normalize local 01... once; verify ownership mechanism DEP-022; no inferred marketing permission. Email optional nullable valid format <=254; name <=150 unless recipient <=180.
- Pagination L: `page` int default 1 >=1; `per_page` 1..100 default 20; `total` nonnegative integer exact within safe range, `last_page=max(1,ceil(total/per_page))`, `has_more=page<last_page`; empty `[]` including beyond last; no unbounded queries; `sort_by` allowlist below, `sort_direction=asc|desc` default desc; stable ID tiebreak same direction; default id desc except catalog name/id and reports ordered by period. `search` trim 1..100 chars, parameter-bound, match supported AR/EN names/code/reference only within authorized scope, escape LIKE wildcards; no search of secrets/PII without explicit grant; reject unknown filter/sort (422). `from`,`to` date inclusive local business days mapped to UTC half-open interval; reject inverted, report range max 366 days (technical safety cap, not business rule). Every L uses only named fields plus page/per_page; all enum filters exact, ID typed, search only where named.
- `If-Match: "vN"` on V operations; GET/detail/mutation returns strong ETag for the relevant aggregate representation, version increment on any relevant mutation; if representation varies by role/language use variant-bound ETag `"vN-<variant>"` and compare exact returned value; cannot apply ETag from another aggregate or actor. `412 VERSION_CONFLICT`, `428 PRECONDITION_REQUIRED`; body `version` not alternative. 409 for business state/stock. For append-only child edits root ETag, never child unversioned; where missing parent version use delta §2. Preconditions validated within locks; authorization precedes replay. For idempotent retry exact original precondition included in hash; replay successful prior result before checking current version, but after fresh authorization. GET with conditional read optional, no 304 until consumers support it.
- I operations require `Idempotency-Key` opaque UUID v4 (36 chars, max stored 120); scope principal kind+ID and operation ID, hash canonical normalized business inputs + path IDs + precondition + quote/assent hash; canonical sorted keys, preserve array order where semantic, exclude header language/correlation only. Unique row S01; same key/different hash 409, concurrent in-flight 409 `REQUEST_IN_PROGRESS` with Retry-After when known; successful replay returns original HTTP status and same logical IDs/state result (fresh authorization and redacted projection; replay not a new event). Do not cache auth tokens, evidence URLs or full PII; store minimal result IDs/status, result version/safe fields; on replay return safe original summary and allow GET for current details. local command atomic DB effect+idempotency row; rollback no completed record; external operation persisted before call, unique business operation key and stable external key per attempt. No key expiry enabling duplicate stock/money; retention DEP-017, maintain domain uniqueness independently. Auth login/register not blindly retried; rate limit/unique mobile and explicit sign-in after lost response. Queue after commit, recovery scan pending/unknown records/inbox; no external requests inside DB transaction. No arbitrary retry after timeout.
- Auth P = public browse, C = authenticated customer+own scope, G = visitor holding the guest cart cookie with own cart scope only, A = named admin+explicit operation grant, F = A+finance MFA current session; W = verified provider adapter, no app session. Customer Web/Admin use distinct Sanctum cookie session guard with CSRF and session regeneration, exact allowed origins/credentials, Secure HttpOnly session cookie, SameSite suitable to approved same-site deployment, no wildcards. Mobile bearer via dedicated customer token endpoint, no admin bearer issuance, store via existing mobile secure storage, no frontend secret. Logout revoke applicable credential only; disable/role revoke checks on every request incl replay, invalidate sessions/tokens/auth_version. All finance reads/exports/writes (including owner/reports) require current MFA; owner always requires MFA for protected admin operations (except bootstrap, MFA challenge/verification and logout); grant revoked → fail closed. Mechanism verification/recovery/MFA remains DEP-018/022 gated, no compulsory OTP/provider assumption. Rate limits initial technical defaults per IP/public 120/min, per principal 120/min, login 5/min per identity+IP (also aggregate IP), checkout 10/min, sensitive commands 20/min, uploads 10/min; tune in S05, no commercial SLA. Avoid user enumeration, generic login/reset response. Server-issued request IDs validated, log UTC, actor/subject/action/reason/result/duration/provider scope and correlation only; redact secrets, PAN/CVV, tokens, phone/address/notes; no stack traces, audit denied actions safely outside rollback, success inside transaction. No raw sensitive webhook storage.
- Timeouts proposed engineering defaults connect 5s, total outbound 15s per attempt (override actual provider contract); interactive client read deadline initial 30s not business SLA; GET retry <=2 on transport/503/429 honoring Retry-After and jitter, not on 4xx otherwise. POST retry only I same key+body, or explicit command recovery; unknown payment/refund verify actual PSP before new attempt. Worker job timeout < retry_after; tune queue/provider S03. DB deadlock rollback retry entire short transaction max 3 total with jitter per S01; no external side effects in closure. Return 202 for accepted durable async, GET poll status with capped backoff; unknown stays pending/unknown, never fabricated paid.

### Error registry — applicable to every contract
| HTTP | code | behavior |
|---|---|---|
| 200 | — | GET, successful mutation/replay |
| 201 | — | newly created resource, Location if applicable |
| 202 | — | durable pending operation, not success of payment/refund |
| 400 | BAD_REQUEST | malformed JSON/header |
| 401 | UNAUTHENTICATED | no/invalid/expired credential; Bearer challenge when relevant |
| 403 | FORBIDDEN / MFA_REQUIRED / CSRF_FAILED | no grant, fresh MFA missing, CSRF invalid (normalize Laravel 419) |
| 404 | RESOURCE_NOT_FOUND | missing or out-of-scope resource |
| 405 | METHOD_NOT_ALLOWED | Allow header |
| 409 | INVALID_STATE_TRANSITION / INSUFFICIENT_STOCK / PRICE_CHANGED_RECONFIRM / HOLD_EXPIRED / IDEMPOTENCY_CONFLICT / REQUEST_IN_PROGRESS / OWNER_APPROVAL_REQUIRED / POLICY_NOT_APPROVED / QUALITY_HOLD / PAYMENT_UNKNOWN / SKU_NOT_ELIGIBLE / ALLOCATION_EXCEEDED / DUPLICATE_REFERENCE / CANCEL_WINDOW_CLOSED / CARRIER_EVENT_UNVERIFIED / NOT_CONFIGURED / PRICE_NOT_APPROVED / SKU_NOT_PUBLISHED / SKU_UNPRICED / IMAGE_REQUIRED / LAST_IMAGE_REQUIRED / OWNER_ROLE_IMMUTABLE | domain conflict, no unauthorized effect; refresh or authorized review |
| 412 | VERSION_CONFLICT | refetch and explicit re-evaluation |
| 413 | FILE_TOO_LARGE | reject stream before storage |
| 415 | UNSUPPORTED_MEDIA_TYPE | reject |
| 422 | VALIDATION_ERROR | field map; typed input and cross-field errors |
| 428 | PRECONDITION_REQUIRED | GET version first |
| 429 | RATE_LIMIT_EXCEEDED | Retry-After |
| 500 | INTERNAL_ERROR | safe message + correlation |
| 503 | SERVICE_UNAVAILABLE | only transient unavailable before durable acceptance; unknown after acceptance shown through status endpoint |

All routes inherit 400/405/415/422/429/500/503 as applicable; C/A/F add 401/403/404; V adds 412/428; I adds idempotency conflicts; command guards add 409. Public unavailable/private record returns 404 without leaking existence. Errors localized, code never translated. Example success `{"status":true,"message":"تم إنشاء الطلب","data":{"id":"01J00000000000000000000000","order_number":"ORD-1052","order_state":"confirmed","payment_state":"unpaid","delivery_state":"not_dispatched","version":1}}`; abbreviated illustration only; full DTO below. Failure `{"status":false,"message":"تغير السعر، راجع الملخص","code":"PRICE_CHANGED_RECONFIRM","data":null}`; 422 `{"status":false,"message":"بيانات غير صالحة","code":"VALIDATION_ERROR","data":null,"errors":{"quantity":["يجب أن تكون الكمية موجبة"]}}`.

## 2. S01 reconciliation delta (S02-R01–R18; approved technical direction, migrations NOT RUN)
| ID | Required change / mapping | Owner / timing |
|---|---|---|
| R01 | String ID + public mapping above; no new public_id for all tables; resolve line_key under order | S03/S04 |
| R02 | Decimal strings; `DECIMAL(14,2)`/`DECIMAL(18,6)`; integer minor units adapter only | S03 |
| R03 | Standard envelope §1 supersedes imported `{data,meta,errors:[]}` and numeric ID examples | S03/S04 consumer fixture |
| R04 | Order axes §3, payment and delivery VARCHAR constrained by domain enum; no refund state flattened into order | S03 migration/test |
| R05 | Signed/encrypted quote token short validity (initial 5 min, engineering only), no quote table. Bind actor/cart version/hash of normalized address+payment+authoritative complete price incl policy version; no PII plaintext in token; server recomputes; expiry/change → preview/assent; no inventory hold until POST orders | S03 |
| R06 | Stock projection: protected reservations held/committed/exception while unresolved; `exception` means still reserved until explicit transition released/committed/consumed, never drop reserved sum implicitly | S03 |
| R07 | Pick corrections: keep immutable pick_pack_lines; add `pick_pack_line_reversals` minimal append-only (id, pick_pack_line_id UNIQUE FK, reason, actor_admin_id FK, occurred_at, operation_key UNIQUE); effective pick excludes reversed; reserve replacement with new reservation; release old only safe; no reversal after handover. This is explicit schema delta, not new business feature | S03 |
| R08 | Version columns for mutable roots lacking version used by V: categories, lots, admin_users (separate auth_version), admin_alerts, operating_hours, credit_notes, security_reviews, buyer_eligibilities already has; reconciliation `version` distinct revision; sku_media/product_documents use SKU version, stock_count_lines count version; all child edits bump root | S03 |
| R09 | Approval exact subject version/hash; 412/428 for If-Match, 409 for state; after approval transition version bump must retain approved content revision/hash distinct from concurrency version, verify canonical approved payload hash before execute. No approval self for stock; owner-authored PO still recorded owner approval + required review | S03 |
| R10 | Use idempotency_records and deterministic posting keys, shared underlying liability root for suspense vs PSP; not two ledgers | S03 |
| R11 | Settlement statement, collection, company_receipt, receipt_allocations separate; correction draft persistence: use typed minimal `finance_adjustment_requests` (id, original_entry_id FK, amount DECIMAL(14,2), direction, reason, evidence_id FK, requested_by FK, status draft/submitted/approved/rejected/posted, approval_id FK nullable, version, posted_entry_id UNIQUE nullable, timestamps); exact approved payload, append new finance entry; never direct ledger patch | S03, DG-07 |
| R12 | Return request customer references line_key, backend maps shipped pick quantities; use actual returned lot evidence, mismatch stays isolated; partial QC and refund cap shared across returns and RTS | S03, DEP-010 |
| R13 | Bundle/campaign draft only; do not create cart bundle tables or price formulas until DG-04. Active endpoints reserved but blocked | DG-04 |
| R14 | PO provenance: add nullable `distributor_quote_id` FK and `source_document_id` FK on PO lines, one source proof required before submit/commit; quote must match supplier/SKU/pack and cost or documented reviewed deviation; approval hash includes proofs. Preserve original PO historical content | S03 |
| R15 | Actual provider event inbox scope by provider kind+code+merchant; add provider_kind discriminator (payment/carrier) or namespace provider_code; carrier event ref link via safe normalized payload and validated shipment; no fake payment attempt association; durable unknown booking record if integration requires, provider contract gate | S03/integration |
| R16 | Auth challenges/session proof, storage and recovery framework migrations pinned in S03 after DEP-018/022; no plaintext secret, no assumed OTP | BUILD affected |
| R17 | `stock_movements` damage/disposal correction needs independent approved source outside count if source authorizes; current count_line required: use evidence/recount count flow, no generic direct correction; missing specific SOP stays DEP-003/012/014. For returned mismatched lot, quarantine traceable separately with approved evidence before any release; do not assign false lot | S03/gates |
| R18 | Correction of allocations/reconciliation: no overwrite posted lines. Add reversal reference to allocation rows (original_allocation_id nullable FK, signed nonzero delta; approved correction evidence on linked finance adjustment or variance). Scope cap uses net valid allocations; reconciliation new revision; do not silently set missing cost to zero. Exact evidence mapping to validate S03 | S03/DG-05/07 |

## 3. Shared lifecycle and transactional behavior
- Order order_state enum S01 unchanged: created, awaiting_payment, confirmed, picking, packed, handed_to_carrier, delivered, cancelled, return_to_sender, return_in_progress, closed, exception. payment_state technical projection: unpaid, pending, unknown, paid, failed, review_required; derived from verified payment/COD, refund separate: none, pending, partial, completed, review_required derived from actual refunds (never imply whole order refund when partial). delivery_state: not_dispatched, handed_over, in_delivery, delivered, rts_pending, rts_received, exception. Only domain command transitions, no arbitrary patch; order and payment may diverge; no regression of verified capture by late failure. Refund state isn't payment completion. order_state exception not automatic cancellation; source history retains preceding state.
- COD successful checkout atomically order + snapshots + committed reservations + cart converted; no second confirmation and no 24h non-confirmation expiry. 30m from confirmed_at inclusive server boundary, state guards (no after handover). Online order+held reservations+pending attempt committed before charge, 15m hold from server creation; PSP verify before release; if unknown preserve protected exception, no blind release. Late/orphan receipt → suspense, no automatic order or stock resurrection, require buyer assent/stock/price/authorized path else owner-approved refund. Payment callback/redirect from client cannot establish success. Cancellation releases safe reservation, not refund completion. Reorder new/fresh cart current eligibility and price, no saved address; existing cart replacement requires explicit versioned assent (no silent discard).
- Confirmed amendment prehandover only, buyer assents exact after_snapshot and version, finance approval if required; append revision of lines/address, change reservation and finance atomically. No direct edit historical totals. DG-02 no auto shortage/nonresponse action; pause and evidence, no partial dispatch. Pick FEFO current eligible lots, quantity guarded, complete validated pick before handover; stock consumed only on evidenced handover, one shipment/order, no external call in transaction. Two attempts max, attempt2 after failure1 and verified prior notice; failure2 RTS, physical return quarantine then QC. COD restriction only owner-reviewed reversible manual case, never auto ban.
- Inventory: physical=released+quarantine+blocked, reserved subset released; available=released−reserved only eligible/unblocked/unexpired lots. FEFO by expiry then ID, lock SKU/lot numeric ascending separately. Internal lot per receipt layer even untracked, no invented manufacturer lot. Receipt quarantined, per-quantity QC release/reject/block; no QC bypass. Count/recount snapshot version; independent second person checker even owner maker; no posting rejected/disputed. Ledger and projection atomic. PO approved before external commitment, partial actual receipts, source evidence, excess dispute not automatic acceptance. Costs by actual receipt/pick layer; fixed overhead separate; no below-cost sale without approved numeric loss budget+specific owner approval.
- Wrong or defective item: company covers return shipping (BR-041); do not invent a universal fee or charge customer; source evidence and DEP-010/039 approved operational method needed. Invoice excess must be owner-approved BEFORE accepted commitment; record disputed actual arrival separately, never increase approved PO by receipt. Until exact excess-approval record/flow agreed, do not post excess as accepted.
- Finance: actual PSP receipt once, unknown not failure, scope+provider reference dedupe; suspense shared liability; COD delivery, gross collection, settlement statement, actual company receipt, allocation, reconciliation independent. Daily review weekly owner approval, unresolved difference escalates after two business days; overdue next business day after contractual due; no invented weekends/fees. Refund exactly one source, original liability lock, cap total pending/unknown/approved/completed + chargeback/other same-liability effects, owner approval bound to content, verified completion proof. COD alternate payout/return eligibility gated. Return requested qty ≤ shipped after active/received counts; QC within 3 business days arrival; supplier claim and credit separate. No automatic refund on complaint closure or credit.
- Lock order S01 §5.1: idempotency → customer/cart or order root → financial/PO roots stable order → SKU ascending → lot/balance ascending → details → append movements/finance/audit. Inventory-only starts SKU then lot, never lock order after SKU. Orphan locks payment root; allocation source roots before settlement/reconciliation. No external call inside lock. Re-read current locked state and aggregate version; rollback all local effects on failure. S03 must finalize per-operation lock map and migration proof.

## 4. Schema notation and operation rules
`T?` means optional request key; `T|null` explicit null allowed; all non-optional request fields required, arrays min1 unless marked `[]0`; `{}` empty JSON only; PATCH all listed keys optional but at least one. `sN` string max N nonempty trimmed (unless nullable); `text` max 4000; `id` rules §1 (path IDs are type of target); `qty`, `int`, `bool`, `date`, `time` ISO time, `dt`, `money`, `signedMoney`, `cost`, `enum(a,b)`; `evidence` id authorized private document. `D` denotes explicit DTO below, `D[]` array, `L(D)` paginated. `Ack={id:id,state:string,version:int|null}` state is domain's declared enum, `Deleted={id:id,removed:bool}`. All mutations return only declared DTO fields; no generic ORM output. Output `D` detail uses declared fields, `L(D)` same projection with nested arrays bounded (large child collections separate pagination). Path `{id}` always target entity, nested `{line_id}` scoped to parent. `I`, `V`, `G` flags mean idempotency, If-Match, gate respectively. All rows inherit §1 common errors; guard failures map to named 409 unless 422 input or 403/404 access. Read grants named `feature.read` are technical capability labels requiring explicit role mapping (DEP-014/018/CS-01/DG-01), not role expansion; `PERM-nn` source matrix retained §8. Mutations use distinct endpoint grant (operation ID), plus stated PERM and conditions; no permission from path alone. If a grant isn't approved, deny. F required for any finance fields; ordinary operational DTOs omit costs and financial details except buyer own payment status/price. For every row test: valid input/actor/state, missing/invalid/unknown fields, denied or foreign ID, safe empty lists, I duplicate/replay+different payload, V stale/missing, relevant domain guard and atomic rollback. See §10 scenarios.

### Reusable structured request/response DTOs
- `Issue={code:s80,sku_id:id|null,field:s80|null,message:s500}`; `CartItem={sku_id:id,quantity:qty,unit_price:money|null,last_seen_unit_price:money|null,line_total:money|null,is_purchasable:bool,requires_assent:bool,issues:Issue[]0}`. `last_seen_unit_price` is the unit price the line was added at, kept so a moved price is visible; `requires_assent` is true when the current price differs from it, and such a line is not re-priced and is not purchasable until the buyer sends `assent` on F03-API-003.
- `AddressInput={recipient_name:s180,mobile:EgyptMobile,street_details:s500,region_code:s80,delivery_notes?:s500|null}`; region label generated by server. DG-03 decides exact zones and fields; no live checkout until configured. `DeliveryArea={code:s80,label_ar:s180,label_en:s180,available:bool}` (no invented fee).
- `CheckoutPreviewInput={cart_version:int,payment_method:enum(cod,online),address:AddressInput}`; `CheckoutPreview={cart_version:int,quote_token:s4096|null,quote_expires_at:dt|null,items:CartItem[]0,subtotal:money|null,discount_total:money|null,tax_total:money|null,delivery_fee:money|null,grand_total:money|null,currency:enum(EGP),can_place_order:bool,issues:Issue[]0}`. quote token only complete and lawful; no token if blocked. `PlaceOrder={cart_version:int,quote_token:s4096,address:AddressInput,payment_method:enum(cod,online),payment_option:s40}`; pressing successful checkout consents to signed quote, no additional checkbox/step mandated. `OrderResult={order:Order,payment:Payment|null}`.
- `PaymentState=enum(unpaid,pending,unknown,paid,failed,review_required)`; `DeliveryState=enum(not_dispatched,handed_over,in_delivery,delivered,rts_pending,rts_received,exception)`; `RefundState=enum(none,pending,partial,completed,review_required)`; `PaymentAction={type:enum(redirect),url:s2048,expires_at:dt|null}` provider-gated allowlisted HTTPS URL only; no client card data. If no action ready payment_action null. `Session={user:Customer}` cookie; `MobileSession={user:Customer,token:s4096,token_type:enum(Bearer)}` token returned once only; `AdminSession={user:AdminUser,mfa_required:bool,mfa_verified:bool}`. Login password candidate gated DEP-022/018; credentials not logged, `password` s128 min according to approved security policy (candidate min 12 for passwords), no forced OTP.
- `AmendInput={base_revision:int,reason:s500,changes:{address?:AddressInput,items?:{line_key:id,quantity:int}[]}}` quantity zero explicit removal only in amendment proposal; no substitute/addition without approved policy. `AmendProposal={base_revision:int,items:OrderLine[]0,address:Address,subtotal:money,discount_total:money,tax_total:money,delivery_fee:money,grand_total:money,currency:enum(EGP),proposal_hash:s64}`; assent binds hash, not a broad consent. Proposal not customer-visible until ready, no private assessment in customer view (customer Amendment DTO assessment null/omitted via distinct `CustomerAmendment` below).
- `CustomerAmendment={id:id,order_id:id,base_revision:int,applied_revision:int|null,status:enum(requested,review,awaiting_assent,approved,rejected,applied),version:int,proposal:AmendProposal|null}`. `ReturnItem={line_key:id,requested_qty:qty,received_qty:int,released_qty:int}` aggregate across internal pick rows. `ReturnInput={order_id:id,reason_code:s60,items:{line_key:id,quantity:qty}[],description?:s500}` free-text description stored as case/evidence only if permitted, never automatic policy. `RefundInput={order_id?:id|null,return_case_id?:id|null,original_payment_attempt_id?:id|null,original_cod_collection_id?:id|null,unapplied_receipt_id?:id|null,amount:money,reason:s500,payout_route?:s40|null,evidence_id?:evidence|null}` exactly one liability source; source positive, original root verified.
- `FinanceAdjustment={id:id,original_entry_id:id,amount:money,direction:enum(increase,decrease),reason:s500,evidence_id:evidence,status:enum(draft,submitted,approved,rejected,posted),approval_id:id|null,posted_entry_id:id|null,version:int}`. `PilotReport={from:date,to:date,sku_count:int,purchasing_customers:int,delivered_paid_orders:int,order_contribution:signedMoney|null,fixed_expenses:money|null,currency:enum(EGP),data_complete:bool,missing_inputs:string[]0}`; `DeliveryReportRow={region_code:s80,orders:int,delivered:int,failed:int,actual_cost:money|null,data_complete:bool}`; `MarginRow={sku_id:id,quantity:int,revenue:money|null,cost:money|null,contribution:signedMoney|null,data_complete:bool,missing_inputs:string[]0}`. Formulas DG-05 open: no numbers as final if required inputs absent. `MfaChallenge={challenge_id:id,expires_at:dt,method:s40}` and `MfaProof={mfa_verified:bool}` reserved integration; method/proof details blocked until mechanism selected; no assumed vendor.
- `ReceiptInput={purchase_order_id:id,source_document_id:evidence,received_at:dt,items:{po_line_id:id,received_qty:qty,manufacturer_lot?:s100|null,expiry_date?:date|null,manufactured_date?:date|null}[]}` unit cost derived server-side from approved PO, exact source verified; excess/discrepancy dispute not accepted implicitly. `QCInput={items:{line_id:id,quantity:qty,result:enum(release,reject,block),reason?:s500|null,evidence_id?:evidence|null}[]}` reject/block requires reason; line source determined by endpoint. `CountInput={items:{lot_id:id,bucket:enum(released,quarantine,blocked),counted_qty:int,balance_version:int}[]}` snapshot verified server, count nonnegative.
- `DecisionInput={reason:s500,evidence_id?:evidence|null}`; exact approval payload server-generated, actor/time never accepted as client assertion. `POInput={distributor_id:id,items:{sku_id:id,ordered_qty:qty,unit_cost:cost,distributor_quote_id?:id|null,source_document_id?:evidence|null}[]}` source proof before submit. `SettlementInput={provider_type:enum(psp,courier),provider_code:s60,merchant_scope:s80,reference:s150,gross_amount:money,allowed_fee_amount:money|null,reported_net_amount:money,due_at?:dt|null,evidence_id:evidence,items:{finance_entry_id:id,gross_amount:money,allowed_fee:money|null,reported_net:money}[]}` scope and source validated, signed adjustments via correction process. `ReconciliationInput={period_type:enum(daily,weekly),period_start:date,period_end:date,evidence_id?:evidence|null,items:{finance_entry_id:id,actual_amount:money|null,evidence_id?:evidence|null}[]}` expected and variance computed, no fabricated actual.

### Explicit response projections tied to S01
The following named field allowlists are schemas (not database serialization). DB-backed field type/nullability from S01 §4; delta fields marked above; public IDs mapped §1. `order_id` for customer DTO = public order ID; return item line_key scoped to order. All fields required in output, nullable as typed. FK-derived customer-facing fields use the target public ID; `OrderLine.line_key` is a stable string scoped to order; internal `Reservation.order_line_id` uses actual revision-row reference accessible only to authorized staff. `role.permission_codes` is an array of allowed capability strings, not arbitrary JSON. `status` strings for Claim/Chargeback/Return etc are finite domain states as specified in §3/source contract; precise provider-mapping enums gate. For `Ack` or `Deleted` no extra fields. `int` counts nonnegative unless delta. Operational fields with source VARCHAR state are server-defined allowlists per §3 / per command; never free user state. Financial DTOs are F only. Buyer `Payment` contains only own status/amount/action, no PSP IDs. Lists with children may omit child collections only by distinct summary schema (`DList` = D without named child arrays); L(D) below means DList for DTOs with child arrays, detail D includes them. Bound detail arrays to actual aggregate with request limits (100 lines per cart/command initial resource limit; history use separate L endpoint).

- `Customer` (customers): `{id:id, mobile:s20, email:s254|null, display_name:s150|null, locale:enum(ar,en)|null, status:enum(active,disabled), version:int}`.

- `Category` (categories): `{id:id, parent_id:id|null, name_ar:s180, name_en:s180, active:bool, version:int}`.

- `Sku` (skus): `{id:id, sku_code:s80, category_id:id, product_group_id:id|null, name_ar:s255, name_en:s255, description_ar:text|null, description_en:text|null, brand:s120|null, shade:s80|null, pack_variant:s180, pack_units:int|null, current_price:money|null, currency:s3, in_stock:bool, is_purchasable:bool, eligibility_status:enum(eligible,ineligible,unknown,sign_in_required), option_values:OptionValue[]0, images:Media[]0}`.

- `Product` (products): `{id:id, category_id:id, name_ar:s255, name_en:s255, description_ar:text|null, description_en:text|null, brand:s120|null, in_stock:bool, is_purchasable:bool, eligibility_status:enum(eligible,ineligible,unknown,sign_in_required), price_from:money|null, price_to:money|null, variant_count:int, pack_variants:s180[]0, variants:Sku[]0, images:Media[]0}`. A product is a grouping, never a sellable unit: every price, stock answer and cart line is the SKU's, and each derived field is the product's published variants read together, never a second rule: `is_purchasable` is true when at least one published variant is purchasable; `in_stock` is true when at least one purchasable variant is in stock; `eligibility_status` is the most permissive of those variants, in the order `eligible`, `sign_in_required`, `unknown`, `ineligible`, so a card never tells a buyer they cannot buy while a variant they can buy is on the page; `variant_count` is the number of published variants, the same set `variants` returns; `price_from`/`price_to` are the range over the purchasable variants and are null when none is purchasable. `variants` is present on the product detail and omitted on the list (`DList`).

- `AdminSku` (skus): `{id:id, sku_code:s80, category_id:id, product_group_id:id|null, name_ar:s255, name_en:s255, description_ar:text|null, description_en:text|null, brand:s120|null, shade:s80|null, pack_variant:s180, pack_units:int|null, tracking_mode:enum(batch,untracked), expiry_required:bool, min_remaining_days:int|null, low_stock_threshold:int|null, near_expiry_days:int|null, publication_status:enum(draft,review,published,disabled), current_price:money|null, currency:s3, version:int, option_values:OptionValue[]0, images:Media[]0, documents:ProductDocument[]0}`.

- `OptionValue` (sku_option_values): `{option_code:s40, option_name_ar:s80, option_name_en:s80, value_ar:s80, value_en:s80, sort_order:int}`. One row per axis per SKU; a SKU with no rows is a product with no options.

- `Media` (sku_media): `{id:id, alt_ar:s255|null, alt_en:s255|null, sort_order:int, url:s2048}`.

- `ProductDocument` (product_documents): `{id:id, sku_id:id, document_id:id, approval_state:enum(pending,approved,rejected), reviewed_at:dt|null}`.

- `Eligibility` (buyer_eligibilities): `{id:id, customer_id:id, buyer_class:s80, evidence_id:id|null, verified_at:dt|null, valid_until:date|null, status:enum(pending,verified,rejected,revoked), version:int}`.

- `EligibilityRule` (sku_eligibility_rules): `{id:id, sku_id:id, buyer_class:s80, decision:enum(allow,deny), proof_required:bool, evidence_id:id, effective_from:dt|null, effective_to:dt|null, status:enum(draft,active,retired), version:int}`.

- `Restock` (restock_interests): `{id:id, sku_id:id, submitted_at:dt, status:enum(active,withdrawn,closed)}`.

- `Cart` (carts): `{id:id, state:enum(draft,converted,abandoned), version:int, source_order_id:id|null, items:CartItem[]0, subtotal:money|null, currency:enum(EGP), issues:Issue[]0}`.

- `OrderLine` (order_lines): `{line_key:id, revision:int, sku_id:id, sku_code_snapshot:s80, name_ar_snapshot:s255, name_en_snapshot:s255, pack_snapshot:s180, quantity:int, unit_price:money, discount_amount:money, tax_amount:money|null, line_total:money}`.

- `Address` (order_addresses): `{recipient_name:s180, mobile:s20, street_details:s500, region_code:s80, region_label:s180|null, delivery_notes:s500|null, revision:int}`.

- `Order` (orders): `{id:id, order_number:s50, order_state:enum(created,awaiting_payment,confirmed,picking,packed,handed_to_carrier,delivered,cancelled,return_to_sender,return_in_progress,closed,exception), payment_method:enum(cod,online), payment_option:s40|null, confirmed_at:dt|null, self_cancel_until:dt|null, subtotal:money, discount_total:money, tax_total:money|null, delivery_fee:money|null, grand_total:money, currency:s3, current_revision:int, version:int, created_at:dt, payment_state:PaymentState, delivery_state:DeliveryState, refund_state:RefundState, allowed_actions:string[]0, items:OrderLine[]0, address:Address}`.

- `AdminOrder` (orders): `{id:id, order_number:s50, customer_id:id, order_state:enum(created,awaiting_payment,confirmed,picking,packed,handed_to_carrier,delivered,cancelled,return_to_sender,return_in_progress,closed,exception), payment_method:enum(cod,online), payment_option:s40|null, confirmed_at:dt|null, self_cancel_until:dt|null, subtotal:money, discount_total:money, tax_total:money|null, delivery_fee:money|null, grand_total:money, currency:s3, current_revision:int, version:int, created_at:dt, payment_state:PaymentState, delivery_state:DeliveryState, refund_state:RefundState, allowed_actions:string[]0, items:OrderLine[]0, address:Address}`.

- `Amendment` (order_amendments): `{id:id, order_id:id, base_revision:int, applied_revision:int|null, customer_assent_at:dt|null, status:enum(requested,review,awaiting_assent,approved,rejected,applied), version:int, proposal:AmendProposal|null, assessment:text|null}`.

- `Reservation` (reservations): `{id:id, order_line_id:id, lot_id:id, quantity:int, status:enum(held,committed,consumed,released,exception), expires_at:dt|null, committed_at:dt|null, released_at:dt|null}`.

- `Pick` (pick_packs): `{id:id, order_id:id, status:enum(picking,exception,packed,validated), validated_at:dt|null, version:int, items:PickLine[]0}`.

- `PickLine` (pick_pack_lines): `{id:id, reservation_id:id, quantity:int, reversed:bool}`.

- `Shipment` (shipments): `{id:id, order_id:id, shipment_number:s50, carrier_code:s60|null, carrier_reference:s150|null, status:enum(ready,handed_over,in_delivery,delivered,rts_pending,rts_received), handover_at:dt|null, final_outcome:s30|null, version:int, attempts:Attempt[]0}`.

- `Attempt` (delivery_attempts): `{id:id, shipment_id:id, attempt_number:int, attempted_at:dt, result:s30, reason:s500|null, pre_notice_event_id:id|null, evidence_id:id}`.

- `CODReview` (cod_review_cases): `{id:id, customer_id:id, incident_evidence_id:id, reason:s500, approval_id:id|null, status:enum(open,review,closed), restriction_state:s30|null, effective_at:dt|null, lifted_at:dt|null, version:int}`.

- `Stock` (stock_balances): `{id:id, lot_id:id, released_qty:int, quarantine_qty:int, blocked_qty:int, reserved_qty:int, version:int, physical_qty:int, available_qty:int}`.

- `Lot` (lots): `{id:id, sku_id:id, internal_code:s80, manufacturer_lot:s100|null, expiry_date:date|null, manufactured_date:date|null, blocked:bool, block_reason:s500|null, version:int, stock:Stock}`.

- `Movement` (stock_movements): `{id:id, lot_id:id, sku_id:id, movement_type:s40, released_delta:integer-string, quarantine_delta:integer-string, blocked_delta:integer-string, source_type:s40, source_id:id, occurred_at:dt, reason:s500|null}`.

- `Receipt` (goods_receipts): `{id:id, receipt_number:s50, purchase_order_id:id, source_document_id:id, received_at:dt, status:enum(draft,received,qc_pending,completed,disputed), version:int, items:ReceiptLine[]0}`.

- `ReceiptLine` (receipt_lines): `{id:id, goods_receipt_id:id, po_line_id:id, lot_id:id, received_qty:int, accepted_qty:int, rejected_qty:int}`.

- `QC` (qc_records): `{id:id, receipt_line_id:id|null, return_line_id:id|null, quantity:int, result:enum(release,reject,block), reason:s500|null, inspected_at:dt, evidence_id:id|null}`.

- `Count` (stock_counts): `{id:id, reference:s50, counted_by:id, started_at:dt, completed_at:dt|null, status:enum(open,review,closed), version:int, items:CountLine[]0}`.

- `CountLine` (stock_count_lines): `{id:id, lot_id:id, bucket:enum(released,quarantine,blocked), system_qty:int, counted_qty:int, recount_qty:int|null, balance_version:int}`.

- `Adjustment` (stock_adjustments): `{id:id, count_line_id:id, quantity_delta:integer-string, requested_by:id, checker_id:id|null, approval_id:id|null, status:enum(pending,approved,rejected,posted,disputed), movement_id:id|null, reason:s500, version:int}`.

- `Distributor` (distributors): `{id:id, legal_name:s255, contact_details:s255|null, terms_document_id:id|null, status:enum(pending,approved,disabled), version:int}`.

- `Quote` (distributor_quotes): `{id:id, distributor_id:id, sku_id:id, unit_cost:cost, currency:s3, quote_date:date, valid_until:date|null, terms_document_id:id|null, quality_document_id:id|null, pack_basis:s180}`.

- `PO` (purchase_orders): `{id:id, po_number:s50, distributor_id:id, status:enum(draft,submitted,approved,committed,partially_received,received,cancelled), owner_approval_id:id|null, committed_at:dt|null, currency:s3, version:int, items:POLine[]0}`.

- `POLine` (purchase_order_lines): `{id:id, sku_id:id, ordered_qty:int, unit_cost:cost, received_qty:int, distributor_quote_id:id|null, source_document_id:id|null}`.

- `LandedCost` (landed_cost_allocations): `{id:id, receipt_line_id:id, cost_type:s40, amount:signedCost, currency:s3, allocation_basis:s120, evidence_id:id, original_allocation_id:id|null}`.

- `Payment` (payment_attempts): `{id:id, order_id:id|null, status:enum(initiated,pending,succeeded,failed,unknown), requested_amount:money, confirmed_amount:money|null, currency:s3, initiated_at:dt, confirmed_at:dt|null, version:int, hold_expires_at:dt|null, payment_action:PaymentAction|null}`.

- `AdminPayment` (payment_attempts): `{id:id, order_id:id|null, provider_code:s60, merchant_scope:s80, provider_reference:s150|null, status:enum(initiated,pending,succeeded,failed,unknown), requested_amount:money, confirmed_amount:money|null, currency:s3, initiated_at:dt, confirmed_at:dt|null, provider_status:s80|null, evidence_id:id|null, version:int}`.

- `CODCollection` (cod_collections): `{id:id, shipment_id:id, gross_collected:money|null, currency:s3, collected_at:dt|null, remittance_due_at:dt|null, evidence_id:id|null, status:enum(pending,collected,disputed), version:int}`.

- `Settlement` (settlements): `{id:id, provider_type:enum(psp,courier), provider_code:s60, merchant_scope:s80, reference:s150, gross_amount:money, allowed_fee_amount:money|null, reported_net_amount:money, currency:s3, due_at:dt|null, evidence_id:id, status:enum(open,verified,disputed), version:int, items:SettlementLine[]0, actual_allocated_amount:money, outstanding_amount:money|null}`.

- `SettlementLine` (settlement_lines): `{id:id, finance_entry_id:id, gross_amount:money, allowed_fee:money|null, reported_net:money}`.

- `CompanyReceipt` (company_receipts): `{id:id, reference:s120, received_at:dt, amount:money, currency:s3, receipt_method:s40, evidence_id:id, recorded_by:id, allocated_amount:money, unallocated_amount:money}`.

- `Allocation` (receipt_allocations): `{id:id, company_receipt_id:id, settlement_id:id, amount:money, original_allocation_id:id|null}`.

- `Suspense` (unapplied_receipts): `{id:id, payment_attempt_id:id|null, company_receipt_id:id|null, amount:money, currency:s3, reason:s40, status:enum(open,investigating,resolved), received_at:dt, resolution_approval_id:id|null, resolution_reference:s255|null, resolved_at:dt|null, version:int}`.

- `Reconciliation` (reconciliations): `{id:id, period_type:enum(daily,weekly), period_start:date, period_end:date, revision:int, prepared_by:id, approved_by:id|null, approval_id:id|null, evidence_id:id|null, status:enum(draft,submitted,approved,reopened), prepared_at:dt|null, approved_at:dt|null, version:int, items:ReconciliationLine[]0}`.

- `ReconciliationLine` (reconciliation_lines): `{id:id, finance_entry_id:id, expected_amount:money, actual_amount:money|null, variance_amount:signedMoney|null, evidence_id:id|null, match_status:enum(matched,unmatched,variance,unknown)}`.

- `Variance` (finance_variances): `{id:id, reconciliation_line_id:id, amount:signedMoney, description:s500, status:enum(open,investigating,escalated,resolved,closed), discovered_at:dt, escalated_at:dt|null, resolved_at:dt|null, approval_id:id|null, resolution_entry_id:id|null, version:int}`.

- `FinanceEntry` (finance_entries): `{id:id, entry_type:s40, amount:money, currency:s3, direction:enum(increase,decrease), source_type:s40, source_id:id, original_entry_id:id|null, approval_id:id|null, posted_at:dt, evidence_id:id|null, reason:s500|null}`.

- `Chargeback` (chargebacks): `{id:id, payment_attempt_id:id, provider_dispute_ref:s150, principal_amount:money, fee_amount:money|null, currency:s3, status:s30, opened_at:dt, response_due_at:dt|null, resolved_at:dt|null, outcome:s40|null, evidence_id:id|null, version:int}`.

- `Return` (return_cases): `{id:id, return_number:s50, order_id:id, reason_code:s60, status:enum(requested,eligibility_review,approved,rejected,arrived_quarantine,qc_pending,qc_disposition,closed), arrived_at:dt|null, version:int, items:ReturnItem[]0, refund_state:RefundState}`.

- `AdminReturn` (return_cases): `{id:id, return_number:s50, order_id:id, intake_kind:enum(customer_return,rts), reason_code:s60, policy_id:id|null, status:enum(requested,eligibility_review,approved,rejected,arrived_quarantine,qc_pending,qc_disposition,closed), arrived_at:dt|null, evidence_id:id|null, version:int, items:AdminReturnLine[]0}`.

- `AdminReturnLine` (return_lines): `{id:id, pick_pack_line_id:id, requested_qty:int, received_qty:int, released_qty:int, disposition:s30|null}`.

- `Refund` (refunds): `{id:id, refund_reference:s80, order_id:id|null, return_case_id:id|null, original_payment_attempt_id:id|null, original_cod_collection_id:id|null, unapplied_receipt_id:id|null, amount:money, currency:s3, reason:s500, approval_id:id|null, status:enum(proposed,owner_approved,submitted,pending,unknown,failed,confirmed_completed,rejected), payout_route:s40|null, completed_at:dt|null, evidence_id:id|null, version:int, attempts:RefundAttempt[]0}`.

- `RefundAttempt` (refund_attempts): `{id:id, attempt_no:int, provider_code:s60, provider_reference:s150|null, state:enum(initiated,pending,unknown,failed,succeeded), submitted_at:dt, resolved_at:dt|null, evidence_id:id|null}`.

- `Claim` (distributor_claims): `{id:id, claim_reference:s80, distributor_id:id, purchase_order_id:id, return_case_id:id|null, status:s30, submitted_at:dt|null, disputed_at:dt|null, due_at:dt|null, closed_at:dt|null, evidence_id:id|null, version:int, items:ClaimLine[]0}`.

- `ClaimLine` (distributor_claim_lines): `{id:id, receipt_line_id:id, quantity:int, returned_qty:int, requested_credit:money|null}`.

- `Credit` (credit_notes): `{id:id, claim_id:id, reference:s100, amount:money, currency:s3, issued_at:date, verified_at:dt|null, evidence_id:id, version:int}`.

- `ReturnPolicy` (return_policies): `{id:id, buyer_class:s80|null, category_id:id|null, package_condition:s60|null, reason_code:s60|null, window_days:int|null, legal_evidence_id:id|null, status:enum(draft,active,retired), effective_from:date|null, effective_to:date|null, version:int}`.

- `Price` (price_changes): `{id:id, sku_id:id, old_price:money|null, new_price:money, currency:s3, status:enum(draft,submitted,approved,activated,rejected), approval_id:id|null, effective_at:dt|null, version:int}`.

- `Bundle` (bundles): `{id:id, code:s60, name_ar:s180, name_en:s180, status:enum(draft,submitted,approved,active,retired), approval_id:id|null, version:int, items:BundleLine[]0}`.

- `BundleLine` (bundle_lines): `{id:id, sku_id:id, quantity:int}`.

- `Campaign` (campaigns): `{id:id, code:s60, name_ar:s180, name_en:s180, status:enum(draft,submitted,approved,active,retired), starts_at:dt|null, ends_at:dt|null, approval_id:id|null, version:int}`.

- `ShipmentCost` (shipment_costs): `{id:id, shipment_id:id, delivery_attempt_id:id|null, cost_type:s40, amount:money|null, currency:s3, evidence_id:id|null}`.

- `Expense` (operating_expenses): `{id:id, expense_type:s40, classification:enum(fixed,variable,unclassified), order_id:id|null, amount:money, currency:s3, incurred_on:date, evidence_id:id}`.

- `Hours` (operating_hours): `{id:id, channel:s40, weekday:int, opens_at:time|null, closes_at:time|null, effective_from:date, effective_to:date|null, is_closed:bool, version:int}`.

- `Alert` (admin_alerts): `{id:id, alert_type:s30, sku_id:id, lot_id:id|null, triggered_at:dt, acknowledged_at:dt|null, status:enum(open,acknowledged,closed), version:int}`.

- `Subscription` (push_subscriptions): `{id:id, permission_state:enum(granted,denied,revoked), revoked_at:dt|null}`.

- `Notification` (notification_events): `{id:id, event_type:s40, channel:s30|null, source_type:s40, source_id:id, status:enum(pending,processing,sent,failed,unknown), sent_at:dt|null, evidence_id:id|null, provider_reference:s150|null}`.

- `Case` (support_cases): `{id:id, case_number:s50, order_id:id, case_type:enum(complaint,cancellation,return), description:text, state:enum(open,in_review,awaiting_customer,awaiting_internal,resolved,closed,review_requested), submitted_at:dt, version:int, history:CaseEvent[]0}`.

- `AdminCase` (support_cases): `{id:id, case_number:s50, order_id:id, customer_id:id, case_type:enum(complaint,cancellation,return), description:text, state:enum(open,in_review,awaiting_customer,awaiting_internal,resolved,closed,review_requested), assigned_admin_id:id|null, linked_action_type:s40|null, linked_action_id:id|null, submitted_at:dt, version:int, history:AdminCaseEvent[]0}`.

- `CaseEvent` (case_events): `{id:id, event_type:s40, previous_state:s30|null, new_state:s30|null, customer_message:text|null, occurred_at:dt}`.

- `AdminCaseEvent` (case_events): `{id:id, event_type:s40, previous_state:s30|null, new_state:s30|null, customer_message:text|null, internal_note:text|null, reason:s500|null, evidence_id:id|null, occurred_at:dt}`.

- `AdminUser` (admin_users): `{id:id, username:s120, display_name:s150, status:enum(active,disabled), version:int, role_codes:string[]0}`.

- `Role` (admin_roles): `{id:id, code:s60, name:s120, permission_codes:string[]0, version:int}`.

- `Approval` (approvals): `{id:id, subject_type:s40, subject_id:id, subject_version:int, decision:enum(approved,rejected), approver_id:id, reason:s500|null, decided_at:dt}`.

- `Evidence` (document_evidence): `{id:id, mime_type:s100, byte_size:integer-string, document_type:s60, original_name:s255|null, created_at:dt}`.

- `Audit` (audit_events): `{id:id, actor_type:enum(admin,customer,system,provider), actor_admin_id:id|null, actor_customer_id:id|null, event_type:s80, subject_type:s40|null, subject_id:id|null, correlation_id:s120, occurred_at:dt}`.

- `SecurityReview` (security_reviews): `{id:id, reviewer_id:id, review_date:date, status:enum(open,completed,escalated), suspicious_event_id:id|null, escalated_at:dt|null, completed_at:dt|null}`.

## 5. Canonical endpoint inventory
Paths relative to `/api/v1`. Operation IDs generated in source order, stable in this version; aliases prohibited. `G` marks gate on affected effect, not whole feature. For read routes with G, return actual partial data with explicit incomplete status if safe, otherwise 409 POLICY_NOT_APPROVED/NOT_CONFIGURED; no mock live values. Creation commands 201 only for new resources (including receipt/case), 200 existing/transition; 202 only durable external accepted; each row below specifies normal success; idempotent replay preserves original code. Parent precondition for collection create with V is the referenced parent as stated in guard; otherwise target path ID. Request for GET is query schema, no body. All common validation/errors §1/§4 apply. `OrderState` enum §3; `CaseState=enum(open,in_review,awaiting_customer,awaiting_internal,resolved,closed,review_requested)`; all `status?:sN`/`type?:sN` filters must be server enum allowlists of source states (not arbitrary search). `SignedCost` signed six decimal string. `Qty` domain caps. Auth MFA required whenever reading/writing financial fields, including procurement costs; this is conservative implementation of all finance-access 2FA, not a new role grant. Owner/finance actual approved grant must also exist; Purchasing can use granted procurement capabilities once session MFA verified. Public auth endpoints with G are not live until mechanism approved. All blocked contracts are interface placeholders, not implementation authority. Error registry shared and operation-specific guard text below; `INVALID_STATE_TRANSITION` for any invalid state, `OWNER_APPROVAL_REQUIRED` for missing exact approval, `POLICY_NOT_APPROVED` for policy gate, `NOT_CONFIGURED` for missing provider/config, `QUALITY_HOLD` for QC/expiry, `ALLOCATION_EXCEEDED` for cumulative caps. Each operation has test IDs `AT-<operation ID>-01..06` (happy, validation, auth, state, retry/concurrency, boundary as applicable), NOT RUN. For non-applicable test types mark N/A with reason at build, not PASS.

### F01 — Identity & Eligibility

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F01-API-001 `POST /auth/register` | P; G | `{mobile:EgyptMobile,email?:s254&#124;null,display_name?:s150&#124;null,password:s128,password_confirmation:s128}` | `Customer` — 201 (existing 200 if specified) | unique normalized mobile; verification/recovery gate; never auto grant eligibility; FR-ACC-001/005; DR-C02-CONTACT-001 |
| F01-API-002 `POST /auth/session` | P; G | `{mobile:EgyptMobile,password:s128}` | `Session` — 200 | web customer guard only; regenerate session; verification mechanism gated; FR-ACC-001 |
| F01-API-003 `POST /auth/mobile-token` | P; G | `{mobile:EgyptMobile,password:s128,device_name:s120}` | `MobileSession` — 200 | customer bearer only, token once, no admin; verification gate; FR-ACC-001 |
| F01-API-004 `DELETE /auth/session` | C; - | `{}` | `{revoked:bool}` — 200 | revoke current cookie session or bearer credential; invalidate CSRF/session; FR-ACC-001 |
| F01-API-005 `GET /me` | C; - | `{}` | `Customer` — 200 | current customer only; FR-ACC-001/005 |
| F01-API-006 `PATCH /me` | C; V | `{display_name?:s150&#124;null,email?:s254&#124;null,locale?:enum(ar,en)}` | `Customer` — 200 | no direct mobile/status/password change; validate email optional; FR-ACC-005 |
| F01-API-007 `POST /auth/recovery-requests` | P; G | `{mobile:EgyptMobile}` | `{accepted:bool}` — 200 | generic response; blocked until DEP-022 approved mechanism, no identity disclosure; FR-ACC-001; DEP-022 |
| F01-API-008 `POST /auth/recovery-completions` | P; G | `{challenge_id:id,proof:s4096,new_password:s128,password_confirmation:s128}` | `{completed:bool}` — 200 | reserved contract; proof format/identity recovery gated; revoke credentials; FR-ACC-001; DEP-022 |
| F01-API-009 `POST /me/mobile-change-requests` | C; G | `{new_mobile:EgyptMobile}` | `{accepted:bool}` — 200 | reserve only until approved verification; no direct update; FR-ACC-005; DEP-022 |
| F01-API-010 `POST /me/mobile-change-completions` | C; I,G | `{challenge_id:id,proof:s4096}` | `Customer` — 200 | verify ownership and uniqueness; revoke affected sessions; gated mechanism; FR-ACC-005; DEP-022 |
| F01-API-011 `GET /admin/customers` | A; L | `{search?:s100,status?:enum(active,disabled),sort_by?:enum(id,created_at)}` | `L(Customer)` — 200 | authorized projection and filters only; FR-ACC-001/005; explicit identity read grant |
| F01-API-012 `GET /admin/customers/{id}` | A; - | `{}` | `Customer` — 200 | resolve resource within scope; return ETag if versioned; FR-ACC-001/005; explicit identity read grant |
| F01-API-013 `GET /admin/customers/{customer_id}/eligibilities` | A; L | `{buyer_class?:s80,status?:enum(pending,verified,rejected,revoked),sort_by?:enum(id)}` | `L(Eligibility)` — 200 | authorized projection and filters only; FR-CAT-003; DG-06 |
| F01-API-014 `GET /admin/customers/{customer_id}/eligibilities/{id}` | A; - | `{}` | `Eligibility` — 200 | resolve resource within scope; return ETag if versioned; FR-CAT-003; DG-06 |
| F01-API-015 `POST /admin/customers/{customer_id}/eligibilities` | A; I | `{buyer_class:s80,evidence_id?:evidence&#124;null,valid_until?:date&#124;null}` | `Eligibility` — 201 (existing 200 if specified) | draft pending only, evidence access and matrix DG-06; FR-CAT-003; DG-06 |
| F01-API-016 `POST /admin/customers/{customer_id}/eligibilities/{id}/decide` | A; I,V,G | `{decision:enum(verified,rejected,revoked),reason:s500,evidence_id?:evidence&#124;null}` | `Eligibility` — 200 | explicit grant and approved legal matrix; no arbitrary class; FR-CAT-003; DG-06 |

### F02 — Catalog

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F02-API-001 `GET /catalog/categories` | P; L | `{parent_id?:id,search?:s100,sort_by?:enum(id,name_ar,name_en)}` | `L(Category)` — 200 | authorized projection and filters only; PERM-01; FR-CAT-001 |
| F02-API-002 `GET /catalog/skus` | P; L | `{category_id?:id,search?:s100,in_stock?:bool,pack_variant?:s180,code?:s80,sort_by?:enum(id,name_ar,name_en,current_price)}` | `L(Sku)` — 200 | authorized projection and filters only; only rows that can be bought are listed: `publication_status = 'published'` and `current_price IS NOT NULL`, so an unpriced published row is absent rather than shown and refused; every row carries `product_group_id` so a client can group without a second call; PERM-01; FR-CAT-001/003 |
| F02-API-003 `GET /catalog/skus/{id}` | P; - | `{}` | `Sku` — 200 | resolve resource within scope; return ETag if versioned; PERM-01; FR-CAT-001/003 |
| F02-API-027 `GET /catalog/products` | P; L | `{category_id?:id,search?:s100,in_stock?:bool,sort_by?:enum(id,name_ar,name_en,price_from)}` | `L(Product)` — 200 | the browsing grid: one row per product, `variants` omitted; `price_from`/`price_to` are the range over purchasable variants; a product with nothing priced does not appear at all, so the grid and the facets count the same rows; PERM-01; FR-CAT-001/003 |
| F02-API-028 `GET /catalog/products/{id}` | P; - | `{}` | `Product` — 200 | the product page: the product with its `variants` in one answer so a buyer chooses without a second call; 404 for a product with no published variant; PERM-01; FR-CAT-001/003 |
| F02-API-029 `GET /catalog/skus/{id}/images/{media}` | P; - | `{}` | `binary image/jpeg or image/png` — 200 | the photograph of a published SKU, for a visitor with no account; bytes come from the same private objects the admin preview serves, sniffed and bounded the same way; a draft, a SKU under review and a disabled SKU all answer 404 rather than 403; the response carries a validator and a public cache directive; PERM-01; FR-CAT-001; DR-F02-MEDIA-001 |
| F02-API-030 `GET /catalog/facets` | P; - | `{}` | `Facets` — 200 | the counts a listing needs: per active category the product groups and codes that are published and priced, and the pack lines with their code counts; the same set the `pack_variant` filter accepts, so a facet and a filter cannot disagree; PERM-01; FR-CAT-001 |
| F02-API-004 `POST /restock-interests` | C; I,G | `{sku_id:id,consent_reference?:s255&#124;null}` | `Restock` — 201 (existing 200 if specified) | nonbinding OOS interest; no purchase/hold/marketing; duplicate active intent same result; DEP-023; FR-CAT-002 |
| F02-API-005 `POST /restock-interests/{id}/withdraw` | C; I | `{}` | `Restock` — 200 | own interest only; no order effect; FR-CAT-002 |
| F02-API-006 `GET /admin/restock-interests` | A; L | `{sku_id?:id,status?:enum(active,withdrawn,closed),sort_by?:enum(id,submitted_at)}` | `L(Restock)` — 200 | authorized projection and filters only; FR-CAT-002 |
| F02-API-007 `GET /admin/categories` | A; L | `{parent_id?:id,active?:bool,search?:s100,sort_by?:enum(id,name_ar,name_en)}` | `L(Category)` — 200 | authorized projection and filters only; FR-CAT-001 |
| F02-API-008 `GET /admin/categories/{id}` | A; - | `{}` | `Category` — 200 | resolve resource within scope; return ETag if versioned; FR-CAT-001 |
| F02-API-009 `POST /admin/categories` | A; I | `{parent_id?:id&#124;null,name_ar:s180,name_en:s180,regulatory_class?:s80&#124;null}` | `Category` — 201 (existing 200 if specified) | create inactive; parent valid/no cycle; no legal authorization by category alone; FR-CAT-001 |
| F02-API-010 `PATCH /admin/categories/{id}` | A; V | `{parent_id?:id&#124;null,name_ar?:s180,name_en?:s180,regulatory_class?:s80&#124;null,active?:bool}` | `Category` — 200 | no cycle, activation does not publish SKU; explicit grant; FR-CAT-001 |
| F02-API-011 `GET /admin/skus` | A; L | `{category_id?:id,product_group_id?:id,publication_status?:enum(draft,review,published,disabled),search?:s100,sort_by?:enum(id,sku_code,name_ar)}` | `L(AdminSku)` — 200 | authorized projection and filters only; `product_group_id` is added by the recorded delta DR-F02-GROUP-FILTER-001, which keeps the row S02's and amends one filter rather than restating the operation; FR-CAT-001/003 |
| F02-API-012 `GET /admin/skus/{id}` | A; - | `{}` | `AdminSku` — 200 | resolve resource within scope; return ETag if versioned; FR-CAT-001/003 |
| F02-API-013 `POST /admin/skus` | A; I | `{sku_code:s80,category_id:id,product_group_id?:id&#124;null,name_ar:s255,name_en:s255,description_ar?:text&#124;null,description_en?:text&#124;null,brand?:s120&#124;null,shade?:s80&#124;null,pack_variant:s180,pack_units?:qty&#124;null,tracking_mode:enum(batch,untracked),expiry_required:bool,min_remaining_days?:int&#124;null,low_stock_threshold?:int&#124;null,near_expiry_days?:int&#124;null,option_values?:{option_code:s40,option_name_ar:s80,option_name_en:s80,value_ar:s80,value_en:s80,sort_order?:int}[]}` | `AdminSku` — 201 (existing 200 if specified) | draft only; sku_code unique; no direct price/publish; one row per option axis, a second row for the same axis is refused; FR-CAT-003; DG-01/06 |
| F02-API-014 `PATCH /admin/skus/{id}` | A; V | `{sku_code:s80,category_id:id,product_group_id?:id&#124;null,name_ar:s255,name_en:s255,description_ar?:text&#124;null,description_en?:text&#124;null,brand?:s120&#124;null,shade?:s80&#124;null,pack_variant:s180,pack_units?:qty&#124;null,tracking_mode:enum(batch,untracked),expiry_required:bool,min_remaining_days?:int&#124;null,low_stock_threshold?:int&#124;null,near_expiry_days?:int&#124;null,option_values?:{option_code:s40,option_name_ar:s80,option_name_en:s80,value_ar:s80,value_en:s80,sort_order?:int}[]}` | `AdminSku` — 200 | PATCH keys optional; an absent `option_values` keeps the stored rows, an explicit empty array clears them; tracking/pack immutable if historical stock or order; re-review impacted publication; no price; FR-CAT-003 |
| F02-API-015 `POST /admin/skus/{id}/submit-review` | A; I,V | `{}` | `AdminSku` — 200 | draft→review; required source evidence and tracking configured; FR-CAT-003 |
| F02-API-016 `POST /admin/skus/{id}/publish` | A; I,V,G | `DecisionInput` | `AdminSku` — 200 | review→published only after legal, QC, approved price, DG-01 publication grant and DG-06; OOS already-lawful visible per GAP23; FR-CAT-003; DG-01/06 |
| F02-API-017 `POST /admin/skus/{id}/unpublish` | A; I,V | `DecisionInput` | `AdminSku` — 200 | disable; never delete history; current cart revalidation; FR-CAT-003 |
| F02-API-018 `POST /admin/skus/{id}/documents` | A; I,V | `{document_id:evidence}` | `ProductDocument` — 201 (existing 200 if specified) | private proof link pending; SKU parent version; duplicate link rejected; FR-CAT-003 |
| F02-API-019 `POST /admin/skus/{id}/documents/{document_id}/review` | A; I,V,G | `{decision:enum(approved,rejected),reason:s500}` | `ProductDocument` — 200 | document belongs to SKU; publication grant gated; no implied regulatory approval; FR-CAT-003; DG-01 |
| F02-API-020 `POST /admin/skus/{id}/media` | A; I,V | `multipart {file:binary,alt_ar?:s255&#124;null,alt_en?:s255&#124;null,sort_order?:int}` | `Media` — 201 (existing 200 if specified) | public catalog image only; image sniff/reencode; never publish evidence; FR-CAT-001/003 |
| F02-API-021 `DELETE /admin/skus/{id}/media/{media_id}` | A; I,V | `{}` | `Deleted` — 200 | unlink public image only; history storage policy DEP-017; FR-CAT-001/003 |
| F02-API-022 `GET /admin/skus/{sku_id}/eligibility-rules` | A; L | `{status?:enum(draft,active,retired),buyer_class?:s80,sort_by?:enum(id)}` | `L(EligibilityRule)` — 200 | authorized projection and filters only; FR-CAT-003; DG-06 |
| F02-API-023 `POST /admin/skus/{sku_id}/eligibility-rules` | A; I,V | `{buyer_class:s80,decision:enum(allow,deny),proof_required:bool,evidence_id:evidence,effective_from?:dt&#124;null,effective_to?:dt&#124;null}` | `EligibilityRule` — 201 (existing 200 if specified) | draft; no overlap or activation before legal review; FR-CAT-003; DG-06 |
| F02-API-024 `POST /admin/skus/{sku_id}/eligibility-rules/{id}/activate` | A; I,V,G | `DecisionInput` | `EligibilityRule` — 200 | approved legal matrix and explicit permission; reject overlapping active rule; FR-CAT-003; DG-06 |
| F02-API-025 `POST /admin/skus/{sku_id}/eligibility-rules/{id}/retire` | A; I,V,G | `DecisionInput` | `EligibilityRule` — 200 | recheck affected purchase access; no historical changes; FR-CAT-003; DG-06 |

### F03 — Cart & Checkout

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F03-API-001 `GET /cart` | C&#124;G; - | `{}` | `Cart&#124;null` — 200 | read only; no cart create on GET; null if no active draft; FR-ORD-007/008; PERM-02 |
| F03-API-002 `POST /cart` | C&#124;G; I | `{}` | `Cart` — 201 (existing 200 if specified) | create/get sole active cart under customer lock; no reserve; FR-ORD-007; PERM-02 |
| F03-API-003 `PUT /cart/items/{sku_id}` | C&#124;G; I,V | `{quantity:qty,assent?:bool}` | `Cart` — 200 | active own cart; absolute quantity not increment; unpublished or unpriced SKU returns 409 (`SKU_NOT_PUBLISHED` or `SKU_UNPRICED`) without changing the cart; eligibility/stock availability indicative; check V; `assent` accepts the current price of a line whose price moved since it was added, and without it such a line comes back `requires_assent` and is not re-priced; FR-ORD-007; PERM-02 |
| F03-API-004 `DELETE /cart/items/{sku_id}` | C&#124;G; I,V | `{}` | `Cart` — 200 | own draft; remove only this line; FR-ORD-007; PERM-02 |
| F03-API-005 `GET /checkout/delivery-areas` | C; - | `{}` | `DeliveryArea[]0` — 200 | configured lawful zones only; DG-03, empty not fake coverage; FR-ACC-002; DG-03 |
| F03-API-006 `GET /operating-hours` | P; - | `{}` | `Hours[]0` — 200 | published effective hours; 24/7 order intake unaffected; omit internal version if public consumer separate projection; FR-ORD-005 |
| F03-API-007 `POST /checkout/preview` | C; G | `CheckoutPreviewInput` | `CheckoutPreview` — 200 | read-only pricing computation via POST (address sensitive); no reservation; quote only complete; reject wrong cart version 409; no auto price assent; FR-ORD-007/008; PERM-02; DG-03/04/06/07 |
| F03-API-008 `POST /orders` | C; I,G | `PlaceOrder` | `OrderResult` — 201 / 202 | 201 COD confirmed/online order durable; 202 if asynchronous initiation accepted; verify quote/cart under lock; stock+order+snapshot+cart atomic; unknown charge not retry new key; gate provider/coverage; `payment_option` is the catalogue rail he picked and must settle as the `payment_method` sent, or the placement is refused naming the rail; FR-ORD-005/006/007/008; PERM-02; DR-GAP14-COD-001; DR-PAY-MANUAL-001 |

### F04 — Orders

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F04-API-001 `GET /orders` | C; L | `{order_state?:OrderState,from?:date,to?:date,sort_by?:enum(id,created_at),sort_direction?:enum(asc,desc)}` | `L(Order)` — 200 | authorized projection and filters only; FR-ORD-001/004; FR-OUT-002 |
| F04-API-002 `GET /orders/{id}` | C; - | `{}` | `Order` — 200 | resolve resource within scope; return ETag if versioned; FR-ORD-001/004; FR-OUT-002 |
| F04-API-003 `GET /orders/{id}/payment` | C; - | `{}` | `Payment&#124;null` — 200 | own order; COD null (COD state in Order), only current verified online attempt; no provider secret; FR-ORD-008; FR-PAY-001 |
| F04-API-004 `POST /orders/{id}/cancel` | C; I,V | `{reason?:s500&#124;null}` | `Order` — 200 | <=30m inclusive and state safe; no after handover; cancel releases safe stock, refund separate; otherwise CANCEL_WINDOW_CLOSED then support; FR-ORD-001; PERM-03 |
| F04-API-005 `POST /orders/{id}/reorder-cart` | C; I | `{replace_cart:bool,cart_version?:int}` | `Cart` — 200 | fresh cart/current eligibility and price; explicit replace consent + current cart version if existing; never silently delete active cart; no address reuse; FR-ORD-004 |
| F04-API-006 `POST /orders/{id}/amendment-requests` | C; I,V | `AmendInput` | `CustomerAmendment` — 201 (existing 200 if specified) | pre-handover, own order current revision, no direct edit; FR-ORD-002; PERM-14 |
| F04-API-007 `GET /orders/{id}/amendment-requests` | C; L | `{sort_by?:enum(id)}` | `L(CustomerAmendment)` — 200 | own order only; omit internal notes; FR-ORD-002 |
| F04-API-008 `GET /orders/{order_id}/amendment-requests/{id}` | C; - | `{}` | `CustomerAmendment` — 200 | own scoped amendment version; no private assessment; FR-ORD-002 |
| F04-API-009 `POST /orders/{order_id}/amendment-requests/{id}/assent` | C; I,V | `{proposal_hash:s64,accepted:bool}` | `CustomerAmendment` — 200 | exact proposed version/hash; reject assent after handover/change; false rejects proposal; true records assent not direct apply; FR-ORD-002; PERM-14 |
| F04-API-010 `GET /admin/orders` | A; L | `{customer_id?:id,order_state?:OrderState,payment_state?:PaymentState,delivery_state?:DeliveryState,search?:s100,from?:date,to?:date,sort_by?:enum(id,created_at)}` | `L(AdminOrder)` — 200 | authorized projection and filters only; FR-ORD-001/002/003; scoped ops read |
| F04-API-011 `GET /admin/orders/{id}` | A; - | `{}` | `AdminOrder` — 200 | resolve resource within scope; return ETag if versioned; FR-ORD-001/002/003; scoped ops read |
| F04-API-012 `POST /admin/orders/{id}/cancel` | A; I,V,G | `DecisionInput` | `AdminOrder` — 200 | only authorized support/owner route under approved policy; no posthandover direct cancellation; DG-02 unresolved outcomes blocked; FR-ORD-001/002; DG-02; PERM-14 |
| F04-API-013 `GET /admin/amendments` | A; L | `{order_id?:id,status?:enum(requested,review,awaiting_assent,approved,rejected,applied),sort_by?:enum(id)}` | `L(Amendment)` — 200 | authorized projection and filters only; FR-ORD-002; PERM-14 |
| F04-API-014 `GET /admin/amendments/{id}` | A; - | `{}` | `Amendment` — 200 | resolve resource within scope; return ETag if versioned; FR-ORD-002; PERM-14 |
| F04-API-015 `POST /admin/orders/{id}/amendment-requests` | A; I,V | `AmendInput` | `Amendment` — 201 (existing 200 if specified) | authorized support assisted request; record actual buyer request; no auto consent; FR-ORD-002; PERM-14 |
| F04-API-016 `POST /admin/amendments/{id}/assess` | A; I,V | `{assessment:text,changes:AmendInput,evidence_id?:evidence&#124;null}` | `Amendment` — 200 | calculate authoritative after snapshot and feasibility; transition awaiting_assent; financial impact reviewed, no silent substitute; FR-ORD-002; PERM-14 |
| F04-API-017 `POST /admin/amendments/{id}/approve` | F; I,V,G | `DecisionInput` | `Amendment` — 200 | owner when financial/approval policy requires; exact version and assent; no apply before consent; FR-ORD-002; PERM-14 |
| F04-API-018 `POST /admin/amendments/{id}/reject` | A; I,V | `DecisionInput` | `Amendment` — 200 | preapply only; reason and event; no order change; FR-ORD-002; PERM-14 |
| F04-API-019 `POST /admin/amendments/{id}/apply` | A; I,V,G | `{}` | `AdminOrder` — 200 | atomic revision/reservation/finance changes; required owner approval and financial actor where applicable; exact assent; no after handover; FR-ORD-002; PERM-14 |

### F05 — Fulfillment & Delivery

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F05-API-001 `GET /admin/picks` | A; L | `{order_id?:id,status?:enum(picking,exception,packed,validated),sort_by?:enum(id)}` | `L(Pick)` — 200 | authorized projection and filters only; FR-INV-002; FR-ORD-003; PERM-13 |
| F05-API-002 `GET /admin/picks/{id}` | A; - | `{}` | `Pick` — 200 | resolve resource within scope; return ETag if versioned; FR-INV-002; FR-ORD-003; PERM-13 |
| F05-API-003 `POST /admin/picks` | A; I,V | `{order_id:id,items:{reservation_id:id,quantity:qty}[]}` | `Pick` — 201 (existing 200 if specified) | own admin grant; order confirmed, FEFO and actual lot; exact qty per reservation; parent order ETag, unique pick; FR-INV-002; PERM-13 |
| F05-API-004 `POST /admin/picks/{id}/exceptions` | A; I,V | `{reservation_id:id,reason:s500,evidence_id?:evidence&#124;null}` | `Pick` — 200 | short/damaged/invalid lot pause; no split or silent substitute; FR-ORD-003; DG-02; PERM-13 |
| F05-API-005 `POST /admin/picks/{id}/reversals` | A; I,V | `{pick_pack_line_id:id,reason:s500,evidence_id?:evidence&#124;null}` | `Pick` — 200 | unused prehandover only; append reversal; protected reservation until resolved; FR-INV-002; S02-R07; PERM-13 |
| F05-API-006 `POST /admin/picks/{id}/allocations` | A; I,V | `{items:{reservation_id:id,quantity:qty}[]}` | `Pick` — 200 | replacement/current reserved eligible lot; preserve history; no duplicate effective allocation; FR-INV-002; PERM-13 |
| F05-API-007 `POST /admin/picks/{id}/pack` | A; I,V | `{}` | `Pick` — 200 | complete order quantities only; no QC/expiry conflict; FR-ORD-003; PERM-13 |
| F05-API-008 `POST /admin/picks/{id}/validate` | A; I,V | `DecisionInput` | `Pick` — 200 | packed→validated; full current revision and actual lots; no handover yet; FR-ORD-003; PERM-13 |
| F05-API-009 `POST /admin/orders/{id}/dispatch` | A; I,V,G | `{carrier_code:s60,carrier_reference:s150,handover_at:dt,evidence_id:evidence}` | `Shipment` — 200 | one full validated shipment, evidence actual handover; consume reserved/physical atomically; booking outside tx, unknown booking not duplicate; FR-ORD-003; PERM-13; DEP-008 |
| F05-API-010 `GET /admin/shipments` | A; L | `{order_id?:id,order_number?:s40,carrier_code?:s60,from?:date,to?:date,sort_by?:enum(id,handover_at)}` | `L(Shipment)` — 200 | authorized projection and filters only; no status filter until attempts and return receipt exist, recorded in DR-F05-SHIPMENT-READ-001; FR-ORD-003; PERM-13 |
| F05-API-011 `GET /admin/shipments/{id}` | A; - | `{}` | `Shipment` — 200 | resolve resource within scope; 409 INVALID_STATE_TRANSITION when the handover document was not consumed by its own handover, recorded in DR-F05-SHIPMENT-READ-001; return ETag if versioned; FR-ORD-003; PERM-13 |
| F05-API-012 `POST /admin/shipments/{id}/notice-evidence` | A; I,V,G | `{channel:s30,sent_at:dt,evidence_id:evidence,provider_reference?:s150&#124;null}` | `Notification` — 201 (existing 200 if specified) | actual prior contact proof same customer/shipment; provider/channel gate C-14; queue is not evidence; FR-NTF-002; PERM-13; C-14 |
| F05-API-013 `POST /admin/shipments/{id}/attempts` | A; I,V,G | `{attempt_number:enum(1,2),attempted_at:dt,result:enum(delivered,failed,refused),reason?:s500&#124;null,pre_notice_event_id?:id&#124;null,evidence_id:evidence}` | `Shipment` — 200 | chronological; attempt2 requires unsuccessful #1 and prior valid notice; delivered not cash; failure2 RTS; no third; FR-ORD-003; FR-NTF-002; PERM-15; DEP-008 |
| F05-API-014 `POST /admin/shipments/{id}/return-receipt` | A; I,V,G | `{arrived_at:dt,evidence_id:evidence,items:{pick_pack_line_id:id,received_qty:qty}[]}` | `AdminReturn` — 200 | RTS physical arrival only; create return intake rts quarantine, same sold lots; no auto refund; FR-RET-001; PERM-09; DEP-008 |
| F05-API-015 `GET /admin/cod-reviews` | A; L | `{customer_id?:id,status?:enum(open,review,closed),sort_by?:enum(id)}` | `L(CODReview)` — 200 | authorized projection and filters only; FR-COD-001; DEP-020 |
| F05-API-016 `GET /admin/cod-reviews/{id}` | A; - | `{}` | `CODReview` — 200 | resolve resource within scope; return ETag if versioned; FR-COD-001; DEP-020 |
| F05-API-017 `POST /admin/cod-reviews` | A; I | `{customer_id:id,incident_evidence_id:evidence,reason:s500}` | `CODReview` — 201 (existing 200 if specified) | manual documented incident, no automatic restriction; FR-COD-001; DEP-020 |
| F05-API-018 `POST /admin/cod-reviews/{id}/approve` | A; I,V,G | `DecisionInput` | `CODReview` — 200 | owner-only manual reversible decision per approved criteria DEP-020; no automated ban; FR-COD-001; DEP-020 |
| F05-API-019 `POST /admin/cod-reviews/{id}/reverse` | A; I,V,G | `DecisionInput` | `CODReview` — 200 | owner manual lift; preserve evidence/history; FR-COD-001; DEP-020 |

### F06 — Inventory & QC

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F06-API-001 `GET /admin/inventory/lots` | A; L | `{sku_id?:opaque-sku-public-id,blocked?:bool,expiry_before?:date,search?:s100,sort_by?:enum(id,expiry_date),sort_direction?:enum(asc,desc),page?:uint,per_page?:1..100}` | `L(Lot)` — 200 | opaque SKU public ID projection/filter; receiving-only PERM-08; no movement fields; FR-INV-001; D-F06-GRANT-01 |
| F06-API-002 `GET /admin/inventory/lots/{id}` | A; - | `{}` | `Lot` — 200 | safe lot/stock detail with opaque SKU public ID, active hold identities each carrying the number of lots the hold covers (`lot_count`, the same predicate the unblock removes by) and composite ETag `v{lots.version}-s{stock_balances.version}-lot-{lot_id}-inventory-v1`; PERM-08; FR-INV-001; D-F06-HOLD-01 |
| F06-API-003 `GET /admin/stock-movements` | A; L | `{sku_id?:id,lot_id?:id,from?:date,to?:date,sort_by?:enum(id,occurred_at)}` | `L(Movement)` — 200 | authorized projection and filters only; FR-INV-001/003; authorized inventory read |
| F06-API-004 `GET /admin/receipts` | A; L | `{purchase_order_id?:id,status?:enum(draft,received,qc_pending,completed,disputed),sort_by?:enum(id,received_at),sort_direction?:enum(asc,desc)}` | `L(Receipt)` — 200 | receipt list projection; PERM-08; pagination; no private evidence content; FR-INV-001 |
| F06-API-005 `GET /admin/receipts/{id}` | A; - | `{}` | `Canonical Receipt detail + version-bound qc_summary + detail-only qc_records` — 200 | canonical Receipt detail retains source_document_id and adds QC summary/records; PERM-08; version ETag; evidence ID grants no metadata/content access; FR-INV-001 |
| F06-API-006 `POST /admin/receipts` | A; I,V,G | `ReceiptInput` | `Canonical Receipt command projection + qc_summary` — 201 | committed PO; typed source document; cumulative allocation guard; new lot per receipt line; actual quantity quarantined; immutable arrival movement; no cost fields; parent PO ETag; idempotency/audit/atomicity; FR-INV-001; PERM-08; D-F06-LOCK-01 |
| F06-API-007 `POST /admin/receipts/{id}/qc` | A; I,V,G | `QCInput (reject/block reason required)` | `Canonical Receipt + version-bound qc_summary` — 200 | QC role PERM-09; same-role typed evidence grant when supplied; release also requires the designated owner, PERM-F06-OWNER-RELEASE and typed passing-inspection evidence, no active hold and applicable SKU shelf-life; cumulative ≤ received; reject and systemic block unchanged; FR-INV-001; D-F06-QC-XOR-01 |
| F06-API-008 `POST /admin/inventory/lots/{id}/block` | A; I,V | `BlockLotInput={source_qc_record_id:id,reason:s500,evidence_id?:id}` | `POLICY_NOT_APPROVED` — 409, fail-closed; no success path | Owner decision 2026-12-11 defers success pending a distinct protective source and eligibility policy. Preserve identifier and requirement; no effect or evidence consumption. F06-007 systemic consignment protection remains required; F06-API-009 lifts a hold under DR-F06-UNBLOCK-001; D-F06-HOLD-01 |
| F06-API-023 `GET /admin/receiving/purchase-orders/{id}` | A; - | `{}` | `ReceivingPO` — 200 | Committed nonfinancial PO lookup for Receiving only; exact PERM-F06-RECEIVING-PO-READ; variant ETag from existing PO version; no costs or commitment evidence access; FR-INV-001; D-F06-PO-READ-01 |
| F06-API-009 `POST /admin/inventory/lots/{id}/unblock` | A; I,V,G | `DecisionInput` | `Lot + hold_group{scope,lot_count}` — 200 | QC evidence and legal shelf-life eligibility; cannot release blocked/quarantine stock merely by unblocking; the hold is group-scoped, so removing it covers every lot of that consignment in one transaction and what it held returns to quarantine; a supplied evidence document must be a QC inspection record staged under F06-API-007's grant, so a role granted only F06-API-009 cannot attach one; response amended by DR-F06-UNBLOCK-001; FR-INV-002/005; PERM-09; DEP-012 |
| F06-API-010 `GET /admin/stock-counts` | A; L | `{status?:enum(open,review,closed),from?:date,to?:date,sort_by?:enum(id,started_at)}` | `L(Count)` — 200 | authorized projection and filters only; FR-INV-003; PERM-10/11 |
| F06-API-011 `GET /admin/stock-counts/{id}` | A; - | `{}` | `Count` — 200 | resolve resource within scope; return ETag if versioned; FR-INV-003; PERM-10/11 |
| F06-API-012 `POST /admin/stock-counts` | A; I | `CountInput` | `Count` — 201 (existing 200 if specified) | actual count with current balance versions, server snapshot, weekly SOP; no direct stock effect; FR-INV-003; PERM-10 |
| F06-API-013 `POST /admin/stock-counts/{id}/recount` | A; I,V | `{items:{line_id:id,recount_qty:int,balance_version:int}[],reason:s500}` | `Count` — 200 | nonnegative recount, current snapshot or reconcile intervening movements; preserve evidence; FR-INV-003; PERM-10/11 |
| F06-API-014 `POST /admin/stock-counts/{id}/submit` | A; I,V | `{}` | `Count` — 200 | review only; require recount of discrepancies; FR-INV-003; PERM-10 |
| F06-API-015 `POST /admin/stock-counts/{id}/close` | A; I,V | `DecisionInput` | `Count` — 200 | all discrepancies resolved/posted/rejected documented; no silent adjustment; FR-INV-003; PERM-10/11 |
| F06-API-016 `GET /admin/stock-adjustments` | A; L | `{status?:enum(pending,approved,rejected,posted,disputed),count_line_id?:id,sort_by?:enum(id)}` | `L(Adjustment)` — 200 | authorized projection and filters only; FR-INV-003; PERM-10/11 |
| F06-API-017 `GET /admin/stock-adjustments/{id}` | A; - | `{}` | `Adjustment` — 200 | resolve resource within scope; return ETag if versioned; FR-INV-003; PERM-10/11 |
| F06-API-018 `POST /admin/stock-adjustments` | A; I,V | `{count_line_id:id,reason:s500}` | `Adjustment` — 201 (existing 200 if specified) | derive signed delta from actual recount/current snapshot; not client arbitrary delta; count parent ETag; FR-INV-003; PERM-10 |
| F06-API-019 `POST /admin/stock-adjustments/{id}/approve` | A; I,V | `DecisionInput` | `Adjustment` — 200 | independent other named checker; exact delta and balance version; approve and post movement atomically if still valid; disputed stale count no post; FR-INV-003; PERM-11 |
| F06-API-020 `POST /admin/stock-adjustments/{id}/reject` | A; I,V | `DecisionInput` | `Adjustment` — 200 | independent checker; no post; FR-INV-003; PERM-11 |

### F07 — Purchasing & Distributors

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F07-API-001 `GET /admin/distributors` | A; L | `{status?:enum(pending,approved,disabled),search?:s100,sort_by?:enum(id,legal_name)}` | `L(Distributor)` — 200 | authorized projection and filters only; FR-PUR-001/002; PERM-05/06 |
| F07-API-002 `GET /admin/distributors/{id}` | A; - | `{}` | `Distributor` — 200 | resolve resource within scope; return ETag if versioned; FR-PUR-001/002; PERM-05/06 |
| F07-API-003 `POST /admin/distributors` | A; I | `{legal_name:s255,contact_details?:s255&#124;null,terms_document_id?:evidence&#124;null}` | `Distributor` — 201 (existing 200 if specified) | pending; no supplier account; FR-PUR-002; PERM-05 |
| F07-API-004 `PATCH /admin/distributors/{id}` | A; V | `{legal_name?:s255,contact_details?:s255&#124;null,terms_document_id?:evidence&#124;null}` | `Distributor` — 200 | edit allowed facts, preserve source evidence; FR-PUR-002; PERM-05 |
| F07-API-005 `POST /admin/distributors/{id}/review` | A; I,V,G | `{decision:enum(approved,disabled),reason:s500,evidence_id:evidence}` | `Distributor` — 200 | explicit approval grant and provenance; no new role/policy; FR-PUR-002; DEP-004 |
| F07-API-006 `GET /admin/distributor-quotes` | F; L | `{sku_id?:id,distributor_id?:id,from?:date,to?:date,sort_by?:enum(id,quote_date,unit_cost)}` | `L(Quote)` — 200 | authorized projection and filters only; FR-PUR-002; PERM-05 |
| F07-API-007 `GET /admin/distributor-quotes/{id}` | F; - | `{}` | `Quote` — 200 | resolve resource within scope; return ETag if versioned; FR-PUR-002; PERM-05 |
| F07-API-008 `POST /admin/distributor-quotes` | F; I | `{distributor_id:id,sku_id:id,unit_cost:cost,quote_date:date,valid_until?:date&#124;null,terms_document_id?:evidence&#124;null,quality_document_id?:evidence&#124;null,pack_basis:s180}` | `Quote` — 201 (existing 200 if specified) | source quote, same pack basis; append-only; no automatic selection; FR-PUR-002; PERM-05 |
| F07-API-009 `GET /admin/distributor-quotes/compare` | F; L | `{sku_id:id,sort_by?:enum(id,unit_cost,quote_date)}` | `L(Quote)` — 200 | show terms/quality, normalize pack basis only if known; no auto rank/selection; FR-PUR-002; PERM-05 |
| F07-API-010 `GET /admin/purchase-orders` | F; L | `{distributor_id?:id,status?:enum(draft,submitted,approved,committed,partially_received,received,cancelled),search?:s100,sort_by?:enum(id,created_at)}` | `L(PO)` — 200 | authorized projection and filters only; FR-PUR-001; PERM-06/07 |
| F07-API-011 `GET /admin/purchase-orders/{id}` | F; - | `{}` | `PO` — 200 | resolve resource within scope; return ETag if versioned; FR-PUR-001; PERM-06/07 |
| F07-API-012 `POST /admin/purchase-orders` | F; I | `POInput` | `PO` — 201 (existing 200 if specified) | draft only; evidence source, unique SKU per PO, no supplier obligation; FR-PUR-001; PERM-06 |
| F07-API-013 `PATCH /admin/purchase-orders/{id}` | F; V | `POInput` | `PO` — 200 | draft only; replace full items when provided; version/hash invalidates old approval; FR-PUR-001; PERM-06 |
| F07-API-014 `POST /admin/purchase-orders/{id}/submit` | F; I,V | `{}` | `PO` — 200 | draft→submitted; validated quotes/evidence and terms; exact approval content; FR-PUR-001; PERM-06 |
| F07-API-015 `POST /admin/purchase-orders/{id}/approve` | F; I,V,G | `DecisionInput` | `PO` — 200 | owner-only; AP-01; owner-authored approval requires explicit revocable PERM-F07-OWNER-AUTHORED-APPROVAL; approved before commitment; FR-PUR-001; PERM-07; DEP-014 remains outside the explicit owner exception |
| F07-API-016 `POST /admin/purchase-orders/{id}/reject` | F; I,V | `DecisionInput` | `PO` — 200 | owner rejection recorded; return to draft under new version; no commitment; FR-PUR-001; PERM-07 |
| F07-API-017 `POST /admin/purchase-orders/{id}/commit` | F; I,V | `{evidence_id:evidence,committed_at:dt}` | `PO` — 200 | exact owner approval still valid; actual off-platform commitment evidence; approval before timestamp; FR-PUR-001; PERM-06/07 |
| F07-API-018 `GET /admin/landed-costs` | F; L | `{receipt_line_id?:id,sort_by?:enum(id)}` | `L(LandedCost)` — 200 | authorized projection and filters only; FR-PUR-004; DEP-013 |
| F07-API-019 `POST /admin/landed-costs` | F; I,G | `{receipt_line_id:id,cost_type:s40,amount:signedCost,allocation_basis:s120,evidence_id:evidence,original_allocation_id?:id&#124;null}` | `LandedCost` — 201 (existing 200 if specified) | approved formula/evidence; corrections original-linked; cumulative cost source reconciliation; no duplicate; FR-PUR-004; DG-05; DEP-013 |

### F08 — Payments & Finance

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F08-API-001 `GET /admin/payments` | F; L | `{order_id?:id,status?:enum(initiated,pending,succeeded,failed,unknown),from?:date,to?:date,sort_by?:enum(id,initiated_at)}` | `L(AdminPayment)` — 200 | authorized projection and filters only; FR-PAY-001/002; PERM-16 |
| F08-API-002 `GET /admin/payments/{id}` | F; - | `{}` | `AdminPayment` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-001/002; PERM-16 |
| F08-API-003 `POST /admin/payments/{id}/verify` | F; I,V,G | `{}` | `AdminPayment` — 202 / 200 verified | verify provider authoritative query; durable 202 if pending; no user asserted success; FR-PAY-001/002; DEP-006 |
| F08-API-004 `GET /admin/cod-collections` | F; L | `{shipment_id?:id,status?:enum(pending,collected,disputed),sort_by?:enum(id,collected_at)}` | `L(CODCollection)` — 200 | authorized projection and filters only; FR-PAY-005/006; PERM-15/16 |
| F08-API-005 `GET /admin/cod-collections/{id}` | F; - | `{}` | `CODCollection` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-005/006; PERM-15/16 |
| F08-API-006 `POST /admin/cod-collections` | F; I,G | `{shipment_id:id,gross_collected:money,collected_at:dt,remittance_due_at?:dt&#124;null,evidence_id:evidence}` | `CODCollection` — 201 (existing 200 if specified); immutable, no version tag | verified actual collected, unique shipment, no company cash inference; contract due date; FR-PAY-005; PERM-15; DEP-007 |
| F08-API-007 `GET /admin/settlements` | F; L | `{provider_type?:enum(psp,courier),provider_code?:s60,status?:enum(open,verified,disputed),sort_by?:enum(id,due_at)}` | `L(Settlement)` — 200 | authorized projection and filters only; FR-PAY-005/006; PERM-16 |
| F08-API-008 `GET /admin/settlements/{id}` | F; - | `{}` | `Settlement` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-005/006; PERM-16 |
| F08-API-009 `POST /admin/settlements` | F; I,G | `SettlementInput` | `Settlement` — 201 (existing 200 if specified) | same provider/merchant scope; statement evidence; allocations capped under source locks; no actual receipt inferred; FR-PAY-005/006; PERM-16; DEP-007 |
| F08-API-010 `GET /admin/company-receipts` | F; L | `{from?:date,to?:date,search?:s100,sort_by?:enum(id,received_at)}` | `L(CompanyReceipt)` — 200 | authorized projection and filters only; FR-PAY-005/006; PERM-16 |
| F08-API-011 `GET /admin/company-receipts/{id}` | F; - | `{}` | `CompanyReceipt` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-005/006; PERM-16 |
| F08-API-012 `POST /admin/company-receipts` | F; I | `{reference:s120,received_at:dt,amount:money,receipt_method:s40,evidence_id:evidence}` | `CompanyReceipt` — 201 (existing 200 if specified) | actual bank/cash evidence, positive amount, unique reference; residual suspense, not revenue by default; FR-PAY-005/006; PERM-16 |
| F08-API-013 `GET /admin/company-receipts/{id}/allocations` | F; L | `{sort_by?:enum(id)}` | `L(Allocation)` — 200 | scope actual receipt; append-only corrections; FR-PAY-005/006; PERM-16 |
| F08-API-014 `POST /admin/company-receipts/{id}/allocations` | F; I | `{settlement_id:id,amount:money}` | `Allocation` — 201 (existing 200 if specified) | lock receipt and settlement, compatible scope, positive and ≤ unallocated/eligible due; suspense residual updated atomically; FR-PAY-005/006; PERM-16 |
| F08-API-015 `POST /admin/settlements/{id}/verify` | F; I,V | `DecisionInput` | `Settlement` — 200 | documented statement comparison, not company receipt or weekly approval; FR-PAY-005/006; PERM-16 |
| F08-API-016 `GET /admin/unapplied-receipts` | F; L | `{status?:enum(open,investigating,resolved),from?:date,to?:date,sort_by?:enum(id,received_at)}` | `L(Suspense)` — 200 | authorized projection and filters only; FR-PAY-002/005; PERM-16 |
| F08-API-017 `GET /admin/unapplied-receipts/{id}` | F; - | `{}` | `Suspense` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-002/005; PERM-16 |
| F08-API-018 `POST /admin/unapplied-receipts/{id}/investigate` | F; I,V | `DecisionInput` | `Suspense` — 200 | record evidence; no automatic order creation/refund; FR-PAY-002; PERM-16 |
| F08-API-019 `POST /admin/unapplied-receipts/{id}/resolve` | F; I,V,G | `{resolution:enum(allocated,refund_verified,other_approved),linked_action_id:id,reason:s500,evidence_id:evidence}` | `Suspense` — 200 | actual existing domain action and owner approval as needed; no generic money mutation, shared liability cap; FR-PAY-002/005; PERM-16/18 |
| F08-API-020 `GET /admin/reconciliations` | F; L | `{period_type?:enum(daily,weekly),status?:enum(draft,submitted,approved,reopened),from?:date,to?:date,sort_by?:enum(id,period_start)}` | `L(Reconciliation)` — 200 | authorized projection and filters only; FR-PAY-005/006; PERM-16/17 |
| F08-API-021 `GET /admin/reconciliations/{id}` | F; - | `{}` | `Reconciliation` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-005/006; PERM-16/17 |
| F08-API-022 `POST /admin/reconciliations` | F; I | `ReconciliationInput` | `Reconciliation` — 201 (existing 200 if specified) | server expected facts and variance; missing actual null; daily/weekly according approved calendar; revision; FR-PAY-005/006; PERM-16 |
| F08-API-023 `POST /admin/reconciliations/{id}/submit` | F; I,V | `{}` | `Reconciliation` — 200 | staff complete evidence/match lines; do not hide open variance; FR-PAY-005/006; PERM-16 |
| F08-API-024 `POST /admin/reconciliations/{id}/approve` | F; I,V | `DecisionInput` | `Reconciliation` — 200 | owner weekly approval exact revision; daily staff review recorded separately; no implicit writeoff; FR-PAY-006; PERM-17 |
| F08-API-025 `POST /admin/reconciliations/{id}/reopen` | F; I,V,G | `DecisionInput` | `Reconciliation` — 200 | authorized reopen, append new revision, preserve prior approval/evidence; FR-PAY-006; PERM-16/17 |
| F08-API-026 `GET /admin/finance-variances` | F; L | `{status?:enum(open,investigating,escalated,resolved,closed),from?:date,to?:date,sort_by?:enum(id,discovered_at)}` | `L(Variance)` — 200 | authorized projection and filters only; FR-PAY-006; PERM-16/18 |
| F08-API-027 `GET /admin/finance-variances/{id}` | F; - | `{}` | `Variance` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-006; PERM-16/18 |
| F08-API-028 `POST /admin/finance-variances/{id}/investigate` | F; I,V | `DecisionInput` | `Variance` — 200 | record investigation; escalation worker 2 business days if unresolved; FR-PAY-006; PERM-16 |
| F08-API-029 `POST /admin/finance-variances/{id}/resolve` | F; I,V | `{resolution_entry_id?:id&#124;null,evidence_id:evidence,reason:s500}` | `Variance` — 200 | evidence actual matching or linked approved correction; never unapproved loss; FR-PAY-006; PERM-16/18 |
| F08-API-030 `POST /admin/finance-variances/{id}/write-off` | F; I,V | `DecisionInput` | `Variance` — 200 | owner-only AP-06; prior investigation; exact amount/evidence; append financial entry once; FR-PAY-006; PERM-18 |
| F08-API-031 `GET /admin/finance-entries` | F; L | `{entry_type?:s40,source_type?:s40,from?:date,to?:date,sort_by?:enum(id,posted_at)}` | `L(FinanceEntry)` — 200 | authorized projection and filters only; FR-PAY-007; PERM-16/20 |
| F08-API-032 `GET /admin/finance-entries/{id}` | F; - | `{}` | `FinanceEntry` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-007; PERM-16/20 |
| F08-API-033 `GET /admin/finance-adjustments` | F; L | `{status?:enum(draft,submitted,approved,rejected,posted),sort_by?:enum(id)}` | `L(FinanceAdjustment)` — 200 | authorized projection and filters only; FR-PAY-007; PERM-18 |
| F08-API-034 `GET /admin/finance-adjustments/{id}` | F; - | `{}` | `FinanceAdjustment` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-007; PERM-18 |
| F08-API-035 `POST /admin/finance-adjustments` | F; I | `{original_entry_id:id,amount:money,direction:enum(increase,decrease),reason:s500,evidence_id:evidence}` | `FinanceAdjustment` — 201 (existing 200 if specified) | draft only; no posting; positive exact correction under source lock; FR-PAY-007; PERM-18; S02-R11 |
| F08-API-036 `POST /admin/finance-adjustments/{id}/submit` | F; I,V | `{}` | `FinanceAdjustment` — 200 | prepare exact content and evidence; FR-PAY-007; PERM-18 |
| F08-API-037 `POST /admin/finance-adjustments/{id}/approve` | F; I,V,G | `DecisionInput` | `FinanceAdjustment` — 200 | owner-only approval exact content, append original-linked entry atomically once; gated financial correction type; FR-PAY-007; PERM-18; DG-07 |
| F08-API-038 `POST /admin/finance-adjustments/{id}/reject` | F; I,V | `DecisionInput` | `FinanceAdjustment` — 200 | owner rejects, no effect; FR-PAY-007; PERM-18 |
| F08-API-039 `GET /admin/chargebacks` | F; L | `{payment_attempt_id?:id,from?:date,to?:date,sort_by?:enum(id,opened_at)}` | `L(Chargeback)` — 200 | authorized projection and filters only; FR-PAY-004; PERM-16/18 |
| F08-API-040 `GET /admin/chargebacks/{id}` | F; - | `{}` | `Chargeback` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-004; PERM-16/18 |
| F08-API-041 `POST /admin/chargebacks` | F; I,G | `{payment_attempt_id:id,provider_dispute_ref:s150,principal_amount:money,fee_amount?:money&#124;null,opened_at:dt,response_due_at?:dt&#124;null,evidence_id:evidence}` | `Chargeback` — 201 (existing 200 if specified) | verified original PSP dispute; distinct principal/fee and liability cap; do not mark refund automatically; FR-PAY-004; DEP-006 |
| F08-API-042 `POST /admin/chargebacks/{id}/events` | F; I,V,G | `{event:enum(evidence_submitted,provider_won,provider_lost),occurred_at:dt,evidence_id:evidence,reason?:s500&#124;null}` | `Chargeback` — 200 | actual PSP evidence, owner-approved loss/writeoff when required; no free status; FR-PAY-004; PERM-18; DEP-006 |
| F08-API-043 `POST /webhooks/payments/{provider}` | W; G | `provider raw bytes (adapter contract DEP-006)` | `provider-specific ACK` — provider ACK (after durable inbox) | verify signature/source/merchant/event; durable inbox and dedupe; normalize, verify amount/currency; no GenericResponse; FR-PAY-001/002; DEP-006 |
| F08-API-044 `POST /webhooks/carriers/{provider}` | W; G | `provider raw bytes (adapter contract DEP-008)` | `provider-specific ACK` — provider ACK (after durable inbox) | signature/source, same shipment and chronological evidence; no bypass attempt2 notice; manual path exists; FR-ORD-003; FR-NTF-002; DEP-008 |

### F09 — Returns & Refunds

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F09-API-001 `GET /returns` | C; L | `{order_id?:id,status?:enum(requested,eligibility_review,approved,rejected,arrived_quarantine,qc_pending,qc_disposition,closed),sort_by?:enum(id,created_at)}` | `L(Return)` — 200 | authorized projection and filters only; FR-RET-002; PERM-04 |
| F09-API-002 `GET /returns/{id}` | C; - | `{}` | `Return` — 200 | resolve resource within scope; return ETag if versioned; FR-RET-002; PERM-04 |
| F09-API-003 `POST /returns` | C; I | `ReturnInput` | `Return` — 201 (existing 200 if specified) | own delivered order; active+received quantity cap; legal matrix required for approval; request intake no entitlement; map line_key→shipped pick rows; FR-RET-002; PERM-04; DEP-010 |
| F09-API-004 `GET /admin/returns` | A; L | `{order_id?:id,intake_kind?:enum(customer_return,rts),status?:s40,sort_by?:enum(id,arrived_at)}` | `L(AdminReturn)` — 200 | authorized projection and filters only; FR-RET-001/002; PERM-04/09 |
| F09-API-005 `GET /admin/returns/{id}` | A; - | `{}` | `AdminReturn` — 200 | resolve resource within scope; return ETag if versioned; FR-RET-001/002; PERM-04/09 |
| F09-API-006 `POST /admin/returns/{id}/review` | A; I,V,G | `{decision:enum(approved,rejected),reason:s500,policy_id:id,evidence_id?:evidence&#124;null}` | `AdminReturn` — 200 | authorized reviewer, legal policy exact, cumulative qty checked; no automatic refund; FR-RET-002; PERM-04; DEP-010 |
| F09-API-007 `POST /admin/returns/{id}/receive` | A; I,V | `{arrived_at:dt,evidence_id:evidence,items:{line_id:id,received_qty:qty,manufacturer_lot?:s100&#124;null}[]}` | `AdminReturn` — 200 | physical arrival, verify actual sold lot, isolate mismatches, quarantine only; partial receipt guard; FR-RET-001; PERM-09 |
| F09-API-008 `POST /admin/returns/{id}/qc` | A; I,V,G | `QCInput` | `AdminReturn` — 200 | QC within 3 business days; inspection quantity capped; release only traceable accepted goods; reject/block isolated; FR-RET-001; PERM-09; DEP-010 |
| F09-API-009 `POST /admin/returns/{id}/close` | A; I,V,G | `DecisionInput` | `AdminReturn` — 200 | all physical disposition recorded and links to financial resolution if applicable; not refund completion; FR-RET-001/002; PERM-09; DEP-010 |
| F09-API-010 `GET /admin/return-policies` | A; L | `{status?:enum(draft,active,retired),category_id?:id,sort_by?:enum(id)}` | `L(ReturnPolicy)` — 200 | authorized projection and filters only; FR-RET-002; DEP-010 |
| F09-API-011 `GET /admin/return-policies/{id}` | A; - | `{}` | `ReturnPolicy` — 200 | resolve resource within scope; return ETag if versioned; FR-RET-002; DEP-010 |
| F09-API-012 `POST /admin/return-policies` | A; I | `{buyer_class?:s80&#124;null,category_id?:id&#124;null,package_condition?:s60&#124;null,reason_code?:s60&#124;null,window_days?:int&#124;null,legal_evidence_id?:evidence&#124;null,effective_from?:date&#124;null,effective_to?:date&#124;null}` | `ReturnPolicy` — 201 (existing 200 if specified) | draft only; never assume universal duration; FR-RET-002; DEP-010 |
| F09-API-013 `POST /admin/return-policies/{id}/activate` | A; I,V,G | `DecisionInput` | `ReturnPolicy` — 200 | only approved legal matrix and explicit grant; prevent ambiguous overlap; FR-RET-002; DEP-010 |
| F09-API-014 `POST /admin/return-policies/{id}/retire` | A; I,V,G | `DecisionInput` | `ReturnPolicy` — 200 | retain version referenced by past cases; FR-RET-002; DEP-010 |
| F09-API-015 `GET /admin/refunds` | F; L | `{order_id?:id,return_case_id?:id,status?:s40,sort_by?:enum(id,created_at)}` | `L(Refund)` — 200 | authorized projection and filters only; FR-PAY-003; PERM-18 |
| F09-API-016 `GET /admin/refunds/{id}` | F; - | `{}` | `Refund` — 200 | resolve resource within scope; return ETag if versioned; FR-PAY-003; PERM-18 |
| F09-API-017 `POST /admin/refunds` | F; I | `RefundInput` | `Refund` — 201 (existing 200 if specified) | draft only; exactly one source and verified principal; support can request via case but no finance access without MFA; no auto refund; FR-PAY-003; PERM-18 |
| F09-API-018 `POST /admin/refunds/{id}/approve` | F; I,V,G | `DecisionInput` | `Refund` — 200 | owner-only exact version/hash, source and cap under lock, route evidence; AP-05; FR-PAY-003; PERM-18; DEP-011 |
| F09-API-019 `POST /admin/refunds/{id}/reject` | F; I,V | `DecisionInput` | `Refund` — 200 | owner rejection pre-submission only; release liability only if no external execution; FR-PAY-003; PERM-18 |
| F09-API-020 `POST /admin/refunds/{id}/execute` | F; I,V,G | `{}` | `Refund` — 202 / 200 verified | valid owner approval; durable attempt before external call, 202; no new attempt while unknown; original source cap shared; FR-PAY-003; PERM-18; DEP-006/011 |
| F09-API-021 `POST /admin/refunds/{id}/verify` | F; I,V,G | `{evidence_id?:evidence&#124;null}` | `Refund` — 200 | PSP authoritative query or actual verified bank/COD payout evidence; never operator checkbox; confirmed_completed only proof; FR-PAY-003; PERM-18; DEP-006/011 |
| F09-API-022 `GET /admin/distributor-claims` | F; L | `{distributor_id?:id,purchase_order_id?:id,status?:s30,sort_by?:enum(id,submitted_at)}` | `L(Claim)` — 200 | authorized projection and filters only; FR-PUR-003; FR-RET-003; AP-09 |
| F09-API-023 `GET /admin/distributor-claims/{id}` | F; - | `{}` | `Claim` — 200 | resolve resource within scope; return ETag if versioned; FR-PUR-003; FR-RET-003; AP-09 |
| F09-API-024 `POST /admin/distributor-claims` | F; I | `{distributor_id:id,purchase_order_id:id,return_case_id?:id&#124;null,evidence_id:evidence,items:{receipt_line_id:id,quantity:qty,requested_credit?:money&#124;null}[]}` | `Claim` — 201 (existing 200 if specified) | draft linked source receipt; separate from customer refund; quantity and liability guarded; FR-PUR-003; FR-RET-003; AP-09 |
| F09-API-025 `POST /admin/distributor-claims/{id}/events` | F; I,V,G | `{event:enum(submit,acknowledge,dispute,record_return,close),evidence_id:evidence,occurred_at:dt,reason?:s500&#124;null,items?:{claim_line_id:id,returned_qty:qty}[]}` | `Claim` — 200 | valid transition, actual evidence; supplier return stock movement if authorized, no inferred credit; FR-PUR-003; FR-RET-003; DEP-031 |
| F09-API-026 `GET /admin/credit-notes` | F; L | `{claim_id?:id,sort_by?:enum(id,issued_at)}` | `L(Credit)` — 200 | authorized projection and filters only; FR-PUR-003; AP-09 |
| F09-API-027 `GET /admin/credit-notes/{id}` | F; - | `{}` | `Credit` — 200 | resolve resource within scope; return ETag if versioned; FR-PUR-003; AP-09 |
| F09-API-028 `POST /admin/credit-notes` | F; I | `{claim_id:id,reference:s100,amount:money,issued_at:date,evidence_id:evidence}` | `Credit` — 201 (existing 200 if specified) | record claim-specific external document, no verified credit until review; FR-PUR-003; AP-09 |
| F09-API-029 `POST /admin/credit-notes/{id}/verify` | F; I,V,G | `DecisionInput` | `Credit` — 200 | authorized finance/owner as required; evidence and cumulative source cap; post once; no customer refund effect; FR-PUR-003; AP-09; DEP-031 |

### F10 — Pricing & Promotions

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F10-API-001 `GET /admin/prices` | F; L | `{sku_id?:id,status?:enum(draft,submitted,approved,activated,rejected),sort_by?:enum(id,effective_at)}` | `L(Price)` — 200 | authorized projection and filters only; FR-PRC-001/002; PERM-12 |
| F10-API-002 `GET /admin/prices/{id}` | F; - | `{}` | `Price` — 200 | resolve resource within scope; return ETag if versioned; FR-PRC-001/002; PERM-12 |
| F10-API-003 `POST /admin/prices` | F; I | `{sku_id:id,new_price:money,effective_at?:dt&#124;null,reason:s500}` | `Price` — 201 (existing 200 if specified) | draft; server old price, actual cost proof, no price update directly; reason stored audit; FR-PRC-001; PERM-12 |
| F10-API-004 `POST /admin/prices/{id}/submit` | F; I,V,G | `{}` | `Price` — 200 | validate cost snapshot and price proposal; no guessed cost; FR-PRC-001; DG-05; PERM-12 |
| F10-API-005 `POST /admin/prices/{id}/approve` | F; I,V,G | `DecisionInput` | `Price` — 200 | owner exact amount/content, below-cost blocked unless approved numeric loss budget+specific signoff; no historical order rewrite; FR-PRC-001/002; PERM-12; DG-05 |
| F10-API-006 `POST /admin/prices/{id}/reject` | F; I,V | `DecisionInput` | `Price` — 200 | owner reject, no activation; FR-PRC-001; PERM-12 |
| F10-API-007 `POST /admin/prices/{id}/activate` | F; I,V,G | `{}` | `Price` — 200 | exact approved proposal, effective time reached, lock SKU/recheck cost; scheduled worker can apply same command once; FR-PRC-001/002; PERM-12; DG-05 |
| F10-API-008 `GET /admin/bundles` | F; L | `{status?:enum(draft,submitted,approved,active,retired),search?:s100,sort_by?:enum(id)}` | `L(Bundle)` — 200 | authorized projection and filters only; FR-PRC-003; DG-04 |
| F10-API-009 `GET /admin/bundles/{id}` | F; - | `{}` | `Bundle` — 200 | resolve resource within scope; return ETag if versioned; FR-PRC-003; DG-04 |
| F10-API-010 `POST /admin/bundles` | F; I | `{code:s60,name_ar:s180,name_en:s180,items:{sku_id:id,quantity:qty}[]}` | `Bundle` — 201 (existing 200 if specified) | draft metadata only; no live pricing/targets/rule engine; FR-PRC-003; DG-04 |
| F10-API-011 `PATCH /admin/bundles/{id}` | F; V | `{code:s60,name_ar:s180,name_en:s180,items:{sku_id:id,quantity:qty}[]}` | `Bundle` — 200 | draft PATCH; no live price/discount; replace provided composition only; FR-PRC-003; DG-04 |
| F10-API-012 `POST /admin/bundles/{id}/submit` | F; I,V,G | `DecisionInput` | `Bundle` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-003; PERM-12; DG-04 |
| F10-API-013 `POST /admin/bundles/{id}/approve` | F; I,V,G | `DecisionInput` | `Bundle` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-003; PERM-12; DG-04 |
| F10-API-014 `POST /admin/bundles/{id}/activate` | F; I,V,G | `DecisionInput` | `Bundle` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-003; PERM-12; DG-04 |
| F10-API-015 `POST /admin/bundles/{id}/retire` | F; I,V,G | `DecisionInput` | `Bundle` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-003; PERM-12; DG-04 |
| F10-API-016 `GET /admin/campaigns` | F; L | `{status?:enum(draft,submitted,approved,active,retired),search?:s100,sort_by?:enum(id)}` | `L(Campaign)` — 200 | authorized projection and filters only; FR-PRC-004; DG-04 |
| F10-API-017 `GET /admin/campaigns/{id}` | F; - | `{}` | `Campaign` — 200 | resolve resource within scope; return ETag if versioned; FR-PRC-004; DG-04 |
| F10-API-018 `POST /admin/campaigns` | F; I | `{code:s60,name_ar:s180,name_en:s180,starts_at?:dt&#124;null,ends_at?:dt&#124;null}` | `Campaign` — 201 (existing 200 if specified) | draft metadata only; no live pricing/targets/rule engine; FR-PRC-004; DG-04 |
| F10-API-019 `PATCH /admin/campaigns/{id}` | F; V | `{code:s60,name_ar:s180,name_en:s180,starts_at?:dt&#124;null,ends_at?:dt&#124;null}` | `Campaign` — 200 | draft PATCH; no live price/discount; replace provided composition only; FR-PRC-004; DG-04 |
| F10-API-020 `POST /admin/campaigns/{id}/submit` | F; I,V,G | `DecisionInput` | `Campaign` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-004; PERM-12; DG-04 |
| F10-API-021 `POST /admin/campaigns/{id}/approve` | F; I,V,G | `DecisionInput` | `Campaign` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-004; PERM-12; DG-04 |
| F10-API-022 `POST /admin/campaigns/{id}/activate` | F; I,V,G | `DecisionInput` | `Campaign` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-004; PERM-12; DG-04 |
| F10-API-023 `POST /admin/campaigns/{id}/retire` | F; I,V,G | `DecisionInput` | `Campaign` — 200 | reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval; no fabricated schema or discount; FR-PRC-004; PERM-12; DG-04 |

### F11 — Reporting

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F11-API-001 `GET /admin/reports/pilot` | F; G | `{from:date,to:date}` | `PilotReport` — 200 | DG-05 measurement rules; 20–40 SKU,10–20 buyers,20–30 delivered paid,6 weeks, positive contribution target; no customer personal analytics; FR-ANL-001/002; PERM-19 |
| F11-API-002 `GET /admin/reports/contribution` | F; G | `{from:date,to:date}` | `PilotReport` — 200 | fixed separate, missing cost null and incomplete; verified payment and delivery facts; FR-ANL-002; DG-05; PERM-19 |
| F11-API-003 `GET /admin/reports/delivery` | F; L,G | `{from:date,to:date,region_code?:s80,sort_by?:enum(region_code)}` | `L(DeliveryReportRow)` — 200 | approved period and definition, actual costs or null, no inference; FR-ANL-003; PERM-19; DG-05 |
| F11-API-004 `GET /admin/reports/margins` | F; L,G | `{from:date,to:date,sku_id?:id,category_id?:id,sort_by?:enum(sku_id)}` | `L(MarginRow)` — 200 | lot costs, no fabricated values, approved formulas DG-05; FR-ANL-004; PERM-19 |
| F11-API-005 `GET /admin/shipment-costs` | F; L | `{shipment_id?:id,cost_type?:s40,sort_by?:enum(id)}` | `L(ShipmentCost)` — 200 | authorized projection and filters only; FR-ANL-003; DG-05 |
| F11-API-006 `POST /admin/shipment-costs` | F; I | `{shipment_id:id,delivery_attempt_id?:id&#124;null,cost_type:s40,amount:money&#124;null,evidence_id?:evidence&#124;null}` | `ShipmentCost` — 201 (existing 200 if specified); immutable, no version tag | actual evidence required if amount known; unknown null; source operation key, no double counting; FR-ANL-003; DG-05 |
| F11-API-007 `GET /admin/operating-expenses` | F; L | `{from?:date,to?:date,classification?:enum(fixed,variable,unclassified),sort_by?:enum(id,incurred_on)}` | `L(Expense)` — 200 | authorized projection and filters only; FR-ANL-002; DG-05 |
| F11-API-008 `POST /admin/operating-expenses` | F; I,G | `{expense_type:s40,classification:enum(fixed,variable,unclassified),order_id?:id&#124;null,amount:money,incurred_on:date,evidence_id:evidence}` | `Expense` — 201 (existing 200 if specified); immutable, no version tag | positive actual evidence; no duplicate shipment/landed cost; classification per approved definitions; FR-ANL-002; DG-05 |

### F12 — Customer Service

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F12-API-001 `GET /support-cases` | C; L | `{order_id?:id,state?:CaseState,sort_by?:enum(id,submitted_at)}` | `L(Case)` — 200 | authorized projection and filters only; FR-WEB-SS06; FR-MOB-SS03 |
| F12-API-002 `GET /support-cases/{id}` | C; - | `{}` | `Case` — 200 | resolve resource within scope; return ETag if versioned; FR-WEB-SS06; FR-MOB-SS03 |
| F12-API-003 `POST /support-cases` | C; I | `{order_id:id,case_type:enum(complaint,cancellation,return),description:text}` | `Case` — 201 (existing 200 if specified) | own order; open reference/date; no automatic refund/cancellation; use F04/F09 execution; FR-WEB-SS06; FR-MOB-SS03 |
| F12-API-004 `GET /support-cases/{id}/events` | C; L | `{sort_by?:enum(id,occurred_at)}` | `L(CaseEvent)` — 200 | only public customer-visible messages, no private actor or note; FR-WEB-SS06; FR-MOB-SS03 |
| F12-API-005 `GET /admin/support-cases` | A; L | `{order_id?:id,state?:CaseState,assigned_admin_id?:id,search?:s100,sort_by?:enum(id,submitted_at)}` | `L(AdminCase)` — 200 | authorized projection and filters only; FR-WEB-SS06; FR-MOB-SS03; CS-01 |
| F12-API-006 `GET /admin/support-cases/{id}` | A; - | `{}` | `AdminCase` — 200 | resolve resource within scope; return ETag if versioned; FR-WEB-SS06; FR-MOB-SS03; CS-01 |
| F12-API-007 `POST /admin/support-cases` | A; I | `{order_id:id,case_type:enum(complaint,cancellation,return),description:text}` | `AdminCase` — 201 (existing 200 if specified) | authorized support intake on buyer behalf, derive customer from order; no side effects; FR-WEB-SS06; FR-MOB-SS03 |
| F12-API-008 `GET /admin/support-cases/{id}/events` | A; L | `{sort_by?:enum(id,occurred_at)}` | `L(AdminCaseEvent)` — 200 | separate explicit staff event grant; restricted notes; FR-WEB-SS06; FR-MOB-SS03; CS-01 |
| F12-API-009 `POST /admin/support-cases/{id}/events` | A; I,V,G | `{event:enum(assign,review,await_customer,await_internal,contact,resolve,close,review_requested),assigned_admin_id?:id&#124;null,customer_message?:text&#124;null,internal_note?:text&#124;null,reason:s500,linked_action_type?:enum(order_cancellation,return_case,refund)&#124;null,linked_action_id?:id&#124;null,evidence_id?:evidence&#124;null}` | `AdminCase` — 200 | CS-01 gate for assignment/closure/reopen/escalation; append events; linked action verified same order, no finance/stock operation; FR-WEB-SS06; FR-MOB-SS03; CS-01 |

### F13 — Notifications & Operations

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F13-API-001 `POST /mobile/push-subscriptions` | C; I,G | `{token:s4096,permission_state:enum(granted)}` | `Subscription` — 201 (existing 200 if specified) | optional consent, secure token encrypted/fingerprint; rebind only verified device/owner, provider gate; FR-NTF-001; DEP-026 |
| F13-API-002 `DELETE /mobile/push-subscriptions/{id}` | C; I | `{}` | `Subscription` — 200 | own subscription revoke; no notification requirement; never leak token; FR-NTF-001; DEP-026 |
| F13-API-003 `GET /admin/notifications` | A; L | `{event_type?:s40,status?:enum(pending,processing,sent,failed,unknown),sort_by?:enum(id,sent_at)}` | `L(Notification)` — 200 | authorized projection and filters only; FR-NTF-001/002/003; explicit operational grant |
| F13-API-004 `GET /admin/alerts` | A; L | `{sku_id?:id,alert_type?:s30,status?:enum(open,acknowledged,closed),sort_by?:enum(id,triggered_at)}` | `L(Alert)` — 200 | authorized projection and filters only; FR-INV-004/005; DEP-027/030 |
| F13-API-005 `GET /admin/alerts/{id}` | A; - | `{}` | `Alert` — 200 | resolve resource within scope; return ETag if versioned; FR-INV-004/005; DEP-027/030 |
| F13-API-006 `POST /admin/alerts/{id}/acknowledge` | A; I,V | `{}` | `Alert` — 200 | record actor/time only; no automatic PO/disposal or price changes; FR-INV-004/005 |
| F13-API-007 `POST /admin/alerts/{id}/close` | A; I,V,G | `DecisionInput` | `Alert` — 200 | verified condition resolved or approved manual dismissal with evidence; no inventory effects; FR-INV-004/005; DEP-027/030 |
| F13-API-008 `GET /admin/operating-hours` | A; L | `{channel?:s40,sort_by?:enum(id,weekday)}` | `L(Hours)` — 200 | authorized projection and filters only; FR-ORD-005 |
| F13-API-009 `GET /admin/operating-hours/{id}` | A; - | `{}` | `Hours` — 200 | resolve resource within scope; return ETag if versioned; FR-ORD-005 |
| F13-API-010 `POST /admin/operating-hours` | A; I | `{channel:s40,weekday:int,opens_at?:time&#124;null,closes_at?:time&#124;null,effective_from:date,effective_to?:date&#124;null,is_closed:bool}` | `Hours` — 201 (existing 200 if specified) | weekday 1..7; check window/effective overlaps; publish hours only; does not block 24/7 checkout; FR-ORD-005 |
| F13-API-011 `PATCH /admin/operating-hours/{id}` | A; V | `{channel?:s40,weekday?:int,opens_at?:time&#124;null,closes_at?:time&#124;null,effective_from?:date,effective_to?:date&#124;null,is_closed?:bool}` | `Hours` — 200 | versioned schedule, no contradictory overlap; no checkout block; FR-ORD-005 |

### F14 — Security & Audit

| Operation ID / method / path | Principal / control | Request | Response / success HTTP | Guard / failure and source |
|---|---|---|---|---|
| F14-API-001 `POST /admin/auth/login` | P; G | `{username:s120,password:s128}` | `AdminSession` — 200 | named admin cookie guard only; regenerate; MFA finance not yet unlocked; no user enumeration; FR-AUD-001/004; PERM-21; DEP-018 |
| F14-API-002 `POST /admin/auth/logout` | A; - | `{}` | `{revoked:bool}` — 200 | revoke current admin session and MFA proof; FR-AUD-001 |
| F14-API-003 `GET /admin/me` | A; - | `{}` | `AdminSession` — 200 | current named admin only; effective grant checks server-side; no secrets; FR-AUD-001/004 |
| F14-API-004 `POST /admin/auth/mfa/challenges` | A; G | `{}` | `MfaChallenge` — 200 | reserved until DEP-018; no finance until session verified; FR-AUD-001; DEP-018 |
| F14-API-005 `POST /admin/auth/mfa/challenges/{id}/verify` | A; G | `{proof:s4096}` | `MfaProof` — 200 | single-use challenge bound to actor+session, attempt cap, actual factor; gated format; FR-AUD-001; DEP-018 |
| F14-API-006 `POST /admin/auth/mfa/enrollment` | A; G | `{proof:s4096}` | `MfaProof` — 200 | reserved only; exact secret enrollment/recovery contract pending DEP-018, no generic fallback; FR-AUD-001; DEP-018 |
| F14-API-007 `GET /admin/users` | A; L | `{status?:enum(active,disabled),search?:s100,sort_by?:enum(id,username)}` | `L(AdminUser)` — 200 | authorized projection and filters only; FR-AUD-004; PERM-21 |
| F14-API-008 `GET /admin/users/{id}` | A; - | `{}` | `AdminUser` — 200 | resolve resource within scope; return ETag if versioned; FR-AUD-004; PERM-21 |
| F14-API-009 `POST /admin/users` | A; I,G | `{username:s120,display_name:s150,password:s128}` | `AdminUser` — 201 (existing 200 if specified) | owner-controlled named user, no shared account, no default grants; secure initial credential workflow gated; FR-AUD-004; PERM-21; DEP-018 |
| F14-API-010 `PATCH /admin/users/{id}` | A; V | `{display_name?:s150}` | `AdminUser` — 200 | owner-controlled; no direct role/status/password change; FR-AUD-004; PERM-21 |
| F14-API-011 `POST /admin/users/{id}/disable` | A; I,V | `DecisionInput` | `AdminUser` — 200 | owner-only, invalidate auth_version/sessions/tokens immediately; prevent lockout of last authorized owner; FR-AUD-004; PERM-21 |
| F14-API-012 `GET /admin/roles` | A; L | `{sort_by?:enum(id,code)}` | `L(Role)` — 200 | authorized projection and filters only; FR-AUD-004; PERM-21 |
| F14-API-013 `PUT /admin/users/{id}/roles` | A; I,V,G | `{role_ids:id[]0,reason:s500}` | `AdminUser` — 200 | owner controlled approved role mapping; append grant/revoke, prevent last owner lockout, invalidate access immediately; no self privilege escalation; FR-AUD-004; PERM-21; DEP-018 |
| F14-API-014 `GET /admin/audit-events` | A; L | `{event_type?:s80,actor_admin_id?:id,subject_type?:s40,subject_id?:id,from?:date,to?:date,sort_by?:enum(id,occurred_at)}` | `L(Audit)` — 200 | authorized projection and filters only; FR-AUD-002; PERM-20 (finance event requires F) |
| F14-API-015 `GET /admin/audit-events/{id}` | A; - | `{}` | `Audit` — 200 | resolve resource within scope; return ETag if versioned; FR-AUD-002; PERM-20 (finance event requires F) |
| F14-API-016 `GET /admin/approvals` | A; L | `{subject_type?:s40,subject_id?:id,decision?:enum(approved,rejected),sort_by?:enum(id,decided_at)}` | `L(Approval)` — 200 | authorized projection and filters only; FR-AUD-004; scoped domain grant; finance subject F |
| F14-API-017 `GET /admin/approvals/{id}` | A; - | `{}` | `Approval` — 200 | resolve resource within scope; return ETag if versioned; FR-AUD-004; scoped domain grant; finance subject F |
| F14-API-018 `GET /admin/security-reviews` | A; L | `{from?:date,to?:date,status?:enum(open,completed,escalated),sort_by?:enum(id,review_date)}` | `L(SecurityReview)` — 200 | authorized projection and filters only; FR-AUD-002; PERM-20; DEP-038 |
| F14-API-019 `GET /admin/security-reviews/{id}` | A; - | `{}` | `SecurityReview` — 200 | resolve resource within scope; return ETag if versioned; FR-AUD-002; PERM-20; DEP-038 |
| F14-API-020 `POST /admin/security-reviews` | A; I | `{review_date:date,notes?:text&#124;null,suspicious_event_id?:id&#124;null}` | `SecurityReview` — 201 (existing 200 if specified) | daily review named reviewer; immediate escalation on suspicious event; no silent suppression; FR-AUD-002; PERM-20; DEP-038 |
| F14-API-021 `POST /admin/security-reviews/{id}/complete` | A; I,V | `{notes?:text&#124;null}` | `SecurityReview` — 200 | actual review completion, unresolved suspicious event escalated; audit; FR-AUD-002; PERM-20; DEP-038 |
| F14-API-022 `POST /admin/documents` | A; I | `multipart {file:binary,document_type:s60,source_label?:s180&#124;null}` | `Evidence` — 201 (existing 200 if specified) | explicit domain evidence upload grant; allowlisted types; private storage and scan/quarantine; financial evidence requires F; FR-AUD-002; DEP-017 |
| F14-API-023 `GET /admin/documents/{id}` | A; - | `{}` | `Evidence` — 200 | domain-specific scope; not arbitrary document ID; finance F; FR-AUD-002; DEP-017 |
| F14-API-024 `GET /admin/documents/{id}/download` | A; - | `{}` | `binary` — 200 | authorize source and finance MFA where needed on every download; Content-Disposition attachment; no public URL; audit; FR-AUD-002; DEP-017 |

## 6. Webhooks, adapters and recovery
- Adapter verifies signature on exact raw bytes BEFORE JSON parse/normalization (per selected provider specification), timestamp/replay window if supported, endpoint merchant allowlist, TLS, secret rotation; IP allowlist only defense in depth. No secret in app. Verified event unique `(provider_kind, provider_code, merchant_scope,event_id)`, safe hash and replayable minimal normalized payload (event ID, provider/merchant scope, resource ref, operation ref, amount/currency if finance, event type, occurred_at, safe shipment/evidence ref if carrier), no PAN/CVV/raw secret. Invalid signature 401/403 per adapter, redacted audit only, no verified inbox insertion. Same ID/different hash quarantine conflict; duplicate same hash ACK once persisted, no second posting. Provider ACK codes/retries explicitly contract-gated; no generic customer envelope.
- Processing state received→processing→processed/failed/conflict, transactional effect+processed flag, worker claim/lease S03; scheduler recovers stranded processing/pending/unknown after crash. Events out of order query authoritative PSP; verified success not overwritten by late failed; mismatched amount/merchant/currency/ref → exception and suspense for actual verified money. Carrier events require chronological actual attempts and same-shipment notice evidence; cannot bypass manual legal rules. No vendor status exposed directly. Browser redirect just navigation; polling authorized order payment endpoint.
- Durable job paths: initiate payment attempt, verify payment/expiry, process verified webhook, execute/verify refund, send optional notification, inventory alert/expiry scan, variance escalation and overdue check, scheduled price activation. Queue after commit; scheduler recovers durable records, no generic outbox platform. Provider retry policy based on documented idempotency and status inquiry; no blind retry after unknown. External timeout after acceptance does not imply 503/failure of local order. No provider selected: DEP-006/007/008/011/023/026/C-14 integration acceptance must include sandbox fixtures for success/fail/unknown, duplicate and out-of-order, lost ACK, crash before/after commit, invalid signature, wrong merchant, amount mismatch, timeout, retry, manual fallback evidence. Distributor interactions off-platform only.
- For provider payments before release at 15m: query outside lock, lock order/source/SKU/lot, re-read status and hold; if definitive unpaid release, if verified success within valid hold confirm, if late verified success suspense, if unknown/pending protected exception. No new charge based solely on network error. Payout alternate route security/recipient/evidence DEP-011. Financial receipts/reconciliation are facts, not provider transport status. No automatic refund when order exception.

## 7. Security, uploads, consumer contract, observability
- Explicit resource policies at controller boundary AND domain guard. Authorization principal types separated (`customer`, `admin`, `provider`, `system`). Deny by default; object ownership and parent-child scope checked even when identifier opaque. Never accept actor ID, owner flag, computed total, role, state or evidence ownership as client authority. For staff mutation check explicit operation capability, exact source PERM, MFA if financial, independent maker/checker, version/content; finance read applies to rows, exports, reporting, logs and evidence. All customer DTOs exclude cost/margin/private notes/provider metadata/other identities. Staff DTOs separate, finance fields F only; ops read projections must not leak finance-sensitive internal fields; public SKU price is lawful customer price, never cost. Support case description visible to owner only, private note only granted staff; no financial rights via support.
- TLS, CSRF as §1, secure cookies, exact origins, no wildcard CORS, no tokens in URLs/logs. Auth routes throttled with generic errors, session rotate and revoke; account disabled/credential missing deny; MFA challenge single-use, limited attempts, tied session/actor, short lifetime selected by security review, no bypass via staff role or bearer. Recovery proof/identity/retention/credential TTL gates DEP-017/018/022. Payment hosted PSP candidate only; no card number/CVV handled or stored in app; actual PCI scope verified with PSP at integration, no claim of certification.
- Upload: private Local Storage non-webroot for evidence; allowlisted PDF/JPEG/PNG initial candidate, 10 MiB technical max per file, image 5 MiB; MIME and magic bytes, file extension not trust, reject SVG/scripts/executables/archives, random storage key, hash and provenance, safe original display name, scan/quarantine before use (scanner mechanism S03/DEP-017; fail closed if not verified); public product images re-encoded with metadata stripped, separate storage, no evidence public. `Content-Disposition: attachment`, nosniff, no path traversal, authorization every request, range/download limits, no persistent signed public URL for private files. Evidence lifecycle retention/privacy policy OPEN; no hard-delete ledger proof. No customer document upload feature added until actual proof workflow DG-06 requires it.
- React+Flutter same customer JSON contract and code mapping; React separate customer/admin sessions, query caches isolated by principal, clear on logout/revocation; no use of localStorage for web auth tokens. Flutter architecture not changed; use existing network wrapper and state management. Handoff §3.3 reports status/message/data + pagination at top-level, must test actual consumer. Fixtures: success object, L array, empty data=[], null cart/payment, failure data=null+errors map, 401/403/404/409/412/422/429/503, decimal string, string ID > JS safe numeric, UTC date, Unicode AR/EN, unknown enum forward-safe. No fabricated fallback price/state; unknown enum render safe unavailable/refresh. Re-fetch after mutation; allowed_actions derived server-side, UI not authorization. Stale quote requires review and new assent, retry same idempotency key only for identical request. No double button as sole dedup guard. No state package changes, no rearchitecture. Consumer testing NOT RUN, exact parser and `.agents.rar` HOLD until available; API compatibility signoff before affected build.
- Use structured logging request ID, endpoint operation ID, HTTP, stable code, latency, queue age, provider event scope, retries, duplicate/conflict counts, stock/finance exception counts; no raw body or PII. Daily sensitive-log review and immediate owner escalation per approved rules; operational dashboards existing internal scope only, no customer analytics. No invented performance/DR SLA. Performance: limit lists, indexes from S01, avoid N+1 Eloquent eager loading bounded projection, query plan and concurrency fixture with real MySQL; exact thresholds S05. No unbounded exports. S05 backup/restore verify ledger balances, idempotency, approval evidence, source hashes, sessions/secrets rotation; Q21 not closed.

## 8. Source permission and approval controls (binding business source; no grant inferred)

- Permission ID: PERM-01; Action: Browse published eligible catalog; Anonymous: YES; Buyer: YES; Owner: YES; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-21/GAP-23

- Permission ID: PERM-02; Action: Checkout payment/COD order; Anonymous: NO; Buyer: YES, per-SKU; Owner: NO; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-06/GAP-07/GAP-21

- Permission ID: PERM-03; Action: Cancel own confirmed order <=30m; Anonymous: NO; Buyer: YES; Owner: NO; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-12

- Permission ID: PERM-04; Action: Submit return/RMA request; Anonymous: NO; Buyer: YES; Owner: VIEW; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: YES; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-13

- Permission ID: PERM-05; Action: Prepare distributor quote comparison; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: YES; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: VIEW; Security reviewer: NO; External partner: NO; Source: GAP-36

- Permission ID: PERM-06; Action: Draft PO and evidence; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: YES; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-15

- Permission ID: PERM-07; Action: Approve PO before commitment; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-15

- Permission ID: PERM-08; Action: Record partial GRN / batch; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: YES; Stock checker: NO; QC: YES; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-15

- Permission ID: PERM-09; Action: Approve QC release/return inspection; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: RECORD; Stock checker: NO; QC: YES; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-13/GAP-15

- Permission ID: PERM-10; Action: Request stock adjustment; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: YES; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-14

- Permission ID: PERM-11; Action: Second-person approve stock correction; Anonymous: NO; Buyer: NO; Owner: NO if maker; Purchasing: NO; Inventory: NO if maker; Stock checker: YES unless maker; QC: NO if maker; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-14

- Permission ID: PERM-12; Action: Approve price/promotion/bundle activation; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-16/GAP-35

- Permission ID: PERM-13; Action: Process picks/ship single dispatch; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: YES if authorized; Stock checker: NO; QC: NO; Fulfilment: YES; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-25

- Permission ID: PERM-14; Action: Handle buyer-requested amendment; Anonymous: NO; Buyer: REQUEST; Owner: APPROVE when required; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: YES with assent; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-24

- Permission ID: PERM-15; Action: Record COD delivery/remittance evidence; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: YES delivery; Support: NO; Finance: YES cash; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-17

- Permission ID: PERM-16; Action: Prepare daily reconciliation and suspense; Anonymous: NO; Buyer: NO; Owner: APPROVE; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: YES; Report viewer: VIEW; Security reviewer: NO; External partner: NO; Source: GAP-17 Q1-8

- Permission ID: PERM-17; Action: Approve weekly reconciliation; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: PREPARE; Report viewer: VIEW; Security reviewer: NO; External partner: NO; Source: GAP-17 Q2

- Permission ID: PERM-18; Action: Approve refund/chargeback loss/writeoff; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: PREPARE; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-13/GAP-17

- Permission ID: PERM-19; Action: View SKU/category profit dashboards; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: RESTRICTED; Report viewer: YES if granted; Security reviewer: NO; External partner: NO; Source: GAP-31/GAP-32

- Permission ID: PERM-20; Action: Inspect sensitive audit/finance access logs; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: RESTRICTED; Report viewer: NO; Security reviewer: YES; External partner: NO; Source: GAP-17 Q17-20

- Permission ID: PERM-21; Action: Grant/revoke named admin rights; Anonymous: NO; Buyer: NO; Owner: YES controlled; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: REVIEW; External partner: NO; Source: GAP-17

- Permission ID: PERM-22; Action: Customer purchase analytics page; Anonymous: NO; Buyer: NO; Owner: EXCLUDED; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-37

- Control ID: SOD-01; Activity: Inventory stock adjustments; Preparer: Inventory maker; Approval / verifier: Independent checker OTHER HUMAN; Nonnegotiable evidence: No self-certification even small-value corrections; Source: GAP-14; Timing: PRE-LAUNCH DECISION REQUIRED; Dependency: DEP-014

- Control ID: SOD-02; Activity: Purchase orders; Preparer: Purchasing/owner drafts; Approval / verifier: Owner approves before commitment; Nonnegotiable evidence: Owner-authored PO still needs approval record and review of data; Source: GAP-15; Timing: PRE-BUILD DECISION REQUIRED; Dependency: DEP-014 / DEP-004 (cost allocation separately DEP-013)

- Control ID: SOD-03; Activity: Pricing and campaigns; Preparer: Operator drafts; Approval / verifier: Owner approves; Nonnegotiable evidence: Approval before live price/discount/bundle; Source: GAP-16/GAP-35; Timing: PRE-BUILD DECISION REQUIRED; Dependency: DEP-015 / DEP-032 / DEP-040

- Control ID: SOD-04; Activity: Refunds / writeoff; Preparer: Support/finance prepare; Approval / verifier: Owner approves; Nonnegotiable evidence: Settlement proof and no duplicate pay; Source: GAP-17; Timing: PRE-INTEGRATION DECISION REQUIRED; Dependency: DEP-006

- Control ID: SOD-05; Activity: Daily vs weekly reconciliation; Preparer: Finance prepares daily & weekly; Approval / verifier: Owner weekly verifies; Nonnegotiable evidence: Independent cash access when practical; Source: GAP-17 Q1-3; Timing: PRE-LAUNCH DECISION REQUIRED; Dependency: DEP-014

- Control ID: SOD-06; Activity: Security logs and access; Preparer: Authorized human; Approval / verifier: Owner/security reviewer; Nonnegotiable evidence: 2FA all finance access, daily sensitive access log review; Source: GAP-17 Q17-20; Timing: TECHNICAL DESIGN TBD; Dependency: DEP-017

- Control ID: SOD-07; Activity: Distributors; Preparer: No internal account; Approval / verifier: Evidence uploaded by team; Nonnegotiable evidence: Never create Supplier Dashboard or 3P payout ledger; Source: SCOPE; Timing: CAN BE DEFERRED; Dependency: -

### Approval gates source AP-01–10

- **Gate ID:** AP-01; **Operation:** PO precommit; **Approver:** Owner; **Condition:** Purchase drafts must not bind distributor before approval; **Required evidence:** PO snapshot + owner timestamp; **Source:** GAP-15; **FR:** FR-PUR-001; **Test:** TC-FR-PUR-001 (source: workbook `Approval_Gates`, row 2).

- **Gate ID:** AP-02; **Operation:** Stock correction; **Approver:** Independent human other than maker; **Condition:** All values, not only material adjustments; **Required evidence:** Count/recount; original/corrected qty; maker + second signature; **Source:** GAP-14; **FR:** FR-INV-003; **Test:** TC-FR-INV-003 (source: workbook `Approval_Gates`, row 3).

- **Gate ID:** AP-03; **Operation:** Price adjustment; **Approver:** Owner; **Condition:** New price/discount; 1P SKU only; **Required evidence:** Cost snapshot, approval, effective time; **Source:** GAP-16; **FR:** FR-PRC-001; **Test:** TC-FR-PRC-001 (source: workbook `Approval_Gates`, row 4).

- **Gate ID:** AP-04; **Operation:** Below-cost sale; **Approver:** Owner + approved numeric loss budget; **Condition:** Never automatically activated; **Required evidence:** Budget record, loss estimate, explicit signoff; **Source:** GAP-16; **FR:** FR-PRC-002; **Test:** TC-FR-PRC-002 (source: workbook `Approval_Gates`, row 5).

- **Gate ID:** AP-05; **Operation:** Refund; **Approver:** Owner; **Condition:** No refund completed without provider/transfer proof; **Required evidence:** Original order, amount, paid reference, QC decision; **Source:** GAP-13/GAP-17; **FR:** FR-PAY-003; **Test:** TC-FR-PAY-003 (source: workbook `Approval_Gates`, row 6).

- **Gate ID:** AP-06; **Operation:** Write-off / loss; **Approver:** Owner; **Condition:** Investigation before writeoff; **Required evidence:** Variance history, amount, evidence; **Source:** GAP-17 Q3; **FR:** FR-PAY-006; **Test:** TC-FR-PAY-006 (source: workbook `Approval_Gates`, row 7).

- **Gate ID:** AP-07; **Operation:** Weekly reconciliation; **Approver:** Owner; **Condition:** Staff prepares; owner reviews; **Required evidence:** Gross-fee-net matching and open variances; **Source:** GAP-17 Q1-2; **FR:** FR-PAY-006; **Test:** TC-FR-PAY-006 (source: workbook `Approval_Gates`, row 8).

- **Gate ID:** AP-08; **Operation:** Campaign/bundle activation; **Approver:** Owner after legal/finance policy; **Condition:** Activate only after composition, stacking, eligibility and returns agreed; **Required evidence:** Versioned policy; price snapshot; UAT; **Source:** GAP-35; **FR:** FR-CMP-001; **Test:** TC-FR-CMP-001 (source: workbook `Approval_Gates`, row 9).

- **Gate ID:** AP-09; **Operation:** Distributor claim credit; **Approver:** Owner/finance as required; **Condition:** Credit cannot be assumed earned until evidence; **Required evidence:** Claim/credit/debit original ref; **Source:** GAP-34; **FR:** FR-PUR-005; **Test:** TC-FR-PUR-005 (source: workbook `Approval_Gates`, row 10).

- **Gate ID:** AP-10; **Operation:** Role grants/revocation; **Approver:** Owner, logged; **Condition:** No shared admin account; **Required evidence:** Named identity, least privilege, audit; **Source:** GAP-17; **FR:** FR-SEC-001; **Test:** TC-FR-SEC-001 (source: workbook `Approval_Gates`, row 11).

## 9. Design review API-01–48 (exact Handoff IDs)
REVIEWED = contract provision specified, not executed PASS. OPEN = missing runtime/provider/policy or external consumer evidence. Each row has test intent; runtime all NOT RUN. No automatic closure from generated route count.
| ID | Original check | Review / evidence | Execution |
|---|---|---|---|
| API-01 | Purpose & Traceability | OPEN (affected) — §5 operation/source + §11 all source IDs; verify individual semantic links | NOT RUN |
| API-02 | HTTP Method | REVIEWED — §1 REST semantics and §5 routes | NOT RUN |
| API-03 | Resource Naming | REVIEWED — §5 plural routes, aliases superseded | NOT RUN |
| API-04 | API Versioning | REVIEWED — §1 v1 and breaking change rules | NOT RUN |
| API-05 | Request Schema | REVIEWED — §4/5 inline types, optional and required keys | NOT RUN |
| API-06 | Response Schema | REVIEWED — §4 DTO projections and nullability | NOT RUN |
| API-07 | Status Codes | REVIEWED — §1/5 common + operation statuses | NOT RUN |
| API-08 | Error Codes | REVIEWED — §1 stable errors + guard mapping | NOT RUN |
| API-09 | Examples | REVIEWED — §1 success/failure; consumer fixtures §7 | NOT RUN |
| API-10 | Documentation | OPEN (affected) — this contract prior to implementation; OpenAPI generation/validation S03 | NOT RUN |
| API-11 | Authentication | OPEN (affected) — §1/5 separate principal guards; auth method gate | NOT RUN |
| API-12 | Authorization | OPEN (affected) — §5/8 capabilities; actual grant map DG-01/DEP-018/CS-01 | NOT RUN |
| API-13 | Ownership | REVIEWED — §4/5 ownership incl nested IDs | NOT RUN |
| API-14 | Field-level Security | REVIEWED — §4/7 explicit projections and finance MFA | NOT RUN |
| API-15 | Mass Assignment | REVIEWED — §1/4 only allowlisted keys | NOT RUN |
| API-16 | Input Validation | REVIEWED — §1/4 types/limits/semantic guard | NOT RUN |
| API-17 | Rate Limiting | REVIEWED — §1 defaults, tune S05 | NOT RUN |
| API-18 | HTTPS | OPEN (affected) — §1/7 TLS, deployment S05 | NOT RUN |
| API-19 | Session & CSRF | OPEN (affected) — §1/7 web session CSRF, integration test | NOT RUN |
| API-20 | Financial 2FA | OPEN (affected) — §1/7 all finance access 2FA; DEP-018 | NOT RUN |
| API-21 | Secure Upload | OPEN (affected) — §7 secure upload; scanner/retention evidence gate | NOT RUN |
| API-22 | Privacy | OPEN (affected) — §7 redaction/retention; DEP-017 | NOT RUN |
| API-23 | Pagination | REVIEWED — §1 L, empty and bounds | NOT RUN |
| API-24 | Filtering | REVIEWED — §5 named filters | NOT RUN |
| API-25 | Sorting | REVIEWED — §1/5 stable order and allowed sorts | NOT RUN |
| API-26 | Search | REVIEWED — §1/5 supported search | NOT RUN |
| API-27 | Idempotency | REVIEWED — §1/R10 S01 persisted idempotency | NOT RUN |
| API-28 | Concurrency | REVIEWED — §1/R08/R09 locking + ETag | NOT RUN |
| API-29 | Transaction Boundaries | OPEN (affected) — §3 lock order and atomic effects; S03 per-operation lock map | NOT RUN |
| API-30 | State Validation | OPEN (affected) — §3/5 domain guard, enums and gates | NOT RUN |
| API-31 | Stale Data | REVIEWED — §2 quote token and revalidation | NOT RUN |
| API-32 | Timeouts | REVIEWED — §1/6 timeout and unknown | NOT RUN |
| API-33 | Safe Retries | REVIEWED — §1/6 retry safe keys | NOT RUN |
| API-34 | Webhook Verification | OPEN (affected) — §6 verified provider contract pending | NOT RUN |
| API-35 | External Failure | OPEN (affected) — §6 durable recovery; provider tests pending | NOT RUN |
| API-36 | Auditability | REVIEWED — §1/7 audit and correlation | NOT RUN |
| API-37 | Happy Path | REVIEWED — §4/5 AT happy paths | NOT RUN |
| API-38 | Invalid Input | REVIEWED — §4/5 AT validation | NOT RUN |
| API-39 | Boundary Values | REVIEWED — §10 quantity/time/price boundaries | NOT RUN |
| API-40 | Permission Denial | REVIEWED — §5/8 AT denial | NOT RUN |
| API-41 | Duplicate Requests | REVIEWED — §1/10 AT replay | NOT RUN |
| API-42 | Concurrent Requests | OPEN (affected) — §3/10 concurrency, real MySQL test pending | NOT RUN |
| API-43 | Empty Results | REVIEWED — §1/7 empty fixtures | NOT RUN |
| API-44 | Localization | REVIEWED — §1/7 AR/EN | NOT RUN |
| API-45 | Performance | OPEN (affected) — §7 query plan and load pending | NOT RUN |
| API-46 | Backward Compatibility | OPEN (affected) — §1/7 consumer compatibility pending | NOT RUN |
| API-47 | Logging & Monitoring | OPEN (affected) — §7 monitoring/audit, deployment pending | NOT RUN |
| API-48 | Acceptance Criteria | OPEN (affected) — §10/11 acceptance trace, runtime not run | NOT RUN |

## 10. Scenario and acceptance matrix
Source SC-01–40 (Handoff §9 / S01 §7). Transport behavior reconciled here; test against actual MySQL and adapters with two independent connections and failure injection. All NOT RUN.
| SC | Source scenario | API / expected effect | Test status |
|---|---|---|---|
| SC-01 | عميلان يطلبان آخر قطعة | `POST /orders` — two carts last unit; one 201, other 409 INSUFFICIENT_STOCK, no oversell | NOT RUN |
| SC-02 | ضغط Checkout مرتين | `POST /orders` — same key+cart one order, same result; changed key same cart no second order | NOT RUN |
| SC-03 | انقطاع الشبكة بعد إنشاء الطلب | `POST /orders` — lost response after commit; same key safe original logical result | NOT RUN |
| SC-04 | تغير السعر أثناء Checkout | `POST /checkout/preview → POST /orders` — changed quote → 409 PRICE_CHANGED_RECONFIRM; new explicit assent, no reserve | NOT RUN |
| SC-05 | تغير كمية متاحة في السلة | `PUT /cart/items/{sku_id} → POST /orders` — changed quantity under lock → 409, refresh | NOT RUN |
| SC-06 | COD ناجح | `POST /orders` — COD confirmed once, committed stock, no 24h expiry job | NOT RUN |
| SC-07 | انتهاء حجز الدفع 15 دقيقة | `GET /orders/{id}/payment + expiry job` — 15m definitive unpaid release; unknown protected exception | NOT RUN |
| SC-08 | وصول الدفع بعد انتهاء الحجز | `POST /webhooks/payments/{provider}` — late success suspense, no auto order/hold resurrection | NOT RUN |
| SC-09 | خصم مال دون إنشاء طلب | `POST /webhooks/payments/{provider}` — orphan charge records verified suspense, no new order | NOT RUN |
| SC-10 | Payment webhook مكرر | `POST /webhooks/payments/{provider}` — duplicate ACK, one effect; mismatch hash conflict | NOT RUN |
| SC-11 | أحداث الدفع بترتيب خاطئ | `POST /webhooks/payments/{provider}` — out-of-order authoritative query, no regression | NOT RUN |
| SC-12 | إلغاء خلال 30 دقيقة | `POST /orders/{id}/cancel` — 30:00 inclusive and valid state cancel/release; refund separate | NOT RUN |
| SC-13 | إلغاء بعد المهلة | `POST /orders/{id}/cancel` — 30:01 → 409 CANCEL_WINDOW_CLOSED, support case | NOT RUN |
| SC-14 | تعديل طلب مؤكد | `POST /admin/amendments/{id}/apply` — exact assent/current revision and finance guard, append history | NOT RUN |
| SC-15 | حذف/تعطيل منتج مباع | `POST /admin/skus/{id}/unpublish` — historic order snapshots unchanged | NOT RUN |
| SC-16 | تغير سعر شراء موزع | `POST /admin/receipts` — new lot/cost layer; old pick cost unchanged | NOT RUN |
| SC-17 | استلام جزئي لأمر شراء | `POST /admin/receipts` — partial actual received, remaining computed, excess dispute | NOT RUN |
| SC-18 | رفض QC | `POST /admin/receipts/{id}/qc` — reject/block no available quantity | NOT RUN |
| SC-19 | انتهاء صلاحية Batch | `POST /orders` — expired/insufficient shelf life excluded | NOT RUN |
| SC-20 | عدة Batches لنفس SKU | `POST /admin/picks` — FEFO valid actual lot, trace reservation | NOT RUN |
| SC-21 | فرق الجرد | `POST /admin/stock-adjustments/{id}/approve` — independent checker, recount, stale balance no post | NOT RUN |
| SC-22 | تلف المخزون | `POST /admin/inventory/lots/{id}/block` — protect claim, no availability; approved damage movement via correction flow | NOT RUN |
| SC-23 | نقص عند تجهيز الطلب | `POST /admin/picks/{id}/exceptions` — pause, DG-02 no split or auto cancel | NOT RUN |
| SC-24 | فشل أول توصيل | `POST /admin/shipments/{id}/attempts` — attempt1 failure evidence, required prior notice for #2 | NOT RUN |
| SC-25 | فشل ثاني توصيل | `POST /admin/shipments/{id}/attempts` — attempt2 valid prior notice, RTS after fail; no #3; quarantine on actual arrival | NOT RUN |
| SC-26 | رفض استلام COD | `POST /admin/cod-reviews` — manual review only; owner reversible decision | NOT RUN |
| SC-27 | تحصيل شركة الشحن دون تحويل | `POST /admin/cod-collections` — actual collection not company receipt; overdue per contract | NOT RUN |
| SC-28 | تحويل أقل من المتوقع | `POST /admin/company-receipts/{id}/allocations` — partial actual; variance and investigate/escalate | NOT RUN |
| SC-29 | طلب مرتجع | `POST /returns` — own delivered order, policy and qty cap, no auto entitlement | NOT RUN |
| SC-30 | مرتجع وصل المخزن | `POST /admin/returns/{id}/receive` — actual traceable lot quarantine; QC separate | NOT RUN |
| SC-31 | تكرار طلب استرداد | `POST /admin/refunds/{id}/execute` — duplicate across keys liability cap; one provider effect | NOT RUN |
| SC-32 | استرداد فاشل/غير معروف | `POST /admin/refunds/{id}/verify` — unknown not completion; no new attempt until verified | NOT RUN |
| SC-33 | إرجاع للموزع | `POST /admin/credit-notes/{id}/verify` — separate supplier credit, no automatic customer refund | NOT RUN |
| SC-34 | موظفان يعدلان سجلًا | `PATCH /admin/skus/{id}` — two admins same ETag, second 412; missing 428 | NOT RUN |
| SC-35 | إجراء مالي دون صلاحية | `GET /admin/finance-entries` — 403 without finance MFA/grant; no data leak; audit | NOT RUN |
| SC-36 | عميل يفتح طلب عميل آخر | `GET /orders/{id}` — other customer 404; ID guessing no access | NOT RUN |
| SC-37 | خصم غير مستوفٍ للقواعد | `POST /admin/prices/{id}/activate` — missing owner approval/cost/loss budget → 409, no activation | NOT RUN |
| SC-38 | تكلفة مفقودة بتقرير الربحية | `GET /admin/reports/margins` — missing actual cost null, data_complete false | NOT RUN |
| SC-39 | فشل مزود شحن أو دفع | `POST /admin/refunds/{id}/execute` — provider timeout durable pending/unknown, verify via scheduler | NOT RUN |
| SC-40 | استعادة Backup | `S05 restore drill (no API)` — restore ledger/projection, source evidence, idempotency uniqueness; Q21 gate | NOT RUN |

### Additional cross-domain acceptance (NOT RUN)
- AT-X01: same order different idempotency keys, canonical hash normalization, crash before commit rollback and after commit same result; auth revoked before replay deny. AT-X02: simultaneous refund from PSP and linked suspense same underlying liability; cannot exceed principal. AT-X03: two separate partial return requests on same shipped lot, cap under order lock. AT-X04: QC partial release/reject/block; reserved not double counted; exception protected. AT-X05: pick reversal before handover retains original, after handover denied. AT-X06: approval hash changed after submission → no commit; exact approved content plus updated optimistic version. AT-X07: owner-maker stock correction denied; separate named checker required. AT-X08: duplicate settlement allocation and reversal, source cap, no inferred company receipt. AT-X09: corrupt/untrusted upload, private file path, foreign evidence; reject and audit. AT-X10: CS case private note hidden, no automatic finance effect; CS-01 gates. AT-X11: AR/EN envelope and React/Flutter fixtures including null, empty lists, high IDs, decimal precision, unknown enums. AT-X12: MFA expired, role revoked mid-session, customer/admin identity crossover denied. AT-X13: bundle draft not purchasable, DG-04 prevents activation, no price stacking assumed. AT-X14: delivery attempt2 before notice, out-of-order evidence, third attempt denied. AT-X15: quote expiry/changed tax/fee/region/cart version/policy denies before reservation. AT-X16: held reservation exception during expiry+callback race. AT-X17: worker crash after commit before enqueue, verified inbox recovery, external idempotency, no double posting. AT-X18: price/PO change no mutation historical order/receipt facts. AT-X19: daily and weekly reconciliation, unresolved variance after 2 business days, actual company receipt unknown. AT-X20: 24/7 intake no hours gate; no guest order; excluded scope no routes.

## 11. Source FR/BR and test traceability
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

## 12. Gates and unresolved dependencies
Do not reopen owner-approved policy. Close only against real evidence, only affected stage blocked. Original S01 gates and dependency classification preserved below.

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

## 13. Mandatory AI Agent Rules — TECH-005
These rules apply to backend and both React clients; mobile only contract consumption, no Flutter architecture edit. Read source and existing code first, follow Plan→Implement→Review; smallest change, no extra framework. Do not use this document as permission to implement gated routes or launch.

- **API-R001:** اقرأ Governance v39 والقرارات اللاحقة وTECH-001–003 وS01 مع delta §2 وS02 قبل أي تعديل؛ عند تعارض فعلي أوقف الجزء المتأثر فقط.

- **API-R002:** لا تعدل Business Rules أو تضف/تحذف scope بلا قرار مالك موثق.

- **API-R003:** استخدم canonical route inventory فقط؛ لا aliases موازية أو catch-all CRUD.

- **API-R004:** وثق operation ID وFR/BR/SC وpermission وschema وstatus وtests قبل الكود.

- **API-R005:** Laravel REST /api/v1؛ لا GraphQL/API gateway/microservices.

- **API-R006:** العميلان Customer Web وMobile يستخدمان العقد نفسه؛ admin منفصل.

- **API-R007:** لا تغير Flutter architecture أو state management أو networking patterns؛ اختبر parser.

- **API-R008:** استخدم JSON UTF-8 وsnake_case وenvelope §1؛ لا 200 لأخطاء العمل.

- **API-R009:** لا تغير type أو required/nullability أو معنى field تحت نفس الإصدار.

- **API-R010:** لا expose Eloquent models مباشرة؛ explicit API resources.

- **API-R011:** استخدم public ID mapping وstring IDs؛ لا integer coercion JS.

- **API-R012:** Money decimal strings وexact arithmetic؛ لا float ولا تقريب غير معتمد.

- **API-R013:** NULL unknown ليس صفرًا؛ no synthetic price/cost/tax.

- **API-R014:** توقيت UTC server؛ business dates Africa/Cairo وسياسة calendar معتمدة.

- **API-R015:** لا ترسل بيانات خاصة أو provider secrets أو cost للعميل.

- **API-R016:** لا تعتمد زر UI أو hidden menu كصلاحية.

- **API-R017:** افصل customer/admin/provider/system identity guards.

- **API-R018:** Auth via Sanctum approved stack؛ تفاصيل recovery/MFA gated.

- **API-R019:** Web session+CSRF، mobile token route منفصل، no token in web localStorage.

- **API-R020:** Financial access all MFA، كل read/write/export/audit/evidence relevant.

- **API-R021:** فحص current permission وownership في كل request بما فيها replay.

- **API-R022:** Deny by default؛ لا grant من مجرد role name أو endpoint name.

- **API-R023:** Role revocation immediate؛ invalidate sessions/tokens/proof.

- **API-R024:** لا self-approve stock correction حتى owner maker.

- **API-R025:** Owner approval exact version/hash وليس approval_id alone.

- **API-R026:** Field allowlist Form Request؛ reject unknown keys؛ no mass assignment.

- **API-R027:** لا client-supplied actor/state/price/total/approval assertions.

- **API-R028:** Validate all IDs scope and nested relationships؛ path ID opaque not authority.

- **API-R029:** Pagination page/per_page bounded؛ empty []، no unbounded reads.

- **API-R030:** Sort/filter/search allowlist؛ parameter binding، stable tie ID.

- **API-R031:** لا use Elasticsearch/Redis Server دون حاجة وموافقة.

- **API-R032:** Use If-Match on V; missing 428, stale 412؛ 409 state conflict.

- **API-R033:** Root version bumps on relevant child changes; immutable history.

- **API-R034:** Idempotency key required I؛ scope operation+actor and hash normalized payload.

- **API-R035:** Same key same hash same logical result؛ different hash 409؛ authorize replay.

- **API-R036:** Unique domain keys prevent duplicate effects across different request keys.

- **API-R037:** Persist local effect and idempotency result atomically؛ no token/PII in safe_result.

- **API-R038:** No blind retry of financial unknown؛ verify actual source.

- **API-R039:** Timeout ≠ failure؛ durable 202 pending and poll authorized status.

- **API-R040:** Use deterministic lock order §3, lock current state, no external call in DB tx.

- **API-R041:** Retry complete deadlocked transaction bounded only safe local closure.

- **API-R042:** Queue after commit and scheduler recovery; no generic outbox platform.

- **API-R043:** Verify webhook raw signature before parsing; no raw sensitive payload.

- **API-R044:** Scope provider event by kind/merchant; conflict hash quarantined; effect dedup.

- **API-R045:** Out-of-order event does not regress verified capture; query provider.

- **API-R046:** No provider chosen by agent; gate adapter schemas and ACK.

- **API-R047:** No card data or CVV handling; verify actual PCI scope.

- **API-R048:** COD one successful Checkout, no second confirm/24h expiry.

- **API-R049:** Online hold 15min, verify provider before release; unknown protected.

- **API-R050:** Late/orphan charge suspense, no auto order/stock resurrection.

- **API-R051:** 30min inclusive cancellation guard; after via support, refund separate.

- **API-R052:** Signed/encrypted quote binds cart version/address/payment/total/policy; revalidate before reserve.

- **API-R053:** Price change returns conflict and fresh review; no silent accept.

- **API-R054:** No guest order or saved addresses or silent substitution.

- **API-R055:** One full dispatch; no split; pick validation and actual handover evidence.

- **API-R056:** FEFO, expiry, QC and eligibility checked at reserve and dispatch.

- **API-R057:** Inventory physical buckets, reserved subset; exception protected until resolved.

- **API-R058:** Receipt quarantined; partial QC qty guard; no direct stock balance patch.

- **API-R059:** Count/recount and independent checker; rejected/disputed not posted.

- **API-R060:** All stock movement and projection atomic, deterministic operation key.

- **API-R061:** No destructive update of order snapshots; amendment append revision and assent.

- **API-R062:** Two delivery attempts max; evidence notice before second, no third.

- **API-R063:** RTS physical arrival quarantine; no automatic refund or release.

- **API-R064:** No automated COD ban; owner manual review reversible.

- **API-R065:** PO owner approval before commitment; source proof and actual partial receipt.

- **API-R066:** Price/discount owner approval before active; no below-cost without numeric approved budget and specific signoff.

- **API-R067:** Bundle/campaign draft only until DG-04; do not invent allocation/stacking policy.

- **API-R068:** Finance collection != statement != company receipt != reconciliation.

- **API-R069:** Daily review weekly owner approval; unresolved difference escalation 2 business days.

- **API-R070:** Unknown cost/report values NULL and incomplete; fixed expenses separate.

- **API-R071:** Refund exactly one source; shared liability root cap; owner approval exact, confirmed proof only.

- **API-R072:** Supplier claim/credit separate from customer refund.

- **API-R073:** Return active+received quantity ≤ actual shipped; QC within 3 business days.

- **API-R074:** Complaint case not finance/stock command; CS-01 gates assignment/closure/reopen.

- **API-R075:** Private notes separated from customer-visible history.

- **API-R076:** No mandatory push or provider inferred; failed message not order failure.

- **API-R077:** Do not log sensitive payload/PII/secrets; use correlation and stable code.

- **API-R078:** Audit success atomic and denial separately safe; no historical delete.

- **API-R079:** Private uploads allowlisted, scanned, random path and auth per download; evidence separate from public media.

- **API-R080:** No arbitrary URL/proxy or open redirects; allowlist PSP URL.

- **API-R081:** No shared staff account; MFA and recovery security review required.

- **API-R082:** Tests: valid, invalid, boundary, denied, foreign object, duplicate, concurrent, stale, empty, AR/EN.

- **API-R083:** Test actual MySQL locking and transaction rollback, not SQLite as proof.

- **API-R084:** Test React and Flutter fixtures with null/error/pagination/string IDs before integration.

- **API-R085:** Never claim test PASS without execution evidence; NOT RUN distinct from REVIEWED.

- **API-R086:** No invented SLA/legal window/fees/DR targets; gates register governs.

- **API-R087:** No implementation of blocked route except isolated mocks clearly marked non-production.

- **API-R088:** Use source exact IDs and maintain traceability; refine domain-level fallback before implementation.

- **API-R089:** No unnecessary repository layers or packages; Laravel direct framework standards.

- **API-R090:** Pin versions in S03 and document compatibility; do not automatically pick newest.

- **API-R091:** Any new field/table is documented delta with migration/tests and approval if business effect.

- **API-R092:** Do not overwrite approved files; change log with owner decision and impact.

- **API-R093:** S05 acceptance verifies actual runtime/security/restore/integration; this file design only.

## 14. Handoff to S03 — Laravel Backend Architecture & Engineering Rules
- Read Handoff, S01 v1.1, this file including §2 delta, approved Governance and feature source. S03 owns BE-01–24, Laravel folder layout, Controllers/FormRequests/Policies/Resources/Actions as justified, service boundaries, per-command transaction lock map, framework migration infrastructure, actual MySQL migration constraints, queue/scheduler and recovery, integration adapter interfaces, OpenAPI conversion and tests. No duplication of business rules in React/Flutter; no architectural overengineering. Implement only after affected gates satisfied. This S02 design can guide architecture while other policy gates remain open.
- Deliver S03 output only after review/acceptance per Master Handoff. Preserve S01 file unmodified; merge §2 delta into future S01 controlled revision if authorized. No new approval of DG/DEP/Q21. No runtime tests performed by this documentation pass. No source code changed, no Project Files upload claimed.
- References for later verification: official Laravel Sanctum and Authorization/Validation/Queues docs at `https://laravel.com/docs`, MySQL InnoDB locking and constraints `https://dev.mysql.com/doc/`, HTTP semantics RFC 9110 `https://www.rfc-editor.org/rfc/rfc9110`, RFC 6585 `https://www.rfc-editor.org/rfc/rfc6585`, OpenAPI `https://spec.openapis.org/oas/latest.html`, OWASP API Security `https://owasp.org/API-Security/`, PCI SSC `https://www.pcisecuritystandards.org/`. These are verification references, not claims of fresh web audit or exact version approval; confirm selected versions in S03.

### Document verification summary
- 274 unique method/path contracts across 14 features; 77 explicit DB-backed DTO projections plus reusable structured schemas; 48 API checks, 40 source scenarios, 144 source requirement records, 90 source test records, 93 agent rules. Count includes gated placeholders, not count of enabled routes.
- S01 source SHA-256 `a88d704b08ab0fe44e4930afaa47f1ec0bff86a2329748ea19dfc1ba012dd437`. Markdown generation verified route uniqueness and DB-backed projection field existence against actual S01, not OpenAPI validation, runtime or business gate closure.
- Approval: owner delegation recorded above; TECH-005 design baseline approved within that scope. Remaining S02-V01–07 and inherited DG/DEP remain explicit.
