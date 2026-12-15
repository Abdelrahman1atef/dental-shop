<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Purchasing\ProcurementEvidenceController;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

/**
 * F11-API-005 to 008: what delivery cost and what running the shop costs.
 *
 * The refusals carry the weight: a known amount without a receipt, an expense with a receipt that belongs to another
 * admin, and a retry that would double a month's costs. The null amount is asserted as a null, because "we do not know"
 * is the fact the reports have to be able to read.
 */
final class F11CostExpenseMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic costs owner phrase 2026';

    private array $cookies = [];

    private string $orderId = '';

    private string $shipmentId = '';

    private string $evidenceId = '';

    private string $adminId = '';

    /** @var array<string, string> */
    private array $staffSecrets = [];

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

    public function test_a_shipment_cost_is_recorded_with_or_without_a_known_amount(): void
    {
        $known = $this->exchange('POST', self::BASE.'/shipment-costs', ['shipment_id' => $this->shipmentId,
            'cost_type' => 'courier_fee', 'amount' => '45.00', 'evidence_id' => $this->evidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $known->assertCreated();
        self::assertSame('45.00', $known->json('data.amount'));

        // Unknown is a fact, not a zero: the amount is null and no receipt is required, because there is nothing to
        // prove yet.
        $unknown = $this->exchange('POST', self::BASE.'/shipment-costs', ['shipment_id' => $this->shipmentId,
            'cost_type' => 'packaging', 'amount' => null], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $unknown->assertCreated();
        self::assertNull($unknown->json('data.amount'));
        self::assertNull($unknown->json('data.evidence_id'));

        $list = $this->exchange('GET', self::BASE.'/shipment-costs?shipment_id='.$this->shipmentId);
        $list->assertOk();
        self::assertCount(2, $list->json('data'));
        self::assertCount(1, $this->exchange('GET', self::BASE.'/shipment-costs?cost_type=courier_fee')->json('data'));
        self::assertCount(0, $this->exchange('GET', self::BASE.'/shipment-costs?cost_type=storage')->json('data'));
    }

    public function test_a_known_cost_without_a_receipt_is_refused(): void
    {
        // A figure with no receipt is a claim, and the CHECK in the table refuses it as well as this body check.
        $this->exchange('POST', self::BASE.'/shipment-costs', ['shipment_id' => $this->shipmentId,
            'cost_type' => 'courier_fee', 'amount' => '45.00'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(422);
        self::assertSame(0, DB::table('shipment_costs')->count());
    }

    public function test_the_same_cost_type_cannot_be_recorded_twice_for_one_shipment(): void
    {
        $body = ['shipment_id' => $this->shipmentId, 'cost_type' => 'courier_fee', 'amount' => '45.00',
            'evidence_id' => $this->evidenceId];
        $this->exchange('POST', self::BASE.'/shipment-costs', $body, ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertCreated();

        // A fresh key and a different figure is a correction attempt, not a retry: the unique index on
        // (shipment_id, cost_type) refuses it, so a month's costs cannot be doubled by a client that retries with new
        // keys.
        $this->exchange('POST', self::BASE.'/shipment-costs', ['amount' => '90.00'] + $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(409);
        self::assertSame(1, DB::table('shipment_costs')->count());
        self::assertSame('45.00', DB::table('shipment_costs')->value('amount'));
    }

    public function test_an_expense_is_recorded_classified_and_read_back_by_date_and_classification(): void
    {
        $body = ['expense_type' => 'rent', 'classification' => 'fixed', 'amount' => '3000.00',
            'incurred_on' => now()->toDateString(), 'evidence_id' => $this->evidenceId];
        $created = $this->exchange('POST', self::BASE.'/operating-expenses', $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $created->assertCreated();
        self::assertSame('fixed', $created->json('data.classification'));

        $window = $this->exchange('GET', self::BASE.'/operating-expenses?from='.now()->subDay()->toDateString()
            .'&to='.now()->toDateString());
        $window->assertOk();
        self::assertCount(1, $window->json('data'));

        // Outside the window the same row must not appear, which is what proves the dates are applied.
        $outside = $this->exchange('GET', self::BASE.'/operating-expenses?from='.now()->addDay()->toDateString()
            .'&to='.now()->addDays(2)->toDateString());
        $outside->assertOk();
        self::assertCount(0, $outside->json('data'));

        self::assertCount(1, $this->exchange('GET', self::BASE.'/operating-expenses?classification=fixed')->json('data'));
        self::assertCount(0, $this->exchange('GET', self::BASE.'/operating-expenses?classification=variable')->json('data'));
        $this->exchange('GET', self::BASE.'/operating-expenses?classification=unknown')->assertStatus(422);
    }

    public function test_an_expense_needs_its_own_receipt(): void
    {
        [$other, $foreign] = $this->foreignReceipt();

        $this->exchange('POST', self::BASE.'/operating-expenses', ['expense_type' => 'rent', 'classification' => 'fixed',
            'amount' => '3000.00', 'incurred_on' => now()->toDateString(), 'evidence_id' => $foreign],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(0, DB::table('operating_expenses')->count());
        $this->dropForeignReceipt($other, $foreign);
    }

    public function test_a_null_amount_cost_still_has_to_name_its_own_receipt(): void
    {
        [$other, $foreign] = $this->foreignReceipt();

        // No amount, so nothing has to be proved - but a document is still named, and naming another admin's document is
        // not something an unknown amount makes acceptable. The body check answers before the foreign key does.
        $this->exchange('POST', self::BASE.'/shipment-costs', ['shipment_id' => $this->shipmentId,
            'cost_type' => 'courier_fee', 'amount' => null, 'evidence_id' => $foreign],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        // An id that does not exist is the caller's mistake too: 422, not a server error from the foreign key.
        $this->exchange('POST', self::BASE.'/shipment-costs', ['shipment_id' => $this->shipmentId,
            'cost_type' => 'courier_fee', 'amount' => null, 'evidence_id' => '999999999'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(0, DB::table('shipment_costs')->count());
        $this->dropForeignReceipt($other, $foreign);
    }

    public function test_an_expense_without_a_receipt_is_a_bad_request_not_a_missing_one(): void
    {
        // The receipt is required, so its absence is a body the caller has to fix. Answering 404 would send them looking
        // for a document they never named.
        $this->exchange('POST', self::BASE.'/operating-expenses', ['expense_type' => 'rent', 'classification' => 'fixed',
            'amount' => '3000.00', 'incurred_on' => now()->toDateString()],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        $this->exchange('POST', self::BASE.'/operating-expenses', ['expense_type' => 'rent', 'classification' => 'fixed',
            'amount' => '3000.00', 'incurred_on' => now()->toDateString(), 'evidence_id' => 'not-an-id'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(0, DB::table('operating_expenses')->count());
    }

    public function test_an_expense_dated_in_the_future_is_refused(): void
    {
        // Tomorrow is the boundary, and it is the date that used to pass: a cost the shop has not incurred yet is a
        // budget, and a budget in this record would be counted as money already spent.
        $this->exchange('POST', self::BASE.'/operating-expenses', ['expense_type' => 'rent', 'classification' => 'fixed',
            'amount' => '3000.00', 'incurred_on' => now()->addDay()->toDateString(), 'evidence_id' => $this->evidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(0, DB::table('operating_expenses')->count());
    }

    public function test_one_expense_type_is_one_row_a_day_whatever_its_case(): void
    {
        $body = ['expense_type' => 'Rent', 'classification' => 'fixed', 'amount' => '3000.00',
            'incurred_on' => now()->toDateString(), 'evidence_id' => $this->evidenceId];
        $this->exchange('POST', self::BASE.'/operating-expenses', $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();

        // The comparison is the column's collation, not the bytes: the same expense typed in another case is the same
        // expense, and the unique index on (expense_type, incurred_on) enforces what this read applies.
        $this->exchange('POST', self::BASE.'/operating-expenses', ['expense_type' => 'rent'] + $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(409);
        self::assertSame(1, DB::table('operating_expenses')->count());
    }

    public function test_the_receipt_a_cost_needs_is_a_type_the_console_can_stage(): void
    {
        // Both writes demand a document of type `expense_evidence`, and for a while no route staged one: the console
        // could build a record form whose evidence id nobody could produce. These tests passed anyway because they
        // insert the document row themselves, which is why the assertion has to be about the two type lists.
        $accepted = (new \ReflectionClass(ProcurementEvidenceController::class))->getConstant('TYPES');
        self::assertIsArray($accepted);
        self::assertContains(AdminIdentity::EXPENSE_EVIDENCE, $accepted,
            'F14-API-034 has to accept the receipt type, or the record form cannot be submitted.');
        self::assertContains(AdminIdentity::EXPENSE_EVIDENCE, AdminIdentity::PROCUREMENT_EVIDENCE_TYPES,
            'A type the staging endpoint accepts and the session does not offer is a type nobody can pick.');
        $rules = (new \ReflectionClass(AdminIdentity::class))->getReflectionConstant('EVIDENCE_GRANT_RULES');
        self::assertNotFalse($rules);
        self::assertSame([['F14-API-034', ['PERM-19'], []]], $rules->getValue()[AdminIdentity::EXPENSE_EVIDENCE],
            'Staging only: the cost screens show the document id, never the document, so there is no read to grant.');
    }

    public function test_the_two_cost_screens_are_projected_from_the_codes_that_reach_them(): void
    {
        // The panel is offered from the session projection, so an operation
        // that is not in it is a screen nobody can reach, and a read that
        // landed in the write list is a record button where the list belongs.
        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame(['F11-API-005', 'F11-API-007'],
            $me->json('data.purchasing_access.reporting_access.read_operations'));
        self::assertSame(['F11-API-006', 'F11-API-008'],
            $me->json('data.purchasing_access.reporting_access.write_operations'));
    }

    public function test_both_cost_operations_demand_a_current_mfa_proof(): void
    {
        // All four rows carry the S02 F flag, so both finance lists have to
        // name them. The account is a non-owner staff user with no MFA
        // initialized, which is a supported state, so the requirement can only
        // come from those lists and not from the account's own flag.
        $staffId = $this->staffLogin(AdminIdentity::REPORTING);
        DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => null]);
        DB::table('admin_sessions')->whereNull('revoked_at')->update(['mfa_verified_at' => null]);

        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame([], $me->json('data.purchasing_access.reporting_access.read_operations'));
        self::assertSame([], $me->json('data.purchasing_access.reporting_access.write_operations'));
        $this->exchange('GET', self::BASE.'/shipment-costs')->assertStatus(403)
            ->assertJsonPath('code', 'MFA_REQUIRED');
        $this->exchange('GET', self::BASE.'/operating-expenses')->assertStatus(403)
            ->assertJsonPath('code', 'MFA_REQUIRED');
        $this->exchange('POST', self::BASE.'/operating-expenses', ['expense_type' => 'rent',
            'classification' => 'fixed', 'amount' => '3000.00', 'incurred_on' => now()->toDateString(),
            'evidence_id' => $this->evidenceId], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(403)->assertJsonPath('code', 'MFA_REQUIRED');
    }

    /**
     * Sign in the way the panel does: the CSRF cookie, the password, then the MFA step.
     *
     * A hand-written session row looks simpler and is not: the identity layer binds the handle to the CSRF state and the
     * MFA proof, so a row that only looks like a session answers 401 to every request.
     */
    private function login(): void
    {
        $now = now();
        $username = 'costs-'.Str::lower(Str::random(8));
        app(AdminIdentity::class)->bootstrap($username, 'Synthetic Costs Owner', self::PASSWORD);
        $this->adminId = (string) DB::table('admin_users')->where('username', $username)->value('id');
        DB::table('admin_users')->where('id', $this->adminId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        // The owner role exists from bootstrap(); give it exactly the codes this surface needs so the test fails for a
        // product reason rather than a missing grant.
        DB::table('admin_roles')->where('code', 'owner')->update([
            'permission_codes' => json_encode(AdminIdentity::REPORTING, JSON_THROW_ON_ERROR), 'updated_at' => $now]);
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

    /**
     * A staff account, not the owner, holding exactly the codes given.
     *
     * The owner's own account always needs an MFA proof, so a test about which
     * list demands one has to run as somebody else or it proves nothing.
     *
     * @param  array<int, string>  $codes
     */
    private function staffLogin(array $codes): string
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'cost-staff-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Cost Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-cost-'.Str::lower(Str::random(8)),
            'name' => 'Synthetic Cost Staff', 'permission_codes' => json_encode(array_values(array_unique($codes)), JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
        $this->staffSecrets[$staffId] = $secret;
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

        return $staffId;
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

    /** @return array{0: string, 1: string} */
    private function foreignReceipt(): array
    {
        $other = (string) DB::table('admin_users')->insertGetId(['username' => 'other-'.Str::lower(Str::random(8)),
            'display_name' => 'Another Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        $foreign = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'procurement/expense/'.Str::uuid(), 'sha256' => hash('sha256', 'receipt'),
            'mime_type' => 'image/png', 'byte_size' => 8, 'document_type' => 'expense_evidence',
            'original_name' => 'receipt.png', 'provided_by_admin_id' => $other, 'provided_by_customer_id' => null,
            'source_label' => 'synthetic']);

        return [$other, $foreign];
    }

    private function dropForeignReceipt(string $other, string $foreign): void
    {
        DB::table('document_evidence')->where('id', $foreign)->delete();
        DB::table('admin_users')->where('id', $other)->delete();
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
            'document_type' => 'expense_evidence', 'original_name' => 'receipt.png',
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
