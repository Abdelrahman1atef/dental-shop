<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * F06 Stage 3 maker commands against the isolated MySQL 8.4 profile.
 *
 * Every test runs inside its own transaction so the fixtures never leak into
 * the next case, and each one asserts the persisted rows, not just the DTO.
 */
final class F06CountMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic count maker phrase 2026';

    private array $cookies = [];

    /** @var array<string,string> TOTP seeds for accounts this test created */
    private array $secrets = [];

    private string $skuId = '';

    private string $lotId = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        $this->fixture();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_maker_flow_creates_a_count_recounts_and_submits_for_review(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-013', 'F06-API-014', 'PERM-F06-COUNT-READ', 'F06-API-011']);
        $key = (string) Str::uuid();
        $body = ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]];

        $created = $this->exchange('POST', self::BASE.'/stock-counts', $body, ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $created->assertCreated();
        $countId = (string) $created->json('data.id');
        self::assertSame('open', $created->json('data.status'));
        self::assertSame(1, $created->json('data.version'));
        self::assertSame(10, $created->json('data.items.0.system_qty'));
        self::assertSame(8, $created->json('data.items.0.counted_qty'));
        self::assertSame('/api/v1/admin/stock-counts/'.$countId, $created->headers->get('Location'));
        $etag = $created->headers->get('ETag');
        self::assertSame('"v1-stock-count-'.$countId.'-v1"', $etag);

        $stored = DB::table('stock_count_lines')->where('stock_count_id', $countId)->first();
        self::assertSame(10, (int) $stored->system_qty);
        self::assertSame(1, (int) $stored->balance_version);
        self::assertSame(0, DB::table('stock_movements')->count(), 'Creating a count must not move stock.');

        // The same intent replays the original 201 and the original body.
        $replay = $this->exchange('POST', self::BASE.'/stock-counts', $body, ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $replay->assertCreated();
        // MySQL normalises JSON object key order in the stored intent, so the replay is
        // the same body by value rather than byte for byte.
        self::assertEquals($created->json(), $replay->json());
        self::assertSame(1, DB::table('stock_counts')->count());

        // A different intent under the same key is a conflict, not a replay.
        $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'quarantine', 'counted_qty' => 1]]],
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(409);

        $lineId = (string) $created->json('data.items.0.id');

        $recount = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/recount',
            ['items' => [['line_id' => $lineId, 'recount_qty' => 8, 'balance_version' => 1]], 'reason' => 'Second physical count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag]);
        $recount->assertOk();
        self::assertSame(2, $recount->json('data.version'));
        self::assertSame(8, $recount->json('data.items.0.recount_qty'));
        self::assertSame(1, DB::table('stock_count_recount_events')->where('count_line_id', $lineId)->count());

        // The same key with the stale ETag cannot append a second observation.
        $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/recount',
            ['items' => [['line_id' => $lineId, 'recount_qty' => 8, 'balance_version' => 1]], 'reason' => 'Second physical count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])->assertStatus(412);

        // A recount measured against a balance that has since moved is refused.
        DB::table('stock_balances')->where('lot_id', $this->lotId)->update(['version' => 2]);
        $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/recount',
            ['items' => [['line_id' => $lineId, 'recount_qty' => 8, 'balance_version' => 1]], 'reason' => 'Stale observation'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $recount->headers->get('ETag')])
            ->assertStatus(412);

        // The guard is proved; restore the balance the observation was taken against so
        // the freshness check at submit has something true to compare with.
        DB::table('stock_balances')->where('lot_id', $this->lotId)->update(['version' => 1]);

        // The observation is fresh, so the discrepancy itself is allowed to reach review.
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $recount->headers->get('ETag')]);
        $submitted->assertOk();
        self::assertSame('review', $submitted->json('data.status'));
        self::assertSame(3, $submitted->json('data.version'));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'f06.count.submitted')->count());
    }

    public function test_create_rejects_duplicate_and_malformed_observations(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012']);
        $key = fn () => ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];

        $this->exchange('POST', self::BASE.'/stock-counts', ['items' => [
            ['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 1],
            ['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 2],
        ]], $key())->assertStatus(422);

        $this->exchange('POST', self::BASE.'/stock-counts', ['items' => [
            ['lot_id' => $this->lotId, 'bucket' => 'reserved', 'counted_qty' => 1],
        ]], $key())->assertStatus(422);

        $this->exchange('POST', self::BASE.'/stock-counts', ['items' => [
            ['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => -1],
        ]], $key())->assertStatus(422);

        $this->exchange('POST', self::BASE.'/stock-counts', ['items' => []], $key())->assertStatus(422);
        self::assertSame(0, DB::table('stock_counts')->count());
    }

    public function test_commands_require_their_precondition_and_grant(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-013', 'F06-API-014']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 10]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');

        // Missing precondition is 428, not a silent write.
        $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(428);

        // A role without the exact operation capability cannot create a count.
        $this->loginMaker(['PERM-10']);
        $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 10]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(403);
    }

    public function test_adjustment_is_derived_by_the_server_and_posts_one_movement(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();

        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Two units missing at the shelf'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])
            ->assertCreated();
        self::assertSame('-2', $request->json('data.quantity_delta'));
        self::assertSame('pending', $request->json('data.status'));
        self::assertSame(0, DB::table('stock_movements')->count());

        $this->loginMaker(['PERM-11', 'F06-API-019']);
        $approved = $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Verified on the shelf'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'HTTP_IF_MATCH' => $request->headers->get('ETag')])->assertOk();
        self::assertSame('posted', $approved->json('data.status'));
        self::assertSame(1, DB::table('stock_movements')->where('source_type', 'stock_adjustment')->count());
        self::assertSame(-2, (int) DB::table('stock_movements')->where('source_type', 'stock_adjustment')->value('released_delta'));
        self::assertSame(8, (int) DB::table('stock_balances')->where('lot_id', $this->lotId)->value('released_qty'));
        self::assertSame(2, (int) DB::table('stock_balances')->where('lot_id', $this->lotId)->value('version'));
        self::assertSame(1, DB::table('approvals')->where('subject_type', 'stock_adjustment')
            ->where('decision', 'approved')->count());
    }

    public function test_the_derived_delta_counts_movements_after_the_observation(): void
    {
        // Count 8 against a book of 10, then sell one unit while the count waits in
        // review. The correction owed is -2, not -1, and it is not a conflict.
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();

        DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $this->lotId, 'sku_id' => $this->skuId,
            'movement_type' => 'sale', 'released_delta' => -1, 'source_type' => 'test_sale', 'source_id' => 1,
            'operation_key' => 'test-sale-'.Str::uuid(), 'occurred_at' => now(), 'reason' => 'Sold while counting']);
        DB::table('stock_balances')->where('lot_id', $this->lotId)->update(['released_qty' => 9, 'version' => 2]);

        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Short count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])
            ->assertCreated();
        self::assertSame('-2', $request->json('data.quantity_delta'));

        $stored = DB::table('stock_adjustments')->where('id', $request->json('data.id'))->first();
        self::assertSame(8, (int) $stored->source_observed_qty);
        self::assertSame(7, (int) $stored->reconciled_observed_qty);
        self::assertSame(9, (int) $stored->request_bucket_qty);
        self::assertSame(2, (int) $stored->request_balance_version);
        self::assertSame(0, (int) $stored->source_revision_no);
        self::assertNull($stored->source_recount_event_id);
        self::assertSame(64, strlen((string) $stored->subject_hash));

        // A second sale before approval moves the ledger again, so the snapshot no
        // longer holds and the approval disputes instead of posting -2.
        DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $this->lotId, 'sku_id' => $this->skuId,
            'movement_type' => 'sale', 'released_delta' => -1, 'source_type' => 'test_sale', 'source_id' => 2,
            'operation_key' => 'test-sale-'.Str::uuid(), 'occurred_at' => now(), 'reason' => 'Sold again']);
        DB::table('stock_balances')->where('lot_id', $this->lotId)->update(['released_qty' => 8, 'version' => 3]);

        $this->loginMaker(['PERM-11', 'F06-API-019']);
        $approved = $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Approve'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'HTTP_IF_MATCH' => $request->headers->get('ETag')])->assertOk();
        self::assertSame('disputed', $approved->json('data.status'));
        self::assertSame(2, DB::table('stock_movements')->count(), 'The dispute posts no movement of its own.');
    }

    public function test_an_untouched_snapshot_posts_the_stored_delta(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => (string) $created->json('data.items.0.id'), 'reason' => 'Short count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])
            ->assertCreated();

        $this->loginMaker(['PERM-11', 'F06-API-019']);
        $approved = $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Approve'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'HTTP_IF_MATCH' => $request->headers->get('ETag')])->assertOk();
        self::assertSame('posted', $approved->json('data.status'));
        self::assertSame(8, (int) DB::table('stock_balances')->where('lot_id', $this->lotId)->value('released_qty'));
        $approval = DB::table('approvals')->where('subject_type', 'stock_adjustment')->first();
        $adjustment = DB::table('stock_adjustments')->where('id', $request->json('data.id'))->first();
        self::assertSame($adjustment->subject_hash, $approval->subject_hash,
            'The approval binds the stored snapshot hash.');
    }

    public function test_a_ledger_that_moved_after_the_request_disputes_instead_of_posting(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => (string) $created->json('data.items.0.id'), 'reason' => 'Short count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])
            ->assertCreated();

        DB::table('stock_balances')->where('lot_id', $this->lotId)->update(['released_qty' => 9, 'version' => 2]);
        $this->loginMaker(['PERM-11', 'F06-API-019']);
        $result = $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Approved'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'HTTP_IF_MATCH' => $request->headers->get('ETag')])->assertOk();
        self::assertSame('disputed', $result->json('data.status'));
        self::assertSame(0, DB::table('stock_movements')->count());
        self::assertSame(0, DB::table('approvals')->where('subject_type', 'stock_adjustment')->count());
    }

    public function test_a_positive_released_correction_stays_policy_blocked(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 12]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => (string) $created->json('data.items.0.id'), 'reason' => 'Two extra units found'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])
            ->assertCreated();
        self::assertSame('2', $request->json('data.quantity_delta'));

        $this->loginMaker(['PERM-11', 'F06-API-019']);
        $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Found them'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'HTTP_IF_MATCH' => $request->headers->get('ETag')])->assertStatus(409);
        self::assertSame(0, DB::table('stock_movements')->count());
        self::assertSame(10, (int) DB::table('stock_balances')->where('lot_id', $this->lotId)->value('released_qty'));
    }

    public function test_count_dispute_is_raised_and_resolved_without_moving_stock(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-013', 'F06-API-014', 'F06-API-021',
            'PERM-F06-COUNT-READ', 'F06-API-011']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $created->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');

        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')]);
        $submitted->assertOk();
        self::assertSame('review', $submitted->json('data.status'));

        $raised = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/lines/'.$lineId.'/dispute',
            ['reason' => 'Shelf count disagrees with the ledger'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')]);
        $raised->assertOk();
        self::assertSame(3, $raised->json('data.version'));
        self::assertSame(1, DB::table('stock_count_dispute_events')->where('action', 'raise')->count());
        self::assertSame(1, DB::table('stock_count_active_disputes')->where('stock_count_line_id', $lineId)->count());
        self::assertSame(0, DB::table('stock_movements')->count(), 'A dispute must not move stock.');
        self::assertSame(0, (int) DB::table('lots')->where('id', $this->lotId)->value('blocked'));

        $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'dismiss', 'reason' => 'Resolve my own'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $raised->headers->get('ETag')])
            ->assertStatus(403);

        $etag = $raised->headers->get('ETag');
        $this->loginMaker(['PERM-11', 'F06-API-015', 'F06-API-022']);

        $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'recount', 'reason' => 'Ask for a recount'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])
            ->assertStatus(409);

        $resolved = $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'dismiss', 'reason' => 'Recount agreed with the shelf'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag]);
        $resolved->assertOk();
        self::assertSame(4, $resolved->json('data.version'));
        self::assertSame(0, DB::table('stock_count_active_disputes')->where('stock_count_line_id', $lineId)->count());
        self::assertSame(1, DB::table('stock_count_dispute_events')->where('action', 'resolve')->count());
        self::assertSame(0, DB::table('stock_movements')->count());

        $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'dismiss', 'reason' => 'Resolve again'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $resolved->headers->get('ETag')])
            ->assertStatus(409);
    }

    public function test_the_resolver_differs_from_the_count_maker_and_the_requester(): void
    {
        // The count maker is one person, the disputing maker another, and the
        // requester a third. Each separation clause has to be able to fail.
        $countMakerId = $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();

        $this->loginMaker(['PERM-10', 'F06-API-021']);
        $raised = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/lines/'.$lineId.'/dispute',
            ['reason' => 'Second counter disagrees'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])->assertOk();

        // A third person requests the correction, then tries to resolve the dispute.
        $this->loginMaker(['PERM-10', 'F06-API-011', 'F06-API-018', 'PERM-11', 'F06-API-022', 'PERM-F06-COUNT-READ']);
        $current = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk();
        $requested = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Book the variance'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $current->headers->get('ETag')])->assertCreated();
        $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'dismiss', 'reason' => 'Resolve my own request'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $raised->headers->get('ETag')])
            ->assertStatus(403);

        // The count maker cannot resolve either, even after being granted the checker
        // operation: the counted_by clause is what refuses it.
        $makerRoleId = (string) DB::table('admin_role_assignments')->where('admin_user_id', $countMakerId)->value('role_id');
        $codes = json_decode((string) DB::table('admin_roles')->where('id', $makerRoleId)->value('permission_codes'), true);
        $codes = array_values(array_unique(array_merge($codes,
            ['PERM-11', 'F06-API-022', 'F06-API-011', 'PERM-F06-COUNT-READ'])));
        DB::table('admin_roles')->where('id', $makerRoleId)
            ->update(['permission_codes' => json_encode($codes, JSON_THROW_ON_ERROR)]);
        $this->signIn($countMakerId);
        $etag = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk()->headers->get('ETag');
        $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'dismiss', 'reason' => 'Resolve the count I made'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])
            ->assertStatus(403);
        self::assertSame(1, DB::table('stock_count_active_disputes')->count());
        self::assertSame(1, DB::table('stock_adjustments')->count());
        self::assertNotNull($requested->json('data.id'));
    }

    public function test_an_open_dispute_blocks_close_and_a_rejected_correction_still_closes(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018', 'F06-API-021']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $raised = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/lines/'.$lineId.'/dispute',
            ['reason' => 'Counter and shelf disagree'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])->assertOk();

        // An open dispute blocks the close.
        $this->loginMaker(['PERM-11', 'F06-API-011', 'F06-API-015', 'F06-API-022', 'PERM-F06-COUNT-READ']);
        $etag = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk()->headers->get('ETag');
        $blocked = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/close', ['reason' => 'Close anyway'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag]);
        $blocked->assertStatus(409);
        self::assertSame('review', DB::table('stock_counts')->where('id', $countId)->value('status'));
        self::assertSame(0, DB::table('stock_count_line_outcomes')->count(),
            'A refused close writes no outcome row.');
        self::assertNotNull($raised->json('data.version'));

        // Resolve the dispute, request a correction and reject it: the line records
        // the rejection and the count still closes, with no movement.
        $resolved = $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'dismiss', 'reason' => 'Dispute withdrawn'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])->assertOk();
        $this->loginMaker(['PERM-10', 'F06-API-011', 'F06-API-018', 'PERM-F06-COUNT-READ']);
        $makerEtag = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk()->headers->get('ETag');
        $requested = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Book the variance'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $makerEtag])->assertCreated();
        $this->loginMaker(['PERM-11', 'F06-API-011', 'F06-API-015', 'F06-API-020', 'PERM-F06-COUNT-READ']);
        $this->exchange('POST', self::BASE.'/stock-adjustments/'.$requested->json('data.id').'/reject',
            ['reason' => 'Not approved'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $requested->headers->get('ETag')])
            ->assertOk();
        $closeEtag = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk()->headers->get('ETag');
        $closed = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/close', ['reason' => 'Close'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $closeEtag])->assertOk();
        self::assertSame('closed', $closed->json('data.status'));
        self::assertSame('rejected', DB::table('stock_count_line_outcomes')->value('outcome'));
        self::assertSame(0, DB::table('stock_movements')->count(), 'A rejected correction posts nothing.');
        self::assertNotNull($resolved->json('data.version'));
    }

    public function test_the_stage3_checks_and_uniques_bite(): void
    {
        // The design asks for constraint enforcement to be verified directly, so each
        // row below is one the schema must refuse.
        $this->loginMaker(['PERM-10', 'F06-API-012']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $lineId = (string) $created->json('data.items.0.id');
        $adminId = (string) DB::table('admin_users')->value('id');
        $now = now();

        $refused = function (callable $insert, string $label): void {
            try {
                $insert();
            } catch (QueryException) {
                return;
            }
            self::fail('The database accepted a row the schema should refuse: '.$label);
        };

        $dispute = ['created_at' => $now, 'stock_count_line_id' => $lineId, 'lot_id' => $this->lotId,
            'bucket' => 'released', 'action' => 'raise', 'reason' => 'disagreement',
            'actor_admin_id' => $adminId, 'operation_key' => 'check-'.Str::uuid()];

        // A raise may not carry a resolution, and a resolve must name the raise it closes.
        $refused(fn () => DB::table('stock_count_dispute_events')->insert(
            $dispute + ['resolution' => 'dismiss']), 'raise with a resolution');
        $refused(fn () => DB::table('stock_count_dispute_events')->insert(
            array_merge($dispute, ['action' => 'resolve', 'resolution' => 'dismiss', 'target_action' => 'raise'])),
            'resolve without a target raise');

        // An adjustment must carry a real subject hash and a nonzero delta.
        $adjustment = ['created_at' => $now, 'updated_at' => $now, 'count_line_id' => $lineId,
            'source_revision_no' => 0, 'source_observed_qty' => 8, 'source_balance_version' => 1,
            'reconciled_observed_qty' => 8, 'request_bucket_qty' => 10, 'request_balance_version' => 1,
            'subject_hash' => str_repeat('a', 64), 'quantity_delta' => -2, 'requested_by' => $adminId,
            'status' => 'pending', 'reason' => 'short', 'version' => 1];
        $refused(fn () => DB::table('stock_adjustments')->insert(
            array_merge($adjustment, ['quantity_delta' => 0])), 'zero delta');
        $refused(fn () => DB::table('stock_adjustments')->insert(
            array_merge($adjustment, ['subject_hash' => 'not-a-hash'])), 'malformed subject hash');
        $refused(fn () => DB::table('stock_adjustments')->insert(
            array_merge($adjustment, ['status' => 'posted'])), 'posted without movement or approval');

        // Only one live adjustment per line.
        DB::table('stock_adjustments')->insert($adjustment);
        $refused(fn () => DB::table('stock_adjustments')->insert($adjustment), 'a second active adjustment');

        // A close outcome must name the adjustment it records, once per line.
        $outcome = ['created_at' => $now, 'stock_count_line_id' => $lineId, 'outcome' => 'posted',
            'adjustment_id' => DB::table('stock_adjustments')->value('id'), 'checker_id' => $adminId,
            'reason' => 'close', 'operation_key' => 'outcome-'.Str::uuid()];
        $refused(fn () => DB::table('stock_count_line_outcomes')->insert(
            array_merge($outcome, ['adjustment_id' => null])), 'posted outcome without an adjustment');
        DB::table('stock_count_line_outcomes')->insert($outcome);
        $refused(fn () => DB::table('stock_count_line_outcomes')->insert(
            array_merge($outcome, ['operation_key' => 'outcome-'.Str::uuid()])), 'a second outcome for one line');
    }

    public function test_the_session_projects_exactly_the_count_operations_a_role_holds(): void
    {
        $this->loginMaker(['PERM-10', 'PERM-F06-COUNT-READ', 'F06-API-010', 'F06-API-011', 'F06-API-012',
            'F06-API-013', 'F06-API-014', 'F06-API-018', 'F06-API-021']);
        $maker = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame(['F06-API-010', 'F06-API-011'],
            $maker->json('data.purchasing_access.count_access.read_operations'));
        self::assertSame(['F06-API-012', 'F06-API-013', 'F06-API-014', 'F06-API-018', 'F06-API-021'],
            $maker->json('data.purchasing_access.count_access.write_operations'));

        $this->loginMaker(['PERM-11', 'PERM-F06-COUNT-READ', 'F06-API-010', 'F06-API-011', 'F06-API-015',
            'F06-API-019', 'F06-API-020', 'F06-API-022']);
        $checker = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame(['F06-API-010', 'F06-API-011'],
            $checker->json('data.purchasing_access.count_access.read_operations'));
        self::assertSame(['F06-API-015', 'F06-API-019', 'F06-API-020', 'F06-API-022'],
            $checker->json('data.purchasing_access.count_access.write_operations'));

        // A role with the source permission but no count operation sees no count surface.
        $this->loginMaker(['PERM-10']);
        $plain = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame([], $plain->json('data.purchasing_access.count_access.read_operations'));
        self::assertSame([], $plain->json('data.purchasing_access.count_access.write_operations'));
    }

    public function test_a_posted_correction_is_not_counted_as_a_physical_movement(): void
    {
        // Book 10, counted 8, correction -2 posted. A second request must not treat the
        // posted correction as stock that moved and derive another -2.
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Short count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])
            ->assertCreated();
        $this->loginMaker(['PERM-11', 'F06-API-019']);
        $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Approved'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'HTTP_IF_MATCH' => $request->headers->get('ETag')])->assertOk();
        self::assertSame(8, (int) DB::table('stock_balances')->where('lot_id', $this->lotId)->value('released_qty'));
        self::assertSame(1, DB::table('stock_movements')->where('movement_type', 'count_adjustment')->count());

        // The same observation cannot be corrected twice, and the posted correction is
        // not summed into the reconciliation.
        $this->loginMaker(['PERM-10', 'F06-API-011', 'F06-API-018', 'PERM-F06-COUNT-READ']);
        $current = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk();
        $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Correct it again'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $current->headers->get('ETag')])
            ->assertStatus(409);
        self::assertSame(1, DB::table('stock_adjustments')->count());
    }

    public function test_a_net_zero_movement_pair_after_the_request_still_disputes(): void
    {
        // The bucket quantity and the balance version do not move, so only the movement
        // head term can catch this one.
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014', 'F06-API-018']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => (string) $created->json('data.items.0.id'), 'reason' => 'Short count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])
            ->assertCreated();

        foreach ([1, -1] as $index => $delta) {
            DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $this->lotId,
                'sku_id' => $this->skuId, 'movement_type' => 'transfer', 'released_delta' => $delta,
                'source_type' => 'test_transfer', 'source_id' => $index + 1,
                'operation_key' => 'test-transfer-'.Str::uuid(), 'occurred_at' => now(), 'reason' => 'Net zero']);
        }

        $this->loginMaker(['PERM-11', 'F06-API-019']);
        $result = $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Approve'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'HTTP_IF_MATCH' => $request->headers->get('ETag')])->assertOk();
        self::assertSame('disputed', $result->json('data.status'));
        self::assertSame(2, DB::table('stock_movements')->count());
    }

    public function test_a_stock_checker_may_recount_but_cannot_approve_that_observation(): void
    {
        $this->loginMaker(['PERM-10', 'F06-API-012', 'F06-API-014']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');
        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();

        // The checker re-observes, which the operation map and the design both allow.
        $checkerId = $this->loginMaker(['PERM-11', 'F06-API-013', 'F06-API-019']);
        $recount = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/recount',
            ['items' => [['line_id' => $lineId, 'recount_qty' => 7, 'balance_version' => 1]], 'reason' => 'Re-observed'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')])->assertOk();

        // That same checker cannot then approve a correction derived from their own count.
        $this->loginMaker(['PERM-10', 'F06-API-011', 'F06-API-018', 'PERM-F06-COUNT-READ']);
        $current = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk();
        $request = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Book the variance'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $current->headers->get('ETag')])
            ->assertCreated();
        $this->signIn($checkerId);
        $this->exchange('POST', self::BASE.'/stock-adjustments/'.$request->json('data.id').'/approve',
            ['reason' => 'Approve my own observation'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $request->headers->get('ETag')])
            ->assertStatus(403);
        self::assertNotNull($recount->json('data.version'));
    }

    #[Group('smoke')]
    public function test_stage3_count_lifecycle_smoke(): void
    {
        // One pass over the whole slice: count, recount, submit, dispute, resolve,
        // adjust, approve, close. Every step through HTTP against real MySQL.
        $this->loginMaker(['PERM-10', 'F06-API-011', 'F06-API-012', 'F06-API-013', 'F06-API-014',
            'F06-API-018', 'F06-API-021', 'PERM-F06-COUNT-READ']);
        $created = $this->exchange('POST', self::BASE.'/stock-counts',
            ['items' => [['lot_id' => $this->lotId, 'bucket' => 'released', 'counted_qty' => 8]]],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $created->assertCreated();
        $countId = (string) $created->json('data.id');
        $lineId = (string) $created->json('data.items.0.id');

        $recount = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/recount',
            ['items' => [['line_id' => $lineId, 'recount_qty' => 9, 'balance_version' => 1]],
                'reason' => 'Second physical count'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')]);
        $recount->assertOk();

        $submitted = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/submit', [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $recount->headers->get('ETag')]);
        $submitted->assertOk();
        self::assertSame('review', $submitted->json('data.status'));

        $raised = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/lines/'.$lineId.'/dispute',
            ['reason' => 'Counter and shelf disagree'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $submitted->headers->get('ETag')]);
        $raised->assertOk();

        $this->loginMaker(['PERM-11', 'F06-API-015', 'F06-API-019', 'F06-API-020', 'F06-API-022']);
        $resolved = $this->exchange('POST', self::BASE.'/stock-count-lines/'.$lineId.'/dispute/resolve',
            ['resolution' => 'accept_variance', 'reason' => 'Recount is the true shelf quantity'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $raised->headers->get('ETag')]);
        $resolved->assertOk();
        self::assertSame(0, DB::table('stock_count_active_disputes')->count());

        $this->loginMaker(['PERM-10', 'F06-API-011', 'F06-API-018', 'PERM-F06-COUNT-READ']);
        $current = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId);
        $current->assertOk();
        $requested = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/adjustments',
            ['count_line_id' => $lineId, 'reason' => 'Book to the counted quantity'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $current->headers->get('ETag')]);
        $requested->assertCreated();
        $adjustmentId = (string) $requested->json('data.id');
        self::assertSame('-1', $requested->json('data.quantity_delta'));

        $this->loginMaker(['PERM-11', 'F06-API-011', 'F06-API-015', 'F06-API-019', 'F06-API-020',
            'PERM-F06-COUNT-READ']);
        $approved = $this->exchange('POST', self::BASE.'/stock-adjustments/'.$adjustmentId.'/approve',
            ['reason' => 'Variance approved'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $requested->headers->get('ETag')]);
        $approved->assertOk();
        self::assertSame('posted', $approved->json('data.status'));

        $detail = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId);
        $detail->assertOk();
        $closed = $this->exchange('POST', self::BASE.'/stock-counts/'.$countId.'/close',
            ['reason' => 'Count complete'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $detail->headers->get('ETag')]);
        $closed->assertOk();
        self::assertSame('closed', $closed->json('data.status'));

        self::assertSame(9, (int) DB::table('stock_balances')->where('lot_id', $this->lotId)->value('released_qty'));
        self::assertSame(1, DB::table('stock_movements')->where('movement_type', 'count_adjustment')->count());
        self::assertSame(2, DB::table('stock_count_dispute_events')->count());
        self::assertSame(1, DB::table('stock_count_line_outcomes')->where('outcome', 'posted')->count());
        self::assertSame(0, (int) DB::table('lots')->where('id', $this->lotId)->value('blocked'));
    }

    public function test_preview_staff_are_provisioned_once_and_carry_the_count_grants(): void
    {
        $identity = app(AdminIdentity::class);
        self::assertSame(['preview.inventory', 'preview.checker'],
            $identity->bootstrapPreviewStaff('preview-password-0001'));
        self::assertSame([], $identity->previewStaffMissing());
        // A rerun never resets an existing account or its password.
        self::assertSame([], $identity->bootstrapPreviewStaff('another-preview-password'));

        $maker = DB::table('admin_users')->where('username', 'preview.inventory')->first();
        $checker = DB::table('admin_users')->where('username', 'preview.checker')->first();
        self::assertNotNull($maker);
        self::assertNotNull($checker);
        self::assertSame(1, DB::table('admin_users')->where('username', 'preview.inventory')->count());

        $codes = static function (string $userId): array {
            $roleId = DB::table('admin_role_assignments')->where('admin_user_id', $userId)->value('role_id');

            return json_decode((string) DB::table('admin_roles')->where('id', $roleId)->value('permission_codes'), true);
        };
        self::assertContains('F06-API-012', $codes((string) $maker->id));
        self::assertContains('F06-API-021', $codes((string) $maker->id));
        self::assertContains('F06-API-015', $codes((string) $checker->id));
        self::assertContains('F06-API-022', $codes((string) $checker->id));
        self::assertNotContains('F06-API-019', $codes((string) $maker->id));
    }

    private function fixture(): void
    {
        $now = now();
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'فئة', 'name_en' => 'Category',
            'active' => 1, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->skuId = (string) DB::table('skus')->insertGetId(['sku_code' => 'SKU-'.Str::upper(Str::random(8)),
            'public_id' => strtoupper(Str::random(26)), 'category_id' => $categoryId, 'name_ar' => 'منتج',
            'name_en' => 'Product', 'pack_variant' => 'box', 'tracking_mode' => 'batch',
            'expiry_required' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->lotId = (string) DB::table('lots')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'sku_id' => $this->skuId, 'internal_code' => 'LOT-'.Str::upper(Str::random(8)), 'blocked' => 0, 'version' => 1]);
        DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'lot_id' => $this->lotId,
            'sku_id' => $this->skuId,
            'released_qty' => 10, 'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => 0, 'version' => 1]);
    }

    private function loginMaker(array $permissions): string
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'count-maker-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Count Maker', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-count-'.Str::lower(Str::random(8)),
            'name' => 'Synthetic Count Maker', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
        $this->secrets[(string) $staffId] = $secret;
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp', 'enrollment_state' => 'active',
            'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => DB::table('admin_users')->where('id', $staffId)->value('username'),
            'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();

        return (string) $staffId;
    }

    /** Sign back in as an account this test already created. */
    private function signIn(string $adminId): void
    {
        $secret = $this->secrets[$adminId] ?? null;
        self::assertNotNull($secret, 'Only an account this test created can be signed in again.');
        $username = (string) DB::table('admin_users')->where('id', $adminId)->value('username');
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login',
            ['username' => $username, 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        // The first sign-in already consumed this 30-second step; reopen it so the
        // second sign-in is a fresh proof rather than a replay.
        DB::table('auth_factors')->where('admin_user_id', $adminId)
            ->update(['last_accepted_step' => intdiv(now()->timestamp, 30) - 1]);
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }
}
