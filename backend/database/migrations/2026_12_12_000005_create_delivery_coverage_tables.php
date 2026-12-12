<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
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
        SchemaGuard::assertAbsent(['delivery_countries'], 'Delivery coverage', basename(__FILE__, '.php'));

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
              code VARCHAR(20) NOT NULL,
              name_ar VARCHAR(120) NOT NULL,
              name_en VARCHAR(120) NOT NULL,
              is_open TINYINT(1) NOT NULL DEFAULT 0,
              sort_order INT UNSIGNED NOT NULL DEFAULT 0,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              updated_by BIGINT UNSIGNED NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY region_code (country_id, code),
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
        foreach ([['DK', 'الدقهلية', 'Dakahlia'], ['C', 'القاهرة', 'Cairo']] as $index => [$code, $ar, $en]) {
            DB::table('delivery_regions')->insert(['country_id' => $countryId, 'code' => $code,
                'name_ar' => $ar, 'name_en' => $en,
                'is_open' => true, 'sort_order' => $index + 1, 'version' => 1, 'updated_by' => null,
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        // The seed itself is not an edit: rolling back a fresh database must work.
        // Anything beyond the seed is his data, and that is what refuses the drop.
        abort_if(DB::table('delivery_countries')->where('code', '!=', 'EG')->exists(), 409,
            'A country beyond the seed exists, so rolling delivery coverage back would destroy admin data.');
        abort_if(DB::table('delivery_regions')->whereNotIn('code', ['DK', 'C'])->exists()
            || DB::table('delivery_regions')->where('is_open', false)->exists()
            || DB::table('delivery_countries')->where('version', '>', 1)->exists()
            || DB::table('delivery_regions')->where('version', '>', 1)->exists(), 409,
            'Delivery coverage was changed from its seed, so rollback would destroy admin data.');
        Schema::dropIfExists('delivery_regions');
        Schema::dropIfExists('delivery_countries');
    }
};
