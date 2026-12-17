# Component decisions

Ownership follows each independent app and source path. Definitions below use PascalCase TSX function declarations. Candidate tests reference the symbol or its filename. Confirm behavior through the corresponding journey before extraction. Inline controls and composition sites are indexed by line in each screen index.

|Pattern and evidence|Decision and responsibility|Regression|
|---|---|---|
|BrandLogo, ShopShell, StorefrontChrome, AdminNav|Extend app-specific navigation. Keep session state in providers|Links, locale, active route and grants|
|PopularRow and CatalogPage shared card styling|Reuse card vocabulary, consolidate duplicate image, price and fallback markup only with matching semantics|Axis-free SKU, long Arabic footer, unavailable item|
|App and IdentityPanel credential fields|Extend local field, label, error and submit presentation. Keep Firebase and TOTP controllers independent|Reauth, field association, pending|
|CatalogPage and OrdersPage paging, admin table controls|Extract local page controls where contracts agree. Keep filters and reads in feature|Back, bounds, selection, keyboard|
|CartPage and admin tables|Reuse each app's scroll wrapper and table semantics. Keep totals and row permissions visible|Zoom, keyboard, precision|
|CheckoutPage and ReceivingPanel intent feedback|Replace repeated status markup only after relevant blocker exits. Controllers own key, payload and reconciliation|Unknown outcome, retry, scope switch|
|Legacy notice, shop-empty, shop-paging, field-control and admin exceptions|Migrate per consumer. Remove rule only after zero references and contract checks|Class scanner, token parity, negative fixtures|

Specify each variant, size, enabled, hover, pressed, focus, disabled, pending, invalid, empty and resolved behavior where meaningful. Include AR/EN names, direction, theme, touch, keyboard, focus return and responsive constraints. Use existing Vite development entry for showcase in WEB-04. No shared runtime package.
## customer-web

|Owner and definition|Responsibility|Decision|Regression candidates|
|---|---|---|---|
|App.tsx:61|App|Retain controller, extract view|App.auth.integration, App.identity, App, AppProviders, checkoutRoute, navigation|
|app/providers/AppProviders.tsx:48|AppProviders|Reuse boundary|App.auth.integration, App, AppProviders, checkoutRoute, navigation|
|app/router/index.tsx:21|CheckoutRoute|Reuse boundary|journey test needed|
|app/router/index.tsx:25|OrdersRoute|Reuse boundary|journey test needed|
|app/router/index.tsx:29|OrderRoute|Reuse boundary|journey test needed|
|app/router/index.tsx:33|AppRouter|Reuse boundary|checkoutRoute, navigation|
|core/ui/BrandLogo.tsx:11|BrandLogo|Extend view|journey test needed|
|core/ui/ShopShell.tsx:21|Glyph|Extend view|journey test needed|
|core/ui/ShopShell.tsx:54|ShopShell|Extend view|journey test needed|
|core/ui/StorefrontChrome.tsx:18|StorefrontChrome|Extend view|StorefrontChrome|
|features/cart/CartPage.tsx:33|CartPage|Retain controller, extract view|CartPage|
|features/catalog/CatalogPage.tsx:31|CatalogPage|Retain controller, extract view|CatalogPage, navigation|
|features/catalog/HomePage.tsx:111|HomePage|Retain controller, extract view|HomePage|
|features/catalog/NotFoundPage.tsx:6|NotFoundPage|Retain controller, extract view|journey test needed|
|features/catalog/PopularRow.tsx:29|PopularRow|Extend view|PopularRow|
|features/catalog/ProductPage.tsx:27|ProductPage|Retain controller, extract view|ProductPage|
|features/checkout/CheckoutPage.tsx:51|CheckoutPage|Retain controller, extract view|CheckoutPage|
|features/checkout/Confirmation.tsx:27|Confirmation|Extend view|journey test needed|
|features/orders/OrderPage.tsx:17|OrderPage|Retain controller, extract view|OrderPage|
|features/orders/OrdersPage.tsx:36|OrdersPage|Retain controller, extract view|OrdersPage|

## admin-web

|Owner and definition|Responsibility|Decision|Regression candidates|
|---|---|---|---|
|App.tsx:9|App|Retain controller, extract view|App, CountsPanel, PurchaseOrderPanel|
|app/AdminNav.tsx:16|AdminNav|Extend view|AdminNav|
|app/IdentityPanel.tsx:56|IdentityPanel|Retain controller, extract view|routes, readRefusal, DraftCatalog, IdentityContinuity, IdentityPanel|
|app/providers/AdminSessionProvider.tsx:10|AdminSessionProvider|Reuse boundary|IdentityContinuity, IdentityPanel|
|app/providers/AppProviders.tsx:11|AppProviders|Reuse boundary|App|
|app/router/index.tsx:24|AppRouter|Reuse boundary|journey test needed|
|features/bundles/BundlesPanel.tsx:15|BundlesPanel|Retain controller, extract view|readRefusal, BundlesPanel|
|features/catalog/CatalogEvidencePanel.tsx:54|ImageThumb|Extend view|journey test needed|
|features/catalog/CatalogEvidencePanel.tsx:100|CatalogEvidencePanel|Retain controller, extract view|failureSentenceScan, DraftCatalog|
|features/catalog/CatalogPricePanel.tsx:13|CatalogPricePanel|Retain controller, extract view|SkuReviewPanels|
|features/catalog/DraftCatalog.tsx:27|ScrollTable|Extend view|journey test needed|
|features/catalog/DraftCatalog.tsx:85|DraftCatalog|Retain controller, extract view|App, readRefusal, DraftCatalog|
|features/catalog/SkuAxesPanel.tsx:61|SkuAxesPanel|Retain controller, extract view|readRefusal, SkuReviewPanels|
|features/catalog/SkuGroupSiblingsPanel.tsx:14|SkuGroupSiblingsPanel|Retain controller, extract view|SkuGroupSiblingsPanel|
|features/catalog/SkuPublicationPanel.tsx:16|SkuPublicationPanel|Retain controller, extract view|SkuPublicationPanel|
|features/codCollections/CodCollectionsPanel.tsx:26|CodCollectionsPanel|Retain controller, extract view|CodCollectionsPanel|
|features/costs/OperatingExpensesPanel.tsx:41|OperatingExpensesPanel|Retain controller, extract view|readRefusal, OperatingExpensesPanel|
|features/costs/ShipmentCostsPanel.tsx:29|ShipmentCostsPanel|Retain controller, extract view|readRefusal, ShipmentCostsPanel|
|features/counts/CountsPanel.tsx:15|CountsPanel|Retain controller, extract view|CountsPanel|
|features/identity/AuditEventsPanel.tsx:17|AuditEventsPanel|Retain controller, extract view|readRefusal, rawMoments, AuditEventsPanel|
|features/identity/SecurityReviewPanel.tsx:22|SecurityReviewPanel|Retain controller, extract view|readRefusal, SecurityReviewPanel|
|features/landedCosts/LandedCostsPanel.tsx:27|LandedCostsPanel|Retain controller, extract view|readRefusal, LandedCostsPanel|
|features/orders/OrdersPanel.tsx:85|OrdersPanel|Retain controller, extract view|readRefusal, OrdersPanel|
|features/picking/DispatchSeam.tsx:89|DispatchSeam|Retain controller, extract view|DispatchSeam|
|features/picking/PickingPanel.tsx:57|PickingPanel|Retain controller, extract view|readRefusal, PickingPanel|
|features/picking/PickingSeam.tsx:64|PickingSeam|Retain controller, extract view|readRefusal, PickingSeam|
|features/purchasing/DistributorPanel.tsx:55|DistributorPanel|Retain controller, extract view|readRefusal, DistributorPanel|
|features/purchasing/DistributorQuotePanel.tsx:33|DistributorQuotePanel|Retain controller, extract view|readRefusal, DistributorQuotePanel|
|features/purchasing/PurchaseOrderPanel.tsx:56|PurchaseOrderPanel|Retain controller, extract view|readRefusal, PurchaseOrderPanel|
|features/receiving/ReceiptPricingCostPanel.tsx:6|ReceiptPricingCostPanel|Retain controller, extract view|journey test needed|
|features/receiving/ReceivingPanel.tsx:64|ReceivingPanel|Retain controller, extract view|readRefusal, ReceivingPanel|
|features/settings/DeliveryCoveragePanel.tsx:17|DeliveryCoveragePanel|Retain controller, extract view|readRefusal, refusedSaves, settingsScreens|
|features/settings/StorefrontContentPanel.tsx:288|StorefrontContentPanel|Retain controller, extract view|readRefusal, refusedSaves, StorefrontContentPanel|
|features/settings/TaxSettingPanel.tsx:19|TaxSettingPanel|Retain controller, extract view|readRefusal, refusedSaves, noRawMoment, rawMoments, TaxSettingPanel|
|features/shipments/ShipmentsPanel.tsx:27|ShipmentsPanel|Retain controller, extract view|readRefusal, ShipmentsPanel|
|features/stock/StockPanel.tsx:42|StockPanel|Retain controller, extract view|readRefusal, StockPanel|
