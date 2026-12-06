<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();

        DB::statement(<<<'SQL'
            CREATE TABLE admin_users (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              username VARCHAR(120) NOT NULL UNIQUE,
              display_name VARCHAR(150) NOT NULL,
              password_hash VARCHAR(255) NULL,
              status VARCHAR(40) NOT NULL CHECK (status IN ('active','disabled')),
              version INT UNSIGNED NOT NULL DEFAULT 1 CHECK (version >= 1),
              auth_version INT UNSIGNED NOT NULL DEFAULT 1 CHECK (auth_version >= 1),
              last_login_at DATETIME(6) NULL,
              mfa_initialized_at DATETIME(6) NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE admin_roles (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              code VARCHAR(60) NOT NULL UNIQUE,
              name VARCHAR(120) NOT NULL,
              permission_codes JSON NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1 CHECK (version >= 1),
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE admin_role_assignments (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              admin_user_id BIGINT UNSIGNED NOT NULL,
              role_id BIGINT UNSIGNED NOT NULL,
              assigned_by BIGINT UNSIGNED NOT NULL,
              assigned_at DATETIME(6) NOT NULL,
              revoked_by BIGINT UNSIGNED NULL,
              revoked_at DATETIME(6) NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              active_marker TINYINT GENERATED ALWAYS AS (IF(revoked_at IS NULL,1,NULL)) STORED,
              UNIQUE KEY active_grant (admin_user_id,role_id,active_marker),
              KEY assignments_status (admin_user_id,revoked_at),
              FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE RESTRICT,
              FOREIGN KEY (assigned_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (revoked_by) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE admin_owner_bootstrap (
              marker TINYINT UNSIGNED PRIMARY KEY CHECK (marker = 1),
              owner_id BIGINT UNSIGNED NOT NULL UNIQUE,
              created_at DATETIME(6) NOT NULL,
              FOREIGN KEY (owner_id) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE auth_factors (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              admin_user_id BIGINT UNSIGNED NOT NULL,
              factor_type VARCHAR(40) NOT NULL CHECK (factor_type = 'totp'),
              enrollment_state VARCHAR(30) NOT NULL CHECK (enrollment_state IN ('pending','active','revoked')),
              secret_ciphertext TEXT NULL,
              enrollment_binding BINARY(32) NULL,
              enrollment_expires_at DATETIME(6) NULL,
              last_accepted_step BIGINT UNSIGNED NULL,
              verified_at DATETIME(6) NULL,
              revoked_at DATETIME(6) NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              active_marker TINYINT GENERATED ALWAYS AS (IF(enrollment_state = 'active',1,NULL)) STORED,
              pending_marker TINYINT GENERATED ALWAYS AS (IF(enrollment_state = 'pending',1,NULL)) STORED,
              UNIQUE KEY single_active_factor (admin_user_id,active_marker),
              UNIQUE KEY single_pending_factor (admin_user_id,pending_marker),
              KEY pending_expiry (enrollment_expires_at),
              KEY factor_state (admin_user_id,enrollment_state),
              CHECK ((enrollment_state = 'revoked') = (secret_ciphertext IS NULL)),
              CHECK (enrollment_state <> 'pending' OR (enrollment_binding IS NOT NULL AND enrollment_expires_at IS NOT NULL)),
              CHECK (enrollment_state <> 'active' OR last_accepted_step IS NOT NULL),
              FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE admin_security_proofs (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              admin_user_id BIGINT UNSIGNED NOT NULL,
              purpose VARCHAR(32) NOT NULL CHECK (purpose IN ('activation','totp_challenge','recovery_code','owner_emergency','staff_recovery')),
              secret_hash BINARY(32) NULL,
              issued_by BIGINT UNSIGNED NULL,
              reason_code VARCHAR(80) NULL,
              auth_version INT UNSIGNED NULL,
              session_binding BINARY(32) NULL,
              issued_at DATETIME(6) NOT NULL,
              expires_at DATETIME(6) NULL,
              consumed_at DATETIME(6) NULL,
              revoked_at DATETIME(6) NULL,
              current_marker TINYINT GENERATED ALWAYS AS (IF(consumed_at IS NULL AND revoked_at IS NULL,1,NULL)) STORED,
              UNIQUE KEY current_proof (admin_user_id,purpose,current_marker),
              KEY expire_proof (purpose,expires_at),
              KEY issued_proof (admin_user_id,purpose,issued_at),
              CHECK ((purpose = 'totp_challenge') = (secret_hash IS NULL)),
              CHECK (purpose NOT IN ('activation','totp_challenge','staff_recovery') OR expires_at IS NOT NULL),
              CHECK (purpose <> 'totp_challenge' OR (auth_version IS NOT NULL AND session_binding IS NOT NULL)),
              FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (issued_by) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE admin_sessions (
              handle_hash BINARY(32) PRIMARY KEY,
              admin_user_id BIGINT UNSIGNED NULL,
              auth_version INT UNSIGNED NULL,
              stage VARCHAR(32) NOT NULL CHECK (stage IN ('transport','active','enrollment_required','mfa_required','recovery_enrollment')),
              issued_at DATETIME(6) NOT NULL,
              last_activity_at DATETIME(6) NOT NULL,
              absolute_expires_at DATETIME(6) NOT NULL,
              mfa_verified_at DATETIME(6) NULL,
              revoked_at DATETIME(6) NULL,
              csrf_state TEXT NOT NULL,
              KEY session_account (admin_user_id,revoked_at),
              KEY session_expiry (absolute_expires_at),
              CHECK (stage = 'transport' OR (admin_user_id IS NOT NULL AND auth_version IS NOT NULL)),
              CHECK (stage = 'active' OR mfa_verified_at IS NULL),
              FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE audit_events (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              actor_type VARCHAR(40) NOT NULL CHECK (actor_type IN ('admin','customer','system','provider')),
              actor_admin_id BIGINT UNSIGNED NULL,
              actor_customer_id BIGINT UNSIGNED NULL,
              event_type VARCHAR(80) NOT NULL,
              subject_type VARCHAR(40) NULL,
              subject_id BIGINT UNSIGNED NULL,
              correlation_id VARCHAR(120) NOT NULL,
              safe_metadata JSON NULL,
              occurred_at DATETIME(6) NOT NULL,
              KEY audit_subject (subject_type,subject_id,occurred_at),
              KEY audit_actor (actor_admin_id,occurred_at),
              KEY audit_event (event_type,occurred_at),
              KEY audit_expiry (occurred_at,id),
              FOREIGN KEY (actor_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        // The customer FK is deferred until the customer principal table exists.
        DB::statement(<<<'SQL'
            CREATE TABLE identity_audit_holds (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              audit_event_id BIGINT UNSIGNED NOT NULL,
              reason_reference VARCHAR(120) NOT NULL,
              placed_at DATETIME(6) NOT NULL,
              released_at DATETIME(6) NULL,
              UNIQUE KEY hold_reference (audit_event_id,reason_reference),
              KEY hold_active (audit_event_id,released_at),
              FOREIGN KEY (audit_event_id) REFERENCES audit_events(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE admin_identity_replays (
              actor_id BIGINT UNSIGNED NOT NULL,
              operation VARCHAR(96) NOT NULL,
              request_key CHAR(36) CHARACTER SET ascii NOT NULL,
              request_hash CHAR(64) CHARACTER SET ascii NOT NULL,
              safe_result JSON NOT NULL,
              created_at DATETIME(6) NOT NULL,
              PRIMARY KEY (actor_id,operation,request_key),
              FOREIGN KEY (actor_id) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        foreach (['admin_identity_replays', 'identity_audit_holds', 'audit_events', 'admin_sessions', 'admin_security_proofs', 'auth_factors', 'admin_owner_bootstrap', 'admin_role_assignments', 'admin_roles', 'admin_users'] as $table) {
            DB::getSchemaBuilder()->dropIfExists($table);
        }
    }
};
