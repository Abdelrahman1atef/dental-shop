<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\DB;
use Tests\MySqlSuiteTestCase;

final class OwnerProcurementGrantMySqlTest extends MySqlSuiteTestCase
{
    public function test_provisioning_and_upgrades_grant_only_the_procurement_slice(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Requires the isolated MySQL profile.');
        }
        self::assertSame('mysql', DB::getDriverName());
        self::assertSame('dental_shop_test', DB::getDatabaseName());
        DB::beginTransaction();
        try {
            app(AdminIdentity::class)->bootstrap('owner-grant-fixture', 'Synthetic Owner', 'Synthetic owner procurement fixture 2026');
            $expected = [...AdminIdentity::OWNER_PO_APPROVAL, ...AdminIdentity::OWNER_RECEIPT_INTAKE, ...AdminIdentity::OWNER_QC_RELEASE];
            $original = $this->codes();
            self::assertSame([], array_values(array_diff($expected, $original)));
            self::assertSame([], array_values(array_intersect($original, ['F07-API-017', 'F06-API-008', 'F06-API-019'])));
            $previous = array_values(array_diff($original, $expected));
            DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode($previous, JSON_THROW_ON_ERROR)]);
            $po = require database_path('migrations/2026_12_13_000021_grant_owner_purchase_order_approval.php');
            $receipt = require database_path('migrations/2026_12_13_000022_grant_owner_receipt_intake.php');
            $qc = require database_path('migrations/2026_12_13_000023_grant_owner_qc_release.php');
            $po->up();
            $receipt->up();
            $qc->up();
            $po->up();
            $receipt->up();
            $qc->up();
            self::assertEqualsCanonicalizing($original, $this->codes());
            self::assertSame(1, DB::table('audit_events')->where('event_type', 'po.owner_approval_grants_seeded')->count());
            self::assertSame(1, DB::table('audit_events')->where('event_type', 'receiving.owner_intake_grants_seeded')->count());
            self::assertSame(1, DB::table('audit_events')->where('event_type', 'receiving.owner_qc_grants_seeded')->count());
            $qc->down();
            $receipt->down();
            $po->down();
            self::assertEqualsCanonicalizing($previous, $this->codes());
        } finally {
            DB::rollBack();
        }
    }

    public function test_catalog_pricing_install_and_upgrade_grant_only_named_operations(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Requires the isolated MySQL profile.');
        }
        self::assertSame('mysql', DB::getDriverName());
        self::assertSame('dental_shop_test', DB::getDatabaseName());
        DB::beginTransaction();
        try {
            app(AdminIdentity::class)->bootstrap('owner-pricing-fixture', 'Synthetic Owner', 'Synthetic owner pricing fixture 2026');
            $original = $this->codes();
            self::assertSame([], array_values(array_diff(AdminIdentity::CATALOG_PRICING, $original)));
            self::assertNotContains('F14-API-043', $original);
            $previous = array_values(array_diff($original, AdminIdentity::CATALOG_PRICING));
            DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode($previous, JSON_THROW_ON_ERROR)]);
            $migration = require database_path('migrations/2026_12_13_000026_grant_owner_catalog_pricing.php');
            $migration->up();
            $migration->up();
            self::assertEqualsCanonicalizing($original, $this->codes());
            self::assertSame(1, DB::table('audit_events')->where('event_type', 'catalog_price.grant_seeded')->count());
            $migration->down();
            self::assertEqualsCanonicalizing($previous, $this->codes());
        } finally {
            DB::rollBack();
        }
    }

    /** @return list<string> */
    private function codes(): array
    {
        return json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'), true,
            flags: JSON_THROW_ON_ERROR);
    }
}
