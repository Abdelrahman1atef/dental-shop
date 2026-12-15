<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

/**
 * The codes picking needs, on both paths a grant can take.
 *
 * A role has to carry the operation it calls and the permission behind it, so a code that is never granted makes the
 * endpoint unreachable by everybody, the owner included. The two paths are the ones a grant migration always has: an
 * owner provisioned after the codes existed, which gets them from `bootstrap()`, and an owner that predates them, which
 * gets them from the migration. Both are asserted against `AdminIdentity::PICKING`, the one list both paths read, so the
 * two cannot drift apart without this failing.
 */
final class F05PickGrantMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic picking owner phrase 2026';

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_freshly_provisioned_owner_holds_every_picking_code(): void
    {
        $this->owner();

        self::assertSame([], array_values(array_diff(AdminIdentity::PICKING, $this->codes())),
            'bootstrap() must grant every picking code, or the endpoint is unreachable by anybody.');
    }

    public function test_the_migration_grants_the_codes_to_an_owner_that_already_exists(): void
    {
        $this->owner();
        // The state an owner provisioned before these operations existed is in: the codes are not on the role.
        $this->withhold(AdminIdentity::PICKING);
        self::assertSame([], array_values(array_intersect(AdminIdentity::PICKING, $this->codes())));

        $migration = require database_path('migrations/2026_12_13_000009_grant_owner_picking_permissions.php');
        $migration->up();

        self::assertSame([], array_values(array_diff(AdminIdentity::PICKING, $this->codes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.grants_seeded')->count(),
            'A grant that leaves no record cannot be told apart from one that never ran.');

        // A second run is a no-op, which is what makes the migration safe to re-run after a failed deploy.
        $migration->up();
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.grants_seeded')->count());
    }

    public function test_the_migration_removes_the_codes_on_a_rollback(): void
    {
        $this->owner();
        $migration = require database_path('migrations/2026_12_13_000009_grant_owner_picking_permissions.php');

        $migration->down();

        self::assertSame([], array_values(array_intersect(AdminIdentity::PICKING, $this->codes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.grants_removed')->count());
    }

    public function test_the_command_migration_grants_only_its_three_codes_and_rolls_back_only_those(): void
    {
        $this->owner();
        // The state an owner who ran 000009 and nothing else is in: the first three operations and none of the commands.
        $this->withhold(['F05-API-004', 'F05-API-005', 'F05-API-006']);
        self::assertSame([], array_values(array_intersect(['F05-API-004', 'F05-API-005', 'F05-API-006'], $this->codes())));
        self::assertSame([], array_values(array_diff(['F05-API-001', 'F05-API-002', 'F05-API-003'], $this->codes())),
            'The fixture has to start from the state 000009 leaves, or the rollback assertion proves nothing.');

        $migration = require database_path('migrations/2026_12_13_000011_grant_owner_picking_command_permissions.php');
        $migration->up();
        self::assertSame([], array_values(array_diff(['F05-API-004', 'F05-API-005', 'F05-API-006'], $this->codes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.command_grants_seeded')->count());

        // The claim the body makes: rolling this back takes the three it added and leaves the earlier three alone. A
        // down() that removed the whole constant would pass a test that only counted what was gone.
        $migration->down();
        self::assertSame([], array_values(array_intersect(['F05-API-004', 'F05-API-005', 'F05-API-006'], $this->codes())));
        self::assertSame([], array_values(array_diff(['F05-API-001', 'F05-API-002', 'F05-API-003'], $this->codes())),
            'A rollback of the command grant must not take away what 000009 granted.');
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.command_grants_removed')->count());
    }

    public function test_the_handover_evidence_type_is_offered_to_the_dispatch_grant_and_to_nobody_else(): void
    {
        // A role carrying the staging operations and the pick write: the type is offered to stage and to read back
        // the staging metadata. It is not offered for the content read, because that read needs a parent binding this
        // type does not have yet, and offering it would list a type the endpoint answers 404 for.
        $this->login(['PERM-F05-PICK-WRITE', 'F05-API-009', 'F14-API-034', 'F14-API-035', 'F14-API-036']);
        $granted = $this->exchange('GET', self::BASE.'/me')->assertOk();
        foreach (['F14-API-034', 'F14-API-035'] as $operation) {
            self::assertContains('dispatch_handover',
                $granted->json('data.purchasing_access.procurement_evidence_types.'.$operation), $operation);
        }
        self::assertNotContains('dispatch_handover',
            $granted->json('data.purchasing_access.procurement_evidence_types.F14-API-036'));

        // The same role without the pick write: the operations are held and the type is still withheld, which is the
        // widening this rule was written not to make. The role is the one thing that changed.
        $this->login(['F05-API-009', 'F14-API-034', 'F14-API-035', 'F14-API-036']);
        $without = $this->exchange('GET', self::BASE.'/me')->assertOk();
        foreach (['F14-API-034', 'F14-API-035'] as $operation) {
            self::assertNotContains('dispatch_handover',
                $without->json('data.purchasing_access.procurement_evidence_types.'.$operation), $operation);
        }

        // The owner, from bootstrap: staging only. He holds F14-API-034 through OWNER_RECEIPT_INTAKE and holds
        // neither 035 nor 036 for any evidence type, so 034 is the whole claim here. Reading a handover document
        // back needs a role that carries 036, exactly as reading any other document back does.
        $this->login([], true);
        $owner = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertContains('dispatch_handover',
            $owner->json('data.purchasing_access.procurement_evidence_types.F14-API-034'));
        self::assertNotContains('dispatch_handover',
            $owner->json('data.purchasing_access.procurement_evidence_types.F14-API-035'));
    }

    public function test_the_owner_projection_offers_the_shipment_reads_as_reads(): void
    {
        // A code the role holds but the projection never classifies as a read is a screen nobody can open:
        // `ShipmentsPanel.tsx:37` returns nothing without F05-API-010 in the projected read list, and the owner holds
        // both codes through bootstrap. The two lists this asserts against are `PURCHASING_READ`, which decides the
        // classification, and `PURCHASING_SOURCE_PERMISSIONS`, which decides whether the code is evaluated at all.
        $this->login([], true);
        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();

        foreach (['F05-API-010', 'F05-API-011'] as $operation) {
            self::assertContains($operation, $me->json('data.purchasing_access.read_operations'),
                $operation.' is a read operation, and a screen gates on it.');
            self::assertNotContains($operation, $me->json('data.purchasing_access.write_operations'),
                $operation.' must not be projected as a write.');
        }
    }

    public function test_a_staff_account_without_the_write_code_is_refused_by_the_endpoint(): void
    {
        // The read code and the read operation, and nothing that lets it create a pick: the endpoint carries the
        // permission this PR exists for, so the refusal has to come from the endpoint and not only from the role list.
        $this->login(['PERM-F05-PICK-READ', 'F05-API-001']);
        $this->exchange('POST', self::BASE.'/picks', ['order_id' => '1',
            'items' => [['reservation_id' => '1', 'quantity' => 1]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"order-1-v1"'])->assertStatus(403);
        self::assertSame(0, DB::table('picks')->count());
    }

    public function test_the_owner_without_the_order_tag_gets_the_precondition_not_a_pick(): void
    {
        $this->login([], true);
        $response = $this->exchange('POST', self::BASE.'/picks', ['order_id' => '1',
            'items' => [['reservation_id' => '1', 'quantity' => 1]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);

        $response->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        self::assertSame(0, DB::table('picks')->count());
    }

    private function owner(): void
    {
        app(AdminIdentity::class)->bootstrap('pick-'.Str::lower(Str::random(8)), 'Synthetic Picking Owner', self::PASSWORD);
    }

    /** @return list<string> */
    private function codes(): array
    {
        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($codes);

        return array_values($codes);
    }

    /** @param list<string> $withheld */
    private function withhold(array $withheld): void
    {
        DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode(
            array_values(array_diff($this->codes(), $withheld)), JSON_THROW_ON_ERROR), 'updated_at' => now()]);
    }

    private function login(array $permissions, bool $owner = false, array $withheld = []): string
    {
        $now = now();
        $username = 'settings-'.Str::lower(Str::random(8));
        if ($owner) {
            app(AdminIdentity::class)->bootstrap($username, 'Synthetic Settings Owner', self::PASSWORD);
            $staffId = (string) DB::table('admin_users')->where('username', $username)->value('id');
            if ($withheld !== []) {
                $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
                    true, flags: JSON_THROW_ON_ERROR);
                DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode(
                    array_values(array_diff($codes, $withheld)), JSON_THROW_ON_ERROR), 'updated_at' => $now]);
            }
            DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        } else {
            $staffId = (string) DB::table('admin_users')->insertGetId(['username' => $username,
                'display_name' => 'Synthetic Settings Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
                'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
                'created_at' => $now, 'updated_at' => $now]);
            $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-settings-'.Str::lower(Str::random(6)),
                'name' => 'Synthetic Settings Staff', 'permission_codes' => json_encode(array_values(array_unique($permissions)),
                    JSON_THROW_ON_ERROR), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
                'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        }
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp', 'enrollment_state' => 'active',
            'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username, 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();

        return $staffId;
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }
}
