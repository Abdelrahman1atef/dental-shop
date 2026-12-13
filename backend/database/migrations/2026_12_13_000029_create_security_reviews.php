<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The daily security review (F14-API-018..021).
 *
 * S01 defines the table and this migration follows it: reviewer, date, status, notes, the suspicious audit
 * event, and the two timestamps. One review per reviewer per day is the source's unique key.
 *
 * The last two columns are a controlled delta, recorded in
 * `docs/development/F14_SECURITY_REVIEW_DELTA_PROPOSED.md`. DEP-038 names the owner as the only escalation
 * recipient, and F13 has no transport yet, so the escalation has to record where it is going and whether it
 * has gone: without a delivery state, a review marked escalated would read as delivered when nothing left
 * the building. The target column is the owner today and is the seam a second recipient or a fallback is
 * added through.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        DB::statement(<<<'SQL'
            CREATE TABLE security_reviews (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              reviewer_id BIGINT UNSIGNED NOT NULL,
              review_date DATE NOT NULL,
              status VARCHAR(40) NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              notes TEXT NULL DEFAULT NULL,
              suspicious_event_id BIGINT UNSIGNED NULL DEFAULT NULL,
              escalated_at DATETIME(6) NULL DEFAULT NULL,
              completed_at DATETIME(6) NULL DEFAULT NULL,
              escalation_target_admin_id BIGINT UNSIGNED NULL DEFAULT NULL,
              escalation_delivery_state VARCHAR(20) NULL DEFAULT NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY security_reviews_reviewer_date (reviewer_id,review_date),
              KEY security_reviews_status_date (status,review_date),
              FOREIGN KEY (reviewer_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (suspicious_event_id) REFERENCES audit_events(id) ON DELETE RESTRICT,
              FOREIGN KEY (escalation_target_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (status IN ('open','completed','escalated')),
              CHECK (version >= 1),
              CHECK (escalation_delivery_state IS NULL
                OR escalation_delivery_state IN ('queued','delivered','failed')),
              CHECK ((status = 'escalated') = (escalated_at IS NOT NULL)),
              CHECK ((status = 'completed' OR status = 'escalated') = (completed_at IS NOT NULL))
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        if (DB::table('security_reviews')->exists()) {
            throw new RuntimeException('A recorded security review prevents a destructive rollback.');
        }
        Schema::drop('security_reviews');
    }
};
