<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The words he writes for the customer: one block per payment option, and the
 * refund policy.
 *
 * `payment_options` carries the destination the customer transfers to and the
 * short instructions he types. `requires_destination` is per row, so the two
 * transfer options stay hidden until he fills one in while cash on delivery
 * needs no destination at all. Nothing here computes anything: the customer
 * reads his text back word for word.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['payment_options'], 'Storefront text', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE payment_options (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              code VARCHAR(40) NOT NULL UNIQUE,
              name_ar VARCHAR(120) NOT NULL,
              name_en VARCHAR(120) NOT NULL,
              destination VARCHAR(180) NULL,
              instructions VARCHAR(1000) NULL,
              requires_destination TINYINT(1) NOT NULL,
              is_enabled TINYINT(1) NOT NULL DEFAULT 0,
              sort_order INT UNSIGNED NOT NULL DEFAULT 0,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              updated_by BIGINT UNSIGNED NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (version >= 1),
              CHECK (requires_destination IN (0, 1)),
              CHECK (requires_destination = 0 OR destination IS NOT NULL OR is_enabled = 0)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE storefront_texts (
              `key` VARCHAR(60) NOT NULL PRIMARY KEY,
              body TEXT NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              updated_by BIGINT UNSIGNED NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (`key` = 'refund_policy'),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        $now = now();
        // The two transfer options start empty and off: an option with no
        // destination is not shown. Cash on delivery is his choice already
        // (DR-PAY-COD-001), so it starts on and needs nothing.
        foreach ([['instapay', 'إنستاباي', 'InstaPay', true, 1], ['vodafone_cash', 'فودافون كاش', 'Vodafone Cash', true, 2],
            ['cash_on_delivery', 'الدفع عند الاستلام', 'Cash on delivery', false, 3]] as [$code, $ar, $en, $needs, $order]) {
            DB::table('payment_options')->insert(['code' => $code, 'name_ar' => $ar, 'name_en' => $en,
                'destination' => null, 'instructions' => null, 'requires_destination' => $needs,
                'is_enabled' => ! $needs, 'sort_order' => $order, 'version' => 1, 'updated_by' => null,
                'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('storefront_texts')->insert(['key' => 'refund_policy', 'body' => '', 'version' => 1,
            'updated_by' => null, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        // The seed itself is not an edit; anything he typed is.
        abort_if(DB::table('payment_options')->where('version', '>', 1)->exists()
            || DB::table('storefront_texts')->where('version', '>', 1)->exists(), 409,
            'The storefront text was edited, so rollback would destroy his words.');
        Schema::dropIfExists('storefront_texts');
        Schema::dropIfExists('payment_options');
    }
};
