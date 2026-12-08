<?php

use App\Catalog\CatalogPrivateStorage;
use App\Identity\AdminIdentity;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3308),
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
$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$migrate = static function (string $path) use ($check): void {
    $status = Artisan::call('migrate', ['--path' => $path, '--force' => true, '--no-interaction' => true]);
    $check($status === 0, Artisan::output());
};

// Build the accepted pre-F02 identity baseline on this newly provisioned, isolated database.
foreach ([
    'database/migrations/0001_01_01_000001_create_cache_table.php',
    'database/migrations/0001_01_01_000002_create_jobs_table.php',
    'database/migrations/2026_12_06_000001_create_customer_identity_tables.php',
    'database/migrations/2026_12_06_000002_add_customer_identity_replay_status.php',
    'database/migrations/2026_12_06_000003_create_admin_identity_tables.php',
] as $path) {
    $migrate($path);
}

$identity = $app->make(AdminIdentity::class);
$identity->ensureSynthetic();
$identity->bootstrap('stage-b-upgrade-owner', 'Stage B Upgrade Owner', 'Synthetic upgrade phrase 2026');
$migrate('database/migrations/2026_12_07_000001_create_catalog_draft_tables.php');

$owner = DB::table('admin_users')->where('username', 'stage-b-upgrade-owner')->first();
$role = DB::table('admin_roles')->where('code', 'owner')->first();
$aCodes = array_map(static fn (int $n): string => sprintf('F02-API-%03d', $n), range(7, 14));
$beforeCodes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
$check(count(array_intersect($aCodes, $beforeCodes)) === 8, 'Stage A grants are absent before the B upgrade.');
$identity->newSession($owner, 'active', verified: true);
$adminSession = DB::table('admin_sessions')->where('admin_user_id', $owner->id)->whereNull('revoked_at')->first();
$check($adminSession !== null, 'Pre-upgrade admin session was not created.');

$customerId = DB::table('customers')->insertGetId([
    'public_id' => (string) Str::ulid(), 'firebase_project_id' => 'stage-b-upgrade-project',
    'firebase_uid' => 'stage-b-upgrade-customer', 'email' => 'stage-b-upgrade@example.test',
    'mobile' => '+201000000077', 'display_name' => 'Stage B Existing Customer', 'locale' => 'en',
    'status' => 'active', 'version' => 1, 'auth_version' => 7, 'auth_valid_after' => null,
    'created_at' => now(), 'updated_at' => now(),
]);
$customerHandle = hash('sha256', 'stage-b-existing-customer-session');
DB::table('customer_web_sessions')->insert([
    'handle_hash' => $customerHandle, 'customer_id' => $customerId,
    'firebase_session_cookie_ciphertext' => Crypt::encryptString('synthetic-stage-b-existing-cookie'),
    'csrf_hash' => hash('sha256', 'stage-b-existing-csrf'), 'auth_version' => 7,
    'created_at' => now(), 'expires_at' => now()->addDay(), 'revoked_at' => null,
]);
$categoryId = DB::table('categories')->insertGetId([
    'parent_id' => null, 'name_ar' => 'فئة ترقية', 'name_en' => 'Upgrade category',
    'regulatory_class' => 'synthetic', 'active' => false, 'version' => 2,
    'created_at' => now(), 'updated_at' => now(),
]);
$skuPublicId = (string) Str::ulid();
$skuId = DB::table('skus')->insertGetId([
    'sku_code' => 'STAGE-B-UPGRADE', 'public_id' => $skuPublicId, 'category_id' => $categoryId,
    'name_ar' => 'صنف ترقية', 'name_en' => 'Upgrade SKU', 'description_ar' => null, 'description_en' => null,
    'brand' => null, 'shade' => null, 'pack_variant' => 'Single', 'pack_units' => 1,
    'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
    'low_stock_threshold' => 0, 'near_expiry_days' => null, 'publication_status' => 'draft',
    'current_price' => null, 'currency' => 'EGP', 'version' => 2, 'created_at' => now(), 'updated_at' => now(),
]);
$receiptKey = (string) Str::uuid();
DB::table('idempotency_records')->insert([
    'actor_scope' => 'admin:'.$owner->id, 'operation' => 'F02-API-011', 'request_key' => $receiptKey,
    'request_hash' => hash('sha256', 'stage-b-existing-receipt'), 'state' => 'completed',
    'result_type' => 'sku', 'result_id' => $skuId, 'response_status' => 201,
    'safe_result' => json_encode(['id' => $skuPublicId], JSON_THROW_ON_ERROR),
    'created_at' => now(), 'updated_at' => now(),
]);
DB::table('audit_events')->insert([
    'actor_type' => 'admin', 'actor_admin_id' => $owner->id, 'subject_type' => 'sku', 'subject_id' => (string) $skuId,
    'event_type' => 'catalog.sku_created', 'correlation_id' => (string) Str::uuid(),
    'safe_metadata' => json_encode(['version' => 1], JSON_THROW_ON_ERROR), 'occurred_at' => now(), 'created_at' => now(),
]);
$before = [
    'auth_version' => (int) $owner->auth_version, 'role_version' => (int) $role->version,
    'grant_audits' => DB::table('audit_events')->where('event_type', 'catalog.evidence_grants_seeded')->count(),
    'customer_session' => DB::table('customer_web_sessions')->where('handle_hash', $customerHandle)->whereNull('revoked_at')->exists(),
    'audit_count' => DB::table('audit_events')->count(),
];
$check($before['customer_session'], 'Pre-upgrade customer session is unavailable.');
$check(Schema::hasTable('categories') && Schema::hasTable('skus') && Schema::hasTable('idempotency_records'), 'Stage A tables missing.');

$migrate('database/migrations/2026_12_07_000002_create_catalog_evidence_tables.php');
$ownerAfter = DB::table('admin_users')->where('id', $owner->id)->first();
$roleAfter = DB::table('admin_roles')->where('id', $role->id)->first();
$afterCodes = json_decode($roleAfter->permission_codes, true, flags: JSON_THROW_ON_ERROR);
$bCodes = ['F02-API-018', 'F02-API-020', 'F02-API-021', 'F02-API-026', 'F14-API-022', 'F14-API-023', 'F14-API-024'];
$check(array_diff($beforeCodes, $afterCodes) === [], 'Stage B removed an existing identity/Stage A grant.');
$check(array_values(array_diff($afterCodes, $beforeCodes)) === $bCodes, 'Stage B grant delta does not match its exact seven approved operations.');
$check((int) $ownerAfter->auth_version === $before['auth_version'] + 1, 'Stage B did not increment admin auth_version exactly once.');
$check((int) $roleAfter->version === $before['role_version'] + 1, 'Stage B did not increment owner role version exactly once.');
$check(DB::table('admin_sessions')->where('handle_hash', $adminSession->handle_hash)->whereNotNull('revoked_at')->exists(), 'Stage B did not revoke the old admin session.');
$check(DB::table('customer_web_sessions')->where('handle_hash', $customerHandle)->whereNull('revoked_at')->exists(), 'Stage B changed the existing customer session.');
$check((int) DB::table('customers')->where('id', $customerId)->value('auth_version') === 7, 'Stage B changed customer auth_version.');
$check(DB::table('categories')->where('id', $categoryId)->where('regulatory_class', 'synthetic')->where('version', 2)->exists(), 'Stage A category data did not survive.');
$check(DB::table('skus')->where('id', $skuId)->where('public_id', $skuPublicId)->where('version', 2)->exists(), 'Stage A SKU data did not survive.');
$check(DB::table('idempotency_records')->where('request_key', $receiptKey)->where('result_id', $skuId)->exists(), 'Stage A receipt did not survive.');
$check(DB::table('audit_events')->where('event_type', 'catalog.sku_created')->where('subject_id', (string) $skuId)->exists(), 'Stage A audit did not survive.');
$check(DB::table('audit_events')->where('event_type', 'catalog.evidence_grants_seeded')->count() === $before['grant_audits'] + 1, 'Stage B grant audit missing or duplicated.');

$rootPath = config('filesystems.disks.catalog_private.root');
$check(is_string($rootPath) && $rootPath !== '', 'Catalog root is not independently configured for this database.');
$app->make(CatalogPrivateStorage::class)->bindProfile();
$migrate('database/migrations/2026_12_07_000002_create_catalog_evidence_tables.php');
$ownerRepeated = DB::table('admin_users')->where('id', $owner->id)->first();
$roleRepeated = DB::table('admin_roles')->where('id', $role->id)->first();
$check((int) $ownerRepeated->auth_version === (int) $ownerAfter->auth_version, 'Repeated Stage B migration changed auth_version.');
$check((int) $roleRepeated->version === (int) $roleAfter->version, 'Repeated Stage B migration changed role version.');
$check(DB::table('audit_events')->where('event_type', 'catalog.evidence_grants_seeded')->count() === $before['grant_audits'] + 1, 'Repeated Stage B migration duplicated grant audit.');

echo json_encode([
    'result' => 'passed', 'port' => (int) getenv('DENTAL_MYSQL_TEST_PORT'), 'database' => DB::getDatabaseName(),
    'baseline' => 'accepted Stage A tables populated over identity schema', 'admin_session_revoked' => true,
    'customer_session_preserved' => true, 'preserved' => ['owner_identity', 'customer_identity', 'category', 'sku', 'receipt', 'audit'],
    'existing_grants_preserved' => $beforeCodes, 'added_grants' => $bCodes,
    'admin_auth_version_delta' => 1, 'owner_role_version_delta' => 1,
    'grant_audit_delta' => 1, 'repeat_b_migration_noop' => true,
], JSON_THROW_ON_ERROR).PHP_EOL;
