# 11 — GAP-21 Q1 / Customer account requirement vs guest checkout — OWNER APPROVED

| Field | Value |
|---|---|
| Document ID / version | `GAP21-CHECKOUT-ACCOUNT-2026-11-22.02` |
| Date | 2026-11-22 |
| Status | `APPROVED / OPTION A` for account requirement; implementation and compliance evidence pending |
| Source trail | New BA gap identified by comparing approved GAP01–20 with `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` `tables/requirements.csv` `WEB-SS03` (buyer info, address, eligibility) and `WEB-SS05` (checkout/payment). Those are **PROPOSED functional scope**, not approval of registration or guest checkout |
| Prior decision audit | GAP06 buyer eligibility per SKU category, GAP18 AR+EN Web/Mobile, GAP20 24/7 checkout, GAP17 financial controls; none of these approves guest checkout or requires persistent account for all purchases |
| Change summary | Owner accepted A: registered customer account and sign-in are mandatory before purchase confirmation; browsing without account where lawful; guest checkout excluded for Pilot |
| Next action | Draft functional acceptance and UAT for account-gated purchase on both apps; validate privacy and SKU eligibility; do not re-ask Q1, and do not invent authentication technology |

## One new owner business choice (Q1)

**Question:** Must a buyer create/sign in to a customer account before checking out in Customer Web/Mobile, or may an eligible buyer place an order as a guest without a persistent account?

- **A (lean Pilot recommendation):** Customer account/sign-in required to place any order; browsing remains open where legally allowed. Simplifies linking repeat buyers and verified eligibility; may reduce conversion. Actual login technology and identity validation are implementation research.
- **B:** Allow guest checkout for all orders that are legally eligible after required buyer identity/eligibility verification; optional account creation. No bypass of restricted-product eligibility or transaction records; increases buyer-support and order-tracking workflows.
- **C:** Guest checkout only for unrestricted/general SKUs; professional/restricted SKUs require an account plus applicable verification. Product tiers/requirements must be established by regulatory research before implementing conditional access.
- **D:** `DEFERRED` until buyer research, verified SKU classification and security/UX analysis support a decision; evidence: target-buyer interviews, product eligibility matrix, privacy/legal review.

**Does not change:** company is sole 1P seller; Customer Web + Customer Mobile AR+EN; accepted orders and payments 24/7; existing authentication/security for *admin finance* GAP17; buyer identity verification required according to GAP06 when relevant. Guest permission ≠ permission to purchase regulated dental items anonymously.

**Owner:** Project Owner / PO. **Decision close:** explicit selected A/B/C/D (or deferred with unlock evidence). **Implementation:** registration/guest flow parity in Web+Mobile; correct customer contact, order identity, payment method, order status/returns; per-SKU authorization; privacy and security review; test duplicate records and customer service workflow. **Launch:** `CONDITIONAL`, pending approved policy, evidence-backed legal SKU access, UAT and support process. Implementation `NOT_STARTED*` = source evidence absent, not verified status of actual software.

## ACTIVE owner resolution — supersedes above pre-approval alternatives

- **Decision record:** `GAP21-Q1 / A`, `APPROVED`, 2026-11-22, owner source: «GAP-21 Q1: أختار A — إنشاء حساب عميل وتسجيل الدخول إلزاميان قبل إتمام الطلب في Customer Web/Mobile، مع إتاحة التصفح دون حساب حيثما يسمح القانون. سجّل الإجابة وفق حالتها، وحدّث الوثائق والأرشيف، وانتقل لسؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.»
- **Rule:** browsing without an account is allowed where legal; creating a persistent customer account and signing in is required **before placing/completing orders** in both Web and Mobile. Guest checkout is not in Pilot scope.
- **Not derived:** no specific OTP, MFA, email/phone requirement, permission model, privacy retention, eligibility-document list, or identity assurance method is approved by this answer. GAP06 per-SKU eligibility remains.
- **Implementation `NOT_STARTED*`:** source evidence absent, NOT proof of actual development status. Tests: prevent unauthenticated order placement; proceed once logged-in and eligible; preserve cart on login according to technical UX, handle invalid session/retry and account recovery, verify parity Web/Mobile and Arabic/English content, check restricted SKU gating and data minimization.
- **Launch `CONDITIONAL`:** UAT and legal/privacy access checks and product permissions; broader business registration, storage and PSP launch gates stay `BLOCKING` until actual evidence.
- **BA decision:** A approved; no further question about guest checkout. Next independent candidate: GAP22 Super Admin UI language, genuinely excluded by GAP18. Owner to answer if desired.
