<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The refund debt a cancelled order can owe (DR-F04-CANCEL-001).
 *
 * A verified order that the owner cancels owes the buyer the grand total, and the money is settled
 * out of band exactly as it arrived. The order records the debt and who decided it; nothing here
 * moves money, and no ledger exists because one debt per order is the shape this scale needs.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE orders
            ADD COLUMN refund_owed_amount DECIMAL(14,2) NULL DEFAULT NULL AFTER grand_total,
            ADD COLUMN refund_state VARCHAR(20) NOT NULL DEFAULT 'none' AFTER refund_owed_amount,
            ADD CONSTRAINT orders_refund_state_check CHECK (refund_state IN ('none','owed','settled')),
            ADD CONSTRAINT orders_refund_amount_check CHECK (refund_owed_amount IS NULL OR refund_owed_amount >= 0)");
    }

    public function down(): void
    {
        abort_if(DB::table('orders')->where('refund_state', '<>', 'none')->exists(), 409);
        DB::statement('ALTER TABLE orders
            DROP CHECK orders_refund_state_check,
            DROP CHECK orders_refund_amount_check,
            DROP COLUMN refund_state,
            DROP COLUMN refund_owed_amount');
    }
};
