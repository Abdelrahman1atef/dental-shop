# IDENTITY-03 — Customer Authentication & Runtime Identity Integration Design

**Effective status:** APPROVED for synthetic implementation review by owner decision `DR-CUSTOMER-AUTH-001`, dated 2026-12-06. Runtime Firebase configuration, real identity use, privacy/legal review, deployment, and operational gates remain OPEN.

**Authority:** The approved owner decision and implementation authorization dated 2026-12-06; Governance v39; F01/F14; effective S01 v1.2; S02-S05. This is the effective IDENTITY-03 design. The SMS-first proposal previously contained in this file is superseded and preserved only as historical evidence below. Do not implement it alongside Firebase Authentication.

## Approved Firebase design (2026-12-06)

- Firebase Authentication is the sole customer credential provider. Support Email/Password and Google using Firebase React and Flutter SDKs, mandatory verified email, native email verification and password reset, native provider linking, and a minimum password length of 12. Do not add Phone Auth, OTP, local Laravel passwords, or another provider.
- Egyptian mobile is mandatory in the local customer profile and normalized to `+201[0125][0-9]{8}`. It is contact/delivery data only; no mobile ownership verification or authentication/recovery use. Duplicate mobile values are allowed.
- Laravel verifies Firebase identity through Kreait Firebase PHP Admin SDK and a controlled verifier boundary. It maps the exact Firebase project/UID to one local customer. MySQL remains authoritative for local status, ownership, authorization, and business data. No identity creation or synchronization is hidden in GET `/me`.
- Registration requires a verified Firebase identity, local mobile profile, and identity-scoped idempotency. Web exchanges a fresh Firebase ID Token plus CSRF context for a seven-day Firebase Session Cookie stored encrypted server-side behind an isolated host-only HttpOnly Laravel session handle. Flutter uses Firebase-native ID Tokens as customer bearer credentials. Neither client persists credentials in web storage or normal Flutter cache.
- Firebase owns verification, password recovery, Google auth/linking, ID/refresh tokens, provider revocation, and native session-cookie lifecycle. Laravel owns local profile, account status, resource authorization, CSRF, local session revocation, and identity synchronization. Fresh authentication within five minutes is required for sensitive identity operations; a refreshed token alone does not establish freshness.
- Keep Admin Authentication, TOTP/MFA, admin cookie, authorization, and financial controls independent. Operational and privacy gates remain open regardless of synthetic test results.

### Implemented provider dependencies and local configuration

| Boundary | Selected package/version | Review note |
| --- | --- | --- |
| Laravel verification and Firebase Admin operations | `kreait/firebase-php` `^8.7` (resolved 8.7.0) | Firebase has no official PHP Admin SDK. Kreait is a third-party SDK; Composer platform validation and advisory audit pass locally. Firebase Auth Emulator support in the selected release is exercised only with a local demo project. |
| Customer Web Firebase Auth | Firebase JS SDK `13.4.0` | Uses Auth only in this slice; persistence is explicitly in memory. A transitive gRPC advisory was addressed with the reviewed `@grpc/grpc-js` `1.14.5` override; production dependency audit reports zero advisories. |
| Customer Mobile Firebase Auth / Google | FlutterFire `firebase_auth 6.7.1`, `google_sign_in 7.2.0` | Integrated through the existing Cubit/DI/repository/API-client architecture. Actual platform OAuth configuration remains gated. |

No production service account, OAuth secret, or project credential is in the
repository. Runtime identity is disabled by default; the Auth Emulator is
accepted only for local/testing environments and a loopback address. The
placeholder Firebase client options deliberately do not activate a project.

| Decision | Effective contract |
| --- | --- |
| F01-API-001 | Firebase-verified commercial profile completion; mandatory mobile; no email/password/UID claims in the body; identity-scoped idempotency. |
| F01-API-002 | Fresh Firebase ID Token to isolated Customer Web cookie session exchange; no credentials in JSON. |
| F01-API-003 | Retired; Flutter uses Firebase ID Token directly. |
| F01-API-004 | Current Customer Web session logout only; no global provider revocation and no Admin session effect. |
| F01-API-005/006 | Canonical customer read and ETag profile patch; email is changed only through Firebase plus F01-API-017 identity sync. |
| F01-API-007/008 | Retired in favor of Firebase native password reset. |
| F01-API-009/010 | Retired; mobile update is direct profile patch after fresh Firebase reauthentication, with no SMS proof. |
| F01-API-017 `POST /auth/identity-sync` | New identity synchronization operation; resolves existing UID only, changes verified email without creating or merging accounts. |

### The contract, in the form the gate reads

Every operation this design governs, with the contract it runs under after it. Where a row
differs from the approved document's own row, this is the delta that changed it: the body of
`F01-API-001` loses email and password because Firebase owns the credential, `F01-API-002`
carries no credentials in JSON for the same reason, `F01-API-006` gains the mobile because a
verified reauthentication now allows a direct patch, and `F01-API-003`, `007`, `008`, `009`
and `010` are retired. The shapes below are checked against the controllers, not inferred:
`CustomerIdentityController::register` accepts exactly `PROFILE_FIELDS`, and the identity
sync calls `strictInput` with no fields at all.

Retired rows are in this table on purpose and are compared like any other: a retired
operation still has a contract, and the contract is that no route answers: the request is a
404, not an empty success. Editing one
means editing the index row in the same commit. Do not remove a retired row from the table
to get past the check; the check is the reason the retirement stays true.

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F01-API-001` | POST | /auth/register | `{mobile:EgyptMobile,display_name?:s150\|null,locale?:enum(ar,en)\|null}` | `Customer` — 201 new, 200 identical retry |
| `F01-API-002` | POST | /auth/session | `{}` | `Session` — 200; credentials in cookies only |
| `F01-API-003` | POST | /auth/mobile-token | `Retired — no request body` | Retired; Flutter uses Firebase ID Token directly |
| `F01-API-004` | DELETE | /auth/session | `{}` | `{revoked:bool}` — 200; Customer Web session only |
| `F01-API-005` | GET | /me | `{}` | `Customer` — 200 with opaque ETag |
| `F01-API-006` | PATCH | /me | `{mobile?:EgyptMobile,display_name?:s150\|null,locale?:enum(ar,en)\|null}` | `Customer` — 200 with updated ETag |
| `F01-API-007` | POST | /auth/recovery-requests | `Retired — Firebase native password reset` | Retired; no Laravel challenge response |
| `F01-API-008` | POST | /auth/recovery-completions | `Retired — Firebase native password reset action` | Retired; no Laravel completion response |
| `F01-API-009` | POST | /me/mobile-change-requests | `Retired — direct authenticated profile patch` | Retired; no SMS challenge response |
| `F01-API-010` | POST | /me/mobile-change-completions | `Retired — no SMS completion` | Retired; no SMS completion response |
| `F01-API-017` | POST | /auth/identity-sync | `{}` | `Customer` — 200 with ETag |

`DR-C02-CONTACT-001` is partially superseded: email becomes mandatory and verified for identity; Egyptian mobile remains mandatory contact. No marketing consent is inferred. Historical `TC-C02-EMAIL-OPTIONAL` remains traceable but is superseded. Operational authorization, privacy/retention, provider configuration, and deployment remain gated.

### Firebase project configuration checklist (OPEN / NOT ACTIVATED)

- Enable Email/Password and Google only. Disable Phone, Anonymous, and
  passwordless Email Link sign-in.
- Set one-account-per-email behavior, enable email-enumeration protection,
  and require the 12-character minimum with Firebase password-policy
  enforcement.
- Configure exact authorized Web domains, trusted verification/reset/change
  action destinations, and Android application/Google OAuth registrations.
- Keep development/testing and production projects separate. Restrict Google
  OAuth clients to approved application identifiers and signing fingerprints.
- Verify provider email templates and delivery, quotas, billing/cost controls,
  and revocation behavior before operational activation.
- Do not enable Firestore, Realtime Database, Storage, Cloud Functions, Phone
  Auth, or additional providers for this slice.

Owner-directed Firebase app registration (2026-12-07) was performed in project
`dental-shop-1f31a`:

| App | Firebase app ID | Platform identifier |
| --- | --- | --- |
| Dental Shop Customer Web | `1:603405248810:web:e70ebcd8b038163f3bd653` | Web |
| Dental Shop Customer Android | `1:603405248810:android:04135b0d00979bbc3bd653` | `com.dentalshop.customer` |

These are app registrations only. No authentication provider, authorized
domain, OAuth credential, email template, production identity, or real
customer-registration capability was enabled. No service credential or client
configuration secret was downloaded or committed. iOS registration was not
created because the checked-in bundle ID remains a placeholder. The checklist
above remains OPEN and production/live authentication is not activated.

## Historical SMS-first proposal (SUPERSEDED)

The following proposal and its owner-question sections are retained for traceability only. They are not authority for implementation.

## 1. Recommendation

Use a **password-first account with SMS one-time codes only to prove control of
the required mobile number**. Send a code for registration, forgotten-password
recovery, and a requested mobile-number change. Do not require an SMS code for
ordinary login. The phone number is the account identifier; email remains
optional contact information and is not a login or recovery fallback unless it
is separately verified and approved in a later decision.

This gives customers a familiar login, avoids repeated SMS cost, and keeps the
number-ownership proof for the flows where it is needed. Do not select an SMS
vendor or enable delivery as part of DEP-022 design approval.

For a customer who no longer controls their verified mobile, keep automated
recovery unavailable. Do not use optional email, security questions, or an
unreviewed support override to bypass that proof. A support-assisted recovery
process requires a separate reviewed identity-proof and audit procedure before
it can be offered.

## 2. Authority and traceability

| Source | Design constraint |
| --- | --- |
| DR-C02-CONTACT-001 | Egyptian mobile is required; email is optional. It approves neither OTP nor a provider. Operational contact is not marketing consent. |
| F01 FR-ACC-001 / BR-002 | Public browsing remains available where lawful; checkout requires an authenticated customer. No guest order. |
| F01 FR-ACC-005 / BR-069 / WF-10 | Registration requires Egyptian mobile, email is optional, and mobile ownership/recovery remain design decisions. |
| F01 TC-FR-ACC-001, TC-FR-ACC-005, TC-C02-EMAIL-OPTIONAL | Preserve anonymous-checkout denial, missing-mobile rejection, valid-mobile/email-absent registration, and no implied OTP or marketing consent. These scenarios are not execution evidence. |
| S02 §1, §4, F01-API-001..010 | Canonical envelope, Egyptian E.164 normalization, customer Web cookie vs. customer Mobile bearer separation, generic auth errors, authorization on every request, idempotency, correlation and redaction. Existing gated operations remain gated. |
| Effective S01 v1.2 | `customers.mobile` is normalized and unique; `password_hash` is nullable; `status` remains `active|disabled`; `auth_version` is independent and positive. Do not invent a pending status or hard-delete customer history. |
| S03 G03/G04/G13/G14 | Separate principals and channels, session/auth-version invalidation, strict input, atomic credential changes, safe challenge storage and verified evidence before affected runtime use. |
| S04 G03/G04 | Independent customer Web session/CSRF behavior and recovery behavior require actual integration evidence. |
| S05 DEP-022 / V01–V07 | Auth design and legal personal-data fields precede implementation. Contracts, schema, policy, integration, traceability and privacy/security evidence are separate gates. |

The source registry currently assigns F01-API-001..016. This proposal requires
a controlled API delta for registration challenge issuance and any newly
needed password-change/device-revocation operations. Allocate new stable
operation IDs only after owner approval and registry review; do not reuse,
renumber, or publish a route based on this proposal. Narrow the existing
F01-API-007..010 challenge proof semantics in the same review.

| Existing or proposed operation | Proposed use and contract delta |
| --- | --- |
| New public registration challenge operation | `POST /auth/registration-challenges`, request `{mobile}`, durable generic `202 {accepted:true,challenge_id}`. Return the same shape for every valid mobile; send only when the registration flow can proceed. Assign a new F01 operation ID after controlled approval. |
| F01-API-001 `POST /auth/register` | Add `challenge_id` and `verification_code` to the current required mobile/password and optional email/display-name request. Consume proof and create a verified customer atomically. No session/token in this response. Add the approved mutation idempotency contract. |
| F01-API-002 / 003 | Keep separate customer Web session and Mobile bearer login contracts. Require verified active customer and password. Generic failure for missing/disabled/unverified/wrong-password cases. |
| F01-API-004 / 005 | Revoke only the current Web session or Mobile token; `/me` returns the strict canonical customer projection. |
| F01-API-007 / 008 | Reuse the reserved recovery request/completion operations. Restrict `proof` to the approved one-time challenge and make recovery revoke all credentials atomically. |
| F01-API-009 / 010 | Keep request/complete separation. Require current-password re-entry for request, verify the proposed new mobile at completion, then change it and revoke all credentials atomically. |

The S01 delta to review after DEP-022 approval is `customers.mobile_verified_at`
(nullable UTC `DATETIME(6)`) and a typed, short-lived customer-auth challenge
table. The challenge row needs purpose, normalized target mobile, optional
customer reference, keyed proof digest, expiry, bounded attempt count and
consumption/revocation timestamps. It must not store password, plaintext code,
or the full registration form. Preserve existing customer status values and
the effective `auth_version` behavior. DDL and framework migration selection
wait for the controlled S01/S03 review; no migration is authorized here.

## 3. Decisions requiring owner approval

1. **Approve or reject the recommended DEP-022 authentication policy:**
   passwords for routine sign-in; SMS OTP only for registration proof,
   forgotten-password recovery, and verifying a new mobile number; no OTP on
   every login; optional email is not an authentication or recovery method;
   no selected vendor or live SMS delivery at this stage.
2. **Approve or reject the recovery boundary:** customers who lose access to
   their verified number cannot self-serve recovery or use an email/support
   bypass until a separate identity-proof and support SOP is approved.

If approved, these decisions close only the DEP-022 **policy/design decision**
within this stated scope. They do not approve production use, close DEP-017,
DEP-016 or session/security evidence, select a vendor, or certify legal
compliance. Security, Tech and Privacy still review the threat model, proof
storage and personal-data fields. The numerical challenge policy in §8 is a
technical proposal for that review, not an owner-approved setting.

## 4. Registration

1. Customer submits their Egyptian mobile number to a public registration
   challenge operation. Normalize local `01…` input once to `+20…` and validate
   against the canonical Egyptian mobile format. Do not create a customer or
   persist a password before proof succeeds.
2. Return a generic accepted response whether or not a registration can
   complete. Send a short-lived code only through the later approved delivery
   adapter. Apply per-IP, normalized-mobile, and global spend controls before
   dispatch. Never reveal that a number is already registered.
3. Customer submits the challenge reference, code, normalized mobile,
   password, and optional display name/email to the registration operation.
   In one transaction consume the one-time challenge, enforce unique mobile,
   create the customer with `mobile_verified_at`, hash the password, and
   record the minimal security audit event. Do not grant buyer/SKU eligibility.
4. Return the allowlisted `Customer` projection. Do not automatically create
   a Web session or Mobile bearer token; follow with the audience-specific
   login operation. This keeps registration semantics independent of client
   channel and avoids returning credentials in registration receipts.

An invalid, expired, reused, or exhausted challenge creates no account. Use
the canonical error envelope and correlation header without disclosing account
existence. Registration completion is idempotent under the approved S02
mutation-key policy; a replay never returns a code or creates another account.

## 5. Login and credential choice

- **Web:** use F01-API-002 with normalized mobile and password. Reject disabled
  or unverified accounts with a generic unauthenticated response. Regenerate
  the server session and CSRF proof on success. Never issue a bearer token to
  the Web client.
- **Mobile:** use F01-API-003 with the same credentials and a bounded,
  app-installation label as `device_name`. Return the opaque customer token
  once, with the canonical customer projection. Never issue an admin token.
- Require a verified mobile and active customer for both channels. Do not
  expose whether the account is missing, disabled, unverified, or has a wrong
  password. Do not add social login, email login, passwordless every-login
  codes, or a second factor in this DEP-022 decision.
- Use the shared S02 password bounds and a current server-side password hash
  implementation. The S02 customer minimum is still a candidate: Security
  must approve the exact customer password strength and breached-password
  screening policy; do not silently copy the stricter admin-only IDENTITY-02
  policy to customers.

## 6. Forgotten password and recovery

1. F01-API-007 accepts a normalized mobile and always returns the same
   `accepted` response. For an active account with a verified number, create a
   recovery challenge and request SMS delivery. Do not send recovery proof to
   optional/unverified email.
2. F01-API-008 accepts the challenge reference, proof, new password, and
   confirmation. Consume proof once and update the password atomically. A
   successful recovery increments `auth_version`, revokes all customer Web
   sessions and Mobile tokens, and returns a neutral completion result. Require
   a fresh login; do not silently authenticate the recovery request.
3. Expired, denied, unknown, and exhausted challenges return non-enumerating
   responses. Record only bounded reason codes and correlation, not the code,
   password, or full mobile.

If the customer cannot receive a code at their verified number, stop the
self-service flow. The optional email address is not an alternate proof.
Support-assisted recovery remains unavailable until an independent reviewed
process defines evidence, authority, notification, audit, and appeal handling.

## 7. Mobile-number change

- Require an authenticated customer, current-password re-entry, and proof sent
  to the proposed new number. F01-API-009 creates a pending challenge only; it
  does not replace the current mobile.
- F01-API-010 verifies the challenge and uniqueness under a transaction/unique
  constraint, updates `mobile` and `mobile_verified_at` together, increments
  `auth_version`, and revokes all existing sessions/tokens. Preserve the
  historical account and order attribution.
- Do not expose whether the target number belongs to another account. Never
  update a number directly through F01-API-006. Security notifications to an
  old number are desirable but their delivery channel remains subject to the
  notification/provider and privacy gates.
- Lost access to the old number follows §3's recovery boundary; do not allow a
  mobile change to become an account-recovery bypass.

## 8. Challenge handling, rate limits and abuse controls

**Candidate security defaults for Security/Tech review:** six-digit
cryptographically random code; five-minute expiry; one successful use;
maximum five verification attempts; resend cooldown of at least 60 seconds;
resend invalidates the previous code. Store a keyed digest, purpose, target
mobile, optional customer ID, expiry, attempt count and consumed/revoked
timestamps. Compare safely and consume under a row lock/atomic conditional
update. Never store or log plaintext codes.

Apply S02's existing public/login throttle baseline (public IP/principal
120/minute and login 5/minute per identity+IP plus aggregate IP) and add
challenge-send and verification limits by IP, normalized mobile, challenge,
and operation. Security must set final caps, lockout progression and denial
behavior from a threat review. Finance/Owner must approve a daily/global SMS
spend ceiling before a provider can be enabled. Use the existing Laravel
rate-limit/cache foundation with atomic production storage; do not introduce
Redis or a CAPTCHA provider by default.

Use generic responses and similar timing for known/unknown accounts. Throttle
before vendor dispatch, deduplicate identical active sends, cap resend abuse,
and emit provider spend/failure counters without raw phone numbers. Vendor
timeouts must not create a second code or send attempt with a new business
intent until the prior delivery state is resolved safely.

## 9. Customer Web session design boundary

Use Laravel's distinct customer cookie guard, `Secure` + `HttpOnly` cookie,
approved `SameSite` mode, session regeneration, CSRF protection, exact origin
and credential allowlists, and no bearer fallback. Keep the customer cookie
namespace isolated from Super Admin. Do not store a Web session credential in
local/session storage or URL. `/api/v1/me` is the only current-principal
projection and must return the caller's allowlisted customer DTO.

Idle/absolute expiry, cookie host/path, cross-tab behavior, CSRF topology, and
simultaneous-session policy belong to the next session-topology review after
DEP-022 approval, with S03-G03/S04-G03 evidence. This proposal does not assign
durations or deployment origins.

## 10. Flutter authentication and token lifecycle

Keep the current Flutter architecture: Auth routes → AuthCubit → repository →
AuthDataSource → `ApiConsumer`, GetIt registration, `UserSession`, and existing
`CacheConsumer`/secure-storage boundary. No Riverpod, OAuth rewrite, new
networking stack, or architectural migration is justified.

The inherited send-OTP/verify-OTP/resend-OTP endpoints and UI are not approved
commercial policy. After DEP-022 approval, replace or reshape only the auth
feature contracts/models and states to match the approved customer operations.
Keep the app-wide fake-data switch enabled outside explicitly isolated
synthetic integration. No real SMS, account, or API host is enabled by this
design.

On successful login, store only the bearer token through the existing secure
storage (`secure: true`). Store the allowlisted customer projection separately
without the raw response, token, password, or OTP. On app restart, restore the
secure token, keep protected routes unavailable, call `/api/v1/me`, and expose
the cached user only after current server validation. On 401/disabled/revoked,
clear secure token and private customer state, then return to sign-in; avoid
global logout events for public auth failures or stale request epochs. Logout
requests F01-API-004 for the current token and clears local credentials even
when transport fails, while showing no claim that remote revocation succeeded.

The API token is returned once, scoped to the customer guard, revocable server
side, and never refreshed by a client-held refresh token. The approved session
topology phase must set token expiry/renewal behavior and device-revocation
policy before live integration. Password recovery, password replacement,
mobile change, or disablement revokes all tokens through `auth_version` and
server-side revocation checks.

**Current Flutter findings to carry into implementation:**

- `GeneralConstants.useFakeData` is `true`; Auth DI otherwise selects the
  inherited API source. Do not flip the flag as part of design.
- `AuthEndpoints` still names send/verify/resend OTP routes; these are
  placeholders, not approved API contracts.
- `UserSession.saveUser` stores the entire raw auth response in regular cache
  even though it also writes the token securely. Change this before approved
  API integration so tokens never enter regular cache.
- `UserSession.getUser` can restore a token and customer payload without
  server validation. Gate private route readiness on a successful `/me`.
- `AuthInterceptor` broadcasts every 401 globally. Scope invalidation to
  protected customer requests/current session epoch so bad credentials on
  public login do not trigger stale-session behavior.
- The strict `UserModel.fromCustomerJson` already matches F01's canonical
  projection. Use that projection on auth and `/me`; keep permissive legacy
  decoding only where existing fake fixtures still require it.

These are implementation findings, not authorization to change Flutter
architecture or enable live integration.

## 11. Disablement and revocation

Keep the existing `customers.status` values. An authorized disable action
sets `disabled`, increments `auth_version`, and revokes all persisted customer
sessions/tokens in one transaction. Every protected request checks current
status and `auth_version`; a stale token cannot remain valid because a client
cache or UI still believes the customer is signed in. Preserve customer,
order, and audit history. The permission for who may disable accounts is not
granted by this proposal and remains subject to the affected F14 permission
review.

F01-API-004 revokes the current Web session or current Mobile token. Password
recovery and disablement revoke all sessions. Any new “list/revoke another
device” feature needs an explicit F01 requirement and controlled API delta;
do not add it implicitly here.

## 12. Privacy and security boundaries

- Collect only required mobile, password hash and fields already allowed by
  F01; email and display name remain optional. No marketing consent is
  inferred. Do not add date of birth, national ID, clinic credentials,
  professional status, or contact lists.
- Normalize mobile once and protect it as PII. Keep provider payloads and
  challenge material out of audit logs, cache, analytics, crash reports, and
  URLs. Use request IDs and safe reason codes.
- Use a separate customer principal/guard, explicit DTO allowlists, strict
  validation, CSRF for Web, bearer only for Mobile, and server-side
  authorization/ownership on every request. Account identity grants no SKU
  eligibility or admin authority.
- Apply retention, data-subject rights, challenge disposal and backup/restore
  handling only after the applicable DEP-017/DEP-016 decisions. Do not delete
  historical business records or claim legal compliance from this design.
- Keep login/recovery error responses generic; prevent credential stuffing
  with throttling and safe observability. No plaintext password, OTP, token,
  or full personal data in logs.

## 13. Staged work and dependency boundaries

| Stage | Work that may proceed | Gate that applies |
| --- | --- | --- |
| A — DEP-022 design decision | Approve/revise §3; Security/Tech/Privacy review threat assumptions and personal-data fields. | This decision is requested now. |
| B — synthetic customer-auth slice | Controlled operation/schema delta, fake challenge delivery adapter, Laravel routes, React/Flutter DTO fixtures, negative and expiry/race tests using synthetic identities. No real SMS or account. | DEP-022 policy approved; local synthetic environment and S02 contract/schema review. DEP-016/017 operational closure is not a prerequisite for isolated synthetic tests. |
| C — session topology and permissions | Decide Web cookie/CSRF/expiry/session policy, mobile token lifetime/device revocation, and affected least-privilege operations. | Begin after DEP-022 approval, per owner instruction. Security design and S03/S04-G01/G03/G04 evidence are separate. |
| D — integration and operations | Select/contract provider, configure origins/secrets, deploy controlled integration, test browser/device sessions, notification delivery, audit access, disposal, restore and incident response. | Applicable DEP-016/017/018/026/038 and runtime evidence; no production use until each is independently closed. |

The remaining open operational dependencies do not block stages A or B when
their work is strictly isolated and synthetic. Do not mark integration or
operational acceptance complete based on fixture evidence.

## 14. Acceptance evidence to collect after approval

- Contract/schema: exact registration challenge and completion shape,
  nullable/absent semantics, generic response, canonical mobile projection,
  response headers, stable new operation IDs, and preserved historical IDs.
- Synthetic backend: duplicate and disabled numbers, registration without
  proof, invalid/expired/reused/exhausted codes, resend invalidation, recovery
  enumeration, concurrent challenge consumption, mobile uniqueness race,
  password recovery revocation, auth-version invalidation, and no raw secrets.
- Customer Web: cookie and CSRF isolation, login regeneration, generic
  failures, expired/disabled `/me`, logout and no token in browser storage.
- Flutter: canonical DTO parser, secure-only token persistence, `/me`-gated
  restoration, stale 401 handling, logout failure behavior, fake-data boundary,
  and no auth-token leakage through ordinary cache.
- Security/privacy: throttle and spend-cap behavior, log/cache/crash redaction,
  retention/holds/disposal and restore evidence as each dependency stage
  applies. Real browser/device and provider tests remain `NOT RUN` until
  separately authorized and configured.
