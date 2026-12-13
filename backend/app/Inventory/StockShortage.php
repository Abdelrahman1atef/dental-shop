<?php

namespace App\Inventory;

use RuntimeException;

/** Not enough eligible stock for a placed line, carrying what the buyer needs to be told. */
final class StockShortage extends RuntimeException
{
    public function __construct(public readonly string $skuCode, public readonly int $requested,
        public readonly int $available)
    {
        parent::__construct('Not enough stock for '.$skuCode.': asked '.$requested.', available '.$available.'.');
    }
}
