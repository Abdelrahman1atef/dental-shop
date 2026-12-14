<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

/**
 * F08-API-004, 005 and 006: cash on delivery, recorded once per handover.
 *
 * The write is the interesting one: a collection is a person's statement about money that changed hands, so the test
 * supplies the inputs that must be refused - a second collection for the same shipment, and a receipt that belongs to
 * another admin - and asserts that a refusal leaves nothing behind.
 */
final class F08CodCollectionMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic COD owner phrase 2026';

    private array $cookies = [];

    private string $orderId = '';

    private string $shipmentId = '';

    private string $evidenceId = '';

    private string $adminId = '';

    private string $roleId = '';

    private bool $createdRole = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'cache.default' => 'array']);
        // One transaction for the whole case, rolled back at the end: a fixture that leaves rows behind breaks the next
        // test's bootstrap, and a shared database makes that a failure somewhere else entirely.
        DB::beginTransaction();
        $this->fixture();
    }

    protected function tearDown(): void
    {
        if ($this->adminId !== '') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_a_collection_is_recorded_once_and_read_back(): void
    {
        $body = ['shipment_id' => $this->shipmentId, 'gross_collected' => '250.00',
            'collected_at' => now()->subHour()->toIso8601String(), 'evidence_id' => $this->evidenceId];
        $key = (string) Str::uuid();

        $created = $this->exchange('POST', self::BASE.'/cod-collections', $body, ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $created->assertCreated();
        self::assertSame('250.00', $created->json('data.gross_collected'));
        self::assertSame('collected', $created->json('data.status'));
        self::assertSame(1, DB::table('cod_collections')->where('shipment_id', $this->shipmentId)->count());
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'cod.collection_recorded')->count());

        // The same key replays the same answer instead of recording a second collection.
        $replay = $this->exchange('POST', self::BASE.'/cod-collections', $body, ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $replay->assertCreated();
        self::assertSame($created->json('data.id'), $replay->json('data.id'));
        self::assertSame(1, DB::table('cod_collections')->where('shipment_id', $this->shipmentId)->count());

        $list = $this->exchange('GET', self::BASE.'/cod-collections?shipment_id='.$this->shipmentId);
        $list->assertOk();
        self::assertCount(1, $list->json('data'));

        $detail = $this->exchange('GET', self::BASE.'/cod-collections/'.$created->json('data.id'));
        $detail->assertOk();
        self::assertSame('250.00', $detail->json('data.gross_collected'));
    }

    public function test_a_second_collection_for_one_shipment_is_refused(): void
    {
        $body = ['shipment_id' => $this->shipmentId, 'gross_collected' => '250.00',
            'collected_at' => now()->subHour()->toIso8601String(), 'evidence_id' => $this->evidenceId];
        $this->exchange('POST', self::BASE.'/cod-collections', $body, ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertCreated();

        // A different key and a different amount is a correction attempt, not a retry: one handover collects once.
        $this->exchange('POST', self::BASE.'/cod-collections', ['gross_collected' => '300.00'] + $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(409);
        self::assertSame(1, DB::table('cod_collections')->where('shipment_id', $this->shipmentId)->count());
        self::assertSame('250.00', DB::table('cod_collections')->where('shipment_id', $this->shipmentId)
            ->value('gross_collected'));
    }

    public function test_a_receipt_staged_by_another_admin_is_refused(): void
    {
        $other = (string) DB::table('admin_users')->insertGetId(['username' => 'other-'.Str::lower(Str::random(8)),
            'display_name' => 'Another Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        $foreign = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'procurement/cod/'.Str::uuid(), 'sha256' => hash('sha256', 'receipt'),
            'mime_type' => 'image/png', 'byte_size' => 8, 'document_type' => 'cod_collection_receipt',
            'original_name' => 'receipt.png', 'provided_by_admin_id' => $other, 'provided_by_customer_id' => null,
            'source_label' => 'synthetic']);

        $this->exchange('POST', self::BASE.'/cod-collections', ['shipment_id' => $this->shipmentId,
            'gross_collected' => '250.00', 'collected_at' => now()->subHour()->toIso8601String(), 'evidence_id' => $foreign],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(0, DB::table('cod_collections')->count());
        DB::table('document_evidence')->where('id', $foreign)->delete();
        DB::table('admin_users')->where('id', $other)->delete();
    }

    /**
     * Sign in the way the panel does: the CSRF cookie, the password, then the MFA step.
     *
     * A hand-written session row looks simpler and is not: the identity layer binds the handle to the CSRF state and the
     * MFA proof, so a row that only looks like a session answers 401 to every request.
     */
    public function test_a_collection_is_refused_for_an_order_that_is_not_cash_on_delivery(): void
    {
        // The same shipment, on an order paid by card. Two payments for one order is what this refuses: the ledger must
        // not hold cash for an order the provider already settled.
        DB::table('orders')->where('id', $this->orderId)->update(['payment_method' => 'online', 'payment_state' => 'paid']);

        $this->exchange('POST', self::BASE.'/cod-collections', ['shipment_id' => $this->shipmentId,
            'gross_collected' => '250.00', 'collected_at' => now()->subHour()->toIso8601String(),
            'evidence_id' => $this->evidenceId], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(409);
        self::assertSame(0, DB::table('cod_collections')->count());
    }

    public function test_the_list_filters_by_shipment_status_sort_and_page(): void
    {
        $this->exchange('POST', self::BASE.'/cod-collections', ['shipment_id' => $this->shipmentId,
            'gross_collected' => '250.00', 'collected_at' => now()->subHour()->toIso8601String(),
            'evidence_id' => $this->evidenceId], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();

        $byShipment = $this->exchange('GET', self::BASE.'/cod-collections?shipment_id='.$this->shipmentId);
        $byShipment->assertOk();
        self::assertCount(1, $byShipment->json('data'));

        // A filter that ignored the value would still return the row, so the empty answer is the assertion that counts.
        $byOtherShipment = $this->exchange('GET', self::BASE.'/cod-collections?shipment_id='.((int) $this->shipmentId + 1));
        $byOtherShipment->assertOk();
        self::assertCount(0, $byOtherShipment->json('data'));

        self::assertCount(1, $this->exchange('GET', self::BASE.'/cod-collections?status=collected')->json('data'));
        self::assertCount(0, $this->exchange('GET', self::BASE.'/cod-collections?status=disputed')->json('data'));

        $sorted = $this->exchange('GET', self::BASE.'/cod-collections?sort_by=collected_at&sort_direction=desc');
        $sorted->assertOk();
        self::assertCount(1, $sorted->json('data'));
        // An axis the row does not name is refused rather than ignored.
        $this->exchange('GET', self::BASE.'/cod-collections?sort_by=carrier_code')->assertStatus(422);

        $paged = $this->exchange('GET', self::BASE.'/cod-collections?per_page=1&page=2');
        $paged->assertOk();
        self::assertCount(0, $paged->json('data'), 'Page two of one row is empty, which is what pagination means.');
    }

    private function login(): void
    {
        $now = now();
        $username = 'cod-'.Str::lower(Str::random(8));
        app(AdminIdentity::class)->bootstrap($username, 'Synthetic COD Owner', self::PASSWORD);
        $this->adminId = (string) DB::table('admin_users')->where('username', $username)->value('id');
        DB::table('admin_users')->where('id', $this->adminId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        // The owner role exists from bootstrap(); give it exactly the codes this surface needs so the test fails for a
        // product reason rather than a missing grant.
        DB::table('admin_roles')->where('code', 'owner')->update([
            'permission_codes' => json_encode(AdminIdentity::COD, JSON_THROW_ON_ERROR), 'updated_at' => $now]);
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $this->adminId, 'factor_type' => 'totp',
            'enrollment_state' => 'active', 'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username, 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        // Cookies are carried by hand between calls: the CSRF cookie the transport route sets is what the next request
        // has to echo, and nothing else in a test run does that for us.
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }

    private function fixture(): void
    {
        $now = now();
        DB::table('customers')->insert(['public_id' => (string) Str::ulid(), 'firebase_project_id' => 'synthetic-project',
            'firebase_uid' => 'uid-'.Str::random(12), 'email' => Str::lower(Str::random(10)).'@example.test',
            'mobile' => '01022322742', 'status' => 'active', 'version' => 1, 'auth_version' => 1,
            'created_at' => $now, 'updated_at' => $now]);
        $customerId = (string) DB::table('customers')->orderByDesc('id')->value('id');
        DB::table('carts')->insert(['created_at' => $now, 'updated_at' => $now, 'customer_id' => $customerId,
            'state' => 'ordered', 'version' => 1]);
        $cartId = (string) DB::table('carts')->orderByDesc('id')->value('id');
        $number = 'ORD-'.strtoupper((string) Str::ulid());
        DB::table('orders')->insert(['created_at' => $now, 'updated_at' => $now, 'order_number' => $number,
            'public_id' => (string) Str::ulid(), 'customer_id' => $customerId, 'cart_id' => $cartId,
            'payment_method' => 'cod', 'order_state' => 'handed_to_carrier', 'payment_state' => 'unpaid',
            'delivery_state' => 'handed_over', 'subtotal' => '250.00', 'discount_total' => '0.00',
            'grand_total' => '250.00', 'currency' => 'EGP', 'price_assent_hash' => hash('sha256', 'synthetic'),
            'price_assented_at' => $now, 'current_revision' => 1, 'version' => 3]);
        $this->orderId = (string) DB::table('orders')->where('order_number', $number)->value('id');
        $this->login();
        DB::table('document_evidence')->insert(['created_at' => $now, 'storage_key' => 'procurement/cod/'.Str::uuid(),
            'sha256' => hash('sha256', 'receipt'), 'mime_type' => 'image/png', 'byte_size' => 8,
            'document_type' => 'cod_collection_receipt', 'original_name' => 'receipt.png',
            'provided_by_admin_id' => $this->adminId, 'provided_by_customer_id' => null, 'source_label' => 'synthetic']);
        $this->evidenceId = (string) DB::table('document_evidence')->where('provided_by_admin_id', $this->adminId)
            ->orderByDesc('id')->value('id');
        DB::table('shipments')->insert(['created_at' => $now, 'order_id' => $this->orderId, 'carrier_code' => 'aramex',
            'carrier_reference' => 'AWB-COD-1', 'handover_at' => $now->copy()->subDay(),
            'evidence_id' => $this->evidenceId, 'dispatched_by' => $this->adminId,
            'operation_key' => 'fixture:'.Str::uuid()]);
        $this->shipmentId = (string) DB::table('shipments')->where('order_id', $this->orderId)->value('id');
    }
}
