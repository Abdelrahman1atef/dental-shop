# F14 tax setting — one admin value, recorded by hand (proposed)

**Authority:** `F14-API-037` and `F14-API-038` are declared here as a controlled delta under DR-PRC-PAY-001, the owner's tax answer of 2026-12-12. This document is the overlay the index check reads for them.

## 1. What he decided, and what this builds

His answer on tax: *set aside for now, recorded by hand, one admin setting so it sits in one place, and a per-product override later if needed* (`docs/governance/approvals/OWNER_DECISIONS_2026-12-12_PRICING_PAYMENT_TAX.md`, item 6).

So this builds exactly one thing: a single admin-level tax setting that a person reads and writes. Nothing computes with it. No price, cost, order or invoice is recalculated from it, and no projection gains a tax field. The per-product override is deferred and nothing here anticipates it.

## 2. The gap this has to name

No approved operation reads or writes an admin setting, and no approved operation sets a tax rate. Tax itself is already in the contract elsewhere: `CheckoutPreview`, `Order` and `AdminOrder` carry `tax_total`, `OrderLine` carries `tax_amount`, and DG-07, DEP-001 and DEP-013 all name tax. What is missing is the one place those figures would be recorded by hand. The highest registered F14 identifier is `F14-API-036`, so the two below are free and are proposed identifiers rather than existing contract, needing S02 and OpenAPI review before they are treated as approved:

- `F14-API-037 GET /admin/settings/tax` — read the setting.
- `F14-API-038 PATCH /admin/settings/tax` — replace it.

## 3. Schema (proposed)

```
admin_settings
  key VARCHAR(60) PRIMARY KEY                CHECK key = 'tax'
  created_at, updated_at DATETIME(6)
  version INT UNSIGNED NOT NULL              CHECK version >= 1
  value JSON NOT NULL                        -- the setting's own shape, below
  updated_by BIGINT UNSIGNED NULL            FK admin_users RESTRICT
```

The `tax` value is a small object with its own constraints, checked by the service and by a JSON schema test rather than by a CHECK the database cannot express:

- `label` — the text a person reads, 1 to 80 characters, e.g. "VAT 14%".
- `rate_percent` — a decimal string with up to two fraction digits, `0` to `100`, or null when the rate is not decided yet.
- `note` — up to 500 characters, optional.
- `recorded_manually` — always `true`; it exists so the projection says out loud that nothing computes with this value.

`updated_by` is nullable on purpose: the seeded row exists before anyone has written it, so a NOT NULL column would have needed a fabricated author. Every update sets it, and the tests assert the value.

One row, keyed `tax`, so "in one place" is a database fact rather than a convention. A second row cannot exist, and the key CHECK makes the table refuse one. The cost of that choice is explicit: a second setting, such as the per-product override he deferred, arrives as a migration that rewrites the constraint, not as a row insert.

## 4. Operations and grants

| Operation | Contract | Grants |
| --- | --- | --- |
| F14-API-037 | `GET /admin/settings/tax`, no query, `TaxSetting` 200 with ETag | proposed `PERM-F14-TAX-SETTING-READ` plus the exact operation capability in the same active role |
| F14-API-038 | `PATCH /admin/settings/tax`, `{label, rate_percent?, note?}`, `TaxSetting` 200, `If-Match` required, idempotent | proposed `PERM-F14-TAX-SETTING-WRITE` plus the capability, and the owner role only |

### The contract, in the form the gate reads

The same two operations as a table the audit can compare field by field. The request
cells are sections 3 and 4 compacted: the field names, their lengths and the nullability
are stated above, and nothing here adds to them.

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F14-API-037` | GET | /admin/settings/tax | `{}` | `TaxSetting` — 200 |
| `F14-API-038` | PATCH | /admin/settings/tax | `{label:s80,rate_percent?:decimal\|null,note?:s500\|null}` | `TaxSetting` — 200 |

Why owner-only for the write: a tax label and rate is a business policy value that appears on customer-facing documents later. The register's nearest row is `PERM-12` (*Approve price/promotion/bundle activation*, owner only), which is about commercial offers rather than configuration, so this package proposes two narrow permissions instead of reusing it. Those permissions are registered now, not proposed: `backend/routes/api.php:145-148` routes both operations under those names, `TaxSettingController` and `TaxSettingService` carry them, `2026_12_12_000010_grant_owner_settings_permissions.php` seeds the owner grant, and `F14TaxSettingMySqlTest` exercises them. The sentence that said no grant seed, role assignment or route activation followed from this document was stale.

Deny paths:

- `409 POLICY_NOT_APPROVED` for a body carrying any computed field: `tax_amount`, `tax_rate_applied`, `computed_for`, or a `product_id`/`sku_id` (the per-product override is deferred, and a body reaching for it is answered by name).
- `422` for a blank label, a label over 80 characters, a rate that is not a decimal string between 0 and 100 with at most two fraction digits, a note over 500 characters, or an unknown field.
- `412` for a PATCH whose `If-Match` does not match the current version, `428` for a PATCH with no `If-Match`, and `409 IDEMPOTENCY_CONFLICT` for a reused key with a different body.

## 5. Projection

`TaxSetting{label, rate_percent:string|null, note:string|null, recorded_manually:true, version, updated_at}`

No computed amount, no effective date and no per-product value, because none of those exist.

## 6. Admin Web

One fieldset in the admin security/settings area, owner-gated: the label, the rate as text, the note, and a line that says the value is recorded by hand and used by no calculation yet. No save button without the write grant, and no preview of what it would add to a price, because nothing does.

## 7. Test plan

- Unit: the setting projection and the rate format rule.
- MySQL integration: read the seeded setting; owner updates it and the version advances; a non-owner with the write permission is refused; a stale `If-Match` gives 412 and a missing one 428; a body carrying `tax_amount` or a `sku_id` gives 409 `POLICY_NOT_APPROVED`; a bad rate gives 422; the `key = 'tax'` CHECK refuses a second row.
- Smoke: read, update, read back in one pass.
- Admin Web: the fieldset hidden without the read grant, the save control hidden without the write grant, and no price preview anywhere.

## 8. What needs him, and is not built

1. The label and the rate themselves. The build seeds an empty setting with `rate_percent` null, and he fills it in when he decides; a placeholder rate would be a number nobody approved.
2. The per-product override, which he deferred. It needs its own design when he wants it, and this package does not add a column, a table or a route for it.

## 9. Explicitly excluded

Tax computation of any kind, tax on prices, costs, orders or invoices, tax reporting, per-product overrides, and any change to a projection outside the one setting. DEP-013's tax treatment stays open, and DG-07's invoice and finance design stays open.
