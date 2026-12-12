# Sequence 5 — F10/F02 pricing and publication (prerequisite boundary)

## 1. What this sequence is, and what it may build

Roadmap sequence 5 is F10/F02 pricing and publication. Its own dependency column names the blocker: *approved pricing authority, eligibility and publication gates*. Reading the gates against the operation register leaves a much smaller buildable slice than the sequence title suggests, and this document is about drawing that line honestly rather than shipping the parts that look harmless.

F10's readiness entry carries one gate and a dependency set, not four gates: the gate is **DG-04**, and the dependencies include **DEP-032**. Read separately, each of them decides a different part:

- **DG-04**, *Bundle/campaign calculations*, recorded as *final stacking/composition/partial-return behavior*, and stated as an acceptance criterion in `docs/features/F10.md`: *No activation/checkout calculation without approved composition/price/returns policies*. It gates activation: S02 marks F10-API-012 to 015 as *reserved / disabled for live use until DG-04 approved full terms/price/stack/availability/returns and owner approval*.
- **DEP-032**, *Bundle composition, stock/repricing/partial return*, PRE-BUILD DECISION REQUIRED, impact *Basket/promotions engine*. It is attached to the operation this slice builds, not to the sequence in general: `docs/architecture/supporting/08_API_Integration_Specs.md` line 59 records `POST /admin/bundles` as *"Draft only pending approved commercial policy | DEP-032 | FR-PRC-003"*, and FR-PRC-003 carries DEP-032 in `docs/features/F10.md` line 80. That attachment is what makes drafting permissible while the commercial policy is pending, and it is the same record that keeps price, repricing, stock atomicity and partial-return behaviour out.
- **DG-05**, the calculation gate, ends with *"No formula/posting or F10 price use."* Every F10 price operation depends on a cost proof: F10-API-003 requires *server old price, actual cost proof*, F10-API-004 validates a *cost snapshot*, and F10-API-005 blocks a below-cost price. The cost side does not exist yet — the landed-cost slice records what a document said and derives nothing — so **F10-API-001 to F10-API-007 are not buildable** and this package does not build them.
- **DG-01** (publication actor matrix) and **DEP-002** (per-SKU buyer legality) gate publication. F02-API-016 requires legal, QC, an approved price and the DG-01 grant, so publication is design-only here.
- The **F02** half builds nothing, for reasons recorded in `docs/development/REVIEW_FINDINGS.md`: line 372 states that F02-API-015 is blocked by the missing approved proof/tracking checklist and that F02-API-022/023 are blocked by the missing approved buyer-class vocabulary, which is DEP-002. CAT-B02 is the verification suite for F02-API-015, not the reason it is blocked. This package does not touch those routes or grants.

So the buildable part is **bundle drafts**: F10-API-008, 009, 010 and 011 — metadata and composition only. No price, no discount, no target, no rule engine, no activation.

## 2. What exists to build on

- The four bundle operations are in S02 (`docs/02_API_Design_and_Rules_APPROVED.md` lines 506-509) with their request shapes and filters.
- `skus`, `categories` and the draft-catalog tables exist from sequence 3, and `admin_users`, `idempotency_records` and `audit_events` from sequence 2.
- FR-PRC-003 (`docs/01_Database_Design_and_Rules_PROPOSED.md` line 2132) is the requirement this slice implements, and it is the same row that carries the dependency: *Draft multi-SKU bundles and require reviewed stock/pricing/returns rules before activation*, with DEP-032 attached at `docs/features/F10.md` line 80. Drafting is what the requirement asks for; the reviewed rules are what activation waits on.

One gap this package has to name rather than paper over: S02 names `Bundle` as the response of these operations but no approved document lists its fields. `LandedCost` had a canonical field list at `F07_F06_INTEGRATED_DESIGN_PROPOSED.md` line 124; `Bundle` has none. The field list in section 5 is therefore this package's proposal and is a **contract delta** needing S02/OpenAPI review before it is treated as approved.

## 3. Schema (proposed)

```
bundles
  id BIGINT UNSIGNED PK
  created_at, updated_at DATETIME(6)
  code VARCHAR(60) COLLATE utf8mb4_0900_as_ci NOT NULL
                                            UNIQUE, CHECK code = TRIM(code) AND code <> ''
  name_ar VARCHAR(180) NOT NULL             CHECK name_ar = TRIM(name_ar) AND name_ar <> ''
  name_en VARCHAR(180) NOT NULL             CHECK name_en = TRIM(name_en) AND name_en <> ''
  status VARCHAR(20) NOT NULL               CHECK status IN ('draft')
  version INT UNSIGNED NOT NULL             CHECK version >= 1
  created_by BIGINT UNSIGNED NOT NULL       FK admin_users RESTRICT

bundle_lines
  id BIGINT UNSIGNED PK
  created_at, updated_at DATETIME(6)
  bundle_id BIGINT UNSIGNED NOT NULL        FK bundles RESTRICT
  sku_id BIGINT UNSIGNED NOT NULL           FK skus RESTRICT
  quantity INT UNSIGNED NOT NULL            CHECK quantity > 0
  UNIQUE KEY bundle_lines_bundle_sku (bundle_id, sku_id)
```

Rules:

- **`code` is `utf8mb4_0900_as_ci`**, matching the house precedent on `skus.sku_code`; the `TRIM` check depends on that collation being NO PAD, so the two belong together.
- **`status` admits one value, `draft`, and that is deliberate.** S02's list filter mentions `submitted`, `approved`, `active` and `retired`, but no operation in this slice can reach them: F10-API-012 to 015 are reserved until DG-04. Shipping five values of which four are unreachable is the dead-value shape the Stage 4 review took out of the landed-cost package, where a `cost_status` column could never have held anything but `documented`. The later values arrive with the DG-04 package that introduces the transitions that write them.
- **One SKU appears once per bundle.** `UNIQUE(bundle_id, sku_id)` makes a duplicate line impossible at the database; the service refuses it first only to return a readable error.
- **A PATCH replaces the whole composition**, which is what S02's body shape says (*replace provided composition only*): the service deletes the bundle's lines and reinserts the supplied set inside one transaction, so a partial body cannot leave a half-composed bundle. `version` is the optimistic lock and the ETag is derived from it.
- No column can hold a price, a discount, a target or a rule. Those arrive with DG-04 or not at all.

## 4. Operations

| Operation | Contract | Grants |
| --- | --- | --- |
| F10-API-008 | `GET /admin/bundles`; filters `{status?, search?, sort_by?}`; paged `Bundle`, 200 | proposed `PERM-F10-BUNDLE-DRAFT-READ` plus the exact operation capability in the same active role, with current finance MFA |
| F10-API-009 | `GET /admin/bundles/{id}`; `{}`; `Bundle` with ETag, 200 | same read grant |
| F10-API-010 | `POST /admin/bundles`; `{code, name_ar, name_en, items[]}`; `Bundle`, 201; idempotent replay | proposed `PERM-F10-BUNDLE-DRAFT-WRITE` plus the capability, with finance MFA |
| F10-API-011 | `PATCH /admin/bundles/{id}`; same body; `Bundle`, 200; `If-Match` required | same write grant |

Why new permissions. The register has no row for bundle drafting. `PERM-12` is *Approve price/promotion/bundle activation*, owner only, which is the approval of a live commercial offer, not the drafting of a composition; reusing it would hand drafting to the owner alone and pretend a draft is an approval. As with the Stage 3 and Stage 4 packages, these are proposals: no grant seed, role assignment or route activation follows from this document.

Deny paths:

- `409 POLICY_NOT_APPROVED` for a body carrying any of the fields DEP-032 and DG-04 own, enumerated so the split with `422` is checkable rather than a judgement call: `price`, `unit_price`, `bundle_price`, `target_price`, `discount`, `discount_percent`, `campaign`, `rule`, `stacking`, `partial_return`, `availability`, and `status` with any value other than `draft`, since that is a request to move the bundle toward live use. It is also the answer for every request that would move a bundle toward live use: there are no routes for F10-API-012 to 015 in this slice, so that refusal is a named absence rather than a guarded path.
- `422` for a duplicate SKU in `items`, an empty `items` array, a blank or untrimmed code or name, a non-positive quantity, a duplicate bundle code, an unknown SKU, and an unknown field.
- `412` for a PATCH whose `If-Match` does not match the current version, `428` for a PATCH with no `If-Match` at all, and `409 IDEMPOTENCY_CONFLICT` for a reused key with a different body.
- The list filter accepts all five S02 status values and answers an empty page for the four this slice cannot write. That narrows nothing, unlike the storage `CHECK`, which admits only `draft` and is named in section 3 as this slice's own restriction.

## 5. Projection

Proposed, and a contract delta as section 2 says:

`Bundle{id, code, name_ar, name_en, status, version, items:[BundleLine{sku_id, quantity}]}`

No price, no computed total, no availability and no eligibility flag. `status` is always `draft` in this slice.

## 6. Admin Web

A draft bundle section in the procurement workspace, gated on the two operations the session carries: list and search drafts, open one, create one, and edit its composition. No activation control, no price field, no discount, and no preview of what a customer would pay, because none of those exist yet.

## 7. Test plan

- Unit: the `Bundle` projection, the version/ETag rule, the composition replacement.
- MySQL integration: create with composition; idempotent replay; a duplicate SKU refused; an empty composition refused; a body carrying a price field refused with `POLICY_NOT_APPROVED`; PATCH replacing the composition; a stale `If-Match` refused with 412; the list filtered by `status` and `search`; a read grant projected into `read_operations` and not `write_operations`; both operations answering `MFA_REQUIRED` without a current proof.
- Smoke: create, edit, list and read back one bundle in a single pass.
- Admin Web: the section hidden without the grant, the create call shape, the composition editor, and no price field anywhere.

## 8. What needs the owner, and is not built

One grouped question, asked once:

1. **Pricing authority.** Who may propose a price change, and who approves it. Today `PERM-12` gives approval to the owner only, and nothing says who drafts.
2. **Below-cost policy.** The loss budget, who sets it, and what evidence a below-cost price needs (FR-PRC-002, BR-035).
3. **The cost proof a price depends on.** DG-05 blocks F10 price use until a cost basis exists. That is the same decision as the landed-cost package's section 9 question on tax and cost basis (`docs/development/F06_STAGE_04_PREREQUISITES_PROPOSED.md`), so it is referenced here rather than asked twice; what this package adds is only that the answer gates F10-API-001 to 007.
4. **Bundle terms (DG-04).** Price, stacking, availability and partial-return behaviour, which is what activation needs.
5. **Publication (DG-01, DEP-002).** Who may publish, and the per-SKU buyer legality matrix that decides which SKUs may be sold to whom at all.

Nothing in sections 3 to 7 depends on any of those answers.

## 9. Explicitly excluded

F10 price operations (001-007), bundle submit/approve/activate/retire (012-015), campaigns, every F02 operation including publication and eligibility rules, checkout, carts, and any customer-facing catalogue change. DG-01, DG-04, DG-05, DG-06, DEP-002 and DEP-032 remain open and this package closes none of them, as do the other dependencies F10's readiness entry carries: DEP-009 and DEP-015, whose substance is section 8's questions on the price floor and the budget, and DEP-017 and DEP-040, which the slice does not touch at all because a bundle carries no personal data, no financial figure and no campaign offer.
