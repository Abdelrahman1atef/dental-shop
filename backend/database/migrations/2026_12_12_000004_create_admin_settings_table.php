<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One admin setting, keyed `tax`, so "in one place" is a database fact.
 *
 * The value is recorded by hand and used by no calculation: no price, cost,
 * order or invoice reads it. The per-product override the owner deferred has
 * no column here.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['admin_settings'], 'Settings', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE admin_settings (
              `key` VARCHAR(60) NOT NULL PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              value JSON NOT NULL,
              updated_by BIGINT UNSIGNED NULL,
              FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (`key` = 'tax'),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        // Seeded empty: a placeholder rate would be a number nobody approved.
        DB::table('admin_settings')->insert(['key' => 'tax', 'created_at' => now(), 'updated_at' => now(),
            'version' => 1, 'value' => json_encode(['label' => '', 'rate_percent' => null, 'note' => null,
                'recorded_manually' => true], JSON_THROW_ON_ERROR), 'updated_by' => null]);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(DB::table('admin_settings')->where('version', '>', 1)->exists(), 409,
            'A decided tax setting prevents destructive rollback.');
        Schema::dropIfExists('admin_settings');
    }
};
