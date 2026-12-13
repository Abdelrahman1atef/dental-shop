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
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $locale = $this->locale($request);

        return DB::transaction(function () use ($request, $locale): Response {
            $this->authorization->authorize($request, 'F14-API-041', self::READ);

            return $this->success(StorefrontTextProjection::admin($locale))
                ->header('ETag', StorefrontTextProjection::etag())
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    /**
     * `?locale=ar|en`, defaulting to Arabic, which is the shop's first language.
     *
     * The tag covers both locales, so one screen cannot overwrite the other's blocks with a tag it read
     * before that write landed.
     */
    private function locale(Request $request): string
    {
        $all = $request->query->all();
        abort_unless(array_diff(array_keys($all), ['locale']) === [], 400);
        $locale = $all['locale'] ?? 'ar';
        abort_unless(is_string($locale) && in_array($locale, ['ar', 'en'], true), 422);

        return $locale;
    }

    public function update(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 16384);
        [$user] = $this->authorization->authorize($request, 'F14-API-042', self::WRITE);
        // These are the words the customer reads: the permission alone does not
        // make a staff account the owner. The tax setting follows the same rule.
        abort_unless($this->identity()->owner($user), 403);
        $etags = $request->headers->all('If-Match');
        if ($etags === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etags) !== 1 || ! is_string($etags[0]) || ! preg_match('/\A"sf-[0-9a-f]{16}"\z/', $etags[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $this->apply($body, $etags[0], (string) $user->id, $request->attributes->get('requestId'));

        return $this->success(StorefrontTextProjection::admin($this->locale($request)))
            ->header('ETag', StorefrontTextProjection::etag())
            ->header('Cache-Control', 'no-store');
    }

    private function apply(array $body, string $etag, string $actorId, ?string $correlationId): void
    {
        abort_unless(array_diff(array_keys($body), ['payment_option', 'refund_policy', 'content', 'locale', 'popular']) === [], 422);
        $variants = (int) array_key_exists('payment_option', $body) + (int) array_key_exists('refund_policy', $body)
            + (int) array_key_exists('content', $body) + (int) array_key_exists('popular', $body);
        abort_unless($variants === 1, 422);

        if (array_key_exists('content', $body)) {
            abort_unless(is_array($body['content']), 422);
            abort_unless(is_string($body['locale'] ?? null) && in_array($body['locale'], ['ar', 'en'], true), 422);
            $this->text->updateContent($body['locale'], $body['content'], $etag, $actorId, $correlationId);

            return;
        }
        abort_if(array_key_exists('locale', $body), 422);

        if (array_key_exists('popular', $body)) {
            // Shop-wide, so it carries no locale: the row is the same in both languages.
            abort_unless(is_array($body['popular']), 422);
            $this->text->updatePopular($body['popular'], $etag, $actorId, $correlationId);

            return;
        }

        if (array_key_exists('refund_policy', $body)) {
            $text = $body['refund_policy'];
            abort_unless(is_string($text) && mb_strlen($text) <= 8000 && $text === trim($text), 422);
            $this->text->updateRefundPolicy($text, $etag, $actorId, $correlationId);

            return;
        }

        $option = $body['payment_option'];
        abort_unless(is_array($option), 422);
        abort_unless(array_diff(array_keys($option), ['code', 'destination', 'instructions', 'is_enabled',
            'sort_order', 'link', 'qr_evidence_id']) === [], 422);
        abort_unless(is_string($option['code'] ?? null) && preg_match('/\A[a-z_]{1,40}\z/', $option['code']), 422);
        // Only the keys the body carries are checked: an absent key keeps the
        // stored value, an explicit null clears it.
        $changes = ['code' => $option['code']];
        if (array_key_exists('destination', $option)) {
            $changes['destination'] = $this->nullableText($option['destination'], 180);
        }
        if (array_key_exists('instructions', $option)) {
            $changes['instructions'] = $this->nullableText($option['instructions'], 1000);
        }
        if (array_key_exists('is_enabled', $option)) {
            abort_unless(is_bool($option['is_enabled']), 422);
            $changes['is_enabled'] = $option['is_enabled'];
        }
        if (array_key_exists('link', $option)) {
            $changes['link'] = $this->nullableText($option['link'], 500);
        }
        if (array_key_exists('qr_evidence_id', $option)) {
            // An explicit null clears the QR; anything else has to be a decimal id, which the service then checks is a
            // payment QR this admin staged.
            $changes['qr_evidence_id'] = $option['qr_evidence_id'] === null ? null : $this->evidenceId($option['qr_evidence_id']);
        }
        if (array_key_exists('sort_order', $option)) {
            abort_unless(is_int($option['sort_order']) && $option['sort_order'] >= 0 && $option['sort_order'] <= 65535, 422);
            $changes['sort_order'] = $option['sort_order'];
        }
        abort_if(count($changes) === 1, 422, 'A payment option patch carries at least one field to change.');

        $this->text->updatePaymentOption($option['code'], $changes, $etag, $actorId, $correlationId);
    }

    private function evidenceId(mixed $value): string
    {
        abort_unless(is_string($value) && preg_match('/\A[1-9]\d{0,19}\z/', $value)
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0), 422);

        return $value;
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
