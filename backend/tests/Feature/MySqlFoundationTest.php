<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use PDO;
use PDOException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class MySqlFoundationTest extends TestCase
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
