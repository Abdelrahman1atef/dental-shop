<?php

namespace App\Settings;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F14-API-041/042, the storefront text he writes for the customer.
 *
 * One PATCH carries either one payment option or the refund policy, never both,
 * under the current ETag. These are the words the customer reads, so each write
 * is audited and versioned.
 */
final class StorefrontTextController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F03-STOREFRONT-TEXT-READ'];

    private const WRITE = ['PERM-F03-STOREFRONT-TEXT-WRITE'];

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly StorefrontTextService $text,
    ) {}

    public function show(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);

        return DB::transaction(function () use ($request): Response {
            $this->authorization->authorize($request, 'F14-API-041', self::READ);

            return $this->success(StorefrontTextProjection::admin())
                ->header('ETag', StorefrontTextProjection::etag())
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function update(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 16384);
        [$user] = $this->authorization->authorize($request, 'F14-API-042', self::WRITE);
        $etags = $request->headers->all('If-Match');
        if ($etags === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etags) !== 1 || ! is_string($etags[0]) || ! preg_match('/\A"sf-[0-9a-f]{16}"\z/', $etags[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $this->apply($body, $etags[0], (string) $user->id, $request->attributes->get('requestId'));

        return $this->success(StorefrontTextProjection::admin())
            ->header('ETag', StorefrontTextProjection::etag())
            ->header('Cache-Control', 'no-store');
    }

    private function apply(array $body, string $etag, string $actorId, ?string $correlationId): void
    {
        abort_unless(array_diff(array_keys($body), ['payment_option', 'refund_policy']) === [], 422);
        abort_unless(array_key_exists('payment_option', $body) !== array_key_exists('refund_policy', $body), 422);

        if (array_key_exists('refund_policy', $body)) {
            $text = $body['refund_policy'];
            abort_unless(is_string($text) && mb_strlen($text) <= 8000 && $text === trim($text), 422);
            $this->text->updateRefundPolicy($text, $etag, $actorId, $correlationId);

            return;
        }

        $option = $body['payment_option'];
        abort_unless(is_array($option), 422);
        abort_unless(array_diff(array_keys($option), ['code', 'destination', 'instructions', 'is_enabled', 'sort_order']) === [], 422);
        abort_unless(is_string($option['code'] ?? null) && preg_match('/\A[a-z_]{1,40}\z/', $option['code']), 422);
        $destination = $this->nullableText($option['destination'] ?? null, 180);
        $instructions = $this->nullableText($option['instructions'] ?? null, 1000);
        $enabled = $option['is_enabled'] ?? null;
        abort_unless(is_bool($enabled), 422);
        $order = $option['sort_order'] ?? 0;
        abort_unless(is_int($order) && $order >= 0 && $order <= 65535, 422);
        // A destination-only option cannot be switched on without one: the
        // customer would read a transfer instruction with nowhere to send it.
        abort_if($enabled && $destination === null && $this->requiresDestination($option['code']), 422);

        $this->text->updatePaymentOption($option['code'], ['destination' => $destination,
            'instructions' => $instructions, 'is_enabled' => $enabled, 'sort_order' => $order],
            $etag, $actorId, $correlationId);
    }

    private function requiresDestination(string $code): bool
    {
        return (bool) DB::table('payment_options')->where('code', $code)->value('requires_destination');
    }

    private function nullableText(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        abort_unless(is_string($value) && mb_strlen($value) <= $max && $value === trim($value), 422);

        return $value;
    }

    private function jsonBoundary(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
