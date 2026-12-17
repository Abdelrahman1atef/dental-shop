# Super Admin work index

admin-web/src/app/routes.ts SECTIONS owns paths, translated labels and visibility. Preserve section IDs, legacy anchors and direct links. Unknown paths redirect to /. A hidden section may leave an empty workspace on direct entry. Recheck active session, MFA, read and write grants separately at each operation. Never infer write permission from navigation. AW ranges identify design units.

|AW|Entry → panels and primary work|Feature owner for DATA_UX_MATRIX|Acceptance focus|
|---|---|---|---|
|01–07|/ → login, TOTP setup and challenge, identity, session controls, logout, navigation|identity, app|Session isolation, scoped grants, return focus|
|08–13|/products → DraftCatalog, axes, siblings, pricing, evidence, publication|catalog|Keep draft validation and publication gates|
|14|/bundles → bundle composition|bundles|Preserve eligible items and quantities|
|15–18|/orders → /picking → /shipments → /cod-collections|orders, picking, shipments, codCollections|Separate order, pick, dispatch and collection authority and evidence|
|19–21|/distributors → /quotes → /purchase-orders|purchasing|Keep terms, approval reason and commitment evidence tied to version|
|22–24|/receiving → receipt, QC, authorized hold release (manual block disabled), receipt pricing cost|receiving|Immutable request recovery, lot and financial integrity|
|25–27|/stock, /counts, /landed-costs|stock, counts, landedCosts|Lot scope, recount and adjustment constraints, allocation precision|
|28–30|/costs, /expenses, /tax|costs, settings|Exact amounts, effective dates, restricted actions|
|31–32|/storefront-text, /delivery-areas|settings|Locale parity and validation, preserve server scope|
|33–34|/audit, /security-review|identity|Restricted reads, retain filters without persisting sensitive data|

Arrows describe operational relationships only. Keep list context, record selection and unsaved input on recoverable errors. Restore list focus on exit, protect dirty forms and announce pending or unresolved results. No new transition, bulk operation or bypass.

## Navigation visibility from app/routes.ts

Derived at baseline. These are visibility conditions only. Keep panel and server checks independent.

|Route|Legacy section|Predicate|
|---|---|---|
|/|identity-workspace|() => true|
|/products|catalog-drafts|(session) => verified(session) && (session?.catalog_draft_access.read_operations.some( (operation) => operation === "F02-API-007" &#124;&#124; operation === "F02-API-011", ) ?? false)|
|/orders|orders|verified|
|/picking|picking|verified|
|/shipments|shipments|verified|
|/cod-collections|cod-collections|(session) => verified(session) && (session?.purchasing_access.read_operations.includes("F08-API-004") ?? false)|
|/costs|shipment-costs|(session) => verified(session) && session?.purchasing_access.reporting_access != null|
|/expenses|operating-expenses|(session) => verified(session) && session?.purchasing_access.reporting_access != null|
|/distributors|distributors|active|
|/quotes|quotes|active|
|/purchase-orders|purchase-orders|active|
|/receiving|receiving|(session) => active(session) && session?.purchasing_access.receiving_access != null|
|/stock|stock-levels|(session) => active(session) && (session?.purchasing_access.receiving_access?.read_operations.includes( "F06-API-025", ) ?? false)|
|/counts|counts|(session) => active(session) && granted(session?.purchasing_access.count_access)|
|/landed-costs|landed-costs|(session) => active(session) && granted(session?.purchasing_access.landed_cost_access)|
|/bundles|bundles|(session) => active(session) && granted(session?.purchasing_access.bundle_access)|
|/storefront-text|storefront-text|(session) => session !== null|
|/delivery-areas|delivery-coverage|(session) => session !== null|
|/tax|tax|(session) => session !== null|
|/audit|audit|(session) => session?.owner_security_access.staff_security_management ?? false|
|/security-review|security-review|(session) => session?.owner_security_access.security_review ?? false|

## Source map

64 production TS/TSX modules, 36 named function components and 430 interactive JSX sites. Paths relative to admin-web/src/. Numbers identify lines at the baseline. Handler excerpts locate nested actions including callbacks. Maps count source sites once regardless of record count. Roles and local state are evidence for review, not proof of complete state handling.

### App.tsx

```text
Structure header@19 aside@57 AdminNav@61 main@63 header@65 IdentityPanel@75
State props/context or static
Roles no explicit role
21 img onError={(event) => { event.currentTarget.style.display = "non
40 select onChange={(event) => void i18n.changeLanguage(event.target.val
```

### app/AdminNav.tsx

```text
Structure nav@22 NavLink@27
State props/context or static
Roles no explicit role
27 NavLink to={item.path}
```

### app/IdentityPanel.tsx

```text
Structure section@564 form@645 fieldset@732 form@757 form@879 form@918 form@947 form@974 form@1004 form@1101 form@1200 form@1261 AuditEventsPanel@1297 SecurityReviewPanel@1300 section@1305 DraftCatalog@1329 OrdersPanel@1346 PickingSeam@1349 DispatchSeam@1358 PickingPanel@1372 ShipmentsPanel@1380 CodCollectionsPanel@1388 ShipmentCostsPanel@1397 OperatingExpensesPanel@1406 DistributorPanel@1412 DistributorQuotePanel@1419 PurchaseOrderPanel@1426 ReceivingPanel@1435 StockPanel@1458 CountsPanel@1474 LandedCostsPanel@1492 BundlesPanel@1511 StorefrontContentPanel@1524 DeliveryCoveragePanel@1530 TaxSettingPanel@1533
State mode@63 busy@64 feedback@65 provisioning@66 challenge@67 secrets@68 saved@69 outcome@70 roles@75 rows@76 staff@77
Roles "alert"@575 "status"@636 "status"@1305
528 input name={name}
538 button native
543 button onClick={() => run(perform, mutation)}
579 button onClick={() => void refresh()}
611 input onChange={(event) => setSaved(event.target.checked)}
621 button onClick={() => { setSecrets([]); detachedCodes.current = false
645 form onSubmit={(event) => { event.preventDefault(); const formEleme
665 button type="submit"
678 button onClick={() => void recoverOutcome()}
690 button onClick={() => { rotationIntent.current = null; setOutcome(und
710 button onClick={() => { setOutcome(undefined); setFeedback( t( "Use a
741 select onChange={(event) => setMode(event.target.value as typeof mode
757 form onSubmit={(e) => form( e, async (data) => { await api.bootstra
806 select name="method"
831 button onClick={() => run(async () => { await identityApi.logout(); c
879 form onSubmit={(e) => form(e, async (data) => { const { body } = aw
918 form onSubmit={(e) => form( e, async (data) => { await identityApi.
947 form onSubmit={(e) => form(e, async (data) => { await identityApi.c
974 form onSubmit={(e) => form(e, async (data, retain) => { const key =
1004 form onSubmit={(e) => form(e, async (data, retain) => { const key =
1101 form onSubmit={(event) => form(event, async (data) => { const resul
1130 input name="display_name"
1200 form onSubmit={(e) => form(e, async (_data, retain) => { const key
1236 input type="checkbox"
1261 form onSubmit={(e) => form(e, async (data, retain) => { const key =
1297 AuditEventsPanel onAuthorizationFailure={refresh}
1300 SecurityReviewPanel onAuthorizationFailure={refresh}
1329 DraftCatalog onAuthorizationFailure={refresh}
1346 OrdersPanel onAuthorizationFailure={refresh}
1349 PickingSeam onStarted={onStarted} onAuthorizationFailure={refresh}
1358 DispatchSeam onDispatched={onDispatched} onAuthorizationFailure={refresh}
1372 PickingPanel onAuthorizationFailure={refresh}
1380 ShipmentsPanel onAuthorizationFailure={refresh}
1388 CodCollectionsPanel onAuthorizationFailure={refresh}
1397 ShipmentCostsPanel onAuthorizationFailure={refresh}
1406 OperatingExpensesPanel onAuthorizationFailure={refresh}
1412 DistributorPanel onAuthorizationFailure={refresh}
1419 DistributorQuotePanel onAuthorizationFailure={refresh}
1426 PurchaseOrderPanel onAuthorizationFailure={refresh}
1435 ReceivingPanel onAuthorizationFailure={refresh}
1458 StockPanel onAuthorizationFailure={refresh}
1474 CountsPanel onAuthorizationFailure={refresh}
1492 LandedCostsPanel onAuthorizationFailure={refresh}
1511 BundlesPanel onAuthorizationFailure={refresh}
1524 StorefrontContentPanel onAuthorizationFailure={refresh}
1530 DeliveryCoveragePanel onAuthorizationFailure={refresh}
1533 TaxSettingPanel onAuthorizationFailure={refresh}
```

### app/providers/AdminSessionProvider.tsx

```text
Structure AdminSessionContext.Provider@23
State session@11
Roles no explicit role

```

### app/providers/AppProviders.tsx

```text
Structure I18nextProvider@29 AuthContext.Provider@30 QueryClientProvider@31 AdminSessionProvider@32
State queryClient]@12
Roles no explicit role

```

### app/router/index.tsx

```text
Structure Route@14 App@17 Route@20 Navigate@20 BrowserRouter@26 Routes@27
State props/context or static
Roles no explicit role

```

### features/bundles/BundlesPanel.tsx

```text
Structure section@163 table@188 form@225
State rows@32 search@33 form@35 lines@36 editing@39 error@42 busy@43
Roles "alert"@165
170 input onChange={(event) => { setSearch(event.target.value); searchRe
178 button onClick={() => void load()}
208 button onClick={() => void edit(row)}
225 form onSubmit={(event) => { event.preventDefault(); void submit();
238 input onChange={(event) => setForm({ ...form, code: event.target.val
249 input onChange={(event) => setForm({ ...form, name_ar: event.target.
260 input onChange={(event) => setForm({ ...form, name_en: event.target.
273 input onChange={(event) => setLines( lines.map((item, position) => p
290 input onChange={(event) => setLines( lines.map((item, position) => p
307 button onClick={() => setLines([...lines, { sku_id: "", quantity: "1"
314 button type="submit"
```

### features/catalog/CatalogEvidencePanel.tsx

```text
Structure section@738 section@754 section@769 form@839 form@865 form@937 ImageThumb@1009
State url@63 evidenceFile@144 mediaFile@145 sourceLabel@146 documentId@147 altAr@148 confirmUnlink@150 altEn@157 pending@158 busy@161 message@162 authBlocked@163 revalidationFailed@165 previewUrl@167
Roles "status"@739 "status"@754 "status"@777 "status"@782 "status"@831
743 button onClick={() => void retryRevalidation()}
789 button onClick={() => void executeAction(pendingAction)}
815 button onClick={() => void download(doc.document_id)}
839 form onSubmit={(event) => { event.preventDefault(); startAction("at
848 input onChange={(event) => setDocumentId(event.target.value)}
856 button native
865 form onSubmit={(event) => { event.preventDefault(); if (evidenceFil
892 input onChange={(event) => setEvidenceFile(event.target.files?.[0])}
903 input onChange={(event) => setSourceLabel(event.target.value)}
910 button native
926 button onClick={() => void executeUpload(pending)}
937 form onSubmit={(event) => { event.preventDefault(); if (mediaFile)
964 input onChange={(event) => setMediaFile(event.target.files?.[0])}
975 input onChange={(event) => setAltAr(event.target.value)}
984 input onChange={(event) => setAltEn(event.target.value)}
991 button native
1009 ImageThumb onDenied={denied}
1037 button onClick={() => { setConfirmUnlink(undefined); void startAction
1050 button onClick={() => { refocusImage.current = image.id; setConfirmUn
1065 button onClick={() => void showPreview(image.id)}
1074 button onClick={() => setConfirmUnlink(image.id)}
```

### features/catalog/CatalogPricePanel.tsx

```text
Structure section@116 form@159
State price@35 compareAt@36 basis@37 reason@38 tag@39 busy@40 message@41 receipt@42
Roles "status"@145 "status"@153 "status"@206 "status"@222
159 form onSubmit={(event) => void submit(event)}
165 input onChange={(event) => setPrice(event.target.value)}
178 input onChange={(event) => setCompareAt(event.target.value)}
189 input onChange={(event) => setReason(event.target.value)}
213 button type="submit"
```

### features/catalog/DraftCatalog.tsx

```text
Structure section@1300 ScrollTable@1402 table@1403 form@1495 ScrollTable@1777 table@1778 CatalogPricePanel@1894 form@2010 SkuAxesPanel@2250 CatalogEvidencePanel@2312 SkuPublicationPanel@2415 SkuGroupSiblingsPanel@2434
State edgeHint@35 queryClient@112 categoryPage@123 skuPage@124 categorySearch@125 skuSearch@126 categorySort@127 skuSort@128 categoryParentId@129 categoryActive@130 skuCategoryId@131 skuPublicationStatus@132 sortDirection@133 pageSize@134 creating@137 categoryOptionSearch@143 parentSelection@144 skuCategorySelection@145 message@151 @152 busy@153 selectedCategory@164 selectedSku@168 rebasedDraft@174 conflicted@179 readBlockedStamp@186 barVisible@198 skuDirty@201 countsQuery@282 stockQuery@305 categoriesQuery@318 skusQuery@351 parentsQuery@386 selectedParentQuery@416 selectedSkuCategoryQuery@433
Roles "status"@1309 "alert"@1390 "alert"@1765 "status"@1864 "group"@1946 "status"@2263
49 div onScroll={measureEdge}
856 button onClick={() => set(page - 1)}
867 button onClick={() => set(page + 1)}
885 input name={name}
1317 input onChange={(e) => { setCategorySearch(e.target.value); setCateg
1325 select onChange={(e) => { setCategoryParentId(e.target.value); setCat
1340 select onChange={(e) => { setCategoryActive(e.target.value); setCateg
1354 select onChange={(e) => setCategorySort(e.target.value)}
1363 select onChange={(e) => setSortDirection(e.target.value as "asc" / "d
1373 select onChange={(e) => { setPageSize(Number(e.target.value)); setCat
1392 button onClick={() => void categoriesQuery.refetch()}
1434 button onClick={() => void readDetail("category", row.id)}
1462 button onClick={() => { setSelectedCategory(undefined); setParentSele
1482 button onClick={() => setCreating((current) => ({ ...current, categor
1495 form onSubmit={(e) => void save(e, "category")}
1544 input onChange={(e) => setCategoryOptionSearch(e.target.value)}
1549 select onChange={(event) => setParentSelection(event.target.value)}
1588 input type="checkbox"
1605 button onClick={() => void reloadConflict()}
1614 button native
1628 button onClick={() => { setSelectedCategory(undefined); setParentSele
1647 button onClick={() => void retryCreate("category")}
1670 input onChange={(e) => { setSkuSearch(e.target.value); setSkuPage(1)
1678 select onChange={(e) => { setSkuCategoryId(e.target.value); setSkuPag
1696 select onChange={(e) => { setSkuPublicationStatus(e.target.value); se
1713 select onChange={(e) => setSkuSort(e.target.value)}
1722 select onChange={(e) => setSortDirection(e.target.value as "asc" / "d
1732 select onChange={(e) => { setPageSize(Number(e.target.value)); setCat
1767 button onClick={() => void skusQuery.refetch()}
1798 tr onClick={(event) => { if ((event.target as HTMLElement).closes
1843 button onClick={() => void readDetail("sku", row.id)}
1880 button onClick={() => { setSelectedSku(undefined); setSkuCategorySele
1894 CatalogPricePanel onSaved={async ( price, compare_at_price, cost_basis, version,
1934 button onClick={() => setCreating((current) => ({ ...current, sku: tr
1979 button type="submit"
1994 button onClick={cancelSkuDraft}
2010 form onSubmit={(e) => void save(e, "sku")} onInput={checkSkuDirty} onChange={checkSkuDirty}
2041 input onChange={(e) => setCategoryOptionSearch(e.target.value)}
2049 select onChange={(event) => setSkuCategorySelectionCurrent(event.targ
2181 select name="tracking_mode"
2199 input type="checkbox"
2250 SkuAxesPanel onSaved={async () => { await queryClient.invalidateQueries({ q
2272 button onClick={() => void reloadConflict()}
2281 button native
2285 button onClick={cancelSkuDraft}
2296 button onClick={() => void retryCreate("sku")}
2312 CatalogEvidencePanel onAuthorizationFailure={(error) => blockAndRevalidate(error)} onProofStale={() => onAuthorizationFailure?.() ?? Promise.reso onUpdated={async () => { const currentId = selectedSkuRef.curr
2415 SkuPublicationPanel onAuthorizationFailure={(error) => blockAndRevalidate(error)} onPublished={async (next, tag) => { // The step's own answer i
```

### features/catalog/SkuAxesPanel.tsx

```text
Structure section@136 table@151
State rows@77 tag@80 busy@81 message@82
Roles "status"@218 "status"@245 "status"@253 "status"@261
174 input onChange={(event) => change(index, field, event.target.value)
186 button onClick={() => setRows((current) => current.filter((_, positio
206 button onClick={() => setRows((current) => [...current, emptyRow(curr
225 button onClick={() => void save(asValues(rows))}
234 button onClick={() => void save([])}
```

### features/catalog/SkuGroupSiblingsPanel.tsx

```text
Structure section@37 section@55
State query@25
Roles no explicit role

```

### features/catalog/SkuPublicationPanel.tsx

```text
Structure section@173
State reason@35 busy@36 message@37
Roles "status"@253
204 textarea onChange={(event) => setReason(event.target.value)}
233 button onClick={() => void run("review")}
243 button onClick={() => void run("publish")}
```

### features/codCollections/CodCollectionsPanel.tsx

```text
Structure section@161 table@198 article@239
State query@42 hasMore@44 rows@45 selected@46 error@47
Roles "alert"@168
171 input onChange={(event) => setQuery({ ...query, shipment_id: event.t
180 select onChange={(event) => setQuery({ ...query, status: event.target
212 button onClick={() => void open(row)}
234 button onClick={more}
```

### features/costs/OperatingExpensesPanel.tsx

```text
Structure section@209 table@265 form@301
State query@57 hasMore@63 rows@64 form@65 error@66 formError@67 busy@68
Roles "alert"@217 "alert"@309
226 input onChange={(event) => setQuery({ ...query, from: event.target.v
236 input onChange={(event) => setQuery({ ...query, to: event.target.val
246 select onChange={(event) => setQuery({ ...query, classification: even
290 button onClick={more}
301 form onSubmit={(event) => { event.preventDefault(); void record();
316 input onChange={(event) => setForm({ ...form, expense_type: event.ta
327 select onChange={(event) => setForm({ ...form, classification: event.
345 input onChange={(event) => setForm({ ...form, amount: event.target.v
356 input onChange={(event) => setForm({ ...form, incurred_on: event.tar
368 input onChange={(event) => setForm({ ...form, order_id: event.target
378 input onChange={(event) => setForm({ ...form, evidence_id: event.tar
387 button type="submit"
```

### features/costs/ShipmentCostsPanel.tsx

```text
Structure section@202 table@242 form@280
State query@45 hasMore@47 rows@48 form@49 error@50 formError@51 busy@52
Roles "alert"@210 "alert"@288
219 input onChange={(event) => setQuery({ ...query, shipment_id: event.t
229 input onChange={(event) => setQuery({ ...query, cost_type: event.tar
269 button onClick={more}
280 form onSubmit={(event) => { event.preventDefault(); void record();
295 input onChange={(event) => setForm({ ...form, shipment_id: event.tar
306 input onChange={(event) => setForm({ ...form, cost_type: event.targe
317 input onChange={(event) => setForm({ ...form, amount: event.target.v
327 input onChange={(event) => setForm({ ...form, evidence_id: event.tar
336 button type="submit"
```

### features/counts/CountsPanel.tsx

```text
Structure section@166 table@171 fieldset@202 table@269 table@478
State counts@41 adjustments@44 lots@47 selected@48 etag@49 lotId@50 countedQty@51 recountQty@52 reason@53 resolution@54 lineId@55 notice@56 busy@57
Roles "alert"@168
186 button onClick={() => void act(() => loadDetail(row.id))}
207 select onChange={(event) => setLotId(event.target.value)}
222 input onChange={(event) => setLotId(event.target.value)}
230 input onChange={(event) => setCountedQty(event.target.value)}
235 button onClick={() => void act(async () => { const result = await cou
283 button onClick={() => setLineId(line.id)}
302 input onChange={(event) => setReason(event.target.value)}
312 input onChange={(event) => setRecountQty(event.target.value)}
317 button onClick={() => void act(async () => { const line = selected.it
352 button onClick={() => void act(async () => { const result = await cou
373 button onClick={() => void act(async () => { await countsApi.requestA
394 button onClick={() => void act(async () => { const result = await cou
420 select onChange={(event) => setResolution(event.target.value as Resol
431 button onClick={() => void act(async () => { const result = await cou
454 button onClick={() => void act(async () => { const result = await cou
496 button onClick={() => void act(async () => { const current = await co
517 button onClick={() => void act(async () => { const current = await co
```

### features/identity/AuditEventsPanel.tsx

```text
Structure section@109
State events@29 shown@30 detail@31 error@32 busy@33
Roles "region"@159 "alert"@187
110 button onClick={() => void load()}
134 button onClick={() => void open(event.id)}
148 button onClick={() => void load(shown.page + 1)}
```

### features/identity/SecurityReviewPanel.tsx

```text
Structure section@295 form@372 fieldset@401 form@512
State reviews@54 events@57 shown@58 status@59 detail@60 date@64 notes@65 eventId@66 completion@67 error@68 busy@69
Roles "region"@451 "status"@494 "alert"@537
310 select onChange={(change) => { setStatus(change.target.value); setRev
324 button onClick={() => void load()}
348 button onClick={() => void open(review.id)}
362 button onClick={() => void load(shown.page + 1)}
372 form onSubmit={(submit) => void record(submit)}
375 input onChange={(change) => setDate(change.target.value)}
385 textarea onChange={(change) => setNotes(change.target.value)}
392 button onClick={() => void loadEvents()}
420 input onChange={() => setEventId(event.id)}
438 input onChange={(change) => setEventId(change.target.value)}
445 button type="submit"
512 form onSubmit={(submit) => { submit.preventDefault(); void complete
521 textarea onChange={(change) => setCompletion(change.target.value)}
528 button type="submit"
```

### features/landedCosts/LandedCostsPanel.tsx

```text
Structure section@125 table@153 form@181
State rows@43 lineFilter@44 form@45 error@46 busy@47
Roles "alert"@127
132 input onChange={(event) => setLineFilter(event.target.value)}
138 button onClick={() => void load()}
181 form onSubmit={(event) => { event.preventDefault(); void capture();
190 input onChange={(event) => setForm({ ...form, receipt_line_id: event
201 select onChange={(event) => setForm({ ...form, cost_type: event.targe
216 input onChange={(event) => setForm({ ...form, amount: event.target.v
227 input onChange={(event) => setForm({ ...form, allocation_basis: even
238 input onChange={(event) => setForm({ ...form, evidence_id: event.tar
249 input onChange={(event) => setForm({ ...form, original_allocation_id
257 button type="submit"
```

### features/orders/OrdersPanel.tsx

```text
Structure section@537 table@691 Fragment@821 table@835
State rows@122 pagination@123 error@124 notice@125 busy@126 search@128 orderState@129 paymentState@130 deliveryState@131 from@132 to@133 sortBy@134 sortDirection@135 page@136 perPage@137 detail@152 proof@156 reason@157
Roles "status"@545 "alert"@546 "alert"@1016
551 input onChange={(event) => filter(() => setSearch(event.target.value
560 select onChange={(event) => filter(() => setOrderState(event.target.v
577 select onChange={(event) => filter(() => setPaymentState(event.target
596 select onChange={(event) => filter(() => setDeliveryState(event.targe
615 input onChange={(event) => filter(() => setFrom(event.target.value))
624 input onChange={(event) => filter(() => setTo(event.target.value))}
633 select onChange={(event) => filter(() => setSortBy(event.target.value
648 select onChange={(event) => filter(() => setSortDirection(event.targe
663 select onChange={(event) => filter(() => setPerPage(Number(event.targ
721 button onClick={() => void open(row.id)}
738 button onClick={() => goToPage(pagination.current_page - 1)}
752 button onClick={() => goToPage(pagination.current_page + 1)}
923 button onClick={() => void command( ordersApi.confirm, ["Order confir
939 button onClick={() => void command( ordersApi.markCollected, ["Cash r
955 button onClick={() => void showProof()}
964 button onClick={() => { setDetail(undefined); releaseProof(); }}
1000 textarea onChange={(event) => setReason(event.target.value)}
1007 button onClick={() => void cancel()}
```

### features/picking/DispatchSeam.tsx

```text
Structure form@336 form@379 fieldset@380
State carrierCode@109 carrierReference@110 handoverAt@111 file@114 staged@117 notice@120 busy@121
Roles "alert"@431
336 form onSubmit={stage}
339 input onChange={(event) => setFile(event.target.files?.[0] ?? null)}
345 button type="submit"
361 button onClick={() => setStaged(null)}
379 form onSubmit={handOver}
384 input onChange={(event) => setCarrierCode(event.target.value)}
393 input onChange={(event) => setCarrierReference(event.target.value)}
402 input onChange={(event) => setHandoverAt(event.target.value)}
424 button type="submit"
```

### features/picking/PickingPanel.tsx

```text
Structure section@285 section@302
State status@80 rows@81 notice@82 failed@83 detail@84 busy@88 form@137 reason@142 reservationId@143 quantity@144 validationReason@145 evidenceId@146
Roles "alert"@335 "status"@400
317 select onChange={(event) => { setStatus(event.target.value); setDetai
362 button onClick={() => void open(pick)}
446 button onClick={() => { setForm({ kind: "exception", line }); setReas
459 button onClick={() => { setForm({ kind: "reversal", line }); setReaso
484 input onChange={(event) => setReason(event.target.value)}
491 button onClick={() => submitReason()}
501 button onClick={() => setForm(null)}
524 input onChange={(event) => setReservationId(event.target.value)}
533 input onChange={(event) => setQuantity(event.target.value)}
539 button onClick={() => submitAllocation()}
558 button onClick={() => submitPack()}
580 input onChange={(event) => setValidationReason(event.target.value)}
589 input onChange={(event) => setEvidenceId(event.target.value)}
595 button onClick={() => submitValidation()}
```

### features/picking/PickingSeam.tsx

```text
Structure entry or leaf
State notice@84 busy@85
Roles "alert"@227
207 button onClick={() => void start()}
```

### features/purchasing/DistributorPanel.tsx

```text
Structure section@790 nav@799 section@808 section@1014 section@1078 form@1140
State rows@81 selected@82 mode@83 draft@84 feedback@85 busy@86 listError@87 page@88 lastPage@89 total@90 filters@91 intentPending@98 createReceipt@99 patchReconciliation@100 termsFile@112 termsEvidenceId@113 termsUploadStatus@114 termsDownloadBusy@117
Roles "status"@803 "status"@809 "status"@931 "status"@1236 "status"@1246
800 a href="#distributors"
817 button onClick={() => void detail(createReceipt)}
827 button onClick={beginCreate}
839 button onClick={beginCreate}
853 input onChange={(event) => changeFilters({ search: event.target.valu
864 select onChange={(event) => changeFilters({ status: event.target.valu
881 select onChange={(event) => changeFilters({ sort_by: event.target.val
898 select onChange={(event) => changeFilters({ sort_direction: event.tar
912 button onClick={() => void load()}
921 button onClick={beginCreate}
950 button onClick={() => void detail(row.id)}
960 button onClick={() => void detail(row.id, "edit")}
976 button onClick={() => void load(page - 1)}
990 button onClick={() => void load(page + 1)}
1002 button onClick={() => void load()}
1018 button onClick={backToList}
1042 button onClick={() => void downloadTerms(selected.value.terms_documen
1061 button onClick={beginEdit}
1066 button onClick={() => void detail(selected.value.id)}
1101 button onClick={() => setPatchReconciliation("none")}
1126 button onClick={() => void retryPatchReconciliation()}
1140 form onSubmit={(event) => void submit(event)}
1145 button onClick={backToList}
1157 button onClick={() => { setDraft(undefined); setMode("view"); }}
1171 input onChange={(event) => setDraft({ ...draft, legal_name: event.ta
1185 textarea onChange={(event) => setDraft({ ...draft, contact_details: eve
1203 input onChange={(event) => selectTermsFile(event.currentTarget.files
1217 button onClick={() => void uploadTerms()}
1255 button native
```

### features/purchasing/DistributorQuotePanel.tsx

```text
Structure section@574 nav@582 table@670 form@820
State rows@71 comparisons@72 busy@73 feedback@74 loadFailed@77 page@78 lastPage@79 total@80 mode@81 skuFilter@82 detailId@83 detail@84 draft@85 termsId@93 qualityId@94 files@95 uploadStatus@98 uncertainQuote@103
Roles "status"@607 "status"@656 "status"@950
587 button onClick={() => void load(1, "list")}
596 button onClick={() => void load(1, "compare")}
616 input onChange={(event) => setSkuFilter(event.target.value)}
624 button onClick={() => void load(1, "list")}
637 input onChange={(event) => setDetailId(event.target.value)}
643 button onClick={() => void lookupDetail()}
715 button onClick={() => void download(row.terms_document_id!) }
727 button onClick={() => void download(row.quality_document_id!) }
752 button onClick={() => void load(page - 1)}
766 button onClick={() => void load(page + 1)}
795 button onClick={() => void download(detail.terms_document_id!)}
807 button onClick={() => void download(detail.quality_document_id!)}
820 form onSubmit={(event) => void submit(event)}
832 input onChange={(event) => setDraft({ ...draft, distributor_id: even
844 input onChange={(event) => setDraft({ ...draft, sku_id: event.target
859 input onChange={(event) => setDraft({ ...draft, unit_cost: event.tar
872 input onChange={(event) => setDraft({ ...draft, quote_date: event.ta
887 input onChange={(event) => setDraft({ ...draft, valid_until: event.t
898 input onChange={(event) => setDraft({ ...draft, pack_basis: event.ta
915 input onChange={(event) => selectFile(type, event.currentTarget.file
931 button onClick={() => void upload(type)}
957 button native
```

### features/purchasing/PurchaseOrderPanel.tsx

```text
Structure section@888 form@902 fieldset@909 fieldset@920 section@1104 fieldset@1130 section@1453
State rows@108 selected@109 approvals@110 etag@111 feedback@112 busy@113 actionPending@114 patchBlocked@115 patchNeedsReview@116 orderId@117 distributorId@118 lines@119 page@120 lastPage@121 decisionFile@122 commitFile@123 editMode@124 editDistributor@125 editItems@126 committedAt@135 decisionReason@136
Roles "status"@897 "status"@1381
902 form onSubmit={(event) => { event.preventDefault(); void create();
912 input onChange={(e) => setDistributorId(e.target.value)}
929 input onChange={(e) => setLines( lines.map((v, i) => i === index ? {
943 input onChange={(e) => setLines( lines.map((v, i) => i === index ? {
961 input onChange={(e) => setLines( lines.map((v, i) => i === index ? {
977 input onChange={(e) => setLines( lines.map((v, i) => i === index ? {
997 input onChange={(e) => setLines( lines.map((v, i) => i === index ? {
1016 button onClick={() => setLines(lines.filter((_, i) => i !== index)) }
1028 button onClick={() => setLines([...lines, { ...emptyLine }])}
1037 button native
1046 input onChange={(e) => setOrderId(e.target.value)}
1052 button onClick={() => void readDetail()}
1067 button onClick={() => void readDetail(row.id)}
1083 button onClick={() => void load(page - 1)}
1093 button onClick={() => void load(page + 1)}
1119 button onClick={() => setEditMode(true)}
1136 input onChange={(e) => setEditItems( editItems.map((x, i) => i === i
1149 input onChange={(e) => setEditItems( editItems.map((x, i) => i === i
1166 input onChange={(e) => setEditItems( editItems.map((x, i) => i === i
1181 input onChange={(e) => setEditItems( editItems.map((x, i) => i === i
1199 input onChange={(e) => setEditItems( editItems.map((x, i) => i === i
1216 input onChange={(e) => setEditDistributor(e.target.value)}
1221 button onClick={() => void saveDraft()}
1234 button onClick={() => setEditMode(false)}
1244 button onClick={() => void command("submit")}
1263 input onChange={(e) => setDecisionFile(e.target.files?.[0])}
1275 textarea onChange={(e) => setDecisionReason(e.target.value)}
1287 textarea onChange={(e) => setDecisionReason(e.target.value)}
1297 button onClick={() => void command("approve")}
1310 button onClick={() => void command("reject")}
1328 input onChange={(e) => setCommittedAt(e.target.value)}
1347 input onChange={(e) => setCommitFile(e.target.files?.[0])}
1355 button onClick={() => void command("commit")}
1389 button onClick={() => void reconcileDraft()}
1398 button onClick={() => { setPatchNeedsReview(false); setPatchBlocked(f
1421 button onClick={() => void downloadEvidence( selected.commitment_evid
1438 button onClick={() => void downloadEvidence( item.source_document_id!
1462 button onClick={() => void readApprovalEvidence(approval.id)}
```

### features/receiving/ReceiptPricingCostPanel.tsx

```text
Structure form@124 fieldset@142
State current@16 amount@17 reason@18 file@19 message@20 busy@21
Roles "status"@178
124 form onSubmit={(event) => void submit(event)}
145 input onChange={(event) => setAmount(event.target.value)}
155 input onChange={(event) => setReason(event.target.value)}
164 input onChange={(event) => setFile(event.target.files?.[0])}
171 button native
```

### features/receiving/ReceivingPanel.tsx

```text
Structure section@887 header@888 section@915 section@984 section@1035 form@1043 section@1110 form@1112 form@1143 form@1193 fieldset@1206 section@1313 ReceiptPricingCostPanel@1350 section@1462 form@1496 form@1553
State lots@113 receipts@114 lotsFailed@121 receiptsFailed@122 release@130 released@139 ledger@143 ledgerLot@144 ledgerFrom@145 ledgerTo@146 ledgerShown@147 poId@152 po@153 receiveDrafts@156 receivedAt@159 receiptId@162 receipt@163 lotId@166 lot@167 stagedEvidence@170 stageType@173 file@177 lineId@178 qcId@179 quantity@180 reason@181 notice@182 busy@183 pending@194
Roles "status"@899 "alert"@1503 "alert"@1541 "status"@1545
901 button onClick={() => void run(pending)}
917 button onClick={() => void refreshLists()}
945 button onClick={() => void loadLot(item.id)}
968 button onClick={() => void loadLedger(1, item.id)}
986 button onClick={() => void refreshLists()}
1014 button onClick={() => void loadReceipt(item.id)}
1043 form onSubmit={(event) => { event.preventDefault(); void loadLedger
1051 input onChange={(event) => setLedgerLot(event.target.value)}
1059 input onChange={(event) => setLedgerFrom(event.target.value)}
1067 input onChange={(event) => setLedgerTo(event.target.value)}
1073 button type="submit"
1099 button onClick={() => void loadLedger(ledgerShown.page + 1)}
1112 form onSubmit={lookupPO}
1115 input onChange={(event) => setPoId(event.target.value)}
1122 button native
1143 form onSubmit={stageEvidence}
1147 select onChange={(event) => { setStageType(event.target.value as Evid
1168 input onChange={(event) => { setFile(event.target.files?.[0] ?? null
1181 button native
1193 form onSubmit={submitReceipt}
1215 input onChange={(event) => setReceiveDrafts((current) => ({ ...curre
1229 input onChange={(event) => setReceiveDrafts((current) => ({ ...curre
1244 input onChange={(event) => setReceiveDrafts((current) => ({ ...curre
1260 input onChange={(event) => setReceiveDrafts((current) => ({ ...curre
1273 input onChange={(event) => setReceiveDrafts((current) => ({ ...curre
1292 input onChange={(event) => setReceivedAt(event.target.value)}
1299 button native
1323 select onChange={(event) => setLineId(event.target.value)}
1350 ReceiptPricingCostPanel onAuthorizationFailure={onAuthorizationFailure}
1367 input onChange={(event) => setQuantity(event.target.value)}
1381 input onChange={(event) => setReason(event.target.value)}
1389 button onClick={() => submitQC("reject")}
1406 button onClick={() => submitQC("block")}
1424 button onClick={() => submitQC("release")}
1484 button onClick={() => void beginRelease(lot.body.data.id, lot.etag ??
1496 form onSubmit={(event) => { event.preventDefault(); void confirmRel
1516 input onChange={(event) => setRelease({ ...release, reason: event.ta
1526 button type="submit"
1533 button onClick={() => setRelease(null)}
1553 form onSubmit={submitHold}
1556 input onChange={(event) => setQcId(event.target.value)}
1564 input onChange={(event) => setReason(event.target.value)}
1571 button native
```

### features/settings/DeliveryCoveragePanel.tsx

```text
Structure section@163
State countries@29 etag@30 status@31 error@32 busy@33
Roles "alert"@125 "status"@171 "alert"@172
177 input onChange={(event) => toggleCountry(country.code, event.target.
190 input onChange={(event) => toggleRegion( country.code, region.code,
209 button onClick={() => void save()}
```

### features/settings/StorefrontContentPanel.tsx

```text
Structure section@606 fieldset@622 fieldset@644 fieldset@732 fieldset@754 fieldset@770 fieldset@917 fieldset@949
State draft@304 etag@305 status@306 error@307 busy@308 skuCode@309
Roles "alert"@587 "note"@894 "note"@991 "alert"@1078 "alert"@1085 "status"@1089
601 input onChange={(event) => onChange(event.target.value)}
668 button onClick={() => moveTrust(index, -1)}
680 button onClick={() => moveTrust(index, 1)}
692 button onClick={() => { trustTouched.current = true; edit((current) =
713 button onClick={() => { trustTouched.current = true; edit((current) =
788 input onChange={(event) => edit((current) => ({ ...current, paymentO
811 input onChange={(event) => edit((current) => ({ ...current, paymentO
846 input onChange={(event) => { const file = event.target.files?.[0]; i
856 button onClick={() => edit((current) => ({ ...current, paymentOptions
876 input onChange={(event) => edit((current) => ({ ...current, paymentO
902 button onClick={() => void saveOption(option)}
926 textarea onChange={(event) => edit((current) => ({ ...current, refundPo
939 button onClick={() => void saveRefund()}
958 input onChange={() => void savePopular({ ...draft.popular, mode: "au
970 input onChange={() => void savePopular({ ...draft.popular, mode: "ma
1000 button onClick={() => { const next = [...draft.popular.skus]; [next[i
1019 button onClick={() => { const next = [...draft.popular.skus]; [next[i
1038 button onClick={() => void savePopular({ ...draft.popular, skus: draf
1061 input onChange={(event) => setSkuCode(event.target.value)}
1067 button onClick={() => void addSku()}
1091 button onClick={() => void save()}
```

### features/settings/TaxSettingPanel.tsx

```text
Structure section@162
State setting@31 label@32 rate@33 note@34 etag@35 status@36 error@37 busy@38
Roles "alert"@155 "status"@193 "status"@201 "status"@235 "status"@242 "alert"@244
175 input onChange={(event) => setLabel(event.target.value)}
184 input onChange={(event) => setRate(event.target.value)}
210 input onChange={(event) => setNote(event.target.value)}
226 button onClick={() => void save()}
```

### features/shipments/ShipmentsPanel.tsx

```text
Structure section@167 table@208 article@252
State query@43 hasMore@45 rows@46 selected@47 unbacked@48 error@49
Roles "alert"@169 "alert"@244
172 input onChange={(event) => setQuery({ ...query, order_number: event.
181 input onChange={(event) => setQuery({ ...query, carrier_code: event.
190 input onChange={(event) => setQuery({ ...query, from: event.target.v
198 input onChange={(event) => setQuery({ ...query, to: event.target.val
221 button onClick={() => void open(row)}
239 button onClick={more}
```

### features/stock/StockPanel.tsx

```text
Structure section@145 table@197
State rows@58 total@59 page@60 lastPage@61 search@62 error@64 loaded@65 busy@66 edgeHint@67
Roles "alert"@155
158 input onChange={(event) => { setSearch(event.target.value); searchRe
166 button onClick={() => void load(1)}
192 div onScroll={measureEdge}
237 button onClick={() => void load(page - 1)}
245 button onClick={() => void load(page + 1)}
```

### main.tsx

```text
Structure StrictMode@10 AppProviders@11 AppRouter@12
State props/context or static
Roles no explicit role

```
