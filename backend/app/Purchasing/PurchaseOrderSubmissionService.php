<?php

namespace App\Purchasing;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Owns the submitted-revision command; caller supplies the already-authorized, locked PO roots. */
final class PurchaseOrderSubmissionService
{
    public function __construct(private readonly PurchaseOrderRevisionService $revisions) {}

    /** @return array{row:stdClass,effect:array{revision_no:int,hash:string}} */
    public function submit(stdClass $user, stdClass $po, array $lines): array
    {
        abort_unless($po->status === 'draft', 409);
        $distributor = DB::table('distributors')->where('id', $po->distributor_id)->lockForUpdate()->first();
        abort_unless($distributor && $distributor->status === 'approved', 409);
        abort_unless($lines !== [], 409);
        foreach ($lines as $line) {
            abort_unless($line->source_document_id !== null, 409); // fail closed until exact unit/provenance is established
            abort_if($line->distributor_quote_id !== null && ! $this->revisions->quoteMatches($line, $po), 409);
            $evidence = DB::table('document_evidence')->where('id', $line->source_document_id)->lockForUpdate()->first();
            abort_unless($evidence && $evidence->document_type === AdminIdentity::PO_LINE_SOURCE, 409);
        }

        $revisionNo = (int) DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)->max('revision_no') + 1;
        $canonical = $this->revisions->revision($po, $lines, $distributor, $revisionNo);
        $hash = hash('sha256', $canonical);
        DB::table('purchase_order_revisions')->insert([
            'created_at' => now(),
            'purchase_order_id' => (string) $po->id,
            'revision_no' => $revisionNo,
            'submitted_by' => (string) $user->id,
            'canonical_content' => $canonical,
            'content_hash' => $hash,
        ]);
        DB::table('purchase_orders')->where('id', $po->id)->update([
            'status' => 'submitted',
            'version' => (int) $po->version + 1,
            'updated_at' => now(),
        ]);
        $updated = DB::table('purchase_orders')->where('id', $po->id)->first();

        return ['row' => $updated, 'effect' => ['revision_no' => $revisionNo, 'hash' => $hash]];
    }
}
