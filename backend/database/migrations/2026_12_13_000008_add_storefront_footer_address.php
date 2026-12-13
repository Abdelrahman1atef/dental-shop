<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The shop's address, as its own field.
 *
 * It belongs beside the phone and the hours rather than inside the free-text footer note: an
 * address is a fact the shop will want structured later (a map, a pickup point, a delivery
 * origin), and a sentence is where that goes to be lost. Empty means the shop has not given
 * one, and an empty value is left out of the page rather than shown as a blank line.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE storefront_content
              ADD COLUMN footer_address VARCHAR(300) NOT NULL DEFAULT '' AFTER footer_note
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE storefront_content DROP COLUMN footer_address');
    }
};
