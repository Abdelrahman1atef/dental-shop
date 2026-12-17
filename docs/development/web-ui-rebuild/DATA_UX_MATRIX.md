# Operations and state matrix

Join screen owner → adapter path and line → operationId → docs/architecture/api-operation-index.json guardsAndTraceability and sourceLine → approved S02 operation and feature spec, then effective S01 v1.2 for data invariants. Guard column extracts explicit references only. A missing reference needs manual trace review. Static calls include reused operations, not proof of screen reachability. Dynamic purchase command :id suffix means submit, approve, reject or commit (F07-API-014–017). Laravel names F06-API-018 explicitly. Its runtime path differs from S02, see UX-021. Customer App.tsx:203–584 also uses core/api/client.ts:301 exchangeIdentity for POST /auth/session, /auth/register and /auth/identity-sync. Preserve verified Firebase and runtime parsing.

|Operation class|Required state and recovery contract for subsequent phases|
|---|---|
|Public reads|First skeleton, loaded, empty, filtered empty, partial, stale refresh, offline/paused, missing, retryable failure. Only public intent or next page GET prefetch. Categories 5 min, product/content 30 s proposed freshness subject to approved policy|
|Protected reads|Scope by app, principal, epoch, grants, locale and parameters. Immediately stale, cancel and clear on scope loss. Distinguish 401, 403, 404, 429 and server errors. At most two eligible transient GET retries respecting Retry-After|
|Writes|Validate fields, lock duplicate submit, distinguish accepted, confirmed success, partial failure, conflict, rejected and unknown. Never auto-replay. Preserve original key, version and immutable intent. Reconcile before another attempt|
|Preview and uploads|Invalidate preview when inputs change. Preserve safe edits, validate type and size, release preview URLs, announce progress where supported. Never persist sensitive bodies or tokens|

These are target contracts. Current state variables and handlers are in the two source maps. Existing gates and server decisions prevail.
## customer-web

|Adapter site|Method and runtime path|Operation|Trace from guard|
|---|---|---|---|
|App.tsx:674|PATCH /me|F01-API-006|FR-ACC-005|
|app/providers/AppProviders.tsx:75|GET /me|F01-API-005|Read-only current mapped active customer; accepts Customer Web session or Firebase Mobile ID Token; no identity synchronization side effect; deny Admin principal|
|app/providers/AppProviders.tsx:119|DELETE /auth/session|F01-API-004|Current Customer Web session logout; revoke local session and CSRF context; no provider-wide revocation; no Admin-session effect; mobile native sign-out is local SDK behavior|
|core/api/client.ts:310|POST path|F01-API-001, F01-API-002, F01-API-017|DR-CUSTOMER-AUTH-001, FR-ACC-001/005|
|core/api/storefront.ts:40|GET /checkout/storefront-text|F03-API-010|DR-REF-001, DR-CONTENT-001, DR-PAY-MANUAL-001|
|core/api/storefront.ts:45|GET /catalog/categories|F02-API-001|PERM-01, FR-CAT-001|
|features/cart/cartApi.ts:82|GET /catalog/skus/:id|F02-API-003|PERM-01, FR-CAT-001/003|
|features/cart/cartApi.ts:84|GET /cart|F03-API-001|FR-ORD-007/008, PERM-02|
|features/cart/cartApi.ts:88|POST /cart|F03-API-002|FR-ORD-007, PERM-02|
|features/cart/cartApi.ts:98|PUT /cart/items/:id|F03-API-003|FR-ORD-007, PERM-02|
|features/cart/cartApi.ts:104|DELETE /cart/items/:id|F03-API-004|FR-ORD-007, PERM-02|
|features/catalog/catalogApi.ts:227|GET /checkout/storefront-text|F03-API-010|DR-REF-001, DR-CONTENT-001, DR-PAY-MANUAL-001|
|features/catalog/catalogApi.ts:232|GET /catalog/facets|F02-API-030|PERM-01, FR-CAT-001|
|features/catalog/catalogApi.ts:234|GET /catalog/categories|F02-API-001|PERM-01, FR-CAT-001|
|features/catalog/catalogApi.ts:244|GET /catalog/skus|F02-API-002|PERM-01, FR-CAT-001/003|
|features/catalog/catalogApi.ts:249|GET /catalog/products|F02-API-027|PERM-01, FR-CAT-001/003|
|features/catalog/catalogApi.ts:254|GET /catalog/products/:id|F02-API-028|PERM-01, FR-CAT-001/003|
|features/checkout/checkoutApi.ts:125|POST /checkout/preview|F03-API-007|FR-ORD-007/008, PERM-02|
|features/checkout/checkoutApi.ts:143|POST /orders|F03-API-008|FR-ORD-005/006/007/008, PERM-02, DR-GAP14-COD-001, DR-PAY-MANUAL-001|
|features/checkout/checkoutApi.ts:155|POST /orders/:id/payment-proof|F03-API-009|DR-PAY-MANUAL-001|
|features/checkout/checkoutCartApi.ts:40|GET /cart|F03-API-001|FR-ORD-007/008, PERM-02|
|features/checkout/checkoutCartApi.ts:42|GET /catalog/skus/:id|F02-API-003|PERM-01, FR-CAT-001/003|
|features/checkout/deliveryAreasApi.ts:23|GET /checkout/delivery-areas|F03-API-005|FR-ACC-002|
|features/checkout/storefrontTextApi.ts:27|GET /checkout/storefront-text|F03-API-010|DR-REF-001, DR-CONTENT-001, DR-PAY-MANUAL-001|
|features/orders/ordersApi.ts:71|GET /orders|F04-API-001|FR-ORD-001/004, FR-OUT-002|
|features/orders/ordersApi.ts:82|GET /orders/:id|F04-API-002|FR-ORD-001/004, FR-OUT-002|

## admin-web

|Adapter site|Method and runtime path|Operation|Trace from guard|
|---|---|---|---|
|core/api/evidenceStaging.ts:42|POST /admin/procurement-evidence/staging|F14-API-034|PERM-05|
|core/api/storefront.ts:29|GET /catalog/skus|F02-API-002|PERM-01, FR-CAT-001/003|
|features/bundles/bundlesApi.ts:37|GET /admin/bundles|F10-API-008|FR-PRC-003|
|features/bundles/bundlesApi.ts:39|GET /admin/bundles/:id|F10-API-009|FR-PRC-003|
|features/bundles/bundlesApi.ts:43|POST /admin/bundles|F10-API-010|FR-PRC-003|
|features/bundles/bundlesApi.ts:53|PATCH /admin/bundles/:id|F10-API-011|FR-PRC-003|
|features/catalog/catalogApi.ts:186|GET /admin/categories|F02-API-007|FR-CAT-001|
|features/catalog/catalogApi.ts:191|GET /admin/categories/:id|F02-API-008|FR-CAT-001|
|features/catalog/catalogApi.ts:195|POST /admin/categories|F02-API-009|FR-CAT-001|
|features/catalog/catalogApi.ts:204|PATCH /admin/categories/:id|F02-API-010|FR-CAT-001|
|features/catalog/catalogApi.ts:214|GET /admin/skus|F02-API-011|DR-F02-GROUP-FILTER-001, FR-CAT-001/003|
|features/catalog/catalogApi.ts:219|GET /admin/skus/:id|F02-API-012|FR-CAT-001/003|
|features/catalog/catalogApi.ts:223|POST /admin/skus|F02-API-013|FR-CAT-003|
|features/catalog/catalogApi.ts:232|PATCH /admin/skus/:id|F02-API-014|FR-CAT-003|
|features/catalog/catalogApi.ts:242|PATCH /admin/skus/:id|F02-API-014|FR-CAT-003|
|features/catalog/catalogApi.ts:253|POST /admin/skus/:id/submit-review|F02-API-015|FR-CAT-003|
|features/catalog/catalogApi.ts:269|POST /admin/skus/:id/publish|F02-API-016|FR-CAT-003|
|features/catalog/catalogApi.ts:281|PATCH /admin/skus/:id/price|F02-API-031|Exact owner operation and current MFA/CSRF; SKU ETag and replay; receipt cost is advisory and never blocks an edit.|
|features/catalog/catalogApi.ts:296|POST /admin/documents|F14-API-022|Scoped synthetic catalog_product_evidence upload only; explicit owner grant, private storage, allowlist and fail-closed scanner. Other evidence scopes remain under existing F gates and are unimplemented; no generic grant.|
|features/catalog/catalogApi.ts:302|GET /admin/documents/:id|F14-API-023|Scoped synthetic catalog_product_evidence metadata read only; generic evidence access is not implemented.|
|features/catalog/catalogApi.ts:306|GET /admin/documents/:id/download|F14-API-024|Scoped synthetic catalog_product_evidence private download only; per-request owner authorization and audit. Other evidence scopes retain existing financial/domain controls and remain unimplemented.|
|features/catalog/catalogApi.ts:316|POST /admin/skus/:id/documents|F02-API-018|Synthetic owner-only: attach existing catalog_product_evidence to draft SKU as pending; parent If-Match, unique link, atomic version/audit/receipt. Never approves evidence.|
|features/catalog/catalogApi.ts:342|POST /admin/skus/:id/media|F02-API-020|Synthetic owner-only: private JPEG/PNG media upload, bounded decode/re-encode, fail-closed scanner, draft SKU If-Match; private preview is F02-API-026.|
|features/catalog/catalogApi.ts:354|DELETE /admin/skus/:id/media/:id|F02-API-021|Synthetic owner-only: draft SKU media unlink under If-Match; retain private bytes and history pending retention approval.|
|features/catalog/catalogApi.ts:365|GET /admin/skus/:id/media/:id/preview|F02-API-026|DR-F02-DRAFT-002|
|features/codCollections/codCollectionsApi.ts:50|GET /admin/cod-collections|F08-API-004|FR-PAY-005/006, PERM-15/16|
|features/codCollections/codCollectionsApi.ts:55|GET /admin/cod-collections/:id|F08-API-005|FR-PAY-005/006, PERM-15/16|
|features/costs/costsApi.ts:86|GET /admin/shipment-costs|F11-API-005|FR-ANL-003|
|features/costs/costsApi.ts:91|POST /admin/shipment-costs|F11-API-006|FR-ANL-003|
|features/costs/costsApi.ts:99|GET /admin/operating-expenses|F11-API-007|FR-ANL-002|
|features/costs/costsApi.ts:104|POST /admin/operating-expenses|F11-API-008|FR-ANL-002|
|features/counts/countsApi.ts:80|GET /admin/inventory/lots|F06-API-001|PERM-08, FR-INV-001|
|features/counts/countsApi.ts:82|GET /admin/stock-counts|F06-API-010|FR-INV-003, PERM-10/11|
|features/counts/countsApi.ts:84|GET /admin/stock-counts/:id|F06-API-011|FR-INV-003, PERM-10/11|
|features/counts/countsApi.ts:88|GET /admin/stock-adjustments|F06-API-016|FR-INV-003, PERM-10/11|
|features/counts/countsApi.ts:93|GET /admin/stock-adjustments/:id|F06-API-017|FR-INV-003, PERM-10/11|
|features/counts/countsApi.ts:105|POST /admin/stock-counts|F06-API-012|FR-INV-003, PERM-10|
|features/counts/countsApi.ts:124|POST /admin/stock-counts/:id/recount|F06-API-013|FR-INV-003, PERM-10/11|
|features/counts/countsApi.ts:154|POST /admin/stock-counts/:id/submit|F06-API-014|FR-INV-003, PERM-10|
|features/counts/countsApi.ts:167|POST /admin/stock-counts/:id/close|F06-API-015|FR-INV-003, PERM-10/11|
|features/counts/countsApi.ts:185|POST /admin/stock-counts/:id/adjustments|F06-API-018|FR-INV-003, PERM-10|
|features/counts/countsApi.ts:203|POST /admin/stock-adjustments/:id/approve|F06-API-019|FR-INV-003, PERM-11|
|features/counts/countsApi.ts:221|POST /admin/stock-adjustments/:id/reject|F06-API-020|FR-INV-003, PERM-11|
|features/counts/countsApi.ts:240|POST /admin/stock-counts/:id/lines/:id/dispute|F06-API-021|FR-INV-003, PERM-10|
|features/counts/countsApi.ts:258|POST /admin/stock-count-lines/:id/dispute/resolve|F06-API-022|FR-INV-003, PERM-11|
|features/identity/identityApi.ts:197|GET /admin/me|F14-API-003|FR-AUD-001/004|
|features/identity/identityApi.ts:199|POST /admin/auth/login|F14-API-001|FR-AUD-001/004, PERM-21|
|features/identity/identityApi.ts:203|POST /admin/auth/logout|F14-API-002|FR-AUD-001|
|features/identity/identityApi.ts:207|POST /admin/auth/activate|F14-API-028|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:217|POST /admin/auth/recovery|F14-API-031|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:242|POST /admin/auth/mfa/enrollment/start|F14-API-025|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:249|POST /admin/auth/mfa/enrollment|F14-API-006|FR-AUD-001|
|features/identity/identityApi.ts:256|POST /admin/auth/mfa/challenges|F14-API-004|FR-AUD-001|
|features/identity/identityApi.ts:260|POST /admin/auth/mfa/challenges/:id/verify|F14-API-005|FR-AUD-001|
|features/identity/identityApi.ts:267|POST /admin/auth/recovery-codes/rotate|F14-API-032|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:278|POST /admin/auth/password/change|F14-API-033|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:291|GET /admin/users|F14-API-007|FR-AUD-004, PERM-21|
|features/identity/identityApi.ts:293|GET /admin/users/:id|F14-API-008|FR-AUD-004, PERM-21|
|features/identity/identityApi.ts:295|GET /admin/roles|F14-API-012|FR-AUD-004, PERM-21|
|features/identity/identityApi.ts:297|PATCH /admin/users/:id|F14-API-010|FR-AUD-004, PERM-21|
|features/identity/identityApi.ts:304|POST /admin/users|F14-API-009|FR-AUD-004, PERM-21|
|features/identity/identityApi.ts:317|POST /admin/users/:id/activation-code|F14-API-026|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:324|DELETE /admin/users/:id/activation-code|F14-API-027|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:336|POST /admin/users/:id/recovery-authorizations|F14-API-029|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:353|DELETE /admin/users/:id/recovery-authorizations/current|F14-API-030|DEP-018; approved IDENTITY-02 concrete API contracts|
|features/identity/identityApi.ts:366|POST /admin/users/:id/disable|F14-API-011|FR-AUD-004, PERM-21|
|features/identity/identityApi.ts:378|GET /admin/audit-events|F14-API-014|FR-AUD-002, PERM-20|
|features/identity/identityApi.ts:382|GET /admin/security-reviews|F14-API-018|FR-AUD-002, PERM-20|
|features/identity/identityApi.ts:387|GET /admin/security-reviews/:id|F14-API-019|FR-AUD-002, PERM-20|
|features/identity/identityApi.ts:393|POST /admin/security-reviews|F14-API-020|FR-AUD-002, PERM-20|
|features/identity/identityApi.ts:411|POST /admin/security-reviews/:id/complete|F14-API-021|FR-AUD-002, PERM-20|
|features/identity/identityApi.ts:425|GET /admin/audit-events/:id|F14-API-015|FR-AUD-002, PERM-20|
|features/landedCosts/landedCostsApi.ts:48|GET /admin/landed-costs|F07-API-018|FR-PUR-004|
|features/landedCosts/landedCostsApi.ts:57|POST /admin/landed-costs|F07-API-019|FR-PUR-004|
|features/orders/ordersApi.ts:199|GET /admin/orders|F04-API-010|FR-ORD-001/002/003|
|features/orders/ordersApi.ts:204|GET /admin/orders/:id|F04-API-011|FR-ORD-001/002/003|
|features/orders/ordersApi.ts:208|POST /admin/orders/:id/confirm|F04-API-020|DR-NOTIFY-001|
|features/orders/ordersApi.ts:220|POST /admin/orders/:id/cancel|F04-API-012|FR-ORD-001/002, PERM-14|
|features/orders/ordersApi.ts:227|POST /admin/orders/:id/mark-collected|F04-API-022|DR-PAY-COD-001|
|features/orders/ordersApi.ts:234|GET /admin/orders/:id/payment-proof/content|F04-API-021|DR-PAY-MANUAL-001|
|features/picking/pickingApi.ts:119|GET /admin/picks|F05-API-001|FR-INV-002, FR-ORD-003, PERM-13|
|features/picking/pickingApi.ts:124|GET /admin/picks/:id|F05-API-002|FR-INV-002, FR-ORD-003, PERM-13|
|features/picking/pickingApi.ts:135|POST /admin/picks/:id/exceptions|F05-API-004|FR-ORD-003, PERM-13|
|features/picking/pickingApi.ts:152|POST /admin/picks/:id/reversals|F05-API-005|FR-INV-002, PERM-13|
|features/picking/pickingApi.ts:172|POST /admin/picks/:id/allocations|F05-API-006|FR-INV-002, PERM-13|
|features/picking/pickingApi.ts:192|POST /admin/picks/:id/pack|F05-API-007|FR-ORD-003, PERM-13|
|features/picking/pickingApi.ts:212|POST /admin/picks/:id/validate|F05-API-008|FR-ORD-003, PERM-13|
|features/picking/pickingApi.ts:230|POST /admin/picks|F05-API-003|FR-INV-002, PERM-13|
|features/picking/pickingApi.ts:254|POST /admin/orders/:id/dispatch|F05-API-009|FR-ORD-003, PERM-13|
|features/purchasing/distributorApi.ts:26|GET /admin/distributors|F07-API-001|FR-PUR-001/002, PERM-05/06|
|features/purchasing/distributorApi.ts:28|GET /admin/distributors/:id|F07-API-002|FR-PUR-001/002, PERM-05/06|
|features/purchasing/distributorApi.ts:34|POST /admin/distributors|F07-API-003|FR-PUR-002, PERM-05|
|features/purchasing/distributorApi.ts:45|PATCH /admin/distributors/:id|F07-API-004|FR-PUR-002, PERM-05|
|features/purchasing/procurementApi.ts:73|GET /admin/distributor-quotes|F07-API-006|PERM-05, FR-PUR-002|
|features/purchasing/procurementApi.ts:80|GET /admin/distributor-quotes/compare|F07-API-009|FR-PUR-002, PERM-05|
|features/purchasing/procurementApi.ts:85|GET /admin/distributor-quotes/:id|F07-API-007|FR-PUR-002, PERM-05|
|features/purchasing/procurementApi.ts:91|POST /admin/distributor-quotes|F07-API-008|FR-PUR-002, PERM-05|
|features/purchasing/procurementApi.ts:115|POST /admin/procurement-evidence/staging|F14-API-034|PERM-05|
|features/purchasing/procurementApi.ts:127|GET /admin/procurement-evidence/staging/:id|F14-API-035|PERM-05, PERM-F06-EVIDENCE-READ|
|features/purchasing/procurementApi.ts:133|GET /admin/procurement-evidence/:id/content|F14-API-036|PERM-05, PERM-F06-EVIDENCE-READ|
|features/purchasing/purchaseOrderApi.ts:85|GET /admin/purchase-orders|F07-API-010|FR-PUR-001, PERM-06/07|
|features/purchasing/purchaseOrderApi.ts:87|GET /admin/purchase-orders/:id|F07-API-011|FR-PUR-001, PERM-06/07|
|features/purchasing/purchaseOrderApi.ts:91|POST /admin/purchase-orders|F07-API-012|FR-PUR-001, PERM-06|
|features/purchasing/purchaseOrderApi.ts:112|PATCH /admin/purchase-orders/:id|F07-API-013|FR-PUR-001, PERM-06|
|features/purchasing/purchaseOrderApi.ts:162|POST /admin/purchase-orders/:id/:id|F07-API-014, F07-API-015, F07-API-016, F07-API-017|FR-PUR-001, PERM-06, PERM-F07-OWNER-AUTHORED-APPROVAL, PERM-07, PERM-06/07|
|features/purchasing/purchaseOrderApi.ts:193|POST /admin/procurement-evidence/staging|F14-API-034|PERM-05|
|features/purchasing/purchaseOrderApi.ts:201|GET /admin/procurement-evidence/:id/content|F14-API-036|PERM-05, PERM-F06-EVIDENCE-READ|
|features/purchasing/purchaseOrderApi.ts:206|GET /admin/approvals|F14-API-016|FR-AUD-004|
|features/purchasing/purchaseOrderApi.ts:216|GET /admin/approvals/:id|F14-API-017|FR-AUD-004|
|features/receiving/receivingApi.ts:194|GET /admin/inventory/lots|F06-API-001|PERM-08, FR-INV-001|
|features/receiving/receivingApi.ts:196|GET /admin/inventory/lots/:id|F06-API-002|PERM-08, FR-INV-001|
|features/receiving/receivingApi.ts:202|GET /admin/stock-movements|F06-API-003|FR-INV-001/003|
|features/receiving/receivingApi.ts:215|POST /admin/inventory/lots/:id/unblock|F06-API-009|DR-F06-UNBLOCK-001, FR-INV-002/005, PERM-09|
|features/receiving/receivingApi.ts:222|GET /admin/receipts|F06-API-004|PERM-08, FR-INV-001|
|features/receiving/receivingApi.ts:224|GET /admin/receipts/:id|F06-API-005|PERM-08, FR-INV-001|
|features/receiving/receivingApi.ts:228|GET /admin/receiving/purchase-orders/:id|F06-API-023|PERM-F06-RECEIVING-PO-READ, FR-INV-001|
|features/receiving/receivingApi.ts:241|PATCH /admin/receipt-lines/:id/pricing-cost|F02-API-032|Exact owner operation plus F06-API-005 and current MFA/CSRF; typed private evidence, cost ETag, append-only version, replay and audit; no posting.|
|features/receiving/receivingApi.ts:248|POST /admin/receipts|F06-API-006|FR-INV-001, PERM-08|
|features/receiving/receivingApi.ts:255|POST /admin/receipts/:id/qc|F06-API-007|PERM-09, PERM-F06-OWNER-RELEASE, FR-INV-001|
|features/receiving/receivingApi.ts:286|POST /admin/inventory/lots/:id/block|F06-API-008|Disabled. S02 line 381, D-F06-HOLD-01, 409 POLICY_NOT_APPROVED. Preserve systemic QC protection under 007 and separately authorized release under 009.|
|features/settings/settingsApi.ts:239|GET /admin/settings/storefront-text|F14-API-041|PERM-F03-STOREFRONT-TEXT-READ, DR-REF-001, DR-CONTENT-001|
|features/settings/settingsApi.ts:247|PATCH /admin/settings/storefront-text|F14-API-042|DR-REF-001, DR-CONTENT-001|
|features/settings/settingsApi.ts:257|POST /admin/procurement-evidence/staging|F14-API-034|PERM-05|
|features/settings/settingsApi.ts:269|PATCH /admin/settings/storefront-text|F14-API-042|DR-REF-001, DR-CONTENT-001|
|features/settings/settingsApi.ts:280|PATCH /admin/settings/storefront-text|F14-API-042|DR-REF-001, DR-CONTENT-001|
|features/settings/settingsApi.ts:291|GET /admin/settings/storefront-text|F14-API-041|PERM-F03-STOREFRONT-TEXT-READ, DR-REF-001, DR-CONTENT-001|
|features/settings/settingsApi.ts:304|PATCH /admin/settings/storefront-text|F14-API-042|DR-REF-001, DR-CONTENT-001|
|features/settings/settingsApi.ts:311|GET /admin/settings/tax|F14-API-037|PERM-F14-TAX-SETTING-READ, DR-PRC-PAY-001|
|features/settings/settingsApi.ts:313|PATCH /admin/settings/tax|F14-API-038|DR-PRC-PAY-001|
|features/settings/settingsApi.ts:319|GET /admin/delivery-coverage|F14-API-039|PERM-F03-DELIVERY-READ, DR-DLV-001/003|
|features/settings/settingsApi.ts:325|PUT /admin/delivery-coverage|F14-API-040|PERM-F03-DELIVERY-WRITE, DR-DLV-001/003|
|features/shipments/shipmentsApi.ts:56|GET /admin/shipments|F05-API-010|DR-F05-SHIPMENT-READ-001, FR-ORD-003, PERM-13|
|features/shipments/shipmentsApi.ts:58|GET /admin/shipments/:id|F05-API-011|DR-F05-SHIPMENT-READ-001, FR-ORD-003, PERM-13|
|features/stock/stockApi.ts:28|GET /admin/inventory/stock|F06-API-025|PERM-08, FR-INV-001|
