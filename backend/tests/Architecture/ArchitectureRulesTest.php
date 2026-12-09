<?php

namespace Tests\Architecture;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ArchitectureRulesTest extends TestCase
{
    public function test_backend_source_graph_is_discovered_and_php_parses(): void
    {
        $result = ArchitectureRules::scan(dirname(__DIR__, 2));
        self::assertGreaterThan(0, count($result));
        self::assertStringStartsWith('files=', $result[0]);
        self::assertCount(1, $result, implode("\n", $result));
    }

    public function test_checker_reports_bad_php_fixture(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arch-fixture-'.bin2hex(random_bytes(5));
        mkdir($root.DIRECTORY_SEPARATOR.'app', 0777, true);
        file_put_contents($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Broken.php', '<?php function {');
        try {
            self::assertStringContainsString('ARCH-BE-002', implode("\n", ArchitectureRules::scan($root)));
        } finally {
            @unlink($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Broken.php');
            @rmdir($root.DIRECTORY_SEPARATOR.'app');
            @rmdir($root);
        }
    }

    public function test_checker_rejects_missing_root_and_zero_source_graph(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arch-fixture-'.bin2hex(random_bytes(5));
        mkdir($root.DIRECTORY_SEPARATOR.'app', 0777, true);
        try {
            try {
                ArchitectureRules::scan($root.DIRECTORY_SEPARATOR.'missing');
                self::fail('Missing source root must fail.');
            } catch (RuntimeException $error) {
                self::assertStringContainsString('ARCH-BE-001', $error->getMessage());
            }
            try {
                ArchitectureRules::scan($root);
                self::fail('An empty source graph must fail.');
            } catch (RuntimeException $error) {
                self::assertStringContainsString('zero backend PHP source files', $error->getMessage());
            }
        } finally {
            @rmdir($root.DIRECTORY_SEPARATOR.'app');
            @rmdir($root);
        }
    }

    public function test_comment_and_string_lookalikes_do_not_create_dependency_findings_and_new_files_are_discovered(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arch-fixture-'.bin2hex(random_bytes(5));
        mkdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services', 0777, true);
        $file = $root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'Allowed.php';
        file_put_contents($file, "<?php namespace App\\Services; // use App\\Http\\Controllers\\Fake;\n\$example = 'Illuminate\\\\Http\\\\JsonResponse'; class Allowed {} ");
        try {
            self::assertSame('files=1', ArchitectureRules::scan($root)[0]);
            file_put_contents($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'Discovered.php', '<?php namespace App\\Services; class Discovered {}');
            self::assertSame('files=2', ArchitectureRules::scan($root)[0]);
        } finally {
            @unlink($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'Discovered.php');
            unlink($file);
            rmdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services');
            rmdir($root.DIRECTORY_SEPARATOR.'app');
            rmdir($root);
        }
    }

    public function test_business_code_cannot_import_http_controllers_or_response_types(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arch-fixture-'.bin2hex(random_bytes(5));
        mkdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services', 0777, true);
        file_put_contents($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'Bad.php', '<?php namespace App\\Services; use App\\Http\\Controllers\\X; class Bad {} ');
        try {
            self::assertStringContainsString('ARCH-BE-004', implode("\n", ArchitectureRules::scan($root)));
        } finally {
            unlink($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'Bad.php');
            rmdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services');
            rmdir($root.DIRECTORY_SEPARATOR.'app');
            rmdir($root);
        }
    }

    public function test_php_ast_resolves_alias_and_fully_qualified_http_dependencies_and_psr4_namespaces(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arch-fixture-'.bin2hex(random_bytes(5));
        mkdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services', 0777, true);
        file_put_contents($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'Alias.php',
            '<?php namespace App\\Services; use App\\Http\\Controllers\\HealthController as HttpBoundary; final class Alias { public function run(): void { $controller = new HttpBoundary(); } }');
        file_put_contents($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'FullyQualified.php',
            '<?php namespace App\\Services; final class FullyQualified { public function run(): string { return \\Illuminate\\Http\\JsonResponse::class; } }');
        file_put_contents($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'WrongNamespace.php',
            '<?php namespace App\\Wrong; final class WrongNamespace {}');
        try {
            $result = implode("\n", ArchitectureRules::scan($root));
            self::assertStringContainsString('ARCH-BE-003', $result);
            self::assertStringContainsString('ARCH-BE-004', $result);
            self::assertStringContainsString('App\\Http\\Controllers\\HealthController', $result);
            self::assertStringContainsString('Illuminate\\Http\\JsonResponse', $result);
        } finally {
            foreach (glob($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'*.php') ?: [] as $file) {
                unlink($file);
            }
            rmdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Services');
            rmdir($root.DIRECTORY_SEPARATOR.'app');
            rmdir($root);
        }
    }

    public function test_http_controller_cannot_own_transaction_lock_or_persistence_sequence(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arch-fixture-'.bin2hex(random_bytes(5));
        mkdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers', 0777, true);
        file_put_contents($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Heavy.php',
            '<?php namespace App\\Http\\Controllers; use Illuminate\\Support\\Facades\\DB as Store; final class Heavy { public function save(): void { Store::transaction(fn () => Store::table("records")->lockForUpdate()->update([])); } }');
        try {
            self::assertStringContainsString('ARCH-BE-005', implode("\n", ArchitectureRules::scan($root)));
        } finally {
            unlink($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Heavy.php');
            rmdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers');
            rmdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http');
            rmdir($root.DIRECTORY_SEPARATOR.'app');
            rmdir($root);
        }
    }
}
