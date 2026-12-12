<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery coverage as admin data: one switch per country and one per region.
 *
 * There is no country list in code. Egypt is the single row seeded open because
 * the owner opened it first (DR-DLV-002); every other country is added from the
 * admin surface. A region is optional: a country with no region row is still
 * delivered to as a whole, and a closed region inside an open country is
 * absent one level down.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(Schema::hasTable('delivery_countries'), 409, 'Delivery coverage schema fingerprint mismatch.');

        DB::statement(<<<'SQL'
            CREATE TABLE delivery_countries (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              code CHAR(2) NOT NULL UNIQUE,
              name_ar VARCHAR(120) NOT NULL,
              name_en VARCHAR(120) NOT NULL,
              is_open TINYINT(1) NOT NULL DEFAULT 0,
              sort_order INT UNSIGNED NOT NULL DEFAULT 0,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              updated_by BIGINT UNSIGNED NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE delivery_regions (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              country_id BIGINT UNSIGNED NOT NULL,
              name_ar VARCHAR(120) NOT NULL,
              name_en VARCHAR(120) NOT NULL,
              is_open TINYINT(1) NOT NULL DEFAULT 0,
              sort_order INT UNSIGNED NOT NULL DEFAULT 0,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              updated_by BIGINT UNSIGNED NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY region_name (country_id, name_en),
              FOREIGN KEY (country_id) REFERENCES delivery_countries(id) ON DELETE RESTRICT,
              FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        $countryId = DB::table('delivery_countries')->insertGetId(['code' => 'EG', 'name_ar' => 'مصر',
            'name_en' => 'Egypt', 'is_open' => true, 'sort_order' => 1, 'version' => 1, 'updated_by' => null,
            'created_at' => now(), 'updated_at' => now()]);

        // The two governorates he named, and nothing else: everything not seeded
        // here is closed until he opens it from the admin surface.
        foreach ([['الدقهلية', 'Dakahlia'], ['القاهرة', 'Cairo']] as $index => [$ar, $en]) {
            DB::table('delivery_regions')->insert(['country_id' => $countryId, 'name_ar' => $ar, 'name_en' => $en,
                'is_open' => true, 'sort_order' => $index + 1, 'version' => 1, 'updated_by' => null,
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(DB::table('delivery_regions')->exists(), 409,
            'Regions exist, so rolling delivery coverage back would destroy admin data.');
        Schema::dropIfExists('delivery_regions');
        Schema::dropIfExists('delivery_countries');
    }
};
