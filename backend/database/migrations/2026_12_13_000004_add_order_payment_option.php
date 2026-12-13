<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The rail the buyer picked, recorded on the order.
 *
 * `orders.payment_method` is a settlement class (`cod` or `online`), so an InstaPay
 * transfer and a Vodafone Cash transfer looked identical in the record and he had to
 * guess which account to check. This adds the chosen catalogue option beside it.
 *
 * Nullable on purpose: every order placed before this column existed has no rail,
 * and inventing one would be a false record. No CHECK enumerating the values,
 * because the rails are data he edits in `payment_options`; the foreign key is what
 * keeps the stored code one the catalogue actually holds. Declared as a controlled
 * delta in docs/development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders ADD COLUMN payment_option_code VARCHAR(40) NULL DEFAULT NULL AFTER payment_method');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_payment_option_fk '
            .'FOREIGN KEY (payment_option_code) REFERENCES payment_options(code) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP FOREIGN KEY orders_payment_option_fk');
        DB::statement('ALTER TABLE orders DROP COLUMN payment_option_code');
    }
};
