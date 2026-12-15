<?php

namespace Tests\Unit;

use App\Catalog\CatalogScanner;
use App\Catalog\FailClosedCatalogScanner;
use App\Catalog\SyntheticCatalogScanner;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Tests\TestCase;

/**
 * The scanner is shut unless a test turns the synthetic fixture on.
 *
 * Every document the shop stages goes through a scanner, and no scanner is configured for the runtime yet, so the
 * container hands out the one that refuses everything. The purchase journey switches the synthetic fixture on in its own
 * env because it has no scanner to talk to; that switch is the only thing between an unscanned document and the evidence
 * table, so this is the test that holds the default: with the flag unset, and outside `testing` even with it set, the
 * answer is the scanner that refuses, and it refuses by throwing the 503 the route renders.
 */
final class CatalogScannerBindingTest extends TestCase
{
    public function test_with_the_flag_unset_the_container_hands_out_the_scanner_that_refuses_everything(): void
    {
        config(['catalog_evidence.synthetic_scanner_enabled' => false]);
        $scanner = $this->app->make(CatalogScanner::class);
        self::assertInstanceOf(FailClosedCatalogScanner::class, $scanner);

        try {
            $scanner->assertClean('application/pdf', "%PDF-1.4\n");
            self::fail('The fail-closed scanner accepted a document.');
        } catch (ServiceUnavailableHttpException $refusal) {
            self::assertSame(503, $refusal->getStatusCode());
        }
    }

    public function test_the_synthetic_fixture_is_the_only_other_answer_and_only_in_the_testing_environment(): void
    {
        config(['catalog_evidence.synthetic_scanner_enabled' => true,
            'catalog_evidence.synthetic_scanner_outcome' => 'clean']);
        self::assertInstanceOf(SyntheticCatalogScanner::class, $this->app->make(CatalogScanner::class));

        $environment = $this->app['env'];
        try {
            $this->app['env'] = 'production';
            self::assertInstanceOf(FailClosedCatalogScanner::class, $this->app->make(CatalogScanner::class));
        } finally {
            $this->app['env'] = $environment;
        }
    }
}
