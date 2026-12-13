<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * F08-API-004, 005 and 006: cash on delivery, recorded once per handover.
 *
 * The write is the interesting one: a collection is a person's statement about money that changed hands, so the test
 * supplies the inputs that must be refused - a second collection for the same shipment, and a receipt that belongs to
 * another admin - and asserts that a refusal leaves nothing behind.
 */
final class F08CodCollectionMySqlTest extends TestCase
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
        $this->fixture();
    }

    protected function tearDown(): void
    {
        if ($this->adminId === '') {
            // setUp skipped before it wrote anything (no MySQL profile), and tearDown still runs.
            parent::tearDown();

            return;
        }
        DB::transaction(function (): void {
            DB::table('cod_collections')->where('shipment_id', $this->shipmentId)->delete();
            DB::table('shipments')->where('id', $this->shipmentId)->delete();
            DB::table('audit_events')->where('actor_admin_id', $this->adminId)->delete();
            DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->adminId)->delete();
            DB::table('document_evidence')->where('id', $this->evidenceId)->delete();
            DB::table('orders')->where('id', $this->orderId)->delete();
            DB::table('carts')->where('id', DB::table('orders')->where('id', $this->orderId)->value('cart_id'))->delete();
            DB::table('customers')->where('id', DB::table('orders')->where('id', $this->orderId)->value('customer_id'))->delete();
            DB::table('admin_sessions')->where('admin_user_id', $this->adminId)->delete();
            DB::table('admin_role_assignments')->where('admin_user_id', $this->adminId)->delete();
            if ($this->createdRole) {
                // Only the role this fixture created: an owner role from the schema's own seeding belongs to the next
                // test as much as to this one.
                DB::table('admin_roles')->where('id', $this->roleId)->delete();
            }
            DB::table('admin_owner_bootstrap')->where('marker', 1)->delete();
            DB::table('admin_users')->where('id', $this->adminId)->delete();
        });
        parent::tearDown();
    }

    public function test_a_collection_is_recorded_once_and_read_back(): void
    {
        $this->login();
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
        $this->login();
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
        $this->login();
        $other = (string) DB::table('admin_users')->insertGetId(['username' => 'other-'.Str::lower(Str::random(8)),
            'display_name' => 'Another Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        $foreign = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'procurement/cod/'.Str::uuid(), 'sha256' => hash('sha256', 'receipt'),
            'mime_type' => 'image/png', 'byte_size' => 8, 'document_type' => 'catalog_product_evidence',
            'original_name' => 'receipt.png', 'provided_by_admin_id' => $other, 'provided_by_customer_id' => null,
            'source_label' => 'synthetic']);

        $this->exchange('POST', self::BASE.'/cod-collections', ['shipment_id' => $this->shipmentId,
            'gross_collected' => '250.00', 'collected_at' => now()->subHour()->toIso8601String(), 'evidence_id' => $foreign],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(0, DB::table('cod_collections')->count());
        DB::table('document_evidence')->where('id', $foreign)->delete();
        DB::table('admin_users')->where('id', $other)->delete();
    }

    private function login(): void
    {
        $now = now();
        $this->adminId = (string) DB::table('admin_users')->insertGetId(['username' => 'cod-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic COD Owner', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        // The owner role may already exist from the schema's own seeding; take it and give it the codes this fixture
        // needs, rather than colliding with the unique code.
        $existing = DB::table('admin_roles')->where('code', 'owner')->value('id');
        if ($existing !== null) {
            $this->roleId = (string) $existing;
            DB::table('admin_roles')->where('id', $this->roleId)->update([
                'permission_codes' => json_encode(AdminIdentity::COD, JSON_THROW_ON_ERROR), 'updated_at' => $now]);
        } else {
            $this->createdRole = true;
            $this->roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'owner', 'name' => 'Owner',
                'permission_codes' => json_encode(AdminIdentity::COD, JSON_THROW_ON_ERROR), 'version' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
        $role = $this->roleId;
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $this->adminId, 'role_id' => $role,
            'assigned_by' => $this->adminId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_owner_bootstrap')->where('marker', 1)->delete();
        DB::table('admin_owner_bootstrap')->insert(['marker' => 1, 'owner_id' => $this->adminId, 'created_at' => $now]);
        $handle = app(AdminIdentity::class)->secret();
        $csrf = app(AdminIdentity::class)->secret();
        DB::table('admin_sessions')->insert(['handle_hash' => app(AdminIdentity::class)->digest('session', $handle),
            'admin_user_id' => $this->adminId, 'auth_version' => 1, 'stage' => 'active', 'issued_at' => $now,
            'last_activity_at' => $now, 'absolute_expires_at' => $now->copy()->addHours(8), 'mfa_verified_at' => $now,
            'revoked_at' => null, 'csrf_state' => Crypt::encryptString($csrf)]);
        $this->cookies = [AdminIdentity::COOKIE => $handle, AdminIdentity::CSRF => $csrf];
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = ['HTTP_ORIGIN' => 'http://127.0.0.1:5174', 'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF],
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'] + $extra;

        return $this->withCookies($this->cookies)->json($method, $path, $body, $server);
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
            'document_type' => 'catalog_product_evidence', 'original_name' => 'receipt.png',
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
