<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Purchasing\ProcurementEvidenceController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use ReflectionClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\MySqlSuiteTestCase;

final class MySqlFoundationTest extends MySqlSuiteTestCase
{
    public function test_admin_synthetic_profile_guard_rejects_non_test_and_preview_mismatches(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the isolated local MySQL test service first.');
        }

        $identity = $this->app->make(AdminIdentity::class);
        $base = [
            'admin_identity.enabled' => true,
            'admin_identity.owner_preview' => false,
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3308),
            'database.connections.mysql.database' => 'dental_shop_test',
            'database.connections.mysql.username' => 'dental_test',
            'database.connections.mysql.password' => 'synthetic-local-test',
            'database.connections.mysql.unix_socket' => null,
            'database.connections.mysql.url' => null,
        ];
        config($base);
        $identity->ensureSynthetic();

        foreach ([
            ['database.connections.mysql.username' => 'dental_preview'],
            ['database.connections.mysql.password' => 'wrong'],
            ['database.connections.mysql.host' => 'db.example.test'],
            ['database.connections.mysql.database' => 'owner_preview'],
            ['database.connections.mysql.url' => 'mysql://localhost/owner_preview'],
            ['database.connections.mysql.unix_socket' => '/tmp/mysql.sock'],
            ['admin_identity.owner_preview' => true],
        ] as $override) {
            config(array_merge($base, $override));
            try {
                $identity->ensureSynthetic();
                $this->fail('The synthetic profile guard accepted an unsafe or mismatched connection profile: '.json_encode($override, JSON_THROW_ON_ERROR));
            } catch (NotFoundHttpException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_procurement_controller_admitted_evidence_types_are_allowed_by_both_live_checks(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the isolated local MySQL test service first.');
        }
        app(AdminIdentity::class)->ensureSynthetic();
        $types = (new ReflectionClass(ProcurementEvidenceController::class))->getConstant('TYPES');
        self::assertIsArray($types);
        self::assertNotEmpty($types);
        self::assertSame(array_values(array_unique($types)), $types);

        foreach (['procurement_evidence_staging', 'document_evidence'] as $table) {
            $checks = DB::select('SELECT tc.CONSTRAINT_NAME AS name, cc.CHECK_CLAUSE AS clause
                FROM information_schema.TABLE_CONSTRAINTS tc
                JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
                  AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
                WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = ? AND tc.CONSTRAINT_TYPE = \'CHECK\'
                  AND cc.CHECK_CLAUSE LIKE ?', [$table, '%distributor_terms%']);
            self::assertCount(1, $checks, 'Expected exactly one document-type allowlist on '.$table.'.');
            self::assertSame([], self::missingEvidenceTypes($types, $checks[0]->clause),
                $table.'.'.$checks[0]->name.' must admit every document type accepted by the real upload controller.');
        }
    }

    public function test_evidence_check_comparison_detects_a_staging_type_lost_in_a_rewrite(): void
    {
        $clause = "(document_type in (_utf8mb4'distributor_terms',_utf8mb4'landed_cost_document',_utf8mb4'payment_qr'))";
        self::assertSame(['receipt_source_document', 'qc_inspection_record'], self::missingEvidenceTypes(
            ['distributor_terms', 'receipt_source_document', 'qc_inspection_record', 'payment_qr'], $clause));
        // Other writers can have additional schema types, so equality would reject valid migrations.
        self::assertSame([], self::missingEvidenceTypes(['distributor_terms', 'payment_qr'], $clause));
    }

    public function test_dropping_approved_from_the_status_vocabulary_round_trips_against_real_mysql(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the isolated local MySQL test service first.');
        }

        $migration = require database_path('migrations/2026_12_16_000001_drop_approved_from_stock_adjustment_status.php');
        self::assertInstanceOf(Migration::class, $migration);

        // The migrated schema first, because that is what the rest of this suite runs against.
        self::assertStringNotContainsString('approved', self::adjustmentStatusClause());
        self::assertStringNotContainsString('approved', self::activeMarkerExpression());

        try {
            $migration->down();
            // `down()` finds the constraint by the name `up()` gave it, so this is the assertion that fails if the
            // rollback goes back to searching for the value it removed: on a migrated database there is no clause
            // containing `approved` for it to find, and it stops before it ever reaches the ADD.
            self::assertStringContainsString('approved', self::adjustmentStatusClause(),
                'The rollback did not restore the five-value status CHECK.');
            self::assertStringContainsString('approved', self::activeMarkerExpression(),
                'The rollback did not restore `approved` to the active_marker definition.');
        } finally {
            $migration->up();
        }

        // And the way forward is what the suite continues on, so a failure above cannot leave it widened.
        self::assertStringNotContainsString('approved', self::adjustmentStatusClause());
        self::assertStringNotContainsString('approved', self::activeMarkerExpression());
    }

    private static function adjustmentStatusClause(): string
    {
        $clause = DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', 'stock_adjustments_status')
            ->value('CHECK_CLAUSE');
        self::assertIsString($clause, 'No CHECK named stock_adjustments_status on the migrated schema.');

        return (string) $clause;
    }

    private static function activeMarkerExpression(): string
    {
        $expression = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'stock_adjustments')
            ->where('COLUMN_NAME', 'active_marker')
            ->value('GENERATION_EXPRESSION');
        self::assertIsString($expression, 'stock_adjustments.active_marker is not a generated column.');

        return (string) $expression;
    }

    private static function missingEvidenceTypes(array $types, string $clause): array
    {
        $readable = str_replace(["\\'", '\\\\'], ["'", '\\'], $clause);
        preg_match_all("/'([^']+)'/", $readable, $matches);
        self::assertNotEmpty($matches[1], 'No SQL string literals found in the document-type CHECK.');

        return array_values(array_diff($types, $matches[1]));
    }

    public function test_isolated_mysql_database_and_independent_connections(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the isolated local MySQL test service first.');
        }

        $port = (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3308);
        $dsn = 'mysql:host=127.0.0.1;port='.$port.';dbname=dental_shop_test;charset=utf8mb4';
        $first = new PDO($dsn, 'dental_test', 'synthetic-local-test');
        $second = new PDO($dsn, 'dental_test', 'synthetic-local-test');
        $this->assertSame('dental_shop_test', $first->query('SELECT DATABASE()')->fetchColumn());
        $this->assertMatchesRegularExpression('/^8\.4\./', $first->query('SELECT VERSION()')->fetchColumn());
        $this->assertSame(0, (int) $first->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())')->fetchColumn(),
            'The isolated MySQL server must run with an effective UTC clock.');
        $this->assertStringContainsString('STRICT_TRANS_TABLES', $first->query('SELECT @@session.sql_mode')->fetchColumn());
        $this->assertNotSame($first->query('SELECT CONNECTION_ID()')->fetchColumn(), $second->query('SELECT CONNECTION_ID()')->fetchColumn());

        $table = 'foundation_lock_'.bin2hex(random_bytes(8));
        $first->exec("CREATE TABLE $table (id INT PRIMARY KEY, quantity INT NOT NULL CHECK (quantity >= 0)) ENGINE=InnoDB");

        try {
            $first->exec("INSERT INTO $table VALUES (1, 2)");
            try {
                $first->exec("UPDATE $table SET quantity = -1 WHERE id = 1");
                $this->fail('MySQL accepted an invalid quantity.');
            } catch (PDOException $exception) {
                $this->assertSame(3819, $exception->errorInfo[1]);
            }

            $second->exec('SET SESSION innodb_lock_wait_timeout = 1');
            $first->beginTransaction();
            $first->exec("UPDATE $table SET quantity = 1 WHERE id = 1");
            try {
                $second->exec("UPDATE $table SET quantity = 0 WHERE id = 1");
                $this->fail('The second connection bypassed the row lock.');
            } catch (PDOException $exception) {
                $this->assertSame(1205, $exception->errorInfo[1]);
            }
            $first->rollBack();
            $this->assertSame(2, $second->query("SELECT quantity FROM $table WHERE id = 1")->fetchColumn());
        } finally {
            if ($first->inTransaction()) {
                $first->rollBack();
            }
            $first->exec("DROP TABLE $table");
        }
    }
}
