<?php

namespace App\Pricing;

/**
 * Canonical F10 bundle representation for the draft slice.
 *
 * The field list is proposed: S02 names `Bundle` as the response of these
 * operations but no approved document lists its fields, so the design package
 * records it as a contract delta awaiting S02/OpenAPI review.
 */
final class BundleProjection
{
    /** The only status this slice can write; the rest arrive with DG-04. */
    public const STATUSES = ['draft'];

    /** S02 approves these five filter values; the slice answers an empty page for the four it cannot write. */
    public const FILTER_STATUSES = ['draft', 'submitted', 'approved', 'active', 'retired'];

    public static function row(object $bundle, array $lines): array
    {
        return [
            'id' => (string) $bundle->id,
            'code' => $bundle->code,
            'name_ar' => $bundle->name_ar,
            'name_en' => $bundle->name_en,
            'status' => $bundle->status,
            'version' => (int) $bundle->version,
            'items' => array_map(static fn ($line) => [
                'sku_id' => (string) $line->sku_id,
                'quantity' => (int) $line->quantity,
            ], $lines),
        ];
    }

    public static function etag(string $id, int $version): string
    {
        return '"v'.$version.'-bundle-'.$id.'-v1"';
    }
}
