<?php

namespace App\Pricing;

use stdClass;

/** Pricing response uses the same public identifier and validator as the admin SKU. */
final class CatalogPriceProjection
{
    /** @return array<string,mixed> */
    public static function row(stdClass $sku, ?string $previousPrice, ?string $reason): array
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
