<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\DevSignIn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\MySqlSuiteTestCase;
use Tests\Support\DevLoginFirebaseAuth;
use Tests\Support\FakeDevSignIn;

/**
 * The one-click local sign-in, and the wall around it.
 *
 * The point of these tests is the refusal: a password-less sign-in must answer
 * 404 in production whatever the flag says, and must not leave a session behind.
 * The success cases exist so the refusal is not passing by accident.
 */
final class DevLoginMySqlTest extends MySqlSuiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'cache.default' => 'array']);
        // Every success case here ends in a session the middleware has to verify, so the
        // boundary is faked for the whole class rather than per test.
        $this->app->instance(CustomerFirebaseAuth::class, new DevLoginFirebaseAuth);
        $this->app->instance(DevSignIn::class, new FakeDevSignIn);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_admin_button_does_nothing_when_the_flag_is_off(): void
    {
        $this->seedOwner();

        $this->postJson('/api/v1/admin/auth/dev-login')->assertStatus(404);
        self::assertSame(0, DB::table('admin_sessions')->count());
    }

    public function test_the_admin_button_is_refused_in_production_even_with_the_flag_on(): void
    {
        $this->seedOwner();
        config(['admin_identity.dev_login' => true]);
        $this->app['env'] = 'production';

        $this->postJson('/api/v1/admin/auth/dev-login')->assertStatus(404);
        self::assertSame(0, DB::table('admin_sessions')->count(), 'No session may be created outside local.');
    }

    public function test_the_admin_button_signs_the_owner_in_locally(): void
    {
        $ownerId = $this->seedOwner();
        config(['admin_identity.dev_login' => true]);

        $response = $this->postJson('/api/v1/admin/auth/dev-login')->assertOk();
        self::assertSame('owner-fixture', $response->json('data.username'));
        $session = DB::table('admin_sessions')->where('admin_user_id', $ownerId)->whereNull('revoked_at')->first();
        self::assertNotNull($session);
        self::assertSame('active', $session->stage);
        self::assertNotNull($session->mfa_verified_at, 'The local button is the whole of the sign-in.');
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.dev_login')->count());
    }

    public function test_the_customer_button_is_refused_in_production_even_with_the_flag_on(): void
    {
        config(['customer_identity.dev_login' => true]);
        $this->app['env'] = 'production';

        $this->postJson('/api/v1/auth/dev-login')->assertStatus(404);
        self::assertSame(0, DB::table('customer_web_sessions')->count(), 'No customer session may be created outside local.');
    }

    public function test_the_customer_button_signs_a_synthetic_customer_in_locally(): void
    {
        config(['customer_identity.dev_login' => true]);
        $cookies = $this->signIn();
        $customer = DB::table('customers')->where('email', 'dev-customer@local.test')->first();
        self::assertNotNull($customer);
        self::assertSame(1, DB::table('customer_web_sessions')->where('customer_id', $customer->id)->count());
        // A session that cannot be used is not a sign-in. This test used to stop at the
        // row existing, which is why nobody noticed that every authenticated request
        // after the one-click sign-in answered 503: the column held a placeholder the
        // verifier could never accept. One real request, carrying the cookies the
        // sign-in set, is the whole assertion.
        $this->call('GET', '/api/v1/me', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json'])->assertOk();
    }

    public function test_a_second_sign_in_adopts_the_row_an_earlier_one_left(): void
    {
        config(['customer_identity.dev_login' => true]);
        // What an earlier click left behind after the emulator was restarted with a new
        // uid. Email is unique, so an insert would answer 500 on the second click of a
        // button that worked the first time.
        DB::table('customers')->insert(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => 'an-earlier-project', 'firebase_uid' => 'an-earlier-uid',
            'email' => 'dev-customer@local.test', 'mobile' => '201000000001', 'status' => 'active',
            'version' => 1, 'auth_version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $cookies = $this->signIn();

        $rows = DB::table('customers')->where('email', 'dev-customer@local.test')->get();
        self::assertCount(1, $rows, 'the sign-in adopts the row instead of inserting a second one');
        self::assertSame(DevLoginFirebaseAuth::UID, $rows[0]->firebase_uid);
        $this->call('GET', '/api/v1/me', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json'])->assertOk();
    }

    /**
     * The one-click sign-in, returning the cookies its response sets.
     *
     * `getJson` carries no cookies, so an authenticated request after the sign-in has to
     * pass them explicitly. A harness that skips this asserts 401 for every possible
     * implementation, which is not an assertion at all.
     *
     * @return array<string,string>
     */
    private function signIn(): array
    {
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call('POST', '/api/v1/auth/dev-login', [], [], [], $server, '{}')->assertOk();
        $cookies = [];
        foreach ([config('customer_identity.session_cookie'), config('customer_identity.csrf_cookie')] as $name) {
            $cookies[(string) $name] = (string) $response->getCookie((string) $name, false)->getValue();
        }

        return $cookies;
    }

    public function test_the_sign_in_page_is_refused_in_production(): void
    {
        config(['admin_identity.dev_login' => true]);
        $this->app['env'] = 'production';

        $this->get('/api/v1/dev/login')->assertStatus(404);
    }

    public function test_the_sign_in_page_is_served_locally(): void
    {
        config(['admin_identity.dev_login' => true, 'customer_identity.dev_login' => true]);
        $this->seedOwner();

        $page = $this->get('/api/v1/dev/login')->assertOk();
        self::assertStringContainsString('text/html', (string) $page->headers->get('Content-Type'));
        self::assertStringContainsString('/api/v1/admin/auth/dev-login', (string) $page->getContent());
        self::assertStringContainsString('/api/v1/auth/dev-login', (string) $page->getContent());
        // The page has to read the session back after signing in: the cookie is
        // HttpOnly, so a browser that drops it is only visible through the API.
        self::assertStringContainsString('/api/v1/admin/me', (string) $page->getContent());
        self::assertStringContainsString('/api/v1/me', (string) $page->getContent());
        self::assertStringContainsString('did not keep the session cookie', (string) $page->getContent());
        // The buttons are only useful if the paths they post to exist: a page that
        // names a route nobody registered is exactly the defect this catches.
        $this->postJson('/api/v1/admin/auth/dev-login')->assertOk();
        $this->postJson('/api/v1/auth/dev-login')->assertOk();
    }

    public function test_the_api_own_origin_is_accepted_and_a_foreign_one_is_refused(): void
    {
        config(['admin_identity.dev_login' => true, 'customer_identity.dev_login' => true]);
        $this->seedOwner();
        // The origin the page's own buttons carry: the API's public URL.
        $own = rtrim((string) config('app.url'), '/');

        // The page is served by the API, so this is what its own buttons send.
        $this->withHeader('Origin', $own)->postJson('/api/v1/admin/auth/dev-login')->assertOk();
        $this->withHeader('Origin', $own)->postJson('/api/v1/auth/dev-login')->assertOk();
        $this->withHeader('Origin', 'https://elsewhere.example')->postJson('/api/v1/admin/auth/dev-login')->assertStatus(403);
        $this->withHeader('Origin', 'https://elsewhere.example')->postJson('/api/v1/auth/dev-login')->assertStatus(403);
    }

    #[Group('smoke')]
    public function test_dev_login_smoke(): void
    {
        config(['admin_identity.dev_login' => true, 'customer_identity.dev_login' => true]);
        $this->seedOwner();

        $this->postJson('/api/v1/admin/auth/dev-login')->assertOk();
        $this->postJson('/api/v1/auth/dev-login')->assertOk();
    }

    public function test_the_launcher_provisions_the_first_owner_without_a_terminal(): void
    {
        // A fresh preview database has no owner at all, so reset-owner has nothing to replace and the interactive
        // bootstrap has no terminal to ask. The capture job and the launcher both need this path, and it must leave a
        // working owner behind.
        $this->artisan('identity:bootstrap-owner', ['--unattended' => true,
            '--username' => 'preview.owner', '--name' => 'Preview Owner'])->assertExitCode(0);

        $owner = (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
        self::assertNotSame('', $owner, 'The bootstrap row must point at the provisioned owner.');
        self::assertSame('preview.owner', DB::table('admin_users')->where('id', $owner)->value('username'));
        self::assertSame('active', DB::table('admin_users')->where('id', $owner)->value('status'));
        self::assertSame(1, DB::table('admin_role_assignments')->where('admin_user_id', $owner)
            ->whereNull('revoked_at')->count(), 'The provisioned owner needs the owner role.');
    }

    public function test_the_unattended_bootstrap_refuses_a_second_owner(): void
    {
        // The flag adds a path into the older abort_if that stops a second owner being provisioned. A second run must
        // be refused rather than quietly creating a second owner or replacing the first.
        $this->artisan('identity:bootstrap-owner', ['--unattended' => true])->assertExitCode(0);
        $before = (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');

        $this->artisan('identity:bootstrap-owner', ['--unattended' => true])->assertExitCode(1);

        self::assertSame($before, (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id'),
            'A refused second bootstrap must leave the first owner in place.');
        self::assertSame(1, DB::table('admin_users')->where('username', 'preview.owner')->count());
    }

    public function test_the_launcher_replaces_the_seeded_owner_without_a_terminal(): void
    {
        $previous = $this->seedOwner();

        $this->artisan('identity:reset-owner', ['--unattended' => true, '--username' => 'preview.owner',
            '--name' => 'Preview Owner'])->assertExitCode(0);

        $current = (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
        self::assertNotSame($previous, $current, 'The bootstrap row must point at the new owner.');
        self::assertSame('preview.owner', DB::table('admin_users')->where('id', $current)->value('username'));
        self::assertSame('active', DB::table('admin_users')->where('id', $current)->value('status'));
        self::assertSame('disabled', DB::table('admin_users')->where('id', $previous)->value('status'));
        self::assertSame(1, DB::table('admin_role_assignments')->where('admin_user_id', $current)
            ->whereNull('revoked_at')->count(), 'The replacement owner needs the owner role.');
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.owner_reset')->count());
    }

    public function test_provisioning_refuses_the_test_database_outside_the_test_runner(): void
    {
        // The guard lives in AdminIdentity::bootstrap(), so removing it from the method fails here even though the
        // console command would still look careful. The environment is switched and nothing else: the database really is
        // the test one, which is exactly the state the guard has to refuse.
        $this->app['env'] = 'production';

        try {
            app(AdminIdentity::class)->bootstrap('live-owner', 'Live Owner', 'Synthetic phrase for this test only');
            self::fail('Provisioning must refuse the test database outside the test runner.');
        } catch (RuntimeException $refusal) {
            self::assertStringContainsString('test database', $refusal->getMessage());
        }

        self::assertSame(0, DB::table('admin_owner_bootstrap')->count(), 'Nothing may be written by a refused provision.');
        self::assertSame(0, DB::table('admin_users')->where('username', 'live-owner')->count());
    }

    public function test_the_unattended_reset_is_refused_outside_the_synthetic_environment(): void
    {
        $previous = $this->seedOwner();
        $this->app['env'] = 'production';

        try {
            $this->artisan('identity:reset-owner', ['--unattended' => true, '--username' => 'preview.owner'])->run();
            self::fail('The reset must be refused outside the synthetic environment.');
        } catch (NotFoundHttpException) {
            // The same 404 a route that does not exist gives.
        }

        self::assertSame($previous, (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id'));
        self::assertSame('active', DB::table('admin_users')->where('id', $previous)->value('status'));
    }

    private function seedOwner(): string
    {
        $now = now();
        $ownerId = (string) DB::table('admin_users')->insertGetId(['username' => 'owner-fixture',
            'display_name' => 'Owner Fixture', 'password_hash' => password_hash('synthetic-owner-phrase', PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) (DB::table('admin_roles')->where('code', 'owner')->value('id')
            ?? DB::table('admin_roles')->insertGetId(['code' => 'owner', 'name' => 'Owner',
                'permission_codes' => json_encode(['PERM-21'], JSON_THROW_ON_ERROR), 'version' => 1,
                'created_at' => $now, 'updated_at' => $now]));
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $ownerId, 'role_id' => $roleId,
            'assigned_by' => $ownerId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_owner_bootstrap')->where('marker', 1)->delete();
        DB::table('admin_owner_bootstrap')->insert(['marker' => 1, 'owner_id' => $ownerId, 'created_at' => $now]);

        return $ownerId;
    }
}
