# سجل قرارات المالك الأحدث — مرجع الجلسة الجديدة

**التاريخ:** 2026-11-22  
**المرجع:** Governance v39 مع إضافة قرارات المالك اللاحقة فقط.  
**الحالة:** القرارات أدناه APPROVED؛ لا تعني اعتماد التصميم أو التطوير أو الإطلاق.

## DR-CLOSE-001 — APPROVED
> Scope: Keep the approved single-seller Pilot with Customer Web, Customer Mobile, and Super Admin; Supplier Dashboard later.

**الأثر:** Single-Seller 1P بثلاث واجهات، Supplier Dashboard و3P خارج المرحلة الحالية. ميزات GAP28–36 المعتمدة باقية.

## DR-CLOSE-002 — APPROVED
> Gap review closure: I approve administrative closure as TRIAGED / ACTIONS TRANSFERRED. This is not implementation or launch sign-off.

**الأثر:** المراجعة الإدارية مغلقة، لكن عناصر التنفيذ والتحقق والتكامل والإطلاق ما زالت مفتوحة حسب الأولوية.

## DR-GAP14-COD-001 — APPROVED
> أعتمد قرار تعديل GAP-14: العميل يؤكد طلب COD مرة واحدة عند Checkout، دون تأكيد إضافي، وتُلغى قاعدة انتهاء الطلب بعد 24 ساعة بسبب عدم وجود تأكيد ثانٍ. تبقى باقي قواعد الإلغاء والمخزون والمراجعة التشغيلية المعتمدة كما هي. سجل القرار وحدد المستندات المطلوب تعديلها.

**الأثر:** تأكيد COD مرة واحدة، حجز المخزون/تثبيت السعر عند النجاح، 30 دقيقة إلغاء ذاتي بدءًا من نجاح Checkout، لا إلغاء/تحرير مخزون تلقائي بسبب عدم وجود تأكيد ثانٍ بعد 24 ساعة. تبقى موافقات الاسترداد والـ15 دقيقة للدفع الإلكتروني وكل القواعد الأخرى.

## DR-C02-CONTACT-001 — APPROVED
> أعتمد C-02: رقم الموبايل المصري إلزامي لحساب العميل والتواصل التشغيلي بشأن الطلبات، والبريد الإلكتروني اختياري. لا تعتمد آلية OTP أو مزود إشعارات محدد دون مراجعة التصميم. سجّل القرار، ثم راجع فقط نقاط الأعمال الأخرى التي تمنع اعتماد التصميم، مع تأجيل الباقي.

**الأثر:** موبايل مصري إلزامي، بريد اختياري، التحقق الآلي/OTP والمزود وقنوات التواصل لا تُعتمد ضمنيًا. قواعد الخصوصية وأهلية الشراء منفصلة.

## ما زال OPEN أو HOLD
- `DG-01..DG-07`: بوابات الاعتماد النهائي للوحدات المعنية (لا تمنع بداية التصميم العام).
- `C-14`: قناة إخطار تشغيلي مثبتة قبل محاولة التوصيل الثانية؛ **INTEGRATION-BLOCKING**.
- قانون/ضرائب/فواتير/خصوصية/أهلية منتجات/استضافة/اختبارات استعادة/عقود وموردون وشحن/رأس مال: حسب بواباتها، ولم تُعتمد ضمن هذه القرارات.
- `A-02` وتطوير Supplier Marketplace لاحقًا: **HOLD / POST-PILOT**.

**ملاحظة توثيقية:** ملف `Dental_Pilot_Owner_Decisions_and_Review_Closure_2026-11-22.md` السابق يحتوي سؤالًا تاريخيًا عن تأكيد COD؛ هذا السؤال **محسوم** بقرار `DR-GAP14-COD-001` الأحدث، ولا يُعاد فتحه.

## Controlled owner decision — 2026-12-06

### DR-CUSTOMER-AUTH-001 — APPROVED

The owner approved the integrated IDENTITY-03 Firebase Authentication design and all recommendations in the implementation authorization dated 2026-12-06. Firebase Authentication is the sole customer credential and identity provider. Email is required and verified; Egyptian mobile remains required for operational contact and delivery but is not an authentication or recovery factor. Customer Web uses a Laravel-controlled, seven-day cookie session after Firebase ID-token exchange; Flutter uses native Firebase ID tokens. Google and Email/Password are the approved Firebase providers. Firebase native verification, reset, linking, revocation, and token lifecycle are used within the stated boundaries. Laravel/MySQL remain authoritative for commercial identity mapping, status, ownership, and authorization. Customer local passwords, SMS/Email OTP, local recovery challenges, and customer mobile bearer tokens are not effective customer-authentication mechanisms.

This is a controlled partial supersession of `DR-C02-CONTACT-001`: Egyptian mobile remains mandatory and email becomes mandatory as the verified authentication identity. Its exclusions of marketing consent and assumed mobile ownership remain. No phone verification is implied.

This decision authorizes synthetic implementation only. It does not activate a Firebase production project, authorize real customer data, deploy, purchase paid services, run GitHub Actions, or close DEP-016/017/018/022, DG-06, S03-G03, S04-G03, S04-G01/F14-API-013, provider, privacy, legal, or launch gates. The SMS-first IDENTITY-03 proposal is superseded and must not be implemented alongside this design. See [effective IDENTITY-03](../../development/IDENTITY-03_DESIGN.md#approved-firebase-design-2026-12-06).
