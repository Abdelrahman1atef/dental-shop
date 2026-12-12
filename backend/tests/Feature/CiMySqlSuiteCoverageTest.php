<?php

namespace Tests\Feature;

use SimpleXMLElement;
use Tests\TestCase;

/**
 * A MySQL-gated case that no CI group names reports as skipped, so the pipeline
 * stays green while the case never runs. These checks fail when that happens,
 * when a case is named twice, when an exclusion outlives its case, and when the
 * workflow stops running a group that phpunit.xml declares.
 */
final class CiMySqlSuiteCoverageTest extends TestCase
{
    /**
     * Gated cases that no group runs yet, each with the reason it is still out.
     * A stale entry fails test_no_exclusion_is_stale.
     *
     * @var array<string, string>
     */
    private const NOT_YET_WIRED = [
        'CustomerIdentityMySqlTest.php' => 'fails on the shared server: 403 where the case expects 422 or 204 on the CSRF path',
        'CatalogEvidenceMySqlTest.php' => 'needs CATALOG_PRIVATE_ROOT and fails without it; wired once the root is proven in the pipeline',
        'ProcurementQuotesMySqlTest.php' => 'needs PROCUREMENT_TEST_PRIVATE_ROOT and fails without it; wired once the root is proven in the pipeline',
    ];

    public function test_every_gated_case_is_in_exactly_one_mysql_group(): void
    {
        $gated = $this->gatedFiles();
        self::assertNotEmpty($gated, 'No MySQL-gated case was found, so the discovery rule is wrong.');

        $membership = $this->membership();
        $wired = 0;

        foreach ($gated as $file) {
            $owners = $membership[$file] ?? [];

            if (isset(self::NOT_YET_WIRED[$file])) {
                self::assertSame([], $owners, $file.' is excluded from the groups but a group runs it, so the exclusion is wrong.');

                continue;
            }

            self::assertCount(1, $owners, $file.' is run by '.count($owners).' MySQL groups ('.(implode(', ', $owners) ?: 'none').'); it must be in exactly one.');
            $wired++;
        }

        self::assertGreaterThan(0, $wired, 'Every gated case is excluded, so nothing runs.');
    }

    public function test_no_exclusion_is_stale(): void
    {
        $gated = $this->gatedFiles();

        foreach (array_keys(self::NOT_YET_WIRED) as $file) {
            self::assertContains($file, $gated, $file.' is excluded from the MySQL groups but is no longer a gated case, so the exclusion is stale.');
        }
    }

    public function test_every_mysql_group_lists_files_and_no_directories(): void
    {
        foreach ($this->suites() as $name => $files) {
            self::assertNotEmpty($files, $name.' names no file; a directory would hide which cases the group runs.');
        }
    }

    public function test_the_backend_workflow_runs_every_mysql_group(): void
    {
        $workflow = file_get_contents($this->repoRoot().'/.github/workflows/ci-backend.yml');
        self::assertIsString($workflow, 'ci-backend.yml could not be read.');

        preg_match_all('/^\s*-?\s*suite:\s*(\w+)\s*$/m', $workflow, $matches);
        $declared = $matches[1];
        sort($declared);

        $suites = array_keys($this->suites());
        sort($suites);

        self::assertSame($suites, $declared, 'ci-backend.yml must declare one matrix entry per MySQL group.');
        self::assertStringContainsString('--testsuite=${{ matrix.suite }}', $workflow, 'ci-backend.yml no longer runs the matrix suite.');
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * A case is gated when it names the opt-in flag, and every *MySqlTest.php is
     * gated by its name whether or not it names the flag itself.
     *
     * @return list<string>
     */
    private function gatedFiles(): array
    {
        $names = [];

        foreach (glob(base_path('tests/Feature/*.php')) ?: [] as $path) {
            if (basename($path) === basename(__FILE__)) {
                continue;
            }

            $contents = file_get_contents($path);
            $byName = str_ends_with($path, 'MySqlTest.php');
            if ($byName || (is_string($contents) && str_contains($contents, 'DENTAL_MYSQL_TEST'))) {
                $names[] = basename($path);
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @return array<string, list<string>>
     */
    private function membership(): array
    {
        $membership = [];

        foreach ($this->suites() as $name => $files) {
            foreach ($files as $file) {
                $membership[$file][] = $name;
            }
        }

        return $membership;
    }

    /**
     * @return array<string, list<string>>
     */
    private function suites(): array
    {
        $xml = simplexml_load_file(base_path('phpunit.xml'), SimpleXMLElement::class, LIBXML_NOERROR);
        self::assertNotFalse($xml, 'phpunit.xml could not be read.');

        $suites = [];

        foreach ($xml->testsuites->testsuite as $suite) {
            $name = (string) $suite['name'];
            if (str_starts_with($name, 'MySql')) {
                $files = [];
                foreach ($suite->file as $file) {
                    $files[] = basename((string) $file);
                }
                $suites[$name] = $files;
            }
        }

        self::assertNotEmpty($suites, 'phpunit.xml declares no MySql group.');

        return $suites;
    }
}
