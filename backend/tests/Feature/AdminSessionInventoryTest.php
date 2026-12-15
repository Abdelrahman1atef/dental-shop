<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Purchasing\ProcurementEvidenceController;
use Tests\TestCase;

/**
 * The inventory the admin web decoder is tested against.
 *
 * The panel used to accept a fixed list of operation ids, so an operation added on the server could make
 * `/admin/me` undecodable and take the whole dashboard away from the owner. It now accepts the shape of an
 * id and drops what it does not recognise, and this inventory is what keeps that honest: the client test
 * decodes every id here, and this test fails when the projection can emit an id the inventory does not name.
 *
 * `admin-web/src/test/adminSessionInventory.json` is the file the client reads. Regenerate it with
 * `php tests/Support/export_session_inventory.php > ../admin-web/src/test/adminSessionInventory.json`.
 */
final class AdminSessionInventoryTest extends TestCase
{
    public function test_the_committed_inventory_matches_the_projection(): void
    {
        $committed = json_decode((string) file_get_contents(
            base_path('../admin-web/src/test/adminSessionInventory.json')), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(AdminIdentity::sessionInventory(), $committed,
            'The client is tested against a stale inventory: regenerate adminSessionInventory.json.');
    }

    public function test_every_inventoried_id_has_the_shape_the_client_validates(): void
    {
        foreach (AdminIdentity::sessionInventory() as $group => $values) {
            self::assertNotSame([], $values, $group.' must name at least one value.');
            if ($group === 'evidence_types') {
                continue;
            }
            foreach ($values as $id) {
                self::assertMatchesRegularExpression('/\AF(0[2-9]|1[0-9])-API-[0-9]{3}\z/', $id,
                    $group.' names '.$id.', which the client would drop.');
            }
        }
    }

    public function test_the_quote_commitment_rule_keeps_its_parent_only_on_the_completion_read(): void
    {
        $rules = (new \ReflectionClass(AdminIdentity::class))->getReflectionConstant('EVIDENCE_GRANT_RULES')->getValue();
        // Either PERM-06 or PERM-07 carries po_commitment within one role, and only the completion read
        // also requires the parent quote read. Adding that parent to 034 or 035 would narrow a live grant
        // without changing what this table appears to say, which is how a refactor breaks access.
        self::assertSame([
            ['F14-API-034', ['PERM-06', 'PERM-07'], []],
            ['F14-API-035', ['PERM-06', 'PERM-07'], []],
            ['F14-API-036', ['PERM-06', 'PERM-07'], ['F07-API-011']],
        ], $rules['po_commitment']);
    }

    public function test_every_evidence_type_has_a_grant_rule_in_the_same_order(): void
    {
        $rules = (new \ReflectionClass(AdminIdentity::class))->getReflectionConstant('EVIDENCE_GRANT_RULES');
        self::assertNotFalse($rules, 'The evidence grant table must exist for this test to mean anything.');
        // The projection iterates the type list and looks each rule up, so the two must agree in both
        // directions: a type without a rule is never offered, and a rule without a type is never read.
        self::assertSame(AdminIdentity::PROCUREMENT_EVIDENCE_TYPES, array_keys($rules->getValue()));
    }

    public function test_every_evidence_type_the_session_offers_is_one_the_staging_endpoint_stages(): void
    {
        // Two lists name the document types: the session projection offers them, and F14-API-034 accepts them. A type
        // in the first and not the second is offered and then refused, which is how `dispatch_handover` was found
        // after the migration added it: the console could build a handover form whose every upload answered 422.
        $accepted = (new \ReflectionClass(ProcurementEvidenceController::class))
            ->getReflectionConstant('TYPES')?->getValue();
        self::assertIsArray($accepted, 'The staging endpoint must name its types for this test to mean anything.');
        self::assertSame([], array_values(array_diff(AdminIdentity::PROCUREMENT_EVIDENCE_TYPES, $accepted)),
            'a type the session offers has to be a type the staging endpoint accepts, or the picker builds a form it cannot submit');
    }

    public function test_no_operation_is_both_a_read_and_a_write(): void
    {
        $inventory = AdminIdentity::sessionInventory();
        foreach ([['catalog_read_operations', 'catalog_write_operations'],
            ['purchasing_read_operations', 'purchasing_write_operations']] as [$read, $write]) {
            self::assertSame([], array_values(array_intersect($inventory[$read], $inventory[$write])),
                'A session cannot report the same operation as a read and a write.');
        }
        // The price write is the reason this inventory exists: it is granted without the fresh proof the
        // stage-B writes need, and the gated assignment stays out of the projection entirely.
        self::assertContains('F02-API-031', $inventory['catalog_write_operations']);
        self::assertNotContains('F14-API-013', array_merge(
            $inventory['catalog_read_operations'], $inventory['catalog_write_operations'],
            $inventory['purchasing_read_operations'], $inventory['purchasing_write_operations']));
    }
}
