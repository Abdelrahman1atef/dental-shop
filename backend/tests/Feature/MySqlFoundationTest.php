<?php

namespace Tests\Feature;

use PDO;
use PDOException;
use Tests\TestCase;

final class MySqlFoundationTest extends TestCase
{
    public function test_isolated_mysql_database_and_independent_connections(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the isolated local MySQL test service first.');
        }

        $dsn = 'mysql:host=127.0.0.1;port=3308;dbname=dental_shop_test;charset=utf8mb4';
        $first = new PDO($dsn, 'dental_test', 'synthetic-local-test');
        $second = new PDO($dsn, 'dental_test', 'synthetic-local-test');
        $this->assertSame('dental_shop_test', $first->query('SELECT DATABASE()')->fetchColumn());
        $this->assertMatchesRegularExpression('/^8\.4\./', $first->query('SELECT VERSION()')->fetchColumn());
        $this->assertSame('+00:00', $first->query('SELECT @@session.time_zone')->fetchColumn());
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
