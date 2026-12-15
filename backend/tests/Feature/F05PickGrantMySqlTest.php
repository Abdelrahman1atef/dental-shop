<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Purchasing\ProcurementEvidenceController;
use Illuminate\Http\UploadedFile;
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
        // The owner holds the picking write permission, so the session offers the handover type for staging, metadata
        // and content. Without it the console has no evidence id to send and every dispatch it could send is a 422.
        $this->login([], true);
        $owner = $this->exchange('GET', self::BASE.'/me')->assertOk();
        foreach (['F14-API-034', 'F14-API-035', 'F14-API-036'] as $operation) {
            self::assertContains('dispatch_handover',
                $owner->json('data.procurement_evidence_types.'.$operation), $operation);
        }

        // A staff session with the order read and nothing that can dispatch: the type is not offered, which is what
        // keeps the widening to the admins who could already hand an order over.
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011']);
        $staff = $this->exchange('GET', self::BASE.'/me')->assertOk();
        foreach (['F14-API-034', 'F14-API-035', 'F14-API-036'] as $operation) {
            self::assertNotContains('dispatch_handover',
                $staff->json('data.procurement_evidence_types.'.$operation), $operation);
        }
    }

    /**
     * The type being offered is not the type being accepted.
     *
     * F14-API-034 keeps its own list of document types, and a type the session offers but the endpoint does not name
     * stages nothing: the console would build a handover form whose every submission came back a 422. The two paths
     * are asserted together, because only the pair is worth anything - offered and refused is worse than absent.
     */
    public function test_the_handover_document_is_staged_by_the_dispatch_grant_and_by_nobody_else(): void
    {
        $this->login([], true);
        $upload = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'dispatch_handover'],
            UploadedFile::fake()->createWithContent('handover.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        self::assertSame('dispatch_handover', $upload->json('data.document_type'));
        self::assertSame('dispatch_handover', DB::table('document_evidence')
            ->where('id', (string) $upload->json('data.id'))->value('document_type'));

        // The order read without the pick write: the session withholds the type, and the endpoint refuses a caller
        // that asks for it anyway, so the grant is enforced where the bytes are written rather than only in the menu.
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011']);
        $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'dispatch_handover'],
            UploadedFile::fake()->createWithContent('handover.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(403);
        self::assertSame(1, DB::table('document_evidence')->where('document_type', 'dispatch_handover')->count());
    }

    /**
     * The two document-type lists cannot drift.
     *
     * A type added to the session projection and forgotten by the endpoint is offered and then refused, which is how
     * `dispatch_handover` would have failed had the grant rule been written without it. The endpoint may name more
     * types than the session offers - `payment_qr` is staged by the storefront path - so the assertion is a subset.
     */
    public function test_every_evidence_type_the_session_offers_is_one_the_endpoint_stages(): void
    {
        $accepted = (new \ReflectionClass(ProcurementEvidenceController::class))->getConstant('TYPES');
        self::assertIsArray($accepted);
        self::assertSame([], array_values(array_diff(AdminIdentity::PROCUREMENT_EVIDENCE_TYPES, $accepted)),
            'a type the session offers has to be a type the staging endpoint accepts, or the picker builds a form it cannot submit');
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

    /**
     * A multipart call, the only shape F14-API-034 accepts: the bytes are the evidence.
     *
     * The failure a staging test most often hides is a database refusal, and echoing its bindings into CI is not an
     * option, so a QueryException is reported by constraint name and document type only.
     */
    private function multipart(string $method, string $path, array $fields, UploadedFile $file, array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '',
            'CONTENT_TYPE' => 'multipart/form-data; boundary=synthetic-test-boundary'];
        $response = $this->call($method, $path, $fields, $this->cookies, ['file' => $file], $server);
        if ($response->exception instanceof \Illuminate\Database\QueryException) {
            $error = $response->exception;
            $detail = (string) ($error->errorInfo[2] ?? '');
            preg_match("/(?:constraint|column| key) ['`]?([A-Za-z0-9_]+)['`]?/i", $detail, $identifier);
            self::fail('Synthetic evidence SQLSTATE '.($error->errorInfo[0] ?? 'unknown').'/'.($error->errorInfo[1] ?? 'unknown')
                .' on '.($identifier[1] ?? 'unnamed constraint').' for '.($fields['document_type'] ?? 'unspecified type'));
        }
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }

    private static function validPdf(): string
    {
        $prefix = "%PDF-1.4\n% Synthetic handover fixture\n";
        $body = $prefix."1 0 obj\n<< /Type /Catalog >>\nendobj\n";
        $xref = strlen($body);
        $body .= "xref\n0 2\n0000000000 65535 f \n".sprintf('%010d', strlen($prefix))." 00000 n \n";

        return $body."trailer\n<< /Size 2 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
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
