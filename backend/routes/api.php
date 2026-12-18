<?php

use App\Cart\CartController;
use App\Catalog\CatalogEvidenceController;
use App\Catalog\DraftCatalogController;
use App\Catalog\PublicCatalogController;
use App\Catalog\SupplierController;
use App\Checkout\CheckoutController;
use App\Checkout\DeliveryAreasController;
use App\Checkout\StorefrontTextController as PublicStorefrontTextController;
use App\Identity\AdminIdentityController;
use App\Identity\AuditIdentityFailures;
use App\Identity\Customer\AuthenticateCustomer;
use App\Identity\Customer\CustomerIdentityController;
use App\Identity\Customer\ResolveFirebaseIdentity;
use App\Inventory\CountCommandController;
use App\Inventory\CountReadController;
use App\Inventory\LandedCostController;
use App\Inventory\ReceivingCommandController;
use App\Inventory\ReceivingReadController;
use App\Orders\AdminOrderController;
use App\Orders\CustomerOrderController;
use App\Payments\CodCollectionController;
use App\Picking\PickCommandController;
use App\Picking\PickReadController;
use App\Picking\ShipmentReadController;
use App\Pricing\BundleController;
use App\Pricing\CatalogPriceController;
use App\Pricing\ReceiptPricingCostController;
use App\Purchasing\DistributorController;
use App\Purchasing\DistributorQuoteController;
use App\Purchasing\ProcurementEvidenceController;
use App\Purchasing\PurchaseOrderController;
use App\Reports\CostController;
use App\Settings\DeliveryCoverageController;
use App\Settings\StorefrontTextController;
use App\Settings\TaxSettingController;
use App\Support\DevLoginPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

Route::get('supplier/submissions', SupplierController::class)->name('supplier.history');
Route::post('supplier/submissions', SupplierController::class)->name('supplier.submit');

Route::prefix('auth')->controller(CustomerIdentityController::class)->group(function (): void {
    Route::post('register', 'register')->middleware(ResolveFirebaseIdentity::class)->name('customer.register');
    Route::post('dev-login', 'devLogin')->name('customer.dev-login');
    Route::post('session', 'exchangeWebSession')->middleware(ResolveFirebaseIdentity::class)->name('customer.session.exchange');
    Route::delete('session', 'logout')->name('customer.session.logout');
    Route::post('identity-sync', 'synchronizeIdentity')->middleware(ResolveFirebaseIdentity::class)->name('customer.identity-sync');
});

// The cart works before there is an account: a visitor is known by the cart
// cookie, a customer by the session, and CartOwner decides which. Checkout and
// the order reads still need an identity, so they stay behind the guard below.
Route::middleware(AuthenticateCustomer::class.':optional')->controller(CartController::class)->group(function (): void {
    Route::get('cart', 'show')->name('F03-API-001');
    Route::post('cart', 'store')->name('F03-API-002');
    Route::put('cart/items/{skuId}', 'putItem')->whereNumber('skuId')->name('F03-API-003');
    Route::delete('cart/items/{skuId}', 'deleteItem')->whereNumber('skuId')->name('F03-API-004');
});

Route::middleware(AuthenticateCustomer::class)->group(function (): void {
    Route::get('me', [CustomerIdentityController::class, 'me'])->name('customer.me');
    Route::patch('me', [CustomerIdentityController::class, 'updateProfile'])->name('customer.me.update');
    Route::post('checkout/preview', [CheckoutController::class, 'preview'])->name('F03-API-007');
    Route::post('orders', [CheckoutController::class, 'place'])->name('F03-API-008');
    Route::get('orders', [CustomerOrderController::class, 'index'])->name('F04-API-001');
    Route::get('orders/{orderId}', [CustomerOrderController::class, 'show'])->whereNumber('orderId')->name('F04-API-002');
    Route::post('orders/{orderId}/payment-proof', [CheckoutController::class, 'uploadProof'])
        ->whereNumber('orderId')->name('F03-API-009');
    Route::post('orders/{orderId}/cancel', [CustomerOrderController::class, 'cancel'])
        ->whereNumber('orderId')->name('F04-API-004');
});

// Local only: the page the launcher opens. It answers 404 outside local and testing.
Route::get('dev/login', DevLoginPage::class)->name('dev.login');

// The country selector has to work before a customer signs in, and the answer
// carries no personal data: only the places the owner has switched on.
Route::get('checkout/delivery-areas', [DeliveryAreasController::class, 'index'])->name('F03-API-005');
Route::get('checkout/storefront-text', [PublicStorefrontTextController::class, 'show'])->name('F03-API-010');

// The catalogue a visitor browses before they have an account. Public by
// contract (flag P): buying is the only thing that needs an identity.
Route::prefix('catalog')->controller(PublicCatalogController::class)->group(function (): void {
    Route::get('categories', 'categories')->name('F02-API-001');
    Route::get('skus', 'skus')->name('F02-API-002');
    Route::get('skus/{id}', 'sku')->whereNumber('id')->name('F02-API-003');
    Route::get('products', 'products')->name('F02-API-027');
    Route::get('products/{id}', 'product')->whereNumber('id')->name('F02-API-028');
    Route::get('skus/{id}/images/{media}', 'image')->whereNumber('id')->whereNumber('media')
        ->name('F02-API-029');
    Route::get('facets', 'facets')->name('F02-API-030');
});

// The whole admin surface is registered in every environment. It used to sit behind the test runner, which meant no
// admin route existed in production at all - not the login, and not one screen behind it - so a panel that had passed
// every test could not be used by anybody. Each route enforces its own permission inside its controller. With admin
// identity unconfigured the group is not registered and the catch-all at the end of this file answers 503.
if (config('admin_identity.enabled')) {
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(AdminIdentityController::class)->group(function (): void {
        Route::post('auth/login', 'login')->name('F14-API-001');
        Route::post('auth/logout', 'logout')->name('F14-API-002');
        Route::get('me', 'me')->name('F14-API-003');
        Route::post('auth/mfa/challenges', 'challenge')->name('F14-API-004');
        Route::post('auth/mfa/challenges/{id}/verify', 'verify')->name('F14-API-005');
        Route::post('auth/mfa/enrollment/start', 'startEnrollment')->name('F14-API-025');
        Route::post('auth/mfa/enrollment', 'enrollment')->name('F14-API-006');
        Route::post('auth/activate', 'activate')->name('F14-API-028');
        Route::post('auth/recovery', 'recover')->name('F14-API-031');
        Route::post('auth/recovery-codes/rotate', 'rotateRecovery')->name('F14-API-032');
        Route::post('auth/password/change', 'changePassword')->name('F14-API-033');
        Route::get('users', 'staffList')->name('F14-API-007');
        Route::post('users', 'createStaff')->name('F14-API-009');
        Route::get('users/{id}', 'staffDetail')->name('F14-API-008');
        Route::patch('users/{id}', 'updateStaffName')->name('F14-API-010');
        Route::get('roles', 'roleList')->name('F14-API-012');
        Route::patch('roles/{id}', 'updateRole')->name('F14-API-044');
        Route::post('users/{id}/disable', 'disable')->name('F14-API-011');
        Route::post('users/{id}/activation-code', 'issueActivation')->name('F14-API-026');
        Route::delete('users/{id}/activation-code', 'revokeActivation')->name('F14-API-027');
        Route::post('users/{id}/recovery-authorizations', 'issueRecovery')->name('F14-API-029');
        Route::delete('users/{id}/recovery-authorizations/current', 'revokeRecovery')->name('F14-API-030');
        Route::get('audit-events', 'auditList')->name('F14-API-014');
        Route::get('audit-events/{id}', 'auditDetail')->name('F14-API-015');
        Route::get('security-reviews', 'securityReviewList')->name('F14-API-018');
        Route::get('security-reviews/{id}', 'securityReviewDetail')->name('F14-API-019');
        Route::post('security-reviews', 'createSecurityReview')->name('F14-API-020');
        Route::post('security-reviews/{id}/complete', 'completeSecurityReview')->name('F14-API-021');
        // F14-API-013 remains gated for unresolved grant mappings.
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(DraftCatalogController::class)->group(function (): void {
        Route::get('supplier-accounts', 'supplierAccounts')->name('supplier.accounts');
        Route::post('supplier-accounts', 'issueSupplier')->name('supplier.issue');
        Route::post('supplier-accounts/{id}/revoke', 'revokeSupplier')->whereNumber('id')->name('supplier.revoke');
        Route::get('supplier-submissions', 'submissions')->name('supplier.inbox');
        Route::post('supplier-submissions/{id}/decline', 'decline')->whereNumber('id')->name('supplier.decline');
        Route::get('categories', 'categories')->name('F02-API-007');
        Route::get('categories/{id}', 'categoryDetail')->name('F02-API-008');
        Route::post('categories', 'createCategory')->name('F02-API-009');
        Route::patch('categories/{id}', 'updateCategory')->name('F02-API-010');
        Route::get('skus', 'skus')->name('F02-API-011');
        Route::get('skus/{id}', 'skuDetail')->name('F02-API-012');
        Route::post('skus', 'createSku')->name('F02-API-013');
        Route::patch('skus/{id}', 'updateSku')->name('F02-API-014');
        Route::post('skus/{id}/submit-review', 'submitReview')->name('F02-API-015');
        Route::post('skus/{id}/publish', 'publish')->name('F02-API-016');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(CatalogEvidenceController::class)->group(function (): void {
        Route::post('documents', 'uploadEvidence')->name('F14-API-022');
        Route::get('documents/{id}/download', 'downloadEvidence')->name('F14-API-024');
        Route::get('documents/{id}', 'evidenceDetail')->name('F14-API-023');
        Route::post('skus/{id}/documents', 'attachEvidence')->name('F02-API-018');
        Route::post('skus/{id}/media', 'uploadMedia')->name('F02-API-020');
        Route::delete('skus/{id}/media/{media_id}', 'unlinkMedia')->name('F02-API-021');
        Route::get('skus/{id}/media/{media_id}/preview', 'preview')->name('F02-API-026');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(AdminOrderController::class)->group(function (): void {
        Route::get('orders', 'index')->name('F04-API-010');
        Route::get('orders/{id}', 'show')->whereNumber('id')->name('F04-API-011');
        Route::post('orders/{id}/cancel', 'cancel')->whereNumber('id')->name('F04-API-012');
        Route::post('orders/{id}/confirm', 'confirm')->whereNumber('id')->name('F04-API-020');
        Route::get('orders/{id}/payment-proof/content', 'proof')->whereNumber('id')->name('F04-API-021');
        Route::post('orders/{id}/mark-collected', 'markCollected')->whereNumber('id')->name('F04-API-022');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(StorefrontTextController::class)->group(function (): void {
        Route::get('settings/storefront-text', 'show')->name('F14-API-041');
        Route::patch('settings/storefront-text', 'update')->name('F14-API-042');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(DeliveryCoverageController::class)->group(function (): void {
        Route::get('delivery-coverage', 'show')->name('F14-API-039');
        Route::put('delivery-coverage', 'update')->name('F14-API-040');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->group(function (): void {
        Route::patch('skus/{id}/price', [CatalogPriceController::class, 'update'])
            ->where('id', '[0-9A-HJKMNP-TV-Z]{26}')->name('F02-API-031');
        Route::patch('receipt-lines/{id}/pricing-cost', [ReceiptPricingCostController::class, 'update'])
            ->whereNumber('id')->name('F02-API-032');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(TaxSettingController::class)->group(function (): void {
        Route::get('settings/tax', 'show')->name('F14-API-037');
        Route::patch('settings/tax', 'update')->name('F14-API-038');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(BundleController::class)->group(function (): void {
        Route::get('bundles', 'index')->name('F10-API-008');
        Route::get('bundles/{id}', 'show')->whereNumber('id')->name('F10-API-009');
        Route::post('bundles', 'store')->name('F10-API-010');
        Route::patch('bundles/{id}', 'update')->whereNumber('id')->name('F10-API-011');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(DistributorController::class)->group(function (): void {
        Route::get('distributors', 'index')->name('F07-API-001');
        Route::get('distributors/{id}', 'show')->name('F07-API-002');
        Route::post('distributors', 'store')->name('F07-API-003');
        Route::patch('distributors/{id}', 'update')->name('F07-API-004');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(ProcurementEvidenceController::class)->group(function (): void {
        Route::post('procurement-evidence/staging', 'stage')->name('F14-API-034');
        Route::get('procurement-evidence/staging/{opaqueHandle}', 'metadata')->name('F14-API-035');
        Route::get('procurement-evidence/{evidenceId}/content', 'content')->name('F14-API-036');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(ReceivingReadController::class)->group(function (): void {
        Route::get('inventory/lots', 'lots')->name('F06-API-001');
        Route::get('stock-movements', 'movements')->name('F06-API-003');
        Route::get('inventory/lots/{id}', 'lot')->whereNumber('id')->name('F06-API-002');
        Route::get('inventory/stock', 'stock')->name('F06-API-025');
        Route::get('receipts', 'receipts')->name('F06-API-004');
        Route::get('receipts/{id}', 'receipt')->whereNumber('id')->name('F06-API-005');
        Route::get('receiving/purchase-orders/{id}', 'purchaseOrder')->whereNumber('id')->name('F06-API-023');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(PickReadController::class)->group(function (): void {
        Route::get('picks', 'index')->name('F05-API-001');
        Route::get('picks/{id}', 'show')->whereNumber('id')->name('F05-API-002');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(ShipmentReadController::class)->group(function (): void {
        Route::get('shipments', 'index')->name('F05-API-010');
        Route::get('shipments/{id}', 'show')->whereNumber('id')->name('F05-API-011');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(CostController::class)->group(function (): void {
        Route::get('shipment-costs', 'shipmentCostIndex')->name('F11-API-005');
        Route::post('shipment-costs', 'shipmentCostStore')->name('F11-API-006');
        Route::get('operating-expenses', 'expenseIndex')->name('F11-API-007');
        Route::post('operating-expenses', 'expenseStore')->name('F11-API-008');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(CodCollectionController::class)->group(function (): void {
        Route::get('cod-collections', 'index')->name('F08-API-004');
        Route::get('cod-collections/{id}', 'show')->whereNumber('id')->name('F08-API-005');
        Route::post('cod-collections', 'store')->name('F08-API-006');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(PickCommandController::class)->group(function (): void {
        Route::post('picks', 'store')->name('F05-API-003');
        Route::post('picks/{id}/exceptions', 'recordException')->whereNumber('id')->name('F05-API-004');
        Route::post('picks/{id}/reversals', 'recordReversal')->whereNumber('id')->name('F05-API-005');
        Route::post('picks/{id}/allocations', 'recordAllocation')->whereNumber('id')->name('F05-API-006');
        Route::post('picks/{id}/pack', 'recordPack')->whereNumber('id')->name('F05-API-007');
        Route::post('picks/{id}/validate', 'recordValidate')->whereNumber('id')->name('F05-API-008');
        Route::post('orders/{id}/dispatch', 'dispatch')->whereNumber('id')->name('F05-API-009');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(ReceivingCommandController::class)->group(function (): void {
        Route::post('receipts', 'receive')->name('F06-API-006');
        Route::post('receipts/{id}/qc', 'inspect')->whereNumber('id')->name('F06-API-007');
        Route::post('inventory/lots/{id}/block', 'blockLot')->whereNumber('id')->name('F06-API-008');
        Route::post('inventory/lots/{id}/unblock', 'unblockLot')->whereNumber('id')->name('F06-API-009');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(CountCommandController::class)->group(function (): void {
        Route::post('stock-counts', 'create')->name('F06-API-012');
        Route::post('stock-counts/{id}/recount', 'recount')->whereNumber('id')->name('F06-API-013');
        Route::post('stock-counts/{id}/submit', 'submit')->whereNumber('id')->name('F06-API-014');
        Route::post('stock-counts/{id}/close', 'close')->whereNumber('id')->name('F06-API-015');
        Route::post('stock-counts/{id}/adjustments', 'requestAdjustment')->whereNumber('id')->name('F06-API-018');
        Route::post('stock-adjustments/{id}/approve', 'approveAdjustment')->whereNumber('id')->name('F06-API-019');
        Route::post('stock-adjustments/{id}/reject', 'rejectAdjustment')->whereNumber('id')->name('F06-API-020');
        Route::post('stock-counts/{id}/lines/{lineId}/dispute', 'raiseDispute')->whereNumber('id')->whereNumber('lineId')->name('F06-API-021');
        Route::post('stock-count-lines/{lineId}/dispute/resolve', 'resolveDispute')->whereNumber('lineId')->name('F06-API-022');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(CountReadController::class)->group(function (): void {
        Route::get('stock-counts', 'counts')->name('F06-API-010');
        Route::get('stock-counts/{id}', 'count')->whereNumber('id')->name('F06-API-011');
        Route::get('stock-adjustments', 'adjustments')->name('F06-API-016');
        Route::get('stock-adjustments/{id}', 'adjustment')->whereNumber('id')->name('F06-API-017');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(LandedCostController::class)->group(function (): void {
        Route::get('landed-costs', 'index')->name('F07-API-018');
        Route::post('landed-costs', 'store')->name('F07-API-019');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(DistributorQuoteController::class)->group(function (): void {
        Route::get('distributor-quotes/compare', 'compare')->name('F07-API-009');
        Route::get('distributor-quotes', 'index')->name('F07-API-006');
        Route::post('distributor-quotes', 'store')->name('F07-API-008');
        Route::get('distributor-quotes/{id}', 'show')->name('F07-API-007');
    });
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(PurchaseOrderController::class)->group(function (): void {
        Route::get('purchase-orders', 'index')->name('F07-API-010');
        Route::get('purchase-orders/{id}', 'show')->whereNumber('id')->name('F07-API-011');
        Route::post('purchase-orders', 'store')->name('F07-API-012');
        Route::patch('purchase-orders/{id}', 'update')->whereNumber('id')->name('F07-API-013');
        Route::post('purchase-orders/{id}/submit', 'submit')->whereNumber('id')->name('F07-API-014');
        Route::post('purchase-orders/{id}/approve', 'approve')->whereNumber('id')->name('F07-API-015');
        Route::post('purchase-orders/{id}/reject', 'reject')->whereNumber('id')->name('F07-API-016');
        Route::post('purchase-orders/{id}/commit', 'commit')->whereNumber('id')->name('F07-API-017');
        Route::get('approvals', 'approvalIndex')->name('F14-API-016');
        Route::get('approvals/{approvalId}', 'approvalShow')->whereNumber('approvalId')->name('F14-API-017');
    });
}

// With admin identity unconfigured the group above is not registered, and an /admin request would 404 as if the panel
// did not exist. This answers it with a 503 that says what is missing, so an operator sees a configuration problem
// instead of a wrong address.
if (! config('admin_identity.enabled')) {
    Route::any('admin/{any?}', static function (): JsonResponse {
        // Logged here rather than at boot: this is the request that found the panel closed, so the line names what an
        // operator actually tried, and it appears once per admin request instead of once per process.
        Log::error('Admin surface closed: admin identity is not configured.', ['path' => request()->path()]);

        return response()->json(['status' => false, 'message' => 'The admin surface is not configured on this deployment.',
            'code' => 'ADMIN_SURFACE_CLOSED', 'data' => null], 503)->header('Cache-Control', 'no-store');
    })->where('any', '.*');
}

// The dev login mints a session without a password, so it is registered for the test runner and nowhere else: a local
// run has no admin dev-login route at all. The handler repeats the gate, which is what a second call site inherits.
if (app()->environment('testing') && config('admin_identity.enabled')) {
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(AdminIdentityController::class)->group(function (): void {
        Route::post('auth/dev-login', 'devLogin')->name('admin.dev-login');
    });
}
