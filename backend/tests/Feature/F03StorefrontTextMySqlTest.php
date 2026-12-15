<?php

namespace Tests\Feature;

use App\Catalog\CatalogPrivateStorage;
use App\Identity\AdminIdentity;
use App\Purchasing\ProcurementEvidenceController;
use App\Settings\StorefrontContentDefaults;
use App\Settings\StorefrontTextProjection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use Tests\MySqlSuiteTestCase;

/**
 * The storefront text (F14-API-041/042) and the customer read (F03-API-010)
 * against the isolated MySQL 8.4 profile.
 *
 * The rule under test is the owner's: the customer reads his words, an option
 * with no destination is absent rather than broken, and nothing is computed.
 */
final class F03StorefrontTextMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic storefront text phrase 2026';

    private array $cookies = [];

    /** @var array<string,string> TOTP seeds for accounts this test created */
    private array $secrets = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_customer_sees_only_what_he_has_filled_in(): void
    {
        $text = $this->customer();

        self::assertSame(['cash_on_delivery'], array_column($text['payment_options'], 'code'),
            'A transfer option with no destination is not shown.');
        self::assertSame('', $text['refund_policy']);
    }

    public function test_filling_in_a_destination_shows_the_option(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'instructions' => 'حوّل على الرقم ده وبعت صورة التحويل', 'is_enabled' => true, 'sort_order' => 1]])->assertOk();

        $options = $this->customer()['payment_options'];
        self::assertSame(['instapay', 'cash_on_delivery'], array_column($options, 'code'));
        self::assertSame('حوّل على الرقم ده وبعت صورة التحويل', $options[0]['instructions'],
            'The customer reads his words unchanged.');
    }

    public function test_an_option_cannot_be_switched_on_without_its_destination(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $refused = $this->writeText(['payment_option' => ['code' => 'vodafone_cash', 'destination' => null,
            'instructions' => null, 'is_enabled' => true, 'sort_order' => 2]])->assertStatus(422);
        self::assertSame('VALIDATION_ERROR', $refused->json('code'),
            'A code the frontend branches on, not a raw translation key.');
        self::assertSame(__('api.VALIDATION_ERROR'), $refused->json('message'));

        self::assertSame([], DB::table('payment_options')->where('code', 'vodafone_cash')->where('is_enabled', true)->get()->all());
    }

    public function test_each_operation_needs_its_own_grant(): void
    {
        $this->login([], true);
        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertStatus(403);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'],
            ['HTTP_IF_MATCH' => '"sf-0000000000000000"'])->assertStatus(403);

        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041'], true);
        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'],
            $this->ifMatch())->assertStatus(403);
    }

    public function test_the_write_requires_the_current_etag(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'])->assertStatus(428);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'],
            ['HTTP_IF_MATCH' => '"sf-0000000000000000"'])->assertStatus(412);
        self::assertSame('', DB::table('storefront_texts')->where('key', 'refund_policy')->value('body'));
    }

    public function test_one_patch_carries_one_block(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text',
            ['refund_policy' => 'x', 'payment_option' => ['code' => 'instapay']], $this->ifMatch())->assertStatus(422);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', [], $this->ifMatch())->assertStatus(422);
    }

    public function test_the_refund_policy_is_audited(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $text = 'الاسترجاع خلال ١٤ يوم للمنتجات المقفولة';
        $this->writeText(['refund_policy' => $text])->assertOk();

        $row = DB::table('audit_events')->where('event_type', 'storefront_text.updated')->first();
        self::assertNotNull($row);
        self::assertSame('refund_policy', $row->subject_type);
        self::assertEquals(['from' => ['length' => 0], 'to' => ['length' => mb_strlen($text)]],
            json_decode((string) $row->safe_metadata, true));
    }

    public function test_an_absent_key_keeps_the_stored_value(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'instructions' => 'حوّل وبعت صورة', 'is_enabled' => true, 'sort_order' => 1]])->assertOk();

        // Switching it off carries only the switch: his destination and his
        // instructions must survive, or turning an option off would wipe it.
        $this->writeText(['payment_option' => ['code' => 'instapay', 'is_enabled' => false]])->assertOk();

        $row = DB::table('payment_options')->where('code', 'instapay')->first();
        self::assertFalse((bool) $row->is_enabled);
        self::assertSame('atef@instapay', $row->destination);
        self::assertSame('حوّل وبعت صورة', $row->instructions);
    }

    public function test_an_explicit_null_clears_the_field(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'instructions' => 'حوّل وبعت صورة', 'is_enabled' => true, 'sort_order' => 1]])->assertOk();

        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => null,
            'instructions' => null, 'is_enabled' => false]])->assertOk();

        $row = DB::table('payment_options')->where('code', 'instapay')->first();
        self::assertNull($row->destination);
        self::assertNull($row->instructions);
        self::assertSame([], $this->customer()['payment_options'] === [] ? [] : array_values(array_filter(
            $this->customer()['payment_options'], static fn (array $option): bool => $option['code'] === 'instapay')),
            'An option with no destination is absent from the customer read.');
    }

    public function test_a_link_renders_only_when_it_is_set(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'is_enabled' => true, 'sort_order' => 1, 'link' => 'https://ipn.eg/S/atef/instapay/1']])->assertOk();
        $option = $this->option('instapay');
        self::assertSame('https://ipn.eg/S/atef/instapay/1', $option['link'] ?? null);

        // Cleared, the field is absent rather than an empty string: the storefront would render an anchor with nowhere
        // to go, and the buyer would tap it.
        $this->writeText(['payment_option' => ['code' => 'instapay', 'link' => null]])->assertOk();
        self::assertArrayNotHasKey('link', $this->option('instapay'));
    }

    public function test_the_admin_read_carries_the_link_key_even_when_it_is_empty(): void
    {
        // The panel edits the link and clears it with an explicit null, so its contract requires the key to be there.
        // The buyer's answer keeps the rule above and omits it; this is the difference between the two reads, and it
        // was missing: the admin screen rejected its own server's answer and said the content could not be loaded.
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);

        $admin = $this->adminOption('instapay');

        self::assertArrayHasKey('link', $admin, 'The admin read must carry the link key.');
        self::assertNull($admin['link']);

        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'is_enabled' => true, 'sort_order' => 1, 'link' => 'https://ipn.eg/S/atef/instapay/1']])->assertOk();

        self::assertSame('https://ipn.eg/S/atef/instapay/1', $this->adminOption('instapay')['link'] ?? null);
        // The buyer's answer is unchanged and is covered by test_a_link_renders_only_when_it_is_set: absent when
        // cleared, present when set.
    }

    public function test_a_link_that_is_not_a_url_is_refused(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);

        foreach (['javascript:alert(1)', '/relative/path', 'ipn.eg/atef'] as $bad) {
            $this->writeText(['payment_option' => ['code' => 'instapay', 'link' => $bad]])->assertUnprocessable();
        }
        self::assertNull(DB::table('payment_options')->where('code', 'instapay')->value('link'));
    }

    public function test_a_qr_that_is_not_a_payment_document_is_refused_and_one_that_is_absent_does_not_render(): void
    {
        $ownerId = $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        // A document of another type, which is what a QR id copied from somewhere else would be.
        $otherId = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'catalog/other/'.Str::uuid(), 'sha256' => hash('sha256', 'x'), 'mime_type' => 'image/png',
            'byte_size' => 8, 'document_type' => 'catalog_product_evidence', 'original_name' => null,
            'provided_by_admin_id' => $ownerId, 'provided_by_customer_id' => null, 'source_label' => 'synthetic']);
        $this->writeText(['payment_option' => ['code' => 'instapay', 'qr_evidence_id' => $otherId]])->assertUnprocessable();

        // Pointed at the right type but with no readable image behind it, the customer read simply carries no QR: the
        // rule is that a broken image never reaches a buyer, not that the read fails.
        $qrId = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'catalog/payment-qr/'.Str::uuid(), 'sha256' => hash('sha256', 'y'), 'mime_type' => 'image/png',
            'byte_size' => 8, 'document_type' => 'payment_qr', 'original_name' => 'qr.png',
            'provided_by_admin_id' => $ownerId, 'provided_by_customer_id' => null, 'source_label' => 'synthetic']);
        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'is_enabled' => true, 'sort_order' => 1, 'qr_evidence_id' => $qrId]])->assertOk();
        self::assertArrayNotHasKey('qr', $this->option('instapay'));
    }

    public function test_a_qr_staged_by_another_admin_is_refused(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        // The type half of the check is proven above; this is the ownership half, which is what stops one admin binding
        // another admin's document to the owner's payment option and having it served to buyers.
        $otherAdmin = (string) DB::table('admin_users')->insertGetId(['username' => 'other-'.Str::lower(Str::random(8)),
            'display_name' => 'Another Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        $foreignQr = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'catalog/payment-qr/'.Str::uuid(), 'sha256' => hash('sha256', 'z'), 'mime_type' => 'image/png',
            'byte_size' => 8, 'document_type' => 'payment_qr', 'original_name' => 'qr.png',
            'provided_by_admin_id' => $otherAdmin, 'provided_by_customer_id' => null, 'source_label' => 'synthetic']);

        $this->writeText(['payment_option' => ['code' => 'instapay', 'qr_evidence_id' => $foreignQr]])
            ->assertUnprocessable();
        self::assertNull(DB::table('payment_options')->where('code', 'instapay')->value('qr_evidence_id'));
    }

    public function test_a_real_qr_comes_back_as_its_bytes_and_type(): void
    {
        $ownerId = $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        // A real PNG on the same private disk the catalogue's images live on: the read decodes what is stored, so a
        // document row pointing at nothing would pass a test that only checked the row.
        config(['filesystems.disks.catalog_private.root' => storage_path('framework/testing/payment-qr-media')]);
        Storage::forgetDisk('catalog_private');
        app(CatalogPrivateStorage::class)->bindProfile();
        $key = 'media/'.Str::random(48).'.png';
        $png = base64_decode(self::PNG, true);
        Storage::disk('catalog_private')->put($key, $png);
        $qrId = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(), 'storage_key' => $key,
            'sha256' => hash('sha256', (string) $png), 'mime_type' => 'image/png', 'byte_size' => strlen((string) $png),
            'document_type' => 'payment_qr', 'original_name' => 'qr.png', 'provided_by_admin_id' => $ownerId,
            'provided_by_customer_id' => null, 'source_label' => 'synthetic']);
        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'is_enabled' => true, 'sort_order' => 1, 'qr_evidence_id' => $qrId]])->assertOk();

        $qr = $this->option('instapay')['qr'] ?? null;
        self::assertIsArray($qr);
        self::assertSame('image/png', $qr['mime_type']);
        self::assertSame($png, base64_decode($qr['base64'], true),
            'The storefront must render the stored image itself, not something that merely decodes.');
    }

    public function test_a_qr_staged_through_the_evidence_pipeline_is_the_one_the_owner_can_attach(): void
    {
        // The whole chain, because each half is useless alone: the owner stages the picture through
        // F14-API-034, gets an evidence id back, and writes it through F14-API-042. The staging call
        // is authorized as the settings write is, so a storefront owner can do this without a
        // purchasing grant or finance MFA, which is the point of the type being here at all.
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->standUpEvidencePipeline();
        // A real PNG, drawn by GD and then decoded by the pipeline's own image check: the QR is a
        // picture, and a document standing in for it would prove the plumbing and not the feature.
        $staged = $this->multipart('POST', '/api/v1/admin/procurement-evidence/staging',
            ['document_type' => 'payment_qr'], UploadedFile::fake()->image('qr.png', 64, 64),
            // The route is idempotent, so it refuses a call with no key: a retry has to be the same
            // upload rather than a second copy of the same picture.
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        // The body, not just the code: this route answers six different refusals with codes that are
        // not all distinguishable from the status alone, and a bare 400 says nothing about which.
        self::assertSame(201, $staged->status(), 'Staging answered: '.$staged->getContent());
        $qrId = (string) $staged->json('data.id');
        self::assertSame('payment_qr', DB::table('document_evidence')->where('id', $qrId)->value('document_type'));

        $this->writeText(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'is_enabled' => true, 'sort_order' => 1, 'qr_evidence_id' => $qrId]])->assertOk();
        self::assertSame($qrId, (string) DB::table('payment_options')->where('code', 'instapay')->value('qr_evidence_id'));
    }

    public function test_a_document_type_outside_the_staging_list_is_refused(): void
    {
        // The type list is what stops this pipeline being a general upload: anything not named there
        // is refused before a byte is stored, which is why payment_qr had to be added to it by name.
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->multipart('POST', '/api/v1/admin/procurement-evidence/staging',
            ['document_type' => 'payment_qr_extra'], UploadedFile::fake()->createWithContent('qr.png', 'x'),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(422);
    }

    public function test_every_declared_upload_type_reaches_authentication_not_the_default_refusal(): void
    {
        $types = (new ReflectionClass(ProcurementEvidenceController::class))->getConstant('TYPES');
        self::assertIsArray($types);
        self::assertNotEmpty($types);
        foreach ($types as $type) {
            $response = $this->multipart('POST', '/api/v1/admin/procurement-evidence/staging',
                ['document_type' => $type], UploadedFile::fake()->createWithContent('synthetic-evidence.pdf', self::validPdf()),
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
            self::assertSame(401, $response->status(), $type.' must reach authentication rather than the unhandled-type 404.');
        }
    }

    public function test_fully_migrated_mysql_preserves_receipt_source_staging(): void
    {
        $this->assertReceivingEvidenceStages('receipt_source_document');
    }

    public function test_fully_migrated_mysql_preserves_qc_inspection_staging(): void
    {
        $this->assertReceivingEvidenceStages('qc_inspection_record');
    }

    public function test_fully_migrated_mysql_preserves_lot_hold_staging(): void
    {
        $this->assertReceivingEvidenceStages('lot_hold_reason');
    }

    private function assertReceivingEvidenceStages(string $type): void
    {
        $this->standUpEvidencePipeline();
        $this->login(['F14-API-034', 'PERM-08', 'PERM-09', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-006', 'F06-API-007', 'F06-API-008'], false);
        $staged = $this->multipart('POST', '/api/v1/admin/procurement-evidence/staging',
            ['document_type' => $type], UploadedFile::fake()->createWithContent('synthetic-receiving.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = $staged->json('data.id');
        self::assertSame($type, DB::table('document_evidence')->where('id', $id)->value('document_type'));
        self::assertSame($type, DB::table('procurement_evidence_staging')->where('evidence_id', $id)->value('document_type'));
    }

    private static function validPdf(): string
    {
        $prefix = "%PDF-1.4\n% Synthetic fixture\n";
        $body = $prefix."1 0 obj\n<< /Type /Catalog >>\nendobj\n";
        $xref = strlen($body);
        $body .= "xref\n0 2\n0000000000 65535 f \n".sprintf('%010d', strlen($prefix))." 00000 n \n";

        return $body."trailer\n<< /Size 2 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    /**
     * The private disk and the synthetic scanner the evidence pipeline stores through.
     *
     * Without either, a staging call answers 503 before it reaches the type: the disk has no root and
     * the scanner is not enabled in a test run, and the refusal reads as a bug in the type rather
     * than in the test's setup.
     */
    private function standUpEvidencePipeline(): void
    {
        config(['filesystems.disks.catalog_private.root' => storage_path('framework/testing/payment-qr-staging')]);
        Storage::forgetDisk('catalog_private');
        app(CatalogPrivateStorage::class)->bindProfile();
        config(['catalog_evidence.synthetic_scanner_enabled' => true,
            'catalog_evidence.synthetic_scanner_outcome' => 'clean']);
    }

    public function test_a_staff_role_with_the_settings_permission_cannot_stage_a_payment_qr(): void
    {
        // The settings write aborts unless the caller is the owner, and the staging branch claims to
        // be authorized exactly as that write is. A staff role holding the permission is still not the
        // owner, and the picture buyers pay from is the owner's, so this has to refuse for the same
        // reason the write does rather than for a different one.
        $this->standUpEvidencePipeline();
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], false);

        $this->multipart('POST', '/api/v1/admin/procurement-evidence/staging',
            ['document_type' => 'payment_qr'], UploadedFile::fake()->image('qr.png', 64, 64),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertForbidden();
        self::assertSame(0, DB::table('document_evidence')->where('document_type', 'payment_qr')->count());
    }

    public function test_a_document_that_is_not_an_image_is_refused_as_a_payment_qr(): void
    {
        // The picker offers png and jpeg, and the server has to agree: a PDF would stage, the id would
        // attach, and the storefront read would decode nothing and show no QR while the panel said the
        // upload had worked.
        $this->standUpEvidencePipeline();
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);

        $this->multipart('POST', '/api/v1/admin/procurement-evidence/staging',
            ['document_type' => 'payment_qr'], UploadedFile::fake()->createWithContent('qr.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertUnprocessable();
        self::assertSame(0, DB::table('document_evidence')->where('document_type', 'payment_qr')->count());
    }

    private function multipart(string $method, string $path, array $fields, UploadedFile $file, array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '',
            'CONTENT_TYPE' => 'multipart/form-data; boundary=synthetic-test-boundary'];
        $response = $this->call($method, $path, $fields, $this->cookies, ['file' => $file], $server);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }

    // The one-pixel PNG the catalogue's own media fixture stores, so this test exercises the same decode path.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/AF/1wAAAABJRU5ErkJggg==';

    /** @return array<string, mixed> the customer's view of one option */
    private function option(string $code): array
    {
        $options = array_values(array_filter($this->customer()['payment_options'],
            static fn (array $option): bool => $option['code'] === $code));

        return $options[0] ?? [];
    }

    public function test_the_write_is_owner_only(): void
    {
        // The permission alone does not make a staff account the owner: these
        // are the words the customer reads.
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], false);
        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        $this->writeText(['refund_policy' => 'الاسترجاع خلال ١٤ يوم'])->assertStatus(403);
        self::assertSame('', DB::table('storefront_texts')->where('key', 'refund_policy')->value('body'));
    }

    #[Group('smoke')]
    public function test_storefront_text_smoke(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->writeText(['payment_option' => ['code' => 'vodafone_cash', 'destination' => '01022322742',
            'instructions' => 'حوّل على المحفظة', 'is_enabled' => true, 'sort_order' => 2]])->assertOk();
        $this->writeText(['refund_policy' => 'الاسترجاع خلال ١٤ يوم'])->assertOk();

        $text = $this->customer();
        self::assertSame(['vodafone_cash', 'cash_on_delivery'], array_column($text['payment_options'], 'code'),
            'Only the options he filled in, ordered by sort_order; instapay still has no destination.');
        self::assertSame('الاسترجاع خلال ١٤ يوم', $text['refund_policy']);
    }

    /** @return array<string,mixed> */
    public function test_the_default_hero_is_the_line_the_approved_design_puts_in_the_band(): void
    {
        // Literal on purpose, and the same three lines the storefront's own HomePage falls back to. The
        // default is what the shop shows before he writes anything, so a change to these words is a
        // decision someone makes rather than something a refactor is allowed to drift into.
        self::assertSame(
            [
                'title' => 'كل ما تحتاجه العيادة، بالكود وبالعبوة، في طلب واحد',
                'subtitle' => 'اطلب بالكود أو من الكتالوج. الأسعار للعبوة.',
                'cta_label' => 'تصفّح المتجر',
            ],
            StorefrontContentDefaults::for('ar')['hero'],
        );
        self::assertSame(
            [
                'title' => 'Everything the clinic uses, by the code and by the box, in one order',
                'subtitle' => 'Order by the code off the box or browse the catalogue. Prices are per pack.',
                'cta_label' => 'Browse the catalogue',
            ],
            StorefrontContentDefaults::for('en')['hero'],
        );
    }

    public function test_the_customer_reads_a_default_hero_until_he_writes_one(): void
    {
        // An empty hero is a state the shop cannot be in, so the read resolves it rather than serving blanks.
        $text = $this->customer();
        self::assertNotSame('', $text['content']['hero']['title']);
        self::assertNotSame('', $text['content']['hero']['cta_label']);
        self::assertNotEmpty($text['content']['trust']);
    }

    public function test_the_public_read_is_cacheable_for_the_minute_the_admin_screen_names(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041'], true);
        $response = $this->get('/api/v1/checkout/storefront-text')->assertOk();
        $directives = array_map('trim', explode(',', (string) $response->headers->get('Cache-Control')));
        self::assertContains('public', $directives);
        self::assertContains('max-age='.StorefrontTextProjection::PUBLIC_CACHE_SECONDS, $directives);

        $admin = $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        self::assertSame(StorefrontTextProjection::PUBLIC_CACHE_SECONDS, $admin->json('data.public_cache_seconds'));
        // The stored values come back with nulls, never resolved, so an empty field cannot look saved.
        self::assertNull($admin->json('data.content.hero.title'));
        self::assertNotSame('', $admin->json('data.defaults.hero.title'));
    }

    public function test_he_writes_the_hero_and_the_trust_strip_and_the_customer_reads_it_back(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->writeText(['locale' => 'ar', 'content' => [
            'hero' => ['title' => 'عنوان من عنده', 'subtitle' => 'وصف قصير', 'cta_label' => 'اشترِ'],
            'trust' => [['title' => 'أول', 'subtitle' => 'واحد'], ['title' => 'تاني', 'subtitle' => 'اتنين']],
            'topbar' => ['phone' => '01000000000', 'hours' => 'من ١٠ لـ ٦', 'notice' => 'إشعار'],
            'footer' => ['note' => 'ملاحظة'],
        ]])->assertOk();

        $text = $this->customer();
        self::assertSame('عنوان من عنده', $text['content']['hero']['title']);
        self::assertSame('اشترِ', $text['content']['hero']['cta_label']);
        // The order is the order he sent, and it is the database's order, not the read's.
        self::assertSame(['أول', 'تاني'], array_column($text['content']['trust'], 'title'));
        self::assertSame('إشعار', $text['content']['topbar']['notice']);
        self::assertSame('ملاحظة', $text['content']['footer']['note']);
        // The English storefront is untouched by an Arabic write.
        self::assertNotSame('عنوان من عنده',
            $this->getJson('/api/v1/checkout/storefront-text?locale=en')->assertOk()->json('data.content.hero.title'));
    }

    public function test_markup_is_refused_with_a_message_that_names_the_characters(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $response = $this->writeText(['locale' => 'ar',
            'content' => ['hero' => ['title' => '<script>x</script>']]])
            ->assertStatus(422)->assertJsonPath('code', 'STOREFRONT_CONTENT_HTML_REJECTED');
        // The message has to say which characters, in his words, or he cannot act on it.
        self::assertStringContainsString('<', (string) $response->json('message'));
        self::assertStringContainsString('>', (string) $response->json('message'));
        // Nothing was stored: '' is what "nothing stored" looks like in the column, and the public read is
        // what turns that into the default.
        self::assertSame('', (string) DB::table('storefront_content')->where('locale', 'ar')->value('hero_title'));
    }

    public function test_an_explicit_null_clears_a_field_back_to_the_default(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->writeText(['locale' => 'ar', 'content' => ['hero' => ['title' => 'عنوان مؤقت']]])->assertOk();
        self::assertSame('عنوان مؤقت', $this->customer()['content']['hero']['title']);

        // Clearing is a null, and it means nothing stored, which the read resolves back to the default.
        $this->writeText(['locale' => 'ar', 'content' => ['hero' => ['title' => null]]])->assertOk();
        $stored = (string) DB::table('storefront_content')->where('locale', 'ar')->value('hero_title');
        self::assertSame('', $stored);
        self::assertNotSame('عنوان مؤقت', $this->customer()['content']['hero']['title']);
        self::assertNotSame('', $this->customer()['content']['hero']['title']);
    }

    public function test_a_trust_item_without_both_texts_is_refused_rather_than_written(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        // The table refuses an empty title, so this has to be a 422 here rather than a 500 from the CHECK.
        foreach ([['subtitle' => 'وصف'], ['title' => null, 'subtitle' => 'وصف'],
            ['title' => '', 'subtitle' => 'وصف'], ['title' => 'عنوان']] as $item) {
            $this->writeText(['locale' => 'ar', 'content' => ['trust' => [$item]]])->assertStatus(422);
        }
        self::assertSame(0, DB::table('storefront_content_trust_items')->where('locale', 'ar')->count());
    }

    public function test_a_stale_tag_refuses_a_content_write_and_too_many_trust_items_are_refused(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041',
            'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $stale = $this->ifMatch();
        $this->writeText(['locale' => 'ar', 'content' => ['footer' => ['note' => 'أول كتابة']]])
            ->assertOk();
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text',
            ['locale' => 'ar', 'content' => ['footer' => ['note' => 'كتابة قديمة']]], $stale)
            ->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');

        $items = array_fill(0, 7, ['title' => 'عنوان', 'subtitle' => 'وصف']);
        $this->writeText(['locale' => 'ar', 'content' => ['trust' => $items]])->assertStatus(422);
        // One patch carries one variant, never two.
        $this->writeText(['locale' => 'ar', 'refund_policy' => 'نص',
            'content' => ['footer' => ['note' => 'x']]])->assertStatus(422);
    }

    private function customer(): array
    {
        return $this->getJson('/api/v1/checkout/storefront-text')->assertOk()->json('data');
    }

    /**
     * One payment option as the admin screen reads it.
     *
     * Through `exchange`, not `getJson`: `AdminReadBoundary::readBoundary()` refuses a read that carries a body, and
     * Laravel's `getJson` JSON-encodes its payload even when it is empty, so the first draft of this test went out with
     * `[]` and was refused there - before the projection, and before the cookie or the CSRF header was even looked at.
     * `exchange` sends null content on GET and HEAD, which is what the boundary asks for.
     *
     * @return array<string,mixed>
     */
    private function adminOption(string $code): array
    {
        $options = $this->exchange('GET', self::BASE.'/settings/storefront-text?locale=ar')
            ->assertOk()->json('data.payment_options');

        return array_values(array_filter($options, static fn (array $option): bool => $option['code'] === $code))[0] ?? [];
    }

    /** @return array<string,string> */
    private function ifMatch(): array
    {
        $tag = $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk()->headers->get('ETag');
        self::assertIsString($tag);
        self::assertNotSame('', $tag);

        return ['HTTP_IF_MATCH' => $tag];
    }

    private function writeText(array $body): TestResponse
    {
        return $this->exchange('PATCH', self::BASE.'/settings/storefront-text', $body, $this->ifMatch());
    }

    /** @return list<array<string,mixed>> */
    private function login(array $permissions, bool $owner): string
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'cov-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Coverage Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $grants = json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR);
        $ownerRole = $owner ? DB::table('admin_roles')->where('code', 'owner')->value('id') : null;
        if ($ownerRole !== null) {
            $roleId = (string) $ownerRole;
            DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => $grants, 'updated_at' => $now]);
        } else {
            $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => $owner ? 'owner' : 'fixture-cov-'.Str::lower(Str::random(6)),
                'name' => 'Synthetic Coverage Admin', 'permission_codes' => $grants,
                'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        if ($owner) {
            DB::table('admin_owner_bootstrap')->where('marker', 1)->delete();
            DB::table('admin_owner_bootstrap')->insert(['marker' => 1, 'owner_id' => $staffId, 'created_at' => $now]);
        }
        $secret = random_bytes(20);
        $this->secrets[$staffId] = $secret;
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
