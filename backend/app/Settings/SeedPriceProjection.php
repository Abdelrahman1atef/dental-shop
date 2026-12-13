<?php

namespace App\Settings;

use stdClass;

/**
 * F14-API-043, the pilot price a seeded SKU carries after an edit.
 *
 * The identifier is the SKU's public id, the same one the admin SKU screens read
 * and the same one their ETag is built from, so the screen that shows a price can
 * edit it without learning a second identifier.
 */
final class SeedPriceProjection
{
    /** @return array<string,mixed> */
    public static function row(stdClass $sku, ?string $previousPrice, string $reason): array
    {
        return ['id' => (string) $sku->public_id, 'sku_code' => (string) $sku->sku_code,
            'price' => (string) $sku->current_price, 'previous_price' => $previousPrice,
            'reason' => $reason, 'version' => (int) $sku->version];
    }

    public static function etag(stdClass $sku): string
    {
        return '"sku-'.(string) $sku->public_id.'-v'.(int) $sku->version.'"';
    }
}
