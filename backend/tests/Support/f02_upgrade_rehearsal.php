<?php

use App\Identity\AdminIdentity;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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
]);
DB::purge('mysql');
$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$identity = $app->make(AdminIdentity::class);
$identity->bootstrap('upgrade-owner', 'Upgrade Owner', 'Synthetic phrase with spaces 2026');
$owner = DB::table('admin_users')->where('username', 'upgrade-owner')->first();
$role = DB::table('admin_roles')->where('code', 'owner')->first();
$oldCodes = ['PERM-21', 'PERM-20'];
DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode($oldCodes, JSON_THROW_ON_ERROR)]);
$customerId = DB::table('customers')->insertGetId([
    'public_id' => (string) Str::ulid(), 'firebase_project_id' => 'synthetic-upgrade-project',
    'firebase_uid' => 'upgrade-fixture-uid', 'email' => 'upgrade-fixture@example.test',
    'mobile' => '+201000000001', 'display_name' => 'Existing Synthetic Customer', 'locale' => 'en',
    'status' => 'active', 'version' => 1, 'auth_version' => 7, 'created_at' => now(), 'updated_at' => now(),
]);
$customerSessionHash = hash('sha256', 'existing-customer-session');
DB::table('customer_web_sessions')->insert([
    'handle_hash' => $customerSessionHash, 'customer_id' => $customerId,
    'firebase_session_cookie_ciphertext' => Crypt::encryptString('synthetic-existing-session'),
    'csrf_hash' => hash('sha256', 'existing-customer-csrf'), 'auth_version' => 7,
    'created_at' => now(), 'expires_at' => now()->addDay(), 'revoked_at' => null,
]);
$identity->newSession($owner, 'enrollment_required');
$before = ['auth_version' => (int) $owner->auth_version, 'role_version' => (int) $role->version,
    'customer_id' => $customerId, 'audit_count' => DB::table('audit_events')->count()];

$exit = Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_07_000001_create_catalog_draft_tables.php', '--force' => true]);
$check($exit === 0, Artisan::output());
$freshOwner = DB::table('admin_users')->where('id', $owner->id)->first();
$freshRole = DB::table('admin_roles')->where('id', $role->id)->first();
$codes = json_decode($freshRole->permission_codes, true, flags: JSON_THROW_ON_ERROR);
$session = DB::table('admin_sessions')->where('admin_user_id', $owner->id)->first();
$grantAudit = DB::table('audit_events')->where('event_type', 'catalog.grants_seeded')->first();
$check((int) $freshOwner->auth_version === $before['auth_version'] + 1, 'Upgrade did not increment auth_version once.');
$check((int) $freshRole->version === $before['role_version'] + 1, 'Upgrade did not increment owner role version once.');
$check(array_values(array_diff($oldCodes, $codes)) === [], 'Upgrade removed an existing identity permission.');
$check(count(array_intersect($codes, array_map(static fn (int $n): string => sprintf('F02-API-%03d', $n), range(7, 14)))) === 8, 'Upgrade did not seed all Stage A grants.');
$check($session?->revoked_at !== null, 'Upgrade did not revoke the preexisting admin session.');
$check(DB::table('customers')->where('id', $customerId)->value('auth_version') === 7, 'Upgrade changed the existing customer identity.');
$check(DB::table('customer_web_sessions')->where('handle_hash', $customerSessionHash)->whereNull('revoked_at')->exists(), 'Upgrade changed the existing customer session.');
$check($grantAudit !== null, 'Upgrade did not persist its grant audit event.');
$audit = json_decode($grantAudit->safe_metadata, true, flags: JSON_THROW_ON_ERROR);
$check(count($audit['operations'] ?? []) === 8, 'Grant audit did not record the eight added operations.');

$firstCounts = ['audit' => DB::table('audit_events')->where('event_type', 'catalog.grants_seeded')->count(),
    'owner_version' => (int) $freshOwner->auth_version, 'role_version' => (int) $freshRole->version];
$exit = Artisan::call('migrate', ['--force' => true]);
$check($exit === 0, Artisan::output());
$afterOwner = DB::table('admin_users')->where('id', $owner->id)->first();
$afterRole = DB::table('admin_roles')->where('id', $role->id)->first();
$check(DB::table('audit_events')->where('event_type', 'catalog.grants_seeded')->count() === $firstCounts['audit'], 'Repeated migrate duplicated grant audit.');
$check((int) $afterOwner->auth_version === $firstCounts['owner_version'] && (int) $afterRole->version === $firstCounts['role_version'], 'Repeated migrate changed versions.');

echo json_encode(['result' => 'passed', 'baseline' => 'accepted pre-F02 identity schema with existing owner/customer/session',
    'customer_id' => (string) $customerId, 'existing_permissions' => $oldCodes,
    'added_permissions' => $audit['operations'], 'auth_version' => (int) $afterOwner->auth_version,
    'owner_role_version' => (int) $afterRole->version, 'session_revoked' => true,
    'grant_audit_count' => $firstCounts['audit'], 'repeat_migrate_noop' => true], JSON_THROW_ON_ERROR).PHP_EOL;
