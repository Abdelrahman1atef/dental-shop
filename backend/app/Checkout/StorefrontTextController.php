<?php

namespace App\Checkout;

use App\Settings\StorefrontTextProjection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F03-API-010, the words the customer reads before paying: the payment options
 * he filled in and the refund policy.
 *
 * Public for the same reason as the delivery areas: the customer reads the
 * transfer destination and the refund terms before signing in, and nothing in
 * the answer is personal data. An option with no destination is absent.
 */
final class StorefrontTextController
{
    public function show(Request $request): Response
    {
        $all = $request->query->all();
        abort_unless(array_diff(array_keys($all), ['locale']) === [], 400);
        $locale = $all['locale'] ?? 'ar';
        abort_unless(is_string($locale) && in_array($locale, ['ar', 'en'], true), 422);

        // Cacheable for the same sixty seconds the admin read reports, so a change he makes appears within a
        // minute and a first paint does not wait on this call every time.
        return response()->json(['status' => true, 'message' => '',
            'data' => StorefrontTextProjection::customer($locale)], 200)
            ->header('ETag', StorefrontTextProjection::etag())
            ->header('Cache-Control', 'public, max-age='.StorefrontTextProjection::PUBLIC_CACHE_SECONDS);
    }
}
