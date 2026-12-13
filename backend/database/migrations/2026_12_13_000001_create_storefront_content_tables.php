<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The storefront chrome he writes: the hero, the trust strip, the top bar and the footer, one row per locale.
 *
 * Every column is NOT NULL DEFAULT '', and '' means "nothing stored here", which is what lets the read fall
 * back to a built-in default field by field. The trust strip is its own table rather than a JSON blob because
 * it is an ordered list bounded at six, and an order the database holds is an order the write path cannot get
 * wrong. Nothing here is computed: the customer reads his words back.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['storefront_content', 'storefront_content_trust_items'], 'Storefront content', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE storefront_content (
              locale CHAR(2) NOT NULL PRIMARY KEY,
              hero_title VARCHAR(120) NOT NULL DEFAULT '',
              hero_subtitle VARCHAR(300) NOT NULL DEFAULT '',
              hero_cta_label VARCHAR(40) NOT NULL DEFAULT '',
              topbar_phone VARCHAR(30) NOT NULL DEFAULT '',
              topbar_hours VARCHAR(80) NOT NULL DEFAULT '',
              topbar_notice VARCHAR(160) NOT NULL DEFAULT '',
              footer_note VARCHAR(300) NOT NULL DEFAULT '',
              version INT UNSIGNED NOT NULL DEFAULT 1,
              updated_by BIGINT UNSIGNED NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (locale IN ('ar', 'en')),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE storefront_content_trust_items (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              locale CHAR(2) NOT NULL,
              sort_order INT UNSIGNED NOT NULL,
              title VARCHAR(80) NOT NULL,
              subtitle VARCHAR(160) NOT NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY storefront_content_trust_order (locale, sort_order),
              FOREIGN KEY (locale) REFERENCES storefront_content(locale) ON DELETE CASCADE,
              CHECK (sort_order < 6),
              CHECK (title <> ''),
              CHECK (subtitle <> '')
            ) ENGINE=InnoDB
            SQL);

        $now = now();
        foreach (['ar', 'en'] as $locale) {
            DB::table('storefront_content')->insert(['locale' => $locale, 'version' => 1, 'updated_by' => null,
                'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS storefront_content_trust_items');
        DB::statement('DROP TABLE IF EXISTS storefront_content');
    }
};
