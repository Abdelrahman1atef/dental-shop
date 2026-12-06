<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';
            $table->id();
            $table->char('public_id', 26)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('firebase_project_id', 128)->collation('utf8mb4_0900_as_cs');
            $table->string('firebase_uid', 128)->collation('utf8mb4_0900_as_cs');
            $table->string('email', 254)->collation('utf8mb4_0900_as_ci')->unique();
            $table->string('mobile', 20);
            $table->string('display_name', 150)->nullable();
            $table->string('locale', 40)->nullable();
            $table->string('status', 40)->default('active');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('auth_version')->default(1);
            $table->dateTime('auth_valid_after', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['firebase_project_id', 'firebase_uid'], 'customers_firebase_identity_unique');
            $table->index('mobile', 'customers_mobile_index');
            $table->index(['status', 'id'], 'customers_status_id_index');
        });
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_status_check CHECK (status IN ('active','disabled'))");
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_locale_check CHECK (locale IS NULL OR locale IN ('ar','en'))");
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_version_check CHECK (version >= 1)');
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_auth_version_check CHECK (auth_version >= 1)');

        Schema::create('customer_web_sessions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';
            $table->char('handle_hash', 64)->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->text('firebase_session_cookie_ciphertext');
            $table->char('csrf_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedInteger('auth_version');
            $table->dateTime('created_at', 6);
            $table->dateTime('expires_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->index(['customer_id', 'revoked_at'], 'customer_web_sessions_customer_index');
            $table->index('expires_at', 'customer_web_sessions_expiry_index');
        });
        DB::statement('ALTER TABLE customer_web_sessions ADD CONSTRAINT customer_web_sessions_auth_version_check CHECK (auth_version >= 1)');

        Schema::create('customer_identity_idempotency', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_as_cs';
            $table->id();
            $table->string('firebase_project_id', 128)->collation('utf8mb4_0900_as_cs');
            $table->string('firebase_uid', 128)->collation('utf8mb4_0900_as_cs');
            $table->string('operation', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('request_key', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('request_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedSmallInteger('response_status')->default(201);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->dateTime('created_at', 6);
            $table->unique(['firebase_project_id', 'firebase_uid', 'operation', 'request_key'], 'customer_identity_idempotency_intent_unique');
            $table->index('created_at', 'customer_identity_idempotency_created_index');
        });

        if (Schema::hasTable('audit_events')) {
            DB::statement('ALTER TABLE audit_events ADD CONSTRAINT audit_events_customer_actor_fk FOREIGN KEY (actor_customer_id) REFERENCES customers(id) ON DELETE RESTRICT');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && DB::table('customers')->exists()) {
            throw new RuntimeException('Customer identity tables contain records and cannot be rolled back destructively.');
        }
        if (Schema::hasTable('audit_events')) {
            DB::statement('ALTER TABLE audit_events DROP FOREIGN KEY audit_events_customer_actor_fk');
        }
        Schema::dropIfExists('customer_identity_idempotency');
        Schema::dropIfExists('customer_web_sessions');
        Schema::dropIfExists('customers');
    }
};
