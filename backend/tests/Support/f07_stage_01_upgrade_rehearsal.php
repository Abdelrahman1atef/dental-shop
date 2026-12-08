<?php

use App\Identity\AdminIdentity;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3315),
    'database.connections.mysql.database' => 'dental_shop_test',
    'database.connections.mysql.username' => 'dental_test',
    'database.connections.mysql.password' => 'synthetic-local-test',
    'database.connections.mysql.url' => null,
    'database.connections.mysql.unix_socket' => null,
    'admin_identity.enabled' => true,
    'admin_identity.owner_preview' => false,
    'app.key' => 'base64:'.base64_encode(str_repeat('u', 32)),
]);
DB::purge('mysql');

if (! app()->environment('testing') || getenv('DENTAL_MYSQL_TEST') !== '1'
    || (int) getenv('DENTAL_MYSQL_TEST_PORT') !== (int) config('database.connections.mysql.port')
    || DB::getDriverName() !== 'mysql' || DB::getDatabaseName() !== 'dental_shop_test'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || config('database.connections.mysql.username') !== 'dental_test'
    || config('database.connections.mysql.url') !== null) {
    throw new RuntimeException('F07 migration rehearsal requires the exact isolated synthetic MySQL profile.');
}
app()->make(AdminIdentity::class)->ensureSynthetic();

$phase = $argv[1] ?? '';
$now = now()->utc();
$identity = app(AdminIdentity::class);

if ($phase === 'seed') {
    if (Schema::hasTable('distributors') || DB::table('admin_users')->exists()
        || DB::table('admin_roles')->exists() || DB::table('categories')->exists()
        || DB::table('skus')->exists() || DB::table('document_evidence')->exists()) {
        throw new RuntimeException('Upgrade fixture requires the named baseline schema to be empty.');
    }
    DB::transaction(function () use ($now, $identity): void {
        $actorId = DB::table('admin_users')->insertGetId([
            'username' => 'f07-upgrade-synthetic-owner', 'display_name' => 'F07 Upgrade Fixture',
            'password_hash' => password_hash('Synthetic upgrade fixture only', PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $roleId = DB::table('admin_roles')->insertGetId([
            'code' => 'fixture-purchasing', 'name' => 'Fixture purchasing',
            'permission_codes' => json_encode(['PERM-05', 'PERM-06'], JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('admin_role_assignments')->insert([
            'admin_user_id' => $actorId, 'role_id' => $roleId, 'assigned_by' => $actorId,
            'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'parent_id' => null, 'name_ar' => 'اختبار ترقية اصطناعي', 'name_en' => 'F07 upgrade fixture',
            'regulatory_class' => null, 'active' => false, 'version' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $skuId = DB::table('skus')->insertGetId([
            'sku_code' => 'F07-UPGRADE-SYNTHETIC', 'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'category_id' => $categoryId, 'name_ar' => 'صنف ترقية اصطناعي', 'name_en' => 'F07 upgrade SKU',
            'pack_variant' => 'Single synthetic pack', 'pack_units' => 1, 'tracking_mode' => 'untracked',
            'expiry_required' => false, 'min_remaining_days' => null, 'low_stock_threshold' => null,
            'near_expiry_days' => null, 'publication_status' => 'draft', 'current_price' => null,
            'currency' => 'EGP', 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('document_evidence')->insert([
            'created_at' => $now, 'storage_key' => 'synthetic/f07-upgrade-fixture.pdf',
            'sha256' => str_repeat('a', 64), 'mime_type' => 'application/pdf', 'byte_size' => 64,
            'document_type' => 'catalog_product_evidence', 'original_name' => 'synthetic-fixture.pdf',
            'provided_by_admin_id' => $actorId, 'provided_by_customer_id' => null,
            'source_label' => 'Synthetic migration test fixture',
        ]);
        $documentId = (string) DB::getPdo()->lastInsertId();
        $handle = str_repeat('h', 43);
        $csrf = 'synthetic-upgrade-csrf-value';
        DB::table('admin_sessions')->insert([
            'handle_hash' => $identity->digest('session', $handle), 'admin_user_id' => $actorId,
            'auth_version' => 1, 'stage' => 'active', 'issued_at' => $now, 'last_activity_at' => $now,
            'absolute_expires_at' => $now->copy()->addHours(8), 'mfa_verified_at' => null,
            'revoked_at' => null, 'csrf_state' => Crypt::encryptString($csrf),
        ]);
        DB::table('audit_events')->insert([
            'created_at' => $now, 'actor_type' => 'admin', 'actor_admin_id' => $actorId,
            'event_type' => 'f07.upgrade_fixture', 'subject_type' => 'sku', 'subject_id' => $skuId,
            'correlation_id' => (string) Str::uuid(), 'safe_metadata' => json_encode(['fixture' => true]),
            'occurred_at' => $now,
        ]);
        DB::table('idempotency_records')->insert([
            'actor_scope' => 'admin:'.$actorId, 'operation' => 'F02-API-013',
            'request_key' => '123e4567-e89b-42d3-a456-426614174001', 'request_hash' => str_repeat('b', 64),
            'state' => 'completed', 'result_type' => 'sku', 'result_id' => $skuId,
            'response_status' => 201, 'safe_result' => json_encode(['id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'version' => 1]),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $request = Request::create('/', 'GET', [], [AdminIdentity::COOKIE => $handle]);
        $session = $identity->session($request);
        if (! $session || (string) $session->admin_user_id !== (string) $actorId) {
            throw new RuntimeException('Synthetic admin session did not resolve before migration.');
        }
        echo json_encode(['phase' => 'seeded', 'actor_id' => (string) $actorId,
            'role_id' => (string) $roleId, 'category_id' => (string) $categoryId,
            'sku_id' => (string) $skuId, 'document_id' => $documentId,
            'session_hash' => bin2hex($identity->digest('session', $handle)),
            'sku_public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'], JSON_THROW_ON_ERROR).PHP_EOL;
    });

    exit(0);
}

if ($phase === 'verify') {
    if (! Schema::hasTable('distributors') || DB::table('admin_users')->where('username', 'f07-upgrade-synthetic-owner')->count() !== 1
        || DB::table('categories')->where('name_en', 'F07 upgrade fixture')->count() !== 1
        || DB::table('skus')->where('sku_code', 'F07-UPGRADE-SYNTHETIC')->count() !== 1
        || DB::table('document_evidence')->where('storage_key', 'synthetic/f07-upgrade-fixture.pdf')->count() !== 1
        || DB::table('admin_sessions')->count() !== 1 || DB::table('admin_role_assignments')->count() !== 1
        || DB::table('audit_events')->where('event_type', 'f07.upgrade_fixture')->count() !== 1
        || DB::table('idempotency_records')->where('operation', 'F02-API-013')->count() !== 1) {
        throw new RuntimeException('Populated baseline rows changed or are missing after the F07 migration.');
    }
    if (DB::table('admin_roles')->whereRaw("JSON_SEARCH(permission_codes, 'one', 'F07-API-%') IS NOT NULL")->exists()) {
        throw new RuntimeException('Unapproved F07 permission seed was introduced.');
    }
    $session = $identity->session(Request::create('/', 'GET', [], [AdminIdentity::COOKIE => str_repeat('h', 43)]));
    if (! $session || (string) $session->admin_user_id !== (string) DB::table('admin_users')->where('username', 'f07-upgrade-synthetic-owner')->value('id')) {
        throw new RuntimeException('Existing session no longer resolves after migration.');
    }
    $documentId = (string) DB::table('document_evidence')->where('storage_key', 'synthetic/f07-upgrade-fixture.pdf')->value('id');
    $distributorId = DB::table('distributors')->where('terms_document_id', $documentId)->value('id');
    if ($distributorId === null) {
        $distributorId = DB::table('distributors')->insertGetId([
            'created_at' => $now, 'updated_at' => $now, 'legal_name' => 'Synthetic FK fixture',
            'contact_details' => null, 'terms_document_id' => $documentId, 'status' => 'pending', 'version' => 1,
        ]);
    }
    try {
        DB::table('document_evidence')->where('id', $documentId)->delete();
        throw new RuntimeException('Document FK did not enforce RESTRICT.');
    } catch (QueryException) {
        // Expected: the distributor retains a canonical evidence FK.
    }
    echo json_encode(['phase' => 'verified', 'preserved_rows' => [
        'admin_users' => DB::table('admin_users')->count(), 'admin_roles' => DB::table('admin_roles')->count(),
        'admin_role_assignments' => DB::table('admin_role_assignments')->count(), 'admin_sessions' => DB::table('admin_sessions')->count(),
        'categories' => DB::table('categories')->count(), 'skus' => DB::table('skus')->count(),
        'document_evidence' => DB::table('document_evidence')->count(), 'audit_events' => DB::table('audit_events')->count(),
        'idempotency_records' => DB::table('idempotency_records')->count(), 'distributors' => DB::table('distributors')->count(),
    ], 'distributor_id' => (string) $distributorId, 'session_active' => true, 'f07_grant_seeded' => false], JSON_THROW_ON_ERROR).PHP_EOL;

    exit(0);
}

throw new RuntimeException('Expected phase: seed or verify.');
