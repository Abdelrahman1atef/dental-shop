<?php

namespace App\Purchasing;

use App\Identity\AdminIdentity;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** Owns approval, rejection and factual commitment effects under caller-held command locks. */
final class PurchaseOrderWorkflowService
{
    public function __construct(private readonly PurchaseOrderRevisionService $revisions,
        private readonly AdminIdentity $identity) {}

    public function assertOwnerAuthoredApprovalGrant(stdClass $user): void
    {
        abort_unless($this->identity->currentPurchasingGrant($user, 'F07-API-015',
            ['PERM-07', 'PERM-F07-OWNER-AUTHORED-APPROVAL'], [], true, true), 409);
    }

    public function approve(stdClass $user, stdClass $session, stdClass $po, array $lines,
        array $input, array $proofFingerprints): array
    {
        abort_unless($po->status === 'submitted', 409);
        if ((bool) $po->owner_authored) {
            $this->assertOwnerAuthoredApprovalGrant($user);
        }
        $revision = $this->currentRevision($po);
        $this->reconstruct($po, $lines, $revision);
        $this->assertProofFingerprints($proofFingerprints, $po, $lines);
        $evidenceId = $input['evidence_id'] ?? null;
        if ($evidenceId !== null) {
            $this->consumeEvidence($user, $session, $evidenceId, AdminIdentity::PO_OWNER_DECISION);
        }
        $approvalId = $this->insertApproval($po, $revision, $user, 'approved', $input['reason'] ?? null, $evidenceId, 'F07-API-015');
        DB::table('purchase_orders')->where('id', $po->id)->update([
            'status' => 'approved', 'owner_approval_id' => $approvalId,
            'version' => (int) $po->version + 1, 'updated_at' => now(),
        ]);

        return ['row' => DB::table('purchase_orders')->where('id', $po->id)->first()];
    }

    public function reject(stdClass $user, stdClass $session, stdClass $po, array $lines, array $input): array
    {
        abort_unless($po->status === 'submitted', 409);
        $revision = $this->currentRevision($po);
        $this->assertHistoricalRevision($po, $revision);
        $evidenceId = $input['evidence_id'] ?? null;
        if ($evidenceId !== null) {
            $this->consumeEvidence($user, $session, $evidenceId, AdminIdentity::PO_OWNER_DECISION);
        }
        $this->insertApproval($po, $revision, $user, 'rejected', $input['reason'] ?? null, $evidenceId, 'F07-API-016');
        DB::table('purchase_orders')->where('id', $po->id)->update([
            'status' => 'draft', 'owner_approval_id' => null,
            'version' => (int) $po->version + 1, 'updated_at' => now(),
        ]);

        return ['row' => DB::table('purchase_orders')->where('id', $po->id)->first()];
    }

    public function commit(stdClass $user, stdClass $session, stdClass $po, array $lines,
        array $input, array $proofFingerprints): array
    {
        abort_unless($po->status === 'approved' && $po->owner_approval_id !== null, 409);
        $approval = DB::table('approvals')->where('id', $po->owner_approval_id)->lockForUpdate()->first();
        abort_unless($approval && $approval->decision === 'approved' && $approval->subject_type === 'purchase_order'
            && (string) $approval->subject_id === (string) $po->id, 409);
        $revision = DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)
            ->where('revision_no', $approval->subject_version)->lockForUpdate()->first();
        $latestRevision = DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)->max('revision_no');
        abort_unless($revision && (int) $approval->subject_version === (int) $latestRevision
            && hash_equals((string) $revision->content_hash, (string) $approval->subject_hash), 409);
        $this->reconstruct($po, $lines, $revision);
        $this->assertProofFingerprints($proofFingerprints, $po, $lines);
        $when = $this->strictUtc($input['committed_at']);
        $decidedAt = Carbon::createFromFormat('!Y-m-d H:i:s.u', $approval->decided_at, 'UTC');
        $databaseNow = DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc;
        $now = Carbon::createFromFormat('!Y-m-d H:i:s.u', $databaseNow, 'UTC');
        abort_unless($decidedAt && $now && $when->gt($decidedAt) && $when->lte($now), 422);
        $evidenceId = $this->consumeEvidence($user, $session, $input['evidence_id'], AdminIdentity::PO_COMMITMENT);
        DB::table('purchase_orders')->where('id', $po->id)->update([
            'status' => 'committed', 'committed_at' => $when->format('Y-m-d H:i:s.u'),
            'commitment_evidence_id' => $evidenceId, 'version' => (int) $po->version + 1,
            'updated_at' => $now->format('Y-m-d H:i:s.u'),
        ]);

        return ['row' => DB::table('purchase_orders')->where('id', $po->id)->first()];
    }

    /** Build the immutable evidence set from current typed parent references. */
    public function proofReferences(stdClass $po, array $lines, stdClass $distributor): array
    {
        $refs = [];
        $add = function (?string $rawId, string $type, array $binding) use (&$refs): void {
            if ($rawId === null) {
                return;
            }
            abort_unless(preg_match('/\A[1-9][0-9]*\z/', $rawId), 409);
            if (isset($refs[$rawId])) {
                abort_unless($refs[$rawId]['type'] === $type && $refs[$rawId]['binding'] === $binding, 409);

                return;
            }
            $row = DB::table('document_evidence')->where('id', $rawId)->first();
            abort_unless($row && $row->document_type === $type
                && preg_match('/\A[a-f0-9]{64}\z/i', (string) $row->sha256), 409);
            $refs[$rawId] = ['id' => $rawId, 'type' => $type, 'binding' => $binding, 'row' => $row];
        };
        $add($distributor->terms_document_id === null ? null : (string) $distributor->terms_document_id,
            AdminIdentity::DISTRIBUTOR_TERMS, ['distributor_id' => (string) $distributor->id]);
        foreach ($lines as $line) {
            $add($line->source_document_id === null ? null : (string) $line->source_document_id,
                AdminIdentity::PO_LINE_SOURCE, ['purchase_order_id' => (string) $po->id, 'sku_id' => (string) $line->sku_id]);
            if ($line->distributor_quote_id === null) {
                continue;
            }
            $quote = DB::table('distributor_quotes')->where('id', $line->distributor_quote_id)->first();
            abort_unless($quote && (string) $quote->distributor_id === (string) $po->distributor_id
                && (string) $quote->sku_id === (string) $line->sku_id && $quote->currency === 'EGP'
                && $this->revisions->cost((string) $quote->unit_cost) === $this->revisions->cost((string) $line->unit_cost), 409);
            $add($quote->terms_document_id === null ? null : (string) $quote->terms_document_id,
                AdminIdentity::QUOTE_TERMS, ['quote_id' => (string) $quote->id]);
            $add($quote->quality_document_id === null ? null : (string) $quote->quality_document_id,
                AdminIdentity::QUOTE_QUALITY, ['quote_id' => (string) $quote->id]);
        }
        uksort($refs, fn (string $a, string $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));

        return $refs;
    }

    public function assertProofBinding(array $proof, stdClass $po): void
    {
        $id = $proof['id'];
        $row = $proof['row'];
        $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $id)->first();
        abort_unless($stage && $stage->state === 'consumed' && $stage->document_type === $proof['type']
            && $row->provided_by_admin_id !== null, 409);
        if (! str_starts_with($proof['type'], 'po_')) {
            $now = DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc;
            $expires = Carbon::createFromFormat('!Y-m-d H:i:s.u', $stage->expires_at, 'UTC');
            $current = Carbon::createFromFormat('!Y-m-d H:i:s.u', $now, 'UTC');
            abort_unless($expires && $current && $expires->gt($current), 409);
        }
        abort_unless(match ($proof['type']) {
            AdminIdentity::DISTRIBUTOR_TERMS => DB::table('distributors')->where('id', $proof['binding']['distributor_id'])->where('terms_document_id', $id)->exists(),
            AdminIdentity::QUOTE_TERMS => DB::table('distributor_quotes')->where('id', $proof['binding']['quote_id'])->where('terms_document_id', $id)->exists(),
            AdminIdentity::QUOTE_QUALITY => DB::table('distributor_quotes')->where('id', $proof['binding']['quote_id'])->where('quality_document_id', $id)->exists(),
            AdminIdentity::PO_LINE_SOURCE => DB::table('purchase_order_line_evidence_history as h')->join('document_evidence as e', 'e.id', '=', 'h.evidence_id')
                ->where('h.purchase_order_id', $po->id)->where('h.sku_id', $proof['binding']['sku_id'])->where('h.evidence_id', $id)
                ->where('h.evidence_sha256', $row->sha256)->whereColumn('e.provided_by_admin_id', 'h.bound_by')->exists(),
            default => false,
        }, 409);
    }

    public function assertProofFingerprints(array $expected, stdClass $po, array $lines): void
    {
        $distributor = DB::table('distributors')->where('id', $po->distributor_id)->first();
        abort_unless($distributor, 409);
        $current = $this->proofReferences($po, $lines, $distributor);
        abort_unless(array_keys($current) === array_keys($expected), 409);
        foreach ($current as $id => $proof) {
            $this->assertProofBinding($proof, $po);
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $id)->first();
            $row = $proof['row'];
            abort_unless(hash_equals($expected[$id]['bytes_sha256'], (string) $row->sha256)
                && $expected[$id]['byte_size'] === (string) $row->byte_size
                && hash_equals($expected[$id]['storage_key'], (string) $row->storage_key)
                && $expected[$id]['type'] === $row->document_type && $stage
                && (string) $stage->actor_admin_id === $expected[$id]['stage_actor_admin_id']
                && hash_equals((string) $stage->session_binding, $expected[$id]['stage_session_binding']), 409);
        }
    }

    private function currentRevision(stdClass $po): stdClass
    {
        $revision = DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)
            ->orderByDesc('revision_no')->lockForUpdate()->first();
        abort_unless($revision, 409);

        return $revision;
    }

    private function reconstruct(stdClass $po, array $lines, ?stdClass $revision): void
    {
        abort_unless($revision && hash_equals($revision->content_hash, hash('sha256', $revision->canonical_content)), 409);
        $distributor = DB::table('distributors')->where('id', $po->distributor_id)->first();
        abort_unless($distributor && $distributor->status === 'approved', 409);
        $current = $this->revisions->revision($po, $lines, $distributor, (int) $revision->revision_no);
        abort_unless(hash_equals($revision->canonical_content, $current), 409);
    }

    private function assertHistoricalRevision(stdClass $po, ?stdClass $revision): void
    {
        abort_unless($revision && (string) $revision->purchase_order_id === (string) $po->id
            && hash_equals((string) $revision->content_hash, hash('sha256', (string) $revision->canonical_content)), 409);
        try {
            $content = json_decode($revision->canonical_content, true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(409);
        }
        abort_unless(is_array($content) && ($content['schema'] ?? null) === 'F07-PO-REVISION-2'
            && (string) ($content['purchase_order_id'] ?? '') === (string) $po->id
            && (int) ($content['revision_no'] ?? 0) === (int) $revision->revision_no, 409);
    }

    /** Authorization and F14-034 source checks are completed before business roots are locked. */
    private function consumeEvidence(stdClass $user, stdClass $session, string $id, string $type): string
    {
        $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $id)->orderBy('id')->lockForUpdate()->first();
        abort_unless($stage && $stage->document_type === $type && $stage->state === 'staged'
            && Carbon::parse($stage->expires_at)->gt(now())
            && (string) $stage->actor_admin_id === (string) $user->id
            && hash_equals($stage->session_binding, $session->handle_hash), 404);
        $document = DB::table('document_evidence')->where('id', $id)->lockForUpdate()->first();
        abort_unless($document && $document->document_type === $type
            && (string) $document->provided_by_admin_id === (string) $user->id
            && preg_match('/\A[a-f0-9]{64}\z/i', (string) $document->sha256), 404);
        DB::table('procurement_evidence_staging')->where('id', $stage->id)->update(['state' => 'consumed', 'consumed_at' => now()]);

        return $id;
    }

    private function insertApproval(stdClass $po, stdClass $revision, stdClass $user, string $decision,
        ?string $reason, ?string $evidence, string $operation): string
    {
        $decidedAt = DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc;
        $id = DB::table('approvals')->insertGetId([
            'created_at' => now(), 'subject_type' => 'purchase_order', 'subject_id' => (string) $po->id,
            'subject_version' => (int) $revision->revision_no, 'subject_hash' => $revision->content_hash,
            'decision' => $decision, 'approver_id' => (string) $user->id,
            'requested_by' => (string) $revision->submitted_by, 'reason' => $reason,
            'decided_at' => $decidedAt, 'operation_key' => $operation.':'.Str::uuid(), 'evidence_id' => $evidence,
        ]);

        return (string) $id;
    }

    private function strictUtc(string $value): Carbon
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z\z/', $value)) {
            abort(422);
        }
        $normalized = preg_match('/\.(\d{1,6})Z\z/', $value, $fraction)
            ? preg_replace('/\.\d{1,6}Z\z/', '.'.str_pad($fraction[1], 6, '0').'Z', $value)
            : substr($value, 0, -1).'.000000Z';
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $normalized, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();
        abort_unless($parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $parsed->format('Y-m-d\TH:i:s.u\Z') === $normalized, 422);

        return Carbon::instance($parsed);
    }
}
