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
        abort_unless($request->query->all() === [], 400);

        return response()->json(['status' => true, 'message' => '', 'data' => StorefrontTextProjection::customer()], 200)
            ->header('Cache-Control', 'no-store');
    }
}
