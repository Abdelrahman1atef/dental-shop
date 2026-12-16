<?php

namespace App\Identity;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

final class AdminIdentity
{
    private const CATALOG_STAGE_B_READ = ['F02-API-026', 'F14-API-023', 'F14-API-024'];

    /**
     * The receipt behind a cost or an expense (F11-API-006 and 008).
     *
     * One name for one value. The staging endpoint, the session's offered list, the write's own type check and the
     * test that binds them all read this constant, so a rename cannot leave a consumer comparing against a string
     * that no list declares any more.
     */
    public const EXPENSE_EVIDENCE = 'expense_evidence';

    /**
     * The two document types that are not procurement evidence, and so appear in neither offered list.
     *
     * They are named here anyway. A consumer comparing a row to the string is a copy of the value with nothing binding
     * it, and the scanner that reads these lists has to find every type somewhere. The catalogue stages its own
     * evidence and a COD collection's receipt arrives with the collection, so neither belongs in a picker that offers
     * procurement evidence.
     */
    public const CATALOG_EVIDENCE = 'catalog_product_evidence';

    public const COD_COLLECTION_RECEIPT = 'cod_collection_receipt';

    /**
     * The declared evidence types, one constant each.
     *
     * These are the values `PROCUREMENT_EVIDENCE_TYPES` offers and `ProcurementEvidenceController::TYPES` accepts, and
     * every comparison, list and match arm reads them from here instead of copying the string. A rename is then one
     * edit, and no consumer can keep comparing against a value no list declares. `PAYMENT_QR` is the one type that is
     * not procurement evidence: the shop's payment QR is a storefront setting that travels through the same staging
     * pipeline, and it lives here because this is where the scanner reads a declared type's constant from.
     */
    public const DISTRIBUTOR_TERMS = 'distributor_terms';

    public const QUOTE_TERMS = 'quote_terms';

    public const QUOTE_QUALITY = 'quote_quality';

    public const PO_LINE_SOURCE = 'po_line_source';

    public const PO_OWNER_DECISION = 'po_owner_decision';

    public const PO_COMMITMENT = 'po_commitment';

    public const LANDED_COST_DOCUMENT = 'landed_cost_document';

    public const RECEIPT_PRICING_COST = 'receipt_pricing_cost';

    public const RECEIPT_SOURCE_DOCUMENT = 'receipt_source_document';

    public const QC_INSPECTION_RECORD = 'qc_inspection_record';

    public const LOT_HOLD_REASON = 'lot_hold_reason';

    public const DISPATCH_HANDOVER = 'dispatch_handover';

    public const PAYMENT_QR = 'payment_qr';

    /**
     * Every procurement evidence type the projection can offer, in the order it reports them.
     *
     * The projection iterates this list and looks each type's grant rule up in EVIDENCE_GRANT_RULES, so a
     * type added here without a rule fails loudly instead of being offered to nobody for ever, and a rule
     * for a type that is not here fails the same way.
     */
    public const PROCUREMENT_EVIDENCE_TYPES = [self::DISTRIBUTOR_TERMS, self::QUOTE_TERMS, self::QUOTE_QUALITY,
        self::PO_LINE_SOURCE, self::PO_OWNER_DECISION, self::PO_COMMITMENT, self::LANDED_COST_DOCUMENT,
        self::RECEIPT_PRICING_COST, self::RECEIPT_SOURCE_DOCUMENT, self::QC_INSPECTION_RECORD,
        self::LOT_HOLD_REASON, self::DISPATCH_HANDOVER, self::EXPENSE_EVIDENCE, self::COD_COLLECTION_RECEIPT];

    /**
     * The grant behind each evidence type: `[operation, source permissions, parent operations, owner only,
     * all permissions required]`. One row per type and operation, so this table says exactly what three
     * separate loops used to say.
     */
    private const EVIDENCE_GRANT_RULES = [
        self::DISTRIBUTOR_TERMS => [
            ['F14-API-034', ['PERM-05', 'F07-API-002'], []],
            ['F14-API-035', ['PERM-05', 'F07-API-002'], []],
            ['F14-API-036', ['PERM-05', 'F07-API-002'], ['F07-API-002']],
        ],
        self::QUOTE_TERMS => [
            ['F14-API-034', ['PERM-05', 'F07-API-007'], []],
            ['F14-API-035', ['PERM-05', 'F07-API-007'], []],
            ['F14-API-036', ['PERM-05', 'F07-API-007'], ['F07-API-007']],
        ],
        self::QUOTE_QUALITY => [
            ['F14-API-034', ['PERM-05', 'F07-API-007'], []],
            ['F14-API-035', ['PERM-05', 'F07-API-007'], []],
            ['F14-API-036', ['PERM-05', 'F07-API-007'], ['F07-API-007']],
        ],
        self::PO_LINE_SOURCE => [
            ['F14-API-034', ['PERM-06', 'F07-API-011'], []],
            ['F14-API-035', ['PERM-06', 'F07-API-011'], []],
            ['F14-API-036', ['PERM-06', 'F07-API-011'], ['F07-API-011']],
        ],
        self::PO_OWNER_DECISION => [
            ['F14-API-034', ['PERM-07', 'F07-API-011'], [], true],
            ['F14-API-035', ['PERM-07', 'F07-API-011'], [], true],
            ['F14-API-036', ['PERM-07', 'F07-API-011'], ['F07-API-011'], true],
        ],
        // Either source permission is sufficient within one active role;
        // currentPurchasingGrant keeps that OR from crossing role rows.
        self::PO_COMMITMENT => [
            ['F14-API-034', ['PERM-06', 'PERM-07'], []],
            ['F14-API-035', ['PERM-06', 'PERM-07'], []],
            ['F14-API-036', ['PERM-06', 'PERM-07'], ['F07-API-011']],
        ],
        // Landed cost evidence is staged by whoever may capture a cost and read
        // back by whoever may list costs; neither reuses the quote permissions.
        self::LANDED_COST_DOCUMENT => [
            ['F14-API-034', ['PERM-F07-LANDED-COST-WRITE', 'F07-API-018'], []],
            ['F14-API-035', ['PERM-F07-LANDED-COST-WRITE', 'F07-API-018'], []],
            ['F14-API-036', ['PERM-F07-LANDED-COST-WRITE', 'F07-API-018'], ['F07-API-018']],
        ],
        self::RECEIPT_PRICING_COST => [
            ['F14-API-034', ['PERM-F02-RECEIPT-PRICING-COST'], ['F02-API-032', 'F06-API-005'], true],
        ],
        self::RECEIPT_SOURCE_DOCUMENT => [
            ['F14-API-034', ['PERM-F06-EVIDENCE-STAGE', 'PERM-08'], ['F06-API-006'], false, true],
            ['F14-API-035', ['PERM-F06-EVIDENCE-READ', 'PERM-08'], ['F06-API-005'], false, true],
            ['F14-API-036', ['PERM-F06-EVIDENCE-READ', 'PERM-08'], ['F06-API-005'], false, true],
        ],
        self::QC_INSPECTION_RECORD => [
            ['F14-API-034', ['PERM-F06-EVIDENCE-STAGE', 'PERM-09'], ['F06-API-007'], false, true],
            ['F14-API-035', ['PERM-F06-EVIDENCE-READ', 'PERM-08'], ['F06-API-005'], false, true],
            ['F14-API-036', ['PERM-F06-EVIDENCE-READ', 'PERM-08'], ['F06-API-005'], false, true],
        ],
        // A hold reason is staged and read back, and is never offered as completion evidence.
        self::LOT_HOLD_REASON => [
            ['F14-API-034', ['PERM-F06-EVIDENCE-STAGE', 'PERM-09'], ['F06-API-008'], false, true],
            ['F14-API-035', ['PERM-F06-EVIDENCE-READ', 'PERM-08'], ['F06-API-002'], false, true],
        ],
        // The handover document F05-API-009 requires. Its source permission is the pick write permission, so the type
        // is offered to exactly the admins who can dispatch an order and to nobody else.
        // It sits here, after `lot_hold_reason`, because the projection reads this table in the order
        // PROCUREMENT_EVIDENCE_TYPES names and AdminSessionInventoryTest asserts the two orders agree.
        // Staged and read back, and no content rule: reading the bytes (036) needs a parent binding, and a handover
        // document's parent is the shipment that names it, which `parentReadOperation` and `boundParent` do not define
        // yet. Offering 036 here would put a type in the session's read list that the endpoint answers 404 for.
        self::DISPATCH_HANDOVER => [
            ['F14-API-034', ['PERM-F05-PICK-WRITE'], []],
            ['F14-API-035', ['PERM-F05-PICK-WRITE'], []],
        ],
        // The receipt F11-API-006 and 008 require. Staging only: the cost screens show the figure and the document id,
        // not the document, so 035 and 036 are deliberately absent and the type is never offered for either.
        self::EXPENSE_EVIDENCE => [
            ['F14-API-034', ['PERM-19'], []],
        ],
        // The receipt F08-API-006 requires. Staging only and by the collection write's own permission: the COD screen
        // shows the receipt's id, never the document, so 035 and 036 are deliberately absent and the type is never
        // offered for either. Without this row the projection fails loudly, which is the guard that caught the type
        // being absent from every list in the first place (#335).
        self::COD_COLLECTION_RECEIPT => [
            ['F14-API-034', ['PERM-15'], []],
        ],
    ];

    /** The stage-A catalogue operations the session projection splits into reads and writes. */
    private const CATALOG_STAGE_A_READ = ['F02-API-007', 'F02-API-008', 'F02-API-011', 'F02-API-012'];

    private const CATALOG_STAGE_A_WRITE = ['F02-API-009', 'F02-API-010', 'F02-API-013', 'F02-API-014'];

    /** F04-API-010/011: the owner reads every order. */
    private const ORDER_READ = ['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'];

    /** F04-API-020/021/022: confirming, reading a screenshot, recording cash. */
    private const ORDER_OWNER = ['PERM-F04-ORDER-OWNER', 'F04-API-012', 'F04-API-020', 'F04-API-021', 'F04-API-022'];

    private const CATALOG_STAGE_B_WRITE = ['F02-API-018', 'F02-API-020', 'F02-API-021', 'F14-API-022'];

    /** F14-API-039/040: the delivery areas he switches on. */
    private const DELIVERY_COVERAGE = ['PERM-F03-DELIVERY-READ', 'PERM-F03-DELIVERY-WRITE', 'F14-API-039', 'F14-API-040'];

    /** F14-API-041/042: the storefront text he writes, cash on delivery included. */
    private const STOREFRONT_TEXT = ['PERM-F03-STOREFRONT-TEXT-READ', 'PERM-F03-STOREFRONT-TEXT-WRITE',
        'F14-API-041', 'F14-API-042'];

    public const CATALOG_PRICING = ['PERM-F02-CATALOG-PRICE', 'F02-API-031', 'PERM-F02-RECEIPT-PRICING-COST', 'F02-API-032'];

    /**
     * Publishing a product, which is the owner's own act: the draft -> review -> published edge is the
     * one that puts something in front of a buyer, and no other account may take it (DG-01).
     *
     * bootstrap() merges it and the grant migration names the same constant, so a fresh install and an
     * owner that predates the operations get the same codes.
     */
    public const PUBLISHING = ['F02-API-015', 'F02-API-016'];

    /**
     * Picking, packing and dispatch: the physical side of a sale.
     *
     * The operation rows for F05 name `PERM-13`. This is the code that permission denotes in this codebase, named the
     * way every other feature's permissions are, so the operation index and the code point at one permission rather
     * than at two identifiers for the same thing. The operation ids are here as well because a role has to carry both
     * the operation it calls and the permission behind it, and a fresh install and an existing owner must get the
     * same list.
     */
    /**
     * The admin identity surface the owner carries: the panel's own login-adjacent operations.
     *
     * The three pre-authentication operations are not here and cannot be: `F14-API-001` login, `F14-API-028` activate
     * and `F14-API-031` recovery run before there is an admin identity to grant anything to, and the contract flags them
     * public, which is why they appear in neither this constant nor the ungranted list. Everything else in the surface
     * is the owner's own act, like publishing, and a freshly provisioned owner gets these from bootstrap() while the
     * grant migration applies the same constant to an owner that already exists.
     *
     * These ids are bookkeeping for the grant checker, not the enforcement: what actually decides access is owner
     * identity plus `PERM-21` (or `PERM-20` for audit) in `AdminIdentityController`.
     */
    public const OWNER_ADMIN_DIRECTORY = ['F14-API-010', 'F14-API-012'];

    /**
     * The daily security review, which the owner performs himself: DEP-038 names him as the reviewer and the
     * only escalation recipient. The operations sit with PERM-20, the audit scope he already holds.
     */
    public const OWNER_SECURITY_REVIEW = ['F14-API-018', 'F14-API-019', 'F14-API-020', 'F14-API-021'];

    /**
     * The role permission writer, F14-API-044.
     *
     * It changes what somebody can do, so it sits with the `PERM-21` owner scope he already holds and needs
     * fresh MFA. `bootstrap()` merges this into a fresh owner role and the grant migration applies the same
     * constant to an owner that predates the operation, so the two paths cannot drift.
     */
    public const OWNER_ROLE_CODES = ['F14-API-044'];

    public const ADMIN_IDENTITY = [
        'F14-API-002',
        'F14-API-003',
        'F14-API-004',
        'F14-API-005',
        'F14-API-006',
        'F14-API-007',
        'F14-API-008',
        'F14-API-009',
        'F14-API-011',
        'F14-API-014',
        'F14-API-015',
        'F14-API-025',
        'F14-API-026',
        'F14-API-027',
        'F14-API-029',
        'F14-API-030',
        'F14-API-032',
        'F14-API-033',
    ];

    /**
     * Cash on delivery: the collection record the panel writes and reads.
     *
     * `PERM-15` and `PERM-16` are the codes the operation rows name, and the owner carries them for the same reason he
     * carries the picking codes: recording what a courier brought back is his own act, not a staff screen.
     */
    public const COD = ['PERM-15', 'PERM-16', 'F08-API-004', 'F08-API-005', 'F08-API-006'];

    /** The single-owner PO approval exception, with the existing approval capability. */
    public const OWNER_PO_APPROVAL = ['PERM-07', 'F07-API-015', 'PERM-F07-OWNER-AUTHORED-APPROVAL'];

    /** Receipt intake and its dashboard/evidence prerequisites, without QC or inventory controls. */
    public const OWNER_RECEIPT_INTAKE = ['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
        'F06-API-004', 'F06-API-005', 'F06-API-006', 'F06-API-023', 'F14-API-034'];

    public const OWNER_QC_RELEASE = ['PERM-09', 'F06-API-007', 'PERM-F06-OWNER-RELEASE'];

    /**
     * The inventory reads the owner holds: the lots list and a lot, which carry the balances, the movement
     * ledger that says why a balance changed, and the per-SKU total across lots.
     *
     * Reads only - nothing here lets him write inventory. The reviewer's call under the owner's policy: he
     * asked to see why a quantity changed, the lots reads are the other half of that question, and a
     * movement list whose lots list answers 403 would be a screen with a hole in it. F06-API-003 has no
     * route until this slice; the other two exist and `PurchasingAuthorization` refused them to him.
     *
     * F06-API-025 answers the second gap in the list the assistant itself gave him on 2026-12-14
     * (`chatevent-01M9RSABGV0000000000000000`): no screen said what one SKU holds across its lots. It is the
     * same balances the lot read states, summed, so it needs no new permission and no write. He has not asked
     * for it in his own words and has not approved it: the agent settled the question under his arrangement of
     * 2026-12-12 16:04 (`ingressevent-01M9N92WSFVJ5N79B3Y60XBWA3`), the reviewer gates the code, and he hears
     * about the screen in the report and can refuse it then.
     */
    public const OWNER_INVENTORY_READ = ['F06-API-001', 'F06-API-002', 'F06-API-003', 'F06-API-025'];

    /**
     * Lifting a protective hold, which the owner does himself.
     *
     * His answer of 2026-12-14 (message ingressevent-01M9RSMQGGNVQFXF01GXBJ6FHT) is the authority: no second
     * person is required, and the audit row says who did it, when and why. The constant names only the operation:
     * `PERM-09`, the permission the contract names, is already in the owner role through OWNER_QC_RELEASE, and
     * bootstrap() concatenates rather than deduplicates, so naming it twice would put it in the role row twice.
     * The operation is a write, so it is its own constant rather than part of OWNER_INVENTORY_READ, which is
     * reads only.
     */
    public const OWNER_LOT_UNBLOCK = ['F06-API-009'];

    /**
     * The cost records the reports are built from: shipment costs and operating expenses.
     *
     * `PERM-19` is the code the four operation rows name. The four report reads (`F11-API-001` to `004`) are deliberately
     * absent: two of their inputs do not exist yet - there is no `payments` table because F08-API-001..003 wait on
     * DEP-006, and no delivery attempts because F05-API-013 is not built - so nothing routes them and nothing grants
     * them.
     */
    public const REPORTING = ['PERM-19', 'F11-API-005', 'F11-API-006', 'F11-API-007', 'F11-API-008'];

    public const PICKING = ['PERM-F05-PICK-READ', 'PERM-F05-PICK-WRITE',
        'F05-API-001', 'F05-API-002', 'F05-API-003', 'F05-API-004', 'F05-API-005', 'F05-API-006',
        'F05-API-007', 'F05-API-008', 'F05-API-009', 'F05-API-010', 'F05-API-011'];

    /**
     * The distributor register and the bundle drafts, the two admin surfaces a shipped screen calls.
     *
     * A freshly provisioned owner gets these from bootstrap(), and the grant migration names this same
     * constant for an owner that already exists, so the install path and the upgrade path cannot drift
     * apart. Both halves are needed: migrations run before the owner is provisioned on a new install,
     * so a migration alone would leave a new shop refusing the owner on both surfaces.
     */
    public const REGISTER_AND_BUNDLE = [
        'PERM-05', 'F07-API-001', 'F07-API-002', 'F07-API-003', 'F07-API-004',
        'PERM-F10-BUNDLE-DRAFT-READ', 'F10-API-008', 'F10-API-009',
        'PERM-F10-BUNDLE-DRAFT-WRITE', 'F10-API-010', 'F10-API-011',
    ];

    /** F14-API-037/038: the tax rate he sets. */
    private const TAX_SETTING = ['PERM-F14-TAX-SETTING-READ', 'PERM-F14-TAX-SETTING-WRITE', 'F14-API-037', 'F14-API-038'];

    /**
     * The purchasing operations the projection reports as reads. Everything else in
     * PURCHASING_SOURCE_PERMISSIONS is a write, except the one held fail-closed below.
     */
    private const PURCHASING_READ = ['F06-API-001', 'F06-API-002', 'F06-API-003', 'F06-API-004', 'F06-API-005',
        'F06-API-023', 'F06-API-025', 'F06-API-010', 'F06-API-011', 'F06-API-016', 'F06-API-017',
        'F07-API-001', 'F07-API-002', 'F07-API-006', 'F07-API-007', 'F07-API-009',
        'F07-API-010', 'F07-API-011', 'F07-API-018', 'F10-API-008', 'F10-API-009',
        'F14-API-016', 'F14-API-017', 'F14-API-035', 'F14-API-036', 'F14-API-037',
        'F05-API-001', 'F05-API-002', 'F05-API-010', 'F05-API-011',
        // The two cost lists. A read that is missing here lands in the write
        // branch below and the panel is offered a record button instead of a list.
        'F11-API-005', 'F11-API-007'];

    /** Owner disposition 2026-12-11 defers F06-API-008, so it is granted but never projected. */
    private const PURCHASING_SKIPPED = ['F06-API-008'];

    private const PURCHASING_SOURCE_PERMISSIONS = [
        'F06-API-001' => ['PERM-08'],
        'F06-API-002' => ['PERM-08'],
        'F06-API-003' => ['PERM-08'],
        'F06-API-004' => ['PERM-08'],
        'F06-API-005' => ['PERM-08'],
        'F06-API-006' => ['PERM-08'],
        'F06-API-007' => ['PERM-09'],
        'F06-API-008' => ['PERM-09'],
        'F06-API-009' => ['PERM-09'],
        'F06-API-023' => ['PERM-F06-RECEIVING-PO-READ'],
        'F06-API-025' => ['PERM-08'],
        'F06-API-010' => ['PERM-F06-COUNT-READ'],
        'F06-API-011' => ['PERM-F06-COUNT-READ'],
        'F06-API-012' => ['PERM-10'],
        'F06-API-013' => ['PERM-10', 'PERM-11'],
        'F06-API-014' => ['PERM-10'],
        'F06-API-015' => ['PERM-11'],
        'F06-API-016' => ['PERM-F06-COUNT-READ'],
        'F06-API-017' => ['PERM-F06-COUNT-READ'],
        'F06-API-018' => ['PERM-10'],
        'F06-API-019' => ['PERM-11'],
        'F06-API-020' => ['PERM-11'],
        'F06-API-021' => ['PERM-10'],
        'F06-API-022' => ['PERM-11'],
        'F07-API-001' => ['PERM-05', 'PERM-06'],
        'F07-API-002' => ['PERM-05', 'PERM-06'],
        'F07-API-003' => ['PERM-05'],
        'F07-API-004' => ['PERM-05'],
        'F07-API-006' => ['PERM-05'],
        'F07-API-007' => ['PERM-05'],
        'F07-API-008' => ['PERM-05'],
        'F07-API-009' => ['PERM-05'],
        'F14-API-034' => ['PERM-05'],
        'F14-API-035' => ['PERM-05'],
        'F14-API-036' => ['PERM-05'],
        'F07-API-010' => ['PERM-06', 'PERM-07'],
        'F07-API-011' => ['PERM-06', 'PERM-07'],
        'F07-API-012' => ['PERM-06'],
        'F07-API-013' => ['PERM-06'],
        'F07-API-014' => ['PERM-06'],
        'F07-API-015' => ['PERM-07'],
        'F07-API-016' => ['PERM-07'],
        'F07-API-017' => ['PERM-06', 'PERM-07'],
        'F07-API-018' => ['PERM-F07-LANDED-COST-READ'],
        'F07-API-019' => ['PERM-F07-LANDED-COST-WRITE'],
        'F10-API-008' => ['PERM-F10-BUNDLE-DRAFT-READ'],
        'F10-API-009' => ['PERM-F10-BUNDLE-DRAFT-READ'],
        'F10-API-010' => ['PERM-F10-BUNDLE-DRAFT-WRITE'],
        'F10-API-011' => ['PERM-F10-BUNDLE-DRAFT-WRITE'],
        'F14-API-037' => ['PERM-F14-TAX-SETTING-READ'],
        'F14-API-038' => ['PERM-F14-TAX-SETTING-WRITE'],
        'F14-API-016' => ['PERM-06', 'PERM-07'],
        'F14-API-017' => ['PERM-06', 'PERM-07'],
        'F05-API-001' => ['PERM-F05-PICK-READ'],
        'F05-API-002' => ['PERM-F05-PICK-READ'],
        'F05-API-003' => ['PERM-F05-PICK-WRITE'],
        'F05-API-004' => ['PERM-F05-PICK-WRITE'],
        'F05-API-005' => ['PERM-F05-PICK-WRITE'],
        'F05-API-006' => ['PERM-F05-PICK-WRITE'],
        'F05-API-007' => ['PERM-F05-PICK-WRITE'],
        'F05-API-008' => ['PERM-F05-PICK-WRITE'],
        'F05-API-009' => ['PERM-F05-PICK-WRITE'],
        // The shipment read side, on the permission the pick read already uses. A code the role holds but this map
        // does not list is never evaluated, and one that is evaluated but absent from the read list above is
        // projected as a write: either way the screen that gates on it is unreachable.
        'F05-API-010' => ['PERM-F05-PICK-READ'],
        'F05-API-011' => ['PERM-F05-PICK-READ'],
        'F11-API-005' => ['PERM-19'],
        'F11-API-006' => ['PERM-19'],
        'F11-API-007' => ['PERM-19'],
        'F11-API-008' => ['PERM-19'],
    ];

    public const COOKIE = '__Host-dental-admin';

    public const CSRF = '__Host-dental-admin-csrf';

    /**
     * The synthetic-profile guard, for the work that may only ever touch the isolated test database.
     *
     * A test run, admin identity on, and a MySQL connection that is provably the test database rather than a real one.
     * Its job is to stop a test run from writing to a live database, and a deployment can never satisfy it. Callers are
     * the console commands that reset or repair data, and the migrations that seed grants: they run in the test runner
     * and nowhere else, and they must keep refusing everywhere else.
     */
    public function ensureSynthetic(): void
    {
        abort_unless(app()->environment('testing') && config('admin_identity.enabled')
            && DB::getDriverName() === 'mysql' && DB::getDatabaseName() === 'dental_shop_test'
            && config('database.connections.mysql.database') === 'dental_shop_test'
            && config('database.connections.mysql.host') === '127.0.0.1'
            && (
                (config('admin_identity.owner_preview') !== true
                    && (int) config('database.connections.mysql.port') === (int) env('DENTAL_MYSQL_TEST_PORT', 3308)
                    && config('database.connections.mysql.username') === 'dental_test'
                    && config('database.connections.mysql.password') === 'synthetic-local-test'
                    && ! config('database.connections.mysql.unix_socket'))
                || (config('admin_identity.owner_preview') === true
                    && (int) config('database.connections.mysql.port') === 3309
                    && config('database.connections.mysql.username') === 'dental_preview'
                    && is_string(config('database.connections.mysql.password'))
                    && preg_match('/\A[0-9a-f]{64}\z/', config('database.connections.mysql.password'))
                    && ! config('database.connections.mysql.unix_socket'))
            )
            && ! config('database.connections.mysql.url'), 404);
    }

    /**
     * The one place that decides whether an admin request may be served in this environment.
     *
     * Under the test runner it is exactly the synthetic-profile guard above, because a test run must not reach a real
     * database and nothing changes about that.
     *
     * Anywhere else the precondition is the real one: the admin surface is configured, and an owner has actually been
     * seeded. A deployment with no owner has no panel to serve, and answering 404 is the same "absent" answer the rest
     * of the identity layer gives rather than a 500 that says a table is missing.
     *
     * Sign-in is exempt, and says so where the exemption lives (`AuditIdentityFailures::PRE_OWNER`): it is the operation
     * that exists before there is an owner, so an owner precondition here would make the panel impossible to enter.
     */
    public function ensureReachable(): void
    {
        if (app()->environment('testing')) {
            $this->ensureSynthetic();

            return;
        }
        abort_unless((bool) config('admin_identity.enabled'), 404);
        $seeded = false;
        try {
            $seeded = DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id') !== null;
        } catch (\Throwable) {
            // No owner table at all is not an owner: the surface has nothing to serve.
            $seeded = false;
        }
        abort_unless($seeded, 404);
    }

    public static function totpForStep(string $seed, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $seed, true);
        $offset = ord($hash[19]) & 15;
        $number = (unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1000000;

        return sprintf('%06d', $number);
    }

    public function secret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function digest(string $purpose, string $value): string
    {
        $key = (string) config('app.key');
        abort_if($key === '', 503);

        return hash_hmac('sha256', $purpose."\0".$value, $key, true);
    }

    public function password(string $password): string
    {
        $length = mb_strlen($password);
        $path = config('admin_identity.blocklist_path');
        $contents = is_string($path) && is_readable($path) ? @file_get_contents($path) : false;
        abort_unless(is_string($contents) && hash_equals(
            'a5b8b74b66c0ed54d90098285cb0dbe02217ae41d7c91f0c57cf4a761e14521a',
            hash('sha256', $contents),
        ), 503);
        $digest = hash('sha256', mb_strtolower($password, 'UTF-8'));
        if ($length < 15 || $length > 128 || str_contains($password, "\0")
            || in_array($digest, explode("\n", $contents), true)) {
            throw ValidationException::withMessages(['password' => [__('api.ADMIN_PASSWORD_POLICY')]]);
        }

        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public function validPassword(?stdClass $user, string $password): bool
    {
        // An Argon2id sentinel keeps unknown-account verification on the same algorithm.
        $hash = $user?->password_hash ?? '$argon2id$v=19$m=65536,t=4,p=1$YS9KbTZPbUE2S3FHWjlMXw$NLhpFI7FLGkqHuBagqfjcsO6NKh3zaOgmiYd9db6V6w';
        $matches = password_verify($password, $hash);

        return $matches && $user?->status === 'active' && $user->password_hash !== null;
    }

    public function owner(stdClass $user): bool
    {
        return DB::table('admin_owner_bootstrap')->where('owner_id', $user->id)->exists()
            && DB::table('admin_role_assignments as a')->join('admin_roles as r', 'r.id', '=', 'a.role_id')
                ->where('a.admin_user_id', $user->id)->whereNull('a.revoked_at')->where('r.code', 'owner')->exists();
    }

    public function currentOwner(stdClass $user): bool
    {
        $marker = DB::table('admin_owner_bootstrap')->where('owner_id', $user->id)->lockForUpdate()->first();
        if (! $marker) {
            return false;
        }
        $roles = DB::table('admin_role_assignments as a')->join('admin_roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.admin_user_id', $user->id)->whereNull('a.revoked_at')->orderBy('r.id')->get(['r.id', 'r.code']);
        foreach ($roles as $candidate) {
            $role = DB::table('admin_roles')->where('id', $candidate->id)->lockForUpdate()->first();
            $assignment = DB::table('admin_role_assignments')->where('admin_user_id', $user->id)->where('role_id', $candidate->id)->whereNull('revoked_at')->lockForUpdate()->first();
            if ($role && $assignment && $role->code === 'owner') {
                return true;
            }
        }

        return false;
    }

    public function ownerPermission(stdClass $user, string $permission): bool
    {
        return $this->owner($user) && DB::table('admin_roles')->where('code', 'owner')
            ->whereJsonContains('permission_codes', $permission)->exists();
    }

    /** Lock the current admin principal row before its session and grants. */
    public function lockedCurrentUser(stdClass $observedSession): ?stdClass
    {
        if ($observedSession->stage === 'transport') {
            return null;
        }

        $user = DB::table('admin_users')->where('id', $observedSession->admin_user_id)->lockForUpdate()->first();
        if (! $user || $user->status !== 'active' || $user->password_hash === null
            || (string) $user->auth_version !== (string) $observedSession->auth_version) {
            return null;
        }

        return $user;
    }

    /** Current locking reads prevent a transaction's earlier RR snapshot from authorizing a revoked grant. */
    public function currentOwnerPermission(stdClass $user, string $permission): bool
    {
        $marker = DB::table('admin_owner_bootstrap')->where('owner_id', $user->id)->lockForUpdate()->first();
        if (! $marker) {
            return false;
        }

        $role = DB::table('admin_roles')->where('code', 'owner')->lockForUpdate()->first();
        if (! $role) {
            return false;
        }

        $assignment = DB::table('admin_role_assignments')->where('admin_user_id', $user->id)
            ->where('role_id', $role->id)->whereNull('revoked_at')->lockForUpdate()->first();
        if (! $assignment) {
            return false;
        }

        $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);

        return is_array($codes) && in_array($permission, $codes, true);
    }

    /** The operation code is an explicit grant; role names never imply it. */
    public function currentPurchasingGrant(stdClass $user, string $operation, ?array $sourcePermissions = null,
        array $requiredOperations = [], bool $ownerOnly = false, bool $requireAllPermissions = false): bool
    {
        $required = $sourcePermissions ?? (self::PURCHASING_SOURCE_PERMISSIONS[$operation] ?? null);
        if ($required === null) {
            return false;
        }

        // Resolve candidate IDs, then use current reads in role-ID order so
        // grant checks follow the same role -> assignment lock direction.
        $roleIds = DB::table('admin_role_assignments')->where('admin_user_id', $user->id)
            ->whereNull('revoked_at')->orderBy('role_id')->pluck('role_id');

        $roles = [];
        foreach ($roleIds as $roleId) {
            $role = DB::table('admin_roles')->where('id', $roleId)->lockForUpdate()->first();
            if ($role) {
                $roles[(string) $roleId] = $role;
            }
        }
        $assignments = $roleIds->isEmpty() ? collect() : DB::table('admin_role_assignments')
            ->where('admin_user_id', $user->id)->whereIn('role_id', $roleIds)->whereNull('revoked_at')
            ->orderBy('role_id')->lockForUpdate()->get()->keyBy(fn ($row) => (string) $row->role_id);
        $locked = [];
        foreach ($roleIds as $roleId) {
            $role = $roles[(string) $roleId] ?? null;
            if ($role && $assignments->has((string) $roleId)) {
                $locked[] = [$role, json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR)];
            }
        }
        $ownerMarker = null;
        if ($ownerOnly || in_array('PERM-07', $required, true)) {
            $ownerMarker = DB::table('admin_owner_bootstrap')->where('owner_id', $user->id)->lockForUpdate()->exists();
        }
        foreach ($locked as [$role, $codes]) {
            if (! is_array($codes) || ! in_array($operation, $codes, true)
                || ! collect($requiredOperations)->every(fn (string $requiredOperation): bool => in_array($requiredOperation, $codes, true))) {
                continue;
            }
            $sourceAllowed = $requireAllPermissions
                ? collect($required)->every(fn (string $permission): bool => in_array($permission, $codes, true)
                    && ($permission !== 'PERM-07' || ($role->code === 'owner' && $ownerMarker)))
                : false;
            foreach ($required as $permission) {
                if ($requireAllPermissions) {
                    break;
                }
                if (! in_array($permission, $codes, true)) {
                    continue;
                }
                if ($permission === 'PERM-07' && ($role->code !== 'owner' || ! $ownerMarker)) {
                    continue;
                }
                $sourceAllowed = true;
                break;
            }
            if ($sourceAllowed && (! $ownerOnly || ($role->code === 'owner' && $ownerMarker))) {
                return true;
            }
        }

        return false;
    }

    /** UI projection is advisory; every request repeats the locked grant check. */
    public function purchasingProjection(stdClass $user, stdClass $session): array
    {
        $read = [];
        $write = [];
        $mfaValid = $this->proof($session, 'mfa');
        if ($session->stage === 'active') {
            foreach (self::PURCHASING_SOURCE_PERMISSIONS as $operation => $required) {
                $financeClass = in_array($operation, ['F07-API-006', 'F07-API-007', 'F07-API-008', 'F07-API-009',
                    'F07-API-010', 'F07-API-011', 'F07-API-012', 'F07-API-013', 'F07-API-014',
                    'F07-API-015', 'F07-API-016', 'F07-API-017', 'F07-API-018', 'F07-API-019',
                    'F10-API-008', 'F10-API-009', 'F10-API-010', 'F10-API-011',
                    'F11-API-005', 'F11-API-006', 'F11-API-007', 'F11-API-008',
                    'F14-API-016', 'F14-API-017', 'F14-API-034', 'F14-API-035', 'F14-API-036'], true);
                if ($financeClass && ! $mfaValid) {
                    continue;
                }
                $mfaRequired = $user->mfa_initialized_at !== null || $this->owner($user);
                if (! $financeClass && $mfaRequired && ! $mfaValid) {
                    continue;
                }
                $granted = DB::table('admin_role_assignments as assignment')
                    ->join('admin_roles as role', 'role.id', '=', 'assignment.role_id')
                    ->where('assignment.admin_user_id', $user->id)->whereNull('assignment.revoked_at')
                    ->whereRaw('JSON_CONTAINS(role.permission_codes, JSON_QUOTE(?))', [$operation])
                    ->get(['role.code', 'role.permission_codes'])->contains(function (stdClass $role) use ($required, $operation, $user): bool {
                        $codes = json_decode($role->permission_codes, true);
                        if (! is_array($codes) || ! in_array($operation, $codes, true)) {
                            return false;
                        }
                        foreach ($required as $permission) {
                            if (! in_array($permission, $codes, true)) {
                                continue;
                            }
                            if ($permission === 'PERM-07' && ($role->code !== 'owner' || ! $this->owner($user))) {
                                continue;
                            }

                            return true;
                        }

                        return false;
                    });
                if ($granted) {
                    if (in_array($operation, self::PURCHASING_READ, true)) {
                        $read[] = $operation;
                    } elseif (in_array($operation, self::PURCHASING_SKIPPED, true)) {
                        // Owner disposition 2026-12-11 defers the success path;
                        // retain the route/permission registry but do not project it as usable.
                    } else {
                        $write[] = $operation;
                    }
                }
            }
        }

        $receivingRead = array_values(array_intersect($read, ['F06-API-001', 'F06-API-002', 'F06-API-003', 'F06-API-004', 'F06-API-005', 'F06-API-023', 'F06-API-025']));
        $receivingWrite = array_values(array_intersect($write, ['F06-API-006', 'F06-API-007']));

        $countOperations = ['F06-API-010', 'F06-API-011', 'F06-API-012', 'F06-API-013', 'F06-API-014',
            'F06-API-015', 'F06-API-016', 'F06-API-017', 'F06-API-018', 'F06-API-019', 'F06-API-020',
            'F06-API-021', 'F06-API-022'];

        return ['read_operations' => $read, 'write_operations' => $write,
            'procurement_evidence_types' => $this->procurementEvidenceProjection($user, $mfaValid),
            'receiving_access' => ['read_operations' => $receivingRead, 'write_operations' => $receivingWrite,
                'evidence_read_types' => [],
                'can_release' => in_array('F06-API-007', $receivingWrite, true)
                    && $this->ownerPermission($user, 'PERM-F06-OWNER-RELEASE')],
            'count_access' => [
                'read_operations' => array_values(array_intersect($read, $countOperations)),
                'write_operations' => array_values(array_intersect($write, $countOperations)),
            ],
            'landed_cost_access' => [
                'read_operations' => array_values(array_intersect($read, ['F07-API-018'])),
                'write_operations' => array_values(array_intersect($write, ['F07-API-019'])),
            ],
            'bundle_access' => [
                'read_operations' => array_values(array_intersect($read, ['F10-API-008', 'F10-API-009'])),
                'write_operations' => array_values(array_intersect($write, ['F10-API-010', 'F10-API-011'])),
            ],
            'tax_setting_access' => [
                'read_operations' => array_values(array_intersect($read, ['F14-API-037'])),
                'write_operations' => array_values(array_intersect($write, ['F14-API-038'])),
            ],
            // The two cost screens read and record what the shop spent. The
            // four report reads (F11-API-001 to 004) are not here because they
            // are not built: a key for a screen that does not exist is an
            // invitation to build one behind a permission nobody granted.
            'reporting_access' => [
                'read_operations' => array_values(array_intersect($read, ['F11-API-005', 'F11-API-007'])),
                'write_operations' => array_values(array_intersect($write, ['F11-API-006', 'F11-API-008'])),
            ]];
    }

    private function procurementEvidenceProjection(stdClass $user, bool $mfaValid): array
    {
        $result = ['F14-API-034' => [], 'F14-API-035' => [], 'F14-API-036' => []];
        if (! $mfaValid) {
            return $result;
        }
        foreach (self::PROCUREMENT_EVIDENCE_TYPES as $type) {
            $rules = self::EVIDENCE_GRANT_RULES[$type] ?? null;
            if ($rules === null) {
                // A type with no rule would be offered to nobody and nothing would fail. Say so instead.
                throw new RuntimeException('No grant rule for procurement evidence type '.$type.'.');
            }
            foreach ($rules as $rule) {
                if (! array_key_exists($rule[0], $result)) {
                    throw new RuntimeException('Evidence type '.$type.' names unknown operation '.$rule[0].'.');
                }
                if ($this->currentPurchasingGrant($user, $rule[0], $rule[1], $rule[2], $rule[3] ?? false, $rule[4] ?? false)) {
                    $result[$rule[0]][] = $type;
                }
            }
        }
        foreach (array_keys(self::EVIDENCE_GRANT_RULES) as $type) {
            if (! in_array($type, self::PROCUREMENT_EVIDENCE_TYPES, true)) {
                throw new RuntimeException('Evidence type '.$type.' has a rule but is not in the known list.');
            }
        }

        return $result;
    }

    /**
     * Create the first owner.
     *
     * This is the one write that has to work on a real deployment, so the guard lives here rather than in the command
     * that calls it: under the test runner it is the synthetic-profile guard, and anywhere else the precondition is a
     * configured admin surface pointed at something that is not the test database. A live owner provisioned into a test
     * schema, or a test owner into a live one, is the mistake this refuses, and every caller inherits the refusal.
     */
    public function bootstrap(string $username, string $name, string $password): void
    {
        if (app()->environment('testing')) {
            $this->ensureSynthetic();
        } else {
            if (! config('admin_identity.enabled')) {
                throw new RuntimeException('Admin identity is not configured, so there is no panel to provision an owner for.');
            }
            if (DB::getDatabaseName() === 'dental_shop_test') {
                throw new RuntimeException('Refusing to provision an owner into the test database outside the test runner.');
            }
        }
        if (trim($username) !== $username || trim($name) === '' || mb_strlen($name) > 150
            || ! preg_match('/\A[a-zA-Z0-9_.-]{1,120}\z/', $username)) {
            throw ValidationException::withMessages(['username' => ['Invalid username or display name.']]);
        }
        $hash = $this->password($password);
        DB::transaction(function () use ($username, $name, $hash): void {
            // The message matters: both callers print the refusal's own sentence, and an abort with no message gave an
            // unattended run a blank line where the operator needed to know the command to use next.
            abort_if(DB::table('admin_owner_bootstrap')->exists()
                || DB::table('admin_roles')->where('code', 'owner')->exists(),
                409, 'An owner already exists; use identity:reset-owner in the synthetic environment to replace it.');
            $timestamps = ['created_at' => now(), 'updated_at' => now()];
            $id = DB::table('admin_users')->insertGetId($timestamps + [
                'username' => $username, 'display_name' => $name, 'status' => 'active', 'password_hash' => $hash,
            ]);
            DB::table('admin_owner_bootstrap')->insert(['marker' => 1, 'owner_id' => $id, 'created_at' => now()]);
            $role = DB::table('admin_roles')->insertGetId($timestamps + [
                'code' => 'owner', 'name' => 'Owner', 'permission_codes' => json_encode(array_merge(['PERM-21', 'PERM-20'], array_map(
                    static fn (int $operation): string => sprintf('F02-API-%03d', $operation), range(7, 14),
                ), Schema::hasTable('document_evidence') ? self::CATALOG_STAGE_B_READ : [],
                    Schema::hasTable('document_evidence') ? self::CATALOG_STAGE_B_WRITE : [],
                    Schema::hasTable('orders') ? self::ORDER_READ : [],
                    Schema::hasTable('orders') ? self::ORDER_OWNER : [],
                    Schema::hasTable('delivery_regions') ? self::DELIVERY_COVERAGE : [],
                    Schema::hasTable('storefront_texts') ? self::STOREFRONT_TEXT : [],
                    Schema::hasTable('admin_settings') ? self::TAX_SETTING : [],
                    Schema::hasTable('receipt_pricing_costs') ? self::CATALOG_PRICING : [],
                    Schema::hasTable('distributors') && Schema::hasTable('bundles') ? self::REGISTER_AND_BUNDLE : [],
                    Schema::hasColumn('skus', 'publication_status') ? self::PUBLISHING : [],
                    Schema::hasTable('picks') ? self::PICKING : [],
                    self::ADMIN_IDENTITY,
                    self::OWNER_ADMIN_DIRECTORY,
                    self::OWNER_ROLE_CODES,
                    self::OWNER_INVENTORY_READ,
                    self::OWNER_LOT_UNBLOCK,
                    Schema::hasTable('security_reviews') ? self::OWNER_SECURITY_REVIEW : [],
                    Schema::hasTable('cod_collections') ? self::COD : [],
                    Schema::hasTable('shipment_costs') ? self::REPORTING : [],
                    Schema::hasTable('purchase_orders') ? self::OWNER_PO_APPROVAL : [],
                    Schema::hasTable('goods_receipts') ? self::OWNER_RECEIPT_INTAKE : [],
                    Schema::hasTable('qc_records') ? self::OWNER_QC_RELEASE : [])),
            ]);
            DB::table('admin_role_assignments')->insert($timestamps + [
                'admin_user_id' => $id, 'role_id' => $role, 'assigned_by' => $id, 'assigned_at' => now(),
            ]);
            $this->audit('owner_provisioned', null, (string) $id);
        });
    }

    /**
     * Replace the seeded owner with a new one he controls.
     *
     * The old account is disabled rather than deleted: its audit trail, sessions
     * and role assignment history stay where they are, and nothing that points at
     * it breaks. The owner role itself is reused, so a role that has grown
     * permission codes over time keeps them.
     */
    public function resetOwner(string $username, string $name, string $password): void
    {
        $this->ensureSynthetic();
        if (trim($username) !== $username || trim($name) === '' || mb_strlen($name) > 150
            || ! preg_match('/\A[a-zA-Z0-9_.-]{1,120}\z/', $username)) {
            throw ValidationException::withMessages(['username' => ['Invalid username or display name.']]);
        }
        $hash = $this->password($password);
        DB::transaction(function () use ($username, $name, $hash): void {
            $bootstrap = DB::table('admin_owner_bootstrap')->where('marker', 1)->lockForUpdate()->first();
            abort_if($bootstrap === null, 404, 'No seeded owner exists yet; provision one first.');
            $previousId = (string) $bootstrap->owner_id;
            // The audit row needs the actor as a row, not an id; the previous
            // owner is who the reset is recorded against.
            $previousOwner = DB::table('admin_users')->where('id', $previousId)->first();
            abort_if(DB::table('admin_users')->where('username', $username)->where('id', '!=', $previousId)->exists(),
                409, 'That username is already taken.');
            $role = DB::table('admin_roles')->where('code', 'owner')->lockForUpdate()->first();
            abort_if($role === null, 409, 'The owner role is missing, so a replacement owner cannot be assigned.');
            $now = now();

            DB::table('admin_sessions')->where('admin_user_id', $previousId)->whereNull('revoked_at')
                ->update(['revoked_at' => $now]);
            DB::table('admin_role_assignments')->where('admin_user_id', $previousId)->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'revoked_by' => $previousId]);
            DB::table('admin_users')->where('id', $previousId)->update(['status' => 'disabled',
                'auth_version' => DB::raw('auth_version + 1'), 'updated_at' => $now]);

            $id = DB::table('admin_users')->insertGetId(['created_at' => $now, 'updated_at' => $now,
                'username' => $username, 'display_name' => $name, 'password_hash' => $hash,
                'status' => 'active', 'version' => 1, 'auth_version' => 1]);
            DB::table('admin_role_assignments')->insert(['admin_user_id' => $id, 'role_id' => $role->id,
                'assigned_by' => $id, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('admin_owner_bootstrap')->where('marker', 1)->update(['owner_id' => $id]);
            $this->audit('owner_reset', $previousOwner, (string) $id);
        });
    }

    /**
     * The one role a staff account owns, created with the account in the same transaction.
     *
     * DEP-018 says an account starts with no permissions, so the role starts empty and the owner grants what
     * the job needs through F14-API-044. The code is derived from the id rather than the username: a
     * 120-character username would either overflow `admin_roles.code` or collide on its unique key, and the
     * id is unique by construction.
     */
    public function createPersonalRole(stdClass $staff, stdClass $owner): stdClass
    {
        $code = 'staff-role-'.$staff->id;
        $timestamps = ['created_at' => now(), 'updated_at' => now()];
        // admin_roles.name is VARCHAR(120) while F14-API-009 accepts a 150-character display name, so the
        // label is truncated to fit: a name the contract allows must not fail the account it belongs to.
        $name = mb_substr((string) $staff->display_name, 0, 120);
        $roleId = DB::table('admin_roles')->insertGetId($timestamps + [
            'code' => $code, 'name' => $name, 'permission_codes' => '[]', 'version' => 1,
        ]);
        DB::table('admin_role_assignments')->insert($timestamps + [
            'admin_user_id' => $staff->id, 'role_id' => $roleId, 'assigned_by' => $owner->id, 'assigned_at' => now(),
        ]);

        return DB::table('admin_roles')->where('id', $roleId)->first();
    }

    /** Synthetic preview staff who can reach the staff-only inventory operations. */
    public const PREVIEW_STAFF = [
        'preview.inventory' => [
            'name' => 'Preview Inventory Maker',
            'role' => 'preview-inventory-maker',
            'permissions' => ['PERM-10', 'PERM-08', 'PERM-F06-COUNT-READ', 'F06-API-001', 'F06-API-010', 'F06-API-011', 'F06-API-012',
                'F06-API-013', 'F06-API-014', 'F06-API-016', 'F06-API-017', 'F06-API-018', 'F06-API-021'],
        ],
        'preview.checker' => [
            'name' => 'Preview Stock Checker',
            'role' => 'preview-stock-checker',
            'permissions' => ['PERM-11', 'PERM-08', 'PERM-F06-COUNT-READ', 'F06-API-001', 'F06-API-010', 'F06-API-011', 'F06-API-015',
                'F06-API-016', 'F06-API-017', 'F06-API-019', 'F06-API-020', 'F06-API-022'],
        ],
    ];

    /**
     * Provision the two synthetic preview staff accounts. Idempotent: an existing
     * username is left untouched so a rerun never resets a password.
     *
     * @return list<string> usernames created by this call
     */
    public function bootstrapPreviewStaff(string $password): array
    {
        $this->ensureSynthetic();
        $hash = $this->password($password);
        $created = [];
        DB::transaction(function () use ($hash, &$created): void {
            foreach (self::PREVIEW_STAFF as $username => $spec) {
                if (DB::table('admin_users')->where('username', $username)->exists()) {
                    continue;
                }
                $timestamps = ['created_at' => now(), 'updated_at' => now()];
                $id = DB::table('admin_users')->insertGetId($timestamps + ['username' => $username,
                    'display_name' => $spec['name'], 'status' => 'active', 'password_hash' => $hash,
                    'version' => 1, 'auth_version' => 1]);
                $role = DB::table('admin_roles')->insertGetId($timestamps + ['code' => $spec['role'],
                    'name' => $spec['name'], 'version' => 1,
                    'permission_codes' => json_encode($spec['permissions'], JSON_THROW_ON_ERROR)]);
                DB::table('admin_role_assignments')->insert($timestamps + ['admin_user_id' => $id,
                    'role_id' => $role, 'assigned_by' => $id, 'assigned_at' => now()]);
                $this->audit('preview_staff_provisioned', null, (string) $id);
                $created[] = $username;
            }
        });

        return $created;
    }

    public function previewStaffMissing(): array
    {
        return array_values(array_filter(array_keys(self::PREVIEW_STAFF),
            static fn (string $username): bool => ! DB::table('admin_users')->where('username', $username)->exists()));
    }

    public function audit(string $event, ?stdClass $actor, ?string $subject, ?Request $request = null, string $outcome = 'success', ?string $reason = null): void
    {
        DB::table('audit_events')->insert([
            'actor_type' => $actor ? 'admin' : 'system', 'actor_admin_id' => $actor?->id,
            'subject_type' => 'admin', 'subject_id' => $subject, 'event_type' => 'identity.'.$event,
            'safe_metadata' => json_encode(['outcome' => $outcome, 'reason_code' => $reason]),
            'occurred_at' => now(), 'created_at' => now(),
            'correlation_id' => $request?->attributes->get('requestId') ?? Str::uuid()->toString(),
        ]);
    }

    public function limit(Request $request, string $purpose, string $identity): void
    {
        $ip = (string) $request->ip();
        foreach (["$purpose|$ip" => 30, "$purpose|$ip|".mb_strtolower($identity) => 5] as $context => $maximum) {
            $key = bin2hex($this->digest('rate-limit', $context));
            if (RateLimiter::tooManyAttempts($key, $maximum)) {
                abort(429, '', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
            }
            RateLimiter::hit($key, 60);
        }
    }

    public function limitProcurementEvidenceUpload(Request $request, stdClass $user): void
    {
        $ip = (string) $request->ip();
        foreach (["procurement-evidence|ip|$ip", 'procurement-evidence|admin|'.$user->id] as $context) {
            $key = bin2hex($this->digest('rate-limit', $context));
            if (RateLimiter::tooManyAttempts($key, 10)) {
                abort(429, '', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
            }
            RateLimiter::hit($key, 60);
        }
    }

    public function session(Request $request, bool $lock = false): ?stdClass
    {
        abort_if($request->headers->has('Authorization'), 401);
        if ($request->isMethodSafe()) {
            $origin = $request->headers->get('Origin');
            abort_if(($origin !== null && $origin !== config('admin_identity.origin'))
                || $request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        }
        $cookie = $request->cookie(self::COOKIE);
        if (! is_string($cookie) || ! preg_match('/\A[A-Za-z0-9_-]{43}\z/', $cookie)) {
            return null;
        }
        $session = DB::table('admin_sessions')->where('handle_hash', $this->digest('session', $cookie))
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $session || $session->revoked_at || Carbon::parse($session->absolute_expires_at)->lte(now())
            || Carbon::parse($session->last_activity_at)->addSeconds(config('admin_identity.idle'))->lte(now())) {
            return null;
        }

        return $session;
    }

    public function user(stdClass $session, bool $lock = false): stdClass
    {
        abort_if($session->stage === 'transport', 401);
        $user = DB::table('admin_users')->where('id', $session->admin_user_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($user && $user->status === 'active' && $user->password_hash !== null
            && (string) $user->auth_version === (string) $session->auth_version, 401);

        return $user;
    }

    /**
     * The CSRF pair: the origin the request says it came from, and the token the client holds.
     *
     * A browser sends no `Origin` on its own same-origin GET, so the strict equality on that header refused the
     * console's own reads while `/me`, which never comes through here, answered 200 in the same instant. The defect
     * was a read requiring a header the browser does not send, not a read being guarded too well, so the origin rule
     * is the only thing that narrows: on a safe method an absent `Origin` is allowed and one that is present and not
     * ours is still refused, while a stateful method keeps the exact requirement it had. The token is required on
     * every method, reads included, which is what the console already sends.
     */
    public function csrf(Request $request, stdClass $session): void
    {
        $origin = $request->headers->get('Origin');
        abort_unless($request->isMethodSafe()
            ? $origin === null || $origin === config('admin_identity.origin')
            : $origin === config('admin_identity.origin'), 419);
        $provided = $request->headers->get('X-Admin-CSRF');
        abort_unless(count($request->headers->all('X-Admin-CSRF')) === 1 && is_string($provided) && hash_equals(Crypt::decryptString($session->csrf_state), $provided), 419);
    }

    public function newSession(?stdClass $user, string $stage, ?stdClass $previous = null, bool $verified = false): array
    {
        $handle = $this->secret();
        $csrf = $this->secret();
        $issued = now();
        $expires = $stage === 'active' || $stage === 'mfa_required'
            ? $issued->copy()->addSeconds(config('admin_identity.absolute'))
            : $issued->copy()->addSeconds(config('admin_identity.restricted'));
        if ($verified && $previous) {
            $issued = Carbon::parse($previous->issued_at);
            $expires = Carbon::parse($previous->absolute_expires_at);
        }
        DB::table('admin_sessions')->insert([
            'handle_hash' => $this->digest('session', $handle),
            'admin_user_id' => $user?->id, 'auth_version' => $user?->auth_version,
            'stage' => $stage, 'issued_at' => $issued, 'last_activity_at' => now(),
            'absolute_expires_at' => $expires, 'mfa_verified_at' => $verified ? now() : null,
            'csrf_state' => Crypt::encryptString($csrf),
        ]);
        if ($previous) {
            DB::table('admin_sessions')->where('handle_hash', $previous->handle_hash)->update(['revoked_at' => now()]);
        }

        return [$handle, $csrf];
    }

    public function proof(stdClass $session, string $limit = 'mfa'): bool
    {
        return $session->stage === 'active' && $session->mfa_verified_at
            && Carbon::parse($session->mfa_verified_at)->addSeconds(config("admin_identity.$limit"))->gt(now());
    }

    public function requireOwner(stdClass $user, stdClass $session, bool $fresh, string $permission): void
    {
        abort_unless($this->ownerPermission($user, $permission), 403);
        if (! $this->proof($session, $fresh ? 'fresh' : 'mfa')) {
            $this->mfaRequired();
        }
    }

    public function mfaRequired(): never
    {
        throw new HttpResponseException(response()->json([
            'status' => false, 'message' => __('api.MFA_REQUIRED'), 'code' => 'MFA_REQUIRED', 'data' => null,
        ], 403));
    }

    public function projection(stdClass $user): array
    {
        $codes = DB::table('admin_role_assignments as a')->join('admin_roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.admin_user_id', $user->id)->whereNull('a.revoked_at')->orderBy('r.code')->pluck('r.code')->all();

        return ['id' => (string) $user->id, 'username' => $user->username, 'display_name' => $user->display_name,
            'status' => $user->status, 'version' => (int) $user->version, 'role_codes' => $codes];
    }

    public function sessionProjection(stdClass $user, stdClass $session): array
    {
        $owner = $this->owner($user);
        $required = $owner || $user->mfa_initialized_at !== null;
        $verified = $this->proof($session);
        $permitted = $this->ownerPermission($user, 'PERM-21') && $this->proof($session, 'fresh');
        $catalog = $owner && $verified ? DB::table('admin_roles')->where('code', 'owner')->value('permission_codes') : null;
        $catalogCodes = is_string($catalog) ? json_decode($catalog, true) : [];
        $readOperations = [];
        $writeOperations = [];
        foreach (range(7, 14) as $operation) {
            $code = sprintf('F02-API-%03d', $operation);
            if (in_array($code, $catalogCodes, true)) {
                if (in_array($code, self::CATALOG_STAGE_A_READ, true)) {
                    $readOperations[] = $code;
                } elseif ($this->proof($session, 'fresh')) {
                    $writeOperations[] = $code;
                }
            }
        }
        foreach (self::CATALOG_STAGE_B_READ as $operation) {
            if (in_array($operation, $catalogCodes, true) && $verified) {
                $readOperations[] = $operation;
            }
        }
        foreach (self::CATALOG_STAGE_B_WRITE as $operation) {
            if (in_array($operation, $catalogCodes, true) && $this->proof($session, 'fresh')) {
                $writeOperations[] = $operation;
            }
        }
        // Deliberately outside CATALOG_STAGE_B_WRITE: that list is gated on fresh MFA in the loop above,
        // while a price write needs a verified session, not a fresh one. Folding this into the list would
        // silently demand fresh proof for prices; dropping the guard would hand out the code without MFA.
        if ($verified && $this->ownerPermission($user, 'PERM-F02-CATALOG-PRICE') && in_array('F02-API-031', $catalogCodes, true)) {
            $writeOperations[] = 'F02-API-031';
        }
        $stage = $session->stage === 'active' && $required && ! $verified ? 'mfa_required' : $session->stage;

        return ['user' => $this->projection($user), 'mfa_required' => $required, 'mfa_verified' => $verified,
            'stage' => $stage,
            'session_context' => bin2hex($this->digest('ui-session-context', $session->handle_hash)),
            'expires_at' => Carbon::parse($session->absolute_expires_at)
                ->min(Carbon::parse($session->last_activity_at)->addSeconds(config('admin_identity.idle')))->toISOString(),
            'mfa_expires_at' => $session->mfa_verified_at
                ? Carbon::parse($session->mfa_verified_at)->addSeconds(config('admin_identity.mfa'))->toISOString() : null,
            'fresh_mfa_expires_at' => $session->mfa_verified_at
                ? Carbon::parse($session->mfa_verified_at)->addSeconds(config('admin_identity.fresh'))->toISOString() : null,
            'owner_security_access' => ['staff_onboarding' => $permitted,
                'staff_recovery' => $permitted, 'staff_security_management' => $permitted,
                'staff_name_edit' => $permitted && in_array('F14-API-010', $catalogCodes, true),
                'role_list' => $verified && $owner && in_array('PERM-21', $catalogCodes, true)
                    && in_array('F14-API-012', $catalogCodes, true),
                // The daily security review sits with PERM-20, the audit scope, not with PERM-21: offering the
                // panel on the wrong grant would show the owner a screen whose every call the server refuses.
                'security_review' => $verified && $owner && in_array('PERM-20', $catalogCodes, true)
                    && in_array('F14-API-018', $catalogCodes, true)],
            'catalog_draft_access' => ['read_operations' => $readOperations, 'write_operations' => $writeOperations],
            'purchasing_access' => $this->purchasingProjection($user, $session)];
    }

    /**
     * Every operation id and evidence type the session projection can emit, grouped as it emits them.
     *
     * The web client validates the shape of an operation id rather than a fixed membership list, so an
     * additive id cannot cost an owner their session. This inventory is what proves that: a client test
     * decodes every id here, and `AdminSessionInventoryTest` fails when the committed export and this method
     * disagree. `admin-web/src/test/adminSessionInventory.json` is generated from it by
     * `backend/tests/Support/export_session_inventory.php`.
     *
     * @return array<string, list<string>>
     */
    public static function sessionInventory(): array
    {
        return [
            'catalog_read_operations' => array_values(array_unique(array_merge(
                self::CATALOG_STAGE_A_READ, self::CATALOG_STAGE_B_READ))),
            'catalog_write_operations' => array_values(array_unique(array_merge(
                self::CATALOG_STAGE_A_WRITE, self::CATALOG_STAGE_B_WRITE, ['F02-API-031']))),
            'purchasing_read_operations' => array_values(array_unique(self::PURCHASING_READ)),
            'purchasing_write_operations' => array_values(array_diff(array_keys(self::PURCHASING_SOURCE_PERMISSIONS),
                self::PURCHASING_READ, self::PURCHASING_SKIPPED)),
            'evidence_types' => self::PROCUREMENT_EVIDENCE_TYPES,
        ];
    }

    public function revokeAccess(stdClass $user): void
    {
        DB::table('admin_users')->where('id', $user->id)->increment('auth_version', 1, ['updated_at' => now()]);
        DB::table('admin_sessions')->where('admin_user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function issue(stdClass $user, string $purpose, ?int $lifetime, ?stdClass $actor = null, ?string $reason = null): array
    {
        $this->currentProof($user, $purpose)->update(['revoked_at' => now()]);
        $code = $this->secret();
        $expiry = $lifetime === null ? null : now()->addSeconds($lifetime);
        DB::table('admin_security_proofs')->insert([
            'admin_user_id' => $user->id, 'purpose' => $purpose, 'secret_hash' => $this->digest($purpose, $code),
            'issued_by' => $actor?->id, 'reason_code' => $reason, 'issued_at' => now(), 'expires_at' => $expiry,
        ]);

        return [$code, $expiry?->toISOString()];
    }

    public function currentProof(stdClass $user, string $purpose): Builder
    {
        return DB::table('admin_security_proofs')->where('admin_user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('revoked_at')->whereNull('consumed_at');
    }

    public function consume(stdClass $user, string $purpose, string $code): void
    {
        $proof = $this->currentProof($user, $purpose)->lockForUpdate()->first();
        abort_unless($proof && (! $proof->expires_at || Carbon::parse($proof->expires_at)->gt(now()))
            && hash_equals($proof->secret_hash, $this->digest($purpose, $code)), 401);
        DB::table('admin_security_proofs')->where('id', $proof->id)->update(['consumed_at' => now()]);
    }
}
