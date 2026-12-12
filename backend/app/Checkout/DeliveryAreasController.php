<?php

namespace App\Checkout;

use App\Settings\DeliveryCoverageProjection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F03-API-005, the delivery areas a customer may choose from.
 *
 * Only what the owner has switched on: a country or region that is off is not
 * returned at all, so it cannot be picked and cannot be reached by URL either.
 * Empty is an answer here, never fake coverage.
 */
final class DeliveryAreasController
{
    public function index(Request $request): Response
    {
        abort_unless($request->query->all() === [], 400);

        // The approved row's response is DeliveryArea[], so the array is the
        // data itself rather than an object wrapping it.
        return response()->json(['status' => true, 'message' => '',
            'data' => DeliveryCoverageProjection::customerAreas()], 200)
            ->header('Cache-Control', 'no-store');
    }
}
