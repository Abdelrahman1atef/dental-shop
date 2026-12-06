# Owner decisions — Communications provider direction

Date: 2026-12-06. Status: APPROVED (provider selection and roadmap only).

## DR-F13-COMMS-001

Exact owner approval:

> أعتمد Gmail API للبريد التشغيلي وFCM لإشعارات الموبايل ضمن الخطة الرئيسية، مع الحفاظ على IDENTITY-03 وإبقاء البوابات التشغيلية مفتوحة. سجل القرار وادمجه في خطة المشروع دون بدء التنفيذ الآن.

Approved effect: Gmail API (OAuth 2.0 send-only) is the initial operational email provider, subject to verified feasibility and authorized configuration. FCM is the selected transport for existing optional mobile order-status push under GAP-28 / FR-NTF-001 / BR-065. Integrate in roadmap sequence 9 (F13/F11), with minimal event contracts and mandatory communication evidence at their owning earlier stages. No coding, real sending, deployment, billing, scope expansion or operational gate closure authorized by this decision.

The owner expressly preserves the previously approved IDENTITY-03 Firebase customer authentication design (approval on 2026-12-06). Native Firebase email verification/reset remain separate from Gmail operational delivery. Egyptian mobile is mandatory for contact/delivery only; email is mandatory and verified; Email/Password and Google via Firebase; no customer SMS OTP. Laravel/MySQL retain commercial authority; admin TOTP and Flutter architecture remain unchanged. The repository's historical SMS-first proposal and optional-email authentication wording must not override that decision. Full controlled IDENTITY-03 contract/schema/documentation update remains assigned to that slice; this record does not certify it as implemented.

See [communications plan](../../development/F13_COMMUNICATIONS_PLAN.md), [roadmap](../../development/IMPLEMENTATION_ROADMAP.md), [F13](../../features/F13.md), and [dependencies](../../delivery/dependencies.md). DEP-026 provider direction selected; consent, platforms, event catalogue, privacy, token handling, actual delivery and operational evidence remain open. Preserve C-14 / DEP-008 and DEP-011, DEP-016/017/038 and other applicable gates. No implied marketing consent or new notification channel/recipient event scope.
