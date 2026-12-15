<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One handover document, one shipment.
 *
 * `F05-API-009` now requires the document to be staged and consumes the stage, which is the command's own guarantee.
 * This is the layer under it: a shipment names its evidence through a plain foreign key, so nothing at the schema
 * stopped two shipments from pointing at one document. The other evidence consumers already carry the equivalent -
 * `qc_records_evidence_id_unique`, `lot_hold_events_evidence_id_unique`, `procurement_staging_evidence_unique` - and a
 * document that backs two parcels is a record of a handover that happened once and claims to have happened twice.
 *
 * The index is added after a probe: a database that already holds the duplicate this migration exists to prevent cannot
 * be repaired by guessing which of the two rows is the real one, so it refuses and says so.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicate = DB::selectOne('SELECT evidence_id FROM shipments GROUP BY evidence_id HAVING COUNT(*) > 1 LIMIT 1');
        if ($duplicate !== null) {
            throw new LogicException('Shipments already share evidence id '.$duplicate->evidence_id
                .'; decide which handover each document records before adding the unique.');
        }
        DB::statement('ALTER TABLE shipments ADD UNIQUE KEY shipments_evidence_id_unique (evidence_id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE shipments DROP INDEX shipments_evidence_id_unique');
    }
};
