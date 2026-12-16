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
 * The moments are naive datetimes, which is what the columns hold, and the timezone is pinned to the application's
 * own so the output does not depend on the runner's default.
 */
use App\Payments\CodCollectionProjection;
use App\Picking\ShipmentReadProjection;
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
];

echo json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
