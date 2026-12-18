<?php

/**
 * Writes the admin read inventory the admin web decoders are tested against.
 *
 *     php tests/Support/export_admin_read_inventory.php > ../admin-web/src/test/adminReadInventory.json
 *
 * The session inventory beside this file answers the same question for the session: a shape the server can send is
 * never a surprise to the panel. This one does it for the read bodies a panel decodes. Every entry is a projection's
 * own output for a row built here, so the committed file cannot drift from the server without the diff in
 * `ci-backend.yml` noticing, and `adminReadInventory.test.ts` parses every body with the schema the panel actually uses.
 *
 * The rows below are chosen for the states that are legal but unusual: an amount that is null because nobody knows
 * what the delivery cost, a null evidence id, a null order id, a null original name. A fixture carrying only the
 * happy shape would have passed every defect this inventory exists to catch.
 *
 * Only reads whose projection is a pure function of a row are here. A read that needs a seeded connection to produce
 * a representative body is not in this file yet; the pull request that added it names which ones and why.
 *
 * The seven shapes below - category, evidence, role, po, po_list, approval and approval_detail - are here because the
 * projections they needed were living inside controllers as private methods, so the body could not be pinned at all.
 * #288 moved those four projections out (`CategoryProjection`, `CatalogEvidenceProjection`, `RoleProjection`,
 * `PurchaseOrderProjection`) and the controllers now call them, which is what makes these bodies the server's own
 * output rather than a second description of it written for the test.
 *
 * The moments are naive datetimes, which is what the columns hold, and the timezone is pinned to the application's
 * own so the output does not depend on the runner's default.
 */
use App\Catalog\CatalogEvidenceProjection;
use App\Catalog\CategoryProjection;
use App\Catalog\SupplierIntake;
use App\Identity\RoleProjection;
use App\Payments\CodCollectionProjection;
use App\Picking\ShipmentReadProjection;
use App\Purchasing\PurchaseOrderProjection;
use App\Reports\CostProjection;

require __DIR__.'/../../vendor/autoload.php';

date_default_timezone_set('UTC');

/** A shipment row as the reads select it: the table's columns plus the order number and the dispatcher's name. */
$shipment = static function (array $overrides = []): object {
    return (object) ($overrides + [
        'id' => '7',
        'order_id' => '10',
        'order_number' => 'ORD-RBA2J7',
        'carrier_code' => 'aramex',
        'carrier_reference' => 'JOURNEY-1',
        'handover_at' => '2026-12-15 17:51:00',
        'created_at' => '2026-12-15 17:52:00',
        'evidence_id' => '3',
        'dispatched_by_name' => 'Preview Owner',
    ]);
};

/** The staging row the handover left behind, consumed by the shipment above. */
$stage = (object) [
    'evidence_id' => '3',
    'document_type' => ShipmentReadProjection::HANDOVER_TYPE,
    'state' => 'consumed',
    'created_at' => '2026-12-15 16:51:00',
    'consumed_at' => '2026-12-15 17:51:00',
];

/** The handover document, with the null original name a document uploaded without one keeps. */
$document = (object) [
    'id' => '3',
    'document_type' => ShipmentReadProjection::HANDOVER_TYPE,
    'original_name' => null,
    'mime_type' => 'image/png',
    'byte_size' => 8,
];

$inventory = [
    'supplier_account' => [SupplierIntake::account((object) ['id' => 1, 'name' => 'Dental lab', 'revoked_at' => null])],
    'supplier_submission' => [SupplierIntake::inbox((object) ['id' => 2, 'supplier' => 'Dental lab', 'status' => 'pending', 'sku_code' => 'DM-5', 'brand' => 'Synthetic', 'pack_variant' => 'Single', 'name_en' => 'Mirror', 'name_ar' => 'مرآة'])],
    'shipment_summary' => [
        ShipmentReadProjection::summary($shipment()),
    ],
    'shipment_detail' => [
        ShipmentReadProjection::detail($shipment(), $stage, $document),
    ],
    'shipment_cost' => [
        CostProjection::shipmentCost((object) [
            'id' => '1', 'shipment_id' => '7', 'cost_type' => 'delivery', 'amount' => null,
            'evidence_id' => null, 'recorded_by' => '1', 'created_at' => '2026-12-15 18:00:00',
        ]),
        CostProjection::shipmentCost((object) [
            'id' => '2', 'shipment_id' => '7', 'cost_type' => 'packaging', 'amount' => '85.00',
            'evidence_id' => '4', 'recorded_by' => '1', 'created_at' => '2026-12-15 18:05:00',
        ]),
    ],
    'operating_expense' => [
        CostProjection::expense((object) [
            'id' => '1', 'expense_type' => 'rent', 'classification' => 'fixed', 'order_id' => null,
            'amount' => '12000.00', 'incurred_on' => '2026-12-01', 'evidence_id' => '9', 'recorded_by' => '1',
            'created_at' => '2026-12-15 18:10:00',
        ]),
        CostProjection::expense((object) [
            'id' => '2', 'expense_type' => 'delivery_fuel', 'classification' => 'variable', 'order_id' => '10',
            'amount' => '340.50', 'incurred_on' => '2026-12-12', 'evidence_id' => '10', 'recorded_by' => '1',
            'created_at' => '2026-12-15 18:12:00',
        ]),
    ],
    'cod_collection' => [
        CodCollectionProjection::detail((object) [
            'id' => '4', 'shipment_id' => '7', 'gross_collected' => '1250.00',
            'collected_at' => '2026-12-15 18:20:00', 'remittance_due_at' => '2026-12-18 18:20:00',
            'status' => 'collected', 'evidence_id' => '11', 'recorded_by' => '1',
            'created_at' => '2026-12-15 18:25:00',
        ]),
        // A collection whose due date nobody has set. `remittance_due_at` is the only nullable column in the table,
        // so a fixture of happy rows would miss the null the screen has to render as a sentence. The status is
        // `collected` on both rows because that is the one value the write records; `pending` and `disputed` are in
        // the table's CHECK for the settlement this read does not carry yet, and a fixture that pinned them would be
        // pinning a state nothing produces.
        CodCollectionProjection::detail((object) [
            'id' => '5', 'shipment_id' => '8', 'gross_collected' => '400.00',
            'collected_at' => '2026-12-15 19:00:00', 'remittance_due_at' => null,
            'status' => 'collected', 'evidence_id' => '12', 'recorded_by' => '1',
            'created_at' => '2026-12-15 19:05:00',
        ]),
    ],

    'category' => [
        // A root category with no regulatory class: the two nullable columns a client that required them would break on.
        CategoryProjection::detail((object) [
            'id' => '4', 'parent_id' => null, 'name_ar' => 'تخدير', 'name_en' => 'Anesthesia',
            'regulatory_class' => null, 'active' => 0, 'version' => 3,
        ]),
        CategoryProjection::detail((object) [
            'id' => '5', 'parent_id' => '4', 'name_ar' => 'إبر', 'name_en' => 'Needles',
            'regulatory_class' => 'class_ii', 'active' => 1, 'version' => 1,
        ]),
    ],
    'evidence' => [
        // A document uploaded without a name keeps a null one, which is the state the picker renders as the file type.
        CatalogEvidenceProjection::detail((object) [
            'id' => '3', 'mime_type' => 'image/png', 'byte_size' => '8',
            'document_type' => 'catalog_product_evidence', 'original_name' => null,
            'created_at' => '2026-12-15 16:51:00',
        ]),
        CatalogEvidenceProjection::detail((object) [
            'id' => '4', 'mime_type' => 'application/pdf', 'byte_size' => '1048576',
            'document_type' => 'catalog_product_evidence', 'original_name' => 'price-list.pdf',
            'created_at' => '2026-12-15 18:05:00',
        ]),
    ],
    'role' => [
        // The owner's own role, and a role granted nothing: an empty code list is legal and is the state a client that
        // assumed at least one code would fail on.
        RoleProjection::detail((object) [
            'id' => '1', 'code' => 'owner', 'name' => 'Owner',
            'permission_codes' => json_encode(['PERM-01', 'PERM-21', 'PERM-06'], JSON_THROW_ON_ERROR), 'version' => 1,
        ]),
        RoleProjection::detail((object) [
            'id' => '2', 'code' => 'viewer', 'name' => 'Viewer',
            'permission_codes' => json_encode([], JSON_THROW_ON_ERROR), 'version' => 4,
        ]),
    ],
    'po' => [
        // A draft nobody has approved: no approval, no commitment, and one line that names no quote and no document.
        PurchaseOrderProjection::detail((object) [
            'id' => '7', 'po_number' => 'PO-RBA2J7', 'distributor_id' => '2', 'status' => 'draft',
            'owner_approval_id' => null, 'committed_at' => null, 'version' => 1, 'commitment_evidence_id' => null,
        ], [
            (object) [
                'id' => '11', 'public_id' => '01JQZ8N4R2AAAA0000000000AA', 'ordered_qty' => 12,
                'unit_cost' => '85.5', 'distributor_quote_id' => null, 'source_document_id' => null,
            ],
        ]),
        // The committed order: every id set, two lines, and the amount carried at six decimal places.
        PurchaseOrderProjection::detail((object) [
            'id' => '8', 'po_number' => 'PO-RBA2K9', 'distributor_id' => '3', 'status' => 'committed',
            'owner_approval_id' => '31', 'committed_at' => '2026-12-15 09:30:00', 'version' => 4,
            'commitment_evidence_id' => '12',
        ], [
            (object) [
                'id' => '12', 'public_id' => '01JQZ8N4R2BBBB0000000000BB', 'ordered_qty' => 4,
                'unit_cost' => '1200.000000', 'distributor_quote_id' => '21', 'source_document_id' => '9',
            ],
            (object) [
                'id' => '13', 'public_id' => '01JQZ8N4R2CCCC0000000000CC', 'ordered_qty' => 1,
                'unit_cost' => '0', 'distributor_quote_id' => '21', 'source_document_id' => null,
            ],
        ]),
    ],
    'po_list' => [
        // The list read is the same row without the commitment id, so it is pinned as its own body rather than derived.
        PurchaseOrderProjection::detail((object) [
            'id' => '7', 'po_number' => 'PO-RBA2J7', 'distributor_id' => '2', 'status' => 'draft',
            'owner_approval_id' => null, 'committed_at' => null, 'version' => 1, 'commitment_evidence_id' => null,
        ], [
            (object) [
                'id' => '11', 'public_id' => '01JQZ8N4R2AAAA0000000000AA', 'ordered_qty' => 12,
                'unit_cost' => '85.5', 'distributor_quote_id' => null, 'source_document_id' => null,
            ],
        ], true),
    ],
    'approval' => [
        // A rejection carries a reason and no evidence; the list read answers neither evidence id.
        PurchaseOrderProjection::approval((object) [
            'id' => '31', 'subject_type' => 'purchase_order', 'subject_id' => '8', 'subject_version' => 3,
            'decision' => 'rejected', 'approver_id' => '1', 'reason' => 'The quoted price is above the agreed band.',
            'decided_at' => '2026-12-15 09:12:00',
        ], false),
        PurchaseOrderProjection::approval((object) [
            'id' => '32', 'subject_type' => 'purchase_order', 'subject_id' => '8', 'subject_version' => 4,
            'decision' => 'approved', 'approver_id' => '1', 'reason' => null,
            'decided_at' => '2026-12-15 09:30:00',
        ], false),
    ],
    'approval_detail' => [
        // The detail read adds the evidence id, which is null on the approval that decided without a document.
        PurchaseOrderProjection::approval((object) [
            'id' => '31', 'subject_type' => 'purchase_order', 'subject_id' => '8', 'subject_version' => 3,
            'decision' => 'rejected', 'approver_id' => '1', 'reason' => 'The quoted price is above the agreed band.',
            'decided_at' => '2026-12-15 09:12:00', 'evidence_id' => null,
        ], true),
        PurchaseOrderProjection::approval((object) [
            'id' => '32', 'subject_type' => 'purchase_order', 'subject_id' => '8', 'subject_version' => 4,
            'decision' => 'approved', 'approver_id' => '1', 'reason' => null,
            'decided_at' => '2026-12-15 09:30:00', 'evidence_id' => '12',
        ], true),
    ],
];

echo json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
