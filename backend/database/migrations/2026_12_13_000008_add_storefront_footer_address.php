<?php

use App\Identity\AdminIdentity;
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
        // The same bootstrap the two migrations that created and extended these tables run: the
        // write path records an admin as the author, and that row has to exist.
        app(AdminIdentity::class)->ensureSynthetic();

        DB::statement(<<<'SQL'
            ALTER TABLE storefront_content
              ADD COLUMN footer_address VARCHAR(300) NOT NULL DEFAULT '' AFTER footer_note
            SQL);
    }

    public function down(): void
    {
        // A rollback that drops the address he typed is a rollback that loses his data. Refuse
        // rather than discard, the same rule the neighbouring content migrations follow.
        $stored = DB::table('storefront_content')->where('footer_address', '!=', '')->exists();
        if ($stored) {
            throw new RuntimeException('storefront_content holds an address: refusing to drop the column and lose it.');
        }

        DB::statement('ALTER TABLE storefront_content DROP COLUMN footer_address');
    }
};
