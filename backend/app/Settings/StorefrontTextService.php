<?php

namespace App\Settings;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * F14-API-042, writing one block of storefront text under a version.
 *
 * Two shapes reach the same table: one payment option, or the refund policy.
 * Each write bumps that row's version, records the actor and leaves one audit
 * row, because these are the words the customer reads.
 */
final class StorefrontTextService
{
    public function updatePaymentOption(string $code, array $changes, string $etag, string $actorId, ?string $correlationId): void
    {
        DB::transaction(function () use ($code, $changes, $etag, $actorId, $correlationId): void {
            $row = DB::table('payment_options')->where('code', $code)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->guard($etag);
            // PATCH semantics: an absent key keeps the stored value, an explicit
            // null clears it. Reading with ?? null would erase his destination
            // and instructions the first time he switched an option off.
            $merged = ['destination' => array_key_exists('destination', $changes) ? $changes['destination'] : $row->destination,
                'instructions' => array_key_exists('instructions', $changes) ? $changes['instructions'] : $row->instructions,
                'is_enabled' => array_key_exists('is_enabled', $changes) ? $changes['is_enabled'] : (bool) $row->is_enabled,
                'sort_order' => array_key_exists('sort_order', $changes) ? $changes['sort_order'] : (int) $row->sort_order,
                'link' => array_key_exists('link', $changes) ? $changes['link'] : $row->link,
                'qr_evidence_id' => array_key_exists('qr_evidence_id', $changes) ? $changes['qr_evidence_id'] : $row->qr_evidence_id];
            // A link is a destination the buyer taps, so it has to be one: an empty string clears it, anything else has
            // to parse as an absolute http(s) URL rather than a relative path or a javascript: target.
            if (is_string($merged['link']) && trim($merged['link']) === '') {
                $merged['link'] = null;
            }
            if ($merged['link'] !== null) {
                abort_unless(is_string($merged['link']) && mb_strlen($merged['link']) <= 500
                    && preg_match('#\Ahttps?://[^\s]+\z#i', $merged['link']) === 1, 422);
            }
            // A QR has to be a document this admin staged as a payment QR, so an id from another feature cannot be
            // pointed at and served to buyers as if the owner had uploaded it.
            if ($merged['qr_evidence_id'] !== null) {
                $qr = DB::table('document_evidence')->where('id', $merged['qr_evidence_id'])
                    ->where('document_type', AdminIdentity::PAYMENT_QR)->first();
                abort_unless($qr && (string) $qr->provided_by_admin_id === $actorId, 422);
            }
            if ($merged['is_enabled'] && (bool) $row->requires_destination
                && ($merged['destination'] === null || $merged['destination'] === '')) {
                abort(response()->json(['status' => false, 'message' => __('api.VALIDATION_ERROR'),
                    'code' => 'VALIDATION_ERROR', 'data' => null], 422)->header('Cache-Control', 'no-store'));
            }
            DB::table('payment_options')->where('id', $row->id)->update(['destination' => $merged['destination'],
                'instructions' => $merged['instructions'], 'is_enabled' => $merged['is_enabled'],
                'sort_order' => $merged['sort_order'], 'link' => $merged['link'],
                'qr_evidence_id' => $merged['qr_evidence_id'], 'version' => (int) $row->version + 1,
                'updated_by' => $actorId, 'updated_at' => now()]);
            $this->audit('payment_option', (string) $row->id, $actorId, $correlationId,
                ['destination' => $row->destination !== null, 'instructions' => $row->instructions !== null,
                    'enabled' => (bool) $row->is_enabled],
                ['destination' => $merged['destination'] !== null, 'instructions' => $merged['instructions'] !== null,
                    'enabled' => $merged['is_enabled']]);
        }, 3);
    }

    public function updateRefundPolicy(string $body, string $etag, string $actorId, ?string $correlationId): void
    {
        DB::transaction(function () use ($body, $etag, $actorId, $correlationId): void {
            $row = DB::table('storefront_texts')->where('key', 'refund_policy')->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->guard($etag);
            DB::table('storefront_texts')->where('key', 'refund_policy')->update(['body' => $body,
                'version' => (int) $row->version + 1, 'updated_by' => $actorId, 'updated_at' => now()]);
            $this->audit('refund_policy', 'refund_policy', $actorId, $correlationId,
                ['length' => mb_strlen((string) $row->body)], ['length' => mb_strlen($body)]);
        }, 3);
    }

    /**
     * The "most ordered" row's source: the mode, and the ordered SKUs he picks for manual.
     *
     * The order is the array order, written as sort_order, so the read reproduces exactly what he saved. A SKU
     * is checked to exist at write time; a SKU that stops existing afterwards keeps its row and the read
     * reports it as missing, because a curated list that loses entries silently is worse than one that shows
     * him what needs attention.
     */
    public function updatePopular(array $popular, string $etag, string $actorId, ?string $correlationId): void
    {
        DB::transaction(function () use ($popular, $etag, $actorId, $correlationId): void {
            $row = DB::table('storefront_popular')->where('id', 1)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->guard($etag);

            abort_unless(array_diff(array_keys($popular), ['mode', 'skus']) === [], 422);
            abort_unless(array_key_exists('mode', $popular) || array_key_exists('skus', $popular), 422);

            $changes = [];
            if (array_key_exists('mode', $popular)) {
                abort_unless(in_array($popular['mode'], ['auto', 'manual'], true), 422);
                $changes['mode'] = $popular['mode'];
            }

            // The list speaks the SKU's public id, the same id every other admin screen uses, and each
            // entry carries the code it had when he picked it. An entry whose SKU has since been deleted is
            // kept by its snapshot code, so reordering the row does not quietly erase it.
            $skus = null;
            if (array_key_exists('skus', $popular)) {
                abort_unless(is_array($popular['skus']) && array_is_list($popular['skus']), 422);
                abort_if(count($popular['skus']) > 12, 422);
                $skus = [];
                $seen = [];
                foreach ($popular['skus'] as $entry) {
                    abort_unless(is_array($entry), 422);
                    abort_unless(array_diff(array_keys($entry), ['sku_public_id', 'sku_code']) === [], 422);
                    $code = $entry['sku_code'] ?? null;
                    abort_unless(is_string($code) && $code !== '', 422);
                    $publicId = $entry['sku_public_id'] ?? null;
                    if ($publicId === null) {
                        // A deleted SKU keeps its place, but an entry cannot be invented: the code has to be
                        // one this list already held with no live SKU behind it.
                        abort_unless(DB::table('storefront_popular_skus')->whereNull('sku_id')
                            ->where('sku_code', $code)->exists(), 422);
                        abort_if(isset($seen['code:'.$code]), 422);
                        $seen['code:'.$code] = true;
                        $skus[] = ['id' => null, 'sku_code' => $code];

                        continue;
                    }
                    abort_unless(is_string($publicId) && $publicId !== '', 422);
                    $sku = DB::table('skus')->where('public_id', $publicId)->first(['id', 'sku_code']);
                    abort_unless($sku !== null, 422);
                    abort_if(isset($seen['id:'.$sku->id]), 422, 'A SKU appears twice in the popular row.');
                    $seen['id:'.$sku->id] = true;
                    // The id travels as it was read: sku_id is BIGINT UNSIGNED and the
                    // repo keeps ids above the signed range rather than saturating them.
                    $skus[] = ['id' => (string) $sku->id, 'sku_code' => (string) $sku->sku_code];
                }
            }

            // Read before the rewrite: the audit's "from" is what the row held, and a count
            // taken afterwards would say nothing changed.
            $before = DB::table('storefront_popular_skus')->count();
            DB::table('storefront_popular')->where('id', 1)->update($changes + [
                'version' => (int) $row->version + 1, 'updated_by' => $actorId, 'updated_at' => now()]);
            if ($skus !== null) {
                DB::table('storefront_popular_skus')->delete();
                foreach ($skus as $order => $sku) {
                    DB::table('storefront_popular_skus')->insert(['sort_order' => $order, 'sku_id' => $sku['id'],
                        'sku_code' => $sku['sku_code'], 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $this->audit('storefront_popular', 'popular', $actorId, $correlationId,
                ['version' => (int) $row->version, 'mode' => $row->mode, 'sku_count' => $before],
                ['version' => (int) $row->version + 1, 'mode' => $changes['mode'] ?? $row->mode,
                    'sku_count' => DB::table('storefront_popular_skus')->count()]);
        }, 3);
    }

    /**
     * F14-API-042, the storefront chrome he writes: hero, trust strip, top bar, footer, for one locale.
     *
     * Only the blocks the body carries are written, an explicit null clears one back to the built-in default,
     * and the trust list is replaced wholesale because it is an ordered list bounded at six. Plain text only:
     * a `<` or a `>` is refused with a message that names the two characters, because a content screen that
     * answers "invalid" to a character he cannot see is the thing that stops him using it.
     *
     * @param  array<string,mixed>  $content
     */
    public function updateContent(string $locale, array $content, string $etag, string $actorId, ?string $correlationId): void
    {
        DB::transaction(function () use ($locale, $content, $etag, $actorId, $correlationId): void {
            $row = DB::table('storefront_content')->where('locale', $locale)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->guard($etag);

            $changes = [];
            foreach (['hero' => ['title' => 120, 'subtitle' => 300, 'cta_label' => 40],
                'topbar' => ['phone' => 30, 'hours' => 80, 'notice' => 160],
                'footer' => ['note' => 300, 'address' => 300]] as $block => $fields) {
                if (! array_key_exists($block, $content)) {
                    continue;
                }
                abort_unless(is_array($content[$block]), 422);
                abort_unless(array_diff(array_keys($content[$block]), array_keys($fields)) === [], 422);
                foreach ($fields as $field => $maximum) {
                    if (array_key_exists($field, $content[$block])) {
                        $changes[$block.'_'.$field] = $this->plainText($content[$block][$field], $maximum);
                    }
                }
            }
            abort_unless($changes !== [] || array_key_exists('trust', $content), 422);

            $items = null;
            if (array_key_exists('trust', $content)) {
                $items = $this->trustItems($content['trust']);
            }

            DB::table('storefront_content')->where('locale', $locale)->update($changes + [
                'version' => (int) $row->version + 1, 'updated_by' => $actorId, 'updated_at' => now()]);
            if ($items !== null) {
                DB::table('storefront_content_trust_items')->where('locale', $locale)->delete();
                foreach ($items as $order => $item) {
                    DB::table('storefront_content_trust_items')->insert(['locale' => $locale,
                        'sort_order' => $order, 'title' => $item['title'], 'subtitle' => $item['subtitle'],
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $this->audit('storefront_content', 'content', $actorId, $correlationId,
                ['locale' => $locale, 'version' => (int) $row->version],
                ['locale' => $locale, 'version' => (int) $row->version + 1, 'fields' => array_keys($changes),
                    'trust_items' => $items === null ? null : count($items)]);
        });
    }

    /**
     * Plain text, trimmed, bounded, with no markup and no control characters.
     *
     * An explicit null clears the field, and clearing means the empty string, because that is what "nothing
     * stored" is in this schema and the column is NOT NULL DEFAULT ''. A typed empty string is still refused:
     * clearing is a decision the caller makes with null, not something a stray space does.
     */
    private function plainText(mixed $value, int $maximum): string
    {
        if ($value === null) {
            return '';
        }
        abort_unless(is_string($value), 422);
        $text = trim($value);
        abort_if($text === '', 422);
        if (str_contains($text, '<') || str_contains($text, '>')) {
            // Named in his words rather than "invalid": a content screen that refuses a character he cannot
            // see is the thing that makes him stop using it.
            abort(response()->json(['status' => false, 'message' => __('api.STOREFRONT_CONTENT_HTML_REJECTED'),
                'code' => 'STOREFRONT_CONTENT_HTML_REJECTED', 'data' => null], 422)
                ->header('Cache-Control', 'no-store'));
        }
        abort_if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $text) === 1, 422);
        abort_unless(mb_strlen($text) <= $maximum, 422);

        return $text;
    }

    /**
     * The trust strip, in the order it was sent: at most six items, each with a title and a subtitle.
     *
     * @return list<array{title:string,subtitle:string}>
     */
    private function trustItems(mixed $value): array
    {
        abort_unless(is_array($value) && array_is_list($value), 422);
        abort_unless(count($value) <= 6, 422);
        $out = [];
        foreach ($value as $item) {
            abort_unless(is_array($item) && array_diff(array_keys($item), ['title', 'subtitle']) === [], 422);
            // Both texts are required and must be real text: an item with no title is not a strip item, and
            // letting it through would hit the table's CHECK as a 500 instead of telling him what is wrong.
            foreach (['title' => 80, 'subtitle' => 160] as $field => $maximum) {
                abort_unless(is_string($item[$field] ?? null), 422);
            }
            $out[] = ['title' => $this->plainText($item['title'], 80),
                'subtitle' => $this->plainText($item['subtitle'], 160)];
        }

        return $out;
    }

    private function guard(string $etag): void
    {
        // Lock first, compare second: the same rule the delivery coverage write
        // follows, for the same reason.
        if (! hash_equals(StorefrontTextProjection::etag(), $etag)) {
            abort(response()->json(['status' => false, 'message' => __('api.VERSION_CONFLICT'),
                'code' => 'VERSION_CONFLICT', 'data' => null], 412)->header('Cache-Control', 'no-store'));
        }
    }

    private function audit(string $subjectType, string $subjectId, string $actorId, ?string $correlationId,
        array $from, array $to): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
            'actor_admin_id' => $actorId, 'event_type' => 'storefront_text.updated',
            // The subject of a content write is a locale, which is not an id: the audit row keeps the
            // subject type and puts the locale in the metadata rather than writing a word into an id column.
            'subject_type' => $subjectType, 'subject_id' => is_numeric($subjectId) ? $subjectId : null,
            'correlation_id' => $correlationId ?? (string) Str::uuid(),
            'safe_metadata' => json_encode(['from' => $from, 'to' => $to], JSON_THROW_ON_ERROR),
            'occurred_at' => now()]);
    }
}
