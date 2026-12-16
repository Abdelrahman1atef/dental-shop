<?php

namespace Tests\Unit;

use App\Identity\AdminIdentity;
use App\Purchasing\ProcurementEvidenceController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every document type a write demands has to be a type the one staging path accepts.
 *
 * #335 is what this exists for. `F08-API-006` refuses a collection unless its receipt is a
 * `cod_collection_receipt`, the type was in both document-type CHECKs, and it was in neither the staging allowlist nor
 * the session's list - so the write was reachable and unusable, and nothing noticed because the three lists were kept
 * by hand and compared by nobody.
 *
 * Two comparisons, and what each one actually covers:
 *
 * 1. **The staging allowlist against the session's list.** They are the same set plus `payment_qr`, which is a
 *    storefront setting rather than procurement evidence and travels through the same pipeline. This catches a type
 *    added to one list and not the other.
 * 2. **Every `document_type` comparison in `app/` against the staging allowlist.** This is the one that would have
 *    caught #335: a controller that refuses a document whose type is not X is a controller that needs X to be
 *    stageable. It reads `AdminIdentity::CONST` comparisons only - a write that compares against a literal string is
 *    invisible to it, and that is the hole to close first if one is ever written.
 *
 *    One type is exempt and named: `catalog_product_evidence`. The catalogue writes its own documents through
 *    `CatalogUploadProcessor` and never takes an id from the staging path, so it is not a type anything stages. The
 *    exemption is a list of one, asserted as a list of one, and asserted to still be in use - so it cannot quietly
 *    become the place the next missing type hides.
 *
 * It reads files and constants rather than a database, so it runs in the SQLite job as well as the MySQL ones.
 */
final class EvidenceTypeListsTest extends TestCase
{
    public function test_the_staging_allowlist_is_the_sessions_list_plus_the_payment_qr(): void
    {
        $staging = $this->stagingTypes();
        $session = AdminIdentity::PROCUREMENT_EVIDENCE_TYPES;

        self::assertSame(['payment_qr'], array_values(array_diff($staging, $session)),
            'The staging allowlist accepts a type the session does not offer, or offers a different one. `payment_qr` '
            .'is the only documented exception, because the shop\'s payment QR is a storefront setting that travels '
            .'through the same staging pipeline.');
        self::assertSame([], array_values(array_diff($session, $staging)),
            'The session offers an evidence type the staging path refuses, which is a picker that offers an upload '
            .'that cannot succeed.');
    }

    public function test_every_document_type_a_write_demands_can_be_staged(): void
    {
        $staging = $this->stagingTypes();
        $demanded = $this->typesComparedAgainstInApp();

        self::assertNotSame([], $demanded,
            'No `document_type` comparison against an AdminIdentity constant was found, so this scan is reading '
            .'nothing and proves nothing.');
        self::assertArrayHasKey('CATALOG_EVIDENCE', $demanded,
            'The catalogue upload exemption is no longer in use: `catalog_product_evidence` is compared nowhere, so '
            .'the exemption list below should go rather than stay as cover for the next missing type.');
        foreach ($demanded as $constant => $files) {
            if ($constant === 'CATALOG_EVIDENCE') {
                continue;
            }
            $value = (new ReflectionClass(AdminIdentity::class))->getConstant($constant);
            self::assertIsString($value, 'AdminIdentity::'.$constant.' is not a string constant.');
            self::assertContains($value, $staging, sprintf(
                'A write compares a document type against AdminIdentity::%s (%s) in %s, and the staging path does not '
                .'accept that type: the write demands a document nothing can produce, which is #335.',
                $constant, $value, implode(', ', $files)
            ));
        }
    }

    public function test_the_cod_receipt_the_collection_write_requires_is_stageable(): void
    {
        // Named rather than derived, because this is the type #335 was filed on and a test that only scans can pass
        // for the wrong reason if the scan is ever narrowed. `CodCollectionController.php:118` is the comparison.
        self::assertContains(AdminIdentity::COD_COLLECTION_RECEIPT, $this->stagingTypes());
        self::assertContains(AdminIdentity::COD_COLLECTION_RECEIPT, AdminIdentity::PROCUREMENT_EVIDENCE_TYPES);
    }

    /** @return list<string> */
    private function stagingTypes(): array
    {
        $constant = (new ReflectionClass(ProcurementEvidenceController::class))->getConstant('TYPES');
        self::assertIsArray($constant, 'ProcurementEvidenceController::TYPES is not an array.');

        return array_values($constant);
    }

    /**
     * Every `AdminIdentity::CONST` that a `document_type` is compared against, with the files that compare it.
     *
     * @return array<string, list<string>>
     */
    private function typesComparedAgainstInApp(): array
    {
        $root = dirname(__DIR__, 2).'/app';
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all('/document_type[^\n]{0,120}?AdminIdentity::([A-Z_]+)/', $source, $matches);
            foreach (array_unique($matches[1]) as $constant) {
                $found[$constant][] = $file->getPathname();
            }
        }
        ksort($found);

        return $found;
    }
}
