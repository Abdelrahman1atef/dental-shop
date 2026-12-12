<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F06 Stage 3: count, recount, dispute and adjustment.
 *
 * Observation rows are append-only. The only mutable rows are the count root,
 * the line projections it owns, the adjustment state and the active-dispute
 * projection, each guarded by its own version column.
 */
return new class extends Migration
{
    private const TABLES = [
        'stock_count_line_outcomes',
        'stock_count_active_disputes',
        'stock_count_dispute_events',
        'stock_count_recount_events',
        'stock_adjustments',
        'stock_count_lines',
        'stock_counts',
    ];

    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        foreach (self::TABLES as $table) {
            abort_if(Schema::hasTable($table), 409, 'F06 Stage 3 schema fingerprint mismatch.');
        }

        DB::statement(<<<'SQL'
            CREATE TABLE stock_counts (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              reference VARCHAR(50) NOT NULL,
              counted_by BIGINT UNSIGNED NOT NULL,
              started_at DATETIME(6) NOT NULL,
              completed_at DATETIME(6) NULL,
              status VARCHAR(20) NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              UNIQUE KEY stock_counts_reference_unique (reference),
              KEY stock_counts_status_started (status,started_at,id),
              FOREIGN KEY (counted_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (status IN ('open','review','closed')),
              CHECK (version >= 1),
              CHECK ((status = 'closed') = (completed_at IS NOT NULL))
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE stock_count_lines (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              stock_count_id BIGINT UNSIGNED NOT NULL,
              lot_id BIGINT UNSIGNED NOT NULL,
              bucket VARCHAR(40) NOT NULL,
              system_qty INT UNSIGNED NOT NULL,
              counted_qty INT UNSIGNED NOT NULL,
              recount_qty INT UNSIGNED NULL,
              balance_version INT UNSIGNED NOT NULL,
              snapshot_movement_id BIGINT UNSIGNED NULL,
              UNIQUE KEY stock_count_lines_scope_unique (stock_count_id,lot_id,bucket),
              UNIQUE KEY stock_count_lines_source_key (id,lot_id,bucket),
              KEY stock_count_lines_lot (lot_id,id),
              FOREIGN KEY (stock_count_id) REFERENCES stock_counts(id) ON DELETE RESTRICT,
              FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              FOREIGN KEY (snapshot_movement_id) REFERENCES stock_movements(id) ON DELETE RESTRICT,
              CHECK (bucket IN ('released','quarantine','blocked')),
              CHECK (balance_version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE stock_count_recount_events (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              count_line_id BIGINT UNSIGNED NOT NULL,
              revision_no INT UNSIGNED NOT NULL,
              recount_qty INT UNSIGNED NOT NULL,
              observed_balance_version INT UNSIGNED NOT NULL,
              observed_movement_id BIGINT UNSIGNED NULL,
              reason VARCHAR(500) NOT NULL,
              counted_by BIGINT UNSIGNED NOT NULL,
              evidence_id BIGINT UNSIGNED NULL,
              operation_key VARCHAR(120) NOT NULL,
              UNIQUE KEY stock_count_recount_line_revision (count_line_id,revision_no),
              UNIQUE KEY stock_count_recount_source_key (id,count_line_id),
              UNIQUE KEY stock_count_recount_operation_key (operation_key),
              FOREIGN KEY (count_line_id) REFERENCES stock_count_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (observed_movement_id) REFERENCES stock_movements(id) ON DELETE RESTRICT,
              FOREIGN KEY (counted_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              CHECK (revision_no >= 1),
              CHECK (observed_balance_version >= 1),
              CHECK (reason <> '')
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE stock_adjustments (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              count_line_id BIGINT UNSIGNED NOT NULL,
              source_recount_event_id BIGINT UNSIGNED NULL,
              source_revision_no INT UNSIGNED NOT NULL,
              source_observed_qty INT UNSIGNED NOT NULL,
              source_balance_version INT UNSIGNED NOT NULL,
              source_movement_head_id BIGINT UNSIGNED NULL,
              reconciled_observed_qty INT UNSIGNED NOT NULL,
              request_bucket_qty INT UNSIGNED NOT NULL,
              request_balance_version INT UNSIGNED NOT NULL,
              request_movement_head_id BIGINT UNSIGNED NULL,
              subject_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              quantity_delta BIGINT NOT NULL,
              requested_by BIGINT UNSIGNED NOT NULL,
              checker_id BIGINT UNSIGNED NULL,
              approval_id BIGINT UNSIGNED NULL,
              movement_id BIGINT UNSIGNED NULL,
              status VARCHAR(20) NOT NULL,
              reason VARCHAR(500) NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              active_marker INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status IN ('pending','approved','disputed') THEN 1 ELSE NULL END) STORED,
              posted_marker INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status = 'posted' THEN 1 ELSE NULL END) STORED,
              UNIQUE KEY stock_adjustments_movement_unique (movement_id),
              UNIQUE KEY stock_adjustments_active_unique (count_line_id,active_marker),
              UNIQUE KEY stock_adjustments_posted_unique (count_line_id,posted_marker),
              UNIQUE KEY stock_adjustments_source_unique (count_line_id,source_recount_event_id),
              KEY stock_adjustments_line_status (count_line_id,status,id),
              KEY stock_adjustments_status (status,id),
              FOREIGN KEY (count_line_id) REFERENCES stock_count_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (source_recount_event_id,count_line_id)
                REFERENCES stock_count_recount_events(id,count_line_id) ON DELETE RESTRICT,
              FOREIGN KEY (source_movement_head_id) REFERENCES stock_movements(id) ON DELETE RESTRICT,
              FOREIGN KEY (request_movement_head_id) REFERENCES stock_movements(id) ON DELETE RESTRICT,
              FOREIGN KEY (requested_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (checker_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (approval_id) REFERENCES approvals(id) ON DELETE RESTRICT,
              FOREIGN KEY (movement_id) REFERENCES stock_movements(id) ON DELETE RESTRICT,
              CHECK (status IN ('pending','approved','rejected','posted','disputed')),
              CHECK (quantity_delta <> 0),
              CHECK (version >= 1),
              CHECK (reason <> ''),
              CHECK (source_revision_no >= 1 OR (source_revision_no = 0 AND source_recount_event_id IS NULL)),
              CHECK (source_balance_version >= 1),
              CHECK (request_balance_version >= 1),
              CHECK (subject_hash REGEXP '^[0-9a-f]{64}$'),
              CHECK (status <> 'posted' OR (movement_id IS NOT NULL AND approval_id IS NOT NULL AND checker_id IS NOT NULL)),
              CHECK (status NOT IN ('rejected','disputed') OR checker_id IS NOT NULL),
              CHECK (checker_id IS NULL OR checker_id <> requested_by)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE stock_count_dispute_events (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              stock_count_line_id BIGINT UNSIGNED NOT NULL,
              lot_id BIGINT UNSIGNED NOT NULL,
              bucket VARCHAR(40) NOT NULL,
              action VARCHAR(20) NOT NULL,
              resolution VARCHAR(30) NULL,
              target_dispute_event_id BIGINT UNSIGNED NULL,
              target_action VARCHAR(20) NULL,
              resolution_count_line_id BIGINT UNSIGNED NULL,
              reason VARCHAR(500) NOT NULL,
              evidence_id BIGINT UNSIGNED NULL,
              actor_admin_id BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) NOT NULL,
              UNIQUE KEY stock_count_dispute_events_operation_key (operation_key),
              UNIQUE KEY stock_count_dispute_events_target_unique (target_dispute_event_id),
              UNIQUE KEY stock_count_dispute_events_source_key (id,action,stock_count_line_id,lot_id,bucket),
              KEY stock_count_dispute_events_line (stock_count_line_id,created_at,id),
              KEY stock_count_dispute_events_lot (lot_id,created_at,id),
              FOREIGN KEY (stock_count_line_id,lot_id,bucket)
                REFERENCES stock_count_lines(id,lot_id,bucket) ON DELETE RESTRICT,
              FOREIGN KEY (resolution_count_line_id,lot_id,bucket)
                REFERENCES stock_count_lines(id,lot_id,bucket) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (actor_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (bucket IN ('released','quarantine','blocked')),
              CHECK (action IN ('raise','resolve')),
              CHECK (target_action IS NULL OR target_action = 'raise'),
              CHECK (reason <> ''),
              CHECK ((action = 'raise' AND resolution IS NULL AND target_dispute_event_id IS NULL
                  AND target_action IS NULL AND resolution_count_line_id IS NULL)
                OR (action = 'resolve' AND resolution IS NOT NULL AND target_dispute_event_id IS NOT NULL
                  AND target_action = 'raise'
                  AND ((resolution = 'recount' AND resolution_count_line_id IS NOT NULL)
                    OR (resolution IN ('accept_variance','dismiss') AND resolution_count_line_id IS NULL))))
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE stock_count_dispute_events
              ADD CONSTRAINT stock_count_dispute_events_target_fk
              FOREIGN KEY (target_dispute_event_id,target_action,stock_count_line_id,lot_id,bucket)
              REFERENCES stock_count_dispute_events(id,action,stock_count_line_id,lot_id,bucket) ON DELETE RESTRICT
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE stock_count_active_disputes (
              dispute_event_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
              action VARCHAR(20) NOT NULL,
              stock_count_line_id BIGINT UNSIGNED NOT NULL,
              lot_id BIGINT UNSIGNED NOT NULL,
              bucket VARCHAR(40) NOT NULL,
              created_at DATETIME(6) NOT NULL,
              UNIQUE KEY stock_count_active_disputes_line_unique (stock_count_line_id),
              FOREIGN KEY (dispute_event_id,action,stock_count_line_id,lot_id,bucket)
                REFERENCES stock_count_dispute_events(id,action,stock_count_line_id,lot_id,bucket) ON DELETE RESTRICT,
              CHECK (action = 'raise')
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE stock_count_line_outcomes (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              stock_count_line_id BIGINT UNSIGNED NOT NULL,
              outcome VARCHAR(20) NOT NULL,
              adjustment_id BIGINT UNSIGNED NULL,
              dispute_event_id BIGINT UNSIGNED NULL,
              checker_id BIGINT UNSIGNED NOT NULL,
              reason VARCHAR(500) NOT NULL,
              operation_key VARCHAR(120) NOT NULL,
              UNIQUE KEY stock_count_line_outcomes_line_unique (stock_count_line_id),
              UNIQUE KEY stock_count_line_outcomes_operation_key (operation_key),
              FOREIGN KEY (stock_count_line_id) REFERENCES stock_count_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (adjustment_id) REFERENCES stock_adjustments(id) ON DELETE RESTRICT,
              FOREIGN KEY (dispute_event_id) REFERENCES stock_count_dispute_events(id) ON DELETE RESTRICT,
              FOREIGN KEY (checker_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (outcome IN ('no_op','posted','rejected')),
              CHECK (reason <> ''),
              CHECK ((outcome = 'no_op' AND adjustment_id IS NULL AND dispute_event_id IS NULL)
                OR (outcome = 'posted' AND adjustment_id IS NOT NULL AND dispute_event_id IS NULL)
                OR (outcome = 'rejected' AND adjustment_id IS NOT NULL AND dispute_event_id IS NULL))
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        foreach (['stock_counts', 'stock_adjustments', 'stock_count_dispute_events'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new LogicException('Count, adjustment or dispute history prevents destructive rollback.');
            }
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
