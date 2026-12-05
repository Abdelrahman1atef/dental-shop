# Dental Shop — Technical Design Master Handoff & Engineering Rules

**Version:** 1.0 | **Date:** 2026-12-04 | **Purpose:** Project Files / new-session starting point  
**Status:** APPROVED decisions + PROPOSED standards for review; NOT final technical design, NOT build or launch sign-off.  
**Language:** Arabic discussion and documentation where useful; English code, identifiers, comments and technical contracts.  
**Scope:** technical design of Customer Web, Super Admin Web, Laravel Backend, MySQL and shared API. Flutter architecture is explicitly out of this design review; Flutter remains an approved Pilot application and API consumer.

## 0. تعليمات ملزمة للجلسة الجديدة

اقرأ هذا الملف ومصادر المشروع أولًا. تصرف كـSenior Solution Architect, Software Engineer, Business Analyst, API/Database Designer and QA Lead. هدفك تصميم متجر أسنان 1P صغير قابل للتنفيذ والتشغيل والصيانة، وليس منصة enterprise أو marketplace أو تصميمًا للتوسع الافتراضي. اكتب الرد بالعربية حتى لو كتب المالك بالإنجليزية. لا تسأل عن شيء موجود في المصادر أو القرارات. لا تعِد فتح قرار معتمد إلا عند تعارض حقيقي أو طلب المالك. لا تبدأ كتابة التطبيق أو إنشاء ملفات نهائية لمجرد وجود مسودة تصميم. ركّز على موضوع الجلسة المحدد، واعمل حتى تصل إلى تصميم مفصل قابل للمراجعة، واسأل سؤالًا واحدًا فقط إذا كان قرار المالك لازمًا. القرارات الهندسية الروتينية يختارها الفريق وفق القيود ويصرح بها؛ القرارات التجارية الجديدة لا تُخترع.

**سياسة الحفظ:** طلب المالك سابقًا عدم تصدير ملفات التصميم قبل تأكيده. طلبه الأحدث يسمح بإعداد هذا الملف المرجعي الآن لتنظيم الجلسات، وبحفظ نتائج كل جلسة بعد تأكيدها. أثناء النقاش لا تصدّر مسودات متكررة. في نهاية كل جلسة اعرض نتيجة المراجعة والقرارات المتبقية، واطلب اعتمادًا واضحًا؛ بعد التأكيد احفظ ملف نتائج الجلسة الواحد المحدد في الخطة، بملخص قابل للتتبع ومحتوى التصميم نفسه. إذا بقي Gate مؤثر فاحفظه صراحة ولا تصفه بأنه مغلق. الحزمة النهائية الموحدة لا تصدَّر إلا بعد اعتماد الجلسة الخامسة. لا تدّعِ رفع أي ملف إلى Project Files دون تحقق؛ إذا لم تكن أداة الرفع متاحة قدم رابط تنزيل ليضيفه المالك. لا تستبدل المصادر المعتمدة أو Flutter rules.

## 1. مصادر الحقيقة وقراءة السياق

1. أحدث قرارات المالك الصريحة، بما فيها TECH-001..003 أدناه وقرارات الأعمال اللاحقة لـv39.
2. Governance v39 (`PILOT-DECISIONS-2026-11-22.39`) / GAP01–37، مع deltas المعتمدة.
3. `Dental_Shop_Business_Documentation_Baseline_v1.0.zip` — baseline مرشح لاعتماد المالك (CANDIDATE FOR OWNER ACCEPTANCE). المتطلبات التجارية المعتمدة داخله لها سلطة مصدرها، لا تصبح المقترحات معتمدة لمجرد وجودها بالحزمة.
4. `Dental_Shop_Tech_Stack_v1.0.md` — TECH-001؛ التقنيات الأساسية معتمدة، أما supporting stack فقد عُدّل واعتمد في TECH-002 أدناه.
5. `Dental_Shop_Technical_System_Design_v1.0.zip` — مسودة تاريخية PROPOSED، لا تعتمد تلقائيًا قراراتها ADR-001..014 أو امتداداتها أو طبقاتها؛ إذا تعارضت مع التبسيط المعتمد فتُراجع. لا تعتبرها ERD أو OpenAPI نهائيًا.
6. `.agents.rar` — مرجع تنظيم الـAgents وطريقة العمل من Flutter، وليس مصدر قواعد أعمال أو سببًا لاعتماد Flutter architecture في هذه المرحلة.
7. هذا الملف ينقل القرارات والمعايير المقترحة وخطة الجلسات. ملفات نتائج الجلسات المعتمدة الأحدث تضاف إلى سجل القرار دون تجاوز قواعد الأعمال.

### مسار القراءة داخل Business Baseline

| Path (داخل ZIP) | Purpose |
|---|---|
| `docs/README.md`, `docs/business/product.md` | النطاق وطريقة القراءة |
| `docs/governance/authority.md`, `business-rules.md`, `gates.md` (داخل governance) | السلطة والقواعد والبوابات |
| `docs/governance/approvals/LATEST_OWNER_DECISIONS_REGISTER_2026-11-22.md` | قرارات المالك الأحدث |
| `docs/governance/evidence-v39/01_scope_and_approved_decisions.md`, `02_open_items_and_launch_gates.md` | قرارات v39 والأدلة |
| `docs/features/F01.md` … `F14.md` | المتطلبات وقواعد الأعمال والبيانات والاختبارات لكل Feature |
| `docs/architecture/contracts.md`, `permissions.md`, `non-functional.md`, `relationships.json` | العقود والصلاحيات وNFR والعلاقات |
| `docs/architecture/supporting/model.json`, `06_Data_Dictionary_and_ERD.xlsx`, `08_API_Integration_Specs.md` | أدلة النموذج والـAPI المرشحة؛ لا تُعتمد بلا مراجعة |
| `docs/delivery/readiness-matrix.md`, `open-decisions.json`, `dependencies.md` | Gates والاعتماديات |
| `docs/audit/requirements-traceability.json`, `test-traceability.json`, `final-validation-report.md` | التتبع ونتائج التحقق وحدوده |
| `docs/design/README.md` | كل التصاميم البصرية السابقة و64 شاشة LEGACY / SUPERSEDED؛ المتطلبات الوظيفية باقية |

لا يلزم استعراض كل مصدر تاريخي غير مؤثر. عند تعارض استخدم المصدر الأعلى وأثبت الدليل وسبب الاختيار.

## 2. Business Context — غير قابل للتغيير ضمن قرار تقني

- Single Seller (1P): Customer Web + Customer Mobile + Super Admin. Supplier Dashboard، Third-party Marketplace خارج Pilot.
- DR-CLOSE-001: النطاق المذكور؛ DR-CLOSE-002: إغلاق مراجعة الفجوات إداريًا فقط (TRIAGED / ACTIONS TRANSFERRED)، وليس جاهزية بناء أو إطلاق.
- DR-GAP14-COD-001: تأكيد COD مرة واحدة عند نجاح Checkout، حجز المخزون وتثبيت السعر وبداية 30 دقيقة للإلغاء الذاتي، دون تأكيد ثانٍ أو انتهاء تلقائي بعد 24 ساعة بسببه؛ بقية الضوابط باقية. حجز الدفع الإلكتروني 15 دقيقة وفق قواعده.
- DR-C02-CONTACT-001: موبايل مصري إلزامي للحساب والتواصل التشغيلي، البريد اختياري؛ لا يفترض OTP أو مزودًا أو موافقة تسويقية. أهلية SKU المقيد منفصلة.
- GAP-21: لا Guest Checkout. GAP-25: لا Split Shipment. GAP-18/22: العربية والإنجليزية للتطبيقات. GAP-30: عنوان لكل طلب لا دفتر عناوين محفوظ. GAP-37: لا تحليلات مشتريات شخصية مستقلة للعميل.
- GAP-17: فصل الدفع والتحصيل والمطابقة؛ مراجعة يومية ومطابقة أسبوعية، اعتماد المالك وفق القواعد، التحقيق في الفروق قبل التسوية، 2FA لمستخدمي السجلات المالية حسب المتطلبات المعتمدة. لا تفترض طريقة 2FA من اختيار Sanctum.
- لا تغيّر تفاصيل الإلغاء والمراجعة التشغيلية والمخزون والتكاليف والاسترداد والإشعارات والخصوصية والأهلية المعتمدة. ارجع إلى Feature وBR لكل تفصيل.

| ID | Feature |
|---|---|
| F01 | Identity and Customer Eligibility |
| F02 | Product Catalog |
| F03 | Cart and Checkout |
| F04 | Order Management |
| F05 | Fulfillment and Delivery |
| F06 | Inventory and Quality Control |
| F07 | Purchasing and Distributors |
| F08 | Payments and Finance |
| F09 | Returns Refunds and Claims |
| F10 | Pricing Bundles and Campaigns |
| F11 | Reports and Analytics |
| F12 | Customer Service |
| F13 | Notifications and Localization |
| F14 | Security Audit and Recovery |

### بوابات مفتوحة — لا تعطل العمل غير المتأثر

| Gate | الموضوع |
|---|---|
| DG-01 | Catalog publishing/approval permissions |
| DG-02 | Missing products / customer non-response before dispatch |
| DG-03 | Delivery coverage and validation |
| DG-04 | Bundle/campaign calculations |
| DG-05 | Contribution/reporting calculations |
| DG-06 | Restricted-product buyer eligibility |
| DG-07 | Invoice, privacy, finance and security design |
| CS-01 | Customer service authority and closure; تحقق من المصدر قبل حسمه |
| C-14 | INTEGRATION-BLOCKING: دليل الإخطار قبل محاولة التوصيل الثانية |
| GAP-17 Q21 | Recovery/BIA؛ لا RPO/RTO أو جدول Backup أو Retention أو مزود مفترض |

استعمل التصنيفات DESIGN-BLOCKING / BUILD-BLOCKING / INTEGRATION-BLOCKING / LAUNCH-BLOCKING / DOCUMENTATION-FIX / HOLD أو POST-PILOT حسب المصدر والمرحلة. لكل Gate حدد النطاق المتأثر والدليل والقرار اللازم والموعد المناسب. لا تعيد سؤال B-01/B-02/C-02 المحسوم. لا تخلط readiness مع implementation.

## 3. Approved Technical Decisions — 2026-12-04

| ID | Status | Decision / owner evidence |
|---|---|---|
| TECH-001 | APPROVED | React للواجهتين، Flutter/Dart للموبايل، PHP/Laravel، MySQL. نص المالك: “mobile will be flutter , the both web frontend react, back php laravel , db my sql”. |
| TECH-002 | APPROVED | Simple Laravel Monolith وTechnology Stack أدناه؛ موافقة المالك “confirm” بعد عرض الجدول والمعمارية المبسطة. |
| TECH-003 | APPROVED | Simple Monorepo؛ نص المالك “**Simple Monorepo** confirm”. |
| TECH-004 | SUPERSEDED PROPOSAL | السؤال القديم عن Laravel structure؛ يستبدل تفصيله بـTECH-004B المقترح، وليس قرارًا مستقلًا معتمدًا. |
| TECH-004A | PROPOSED | React Web Architecture & WEB checklist. |
| TECH-004B | PROPOSED | Laravel Backend Architecture & BE checklist. |
| TECH-005 | PROPOSED | API design standards & API checklist. |
| TECH-006 | PROPOSED | Database design standards & DB checklist. |
| TECH-007 | PROPOSED | AI Agent engineering rules/workflow & scenario checklist. |
| Flutter architecture | HOLD | خارج مراجعة الجلسات الخمس. لا تغيير لملفاته ولا اعتماد آليات جديدة له. |

آخر عبارة «ok now i want all info ...» طلبت تنظيم الجلسات والتوثيق. حُفظت TECH-004A–007 كمقترحات تنتظر اعتمادًا محددًا لكل جلسة احتياطًا من تفسير الموافقة بشكل أوسع من المطلوب. تعليمات المالك الصريحة بتبسيط النظام واستبعاد مراجعة Flutter ملزمة.

### 3.1 Technology Stack المعتمد في TECH-001/002

| Area | Technology |
|---|---|
| Customer Web / Admin Web | React + TypeScript |
| Build | Vite |
| Styling / components | Tailwind CSS + shadcn/ui |
| Routing | React Router |
| Server state | TanStack Query |
| Mobile (out of review) | Flutter/Dart, Material 3, Riverpod, Dio, Flutter Test (TECH-002؛ انظر التعارض أدناه) |
| Backend / ORM | PHP / Laravel / Eloquent |
| Auth / authorization | Laravel Sanctum / Laravel Policies |
| API | REST / JSON |
| Database | MySQL / InnoDB |
| Jobs / scheduling | Laravel Database Queue / Laravel Scheduler |
| File storage | Laravel Local Storage؛ فصل public/private ونسخ احتياطي مناسب |
| Web server | Nginx |
| Version control | Git / GitHub |
| Backend testing | PHPUnit / Pest (اختيار runner عملي عند التأسيس) |
| Architecture | Simple Monolith |

**غير مطلوب حاليًا:** Microservices, Kubernetes, Redis Server, Elasticsearch, Kafka/RabbitMQ, API Gateway, Event Sourcing/CQRS, GraphQL, Complex DDD, Load Balancers, Database Replication, Database per Module, Nx/Turborepo. لا تُضف لمجرد احتمال التوسع. لا تفرض Repository Pattern فوق Eloquent أو Clean Architecture متعددة الطبقات أو حزم modules مستقلة. لا تفرض Redux/Zustand في React. استخدم إطار العمل المباشر ما لم تكن هناك حاجة ملموسة موثقة. المعاملات، صلاحيات السجلات، حماية المخزون والمال والتدقيق والنسخ الاحتياطية ليست overengineering.

**يؤجل حسب المرحلة:** hosting، PSP، courier، SMS/push providers، Docker، CI/CD، exact versions، آليات verification/recovery/MFA، privacy/retention، DR targets. أدوات ESLint/Prettier/Pint وOpenAPI ومخطط Response المقترح ليست قرارات جديدة معتمدة لمجرد ذكرها هنا. تحقق من الإصدارات والتوافق رسميًا قبل تثبيتها، لا تختر الأحدث آليًا.

### 3.2 System Architecture & repository

```mermaid
flowchart TD
  CW[Customer Web React] --> BE[Laravel REST API]
  AW[Super Admin React] --> BE
  M[Customer Mobile Flutter] --> BE
  BE --> DB[(MySQL InnoDB)]
  BE --> FS[Local Storage]
  BE --> J[Database Queue and Scheduler]
```

خادم Laravel مركزي واحد بقاعدة واحدة، قواعد الأعمال والصلاحيات والتحقق في Backend. Web/Mobile مستهلكون للعقد نفسه، مع مسارات Admin حسب الصلاحية. لا يعني الرسم أن topology النشر النهائي أو مزودي الخدمات معتمدون.

```text
dental-shop/
├── backend/           # Laravel
├── customer-web/      # React
├── admin-web/         # React
├── customer-mobile/   # Flutter; لا تعديل على بنيته هنا
└── docs/              # Documentation
```

كل تطبيق له dependencies/build/config مستقلة. GitHub repository واحد. لا shared package إجباري؛ لا تكرار غير مبرر ولا abstractions مسبقة.

### 3.3 مرجع Flutter `.agents.rar`

أُعيد فتح الأرشيف في جلسة إعداد هذا الملف، ووجد 54 ملفًا فعليًا. أهم قواعد النقل إلى Web/Backend: `00_global_rules.md`, `01_role_and_workflow.md`, `02_architecture_clean.md`, `03_ui_architecture_patterns.md`, `04_state_management_bloc.md`, `05_networking_and_data_layer.md`, `06_ui_styling_theming_responsive.md`, `07_core_widgets_design_system.md`, `08_infrastructure_and_utilities.md`, `09_coding_standards_quality.md`, `10_pagination_standard.md` (داخل `.agents/rules/`). الفلسفة: اقرأ الكود أولًا، reuse/extend، Plan → Implement → Review، feature-based، data/state contracts مركزية، reusable UI، error/empty/loading states، pagination، localization، code quality، minimum footprint. لا تنقل Dart-specific Clean Architecture أو عدد أسطر الملفات أو قواعد SafeArea/Scaffold حرفيًا إلى React/Laravel. الـnetwork envelope في المصدر يدعم `status/message/data` وقراءة pagination من envelope؛ توحيدها top-level هو اقتراح API مناسب للتوافق ويجب اختباره مع consumer، لا تدّعِ أنه العقد الفعلي المعتمد دون مراجعة المصدر.

**OPEN / HOLD:** قواعد Flutter تستخدم Cubit/Bloc وGetIt بينما TECH-002 ذكر Riverpod. لا تحسم ولا تعدّل Flutter ضمن الخمس جلسات. عند مراجعة mobile مستقلة احسم التعارض صراحة. لا تستورد workflows الخاصة بمشروعات أخرى (stream/video/auction وغيرها) باعتبارها features للمتجر.

## 4. Five-session execution plan — لا أكثر من خمس جلسات

ترتيب مقترح حسب الاعتماديات: DB → API → Backend → Web → integrated review. هذه جلسات تصميم وتأكيد قواعد وبنية التنفيذ؛ ليست خمس مراحل لإنجاز التطبيق. يمكن مراجعة أجزاء التصميم السابقة عند ظهور تعارض حقيقي، عبر change record لا تعديل صامت. الترقيم التالي خاص بالخطة وليس Decision IDs جديدة معتمدة.

| Session | Scope / decision | Saved output only after confirmation |
|---|---|---|
| S01 | MySQL physical database design — TECH-006 | `01_Database_Design_and_Rules_APPROVED.md` |
| S02 | API contracts & design rules — TECH-005 | `02_API_Design_and_Rules_APPROVED.md` |
| S03 | Laravel architecture & backend engineering — TECH-004B | `03_Laravel_Backend_Architecture_and_Rules_APPROVED.md` |
| S04 | React architecture for both web apps — TECH-004A | `04_React_Web_Architecture_and_Rules_APPROVED.md` |
| S05 | Integrated verification, security, deployment, QA & Agents — TECH-007 and final design acceptance | `05_Final_Technical_Review_and_Agent_Rules_APPROVED.md` + consolidated package only on final explicit approval |

أسماء الملفات المقترحة تحمل APPROVED فقط إذا وافق المالك صراحة على مخرجاتها؛ لو طلب حفظ مسودة استخدم PROPOSED. الاعتماد الجزئي يسجل نطاقه ولا يعطي الأجزاء المحجوبة حالة APPROVED. اسم الملف لا يغلق الـGates.

### S01 — Database design & rules

- اقرأ الـ14 feature specs وقواعد الأعمال والصلاحيات وmodel/relationships والـERD المرشح. راجع DB-01..64 وSC-01..40 أدناه حسب الانطباق.
- عرّف الكيانات الفعلية، راجع الحاجة لكل جدول (لا تُنشئ كل المرشحات تلقائيًا)، data dictionary كامل، physical schema، PK/FK/unique/check/index، null/default/types/scale، cardinality/delete policy، snapshots/lifecycle/retention، ERD منطقي وفيزيائي (Mermaid أو نص واضح داخل Markdown).
- راجع source of truth للمخزون والمال والحالة، transaction boundaries/locking/idempotency، history/audit، خطة migrations والاختبارات على MySQL، والتتبع إلى FR/BR/SC. لا تحتاج تنفيذ migrations في جلسة التصميم.
- ضع جدولًا لكل entity يذكر fields/constraints/indexes/references/rationale؛ وثّق الاستثناءات والبوابات. لا تفترض حسابات ربح أو قواعد eligibility أو تسويات لم تُحسم.
- Exit: كل feature ممثلة أو موضح عدم انطباقها، كل علاقة وعمود حساس مراجع، حالات التزامن/الفشل موثقة، gates محصورة، اعتماد صريح. احفظ الملف الأول؛ إن طال النقاش استخدم تقسيم داخلي ضمن نفس الجلسة لا جلسة سادسة.

### S02 — API design & rules

- اقرأ مخرجات S01 المعتمدة + contracts/permissions/features + Flutter networking rules (للتوافق فقط). راجع API-01..48.
- اعمل inventory لكل operations المبررة، route/method/auth/policy/ownership, FR/BR, request/response types, pagination/search/filter/sort, status/error codes, examples, validation, state transitions, idempotency/timeout/retry/webhook، واختبارات العقود.
- حدد envelope موحد وversioning وlocalization، التعامل مع money/date/ID/nullable، compatibility بين React وFlutter. صمم عقودًا قابلة للتحويل إلى OpenAPI؛ احفظ inline schemas أو OpenAPI داخل Markdown إذا وافق المالك. لا تعتبر الـ57 عملية المرشحة exhaustive.
- إذا احتاج API تعديل DB سجّل delta واعتمد فقط ما يحتاج قرارًا، ثم حدث traceability. لا تثبت PSP أو provider غير معتمد.
- Exit: كل FR ذي API مرتبط بعملية أو سبب N/A، كل عملية ذات contract وصلاحية وحالات فشل واختبار، توافق schema وAPI مثبت بالمراجعة وليس اختبارات تنفيذ غير موجودة. احفظ الملف الثاني بعد الموافقة.

### S03 — Laravel backend architecture & rules

- اقرأ S01/S02 المعتمدة، TECH-002/003، BE-01..24. حدد Laravel folder tree النهائي ونمط تنظيم كل feature بدون framework داخلي.
- وضح routes/middleware/Form Requests/Policies/Controllers/Services/Models/Resources/Enums/Jobs/Notifications/Exceptions، حالات CRUD البسيطة والمركبة، naming، error handling، transaction/lock order، queue/scheduler retries، logging/audit، config/secrets/storage، migrations/testing standards.
- قدّم أمثلة صغيرة تمثيلية (Checkout، stock reservation، payment webhook، finance access) تتفق مع DB/API، لا تنفيذ تطبيق كامل. حدد معايير API auth/CSRF و2FA والأدوار والتخزين الخاص؛ اترك قرارات recovery/providers المؤثرة Gate عند الحاجة.
- Exit: boundaries واضحة، كل pattern له استخدام وعدم استخدام، no duplicated business rules، عقود DB/API لا تُكسر، اختبارات ووثائق وحالات الفشل محددة. احفظ الملف الثالث بعد اعتماد TECH-004B.

### S04 — React Web architecture & rules (Customer Web + Super Admin)

- اقرأ S02/S03 وWEB-01..22. حدد common convention لكل تطبيق مستقل: feature-based، Page/Section/Component، hooks، TanStack Query، central HTTP، routing/layout، types/validation، auth/error states، design tokens/localization/RTL، shared components داخل التطبيق.
- حدد التعامل مع forms/list/filter/pagination/loading/empty/error/retry، auth/CSRF، cache invalidation، unauthorized/expired session، منع duplicate submit، financial permission UI دون الاعتماد عليه للأمان، tests/accessibility/SEO. راجع SEO الخاص بالمتجر دون إدخال SSR أو تغيير stack بلا مبرر وموافقة لازمة.
- اعرض folder trees وأمثلة feature/HTTP/hooks/types والـstate boundaries، خطة test وlint. لا تصمم Figma أو عدد شاشات أو هوية بصرية؛ visual design مرحلة أخرى. لا تعدل Flutter.
- Exit: عقد API مطابق، مسؤوليات المجلدات واضحة، سلوك الحالات موحد، الفرق بين customer/admin مضبوط، dependencies مبررة، اعتماد TECH-004A. احفظ الملف الرابع.

### S05 — Final cross-layer audit & agent engineering rules

- اقرأ جميع نتائج الجلسات الأربع، اعمل diff مع TECH-001..003 وGovernance. راجع كل checklist وكل SC بحالة PASS/FAIL/N/A/OPEN/NOT RUN ودليل حقيقي، وأثبت coverage FR→BR→DB→API→BE→Web→Test (Mobile فقط API contract؛ UI لاحقًا).
- اجمع TECH-007 (global rules, per-stack rules, skills, workflows, Definition of Done)، راجع security، auth/recovery/MFA، integrations، environment separation، Nginx، PHP process/worker/scheduler، storage & backup/restore، CI/CD/version pinning، QA وdeployment rollback، privacy والبوابات حسب توقيتها. لا تختلق RPO/RTO أو ميزانية أو نتائج اختبار.
- احسم القرارات الفنية الروتينية المتبقية بأبسط طريقة. اطرح فقط قرارًا مؤثرًا لا يمكن تأجيله. صنف ما لا يمكن إغلاقه. لا تجعل provider أو hosting غير المطلوب الآن مانعًا لاعتماد الأجزاء غير المتأثرة.
- Exit: consistency audit، decision register محدث، قائمة blockers واضحة، readiness لكل feature، خطة build sequence، agent instructions جاهزة، موافقة صريحة على نطاق final technical design. احفظ الملف الخامس ثم صدّر حزمة موحدة بعد الإذن. التصميم المعتمد لا يعني code implemented أو production ready.

### Prompt جاهز لافتتاح أي جلسة

> اقرأ `Dental_Shop_Technical_Design_Master_Handoff_v1.0_AR.md` ومصادر المشروع ونتائج الجلسات المعتمدة الأحدث. نفّذ الجلسة S0X فقط وفق Scope وExit Criteria. راجع الـchecklists بندًا بندًا على التصميم الفعلي، احترم TECH-001..003 وGovernance v39 وقرارات المالك اللاحقة، ولا تُدخل overengineering أو تعمل على Flutter architecture أو Figma. قدم التصميم داخل المحادثة وصرّح بالقرارات والبوابات؛ اسأل سؤالًا واحدًا فقط عند ضرورة قرار مني. لا تصدر ملف النتائج قبل موافقتي الصريحة، وبعدها احفظ Markdown المحدد القابل للإضافة إلى Project Files. في S05 لا تصدر الحزمة النهائية قبل تأكيد الاعتماد.

استبدل S0X بـ S01 أو S02 أو S03 أو S04 أو S05. لا تعِد بدء التخطيط العام في كل جلسة.

## 5. TECH-004A — React Web Architecture (PROPOSED)

نفس القواعد للتطبيقين، مع استقلال الوظائف والـdependencies. المجلدات تُنشأ عند الحاجة.

```text
customer-web/                  # same convention for admin-web/
├── public/
├── src/
│   ├── app/                   # router/, providers/, layouts/
│   ├── core/                  # api/, auth/, components/, hooks/, config/, constants/
│   │                          # types/, utils/, validation/, localization/, theme/
│   ├── features/              # auth/, catalog/, cart/, checkout/, orders/ ...
│   ├── assets/
│   ├── App.tsx
│   └── main.tsx
├── tests/
└── package.json
```

```text
features/catalog/
├── pages/          # ProductsPage.tsx, ProductDetailsPage.tsx
├── sections/       # ProductsSection.tsx, ProductDetailsSection.tsx
├── components/     # ProductCard.tsx, ProductGrid.tsx, ProductFilters.tsx
├── hooks/          # useProducts.ts, useProductDetails.ts
├── api/            # catalog.api.ts, catalog.endpoints.ts
├── types/          # product.types.ts, catalog.requests.ts
└── validation/
```

Page → Section → Feature Hooks → Feature API Services → Central HTTP Client. Section composes Components; data via props and callbacks upward. Core must not depend on features. Page للـroute والتجميع لا HTTP؛ Section لتنسيق العرض والتفاعل لا تكرار قواعد الأعمال؛ Component للعرض لا اتصال API؛ Hook للحالة والبيانات لا UI؛ API service للنقل typed لا navigation أو رسائل UI. TanStack Query لبيانات الخادم وuseState/useReducer للحالة المحلية. لا Redux/Zustand إلزامي. الخادم مصدر الحقيقة للسعر والمخزون والأهلية والصلاحيات.

### WEB checklist (22)

| ID | Check | Verification intent |
|---|---|---|
| WEB-01 | Feature-based Architecture | كل وظيفة تجارية مستقلة. |
| WEB-02 | TypeScript Strict Mode | منع any غير المبررة. |
| WEB-03 | Thin Pages | توجيه وتجميع فقط. |
| WEB-04 | Reusable Components | إعادة الاستخدام قبل الإنشاء. |
| WEB-05 | Central HTTP Client | منع HTTP المبعثر في الواجهات. |
| WEB-06 | Server State | TanStack Query لبيانات الخادم. |
| WEB-07 | Local State | useState/useReducer عند الحاجة. |
| WEB-08 | Form Validation | تحقق UI مع Backend إلزامي. |
| WEB-09 | Authentication | جلسات مركزية وآمنة. |
| WEB-10 | Route Guards | لا تحل محل Backend authorization. |
| WEB-11 | UI States | Initial/Loading/Error/Empty/Success. |
| WEB-12 | Error Boundary | أخطاء العرض غير المتوقعة. |
| WEB-13 | Pagination | قوائم وبحث وفلاتر موحدة. |
| WEB-14 | Cache Invalidation | تحديث البيانات بعد التعديل. |
| WEB-15 | Design Tokens | ألوان وخطوط ومسافات من theme؛ لا اعتماد بصري هنا. |
| WEB-16 | Localization | AR/EN وRTL/LTR دون نصوص مبعثرة. |
| WEB-17 | Responsive Design | أحجام مناسبة لكل تطبيق. |
| WEB-18 | Accessibility | Keyboard/focus/labels. |
| WEB-19 | SEO | فهرسة صفحات المنتجات والتصنيفات للمتجر. |
| WEB-20 | Duplicate Submission | منع الضغط المتكرر مع حماية Backend. |
| WEB-21 | Code Quality | ESLint/Prettier/type checking (tools proposed). |
| WEB-22 | Testing | المكونات والوظائف ورحلات الشراء. |

## 6. TECH-004B — Laravel Backend Architecture (PROPOSED)

Laravel conventional structure, grouped by business feature within conventional directories. No mandatory repository layer or internal framework.

```text
backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/Api/V1/  # Customer/, Admin/, Webhooks/
│   │   ├── Requests/
│   │   ├── Resources/
│   │   └── Middleware/
│   ├── Models/
│   ├── Services/               # Auth/, Catalog/, Inventory/, Orders/, Payments/, Purchasing/, Finance/ ...
│   ├── Policies/
│   ├── Enums/
│   ├── Exceptions/
│   ├── Jobs/
│   ├── Notifications/
│   └── Support/
├── config/
├── database/                   # migrations/, factories/, seeders/
├── routes/
├── storage/
└── tests/                      # Unit/, Feature/
```

Lifecycle concept: Route → Middleware (auth, rate limit) → Form Request / Policy (validation, authorization as appropriate) → Controller → Service (business rules, transactions) → Eloquent / MySQL → API Resource / Response. ترتيب الاستدعاء الفعلي يتبع Laravel. Simple CRUD/read operations may use Eloquent directly with authorization and Resources; services when business logic is non-trivial. Avoid god services and duplication.

Order example: `OrderController.php` (transport), `CheckoutRequest.php` (validation), `OrderService.php` (workflow), `InventoryService.php` (reservation/release), `Order.php`/`OrderItem.php` (persistence), `OrderPolicy.php` (authorization), `OrderResource.php` (JSON), `OrderStatus.php` (states), `OrderTest.php` (rules/access). Names are examples, not final class inventory.

### BE checklist (24)

| ID | Check | Verification intent |
|---|---|---|
| BE-01 | Laravel Conventions | بنية تقليدية لا framework داخلي. |
| BE-02 | Thin Controllers | لا منطق أعمال مركب في Controller. |
| BE-03 | Form Requests | التحقق من المدخلات. |
| BE-04 | Services | منطق أعمال مشترك ومعاملات مركبة. |
| BE-05 | Eloquent | ORM مباشرة دون Repository Layer إلزامية. |
| BE-06 | API Resources | لا Models خام أو حقول داخلية. |
| BE-07 | Policies | صلاحيات العملية والسجل. |
| BE-08 | Dependency Injection | Service Container عند الحاجة. |
| BE-09 | Enums | حالات وقيم ثابتة. |
| BE-10 | State Transitions | تحقق الحالة السابقة. |
| BE-11 | Transactions | اكتمال أو rollback. |
| BE-12 | Concurrency | حماية المخزون والطلبات. |
| BE-13 | Idempotency | منع تكرار الأثر. |
| BE-14 | Central Exceptions | JSON موحد للأخطاء. |
| BE-15 | Logging | أخطاء وعمليات دون أسرار. |
| BE-16 | Audit Trail | المنفذ والموافق والوقت. |
| BE-17 | Queue Jobs | DB queue وretry آمن. |
| BE-18 | Scheduler | مهام دورية دون تداخل غير آمن. |
| BE-19 | File Handling | فحص الملفات وفصل العام والخاص. |
| BE-20 | Query Performance | منع N+1 واستعلامات غير محدودة. |
| BE-21 | Configuration | لا أسرار في الكود. |
| BE-22 | External Integrations | عزل اتصال الدفع والشحن. |
| BE-23 | Code Quality | naming/typing/Laravel Pint (proposed). |
| BE-24 | Testing | قواعد الأعمال والصلاحيات والمعاملات. |

## 7. TECH-005 — API Design Standards (PROPOSED)

REST JSON contract between all three applications and Laravel. Versioned `/api/v1`. Examples not final endpoint list:

```http
GET    /api/v1/products
GET    /api/v1/products/{id}
GET    /api/v1/orders
GET    /api/v1/orders/{id}
POST   /api/v1/orders
POST   /api/v1/orders/{id}/cancel
GET    /api/v1/admin/products
POST   /api/v1/admin/products
PATCH  /api/v1/admin/products/{id}
POST   /api/v1/admin/purchase-orders/{id}/approve
POST   /api/v1/webhooks/payments/{provider}
```

Candidate GenericResponse:

```json
{"status":true,"message":"Order created successfully","data":{"id":1052,"order_number":"ORD-1052","status":"confirmed"}}
```

```json
{"status":true,"message":"Products retrieved successfully","data":[{"id":1}],"pagination":{"current_page":1,"per_page":20,"last_page":8,"total":153,"has_more":true}}
```

Pagination example abridged; actual page length and totals must be consistent. Empty list `[]`, not null. Keep pagination alongside data by default. Exact keys/types and no-content behavior must be confirmed against Flutter parser and business baseline in S02.

```json
{"status":false,"message":"Insufficient stock","code":"INSUFFICIENT_STOCK","data":null,"errors":{"quantity":["The requested quantity is unavailable."]}}
```

Stable machine-readable `code` proposed, localized messages separately. No 200 for all failures. Cookie/session + CSRF for first-party React via Sanctum proposed; tokens for mobile to be reviewed without changing its architecture. Financial 2FA separate. No sensitive fields or stack traces in responses.

| HTTP | Meaning |
|---|---|
| 200 | Success |
| 201 | Created |
| 202 | Accepted, not completed |
| 204 | No content only if contract permits no envelope |
| 400 | Bad request |
| 401 | Unauthenticated |
| 403 | Forbidden |
| 404 | Not found or concealed inaccessible resource |
| 409 | State/data conflict |
| 422 | Validation failure |
| 429 | Rate limit |
| 500 | Unexpected error |
| 503 | Temporarily unavailable |

### API checklist (48)

| ID | Check | Verification intent |
|---|---|---|
| API-01 | Purpose & Traceability | FR/BR/Feature ID. |
| API-02 | HTTP Method | Correct semantics. |
| API-03 | Resource Naming | أسماء واضحة موحدة. |
| API-04 | API Versioning | توافق العملاء. |
| API-05 | Request Schema | types/required/optional. |
| API-06 | Response Schema | structure/nullability. |
| API-07 | Status Codes | كل حالات النجاح والفشل. |
| API-08 | Error Codes | رموز ثابتة. |
| API-09 | Examples | نجاح وفشل. |
| API-10 | Documentation | العقد قبل التنفيذ. |
| API-11 | Authentication | عام أو مصادق عليه. |
| API-12 | Authorization | الأدوار والصلاحيات. |
| API-13 | Ownership | منع الوصول لسجلات الآخرين. |
| API-14 | Field-level Security | إخفاء التكلفة والربحية والحقول الداخلية. |
| API-15 | Mass Assignment | السماح بالحقول المصرح بها فقط. |
| API-16 | Input Validation | النوع والطول والمدى والصيغة والقيم. |
| API-17 | Rate Limiting | Login/Checkout/sensitive actions. |
| API-18 | HTTPS | تشفير النقل. |
| API-19 | Session & CSRF | حماية جلسات الويب. |
| API-20 | Financial 2FA | الضوابط المعتمدة. |
| API-21 | Secure Upload | الحجم والنوع والصلاحية والفحص. |
| API-22 | Privacy | لا تسريب بيانات أو أسرار. |
| API-23 | Pagination | حجم محدود وعقد موحد. |
| API-24 | Filtering | allowlist للفلاتر. |
| API-25 | Sorting | ترتيب ثابت وحقول مسموحة. |
| API-26 | Search | السلوك والنتائج الفارغة. |
| API-27 | Idempotency | retry دون تكرار أثر. |
| API-28 | Concurrency | التعديلات المتزامنة. |
| API-29 | Transaction Boundaries | ما يجب أن ينجح معًا. |
| API-30 | State Validation | رفض الانتقال غير المسموح. |
| API-31 | Stale Data | تغير السعر والمخزون. |
| API-32 | Timeouts | سلوك انتهاء المهلة. |
| API-33 | Safe Retries | لا تكرار عشوائي للخصم أو الاسترداد. |
| API-34 | Webhook Verification | توقيع ومصدر ومنع replay/duplicate. |
| API-35 | External Failure | فشل الدفع أو الشحن دون فقد البيانات. |
| API-36 | Auditability | عمليات حساسة ومعرف تتبع. |
| API-37 | Happy Path | المسار الطبيعي. |
| API-38 | Invalid Input | مدخلات خاطئة أو ناقصة. |
| API-39 | Boundary Values | حدود الوقت والكمية والسعر. |
| API-40 | Permission Denial | الوصول غير المصرح. |
| API-41 | Duplicate Requests | تكرار الطلب. |
| API-42 | Concurrent Requests | طلبات متزامنة. |
| API-43 | Empty Results | قوائم فارغة. |
| API-44 | Localization | رسائل AR/EN. |
| API-45 | Performance | الاستعلامات وحجم الاستجابة. |
| API-46 | Backward Compatibility | منع كسر العملاء الحاليين. |
| API-47 | Logging & Monitoring | تتبع الأخطاء دون أسرار. |
| API-48 | Acceptance Criteria | إثبات قواعد الأعمال قبل الإغلاق. |

## 8. TECH-006 — Database Design Standards (PROPOSED)

One MySQL/InnoDB database. Conventions to review against actual cases and version support in S01.

| Area | Convention |
|---|---|
| Character set | utf8mb4; choose collation after AR/EN comparison tests |
| Naming | plural_snake_case tables; snake_case columns; entity_id FKs |
| Primary key | BIGINT UNSIGNED default; justify exceptions |
| Money | DECIMAL not FLOAT; EGP in Pilot; precision/scale/rounding according to actual cost/discount/tax rules |
| Quantity | integer for indivisible units, DECIMAL when needed; explicit units |
| Time | UTC for instants, Cairo timezone for display/local business rules, DATE for date-only facts |
| Boolean | BOOLEAN |
| Phone | VARCHAR; Egyptian mobile normalization per policy |
| Status | VARCHAR + application Enum + constraints where appropriate |
| Timestamps | created_at/updated_at as applicable |
| Deletion | targeted soft delete; explicit FK delete policy; preserve history |
| Finance | original records and linked corrections, no destructive erasure |
| Schema change | Laravel Migrations; explicit FKs/integrity constraints |

Logical groups (not separate databases): identity/access; catalog; purchasing; inventory/QC; commerce; payments/finance; fulfillment; after-sales; notifications/audit/evidence. Candidate concepts: SKU, batch, stock movement, reservation, purchase order, receiving, order snapshot, payment attempt, COD reconciliation, delivery attempt, return/QC, claim, complaint. Not an approved table inventory. Reuse appropriate source entities and justify new ones.

### DB checklist (64)

| ID | Check | Verification intent |
|---|---|---|
| DB-01 | Business Purpose | سبب وجود كل جدول. |
| DB-02 | Requirement Mapping | FR/BR mapping. |
| DB-03 | Entity Boundaries | فصل المسؤوليات المختلفة. |
| DB-04 | Cardinality | 1:1 / 1:N / N:M. |
| DB-05 | Optional Relationships | العلاقات المطلوبة والاختيارية. |
| DB-06 | Normalization | منع التكرار غير المبرر. |
| DB-07 | Historical Snapshots | حفظ القيم التاريخية. |
| DB-08 | Source of Truth | مصدر كل معلومة. |
| DB-09 | Entity Lifecycle | إنشاء وتعديل وإغلاق وأرشفة. |
| DB-10 | Scope Control | لا جداول لميزات خارج Pilot. |
| DB-11 | Primary Keys | PK مناسب لكل جدول. |
| DB-12 | Foreign Keys | منع orphan records. |
| DB-13 | Unique Constraints | منع التكرار بحسب قواعد الأعمال. |
| DB-14 | Data Types | النوع المناسب لكل حقل. |
| DB-15 | Nullability | عدم المعرفة يختلف عن الصفر والفراغ. |
| DB-16 | Default Values | لا defaults تخفي الأخطاء. |
| DB-17 | Check Constraints | القيود الممكنة في MySQL. |
| DB-18 | Money Precision | دقة عشرية وتقريب واضح. |
| DB-19 | Quantity & Units | وحدات القياس وتحويل العبوات. |
| DB-20 | Date & Time | التوقيت والصلاحية وأيام العمل. |
| DB-21 | Unicode & Collation | العربية والإنجليزية والمقارنات. |
| DB-22 | Delete Behavior | RESTRICT/CASCADE/SET NULL عن قصد. |
| DB-23 | Atomic Operations | لا طلب أو حركة نصف مكتملة. |
| DB-24 | Row Locking | حماية السجلات وقت التنافس. |
| DB-25 | Isolation | اختبار مستويات العزل. |
| DB-26 | Deadlock Handling | retries آمنة. |
| DB-27 | Idempotency Constraints | منع تكرار العمليات الحساسة. |
| DB-28 | Inventory Consistency | منع overselling. |
| DB-29 | Financial Consistency | منع الخصم والاسترداد المكرر. |
| DB-30 | State Integrity | منع الانتقالات غير المسموحة. |
| DB-31 | Concurrent Updates | منع lost updates. |
| DB-32 | Rollback | إثبات الاستعادة عند الفشل. |
| DB-33 | SKU & Variants | فصل المنتج عن وحدة البيع عند الحاجة. |
| DB-34 | Batch Tracking | التشغيلة والصلاحية. |
| DB-35 | Stock Movements | استلام وبيع وتسوية ومرتجع. |
| DB-36 | Reservations | كمية محجوزة ووقت انتهاء عند انطباقه. |
| DB-37 | Purchase History | موزع وتكاليف وفواتير واستلام جزئي. |
| DB-38 | Price History | عدم تغيير أسعار الطلبات السابقة. |
| DB-39 | Order Snapshots | منتج وسعر وخصم وعنوان الطلب. |
| DB-40 | Payment Attempts | نجاح وفشل ومعلق ونتيجة غير معروفة. |
| DB-41 | Refund History | مبلغ وموافقة وتنفيذ فعلي. |
| DB-42 | COD Reconciliation | فصل التحصيل عن الاستلام والمطابقة. |
| DB-43 | Shipping Attempts | المحاولات والأدلة. |
| DB-44 | Returns & QC | لا إتاحة للمرتجع قبل الإفراج. |
| DB-45 | Approvals | موافقات المالك المطلوبة. |
| DB-46 | Audit History | تصحيحات وعمليات حساسة. |
| DB-47 | Index Strategy | وفق الاستعلامات الفعلية. |
| DB-48 | Composite Indexes | ترتيب الأعمدة حسب الاستعلام. |
| DB-49 | Query Plans | EXPLAIN للاستعلامات المهمة. |
| DB-50 | Redundant Indexes | تجنب الفهارس الزائدة. |
| DB-51 | Reporting Queries | تقارير دون تكرار غير مبرر. |
| DB-52 | Migrations | تغييرات دون فقد بيانات. |
| DB-53 | Seeders & Factories | بيانات اختبار واقعية غير شخصية. |
| DB-54 | Schema Documentation | حقول وعلاقات وقيود. |
| DB-55 | Least Privilege | صلاحيات مستخدمي DB محدودة. |
| DB-56 | Password Hashing | لا كلمات مرور كنص. |
| DB-57 | Sensitive Data | حماية الحقول والأدلة الحساسة. |
| DB-58 | Secrets Management | لا secrets في Git. |
| DB-59 | Financial Record Protection | لا حذف لتصحيح سجل مالي. |
| DB-60 | Data Retention | سياسة احتفاظ وحذف قبل التشغيل. |
| DB-61 | Backups | DB والملفات المرتبطة. |
| DB-62 | Restore Testing | استعادة وسلامة العلاقات والسجلات. |
| DB-63 | Environment Separation | Development/Testing/Production. |
| DB-64 | Integrity Testing | اختبارات MySQL فعلية. |

## 9. Real Business Scenarios (40) — cross-layer checklist

مدخل لاختبار التصميم، بعضه قواعد معتمدة وبعضه حالات فشل هندسية مقترحة؛ لا تعتمد سياسة أعمال جديدة من نص السيناريو. ارجع إلى FR/BR/Gates؛ ما لم يُحسم يسجل OPEN. لكل حالة حدد preconditions, actor, happy/exception paths, DB effect, API result, UI behavior, permission, audit, test evidence.

| ID | Real case | Required design outcome / subject to approved rules |
|---|---|---|
| SC-01 | عميلان يطلبان آخر قطعة | منع البيع الزائد. |
| SC-02 | ضغط Checkout مرتين | لا طلبان بسبب التكرار. |
| SC-03 | انقطاع الشبكة بعد إنشاء الطلب | استرجاع النتيجة عند retry الآمن. |
| SC-04 | تغير السعر أثناء Checkout | إعادة التحقق وإظهار التغير وقبول السعر وفق العقد المعتمد. |
| SC-05 | تغير كمية متاحة في السلة | إعادة التحقق قبل الشراء. |
| SC-06 | COD ناجح | تأكيد مرة واحدة. |
| SC-07 | انتهاء حجز الدفع 15 دقيقة | تحرير/تحقق وفق ضوابط الدفع. |
| SC-08 | وصول الدفع بعد انتهاء الحجز | لا افتراض لتوفر المخزون؛ معالجة حسب السياسة. |
| SC-09 | خصم مال دون إنشاء طلب | تسجيل المبلغ ومعالجة الاستثناء المالي. |
| SC-10 | Payment webhook مكرر | لا تكرار أثر مالي. |
| SC-11 | أحداث الدفع بترتيب خاطئ | التحقق من الحالة الفعلية. |
| SC-12 | إلغاء خلال 30 دقيقة | تطبيق الإلغاء المعتمد وتحرير المخزون. |
| SC-13 | إلغاء بعد المهلة | المسار التشغيلي المعتمد. |
| SC-14 | تعديل طلب مؤكد | حفظ الموافقة المطلوبة والتغييرات المالية. |
| SC-15 | حذف/تعطيل منتج مباع | عدم إفساد الطلب التاريخي. |
| SC-16 | تغير سعر شراء موزع | حفظ التكلفة التاريخية. |
| SC-17 | استلام جزئي لأمر شراء | تتبع المستلم والمتبقي. |
| SC-18 | رفض QC | لا إضافة للمخزون المتاح. |
| SC-19 | انتهاء صلاحية Batch | منع بيع غير المؤهل. |
| SC-20 | عدة Batches لنفس SKU | FEFO وفق الضوابط المعتمدة. |
| SC-21 | فرق الجرد | تسجيل التسوية ومصدرها. |
| SC-22 | تلف المخزون | حركة وأثر مالي. |
| SC-23 | نقص عند تجهيز الطلب | مسار الاستثناء دون split shipment. |
| SC-24 | فشل أول توصيل | سبب وإخطار مطلوب. |
| SC-25 | فشل ثاني توصيل | مسار الإرجاع المعتمد. |
| SC-26 | رفض استلام COD | تسجيل دون عقوبة تلقائية غير معتمدة. |
| SC-27 | تحصيل شركة الشحن دون تحويل | رصيد مستحق وفق القاعدة. |
| SC-28 | تحويل أقل من المتوقع | فرق مطابقة وتحقيق. |
| SC-29 | طلب مرتجع | تحقق الأهلية المعتمدة. |
| SC-30 | مرتجع وصل المخزن | Quarantine حتى QC. |
| SC-31 | تكرار طلب استرداد | منع استرداد مكرر. |
| SC-32 | استرداد فاشل/غير معروف | لا اكتمال قبل التحقق. |
| SC-33 | إرجاع للموزع | فصل مطالبة الموزع عن استرداد العميل. |
| SC-34 | موظفان يعدلان سجلًا | منع ضياع تعديل. |
| SC-35 | إجراء مالي دون صلاحية | رفض وتسجيل حسب audit policy. |
| SC-36 | عميل يفتح طلب عميل آخر | منع الوصول. |
| SC-37 | خصم غير مستوفٍ للقواعد | عدم تفعيله. |
| SC-38 | تكلفة مفقودة بتقرير الربحية | الإفصاح عن عدم الاكتمال، لا تكلفة مختلقة. |
| SC-39 | فشل مزود شحن أو دفع | حالة قابلة للمعالجة. |
| SC-40 | استعادة Backup | تحقق المخزون والطلبات والمالية والتدقيق. |

### مثال SC-01 — آخر قطعة

داخل transaction قصيرة، اقفل سجل المخزون المناسب أو استخدم تحديثًا ذريًا مشروطًا مدعومًا بالقيود، ثم أعد التحقق من available quantity وأهلية batch والسعر. إذا توفرت الكمية تُنفذ عملية حجز واحدة صحيحة، وتُرفض الأخرى بتعارض (`409 INSUFFICIENT_STOCK` مقترح). لا اتصال خارجي بطيء داخل transaction؛ اختبر الطلبين المتزامنين على MySQL. لا مخزون سلبي ولا حجز يتيم. لا تفترض فوز العميل الذي بدأ أولًا؛ النتيجة تعتمد على تنفيذ المعاملة واستيفاء الشروط.

## 10. TECH-007 — AI Agent engineering rules (PROPOSED)

تُحسم في S05 بعد تثبيت قواعد كل stack. الهيكل اقتراح لا يستبدل أرشيف Flutter:

```text
dental-shop/
├── AGENTS.md                  # entry point, proposed
├── .agents/
│   ├── rules/
│   ├── skills/
│   └── workflows/
├── backend/AGENTS.md
├── customer-web/AGENTS.md
├── admin-web/AGENTS.md
├── customer-mobile/           # preserve mobile-specific rules unchanged
└── docs/
```

قواعد عامة + per-stack scoped instructions. تحقق من اكتشاف AGENTS.md وskills في agent المستخدم؛ لا تفترض قراءة `.agents` تلقائيًا. لا تكرر master rules بلا داعٍ. التعارض يعالج بسجل قرار؛ القواعد التقنية لا تتجاوز Governance التجارية.

| Rule category | Subject |
|---|---|
| 00 | Global Rules & Source of Truth |
| 01 | Agent Role & Development Workflow |
| 02 | React Architecture |
| 03 | React UI & Component Patterns |
| 04 | React State & Networking |
| 05 | React Localization & Styling |
| 06 | Laravel Architecture |
| 07 | Laravel Business Logic & Services |
| 08 | API Design Standards |
| 09 | Database Design Standards |
| 10 | Security & Permissions |
| 11 | Error Handling & Logging |
| 12 | Testing & Quality |
| 13 | Coding Standards |
| 14 | Real Business Scenarios |
| 15 | Forbidden Practices |
| 16 | Definition of Done |

### Development workflow (after design approval)

1. **Discover:** read sources, requirements, decisions, current repository/code; search reusable components before creating new ones.
2. **Analyze:** FR/BR, normal/exception flows, affected components, gates, permissions, money/stock risks.
3. **Design:** DB/API/backend/UI/test effects and contracts; existing coherent patterns and minimum change.
4. **Plan:** files, changes, tests, assumptions and necessary approvals. No unnecessary owner questions. Approval for business or architectural changes beyond agreed scope.
5. **Implement:** approved plan, reuse/extend, English code/comments, no hardcoded secrets, unnecessary dependencies or speculative abstractions.
6. **Test:** happy/negative paths, roles/ownership, concurrency, boundaries, integration as applicable. No fabricated results.
7. **Review:** checklists, traceability, security, side effects, quality, minimal footprint; fix actual violations.
8. **Done:** record evidence, update docs/traceability, report gates and NOT RUN tests. Happy path alone is not done.

Git candidate for S05: descriptive branch `type/short-description`, concise imperative commit, PR purpose/side effects/tests/decisions. Confirm repository workflow; do not copy mobile branch restrictions blindly. No destructive or production actions without authorization.

## 11. Review method and record templates

Total proposed checks: 22 WEB + 24 BE + 48 API + 64 DB = 158 technical checks; plus 40 scenarios and 17 agent rule categories. These are master lists, not proof of completion. For every applicable item record check ID, evidence and result; N/A requires reason.

| Design item / check ID | Applies? | Status | Evidence / reasoning | Action / blocker |
|---|---|---|---|---|
| Example: SC-01 / DB-24 | Yes | NOT RUN | Candidate transaction; no executable test | MySQL concurrency test during build |

Design review statuses: PASS (review evidence), FAIL, OPEN, N/A (reason), NOT RUN (execution pending). Decision statuses: APPROVED, PROPOSED, DEFERRED, OPEN, BLOCKING, HOLD, SUPERSEDED. Design PASS is not runtime test PASS.

### Decision record template

```text
Decision ID:
Date:
Status:
Owner approval (exact quote or approved scope):
Problem / relevant sources (FR/BR/GAP/TECH):
Decision and rationale:
Affected DB / API / Backend / Web / Tests / docs:
Alternatives rejected (only if material):
Open gates and validation evidence:
Supersedes (if applicable):
```

### Required structure of each saved session file

1. Sources/versions, inherited decisions, scope/exclusions.
2. Full approved design content, not merely summary or links: structures, contracts, rules, examples as relevant.
3. Checklists with ID/results/evidence, FR/BR and scenario/test mapping.
4. Decision register updates with exact approval/date; proposals and assumptions marked.
5. Gate register with affected scope, type, dependency, owner decision needed and stage.
6. Validation limitations (design versus executable tests), next session input/output, version and filename.

If context is long, work in internal batches, consolidate within same session. If a source cannot be reopened say so; request actual source only if required. Do not claim inspection from title alone. Keep original archives unchanged. Each new session reads master handoff and prior approved outputs.

## 12. Earlier technical draft — limitations and sequencing

Historical `Dental_Shop_Technical_System_Design_v1.0.zip`: 21 files (11 design chapters, README, JSON/CSV trace and model records). Its validation chapter records 64 candidate entities, 353 fields, 50 relationships, 75 FR + 69 BR, 90 original tests + 6 customer-service scenarios, 57 candidate operations and ADR-001..014. Structural checks only, no runtime tests, complete DDL/migrations or exhaustive API schemas. Outbox/inbox, additional idempotency tables, queue adapters, schema extensions and hosting topology require fresh justification under TECH-002, not automatic import. Counts are not new design targets. Business Baseline remains candidate; actual evidence controls. No visual design.

Prior build order for later planning (PROPOSED, not implementation now): foundation → identity/security → purchasing/inventory/catalog → pricing/cart/orders → payments/finance/delivery → returns/customer service → reports → integrations/hardening. Review dependencies/gates in S05; build approved slices only.

## 13. Current handoff status

- TECH-001..003 APPROVED; TECH-004A/B, TECH-005/006/007 PROPOSED until explicit session-specific confirmation.
- S01–S05 NOT STARTED as detailed design sessions. This is a reference, not their deliverables.
- Flutter architecture and visual design HOLD/out of scope; preserve API compatibility and mobile functionality.
- No final physical schema, complete API contracts, framework versions, recovery/2FA implementation, providers or deployment/DR targets approved in this session.
- Only this master handoff is newly prepared by the latest request. Original sources and earlier technical draft unchanged. No claim of Project Files upload.
- Next: add this file to Project Files; open S01 using prompt in section 4.

**Final acceptance:** owner approval is required for final technical design. Design approval does not certify implemented, tested, integrated or launched software. Keep affected gates visible; never hide limitations to achieve “ready”.
