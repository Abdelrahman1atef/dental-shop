<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\MySqlSuiteTestCase;

/**
 * Two dispatches of one order, in flight at the same time.
 *
 * This case exists because a sequential dispatch test passes against an implementation with no lock at all: the second
 * request simply sees the finished order and refuses. Here both processes are inside their transaction, past the session
 * and grant reads, with one holding the order row and the other blocked on it, before either is allowed to commit. What
 * it proves is that the units leave the shelf exactly once.
 *
 * The order is committed rather than wrapped in a transaction, because the workers are separate PHP processes and would
 * not see an uncommitted fixture.
 */
final class F05DispatchConcurrencyMySqlTest extends MySqlSuiteTestCase
{
    private const PASSWORD = 'Synthetic dispatch owner phrase 2026';

    private string $actorId = '';

    private array $cookies = [];

    private string $orderId = '';

    private string $reservationId = '';

    private string $skuId = '';

    private string $balanceId = '';

    private string $pickId = '';

    private string $lineId = '';

    private string $customerId = '';

    private string $cartId = '';

    private string $categoryId = '';

    private string $evidenceId = '';

    private string $sessionHash = '';

    private string $orderLineId = '';

    private string $roleId = '';

    private string $assignmentId = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        // The worker process boots with the same key, and the session digest is keyed by it: a different key here makes
        // every worker answer 401 before it ever reaches the order.
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'cache.default' => 'array']);

        $now = now();
        $this->actorId = (string) DB::table('admin_users')->insertGetId(['username' => 'f05-race-'.Str::lower(Str::random(10)),
            'display_name' => 'F05 dispatch race fixture', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-'.Str::lower(Str::random(10)),
            'name' => 'Dispatch fixture only', 'permission_codes' => json_encode(['PERM-F05-PICK-READ', 'PERM-F05-PICK-WRITE',
                'F05-API-001', 'F05-API-002', 'F05-API-003', 'F05-API-004', 'F05-API-005', 'F05-API-006', 'F05-API-007',
                'F05-API-008', 'F05-API-009'], JSON_THROW_ON_ERROR), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->assignmentId = (string) DB::table('admin_role_assignments')->insertGetId(['admin_user_id' => $this->actorId,
            'role_id' => $this->roleId, 'assigned_by' => $this->actorId, 'assigned_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $handle = app(AdminIdentity::class)->secret();
        $csrf = app(AdminIdentity::class)->secret();
        $this->sessionHash = app(AdminIdentity::class)->digest('session', $handle);
        DB::table('admin_sessions')->insert(['handle_hash' => $this->sessionHash,
            'admin_user_id' => $this->actorId, 'auth_version' => 1, 'stage' => 'active', 'issued_at' => $now,
            'last_activity_at' => $now, 'absolute_expires_at' => $now->copy()->addHours(8), 'mfa_verified_at' => $now,
            'revoked_at' => null, 'csrf_state' => Crypt::encryptString($csrf)]);
        $this->cookies = [AdminIdentity::COOKIE => $handle, AdminIdentity::CSRF => $csrf];
        $this->fixture();
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && $this->actorId !== '') {
            DB::transaction(function (): void {
                DB::table('stock_movements')->where('sku_id', $this->skuId)->delete();
                DB::table('shipments')->where('order_id', $this->orderId)->delete();
                DB::table('pick_exceptions')->where('pick_id', $this->pickId)->delete();
                DB::table('pick_reversals')->whereIn('pick_pack_line_id', DB::table('pick_pack_lines')
                    ->where('pick_id', $this->pickId)->select('id'))->delete();
                DB::table('pick_pack_lines')->where('pick_id', $this->pickId)->delete();
                DB::table('picks')->where('id', $this->pickId)->delete();
                DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->actorId)->delete();
                DB::table('audit_events')->where('actor_admin_id', $this->actorId)->delete();
                DB::table('reservations')->where('order_id', $this->orderId)->delete();
                DB::table('order_lines')->where('order_id', $this->orderId)->delete();
                DB::table('orders')->where('id', $this->orderId)->delete();
                // The stage references the document, and the fixture now stages it: the stage goes first or the
                // foreign key refuses the delete.
                DB::table('procurement_evidence_staging')->where('evidence_id', $this->evidenceId)->delete();
                DB::table('document_evidence')->where('id', $this->evidenceId)->delete();
                DB::table('stock_balances')->where('id', $this->balanceId)->delete();
                DB::table('skus')->where('id', $this->skuId)->delete();
                DB::table('categories')->where('id', $this->categoryId)->delete();
                DB::table('carts')->where('id', $this->cartId)->delete();
                DB::table('customers')->where('id', $this->customerId)->delete();
                DB::table('admin_sessions')->where('admin_user_id', $this->actorId)->delete();
                DB::table('admin_role_assignments')->where('id', $this->assignmentId)->delete();
                DB::table('admin_roles')->where('id', $this->roleId)->delete();
                DB::table('admin_users')->where('id', $this->actorId)->delete();
            });
        }
        parent::tearDown();
    }

    public function test_two_dispatches_of_one_order_take_the_units_off_the_shelf_once(): void
    {
        $tag = '"order-'.$this->orderId.'-v'.DB::table('orders')->where('id', $this->orderId)->value('version').'"';
        // The wire format the controller accepts: an ISO 8601 instant, not the database's own shape.
        $body = ['carrier_code' => 'aramex', 'carrier_reference' => 'AWB-RACE',
            'handover_at' => now()->subMinute()->toIso8601String(), 'evidence_id' => $this->evidenceId];
        $results = $this->race([
            $this->worker('/api/v1/admin/orders/'.$this->orderId.'/dispatch', $body, $tag),
            $this->worker('/api/v1/admin/orders/'.$this->orderId.'/dispatch', $body, $tag),
        ]);

        $statuses = collect($results)->pluck('status')->sort()->values()->all();
        // One handover and one refusal. The loser carries the tag it read before the winner committed, so the honest
        // refusal is the precondition (412), not the state conflict: by the time it looks, the order is handed over and
        // its version has moved. The state conflict is asserted below, from a caller who read the order afterwards.
        self::assertSame([200, 412], $statuses, json_encode($results, JSON_THROW_ON_ERROR));
        self::assertSame(1, DB::table('shipments')->where('order_id', $this->orderId)->count(),
            'Two shipments for one order is a handover recorded twice.');
        self::assertSame('consumed', DB::table('reservations')->where('id', $this->reservationId)->value('status'));
        self::assertSame(7, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('released_qty'),
            'The counter must drop exactly once: ten released, three handed over.');
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('reserved_qty'));
        self::assertSame(1, DB::table('stock_movements')->where('sku_id', $this->skuId)
            ->where('movement_type', 'dispatch_handover')->count());

        // A caller who reads the order after the handover and tries again gets the state conflict, which is the other
        // half of the same guarantee and the code the contract names for it.
        $fresh = '"order-'.$this->orderId.'-v'.DB::table('orders')->where('id', $this->orderId)->value('version').'"';
        $again = $this->race([$this->worker('/api/v1/admin/orders/'.$this->orderId.'/dispatch', $body, $fresh)]);
        self::assertSame(409, $again[0]['status']);
        self::assertSame('INVALID_STATE_TRANSITION', $again[0]['body']['code'] ?? null);
        self::assertSame(1, DB::table('shipments')->where('order_id', $this->orderId)->count());
    }

    /** @return array{method: string, path: string, body: array, headers: array, cookies: array, csrf: string, barrier_point: string} */
    private function worker(string $path, array $body, string $tag): array
    {
        return ['method' => 'POST', 'path' => $path, 'body' => $body,
            'headers' => ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $tag],
            'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF], 'barrier_point' => 'order'];
    }

    /** @return list<array<string, mixed>> */
    private function race(array $requests): array
    {
        if (! function_exists('proc_open')) {
            $this->fail('Independent PHP processes are required for the dispatch race evidence.');
        }
        $input = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f05-dispatch-input-'.bin2hex(random_bytes(8)).'.json';
        $barrierPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f05-dispatch-barrier-'.bin2hex(random_bytes(8));
        mkdir($barrierPath);
        file_put_contents($input, json_encode(['workers' => array_combine(range(1, count($requests)), $requests)], JSON_THROW_ON_ERROR));
        $processes = [];
        $pipes = [];
        foreach (array_keys($requests) as $index => $_) {
            $id = $index + 1;
            $process = proc_open([PHP_BINARY, __DIR__.'/../Support/dispatch_worker.php', $input, $barrierPath, (string) $id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $workerPipes, dirname(__DIR__, 2));
            $this->assertIsResource($process);
            fclose($workerPipes[0]);
            $processes[$id] = $process;
            $pipes[$id] = $workerPipes;
        }
        try {
            $this->waitForMarkers($barrierPath, count($requests));
        } catch (\Throwable $exception) {
            // A barrier that never fires usually means a worker was refused before it touched the order, so the failure
            // carries what the workers answered instead of only the timeout.
            file_put_contents($barrierPath.DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $answers = $this->collect($processes, $pipes, $input, $barrierPath);
            $this->fail($exception->getMessage().' Worker answers: '.json_encode($answers, JSON_THROW_ON_ERROR));
        }
        // Both workers are inside their transaction and waiting on the order row before either is released.
        file_put_contents($barrierPath.DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);

        return $this->collect($processes, $pipes, $input, $barrierPath);
    }

    private function waitForMarkers(string $directory, int $count): void
    {
        $deadline = microtime(true) + 30;
        do {
            $matches = glob($directory.DIRECTORY_SEPARATOR.'*.order') ?: [];
            if (count($matches) >= $count) {
                return;
            }
            usleep(1000);
        } while (microtime(true) < $deadline);
        $this->fail('A dispatch worker did not reach the order lock barrier.');
    }

    /** @return list<array<string, mixed>> */
    private function collect(array $processes, array $pipes, string $input, string $barrierPath): array
    {
        $results = [];
        try {
            foreach ($processes as $id => $process) {
                $stdout = stream_get_contents($pipes[$id][1]);
                $stderr = stream_get_contents($pipes[$id][2]);
                fclose($pipes[$id][1]);
                fclose($pipes[$id][2]);
                $exit = proc_close($process);
                $this->assertSame(0, $exit, 'Dispatch worker '.$id.' failed: '.$stderr.' '.$stdout);
                $results[] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
            }
        } finally {
            @unlink($input);
            foreach (glob($barrierPath.DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                @unlink($path);
            }
            @rmdir($barrierPath);
        }

        return $results;
    }

    private function fixture(): void
    {
        $now = now();
        $categoryName = 'Category-'.Str::upper(Str::random(10));
        DB::table('categories')->insert(['name_ar' => 'تصنيف', 'name_en' => $categoryName, 'active' => true,
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->categoryId = (string) DB::table('categories')->where('name_en', $categoryName)->value('id');
        $skuCode = 'SKU-'.Str::upper(Str::random(8));
        DB::table('skus')->insert(['category_id' => $this->categoryId, 'sku_code' => $skuCode, 'public_id' => (string) Str::ulid(),
            'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box', 'tracking_mode' => 'untracked',
            'expiry_required' => false, 'publication_status' => 'published', 'current_price' => '100.00',
            'currency' => 'EGP', 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->skuId = (string) DB::table('skus')->where('sku_code', $skuCode)->value('id');
        DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $this->skuId,
            'lot_id' => null, 'released_qty' => 10, 'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => 3,
            'version' => 1]);
        $this->balanceId = (string) DB::table('stock_balances')->where('sku_id', $this->skuId)->value('id');
        $uid = 'uid-'.Str::random(12);
        DB::table('customers')->insert(['public_id' => (string) Str::ulid(), 'firebase_project_id' => 'synthetic-project',
            'firebase_uid' => $uid, 'email' => Str::lower(Str::random(10)).'@example.test', 'mobile' => '01022322742',
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->customerId = (string) DB::table('customers')->where('firebase_uid', $uid)->value('id');
        DB::table('carts')->insert(['created_at' => $now, 'updated_at' => $now, 'customer_id' => $this->customerId,
            'state' => 'ordered', 'version' => 1]);
        $this->cartId = (string) DB::table('carts')->where('customer_id', $this->customerId)->orderByDesc('id')->value('id');
        $orderNumber = 'ORD-'.strtoupper((string) Str::ulid());
        DB::table('orders')->insert(['created_at' => $now, 'updated_at' => $now, 'order_number' => $orderNumber,
            'public_id' => (string) Str::ulid(), 'customer_id' => $this->customerId, 'cart_id' => $this->cartId,
            'payment_method' => 'online', 'order_state' => 'packed', 'payment_state' => 'paid',
            'delivery_state' => 'not_dispatched', 'subtotal' => '300.00', 'discount_total' => '0.00',
            'grand_total' => '300.00', 'currency' => 'EGP', 'price_assent_hash' => hash('sha256', 'synthetic'),
            'price_assented_at' => $now, 'current_revision' => 1, 'version' => 2]);
        $this->orderId = (string) DB::table('orders')->where('order_number', $orderNumber)->value('id');
        $lineKey = (string) Str::ulid();
        DB::table('order_lines')->insert(['created_at' => $now, 'order_id' => $this->orderId, 'sku_id' => $this->skuId,
            'line_key' => $lineKey, 'revision' => 1, 'sku_code_snapshot' => 'SKU', 'name_ar_snapshot' => 'منتج',
            'name_en_snapshot' => 'Product', 'pack_snapshot' => 'box', 'quantity' => 3, 'unit_price' => '100.00',
            'discount_amount' => '0.00', 'line_total' => '300.00']);
        $this->orderLineId = (string) DB::table('order_lines')->where('line_key', $lineKey)->value('id');
        DB::table('reservations')->insert(['created_at' => $now, 'updated_at' => $now, 'order_id' => $this->orderId,
            'order_line_id' => $this->orderLineId, 'sku_id' => $this->skuId, 'lot_id' => null, 'quantity' => 3,
            'status' => 'held', 'expires_at' => $now->copy()->addMinutes(15), 'operation_key' => 'fixture:'.Str::uuid()]);
        $this->reservationId = (string) DB::table('reservations')->where('order_id', $this->orderId)->value('id');
        DB::table('picks')->insert(['created_at' => $now, 'updated_at' => $now, 'order_id' => $this->orderId,
            'status' => 'validated', 'revision' => 1, 'version' => 3, 'packed_at' => $now, 'validated_at' => $now]);
        $this->pickId = (string) DB::table('picks')->where('order_id', $this->orderId)->value('id');
        DB::table('pick_pack_lines')->insert(['created_at' => $now, 'updated_at' => $now, 'pick_id' => $this->pickId,
            'reservation_id' => $this->reservationId, 'lot_id' => null, 'quantity' => 3, 'status' => 'allocated']);
        $this->lineId = (string) DB::table('pick_pack_lines')->where('pick_id', $this->pickId)->value('id');
        DB::table('document_evidence')->insert(['created_at' => $now, 'storage_key' => 'procurement/handover/'.Str::uuid(),
            'sha256' => hash('sha256', 'handover'), 'mime_type' => 'image/png', 'byte_size' => 8,
            'document_type' => 'dispatch_handover', 'original_name' => 'handover.png',
            'provided_by_admin_id' => $this->actorId, 'provided_by_customer_id' => null, 'source_label' => 'synthetic']);
        $this->evidenceId = (string) DB::table('document_evidence')->where('provided_by_admin_id', $this->actorId)
            ->orderByDesc('id')->value('id');
        // The handover document is staged in this session: F05-API-009 now requires the stage and consumes it, so a
        // document row on its own is what a finished handover leaves behind, not something to dispatch with.
        DB::table('procurement_evidence_staging')->insert(['created_at' => $now, 'evidence_id' => $this->evidenceId,
            'handle_hash' => hash('sha256', 'handle-'.$this->evidenceId, true), 'actor_admin_id' => $this->actorId,
            'session_binding' => $this->sessionHash, 'document_type' => 'dispatch_handover',
            'expires_at' => $now->copy()->addHour(), 'state' => 'staged', 'consumed_at' => null]);
    }
}
