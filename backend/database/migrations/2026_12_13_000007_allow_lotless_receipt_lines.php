<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A receipt line for an untracked SKU has no lot to name.
 *
 * The design is docs/development/F06_SALE_DEPLETION_PROPOSED.md: an untracked SKU has one aggregate balance row
 * (`stock_balances.lot_id` NULL) and no lots at all, because the shop counts it without a batch. Receiving is where
 * its stock has to arrive, and a receipt line that must name a lot cannot record one. Both columns become nullable;
 * a tracked receipt keeps its lot, so nothing about a tracked SKU's record changes.
 *
 * The unique key on `receipt_lines.lot_id` stays: MySQL allows any number of NULLs under a unique index, so a tracked
 * line is still one line per lot while untracked lines are unconstrained.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE receipt_lines MODIFY lot_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE stock_movements MODIFY lot_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        if (DB::table('receipt_lines')->whereNull('lot_id')->exists()
            || DB::table('stock_movements')->whereNull('lot_id')->exists()) {
            throw new LogicException('A lot-less receipt line or movement prevents a destructive rollback.');
        }
        DB::statement('ALTER TABLE stock_movements MODIFY lot_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE receipt_lines MODIFY lot_id BIGINT UNSIGNED NOT NULL');
    }
};
