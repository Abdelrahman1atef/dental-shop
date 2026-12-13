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
    private const COLUMN = 'payment_option_code';

    public function up(): void
    {
        DB::statement('ALTER TABLE orders ADD COLUMN '.self::COLUMN.' VARCHAR(40) NULL DEFAULT NULL AFTER payment_method');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_payment_option_fk '
            .'FOREIGN KEY ('.self::COLUMN.') REFERENCES payment_options(code) ON DELETE RESTRICT');

        // What each rail settles as belongs to the rail, not to a table in code: with
        // it on the row, a fourth transfer option really is one catalogue row, which
        // is what the delta promises him.
        DB::statement('ALTER TABLE payment_options ADD COLUMN settlement_class VARCHAR(20) NULL DEFAULT NULL AFTER code');
        DB::statement("UPDATE payment_options SET settlement_class = 'online' WHERE code IN ('instapay','vodafone_cash')");
        DB::statement("UPDATE payment_options SET settlement_class = 'cod' WHERE code = 'cash_on_delivery'");
        // No default and no guess for anything else: a row that is not one of the three
        // the seed writes fails here rather than silently settling as something.
        DB::statement('ALTER TABLE payment_options MODIFY settlement_class VARCHAR(20) NOT NULL');
        DB::statement("ALTER TABLE payment_options ADD CONSTRAINT payment_options_settlement_class_check "
            ."CHECK (settlement_class IN ('cod','online'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payment_options DROP CHECK payment_options_settlement_class_check');
        DB::statement('ALTER TABLE payment_options DROP COLUMN settlement_class');
        DB::statement('ALTER TABLE orders DROP FOREIGN KEY orders_payment_option_fk');
        DB::statement('ALTER TABLE orders DROP COLUMN '.self::COLUMN);
    }
};
