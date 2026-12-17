# Customer work index

Baseline paths from customer-web/src/app/router/index.tsx:37–48. Public browsing → cart → authenticated checkout → orders. Account can interrupt and resume purchase. Keep public links and distinguish a missing product from a failed read. CW numbers identify design units within the route, not new pages.

|CW|Entry and sequence|Requirement family and adapter lookup|Preserve and verify|
|---|---|---|---|
|01–07|All routes → logo, header search, categories, account, cart, phone tabs, footer|ShopShell, StorefrontChrome, BrandLogo • F01–03|Return focus to trigger, keep cart count and location across language changes|
|08–11|/ → hero, code form, speciality links, PopularRow|HomePage, catalog • F02|Valid SKU adds once, invalid code stays editable, row feedback identifies product|
|12–15|/catalogue → speciality and brand, search, stock and sort, page and size|CatalogPage, catalog • F02|Restore results and scroll on return, differentiate no matches and unavailable catalogue|
|16–18|/product/:id → media, variant and unit, quantity and add|ProductPage, catalog + cart • F02–03|Respect returned axes including none, show price and availability for selected item|
|19–25|/account → login, registration and completion, verification, reset, reauthentication, provider linking, email/mobile changes|App + AppProviders • F01|Firebase continuity, cancel/conflict, session epoch and return to intended destination|
|26–28|/cart → lines, edit or remove, totals and checkout|CartPage, cart • F03|Server totals, stock conflicts and authentication continuity|
|29–36|/checkout → address, area, delivery, payment, preview, place, proof, confirmation|CheckoutRoute, CheckoutPage, Confirmation • F03|Invalidate changed quote, preserve original intent, recover unknown result, no extra confirmation|
|37–41|/orders → list and paging → /orders/:orderId → detail and status, return, * fallback|OrdersPage, OrderPage, NotFoundPage • orders|Isolate owner data, recover deep links and empty history|

Use DATA_UX_MATRIX by source adapter for exact operation IDs. Existing unprefixed links are baseline. Localized equivalents need parity checks before rollout.

## Source map

36 production TS/TSX modules, 20 named function components and 117 interactive JSX sites. Paths relative to customer-web/src/. Numbers identify lines at the baseline. Handler excerpts locate nested actions including callbacks. Maps count source sites once regardless of record count. Roles and local state are evidence for review, not proof of complete state handling.

### App.tsx

```text
Structure header@707 BrandLogo@711 Link@714 main@731 section@734 section@743 section@749 section@762 section@797 section@852 form@892
State mode@75 email@76 password@77 mobile@78 displayName@79 identityPassword@80 newEmail@81 notice@82 busy@83 pendingUser@84
Roles "status"@735 "status"@846 "heading"@856 "status"@872 "status"@1008 "status"@1013 "alert"@1018 "alert"@1022
714 Link to="/"
720 select onChange={(event) => void i18n.changeLanguage(event.target.val
770 input onChange={(event) => setIdentityPassword(event.target.value) }
781 button onClick={() => void linkGoogle()}
787 button onClick={() => void linkPassword()}
805 input onChange={(event) => setNewEmail(event.target.value)}
812 button onClick={() => void requestEmailChange()}
822 input onChange={(event) => setMobile(event.target.value)}
829 button onClick={() => void updateMobile()}
838 button onClick={() => void logout()}
878 button onClick={() => setMode("login")}
884 button onClick={() => setMode("register")}
892 form onSubmit={(event) => void submit(event)}
899 input onChange={(event) => setEmail(event.target.value)}
912 input onChange={(event) => setPassword(event.target.value)}
934 input onChange={(event) => setMobile(event.target.value)}
945 input onChange={(event) => setDisplayName(event.target.value)}
953 button native
969 button onClick={() => void google()}
976 button onClick={() => void resetPassword()}
986 button onClick={() => void sendEmailVerification(pendingUser, emailAc
998 button onClick={() => { setMode("login"); setPendingUser(null); }}
1027 button onClick={() => void auth.signOut()}
```

### app/providers/AppProviders.tsx

```text
Structure I18nextProvider@144 AuthContext.Provider@145 QueryClientProvider@146
State queryClient]@49 state@65
Roles no explicit role

```

### app/router/index.tsx

```text
Structure CheckoutPage@22 OrdersPage@26 OrderPage@30 BrowserRouter@35 Routes@36 Route@37 HomePage@37 Route@38 CatalogPage@38 Route@39 ProductPage@41 Route@43 CartPage@43 Route@44 CheckoutRoute@44 Route@45 OrdersRoute@45 Route@46 OrderRoute@46 Route@47 App@47 Route@48 NotFoundPage@48
State props/context or static
Roles no explicit role
37 HomePage onAddToCart={addToCart}
41 ProductPage onAddToCart={addToCart}
```

### core/ui/BrandLogo.tsx

```text
Structure entry or leaf
State missing@19
Roles no explicit role
29 img onError={() => setMissing(true)}
```

### core/ui/ShopShell.tsx

```text
Structure header@130 Link@132 BrandLogo@135 form@138 Link@165 Glyph@170 Link@173 Glyph@178 Link@181 Glyph@186 Link@189 Glyph@194 nav@203 Link@205 Link@214 main@228 footer@230 BrandLogo@234 nav@249 Link@253 Link@259 nav@266 Link@270 nav@298 Link@299 Glyph@300 Link@303 Glyph@304 Link@307 Glyph@311 Link@314 Glyph@318
State term@76
Roles "search"@138
114 select onChange={(event) => void i18n.changeLanguage(event.target.val
132 Link to="/"
138 form onSubmit={(event) => { event.preventDefault(); const trimmed =
151 input onChange={(event) => setTerm(event.target.value)}
160 button type="submit"
165 Link to="/catalogue"
173 Link to="/orders"
181 Link to="/account"
189 Link to="/cart"
205 Link to="/catalogue"
214 Link to={`/catalogue?category_id=${row.id}`}
253 Link to="/catalogue"
259 Link to={`/catalogue?category_id=${row.id}`}
270 Link to="/orders"
276 a href={`tel:${topbar.phone}`}
299 Link to="/"
303 Link to="/catalogue"
307 Link to="/cart"
314 Link to="/account"
```

### core/ui/StorefrontChrome.tsx

```text
Structure ShopShell@43
State text@20 categories@21
Roles no explicit role

```

### features/cart/CartPage.tsx

```text
Structure StorefrontChrome@164 Link@200 section@218 article@224 section@351 Link@370 Link@373
State cart@41 etag@42 skus@43 error@44 notice@45 busy@46 retry@49
Roles "status"@166 "alert"@169
173 button onClick={() => { const repeat = retry; setRetry(null); void re
200 Link to="/catalogue"
272 button onClick={() => void setQuantity(item.sku_id, item.quantity, tr
286 button onClick={() => void setQuantity(item.sku_id, item.quantity - 1
300 button onClick={() => void setQuantity(item.sku_id, item.quantity + 1
328 button onClick={() => void remove(item.sku_id)}
370 Link to="/checkout"
373 Link to="/catalogue"
```

### features/catalog/CatalogPage.tsx

```text
Structure StorefrontChrome@146 section@150 section@177 section@214 aside@239 Link@365 Link@412
State categories@39 railTruncated@40 products@41 pagination@42 error@43 search@55 inStock@56 sort@57 page@60 perPage@61
Roles "alert"@297
167 a href="#catalogue"
183 button onClick={() => change(() => setCategory(""))}
194 button onClick={() => change(() => setCategory(row.id))}
224 button onClick={() => change(() => setSearch(brand))}
243 input onChange={(event) => change(() => setSearch(event.target.value
253 select onChange={(event) => change(() => setSort(event.target.value a
271 select onChange={(event) => change(() => setPerPage(Number(event.targ
284 input onChange={(event) => change(() => setInStock(event.target.chec
365 Link to={`/product/${row.id}`}
412 Link to={`/product/${row.id}`}
423 button type="button"
440 button onClick={() => goToPage(pagination.current_page - 1)}
454 button onClick={() => goToPage(pagination.current_page + 1)}
```

### features/catalog/HomePage.tsx

```text
Structure StorefrontChrome@233 section@240 Link@258 form@289 section@383 Link@396 Link@402 section@427 PopularRow@449
State text@119 categories@120 counts@121 error@122 rows@123 rowState@126
Roles "alert"@347 "alert"@352 "alert"@357 "status"@364
258 Link to="/catalogue"
262 a href="#quick-order"
289 form onSubmit={(event) => { event.preventDefault(); void addByCode(
297 input onChange={(event) => setRow(index, { code: event.target.value
308 button onClick={() => setRow(index, { quantity: step(row.quantity, -1
322 button onClick={() => setRow(index, { quantity: step(row.quantity, 1)
336 button type="submit"
396 Link to="/catalogue"
402 Link to={`/catalogue?category_id=${row.id}`}
449 PopularRow onAddToCart={onAddToCart}
```

### features/catalog/NotFoundPage.tsx

```text
Structure StorefrontChrome@10 Link@19
State props/context or static
Roles no explicit role
19 Link to="/"
```

### features/catalog/PopularRow.tsx

```text
Structure section@113 Link@124 article@130
State state@39
Roles no explicit role
124 Link to="/catalogue"
160 button onClick={() => void add(card)}
```

### features/catalog/ProductPage.tsx

```text
Structure StorefrontChrome@98 Link@107 StorefrontChrome@116 StorefrontChrome@175 nav@176 Link@180 fieldset@280 Link@403
State product@37 error@38 selection@39 adding@40 added@41 activeImage@44 quantity@45 copied@46
Roles "alert"@99 "status"@401
107 Link to="/catalogue"
180 Link to="/catalogue"
213 button onClick={() => setActiveImage(index)}
291 button onClick={() => choose(axis.code, entry.key)}
321 button onClick={() => { void navigator.clipboard ?.writeText(selected
356 button onClick={() => setQuantity((current) => Math.max(1, current -
369 button onClick={() => setQuantity((current) => current + 1)}
377 button onClick={() => { if (selected === undefined) return; setAdding
403 Link to="/cart"
```

### features/checkout/CheckoutPage.tsx

```text
Structure StorefrontChrome@344 Confirmation@345 StorefrontChrome@365 section@369 section@446 section@494 section@568 Link@624 Link@661
State address@56 areas@57 cart@58 cartFailed@61 names@62 options@63 optionCode@64 preview@65 placed@66 proof@67 file@68 busy@69 error@70
Roles "status"@437 "status"@455 "alert"@505 "status"@594 "alert"@617 "status"@645
345 Confirmation onFile={setFile} onUpload={() => void upload()}
379 input onChange={(event) => change("recipient_name", event.target.val
389 input onChange={(event) => change("mobile", event.target.value)}
398 input onChange={(event) => change("street_details", event.target.val
408 select onChange={(event) => change("region_code", event.target.value)
427 input onChange={(event) => change("delivery_notes", event.target.val
464 input onChange={() => { setOptionCode(option.code); setPreview(null)
603 button onClick={() => void place()}
624 Link to="/catalogue"
635 button onClick={() => void review()}
661 Link to="/account?next=%2Fcheckout"
```

### features/checkout/Confirmation.tsx

```text
Structure section@70 Link@89 Link@92 section@98 section@117 Link@132 section@137 section@207 Link@217
State props/context or static
Roles "status"@162 "alert"@202
89 Link to={orderLink}
92 Link to="/"
132 Link to={orderLink}
172 input onChange={(event) => onFile(event.target.files?.[0] ?? null) }
180 button onClick={onUpload}
217 Link to="/orders"
```

### features/orders/OrderPage.tsx

```text
Structure StorefrontChrome@60 Link@72 Link@103 Link@117 table@131 section@172 Link@199
State order@23 state@26 attempt@29
Roles "alert"@90
72 Link to="/account?next=%2Forders"
96 button onClick={() => setAttempt((current) => current + 1)}
103 Link to="/orders"
117 Link to="/orders"
199 Link to="/orders"
```

### features/orders/OrdersPage.tsx

```text
Structure StorefrontChrome@69 Link@74 Link@105 Link@119 table@130 Link@144
State page@41 orders@42 lastPage@43 state@46 attempt@47
Roles "alert"@92
74 Link to="/account?next=%2Forders"
98 button onClick={() => setAttempt((current) => current + 1)}
105 Link to="/"
119 Link to="/catalogue"
144 Link to={`/orders/${order.id}`}
167 button onClick={() => setPage((current) => Math.max(1, current - 1))}
178 button onClick={() => setPage((current) => current + 1)}
```

### main.tsx

```text
Structure StrictMode@10 AppProviders@11 AppRouter@12
State props/context or static
Roles no explicit role

```
