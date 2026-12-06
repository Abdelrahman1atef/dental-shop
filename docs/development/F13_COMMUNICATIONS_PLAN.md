# F13 — Communications integration plan

Date: 2026-12-06. **Provider direction APPROVED; implementation TODO; detailed design and live integration gates OPEN.** Authority: [DR-F13-COMMS-001](../governance/approvals/OWNER_DECISIONS_2026-12-06_COMMUNICATIONS.md). Planning baseline: main `bd9ff377f32f9b5a3d41c4962013138e55a0de21`. This is a consolidated controlled roadmap addendum, not authorization to start coding or a blanket approval of the submitted communications proposal.

## 1. Scope and architecture

Preserve IDENTITY-03 (Firebase Auth, native verification/reset, Google via Firebase, Laravel Web session and Flutter native token lifecycle) and Admin TOTP. Do not create direct Google customer OIDC, Laravel customer passwords/refresh tokens, custom OTP, alternate recovery, Firestore or Supabase. Gmail is independent of authentication. Laravel/MySQL own business events, identity mapping, subscriptions, authorization, delivery intent and evidence. Reuse the modular monolith, S02/S03 and existing database queue configuration, durable notification_events and scheduler recovery. No new broker, Redis, microservice or generic event framework.

Approved direction: Gmail API with delegated OAuth send-only for operational email; FCM HTTP v1 for existing optional own-order mobile status notifications. Provider selection does not authorize new event/channel mappings. Keep transport interfaces small and replaceable; use fakes for synthetic tests.

Observed baseline: F13 defines FR-NTF-001..003, BR-065, PushSubscription, NotificationEvent and AdminAlert; API registry contains F13-API-001..011. Laravel queue config defaults to database; Flutter pubspec includes firebase_core, firebase_messaging and flutter_local_notifications. This establishes design/configuration/dependency presence only, not active functionality. Inspect actual migrations, routes, models, queue jobs, Flutter initialization and tests at the assigned implementation stage. Do not activate inherited Remote Config or Pusher.

## 2. Event/channel boundaries

| Requirement | Disposition |
| --- | --- |
| F01 verification/recovery | Native Firebase; IDENTITY-03; Gmail outage must not couple to login/recovery |
| FR-NTF-001 / BR-065 / GAP-28 | Optional own-order mobile FCM after DEP-026; no marketing; failure never changes business state or blocks purchase |
| FR-NTF-002 / C-14 / DEP-008 | Required notice evidence before second delivery attempt; channel/evidence remains to be approved; Gmail candidate only; acceptance alone insufficient |
| FR-NTF-003 / DEP-011 | Accurate failed/delayed/pending refund communication; channel mapping remains open; no invented refund deadline or completed state |
| Existing internal AdminAlert | Preserve current approved rules, no new external channel or grant |
| Restock interest DEP-023 | Separate consent/channel decision; no inferred marketing consent |

Web Push, new inbox/history/read/unread/badges, broadcast/topics, welcome/order-receipt email expansion, extra reports/attachments/security emails and iOS platform expansion are not approved by this decision. Evaluate only if existing approved requirements justify them or owner explicitly extends scope. Do not infer new admin permissions.

## 3. Delivery service and database

Reuse S03 BE-D11 and applicable lease/fencing, after-commit, retry and recovery rules. Record durable intent atomically with approved domain event, deterministic dedupe per authorized event/channel/target. Rollback produces no send. Dispatch after commit; scheduler recovers undispatched due and stale records. Worker claims a bounded lease, verifies recipient, consent and current business source, renders approved versioned AR/EN template, calls provider outside DB transaction, then records a fenced outcome. Use existing pending/processing/sent/failed/unknown semantics where defined; sent means provider accepted, not recipient delivery or evidence of C-14. Ambiguous timeouts remain unknown; do not blindly retry an unknown send or claim exactly-once delivery. Bounded exponential backoff with jitter and provider Retry-After for definitely retryable failures; permanent failure stops; review/reconciliation for unknown delivery. Do not invent retry grants. No raw credentials, private notification content or tokens in logs or queue payloads; use safe IDs/correlation and reason codes. Reconcile exact fields, constraints and retention with effective S01/S03 and DEP-017 before implementation. No new durable data store.

## 4. Gmail operational email

Use dedicated sender account with 2-Step Verification and separate OAuth credentials from customer Google Sign-in. Use https://www.googleapis.com/auth/gmail.send only; no inbox/read/modify scopes, App Passwords or primary SMTP. Use maintained OAuth/HTTP library, send MIME UTF-8 text and HTML via Gmail users.messages.send; escape templates, validate recipients from authorized event context, never expose arbitrary recipient/send endpoint. Keep client secret and refresh token in secure backend deployment environment; placeholder config only in repository, no credentials in chat/Project Files. Serialize refresh as appropriate; short-lived access-token cache protected; invalid_grant or revoked refresh token pauses sends and requires controlled owner reauthorization. Rate limit against both API quota and mailbox/anti-abuse limits; operational health and failed/unknown delivery visibility without secrets. No inference of delivery from message ID.

Integration gate checklist: dedicated mailbox and owner authorization, Google Cloud project/API enablement, separate OAuth client/redirect, appropriate audience, offline authorization, publishing/verification/brand/domain requirements, safe token renewal and revocation drill, actual quota/volume review, controlled real sends and operational fallback plan. Testing mode can issue seven-day refresh tokens for applicable scopes. Publishing does not waive sensitive-scope review. No custom domain is assumed; verify compliant feasibility before launch. If blocked, present an alternative for owner approval, never silently switch transport. Keep native Firebase verification/reset unaffected.

## 5. FCM mobile delivery

Use existing Flutter architecture (Cubit/Bloc, GetIt, Repository/DataSource, ApiConsumer, CacheConsumer); reuse existing SDK dependency where compatible. Use FCM HTTP v1 with appropriately scoped backend credentials, environment isolation and no client-side sending. Authorized active customer binding, encrypted device token storage, safe lookup/deduplication and explicit permission/revocation. On opt-out, token rotation, logout and account switch stop delivery to prior binding; handle offline logout safely and verify rebind ownership. Multiple installation subscriptions can be technical targets, not a device-session management feature. Revalidate consent and active customer before sending. Use minimal non-sensitive payload with trusted internal order route; fetch current authorized data when tapped; no sensitive order/address/refund data on lock screen. Test permission denial, foreground/background/terminated handling and duplicate-display prevention. Remove confirmed invalid tokens (UNREGISTERED; INVALID_ARGUMENT only with validated payload and token-specific failure), not unrelated devices. Android runtime permission as applicable; APNs only if iOS target is authorized. No Web Push by default.

Preserve existing S02 F13-API-001 POST /api/v1/mobile/push-subscriptions, F13-API-002 DELETE /api/v1/mobile/push-subscriptions/{id}, F13-API-003 GET /api/v1/admin/notifications, existing response/authorization/idempotency conventions and no raw token projection. F13-API-004..011 unchanged. Inspect registry and effective contracts before allocating any necessary new ID; no new customer notification history endpoint or arbitrary-send API. Admin monitoring only with explicit existing approved grant.

## 6. Work packages (planning labels, not canonical task IDs)

| Label | Stage | Work and acceptance |
| --- | --- | --- |
| COMM-P01 | Now | Record provider decision and roadmap; documentation only |
| COMM-P02 | Current identity slice | Existing IDENTITY-03 completion and review; no new transactional delivery work |
| COMM-P03 | Owning F03/F04/F08, F05/F09/F12 stages | Define validated source events; enforce C-14 evidence in fulfillment and accurate refund semantics; no external call under DB lock; no postponement of mandatory C-14 control |
| COMM-P04 | F13 design | Resolve DEP-026 platform/consent/events, privacy/retention, exact DDL/API and grants; confirm provider feasibility |
| COMM-P05 | F13 synthetic | Durable intent, lease/worker/scheduler, AR/EN templates, fake transports; MySQL dedupe/races/rollback |
| COMM-P06 | F13 synthetic then authorized integration | Gmail adapter/OAuth lifecycle/runbook; fake renewal, revocation, quota, ambiguous outcome; live setup separately authorized |
| COMM-P07 | F13 synthetic then authorized integration | FCM adapter, subscriptions, Flutter permission/refresh/tap; owner isolation, token cleanup and actual device verification separately |
| COMM-P08 | F13 | Existing scoped admin monitoring/read projection; negative authorization and safe failure visibility |
| COMM-P09 | Integrated acceptance | Actual provider, device, worker, failure recovery and cost/volume evidence; operational gates separately reviewed |

Maintain sequence 9 with F11. Earlier independent features continue; bring forward only minimal contracts and necessary approved evidence for their own acceptance. Do not start F13 implementation now. At the assigned stage inspect repository, allocate task IDs if needed, update effective DB, API index/OpenAPI, permissions, traceability, test evidence and operational runbooks. Preserve historical approved documents.

## 7. Acceptance and gates

All implementation/provider tests NOT RUN for this decision. Required future local evidence: actual MySQL dedupe/constraints/concurrency, worker lease fencing/crash recovery, rollback/unknown outcomes, fake OAuth expiry/revocation/quota and FCM invalid-token cases, consent/ownership/logout/switch, foreground/background/tap, trusted links and no secret leaks, C-14 proof rejection and refund truth, AR/EN and existing identity/admin regression. Use only affected app checks/builds. Controlled real provider/browser/device tests separately authorized; no CI dispatch or deployment without owner approval. No synthetic acceptance closes runtime gates.

DEP-026 provider selected, platform/consent/event catalogue/token/privacy/actual delivery evidence OPEN (integration-blocking for affected push); DEP-008/C-14 and DEP-011 retain existing controls; DEP-016 restore, DEP-017 privacy/processor/retention and applicable DEP-019/038, provider authorization, domain, quotas, worker topology and platform configuration remain open. Owner involvement deferred to affected integration stage: authorize dedicated mailbox/cloud projects, consent/event mapping, secure deployment config, legal/security review, actual delivery and costs. No paid service, production Firebase activation or new infrastructure authorized.

## 8. Provider references

- Gmail send: https://developers.google.com/workspace/gmail/api/reference/rest/v1/users.messages/send
- Gmail scopes: https://developers.google.com/workspace/gmail/api/auth/scopes
- OAuth lifecycle: https://developers.google.com/identity/protocols/oauth2
- OAuth production readiness: https://developers.google.com/identity/protocols/oauth2/production-readiness/overview
- Gmail mailbox limits: https://support.google.com/mail/answer/22839
- Gmail API quota: https://developers.google.com/workspace/gmail/api/reference/quota
- FCM HTTP v1: https://firebase.google.com/docs/cloud-messaging/send/v1-api
- FCM token management: https://firebase.google.com/docs/cloud-messaging/manage-tokens
- Flutter FCM: https://firebase.google.com/docs/cloud-messaging/flutter/get-started

Reverify actual provider requirements at integration. This record is documentation only; no configuration, code, migration, provider send, tests or CI are performed by this decision.
