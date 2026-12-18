<?php

namespace Tests\Architecture;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ArchitectureRulesTest extends TestCase
{
    /** Exact reviewed source baseline, used only as a non-regression ceiling. */
    private const LEGACY_CONTROLLER_BASELINE = [
        'app/Identity/AdminIdentityController.php::enrollment' => ['transaction' => false, 'lock' => true, 'writes' => 2],
        'app/Identity/AdminIdentityController.php::recover' => ['transaction' => true, 'lock' => false, 'writes' => 3],
        'app/Identity/AdminIdentityController.php::verify' => ['transaction' => false, 'lock' => true, 'writes' => 2],
        'app/Identity/Customer/CustomerIdentityController.php::register' => ['transaction' => true, 'lock' => true, 'writes' => 2],
        'app/Identity/Customer/CustomerIdentityController.php::synchronizeIdentity' => ['transaction' => true, 'lock' => true, 'writes' => 2],
        'app/Purchasing/DistributorController.php::store' => ['transaction' => true, 'lock' => true, 'writes' => 3],
        'app/Purchasing/DistributorQuoteController.php::store' => ['transaction' => true, 'lock' => true, 'writes' => 4],
        'app/Purchasing/ProcurementEvidenceController.php::stage' => ['transaction' => true, 'lock' => true, 'writes' => 4],
    ];

    public function test_backend_source_graph_is_discovered_and_php_parses(): void
    {
        $result = ArchitectureRules::scan(dirname(__DIR__, 2));
        self::assertGreaterThan(0, count($result));
        self::assertStringStartsWith('files=', $result[0]);
        self::assertSame([], self::baselineRegressions(array_slice($result, 1)),
            'Known diagnostics may improve or disappear; new or worsened evidence fails.');
    }

    public function test_a_controller_may_not_define_the_identity_method(): void
    {
        $root = sys_get_temp_dir().'/arch-identity-'.bin2hex(random_bytes(4));
        mkdir($root.'/app/Example', 0777, true);
        $source = "<?php\n\nnamespace App\\Example;\n\nfinal class ExampleController\n{\n"
            ."    private function identity(): string\n    {\n        return 'copy';\n    }\n}\n";
        file_put_contents($root.'/app/Example/ExampleController.php', $source);
        try {
            $result = ArchitectureRules::scan($root);
            $found = array_values(array_filter($result,
                static fn (string $line): bool => str_starts_with($line, 'ARCH-BE-007 ')));
            self::assertCount(1, $found,
                'A controller that writes the method is the shape that answered 500 on PickReadController.');
            self::assertStringContainsString('app'.DIRECTORY_SEPARATOR.'Example'.DIRECTORY_SEPARATOR.'ExampleController.php', $found[0]);
        } finally {
            unlink($root.'/app/Example/ExampleController.php');
            rmdir($root.'/app/Example');
            rmdir($root.'/app');
            rmdir($root);
        }
    }

    public function test_legacy_diagnostic_baseline_normalizes_paths_and_accepts_reductions(): void
    {
        $known = 'ARCH-BE-005 app\\Purchasing\\DistributorController.php::store:71 coordinates transaction=true, lock=true, writes=3; delegate nontrivial commands to a cohesive service';
        $improved = 'ARCH-BE-005 app/Purchasing/DistributorController.php::store:71 coordinates transaction=false, lock=false, writes=2; delegate nontrivial commands to a cohesive service';

        self::assertSame([], self::baselineRegressions([$known]));
        self::assertSame([], self::baselineRegressions([$improved]));
        self::assertSame([], self::baselineRegressions([]), 'Removing a legacy finding is an improvement.');
    }

    public function test_legacy_diagnostic_baseline_rejects_worsening_and_new_handlers(): void
    {
        $worsened = 'ARCH-BE-005 app/Purchasing/DistributorController.php::store:71 coordinates transaction=true, lock=true, writes=4; delegate nontrivial commands to a cohesive service';
        $new = 'ARCH-BE-005 app/Purchasing/NewController.php::store:12 coordinates transaction=true, lock=true, writes=3; delegate nontrivial commands to a cohesive service';

        self::assertNotSame([], self::baselineRegressions([$worsened]), 'A known handler with more writes is worse.');
        self::assertNotSame([], self::baselineRegressions([$new]), 'An unreviewed handler is never auto-accepted.');
    }

    /** @param list<string> $diagnostics @return list<string> */
    private static function baselineRegressions(array $diagnostics): array
    {
        $regressions = [];
        foreach ($diagnostics as $diagnostic) {
            if (! preg_match('/^(ARCH-BE-\\d{3}) (.+)::([A-Za-z0-9_]+):\\d+ coordinates transaction=(true|false), lock=(true|false), writes=(\\d+);/', $diagnostic, $match)) {
                $regressions[] = 'unrecognized or non-baseline diagnostic: '.$diagnostic;

                continue;
            }
            $key = str_replace(chr(92), '/', $match[2]).'::'.$match[3];
            $baseline = self::LEGACY_CONTROLLER_BASELINE[$key] ?? null;
            if ($match[1] !== 'ARCH-BE-005' || $baseline === null) {
                $regressions[] = 'new finding: '.$key.' ('.$match[1].')';

                continue;
            }
            $actual = ['transaction' => $match[4] === 'true', 'lock' => $match[5] === 'true', 'writes' => (int) $match[6]];
            if (($actual['transaction'] && ! $baseline['transaction'])
                || ($actual['lock'] && ! $baseline['lock']) || $actual['writes'] > $baseline['writes']) {
                $regressions[] = 'worsened finding: '.$key.' baseline='.json_encode($baseline).' actual='.json_encode($actual);
            }
        }

        return $regressions;
    }

    public function test_purchase_order_command_handlers_delegate_effects_to_workflow_service(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/app/Purchasing/PurchaseOrderController.php');
        self::assertIsString($source);
        $parser = (new ParserFactory)->createForHostVersion();
        $ast = $parser->parse($source);
        self::assertNotNull($ast);
        $classes = (new NodeFinder)->findInstanceOf($ast, Class_::class);
        $controller = current(array_filter($classes, fn ($class) => $class->name?->toString() === 'PurchaseOrderController'));
        self::assertNotFalse($controller);
        foreach (['approve', 'reject', 'commit'] as $handler) {
            $method = current(array_filter($controller->getMethods(), fn ($candidate) => $candidate->name->toString() === $handler));
            self::assertNotFalse($method, $handler.' handler exists');
            $delegations = (new NodeFinder)->find($method->stmts, static fn ($node) => $node instanceof MethodCall
                && $node->name instanceof Identifier
                && $node->name->toString() === $handler
                && $node->var instanceof PropertyFetch
                && $node->var->name instanceof Identifier
                && $node->var->name->toString() === 'workflow'
                && $node->var->var instanceof Variable
                && $node->var->var->name === 'this');
            self::assertNotSame([], $delegations, $handler.' delegates its effect to the cohesive workflow service');
        }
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
            '<?php namespace App\\Http\\Controllers; use Illuminate\\Support\\Facades\\DB as Store; final class Heavy { public function save(): void { Store::transaction(function () { Store::table("records")->lockForUpdate()->update([]); Store::table("audit")->insert([]); }); } }');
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

    public function test_feature_local_route_controller_is_classified_but_simple_descriptive_update_is_allowed(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arch-feature-controller-'.bin2hex(random_bytes(5));
        mkdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Purchasing', 0777, true);
        mkdir($root.DIRECTORY_SEPARATOR.'routes', 0777, true);
        $simple = $root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Purchasing'.DIRECTORY_SEPARATOR.'SimpleController.php';
        $complex = $root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Purchasing'.DIRECTORY_SEPARATOR.'PurchaseOrderController.php';
        $endpoint = $root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Purchasing'.DIRECTORY_SEPARATOR.'Endpoint.php';
        $routes = $root.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'api.php';
        file_put_contents($simple, '<?php namespace App\\Purchasing; final class SimpleController { public function update(): void { \\Illuminate\\Support\\Facades\\DB::table("notes")->where("id", 1)->update(["label" => "x"]); } }');
        file_put_contents($complex, '<?php namespace App\\Purchasing; use Illuminate\\Support\\Facades\\DB; final class PurchaseOrderController { public function submit(): void { DB::transaction(function () { DB::table("orders")->where("id", 1)->lockForUpdate()->update(["status" => "submitted"]); DB::table("audit")->insert([]); }); } }');
        file_put_contents($endpoint, '<?php namespace App\\Purchasing; use Illuminate\\Support\\Facades\\DB; final class Endpoint { public function run(): void { DB::transaction(function () { DB::table("orders")->where("id", 1)->lockForUpdate()->update(["status" => "submitted"]); DB::table("audit")->insert([]); }); } }');
        file_put_contents($routes, '<?php namespace App\\Routes; use App\\Purchasing\\Endpoint; use Illuminate\\Support\\Facades\\Route; Route::controller(Endpoint::class)->group(function (): void { Route::post("orders/submit", "run"); });');
        try {
            self::assertContains('app/Purchasing/Endpoint.php', ArchitectureRules::routeControllerFiles($root));
            $result = implode("\n", ArchitectureRules::scan($root));
            self::assertStringContainsString('ARCH-BE-005 app'.DIRECTORY_SEPARATOR.'Purchasing'.DIRECTORY_SEPARATOR.'PurchaseOrderController.php', $result);
            self::assertStringContainsString('ARCH-BE-005 app'.DIRECTORY_SEPARATOR.'Purchasing'.DIRECTORY_SEPARATOR.'Endpoint.php', $result);
            self::assertStringNotContainsString('SimpleController.php', $result);
        } finally {
            unlink($routes);
            unlink($endpoint);
            unlink($simple);
            unlink($complex);
            rmdir($root.DIRECTORY_SEPARATOR.'routes');
            rmdir($root.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Purchasing');
            rmdir($root.DIRECTORY_SEPARATOR.'app');
            rmdir($root);
        }
    }
}
