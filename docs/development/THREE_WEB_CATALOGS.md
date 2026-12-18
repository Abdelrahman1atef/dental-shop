# Three web apps and supplier product review

## Scope on 2026-12-18

The owner requested independent customer, super admin and supplier apps, then selected super admin account creation and mandatory super admin review. The shop remains the sole seller. This supersedes the former prohibition on a supplier dashboard only for catalog intake. F07 procurement, distributor quotes, stock, orders, payments and Flutter are unchanged. The supplier account is separate from a distributor, a customer and an admin identity.

This implementation extends F02 and FR-CAT-003. The additional operations, access-key mechanism and schema below are technical decisions for review. They have no separate production approval. The historical S02 operation list and incomplete OpenAPI draft do not describe these additions.

## Local use

The local launchers export committed HEAD and run the apps against the same synthetic Laravel instance. The Windows entry point is START_LOCAL.bat. The three independent Vite dev servers also support npm ci and npm run dev from their respective directories.

| Address | Task |
| --- | --- |
| http://127.0.0.1:5174/products | Choose New draft SKU for a shop product. Choose Suppliers and Supplier accounts to issue a key. Share it privately and hide it. |
| http://127.0.0.1:5176 | Enter the key, choose Add product and enter the code, brand, both names and pack. Submit for review. Refresh for the current decision. |
| http://127.0.0.1:5174/products | Under Suppliers, review or decline a submission. Choose the category and confirm tracking. Save SKU accepts the submission and creates an unpublished draft. |
| http://127.0.0.1:5175 | Browse the shop. Only the existing customer catalog decides what is visible and purchasable. |

Use a separate origin for each client. Proxy only /api/v1/supplier/ to Laravel from the supplier origin. Use TLS outside loopback. The admin generates 32 random bytes and sends their SHA-256 digest. A supplier presents the lowercase hex key as a bearer credential. Keys are reusable until revoked. Sign-out clears the current tab. Replace a lost key by revoking the account and issuing a new one. Prior submissions remain attached to the old account. There is no automatic credential delivery, self-service registration, rotation, or account recovery.

## Contract supplement

All paths have the /api/v1 prefix. Reads use positive page numbers and pages of 20. IDs are strings. Admin session, origin, CSRF on writes, current owner permission and MFA checks reuse DraftCatalogController. Writes need fresh verification. The supplier has no admin session or grants.

| Operation | Request | Result and checks |
| --- | --- | --- |
| supplier.accounts | GET /admin/supplier-accounts | PERM-21. Account id, name and active flag only. |
| supplier.issue | POST /admin/supplier-accounts | PERM-21. Name up to 120 and key_digest of 64 lowercase hex characters. Same digest and name return the same active id. |
| supplier.revoke | POST /admin/supplier-accounts/{id}/revoke | PERM-21. Empty JSON object. Repeated revocation is safe. |
| supplier.history | GET /supplier/submissions | Active supplier key. Own submissions only. |
| supplier.submit | POST /supplier/submissions | Active supplier key, UUIDv4 Idempotency-Key and only sku_code (80), brand (120), name_ar and name_en (255 each), pack_variant (180). All required. |
| supplier.inbox | GET /admin/supplier-submissions | F02-API-013 grant. Pending products in arrival order and supplier display name. |
| supplier.decline | POST /admin/supplier-submissions/{id}/decline | F02-API-013 grant. Empty JSON object. Repeating a decline has no further effect. |
| F02-API-013 | POST /admin/skus | Existing draft request plus optional supplier_submission_id. The original immutable submission, review actor and new SKU stay linked. |

The two new tables are supplier_accounts and supplier_submissions. Each submission records the original product, supplier, intent and timestamp. The unique key covers supplier and request key. A retry with changed data conflicts. The draft creation transaction records acceptance under lock, updates the submission, appends the admin audit and stores the existing idempotency receipt. A second decision rolls back a competing SKU. The supplier sees pending, accepted or declined, never the internal review actor, SKU id, pricing or stock. Acceptance cannot bypass F02-API-015/016, pricing or F06 receiving.

## Acceptance and review

Verify supplier isolation, unknown input rejection, revoked credentials, request replay, conflicting decisions, rollback, private data clearing, and the reviewed draft boundary. Keep the migration on rollback only for empty disposable test databases. Production recovery must preserve submission history. Independent security review, operational key lifecycle, formal contract consolidation, accessibility and visual review remain open. No deployment is authorized.
