<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\MySqlSuiteTestCase;

/**
 * The codes the cost records need, on both paths a grant can take.
 *
 * A role has to carry the operation it calls and the permission behind it, so a code that is never granted makes the
 * endpoint unreachable by everybody, the owner included. The two paths are the ones a grant migration always has: an
 * owner provisioned after the codes existed, which gets them from `bootstrap()`, and an owner that predates them, which
 * gets them from the migration. Both are asserted against `AdminIdentity::REPORTING`, the one list both paths read, so
 * the two cannot drift apart without this failing.
 */
final class F11ReportingGrantMySqlTest extends MySqlSuiteTestCase
{
    private const PASSWORD = 'Synthetic reporting owner phrase 2026';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_freshly_provisioned_owner_holds_every_reporting_code(): void
    {
        $this->owner();

        self::assertSame([], array_values(array_diff(AdminIdentity::REPORTING, $this->codes())),
            'bootstrap() must grant every reporting code, or the cost records are unreachable by anybody.');
    }

    public function test_the_reporting_migration_grants_its_own_codes_and_rolls_back_only_those(): void
    {
        $this->owner();
        // The state an owner provisioned before the cost records existed is in: the reporting codes are not on the
        // role, and the earlier grants are.
        $this->withhold(AdminIdentity::REPORTING);
        self::assertSame([], array_values(array_intersect(AdminIdentity::REPORTING, $this->codes())));
        self::assertSame([], array_values(array_diff(['F05-API-001', 'F08-API-004', 'F08-API-006'], $this->codes())),
            'The fixture has to start from an owner that already holds the earlier grants, or the rollback proves nothing.');

        $migration = require database_path('migrations/2026_12_13_000020_grant_owner_reporting_permissions.php');
        $migration->up();
        self::assertSame([], array_values(array_diff(AdminIdentity::REPORTING, $this->codes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'reporting.grants_seeded')->count(),
            'A grant that leaves no record cannot be told apart from one that never ran.');
        // The operations this migration must never touch: the picking and COD codes belong to earlier migrations.
        self::assertSame([], array_values(array_diff(['F05-API-001', 'F08-API-004', 'F08-API-006'], $this->codes())));
        $migration->up();
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'reporting.grants_seeded')->count(),
            'A second run is a no-op, which is what makes the migration safe to re-run after a failed deploy.');

        // The claim the body makes: the rollback takes the reporting codes and leaves the earlier grants alone.
        $migration->down();
        self::assertSame([], array_values(array_intersect(AdminIdentity::REPORTING, $this->codes())));
        self::assertSame([], array_values(array_diff(['F05-API-001', 'F08-API-004', 'F08-API-006'], $this->codes())),
            'A rollback of the reporting grant must not revoke the earlier grants.');
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'reporting.grants_removed')->count());
    }

    private function owner(): void
    {
        app(AdminIdentity::class)->bootstrap('report-'.Str::lower(Str::random(8)), 'Synthetic Reporting Owner', self::PASSWORD);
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
}
