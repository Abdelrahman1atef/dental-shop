<?php

namespace App\Purchasing;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Builds immutable source-bound PO revision bytes using the accepted v2 wire vector. */
final class PurchaseOrderRevisionService
{
    public function revision(stdClass $po, array $lines, stdClass $distributor, int $revisionNo): string
    {
        $termsId = null;
        $termsHash = null;
        if ($distributor->terms_document_id !== null) {
            $termsId = (string) $distributor->terms_document_id;
            $terms = DB::table('document_evidence')->where('id', $termsId)->first();
            abort_unless($terms && $terms->document_type === AdminIdentity::DISTRIBUTOR_TERMS
                && preg_match('/\A[a-f0-9]{64}\z/i', (string) $terms->sha256), 409);
            $termsHash = (string) $terms->sha256;
        }

        $items = [];
        foreach ($lines as $line) {
            $sourceId = $line->source_document_id === null ? null : (string) $line->source_document_id;
            $sourceHash = null;
            if ($sourceId !== null) {
                $source = DB::table('document_evidence')->where('id', $sourceId)->first();
                $history = DB::table('purchase_order_line_evidence_history')->where('purchase_order_id', $po->id)
                    ->where('sku_id', (string) $line->sku_id)->where('evidence_id', $sourceId)->first();
                abort_unless($source && $source->document_type === AdminIdentity::PO_LINE_SOURCE && $history
                    && hash_equals((string) $history->evidence_sha256, (string) $source->sha256)
                    && preg_match('/\A[a-f0-9]{64}\z/i', (string) $source->sha256), 409);
                $sourceHash = (string) $source->sha256;
            }

            $quote = $line->distributor_quote_id === null ? null
                : DB::table('distributor_quotes')->where('id', $line->distributor_quote_id)->first();
            $quote = $quote === null ? null : (array) $quote;
            $items[] = [
                'sku_id' => (string) $line->sku_id,
                'ordered_qty' => (int) $line->ordered_qty,
                'unit_cost' => $this->cost((string) $line->unit_cost),
                'distributor_quote_id' => $line->distributor_quote_id === null ? null : (string) $line->distributor_quote_id,
                'source_document_id' => $sourceId,
                'source_document_sha256' => $sourceHash,
                'quote_source' => $quote === null ? null : [
                    'id' => (string) $quote['id'],
                    'distributor_id' => (string) $quote['distributor_id'],
                    'sku_id' => (string) $quote['sku_id'],
                    'currency' => $quote['currency'],
                    'quote_date' => (string) $quote['quote_date'],
                    'valid_until' => $quote['valid_until'] === null ? null : (string) $quote['valid_until'],
                    'unit_cost' => $this->cost((string) $quote['unit_cost']),
                    'pack_basis' => $quote['pack_basis'],
                    'terms_document_id' => $quote['terms_document_id'] === null ? null : (string) $quote['terms_document_id'],
                    'terms_sha256' => $this->typedEvidenceHash($quote['terms_document_id'], AdminIdentity::QUOTE_TERMS),
                    'quality_document_id' => $quote['quality_document_id'] === null ? null : (string) $quote['quality_document_id'],
                    'quality_sha256' => $this->typedEvidenceHash($quote['quality_document_id'], AdminIdentity::QUOTE_QUALITY),
                ],
            ];
        }
        usort($items, fn ($a, $b) => strlen($a['sku_id']) <=> strlen($b['sku_id']) ?: strcmp($a['sku_id'], $b['sku_id']));
        $object = [
            'schema' => 'F07-PO-REVISION-2',
            'purchase_order_id' => (string) $po->id,
            'revision_no' => $revisionNo,
            'po_number' => $po->po_number,
            'currency' => 'EGP',
            'distributor' => ['id' => (string) $distributor->id, 'status' => $distributor->status,
                'terms_document_id' => $termsId, 'terms_sha256' => $termsHash],
            'owner_authored' => (bool) $po->owner_authored,
            'items' => $items,
        ];

        return $this->canonicalRevision($object);
    }

    public function canonicalRevision(array $object): string
    {
        abort_unless(array_keys($object) === ['schema', 'purchase_order_id', 'revision_no', 'po_number', 'currency', 'distributor', 'owner_authored', 'items']
            && array_keys($object['distributor'] ?? []) === ['id', 'status', 'terms_document_id', 'terms_sha256']
            && is_array($object['items'] ?? null), 500);
        foreach ($object['items'] as $item) {
            abort_unless(is_array($item) && array_keys($item) === ['sku_id', 'ordered_qty', 'unit_cost', 'distributor_quote_id', 'source_document_id', 'source_document_sha256', 'quote_source'], 500);
            if ($item['quote_source'] !== null) {
                abort_unless(is_array($item['quote_source']) && array_keys($item['quote_source']) === ['id', 'distributor_id', 'sku_id', 'currency', 'quote_date', 'valid_until', 'unit_cost', 'pack_basis', 'terms_document_id', 'terms_sha256', 'quality_document_id', 'quality_sha256'], 500);
            }
        }

        return json_encode($object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function quoteMatches(stdClass $line, stdClass $po): bool
    {
        $quote = DB::table('distributor_quotes')->where('id', $line->distributor_quote_id)->first();

        return $quote && $quote->currency === 'EGP' && (string) $quote->distributor_id === (string) $po->distributor_id
            && (string) $quote->sku_id === (string) $line->sku_id
            && $this->cost((string) $quote->unit_cost) === $this->cost((string) $line->unit_cost)
            && $line->source_document_id !== null;
    }

    /** The wire shape of a PO amount lives with the projection; this keeps the call sites that already use it. */
    public function cost(string $value): string
    {
        return PurchaseOrderProjection::cost($value);
    }

    private function typedEvidenceHash(?string $id, string $type): ?string
    {
        if ($id === null) {
            return null;
        }
        $document = DB::table('document_evidence')->where('id', $id)->first();
        abort_unless($document && $document->document_type === $type
            && preg_match('/\A[a-f0-9]{64}\z/i', (string) $document->sha256), 409);

        return (string) $document->sha256;
    }
}
