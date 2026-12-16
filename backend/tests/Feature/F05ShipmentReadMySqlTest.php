<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Inventory\StockReservationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

/**
 * F05-API-010 and F05-API-011: the shipment read side, and the one fact it must not split.
 *
 * A shipment names its handover document through a foreign key, and the record that a person chose that paper in a
 * session is a separate row in `procurement_evidence_staging` that the dispatch consumed. Three fields, one event. The
 * detail renders it as one object, and it refuses rather than rendering a shipment whose document its own handover never
 * consumed: a screen that showed the document anyway would be showing a handover nobody can vouch for.
 *
 * The list filters on what a row actually has today, the order it belongs to, the carrier, and the handover date. There
 * is no status filter, because a shipment has no status until attempts and the return receipt exist to move it.
 */
final class F05ShipmentReadMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic shipment read owner phrase 2026';

    /** @var array<string, string> */
    private array $cookies = [];

    private string $customerId = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        $this->customer();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_detail_renders_the_handover_document_as_one_consumed_fact(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $shipment = $this->shipment('aramex', 'AWB-READ-1', Carbon::parse('2026-12-10 09:00:00'));

        $detail = $this->exchange('GET', self::BASE.'/shipments/'.$shipment['id'])->assertOk();

        self::assertSame('aramex', $detail->json('data.carrier_code'));
        self::assertSame('AWB-READ-1', $detail->json('data.carrier_reference'));
        self::assertSame($shipment['order_number'], $detail->json('data.order_number'));
        // The three rows read as one fact: the document, the moment it was staged, and the moment the handover consumed
        // it. A detail that answered `evidence_id` and left the caller to join would be the split this test forbids.
        self::assertSame($shipment['evidence_id'], $detail->json('data.evidence.id'));
        self::assertSame('dispatch_handover', $detail->json('data.evidence.document_type'));
        self::assertSame('handover.png', $detail->json('data.evidence.original_name'));
        self::assertSame('consumed', $detail->json('data.evidence.state'));
        self::assertNotNull($detail->json('data.evidence.staged_at'));
        self::assertNotNull($detail->json('data.evidence.consumed_at'));
        // The dispatcher is a person, so the field carries the account's name. The id it used to carry is not something
        // an operator can act on, and the screen printed it verbatim.
        self::assertSame((string) DB::table('admin_users')->orderBy('id')->value('display_name'),
            $detail->json('data.dispatched_by'), 'The detail must name the dispatcher rather than send the account id.');
        self::assertArrayNotHasKey('evidence_id', $detail->json('data'),
            'The bare id is what the split looked like; the object replaces it.');
    }

    public function test_each_shipment_names_its_own_dispatcher(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $now = now();
        $firstId = (string) DB::table('admin_users')->orderBy('id')->value('id');
        $firstName = (string) DB::table('admin_users')->where('id', $firstId)->value('display_name');
        $secondId = (string) DB::table('admin_users')->insertGetId(['username' => 'second-'.Str::lower(Str::random(8)),
            'display_name' => 'Second Dispatcher', 'password_hash' => null, 'status' => 'active', 'version' => 1,
            'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $mine = $this->shipment('aramex', 'AWB-NAME-1', Carbon::parse('2026-12-10 09:00:00'), dispatchedBy: $firstId);
        $theirs = $this->shipment('bosta', 'AWB-NAME-2', Carbon::parse('2026-12-11 09:00:00'), dispatchedBy: $secondId);

        $mineDetail = $this->exchange('GET', self::BASE.'/shipments/'.$mine['id'])->assertOk();
        $theirsDetail = $this->exchange('GET', self::BASE.'/shipments/'.$theirs['id'])->assertOk();

        // One shipment would pass an assertion that read a single account for every row, which is the shape the panel's
        // fixture and the old projection both had. Two rows with two dispatchers is what makes the join per row.
        self::assertSame($firstName, $mineDetail->json('data.dispatched_by'));
        self::assertSame('Second Dispatcher', $theirsDetail->json('data.dispatched_by'));
        self::assertNotSame($secondId, $theirsDetail->json('data.dispatched_by'),
            'The account id is what the screen used to print, and an id is not a name.');
    }

    public function test_a_shipment_whose_stage_was_never_consumed_is_refused(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        // A shipment pointing at a document that is staged and still waiting: nothing recorded that a handover took it,
        // so the row claims a handover the evidence does not support.
        $shipment = $this->shipment('aramex', 'AWB-STAGED', Carbon::parse('2026-12-10 09:00:00'), 'staged');

        $refused = $this->exchange('GET', self::BASE.'/shipments/'.$shipment['id']);

        $refused->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
        self::assertNull($refused->json('data'), 'A refusal must not carry the evidence it just declined to vouch for.');
    }

    public function test_a_shipment_with_no_stage_behind_its_document_is_refused(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $shipment = $this->shipment('aramex', 'AWB-NOSTAGE', Carbon::parse('2026-12-10 09:00:00'), 'none');

        $refused = $this->exchange('GET', self::BASE.'/shipments/'.$shipment['id']);

        $refused->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
    }

    public function test_a_shipment_whose_stage_is_not_a_handover_is_refused(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        // Consumed, but consumed as something else: a quote's terms attached to a parcel. The type is the claim that
        // this paper records a handover, so a stage of another type cannot carry one.
        $shipment = $this->shipment('aramex', 'AWB-WRONGTYPE', Carbon::parse('2026-12-10 09:00:00'), 'consumed',
            'quote_terms');

        $refused = $this->exchange('GET', self::BASE.'/shipments/'.$shipment['id']);

        $refused->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
    }

    public function test_the_list_filters_on_the_axes_a_row_actually_has(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $early = $this->shipment('aramex', 'AWB-EARLY', Carbon::parse('2026-12-10 09:00:00'));
        $late = $this->shipment('bosta', 'AWB-LATE', Carbon::parse('2026-12-12 09:00:00'));

        $all = $this->exchange('GET', self::BASE.'/shipments')->assertOk();
        self::assertSame(2, $all->json('pagination.total'));

        // Each case asserts the exact rows it kept, so a filter that quietly returned everything fails here rather
        // than reading as a pass: presence alone is what a broken filter looks like when it works.
        $byCarrier = $this->exchange('GET', self::BASE.'/shipments?carrier_code=bosta')->assertOk();
        self::assertSame([$late['id']], array_column($byCarrier->json('data'), 'id'));
        self::assertSame(1, $byCarrier->json('pagination.total'), 'The carrier filter kept a row it should have dropped.');

        $byOrder = $this->exchange('GET', self::BASE.'/shipments?order_id='.$early['order_id'])->assertOk();
        self::assertSame([$early['id']], array_column($byOrder->json('data'), 'id'));
        self::assertSame(1, $byOrder->json('pagination.total'));

        $byReference = $this->exchange('GET', self::BASE.'/shipments?order_number='.$early['order_number'])->assertOk();
        self::assertSame([$early['id']], array_column($byReference->json('data'), 'id'));
        self::assertSame(1, $byReference->json('pagination.total'));

        $byDate = $this->exchange('GET', self::BASE.'/shipments?from=2026-12-11&to=2026-12-13')->assertOk();
        self::assertSame([$late['id']], array_column($byDate->json('data'), 'id'));
        self::assertSame(1, $byDate->json('pagination.total'));

        // Both ends are inclusive, and a bound one day out is the defect this pair exists for: the range is on the
        // handover moment, which is the only date a shipment has.
        $oneDay = $this->exchange('GET', self::BASE.'/shipments?from=2026-12-10&to=2026-12-10')->assertOk();
        self::assertSame([$early['id']], array_column($oneDay->json('data'), 'id'),
            'A single-day range must include the shipment handed over at 09:00 on that day.');
        self::assertSame(1, $oneDay->json('pagination.total'));

        $lastDay = $this->exchange('GET', self::BASE.'/shipments?from=2026-12-12&to=2026-12-12')->assertOk();
        self::assertSame([$late['id']], array_column($lastDay->json('data'), 'id'));
        self::assertSame(1, $lastDay->json('pagination.total'));

        // A filter the row cannot answer is refused rather than silently ignored: a status parameter would read like a
        // capability the read side does not have.
        $this->exchange('GET', self::BASE.'/shipments?status=handed_over')->assertStatus(400);
        self::assertSame(['id', 'order_id', 'order_number', 'carrier_code', 'carrier_reference', 'handover_at',
            'dispatched_at'], array_keys($all->json('data.0')));
    }

    /**
     * A page boundary is where a list quietly repeats one row and skips another, and that is invisible from page 1.
     *
     * `ShipmentReadController::index` pages through `paginate($input['per_page'], ['*'], 'page', $input['page'])`, and
     * every case in this file read the first page of a set smaller than the default page size, so the boundary had
     * never been walked. #259 pinned the tie-break that makes paging deterministic; this walks across a boundary and
     * checks that the pages are disjoint and together cover the set, because a repeated row fails disjointness and a
     * skipped row fails the union, while asserting "two rows on each page" fails neither.
     */
    public function test_the_list_walks_a_page_boundary_without_repeating_or_skipping_a_row(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        // Three rows, two per page: `per_page + 1` is the smallest set that has a second page at all.
        $made = [];
        foreach ([['aramex', 'AWB-PAGE-1', '2026-12-10 09:00:00'],
            ['bosta', 'AWB-PAGE-2', '2026-12-11 09:00:00'],
            ['aramex', 'AWB-PAGE-3', '2026-12-12 09:00:00']] as [$carrier, $reference, $moment]) {
            $made[] = $this->shipment($carrier, $reference, Carbon::parse($moment));
        }

        $query = '?per_page=2&sort_by=id&sort_direction=asc';
        $first = $this->exchange('GET', self::BASE.'/shipments'.$query.'&page=1')->assertOk();
        $second = $this->exchange('GET', self::BASE.'/shipments'.$query.'&page=2')->assertOk();

        $pageOne = array_map('strval', array_column($first->json('data'), 'id'));
        $pageTwo = array_map('strval', array_column($second->json('data'), 'id'));

        self::assertCount(2, $pageOne, 'Page 1 of three rows at two per page carries two rows.');
        self::assertCount(1, $pageTwo, 'Page 2 carries the row page 1 did not.');
        self::assertSame([], array_values(array_intersect($pageOne, $pageTwo)),
            'A page boundary must not repeat a row.');

        $walked = array_merge($pageOne, $pageTwo);
        $whole = array_map('strval', array_column($made, 'id'));
        sort($walked);
        sort($whole);
        self::assertSame($whole, $walked,
            'The two pages together must be the whole set: a boundary that skips a row fails here and not on a count.');

        // The two fields a screen uses to decide whether to offer a next page.
        self::assertSame(1, $first->json('pagination.current_page'));
        self::assertSame(2, $first->json('pagination.per_page'));
        self::assertSame(2, $first->json('pagination.last_page'));
        self::assertSame(3, $first->json('pagination.total'));
        self::assertTrue($first->json('pagination.has_more'),
            'Page 1 of 2 must say there is more, or a screen never offers the next page.');
        self::assertSame(2, $second->json('pagination.current_page'));
        self::assertFalse($second->json('pagination.has_more'),
            'The last page must say there is no more, or a screen pages forever.');
        self::assertSame(3, $second->json('pagination.total'), 'The total is the set, not the page.');
        self::assertSame(2, $second->json('pagination.last_page'));

        // The approved contract asks for an empty list beyond the last page rather than an error or the last page
        // again (`docs/02_API_Design_and_Rules_APPROVED.md:16`: `has_more=page<last_page`, "empty `[]` including
        // beyond last"). Categories are pinned at `page=99` and this endpoint was not, so a screen that paged once
        // too far would have shown the last page's rows as though they were the next ones.
        $beyond = $this->exchange('GET', self::BASE.'/shipments'.$query.'&page=99')->assertOk();
        self::assertSame([], $beyond->json('data'),
            'A page past the last must answer an empty list, not the last page over again.');
        self::assertSame(99, $beyond->json('pagination.current_page'));
        self::assertFalse($beyond->json('pagination.has_more'));
        self::assertSame(3, $beyond->json('pagination.total'));
        self::assertSame(2, $beyond->json('pagination.last_page'));
    }

    /**
     * The page-size ceiling is a refusal, not a silent clamp.
     *
     * `positiveInt($input['per_page'] ?? '20', 100)` refuses above 100, and nothing had ever asked for a size above
     * the default. A clamp would answer 100 and read as correct; a refusal tells the caller its request was not the
     * one it made, which is the behaviour the boundary claims.
     */
    public function test_a_page_size_above_the_ceiling_is_refused_rather_than_clamped(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $this->shipment('aramex', 'AWB-CEILING', Carbon::parse('2026-12-10 09:00:00'));

        $this->exchange('GET', self::BASE.'/shipments?per_page=100')->assertOk();
        $this->exchange('GET', self::BASE.'/shipments?per_page=101')->assertStatus(422);
        $this->exchange('GET', self::BASE.'/shipments?per_page=0')->assertStatus(422);
        $this->exchange('GET', self::BASE.'/shipments?page=0')->assertStatus(422);
    }

    public function test_the_list_sorts_by_the_handover_moment_when_asked(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        // Inserted later-first, so the two orders disagree: by id the later handover comes first, by moment it comes
        // last. A pair whose id order matched its moment order would pass for any comparator at all, which is why the
        // assertion at the end checks that the two answers differ.
        $late = $this->shipment('aramex', 'AWB-SORT-LATE', Carbon::parse('2026-12-12 09:00:00'));
        $early = $this->shipment('bosta', 'AWB-SORT-EARLY', Carbon::parse('2026-12-10 09:00:00'));

        $byId = $this->exchange('GET', self::BASE.'/shipments?sort_by=id&sort_direction=asc')->assertOk();
        $byMoment = $this->exchange('GET', self::BASE.'/shipments?sort_by=handover_at&sort_direction=asc')->assertOk();
        $newestFirst = $this->exchange('GET', self::BASE.'/shipments?sort_by=handover_at&sort_direction=desc')->assertOk();

        self::assertSame([$late['id'], $early['id']], array_column($byId->json('data'), 'id'),
            'sort_by=id is the insertion order and is the control for the two assertions below.');
        self::assertSame([$early['id'], $late['id']], array_column($byMoment->json('data'), 'id'),
            'sort_by=handover_at&sort_direction=asc must put the earlier handover first.');
        self::assertSame([$late['id'], $early['id']], array_column($newestFirst->json('data'), 'id'),
            'sort_by=handover_at&sort_direction=desc must put the later handover first.');
        self::assertNotSame(array_column($byId->json('data'), 'id'), array_column($byMoment->json('data'), 'id'),
            'The seeded rows must order differently by id and by handover moment, or this case proves nothing.');
    }

    public function test_two_shipments_handed_over_at_one_moment_keep_a_stable_order(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $moment = Carbon::parse('2026-12-11 09:00:00');
        $first = $this->shipment('aramex', 'AWB-TIE-1', $moment->copy());
        $second = $this->shipment('bosta', 'AWB-TIE-2', $moment->copy());

        // The moment cannot separate these two rows, so the second key is the only thing that keeps a page boundary
        // from repeating one row and skipping the other. Distinct moments cannot catch its removal.
        $asc = $this->exchange('GET', self::BASE.'/shipments?sort_by=handover_at&sort_direction=asc')->assertOk();
        $desc = $this->exchange('GET', self::BASE.'/shipments?sort_by=handover_at&sort_direction=desc')->assertOk();

        self::assertSame([$first['id'], $second['id']], array_column($asc->json('data'), 'id'),
            'Two rows at one moment must fall back to the id, in the direction asked for.');
        self::assertSame([$second['id'], $first['id']], array_column($desc->json('data'), 'id'));
    }

    public function test_the_list_refuses_a_sort_it_cannot_perform(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $this->shipment('aramex', 'AWB-SORT-REFUSED', Carbon::parse('2026-12-10 09:00:00'));

        // The sort column is an allowlist and not a passthrough: `sort_by=carrier_code` would otherwise order by a
        // column the contract never promised. Both refusals are the arms of the check the controller leans on.
        $this->exchange('GET', self::BASE.'/shipments?sort_by=carrier_code')->assertStatus(422);
        $this->exchange('GET', self::BASE.'/shipments?sort_direction=sideways')->assertStatus(422);
    }

    public function test_the_read_refuses_a_role_without_the_pick_read_code(): void
    {
        // The two operations and none of the permission behind them: the route exists, the code does not.
        $this->login(['F05-API-010', 'F05-API-011']);
        $shipment = $this->shipment('aramex', 'AWB-NOPERM', Carbon::parse('2026-12-10 09:00:00'));

        $this->exchange('GET', self::BASE.'/shipments')->assertStatus(403);
        $this->exchange('GET', self::BASE.'/shipments/'.$shipment['id'])->assertStatus(403);
    }

    public function test_no_write_route_exists_under_the_shipment_prefix(): void
    {
        // The read side is a read by construction, not by the panel's restraint. If a later slice adds a POST here, this
        // fails at the route table rather than waiting for a screen to grow a button.
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/admin/shipments'));
        self::assertCount(2, $routes, 'The shipment prefix holds the two reads this slice ships and nothing else yet.');
        foreach ($routes as $route) {
            self::assertSame([], array_values(array_diff($route->methods(), ['GET', 'HEAD'])),
                'admin/shipments must stay read-only: '.$route->uri().' answers '.implode(',', $route->methods()));
        }
    }

    public function test_the_detail_read_leaves_every_row_it_touches_alone(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-010', 'F05-API-011']);
        $shipment = $this->shipment('aramex', 'AWB-QUIET', Carbon::parse('2026-12-10 09:00:00'));
        // Everything a write could plausibly touch, captured row for row: the shipment, the order it names, the document
        // it points at, the stage that consumed it, and the audit trail. Counting audit events alone let a write to any
        // of the first four through.
        $before = [
            'shipments' => DB::table('shipments')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'orders' => DB::table('orders')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'documents' => DB::table('document_evidence')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'stages' => DB::table('procurement_evidence_staging')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'audit' => DB::table('audit_events')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ];

        $this->exchange('GET', self::BASE.'/shipments')->assertOk();
        $this->exchange('GET', self::BASE.'/shipments/'.$shipment['id'])->assertOk();

        self::assertSame($before['shipments'], DB::table('shipments')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        self::assertSame($before['orders'], DB::table('orders')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        self::assertSame($before['documents'], DB::table('document_evidence')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        self::assertSame($before['stages'], DB::table('procurement_evidence_staging')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        self::assertSame($before['audit'], DB::table('audit_events')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'A read that leaves an audit event is a write with no operation behind it.');
    }

    public function test_the_shipment_read_codes_reach_an_owner_that_predates_them(): void
    {
        $this->owner();
        self::assertSame([], array_values(array_diff(['F05-API-010', 'F05-API-011'], $this->codes())),
            'bootstrap() must grant the read codes, or a fresh install refuses the owner on the surface it ships.');
        $migration = require database_path('migrations/2026_12_15_000037_grant_owner_shipment_read_permissions.php');

        // The state an owner provisioned before this slice is in: the earlier picking codes and neither of these.
        $this->withhold(['F05-API-010', 'F05-API-011']);
        self::assertSame([], array_values(array_intersect(['F05-API-010', 'F05-API-011'], $this->codes())));

        $migration->up();
        self::assertSame([], array_values(array_diff(['F05-API-010', 'F05-API-011'], $this->codes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.shipment_read_grants_seeded')->count());

        $migration->down();
        self::assertSame([], array_values(array_intersect(['F05-API-010', 'F05-API-011'], $this->codes())));
        self::assertSame([], array_values(array_diff(['F05-API-001', 'F05-API-009'], $this->codes())),
            'A rollback of the read grant must not take away what the earlier picking grants added.');
    }

    private function customer(): void
    {
        $uid = 'uid-'.Str::random(12);
        DB::table('customers')->insert(['public_id' => (string) Str::ulid(), 'firebase_project_id' => 'synthetic-project',
            'firebase_uid' => $uid, 'email' => Str::lower(Str::random(10)).'@example.test', 'mobile' => '01022322742',
            'status' => 'active', 'version' => 1, 'auth_version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        $this->customerId = (string) DB::table('customers')->where('firebase_uid', $uid)->value('id');
    }

    /**
     * One order, its handover document, the stage the handover leaves behind, and the shipment that names it.
     *
     * @param  'consumed'|'staged'|'none'  $stageState  none writes the document and no stage at all.
     * @return array{id: string, order_id: string, order_number: string, evidence_id: string}
     */
    private function shipment(string $carrier, string $reference, Carbon $handoverAt, string $stageState = 'consumed',
        string $documentType = 'dispatch_handover', ?string $dispatchedBy = null): array
    {
        [$orderId, $orderNumber] = $this->order();
        $evidenceId = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'procurement/handover/'.Str::uuid(), 'sha256' => hash('sha256', 'handover'),
            'mime_type' => 'image/png', 'byte_size' => 8, 'document_type' => $documentType,
            'original_name' => 'handover.png', 'provided_by_admin_id' => null, 'provided_by_customer_id' => null,
            'source_label' => 'synthetic']);

        if ($stageState !== 'none') {
            $consumed = $stageState === 'consumed';
            DB::table('procurement_evidence_staging')->insert(['created_at' => $handoverAt->copy()->subHour(),
                'evidence_id' => $evidenceId, 'handle_hash' => hash('sha256', 'handle-'.$evidenceId, true),
                'actor_admin_id' => (string) DB::table('admin_users')->value('id'),
                'session_binding' => hash('sha256', 'session-'.$evidenceId, true), 'document_type' => $documentType,
                'expires_at' => $handoverAt->copy()->addHour(), 'state' => $consumed ? 'consumed' : 'staged',
                'consumed_at' => $consumed ? $handoverAt : null]);
        }

        $shipmentId = (string) DB::table('shipments')->insertGetId(['created_at' => $handoverAt,
            'order_id' => $orderId, 'carrier_code' => $carrier, 'carrier_reference' => $reference,
            'handover_at' => $handoverAt, 'evidence_id' => $evidenceId,
            'dispatched_by' => $dispatchedBy ?? (string) DB::table('admin_users')->orderBy('id')->value('id'),
            'operation_key' => 'F05-009:'.$orderId]);

        return ['id' => $shipmentId, 'order_id' => $orderId, 'order_number' => $orderNumber,
            'evidence_id' => $evidenceId];
    }

    /** @return array{0: string, 1: string} the order id and the reference the screen would show */
    private function order(): array
    {
        $now = Carbon::now();
        $categoryName = 'Category-'.Str::upper(Str::random(10));
        DB::table('categories')->insert(['name_ar' => 'تصنيف', 'name_en' => $categoryName,
            'active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $categoryId = (string) DB::table('categories')->where('name_en', $categoryName)->value('id');
        $skuCode = 'SKU-'.Str::upper(Str::random(8));
        DB::table('skus')->insert(['category_id' => $categoryId, 'sku_code' => $skuCode,
            'public_id' => (string) Str::ulid(), 'name_ar' => 'منتج', 'name_en' => 'Product',
            'pack_variant' => 'box', 'tracking_mode' => 'untracked', 'expiry_required' => false,
            'publication_status' => 'published', 'current_price' => '100.00', 'currency' => 'EGP', 'version' => 1,
            'created_at' => $now, 'updated_at' => $now]);
        $sku = (string) DB::table('skus')->where('sku_code', $skuCode)->value('id');
        DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $sku,
            'lot_id' => null, 'released_qty' => 10, 'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => 0,
            'version' => 1]);
        DB::table('carts')->insert(['created_at' => $now, 'updated_at' => $now,
            'customer_id' => $this->customerId, 'state' => 'ordered', 'version' => 1]);
        $cartId = (string) DB::table('carts')->where('customer_id', $this->customerId)->orderByDesc('id')->value('id');
        $orderNumber = 'ORD-'.strtoupper((string) Str::ulid());
        DB::table('orders')->insert(['created_at' => $now, 'updated_at' => $now, 'order_number' => $orderNumber,
            'public_id' => (string) Str::ulid(), 'customer_id' => $this->customerId, 'cart_id' => $cartId,
            'payment_method' => 'online', 'order_state' => 'confirmed', 'payment_state' => 'paid',
            'delivery_state' => 'not_dispatched', 'subtotal' => '200.00', 'discount_total' => '0.00',
            'grand_total' => '200.00', 'currency' => 'EGP', 'price_assent_hash' => hash('sha256', 'synthetic'),
            'price_assented_at' => $now, 'current_revision' => 1, 'version' => 1]);
        $orderId = (string) DB::table('orders')->where('order_number', $orderNumber)->value('id');
        $lineKey = (string) Str::ulid();
        DB::table('order_lines')->insert(['created_at' => $now, 'order_id' => $orderId, 'sku_id' => $sku,
            'line_key' => $lineKey, 'revision' => 1, 'sku_code_snapshot' => 'SKU', 'name_ar_snapshot' => 'منتج',
            'name_en_snapshot' => 'Product', 'pack_snapshot' => 'box', 'quantity' => 1,
            'unit_price' => '100.00', 'discount_amount' => '0.00', 'line_total' => '100.00']);
        $lineId = (string) DB::table('order_lines')->where('line_key', $lineKey)->value('id');
        app(StockReservationService::class)->reserve($orderId, [
            ['order_line_id' => $lineId, 'sku_id' => $sku, 'quantity' => 1],
        ], $now->copy()->addMinutes(15)->toDateTimeString());

        return [$orderId, $orderNumber];
    }

    private function owner(): void
    {
        app(AdminIdentity::class)->bootstrap('ship-'.Str::lower(Str::random(8)), 'Synthetic Shipment Owner',
            self::PASSWORD);
    }

    /** @return list<string> */
    private function codes(): array
    {
        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($codes);

        return array_values($codes);
    }

    /** @param list<string> $withheld */
    private function withhold(array $withheld): void
    {
        DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode(
            array_values(array_diff($this->codes(), $withheld)), JSON_THROW_ON_ERROR), 'updated_at' => now()]);
    }

    /** @param list<string> $permissions */
    private function login(array $permissions): void
    {
        $now = now();
        $username = 'ship-'.Str::lower(Str::random(8));
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => $username,
            'display_name' => 'Synthetic Shipment Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-ship-'.Str::lower(Str::random(6)),
            'name' => 'Synthetic Shipment Staff', 'permission_codes' => json_encode(array_values(array_unique($permissions)),
                JSON_THROW_ON_ERROR), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp',
            'enrollment_state' => 'active', 'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username,
            'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();
    }

    /** @param array<string, string> $extra */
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
