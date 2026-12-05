# S04 — React Web Architecture and Engineering Rules

**Dental Shop Egypt | v1.0 | 2026-12-05 | TECH-004A — APPROVED (design baseline only)**

**Owner approval (2026-12-05):** «أعتمد Session S04 — TECH-004A وجميع WEB-D01–22 وقواعد React AI Agents، مع إبقاء البوابات المفتوحة. راجع التصميم نهائيًا وعالج أي تصحيح هندسي ضمن النطاق المعتمد، ثم صدّر ملف 04_React_Web_Architecture_and_Rules_APPROVED.md كاملًا.»

يشمل الاعتماد التصميم والقواعد الهندسية والتصحيحات الروتينية ضمن التفويض. لا يعني اعتماد سياسة أعمال مفتوحة، أو تعديل API معتمد دون مراجعة توافق، أو تثبيت حزم، أو تنفيذ/اختبار/إطلاق. هذا الملف هو المرجع الوحيد لنتائج S04، مع الملاحق داخله؛ لا يعدل ملفات S01–S03 أو Flutter أو Figma. Arabic discussion; English code, identifiers and comments.

## 0. Authority and review evidence

ترتيب السلطة: أحدث قرار صريح للمالك → Governance v39 (`PILOT-DECISIONS-2026-11-22.39`) وDR-CLOSE-001/002 وDR-GAP14-COD-001 وDR-C02-CONTACT-001 → TECH-001..003 → S01 v1.1 مع S02-R01..18 → S02 TECH-005 → S03 TECH-004B وقيوده → TECH-004A هنا. اسم S01 ما زال PROPOSED؛ S02 يسجل تفويض اعتماده كخط أساس تقني وتصحيح الفجوات، لا اعتماد كل السياسات المقترحة. S02 هو سجل المسارات والـDTOs؛ S03 يوضح التنفيذ وETag وReplay ولا يجيز عقدًا غير متوافق دون مراجعة. عند التعارض ارفع Change Record؛ لا تصلح أحد المستهلكين بتغيير الآخر بصمت.

المصادر: `Dental_Shop_Technical_Design_Master_Handoff_v1.0_AR.md` §§1–5,9–11؛ `Dental_Shop_Tech_Stack_v1.0.md` (TECH-002 يعلو على المقترحات القديمة)؛ `01_Database_Design_and_Rules_PROPOSED.md` SHA-256 `a88d704b08ab0fe44e4930afaa47f1ec0bff86a2329748ea19dfc1ba012dd437`؛ `02_API_Design_and_Rules_APPROVED.md` SHA-256 `cbefd7bb53f4981491a9fd0537c41046ee446f09f45f46fbb7899f1e31ac9b24` §§1,3–5,7–13؛ `03_Laravel_Backend_Architecture_and_Rules_APPROVED.md` SHA-256 `0d177a78b2819d263c9560b62d7999d86f799360b853805eb52b6887402a1e75` §§3,5–8,10–11,13–16 and Appendix A. Business baseline ZIP: authority/owner register, business-rules, gates, features F01–14, permissions, contracts, NFR, readiness and traceability references. مراجعة الوثائق وليست اختبارًا للكود؛ OpenAPI executable artifact غير متاح؛ لا توجد بيئة React مثبتة أو runtime tests في هذه الجلسة.

`.agents.rar` غير متاح مباشرة؛ بحث الجلسة السابقة وملفات الجلسة الحالية لم توفر الأرشيف. Handoff §3.3 يوثق مراجعة سابقة لـ54 ملفًا وفلسفة reuse/extend، feature-based، Page/Section/Component، central data contracts، state/errors/pagination/localization، Plan→Implement→Review. نطبق الفلسفة ولا ندعي قراءة الأرشيف الأصلي أو تحقق Flutter parser. Cubit/Bloc/GetIt مقابل Riverpod يبقى HOLD خارج S04؛ لا تغيير لموبايل Flutter أو شبكة تطبيقه. Unified agent discovery في S05.

### 0.1 Inherited business boundaries

- Pilot 1P: Customer Web + Customer Mobile + Super Admin فقط؛ لا Supplier dashboard، marketplace، guest checkout، split shipment، saved addresses، silent substitution، أو customer purchase analytics. لا اعتماد للـ64 شاشة القديمة أو الهوية البصرية. 
- COD مرة واحدة عند نجاح Checkout، لا تأكيد ثانٍ ولا انتهاء 24 ساعة لغيابه. الإلغاء الذاتي <=30 دقيقة من confirmation inclusive مع تحقق الحالة وعدم handover؛ الدعم بعد ذلك حسب القواعد. Online hold 15 دقيقة، تحقق PSP قبل تحرير آمن؛ late/orphan receipt suspense، لا إحياء طلب تلقائيًا.
- Egyptian mobile mandatory, email optional؛ لا OTP أو مزود أو marketing consent مفترض. Restricted SKU default deny حتى DG-06؛ عرض SKU قانوني منشور غير متوافر مسموح مع توضيح الحالة، لا حجز من restock interest.
- Backend مصدر السعر والمخزون والأهلية والحالات والصلاحيات والتوقيت والأثر المالي. فصل الدفع والتحصيل والتسوية والإيداع والمطابقة والاسترداد؛ named staff، MFA لكل وصول مالي ومالك حسب S02/S03، independent checker حتى لو maker هو المالك؛ كل approval للمحتوى المحدد. لا تخفيف لقواعد المال/الجودة.

## 1. Approved engineering decision register

| ID | Decision | Bounds |
|---|---|---|
| WEB-D01 | Independent React apps in Simple Monorepo | No runtime sharing/session coupling |
| WEB-D02 | Supporting stack | Package pins/compatibility at foundation |
| WEB-D03 | Unified folder structure | Create only used folders |
| WEB-D04 | Feature-based / Page / Section / Component | No mandatory redundant wrappers |
| WEB-D05 | Core and reusable components | Reuse before create |
| WEB-D06 | Query/local/form/URL state boundaries | No global store by default |
| WEB-D07 | Central HTTP and typed response contracts | S02/S03 authoritative |
| WEB-D08 | TanStack Query | Safe retries, invalidation, isolation |
| WEB-D09 | Idempotency/concurrency/recovery | S03-G05/G06 proof pending |
| WEB-D10 | React Hook Form + Zod | Server validation authoritative |
| WEB-D11 | Routing/layouts/guards | No client authorization substitution |
| WEB-D12 | Auth/session/security | G01/G03, DEP-018/022 open |
| WEB-D13 | UI states/errors/boundaries | Pending not completed |
| WEB-D14 | Pagination/filter/search | Per-operation allowlist |
| WEB-D15 | AR/EN and RTL/LTR | No hardcoded visible strings |
| WEB-D16 | Design token structure | Visual values not selected |
| WEB-D17 | Responsive design | Test both apps, no screen design |
| WEB-D18 | WCAG 2.2 AA target | Verification pending, not certification |
| WEB-D19 | SEO/performance | CSR first, G02 open |
| WEB-D20 | Coding/quality standards | Tooling tests not run |
| WEB-D21 | Business scenario handling | Inherited business rules unchanged |
| WEB-D22 | Testing architecture | All runtime tests NOT RUN |

React agent rules/skills/workflows in §25 are approved as scoped engineering standards; exact native discovery and cross-stack unification S05. All rows APPROVED design only with stated bounds.

## 2. Architecture and stack (D01–02)

```mermaid
flowchart TD
  CW[Customer Web React] --> API[Laravel REST JSON v1]
  AW[Super Admin React] --> API
  M[Customer Mobile Flutter - unchanged] --> API
  API --> DB[(MySQL InnoDB)]
  API --> FS[Local Storage]
  API --> J[Database Queue and Scheduler]
```

React applications share conventions, not state or deployment artifacts. Separate package.json, lockfiles, build, env, router, QueryClient, auth context, feature modules and tests. No cross-app imports. One Git repository; separate app dependencies. No required shared package, Nx/Turborepo, microfrontend, SSR server, new BFF, global enterprise framework, Redux/Zustand/MobX by default. Extract stable shared code only after demonstrated duplication with explicit boundary/ownership and compatibility tests; no speculative abstraction.

| Area | Choice | Authority |
|---|---|---|
| Language/runtime | React + TypeScript | TECH-002 |
| Build | Vite | TECH-002 |
| UI | Tailwind CSS + shadcn/ui | TECH-002 |
| Routes | React Router | TECH-002 |
| Server state | TanStack Query | TECH-002 |
| Auth | Laravel Sanctum sessions | S02/S03 |
| HTTP | Axios | S04 |
| Forms | React Hook Form, @hookform/resolvers | S04 |
| Validation | Zod | S04 |
| i18n | i18next, react-i18next | S04 |
| UI state | useState/useReducer, Context narrowly | S04 |
| Tests | Vitest, React Testing Library, MSW, Playwright | S04 |
| Quality | ESLint, React Hooks rules, Prettier, tsc | S04 |

Use supported compatible versions after repository inspection; TanStack Query v5-style patterns, Axios XSRF options and installed shadcn/Tailwind integration must be checked with actual pinned versions. npm/package-lock is default for new repo only; respect existing stable package manager. Pin Node/runtime and package manager, commit lockfiles, clean reproducible install, check advisories and peer dependencies. Do not auto-upgrade working repo, add packages without purpose or pick exact unsupported versions. No hosting/CI/procurement decision made here.

## 3. Folder structure (D03)

```text
dental-shop/
├── backend/
├── customer-web/
├── admin-web/
├── customer-mobile/          # unchanged
├── docs/
└── AGENTS.md
```

Same shape independently for each React app (not create empty folders):

```text
customer-web/                 # same convention in admin-web/
├── public/
├── src/
│   ├── app/
│   │   ├── router/
│   │   ├── providers/
│   │   ├── layouts/
│   │   └── guards/
│   ├── core/
│   │   ├── api/
│   │   ├── auth/
│   │   ├── components/{ui,common,feedback,forms,data-display}/
│   │   ├── hooks/
│   │   ├── types/
│   │   ├── config/
│   │   ├── constants/
│   │   ├── utils/
│   │   ├── validation/
│   │   ├── localization/
│   │   └── theme/
│   ├── features/
│   ├── assets/
│   ├── App.tsx
│   ├── main.tsx
│   └── vite-env.d.ts
├── tests/{unit,component,integration,e2e,fixtures,mocks}/
├── tests/setup.ts
├── AGENTS.md
├── .env.example
├── .gitignore
├── index.html
├── package.json
├── package-lock.json
├── tsconfig.json
├── vite.config.ts
├── eslint.config.js
├── playwright.config.ts
└── components.json
```

Braces shorthand only. `app` composition, router/providers/guards/layouts, `core` infrastructure and app-wide reusable UI (never imports features), `features` domain ownership, `assets` bundled assets, `public` approved static public assets only, `tests` fixtures not production data. No business logic in main/App; main mounts providers and root; App/router compose. Protected route lazy loading is performance not access control.

| Feature | Customer Web owner | Admin Web owner |
|---|---|---|
| F01 | auth/account | customers, eligibility |
| F02 | catalog incl restock | catalog |
| F03 | cart/checkout | N/A customer checkout; operations hours F13 |
| F04 | orders incl reorder/amendment | orders |
| F05 | orders delivery projection | fulfillment incl COD review |
| F06 | catalog indicative availability | inventory/QC |
| F07 | N/A | purchasing incl distributors/quotes |
| F08 | payments (own payment status) | finance incl payment, settlement, recon |
| F09 | returns | returns/claims; finance owns refunds |
| F10 | catalog/checkout approved price only | pricing |
| F11 | N/A customer analytics excluded | reports |
| F12 | support | support |
| F13 | notifications only approved channel/use, localization core, hours | operations |
| F14 | core/auth and account security | auth/security/evidence |

Customer folders: auth, account, catalog, cart, checkout, orders, payments, returns, support, notifications (if needed). Admin: auth, customers, catalog, orders, fulfillment, inventory, purchasing, finance, returns, pricing, reports, support, operations, security. This is ownership not screen count/feature expansion. No notification center, guest cart feature, or admin checkout implied. Appendix A assigns each canonical operation to audience and owner, not new routes.

## 4. Feature and UI pattern (D04)

```text
features/catalog/
├── pages/{ProductsPage,ProductDetailsPage}.tsx
├── sections/{ProductsSection,ProductDetailsSection}.tsx
├── components/{ProductCard,ProductGrid,ProductFilters}.tsx
├── hooks/{useProducts,useProductDetails}.ts
├── api/{catalog.api,catalog.endpoints,catalog.keys}.ts
├── types/{product.types,catalog.requests}.ts
└── validation/catalog.schema.ts
```

```mermaid
flowchart LR
  P[Page] --> S[Section]
  S --> C[Feature Components]
  C --> U[Core UI]
  S --> H[Feature Hooks]
  H --> A[Typed API Services]
  A --> HTTP[Central HTTP Client]
```

| Layer | Responsibilities | Forbidden |
|---|---|---|
| Page | Route params, compose sections/layout | HTTP, business rule orchestration |
| Section | Presentation orchestration, bind hooks and event handlers, render states | Network implementation, duplicate server policy |
| Component | Props, callbacks, local visual state, a11y | Direct HTTP, global query keys, price/stock authority |
| Hook | Queries/mutations/form interactions, orchestration and scoped cache effects | JSX rendering, business authority |
| API service | Exact operation ID/path/schema/headers, typed parse and transport metadata | Toast/navigation/global UI policy |
| Core HTTP | Secure transport, CSRF, errors, request IDs, timeouts | Domain policy |
| Types/validation | Request vs response schemas, runtime boundaries | Raw DB model, unapproved field |

`app → features → core` and `app → core`. Small simple pages may directly compose a component; no artificial section/hook. Cross-feature integration only public entrypoint (e.g. cart query and invalidation exported to checkout), no cycles, one owner of server resource. Keep DTO in owning feature; generic envelope/core types only in core. Avoid mega barrel files; no imports into other app. Keep business conditions in Laravel, render its allowed actions and explain denied states. Code split by route/feature as measured, not a split per component.

## 5. Core and reuse (D05)

| Group | Examples (when needed) |
|---|---|
| `components/ui` | shadcn Button, Input, Select, Checkbox, Dialog, Table, Tabs, Badge, Skeleton |
| `components/feedback` | LoadingState, EmptyState, ErrorState, InlineAlert |
| `components/forms` | FormField, FormError, SubmitButton, PhoneInput |
| `components/data-display` | DataTable, Pagination, StatusBadge, MoneyDisplay, DateDisplay |
| `components/common` | ConfirmDialog, SearchInput, FilterBar, PageHeader, SectionHeader, FileInput, DownloadButton, PermissionGate |
| Feature components | ProductCard, CartItem, OrderStatus, StockBalanceTable, RefundForm remain in features |
| `app/layouts` | CustomerLayout, AdminLayout, AuthLayout, RootLayout |

Search code before creating; reuse/extend via coherent variants and props, don't clone primitive components. Move into core only after demonstrated cross-feature usage and domain-independent responsibility. UI primitives keep accessible semantics; shadcn source local to app, review changes rather than blindly regenerate. StatusBadge receives presentation props not entire domain state machine; translation and mapping owned by feature. DataTable receives typed columns/rows and server callbacks, not API endpoints or a generic CRUD framework. No line-count quota; split by responsibilities and tests. PermissionGate is UX only; server still authorizes.

## 6. State boundaries (D06)

| State | Owner |
|---|---|
| Catalog/cart/orders/finance/inventory | TanStack Query, authoritative server projection |
| Current principal, role codes, MFA | Session query + narrow auth context, no duplicate store |
| Form draft | React Hook Form; local unsaved state only |
| Dialog/menu/tabs, local reducer | useState/useReducer |
| Theme/preferences | Context only if needed |
| Locale | i18next; customer locale path, admin chosen locale |
| Non-sensitive list params | URL Search Params |
| Sensitive list params | Ephemeral local state, cache key isolation below |
| Checkout quote/command recovery | In-memory scoped workflow, not global server state |

No copying useQuery results to local state except deliberate editable draft with original version. On refetch do not overwrite dirty draft; show stale conflict, preserve draft in memory and require review. Derived display values computed from current props, no effects mirroring server state. No persistent QueryCache, offline order, Service Worker caching private data, no automatic queued mutations on reconnect. localStorage only allowlisted locale/non-sensitive UI preferences, validate stored enum; no token, credentials, MFA, customer identity, address, cart/order, finance, evidence, quote, PSP URL or full request. No sensitive data in URL/browser history/debug logs/analytics. SessionStorage not an exemption. Browser back cache/pageshow triggers auth revalidation before private display.

## 7. Central HTTP and contract types (D07)

`core/api/{http-client.ts,api-response.types.ts,api-error.ts,response-parser.ts,csrf.ts,retry-policy.ts}` created as needed. One Axios instance per app, same-origin proxy preferred; only trusted fixed HTTPS API origin/path, no arbitrary absolute/protocol-relative URL; no credential forwarding to media/provider/external links. Use `/api/v1` once; framework `/sanctum/csrf-cookie` outside v1. All APIs use services, never raw Axios/fetch in render. Route path builders encode individual segments and validate ID shape; API path vs UI route independent.

### 7.1 Canonical envelope and primitive representation

```ts
export interface Pagination {
  current_page: number;
  per_page: number;
  last_page: number;
  total: number;
  has_more: boolean;
}
export interface ApiSuccess<T> {
  status: true;
  message: string;
  data: T;
}
export interface PaginatedResponse<T> extends ApiSuccess<T[]> {
  pagination: Pagination;
}
export interface ApiFailure {
  status: false;
  message: string;
  code: string;
  data: null;
  errors?: Record<string, string[]>;
}
export type ApiResponse<T> = ApiSuccess<T> | ApiFailure;
export type EntityId = string;
export type Money = string;
export type SignedMoney = string;
export type Cost = string;
export type IsoDateTime = string;
export type IsoDate = string;
export type Locale = 'ar' | 'en';
export type Currency = 'EGP';
export interface TransportResult<T> {
  body: T;
  httpStatus: number;
  etag: string | null;
  requestId: string | null;
  retryAfter: string | null;
  location: string | null;
}
```

Success `status:true,message,data` and L adds top-level pagination; failure `status:false,message,code,data:null,errors?`. No required meta or raw models. Null only when schema allows (Cart/Payment etc). HTTP 200/201/202 route-specific; 202 durable accepted, not payment/refund success; no JSON 204. Binary, CSRF bootstrap, webhook ACK exceptions (W backend only). Retain X-Request-ID, ETag, Retry-After, Location when supplied; on cross-origin verified allowlist expose required headers (including ETag/Retry-After/X-Request-ID/Location), exact credentials CORS. Missing required ETag disables V operation; no fabrication. Do not treat Location as safe redirect automatically.

IDs strings even decimal BIGINT up to 18446744073709551615; opaque public IDs for customer/SKU/order/return/support, scoped line_key; controlled decimal IDs other entities. No Number(id). JSON snake_case; no generic camelize that changes error paths. Money fixed 2 decimal strings, cost 6; signed only explicit contract (S03-G12 reversal projection gated); no JS float business calculations; formatting must preserve exact digits and sign; use string parts/BigInt or verified exact formatter, `null` localized unknown not zero. Qty int positive <=4294967295 + domain limit; version positive UINT32; counts safe nonnegative. UTC ISO8601 to 6 fractions; Date-only stays calendar date, use Africa/Cairo for displayed instants, no hard-coded offset or client calendar policy. Do not round/truncate authoritative values. Absent optional input != null; strict outgoing schema allowlist, no unknown body fields. Accept future optional response fields by stripping/ignoring, never read/store unapproved fields; missing required field/type mismatch → contract error; unknown enum → explicit unavailable/refresh and disable affected actions, never map to success; preserve distinction from valid business `unknown` status.

### 7.2 Reference transport implementation (illustrative, not compiled)

Selected topology is a technical preference not actual deployment approval: browser app serves same-origin `/api/v1` and `/sanctum/csrf-cookie` via Nginx to Laravel; two isolated origins, host-only and audience-specific session/CSRF cookies or independently verified route-scoped scheme. Exact CSRF cookie/header configured in tandem with backend, no accidental default sharing. If approved deployment uses cross-origin, explicit trusted origin, correct browser-readable CSRF cookie strategy and CORS verification are required; Axios options alone cannot solve inaccessible cookie. No production auth until G03 tests.

```ts
// core/api/http-client.ts — preferred same-origin transport
import axios from 'axios';
import { getLocale } from '@/core/localization/language';
import { normalizeApiError } from './api-error';
import { csrfCookieName } from '@/core/config/env';

export const httpClient = axios.create({
  baseURL: '/api/v1/',
  timeout: 30_000,
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: csrfCookieName,
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: { Accept: 'application/json' },
});

httpClient.interceptors.request.use((config) => {
  // Call services with relative contract paths only; no caller override.
  const path = config.url ?? '';
  if (config.baseURL !== '/api/v1/' ||
      !/^\/[a-zA-Z0-9/_%{}.-]+$/.test(path) ||
      path.startsWith('//') || /(?:^|\/)\.{1,2}(?:\/|$)/.test(path)) {
    throw new Error('Untrusted API path');
  }
  // Also reject percent-encoded path traversal/slash/backslash in path IDs
  // in typed path builders; do not accept free URL input.
  config.headers.set('Accept-Language', getLocale());
  return config;
});
httpClient.interceptors.response.use(
  response => response,
  (error: unknown) => Promise.reject(normalizeApiError(error)),
);
```

Example uses a fixed relative base; verify Axios joins path `/catalog/...` under `/api/v1/` in pinned version; use strict origin/path allowlist on resolved URL and reject config overrides at wrapper boundary (example interceptor not sole security). Session epoch is enforced in the scoped service wrapper described below, not interceptor global navigation. CSRF bootstrap is separate fixed same-origin request through core with credentials and no JSON parser (framework response). Never override request baseURL/adapter/headers with user input, never pass arbitrary `Location` or PSP URLs to this client. For JSON set appropriate content type; GET no body; multipart browser generates boundary. Normalize HTTP failures and malformed/HTML proxy errors safely; don't display server HTML/stack traces. Cancellation is distinct from failure. `ApiError` discriminants: kind `http|network|timeout|cancelled|contract`, optional status/code/field errors/request ID/retry-after. Do not include request body, response raw payload, cookie/token or original Axios config in retained error/log.

Scoped transport captures principal/session epoch and locale at start; checks epoch again before returning DTO and in error handlers; old response (including 401/403) cannot modify new session or trigger its logout. On scope change block rendering synchronously, cancel queries and detach old QueryClient/mutation callbacks; see §12. API parser checks HTTP code and success/failure envelope together, operation-specific schema (incl L, empty and null); failures thrown, never mistaken for successful data. For valid HTTP errors parse safe envelope; invalid envelope remains transport/contract error with safe status and request ID. Use validated stable code, not localized message matching. Unknown 2xx state or invalid DTO after mutation → unknown outcome/recovery, not retry new command.

### 7.3 Reference schema and service (F02-API-002/003)

```ts
import { z } from 'zod';
const id = z.string().min(1);
const money = z.string().regex(/^\d{1,12}\.\d{2}$/);
const uint = z.number().int().min(0).max(4294967295);
const eligibility = z.enum(['eligible','ineligible','unknown','sign_in_required']);
const mediaSchema = z.object({
  id, alt_ar: z.string().nullable(), alt_en: z.string().nullable(),
  sort_order: uint, url: z.string().max(2048),
});
export const skuSchema = z.object({
  id, sku_code: z.string(), category_id: id,
  name_ar: z.string(), name_en: z.string(),
  description_ar: z.string().nullable(), description_en: z.string().nullable(),
  brand: z.string().nullable(), shade: z.string().nullable(),
  pack_variant: z.string(), pack_units: uint.nullable(),
  current_price: money.nullable(), currency: z.literal('EGP'),
  in_stock: z.boolean(), is_purchasable: z.boolean(),
  eligibility_status: eligibility, images: z.array(mediaSchema),
});
// S02 §4 L(Sku) = DList without named child arrays.
export const skuListItemSchema = skuSchema.omit({ images: true });
export type Product = z.infer<typeof skuSchema>;
export type ProductListItem = z.infer<typeof skuListItemSchema>;
export const productsParamsSchema = z.object({
  page: z.number().int().min(1).optional(),
  per_page: z.number().int().min(1).max(100).optional(),
  category_id: id.optional(), search: z.string().trim().min(1).max(100).optional(),
  in_stock: z.boolean().optional(),
  sort_by: z.enum(['id','name_ar','name_en','current_price']).optional(),
  sort_direction: z.enum(['asc','desc']).optional(),
}).strict();
export type ProductsParams = z.infer<typeof productsParamsSchema>;
```

The above reference schemas show exact field allowlists and list/detail distinction; tighten per-field sN, public ID/decimal ID lexical bounds, safe totals, nonempty and domain constraints per S02 at implementation; validate media URL as approved public HTTPS/same-origin asset before rendering, never credentials. Strict enum parse failure renders safe contract/unavailable state (not default eligibility); a per-field unknown presentation can be introduced with explicit tests. `pack_units` uses positive domain constraint where non-null. No synthetic image URL on list; detail loads images, alternative list thumbnail needs explicit compatible API delta if required by later UI. Do not fetch every detail as N+1 workaround.

```ts
// catalog.endpoints.ts
export const catalogEndpoints = {
  categories: '/catalog/categories', // F02-API-001
  skus: '/catalog/skus', // F02-API-002
  detail: (id: string) => `/catalog/skus/${encodeURIComponent(id)}`, // F02-API-003
} as const;

// catalog.api.ts
export async function getProducts(params: ProductsParams, signal: AbortSignal) {
  const safeParams = productsParamsSchema.parse(params);
  const response = await httpClient.get<unknown>(catalogEndpoints.skus, {
    params: safeParams, signal,
  });
  // parseList validates HTTP/envelope, pagination and each item, strips extras.
  return parseList(response, skuListItemSchema);
}
```

Helpers (`parseList`, `normalizeApiError`, scope wrapper, env) are reference interfaces to implement and test; no claim of standalone compile-ready application. All operation schemas from S02 §4/5 and controlled S03 delta; canonical API inventory Appendix A. Never hand-code incompatible DTO from database. No OpenAPI generated client requirement until S02-V03 verified; if adopted later, preserve typed service boundaries and runtime parsing.

## 8. TanStack Query (D08)

One QueryClient per app/session epoch; no global persisted cache. Query keys organized by feature and include audience/principal/epoch/authorization context/locale and canonical filters. Prefer a stable non-sensitive opaque scope identifier, not raw identity/role grants. No secrets, PII, address, phone, quote or sensitive search text in keys. Sensitive filters kept locally; use ephemeral opaque filter-set ID in key and stable immutable input for its queryFn; change ID on any semantic input change, clear old query on exit/change. No free text sensitive parameter in URL or telemetry. Keys must distinguish all requests that vary response. Public catalog varies eligibility by principal; guest and signed-in scope separated.

```ts
interface CatalogScope {
  audience: 'customer-web';
  scopeId: string; // Opaque in-memory session/public context
  epoch: number;
  locale: 'ar' | 'en';
}
export const catalogKeys = {
  all: (scope: CatalogScope) => [scope, 'catalog'] as const,
  lists: (scope: CatalogScope) => [...catalogKeys.all(scope), 'list'] as const,
  list: (scope: CatalogScope, params: ProductsParams) =>
    [...catalogKeys.lists(scope), params] as const,
  detail: (scope: CatalogScope, id: string) =>
    [...catalogKeys.all(scope), 'detail', id] as const,
};
export function useProducts(params: ProductsParams) {
  const scope = useCatalogScope();
  return useQuery({
    queryKey: catalogKeys.list(scope, params),
    queryFn: ({ signal }) => getProducts(params, signal),
    staleTime: 30_000,
    enabled: useCatalogContextReady(),
  });
}
```

Hooks called unconditionally; protected queries enabled only after current session/permission/MFA context verified. Pass AbortSignal; don't interpret abort as rollback. For protected data, guard the view before displaying cached data, not just disable fetching. Public queries may retain safe prior page while same scope/filter context (page transition only); show updating state and disable commands based on placeholder data. TanStack Query marks placeholder as success; `isPlaceholderData` must be checked. No placeholder between users/roles/locales; protected and finance default no placeholder. Background errors distinguish auth denial from network failure; hide protected financial data when access no longer verified. No guaranteed immediate revocation on an idle browser: server enforcement every request, revalidate on focus/reconnect/pageshow and before sensitive entry, clear on relevant auth failures/change. Do not promise push revocation without mechanism.

| Data | Initial engineering default (not SLA) |
|---|---|
| Public category | staleTime 5 min |
| SKU list/detail | 30 sec |
| Cart/order/inventory/finance/session | 0 sec; explicit revalidation triggers |
| Checkout preview | scoped in memory; no persisted cache, invalidate on any input change |
| Query gcTime | 5 min public/default; private scope removed on exit/revocation |
| Focus/reconnect | refetch safe eligible queries; no blind mutation replay |
| Polling | explicit only for known pending resource; e.g. 2/4/8/15s capped with finite session budget; stop on terminal/exit/auth loss and offer manual status refresh; tune S05 |

```ts
export const makeQueryClient = () => new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000, gcTime: 5 * 60_000,
      refetchOnWindowFocus: true, refetchOnReconnect: true,
      retry: shouldRetryRead, retryDelay: getReadRetryDelay,
    },
    mutations: { retry: false, networkMode: 'always' },
  },
});
```

Read retry max 2 additional attempts for GET network/timeout, 503, 429; no automatic retries for other 4xx/500/cancel/contract error. `shouldRetryRead` checks failureCount < 2, typed error and safe GET policy; no second retry layer Axios. Retry-After accepts seconds or HTTP-date; respect full wait, if too long for interactive budget do not auto retry, display manual retry after delay. Exponential backoff with jitter otherwise; no negative delay. Each request initial timeout 30s S02; cancel when view no longer needs result. Non-GET preview is read-only business operation but still POST; no automatic mutation retry. `networkMode:'always'` prevents offline-paused mutations auto-resuming later; submit only explicit online attempt, handle transport failure as potentially unknown. No persisted mutations; don't resume paused mutations on startup. `isPending` vs `isFetching` vs `fetchStatus:'paused'`: no indefinite initial spinner when query disabled/offline; use explicit state. Fresh permission check for protected data and command even when cache warm.

### 8.1 Mutation and invalidation map

| Successful confirmed operation | Invalidate affected prefixes / details |
|---|---|
| Cart create/update/remove/reorder | cart + preview (invalidate local quote); catalog if relevant |
| Checkout accepted | cart, orders list/detail, own payment, affected catalog |
| Cancel/amend/apply/assent | order/amendments/payment/returns where affected, cart/catalog if stock effect |
| Catalog edits/publish | admin category/SKU list/detail, pricing where relevant |
| PO/receipt/QC/count/adjustment | purchasing, receipt, inventory/lot, relevant report; no fake stock |
| Pick/dispatch/delivery/RTS | order, fulfillment, inventory, affected finance/return projections |
| Collection/settlement/company receipt/allocation | finance relevant lists/detail/recon/report |
| Refund/claim/credit/chargeback | actual source liability and affected orders/returns/finance/reports, separate supplier/customer effect |
| Price/campaign approval/activation | pricing/catalog affected, reports if effect; gated activation |
| Support command | case/event only; other features only on actual distinct command |
| Role/revocation/MFA change | refresh session, rotate scope and purge protected caches |

Only after scope still current; use setQueryData for exact full authorized current projection if appropriate; replay may reflect original snapshot not current, refresh before any next V command. No optimistic mutations of stock, money, price, checkout, approvals or sensitive lifecycle. Invalidation doesn't cross apps/devices; backend revalidation, refetch on relevant visits/focus/reconnect; no new realtime stack. `onSuccess` handles accepted vs completed, `onError` handles conflict/unknown; avoid generic success toast on all 2xx. If refetch fails after confirmed command, keep explicit result + refresh failure, don't repeat command.

## 9. Duplicate submission, concurrency and recovery (D09)

S02 flags I=idempotency, V=If-Match, G=gate, L=paginated; Appendix A preserves exact flags. Never add required precondition or retry behavior to a route without contract. For I use `crypto.randomUUID()` once per logical intent, scope actor + operation + path, immutable exact payload and original If-Match (if V). Synchronous ref lock prevents double-click before React updates, disable relevant submit/action and accessible feedback. Same key + exact original body/headers only for explicit safe recovery while same authorized principal; no new key on timeout/unknown, no automatic write retry after session expiry/MFA/CSRF reinit. I+V replay uses original tag, not fresh version. Backend has final domain uniqueness even different keys. For non-I mutations unknown → read verified state; never replay blindly.

Strong ETag opaque S03-G05: preserve exact string incl quotes; get from designated aggregate resource detail (or cart GET); not reconstruct from JSON version, not list/child tag for parent V. Bind cached tag to actor/resource/locale/representation; on locale or authorization change invalidate tags/drafts or require fresh review. Original form draft retains original ETag while editing. `412 VERSION_CONFLICT`/`428 PRECONDITION_REQUIRED`: fresh GET then explicit review; don't auto-resubmit. Approvals bind content hash/revision independently of version. Missing ETag blocks V and reports contract defect. Mutation replay must not pass historical ETag as current; fresh GET required. G06: full DTO not partial JSON, original logical result/status + current authorized projection only where compatible, immutable snapshots where possible, expired action URL null; route-specific fixtures required before enabling affected I routes.

```ts
// Reference pattern for one mounted, session-scoped command owner.
// Store survives navigation within the workflow if needed, never persisted.
interface Intent<T> {
  readonly key: string;
  readonly body: Readonly<T>;
  readonly ifMatch?: string;
  readonly epoch: number;
}
function newIntent<T>(body: T, epoch: number, etag?: string): Intent<T> {
  return Object.freeze({
    key: crypto.randomUUID(), body: structuredClone(body), epoch,
    ...(etag === undefined ? {} : { ifMatch: etag }),
  });
}
function commandHeaders<T>(intent: Intent<T>) {
  return {
    'Idempotency-Key': intent.key,
    ...(intent.ifMatch === undefined ? {} : { 'If-Match': intent.ifMatch }),
  };
}
```

Treat nested body as immutable; capture serialized canonical request once or deep freeze in implementation; no editing intent while unresolved. `useRef` guard before await, release only for defined result/recovery state; block new logical intent while outcome unknown, not just while HTTP pending. Controller/service checks epoch before send and before callbacks. `AbortSignal` on read doesn't undo a write; mutation response arriving after navigation/session switch cannot revive cache or show success in unrelated session. Use explicit user-triggered recovery after fresh auth and review; `REQUEST_IN_PROGRESS` honor Retry-After, `IDEMPOTENCY_CONFLICT` stop, investigate. Network timeout, browser abort, unexpected 5xx or malformed 2xx after write treated as outcome unknown unless contract proves no durable effect. HTTP 503 defined by S02 before durable acceptance, but generic proxy 503 not proof.

### 9.1 Reload/lost response

If known order/payment/refund/other resource ID, GET exact authorized detail/status, limited polling for accepted pending. If create response lost with no ID, inspect existing cart/order lists and relevant authorized domain records; do not guess matching by amount/date alone. Keep original I intent in memory while workflow active; on reload lost payload/key cannot be reconstructed from PII storage or new key. If no unambiguous authoritative evidence, block retry for unresolved operation and use existing authorized support/ops path. Do not invent lookup endpoint; G04/G06 route-specific recovery evidence required, including reload, two tabs, logout and process crash. Browser-only lock not final guard, and after full reload local memory is lost: backend domain uniqueness and recovery contract must guarantee no duplicate effect before affected route enabled. No promises of exactly-once UI. No new status endpoint without S02 delta. Payment redirect URL only from validated `PaymentAction`, allowlisted HTTPS provider host per approved integration, not Axios; no arbitrary callback success or card data, no history/log/analytics token capture. Refresh status on return, no second attempt until definitive verified safe path.

## 10. Form handling (D10)

React Hook Form + Zod resolver; field presentation and schema validation before submit, Laravel authoritative validation (stock, price, coverage, eligibility, permissions, approvals). Use explicit schema per operation and build allowed request from form values; distinguish optional absence vs null, numeric input lexical conversion to safe int only, no generic coercion; money inputs strings, never float; validate server field error paths against registered fields, unknown errors in accessible summary; no HTML interpolation. Preserve draft on retry/conflict in memory; reset only successful/explicit discard or auth loss. Dirty draft not overwritten by background refetch. No second confirmation for COD; ConfirmDialog only for actual sensitive destructive/approval/assent needs under approved rules, no extra confirmations without policy.

```ts
import { z } from 'zod';
const egyptMobile = z.string().regex(/^\+201[0125]\d{8}$/);
export const addressSchema = z.object({
  recipient_name: z.string().trim().min(1).max(180),
  mobile: egyptMobile,
  street_details: z.string().trim().min(1).max(500),
  region_code: z.string().trim().min(1).max(80),
  delivery_notes: z.string().trim().min(1).max(500).nullable().optional(),
}).strict();
export const checkoutPreviewSchema = z.object({
  cart_version: z.number().int().min(1).max(4294967295),
  payment_method: z.enum(['cod','online']), address: addressSchema,
}).strict();
export const placeOrderSchema = checkoutPreviewSchema.extend({
  quote_token: z.string().min(1).max(4096),
}).strict();
// useForm({ resolver: zodResolver(checkoutPreviewSchema), mode: 'onSubmit', ... })
```

Normalize local `01[0125]xxxxxxxx` to `+20...` once before validation (keep leading zeros in raw input), accept canonical E.164; no verification by regex alone. Localize Zod errors using keys or error mapping, no static English user text. Password schema/verification/recovery/MFA remains gated; candidate min 12 not a policy approval. Email optional/null as operation schema. Region from actual approved `GET /checkout/delivery-areas`; no invented districts/fees. Multipart file limit/type UI prechecks not scanner; no file content persisted. Use server-side 422 mapping (e.g. `items.0.quantity`), focus first invalid field or summary, no arbitrary `setError` paths. No error toast on every field change.

## 11. Router, layout and guard rules (D11)

`app/router/{router.tsx,route-paths.ts}`, `app/layouts/{RootLayout,AuthLayout,CustomerLayout/AdminLayout}.tsx`, `app/guards/{RequireAuth,GuestOnly,RequirePermission,RequireMfa}.tsx` as applicable. React Router SPA, route-level lazy chunks and error boundaries. App route constants independent of API routes. Customer localized path prefix `/ar` or `/en` with valid fallback ar for unqualified entry; no redirect loop or automatic changing an explicit shared URL; locale route changes must not unexpectedly resubmit. Admin locale from allowed preference. Direct links and reload work with SPA fallback only for frontend route; Nginx never rewrites API/static/evidence errors into index.html. Preserve actual 404 behavior for public SEO (G02). Not a screen inventory.

| Customer path group (proposed engineering routes) | Access |
|---|---|
| `/:locale/products/*`, `/:locale/categories/*` | Public published lawful content |
| `/:locale/auth/*` | login/registration/recovery gated where needed |
| `/:locale/account/*`, `/cart`, `/checkout` under locale | Authenticated customer |
| `/:locale/orders/*`, `/returns/*`, `/support/*` under locale | own scope |

| Admin path group | Access |
|---|---|
| `/auth/*` | admin bootstrap/challenge as approved |
| `/catalog/*`, `/customers/*`, `/orders/*` | scoped operation grants |
| `/fulfillment/*`, `/inventory/*`, `/purchasing/*` | scoped grants; F whenever financial data incl purchase costs |
| `/finance/*`, `/reports/*` | scoped grants + current MFA for sensitive finance/report |
| `/returns/*`, `/pricing/*`, `/support/*`, `/operations/*`, `/security/*` | scoped grants; F for any sensitive projection/action |

Guard: unknown/bootstrap/error → block private UI, retry safe session read; anonymous → sign-in; authenticated but unknown grant → fail closed affected operation; denied → 403; MFA needed → approved challenge; authorized → enable page and queries. Owner MFA required for protected admin operations except approved bootstrap/challenge/enrollment/logout. GuestOnly never loops when unknown or blocked. Route guard must run before protected loader/query, not merely hide after request. `returnTo` local app path only, validated no protocol/host/`//`/encoded traversal; drop sensitive params, don't auto-resubmit financial/checkout command after login. Object scope always backend; 404 for foreign IDs without leak. Layout composition no API direct calls.

## 12. Authentication, authorization, session isolation (D12)

| Purpose | Customer Web | Admin Web |
|---|---|---|
| Login | F01-API-002 `POST /auth/session` | F14-API-001 `POST /admin/auth/login` |
| Bootstrap | F01-API-005 `GET /me` → Customer | F14-API-003 `GET /admin/me` → AdminSession |
| Logout | F01-API-004 `DELETE /auth/session` | F14-API-002 `POST /admin/auth/logout` |
| Principal | Customer | AdminUser |
| Credential | Sanctum cookie, CSRF | distinct admin cookie, CSRF; no bearer |
| MFA | no new mechanism inferred | F14-API-004/005/006 gated DEP-018 |

Paths under `/api/v1`. Login session response `Session={user:Customer}`, admin `{user:AdminUser,mfa_required:bool,mfa_verified:bool}`; Customer GET /me returns Customer directly, not Session wrapper. Logout returns `{revoked:bool}`; do not claim revocation on transport failure. Login/register G gates DEP-022/018; no OTP or recovery format invented. `/auth/mobile-token` is mobile only, not React. CSRF bootstrap at fixed framework path before auth/write as appropriate; Laravel rotates session and CSRF proof; rebootstrap after rotation as verified. 403 CSRF_FAILED (Laravel 419 normalization) → refresh CSRF and safe explicit review, not blind write repeat. Distinguish unauthenticated 401, forbidden 403, MFA_REQUIRED, CSRF_FAILED and foreign 404. No global redirect for public login invalid credentials/guest bootstrap; session owner decides transition, avoid redirect loops. Public browse remains available even if session revalidation fails; guest eligibility context separately verified, no private data displayed.

### 12.1 Security lifecycle

- HTTPS, Secure HttpOnly session cookie, appropriate SameSite, isolated cookie namespace/host/path and CSRF proof, exact CORS origins and credentials if needed; no shared parent-domain cookie if it breaks isolation. Customer/Admin distinct server guards/providers, no bearer fallback for admin, no credential ambiguity, no token in localStorage/sessionStorage/URL. `VITE_*` public config only. No CSRF secret in logs; XSRF cookie is intentionally readable as per framework, session cookie never JS-readable.
- Session states `checking|anonymous|authenticated|unavailable|loggingOut`; access state separate `unknown|allowed|denied|mfaRequired`. Session query owns user; narrow context publishes readiness/epoch, not redundant store. On bootstrap 401 guest, 503/network unavailable (not anonymous), fail closed for protected routes. Refresh session on focus/reconnect/pageshow, after login/role/MFA operations and relevant protected entry. Use current session MFA for all finance reads/writes, exports/downloads, costs/margins/financial audit/evidence incl purchasing; owner protected routes also MFA except explicit bootstrap. No owner bypass. After verification refetch GET /admin/me, don't trust enrollment as verification or locally manufacture proof TTL. MFA expiry/revocation triggers purge/hide affected scope, do not auto replay command.
- S04-G01: AdminUser has `role_codes`, no full effective capability projection. Role codes alone not grants; server may narrow by operation/record/field. Use approved verified role mapping only if complete; never query all roles as workaround or infer `owner` universal. If not sufficient, affected UI blocked pending approved least-privilege session capability projection (candidate additive field, no change applied) and fixtures. `allowed_actions` only where DTO declares it; not universal. Backend checks each request, including replay. UI action gating cannot replace policy or prove permission.
- On logout/401/disable/role or principal switch: synchronously stop private rendering and advance epoch, disable protected observers, abort reads, discard old QueryClient (cancel + clear incl mutations) and private forms/drafts/ETags/blobs; new instance/epoch, only matching request callbacks can mutate active state. Old mutation may commit server-side, no cancellation claim. Session-invalid events from stale epoch ignored. Browser back/forward cache must revalidate before display; server private responses `Cache-Control: no-store` as deployment verification, no service worker persistence; purge Blob URLs and revoke previews. Cross-tab BroadcastChannel optional event-only for same app, no user/role data; revalidate on receipt, no cross-app logout. If logout fails, local locked screen pending verified logout or explicit same-principal reauthentication; don't imply remote revoked. Check simultaneous app sessions and independent logout with real browser, no stale view after back/reload.
- All untrusted product strings render as text; no dangerous HTML, remote script or unrestricted external URL. CSP, frame restrictions and safe headers in S05, validate integration return origins. No PII/raw payload/credentials/payment URLs in console/error tracker/analytics; request ID + operation + status + code + latency only (redact sensitive search query strings at proxy and backend). No private data in public build or source fixtures. No financial export without scoped endpoint and MFA.

## 13. Standard states and error handling (D13)

| State | Behavior |
|---|---|
| Initial/disabled | explain required inputs; no spinner for disabled query |
| Loading | Skeleton or LoadingState, aria-busy, not blank |
| Background fetching | keep safe data with update cue; no full-page spinner; no stale sensitive actions |
| Empty | successful list [] or explicit null semantic (cart/payment) only; not failed request |
| Submitting | synchronous action guard, pending feedback |
| Success | verified actual effect only; refresh failure separately |
| Accepted/Pending | 202 or pending domain state; status follow-up |
| Unknown | transport or domain outcome uncertain; safe recovery, no duplicate |
| Error | context-specific safe message and allowed retry |
| Forbidden/MFA | hide affected data immediately, purge and handle guard |
| Conflict/Stale | preserve draft and review fresh source |

Root and route ErrorBoundary catch rendering errors, not substitutes for network errors/event callbacks; safe report and reset/navigation without auto replay. User-facing translation by stable code; server localized message only if valid/safe, generic fallback for unknown code. Request ID for support if supplied. Error state retry appropriate to read only; command recovery explicit.

| HTTP | Code / handling |
|---|---|
| 400 | BAD_REQUEST, correct contract/inputs; no retry |
| 401 | UNAUTHENTICATED; session flow per §12 |
| 403 | FORBIDDEN purge affected; MFA_REQUIRED challenge; CSRF_FAILED rebootstrap, no blind replay |
| 404 | RESOURCE_NOT_FOUND, no existence leak |
| 405 | METHOD_NOT_ALLOWED, contract defect |
| 409 | domain code table below; no generic retry |
| 412 | VERSION_CONFLICT fresh GET + review |
| 413/415 | FILE_TOO_LARGE/UNSUPPORTED_MEDIA_TYPE, adjust file |
| 422 | VALIDATION_ERROR field map + summary |
| 428 | PRECONDITION_REQUIRED fresh GET/tag, review |
| 429 | RATE_LIMIT_EXCEEDED honor Retry-After |
| 500 | INTERNAL_ERROR safe message, mutation outcome unknown if not proven |
| 503 | SERVICE_UNAVAILABLE preacceptance in S02; proxy ambiguity, §9 |
| transport | timeout/network/cancel/contract distinguished; no raw stack or HTML |

| S02 domain code (409) | Web action |
|---|---|
| PRICE_CHANGED_RECONFIRM | discard quote, show fresh preview and explicit assent to changed price, not second COD confirmation |
| INSUFFICIENT_STOCK | refresh cart/catalog, show affected issues, no fake availability |
| HOLD_EXPIRED | refresh order/payment verified status, no release from UI |
| PAYMENT_UNKNOWN | pending/unknown, verify via existing GET, no new charge |
| IDEMPOTENCY_CONFLICT | stop, reconcile original intent |
| REQUEST_IN_PROGRESS | same intent recovery after Retry-After |
| INVALID_STATE_TRANSITION | refresh actual resource/allowed actions |
| OWNER_APPROVAL_REQUIRED | show authorized review/approval path, no bypass |
| POLICY_NOT_APPROVED | block effect, no invented defaults |
| QUALITY_HOLD | show block/exception, no sale/release |
| SKU_NOT_ELIGIBLE | deny action, no speculative eligibility proof |
| ALLOCATION_EXCEEDED | refresh financial facts, no client correction |
| DUPLICATE_REFERENCE | investigate reference, no overwrite |
| CANCEL_WINDOW_CLOSED | refresh and use support path |
| CARRIER_EVENT_UNVERIFIED | no transition before evidence |
| NOT_CONFIGURED | gated/unavailable, no mock operation |

## 14. List/search/filter/pagination (D14)

S02 L data array + top-level pagination; default page1/per_page20, cap100, `last_page=max(1,ceil(total/per_page))`, has_more as server, stable server sort with ID tie; page beyond last returns [], don't infer error or loop. `search` trim 1..100, omit empty, debounce 350ms engineering start; page reset on search/filter/sort/per_page, normalize permitted params and no arbitrary query field. Direction asc/desc; exact defaults per operation, no assumption all lists sort by price. No client-side global filtering/sorting of paginated subset. Date filters inclusive Cairo business dates, max report range366 days S02, date-only no UTC conversion. Query boolean serialization exact lexical API; GET no request body; avoid bracket array params unless contract. Display total/current/last/has_more and use server next; if deletion leaves page beyond last, redirect once to known valid last page or show empty + back, no refetch loop. Retain non-sensitive URL params for Back/Forward/deep links; validate route input, no sensitive phone/PII/reference in browser route/history. Clear filters resets defaults; sensitive search kept local with opaque key as §8 and log redaction at API proxy. Do not export full unbounded list or add unapproved export endpoint.

```json
{"status":true,"message":"تم تحميل البيانات","data":[],"pagination":{"current_page":1,"per_page":20,"last_page":1,"total":0,"has_more":false}}
```

Example `GET /api/v1/catalog/skus?page=1&per_page=20&search=gloves&in_stock=true&sort_by=name_ar&sort_direction=asc`. F02-API-002 only supported filters as §7.3. `ProductFilters` emits params, `useProductListParams` owns validated URL mapping, `useProducts` consumes stable params, `Pagination` receives server fields and callbacks. No HTTP inside shared component. Disable actions on placeholder rows; no stale cross-context results. Reset and abort obsolete reads on change.

## 15. Localization & RTL/LTR (D15)

`core/localization/{i18n.ts,language.ts,locales/ar/,locales/en/}` with common.json, validation.json, errors.json and feature namespaces as needed. Arabic default/fallback, supported `ar|en`, customer explicit locale route is source for view, admin preference allowlisted; update `<html lang dir>` and Direction provider for UI library/portals; `Accept-Language` all calls including CSRF/error responses as appropriate. locale change invalidates localized queries/ETag/draft previews; protect unresolved command original body/key/If-Match (locale excluded hash by S02), no automatic replay. Use translation keys not raw user text, translate errors/empty/aria labels/status, no API enum translation on wire. Product bilingual fields exact; do not invent medical claims/translation, preserve unit/pack/shade. Display unknown content safely if missing. Intl locale format currency EGP with exact decimal-string preservation (test upper bounds), Africa/Cairo display instants, date-only unchanged; numbers and refs mixed direction with `bdi`/appropriate dir, mobile input LTR. CSS logical inline/block, Tailwind logical utilities, reverse only directional icons; test dialogs/dropdowns/table keyboard and overflow in both directions. No language-dependent business logic.

```ts
export function applyLocale(locale: 'ar' | 'en') {
  document.documentElement.lang = locale;
  document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr';
}
```

## 16. Theme and design tokens (D16)

`core/theme/{index.css,tokens.css,base.css,theme-provider.tsx}` where needed. Foundation → semantic → component variants. Token names shared convention, values independently determined by visual design, no palette/font/branding chosen and no dark-mode feature implied. categories: color, typography, spacing, radius, elevation, border, motion, breakpoints, z-index; semantic background/foreground/primary/primary-foreground/border/destructive/success/warning/focus; shadcn mappings to CSS variables and Tailwind installed version. Example symbolic only (undefined foundation until visual design, not deployable stylesheet):

```css
:root {
  --background: var(--color-background);
  --foreground: var(--color-text);
  --primary: var(--color-primary);
  --primary-foreground: var(--color-on-primary);
  --border: var(--color-border);
  --destructive: var(--color-danger);
  --success: var(--color-success);
  --warning: var(--color-warning);
  --radius: var(--radius-md);
}
```

No hardcoded brand colors in feature code, no arbitrary spacing when semantic/utility token exists. Do not add theme switcher or design screens. ThemeProvider only if necessary. Contrast/focus/motion checked when actual values selected.

## 17. Responsive engineering (D17)

Mobile-first customer, responsive operational admin. Initial test widths 320 (WCAG reflow), 360, 390, 640, 768, 1024, 1440 CSS px and content-driven breakpoint edges. Use same semantic component/layout with responsive CSS, not two duplicate apps/screens. No device sniffing or disable checkout on small screens. Dense admin tables may scroll within labeled accessible container where two-dimensional layout necessary; critical actions/fields remain reachable, no silent hide of money/status. Long Arabic/English content, zoom, touch, landscape, keyboard, dialog viewport, slow network tested. Use image dimensions/aspect ratio to avoid layout shifts. Breakpoint/token choices engineering starting points not approved screen design.

## 18. Accessibility (D18)

WCAG 2.2 AA engineering target, no conformance claim until actual audit. Keyboard navigation, logical tab order, visible/non-obscured focus, skip link/landmarks, semantic headings, buttons vs links, accessible names for icon buttons, meaningful alt text and decorative empty alt, labels/description/errors linked, focus first invalid field or summary, announce relevant status via live region, loading aria-busy, no color-only status, dialogs focus trap/restoration and Escape as appropriate. Contrast 4.5:1 normal text/3:1 large and relevant non-text contrast criteria; target size 24×24 CSS px or documented criterion exceptions; preferably larger on touch. Respect reduced motion, zoom 200%, reflow 320 CSS px with criterion exceptions (data tables may need 2D scroll, individual cells still readable); accessible authentication/paste/password manager support consistent with approved security mechanism. Test AR/EN and portals, manual keyboard and screen reader smoke, automated checks supplemental not sufficient. shadcn accessible primitives don't guarantee customized result. No visual design in S04.

## 19. SEO & performance (D19)

Customer React/Vite SPA first; no Next.js/SSR server now. Google can render JS but crawling/indexing not guaranteed. Public published SKU/category only, stable URLs `/ar/products/:id` and `/en/products/:id` with opaque IDs already in contract (no new slug DB field). HTML anchor links for navigation, localized titles/descriptions, canonical self appropriate for each language, reciprocal hreflang ar/en (optional x-default after route policy), public anonymous metadata only; never personalized eligibility, user-specific data or unapproved prices as public offer. Product/Breadcrumb structured data from visible actual lawful content, no fake rating, no unapproved medical claims or offers; if price/availability not reliably public omit unsupported offer. Sitemap generated from actually published public URLs via existing backend/build process once source confirmed; don't add arbitrary API route or expose restricted content. Query/filter URL duplicate handling; private/account/checkout/admin noindex as appropriate, auth actual security. Robots.txt not security and blocking crawl alone doesn't assure noindex; use initial HTTP/header/meta appropriate, don't serve noindex on all public SPA shell then rely on JS removing it. Correct HTTP 404 for missing/unpublished product when feasible via routing/render strategy; SPA shell 200 cannot be changed by JS, fallback tested soft-404 mitigation (e.g. noindex after confirmed missing; don't noindex on transient network failure). Don't rewrite API 404 to shell. If CSR rendered HTML/indexability fails, evaluate limited static prerender using approved public data and freshness/invalidation before any SSR/stack change; G02 launch evidence, no actual crawler test run. Admin no SEO, no public sitemap, noindex plus auth.

Performance: lazy route chunks, avoid over-splitting, bounded lists, efficient images and dimensions, lazy below-fold only (important above-fold eager as appropriate), no N+1 detail fetch for cards, avoid repeated network waterfall, query dedupe, inspect bundle, no speculative caching infra. Measure LCP/INP/CLS on representative devices/network in Egypt, build size/network waterfall/accessibility; NFR-PERF-01 targets TBD S05, no invented SLA or traffic benchmark. Private data no caching for performance at security expense.

## 20. Coding, naming and quality (D20)

English code/identifiers/comments. UI text translation keys. TypeScript strict; `noUncheckedIndexedAccess`, `exactOptionalPropertyTypes`, `noFallthroughCasesInSwitch`, `noUnusedLocals`, `noUnusedParameters`, `noEmit` (verify installed configuration). No `any` to silence errors, unsafe casts, blanket `@ts-ignore`, disabling lint or exhaustive-deps without documented scoped reason. Prefer `unknown` and narrowing; discriminated unions for outcomes. React Hooks rules; effects for external synchronization, not duplicate TanStack fetching or derived state. No gratuitous memoization; don't create generic repository/BasePage/global event bus. Keep responsibilities clear; no arbitrary line count. Import order external → `@/core` → feature public interface → relative feature internal. `@/` alias consistent in Vite/TS/test config. Enforce layer boundaries and no cyclic imports with lint or review; no automatic architecture framework.

| Item | Convention / example |
|---|---|
| Folder | kebab-case `product-details/` |
| Page | PascalCase `ProductsPage.tsx` |
| Section | PascalCase `ProductsSection.tsx` |
| Component | PascalCase `ProductCard.tsx`; shadcn primitives follow installed convention |
| Hook | camelCase `useProducts.ts` |
| Service/endpoints/keys | `catalog.api.ts`, `catalog.endpoints.ts`, `catalog.keys.ts` |
| Type/request/schema | `product.types.ts`, `catalog.requests.ts`, `checkout.schema.ts` |
| Function/constant | `formatMoney`, `DEFAULT_PAGE_SIZE` |
| Tests | `ProductCard.test.tsx`, `checkout-cod.spec.ts` |
| Wire JSON | snake_case exact S02 |

Both apps define scripts at foundation:

```bash
npm ci
npm run lint
npm run format:check
npm run typecheck
npm run test
npm run build
npm run test:e2e
```

ESLint incl Hooks rules, Prettier, tsc no emit, Vitest non-watch, Vite production build, Playwright. No script run here; npm default for new repository only. Version audit/CI/security configuration in S05. `.env.example` public configuration placeholders; actual secrets never frontend. Validate env on startup, no arbitrary API origins. Production error capture safe metadata only, dev tooling not exposed in prod.

### 20.1 Page/Section/Component reference

```tsx
// ProductsPage.tsx
export function ProductsPage() {
  return <ProductsSection />;
}

// ProductsSection.tsx (reference; imports omitted)
export function ProductsSection() {
  const { t } = useTranslation('catalog');
  const params = useProductListParams();
  const query = useProducts(params);
  if (!query.isEnabled) return <InitialState />;
  if (query.fetchStatus === 'paused' && !query.data) return <OfflineState />;
  if (query.isPending) return <LoadingState />;
  if (query.isError) return <ErrorState error={query.error}
    onRetry={() => void query.refetch()} />;
  const result = query.data.body;
  return <>
    <ProductFilters />
    {query.isFetching && <UpdatingIndicator />}
    {result.data.length === 0
      ? <EmptyState title={t('products.empty')} />
      : <ProductGrid products={result.data} />}
    <Pagination pagination={result.pagination} />
  </>;
}
```

This example expects parseList returns `TransportResult<PaginatedResponse<ProductListItem>>`, typed error state and filter/pagination callbacks in implementation. `isEnabled` is version-dependent, use explicit same readiness predicate if installed Query version lacks it. Auth/guard context verified before use; do not render protected stale cache. Keep filters on empty result; no endless spinner on paused requests. ProductGrid has no API calls.

```tsx
interface ProductCardProps {
  product: ProductListItem;
  detailsHref: string; // validated internal app route
}
export function ProductCard({ product, detailsHref }: ProductCardProps) {
  const { t, i18n } = useTranslation('catalog');
  const name = i18n.resolvedLanguage === 'en'
    ? product.name_en : product.name_ar;
  return <article>
    <h2><Link to={detailsHref}>{name}</Link></h2>
    <MoneyDisplay value={product.current_price} currency={product.currency} />
    <p>{product.in_stock ? t('stock.available') : t('stock.unavailable')}</p>
  </article>;
}
```

Use HTML anchor semantics via Router Link for public SEO, not navigation-only Button. Availability is indicative, not eligibility or guarantee; never imply purchasable merely from `in_stock`. Real components must represent eligibility and allowed actions as needed. L(Sku) excludes images, do not invent thumbnail. All code examples illustrative, not compiled.

## 21. Business scenario implementation patterns (D21)

### 21.1 Customer cart and checkout

Canonical S02 operations under `/api/v1`:

| ID | Operation | Behavior |
|---|---|---|
| F03-API-001 | GET /cart | Cart or null, read-only |
| F03-API-002 | POST /cart | I; create/get sole active cart explicitly |
| F03-API-003 | PUT /cart/items/{sku_id} | I,V; absolute quantity, not increment |
| F03-API-004 | DELETE /cart/items/{sku_id} | I,V; remove own draft line |
| F03-API-005 | GET /checkout/delivery-areas | Actual configured areas, empty allowed |
| F03-API-006 | GET /operating-hours | Public effective hours; 24/7 intake unaffected |
| F03-API-007 | POST /checkout/preview | G; read-only pricing, no reservation |
| F03-API-008 | POST /orders | I,G; PlaceOrder → OrderResult, 201/202; no If-Match required here |
| F04-API-002 | GET /orders/{id} | Own order, current ETag |
| F04-API-003 | GET /orders/{id}/payment | Own online Payment or null (COD null) |

```mermaid
flowchart TD
  A[Authenticated customer] --> B[Server cart]
  B --> C[Address and payment method]
  C --> D[POST checkout preview]
  D --> E{Complete lawful quote?}
  E -->|No| F[Show issues and resolve]
  E -->|Yes| G[Show server totals and place order once]
  G --> H[POST orders with I key]
  H -->|COD confirmed| I[Order confirmed; cancellation rules]
  H -->|Online accepted| J[Await verified payment]
  H -->|Price changed| D
  H -->|Timeout unknown| K[Recover original intent or verify status]
  J --> L[GET order and payment]
```

No guest order. Cart fetch null does not create; explicit cart create when adding first item. Cart mutation invalidates quote; use cart returned ETag, absolute quantity and no local price authority. Preview exact address/cart_version/payment method, `quote_token`, `quote_expires_at`, `can_place_order`, issues and all totals from server; no token when incomplete. Any input/cart/locale changes invalidate displayed quote and in-flight preview generation; discard stale preview response via input revision + epoch. Quote TTL initial 5min server; countdown advisory only. PlaceOrder includes cart_version, quote_token, address, payment_method, not monetary fields. Bind exact reviewed preview to submitted body; no new checkbox or second COD confirmation. New price requires fresh preview and assent; no reserve until order creation. Clear/refresh cart only on confirmed conversion, not on uncertain response. No saved address reuse or server persistence of draft beyond approved contract.

For COD 201 confirmed, payment unpaid until actual collection; no 24h expiry or second confirmation. Order accepted online may await verified payment; distinguish OrderResult.order axes and Payment.status (initiated/pending/succeeded/failed/unknown). 202 accepted is not paid. Redirect only approved PaymentAction, verify via GET on return; do not use callback query parameter as evidence, no PAN/CVV. Server 15-minute hold, actual verified definitive unpaid release or protected unknown exception, late/orphan suspense; client timer cannot release stock or mark failed. No new attempt/retry route assumed; definitive safe retry policy remains provider gate. If cart/quote/stocks changed, review server issues and allow new intent only after prior result resolved.

### 21.2 Order management and returns

Four independent axes exactly S02:

```ts
export type OrderState = 'created' | 'awaiting_payment' | 'confirmed' |
  'picking' | 'packed' | 'handed_to_carrier' | 'delivered' | 'cancelled' |
  'return_to_sender' | 'return_in_progress' | 'closed' | 'exception';
export type PaymentState = 'unpaid' | 'pending' | 'unknown' | 'paid' |
  'failed' | 'review_required';
export type DeliveryState = 'not_dispatched' | 'handed_over' | 'in_delivery' |
  'delivered' | 'rts_pending' | 'rts_received' | 'exception';
export type RefundState = 'none' | 'pending' | 'partial' | 'completed' | 'review_required';
```

Do not flatten to one state or infer paid from delivered/confirmed; cancellation not refund completion. Read `allowed_actions` and current ETag; unknown action ignored. Self-cancel F04-API-004 I,V, <=30min inclusive according to server and no handover; UI countdown advisory; after closed route to approved support, no force cancel. Reorder F04-API-005 I, explicit replacement consent/cart_version if existing, current price/eligibility, no saved address. Amend F04-API-006/007/008/009, prehandover, exact proposal hash and revision, assent not apply; show before/after authoritative values, keep historical snapshots, no silent substitution/split. Returns use own order line_key and quantity; server cap and eligibility; no auto return entitlement, refund separate; actual quarantine/QC and completion server facts. Wrong/defective return shipping company covers BR-041; method gated DEP-010/039, no invented fee. Support case intake/tracking separate from state/finance, CS-01 closure/authority open.

### 21.3 Admin flows (all grants and F conditions)

| Feature | Required handling |
|---|---|
| Customers/security | named principals, eligibility evidence, no arbitrary status/role edit, current MFA for owner/finance; no access elevation |
| Catalog | legal SKU publication and approved actor/price/document, DG-01/06; category active not auto publish, no fabricated images or claims |
| Orders | distinct state axes, exact amendment assent/approval, no destructive edits or auto shortage disposition DG-02 |
| Fulfillment | FEFO valid lot allocation from server, complete pick/validation, one full handover, no split, attempt2 only verified prior notice, no third, actual RTS quarantine; no automatic COD ban |
| Inventory | physical/released/quarantine/blocked/reserved/available as server projections; no direct balance patch; blocking lot and reservation exceptions, weekly count/recount, independent maker/checker including owner maker |
| Purchasing | human supplier comparison, exact approved PO/proof before commit, actual vs accepted quantities, partial receipt/quarantine/QC, excess dispute no implicit acceptance; procurement cost F |
| Finance | actual PSP/COD evidence, collection ≠ statement ≠ receipt ≠ allocation ≠ reconciliation; daily review/weekly owner approval, investigate differences/escalate per approved business days; no generic ledger CRUD; signed correction evidence; unknown null, not zero |
| Returns/refunds/claims | received qty vs QC separate, mismatch isolated, no fake lot; owner approval before execute, cumulative liability cap, unknown not retried blindly, supplier credit not customer refund |
| Pricing | approval before activation, no below cost without approved loss budget + specific approval, no client campaign formula, draft promotions only until DG-04 |
| Reports | finance grant/MFA, incomplete data and missing_inputs visible, no fabricated totals or cost/rounding formula DG-05 |
| Support | case actions only scoped grants, no private notes customer or auto refund, CS-01 |
| Operations | alert acknowledgment not automatic PO, operating hours don't block orders, notification proof C-14; no provider assumed |
| Security/evidence | named user, role/disable, audit and financial MFA, daily security review and suspicious escalation, no backup dashboard invention |

Sensitive approval pattern: fetch authorized exact current content/tag → display server facts and approval evidence → verify permission/MFA → explicit operation with its I/V/G flags → render actual server result → refresh target and dependencies. Independent checker and exact content enforced in Laravel. No generic PATCH of status, no client construction of actor/time/approval proof, no automatic posting after failed approval. A user-facing confirmation may be warranted for sensitive action without adding new policy step; do not make every edit require confirmation.

### 21.4 Files and external links

S02 §7 candidate limits 10 MiB file, 5 MiB image; allowlist PDF/JPEG/PNG per endpoint, server validates MIME/magic, re-encodes published images and scans private evidence fail closed S03-G13. UI precheck size/type only, not scanner; do not enable gated eligibility upload not specified. Upload multipart through typed service with I if flagged; preserve exact file bytes/metadata for same intent, no unsafe retry. Private files via authorized binary endpoint (e.g. F14-API-024), finance grant/MFA as applicable; validate content type/disposition and scope, safe filename, revoke object URL after download/unmount; no public signed permanent URLs, local persistent cache or exposing private evidence as images. No arbitrary external asset fetch with credentials. For exports use only actual approved endpoints and correct projection; if contract says paginated JSON not binary, do not invent CSV endpoint. Protect CSV formula injection if authorized local export ever reviewed; no implicit export feature. All external PSP/carrier/notification vendor details gated; webhooks backend only.

## 22. Prohibited practices

| Prohibited | Required replacement |
|---|---|
| Direct API calls in UI | Typed service + hook + central HTTP |
| Cross-app imports/shared auth state | Independent app boundary |
| Redux/Zustand or context for all server data | Query and local/form state |
| Token or PII persistence | Secure cookie; ephemeral scoped memory |
| Client price/stock/finance/eligibility authority | Server response + command guard |
| Blind write retry or new I key on unknown | Same intent recovery, authoritative verification |
| Rebuild ETag from version | Exact server tag, scoped resource |
| UI-only permission or Owner bypass | Laravel Policy/MFA; fail closed |
| Optimistic finance/stock/approval | Verified result and invalidation |
| Invent API fields/routes/roles or mock production success | S02/S03 contract + change control |
| Hardcoded translations/brand colors | i18next/tokens |
| `any`, unsafe casts, blanket ignore | strict TS and runtime parse |
| Generic base page/repository/internal framework | composition and feature ownership |
| Unbounded list or browser sorting all records | server pagination/allowlist |
| Duplicate primitive component | search, reuse, extend |
| All errors same toast or blank view | contextual states and recovery |
| Sensitive logs, raw HTML, external credentials in bundle | safe text, metadata-only log, config discipline |
| New provider/SSR/marketplace/Flutter changes without approval | scope/change control |

## 23. Testing and acceptance (D22)

All design-level requirements reviewed, all actual tests NOT RUN. Vitest unit (validation, URL params, exact money/date/id formatting, error code/Retry-After, query key/epoch); React Testing Library component (keyboard, label/error, empty/loading/pending, double submit, stale draft, RTL); MSW integration (exact API fixtures, response parsing, request headers, 401/403/MFA, cancellation and cache isolation); contract from S02 and S03 deltas (OpenAPI pending S02-V03); Playwright E2E (real test Laravel/MySQL for integrity/auth, provider sandbox once approved; mock tests separate). Test via user behavior, not implementation internals; no production data or bypass to pass. Browser matrix Chromium/Firefox/WebKit where supported by pinned test environment; representative mobile/tablet/desktop, AR/EN. Manual accessibility/SEO checks and automation, no certification claims. Do not enforce invented global coverage percentages; critical business negative paths required. S05 CI/quality gates tie tests to FR/BR/Operation ID/WEB-D and source TC/SC; preserve original 90 tests, 144 source requirements and SC-01–40. Appendix B gives web overlay, not replacement.

| Test family (new S04 engineering IDs) | Minimum acceptance / related decisions | Status |
|---|---|---|
| WT-01 | separate simultaneous customer/admin sessions, CSRF, login/logout, owner MFA, no bearer admin (D07/12) | NOT RUN |
| WT-02 | session revoked while UI open, stale response/error cannot revive or log out new principal, cross-tab/back cache (D06/08/12) | NOT RUN |
| WT-03 | 200/201/202, null cart/payment, empty list, top pagination, malformed envelope/HTML/unknown fields/enum, large IDs/exact decimal/UTC AR EN (D07) | NOT RUN |
| WT-04 | GET retry max2, 429 Retry-After seconds/date, 503, abort, no offline queued write (D08/09) | NOT RUN |
| WT-05 | double click, same key/body/tag, 409 conflicts, lost response after commit, different key domain uniqueness, reload unknown, invalid response after command (D09) | NOT RUN |
| WT-06 | opaque ETag, cross-resource/principal/locale reject, 412/428 explicit review, replay stale ETag not reused (D09) | NOT RUN |
| WT-07 | forms absent/null, mobile normalization, nested 422, stale draft no overwrite, quote input revision (D10) | NOT RUN |
| WT-08 | route guard before request, foreign 404, MFA/permission purge, return path open redirect blocked (D11/12) | NOT RUN |
| WT-09 | loading vs paused vs empty/error, background fetch, accepted vs success, ErrorBoundary (D13) | NOT RUN |
| WT-10 | filter allowlist, page reset, empty/out-of-range, stale query cancellation, sensitive search redaction (D14) | NOT RUN |
| WT-11 | AR/EN translation parity, RTL/LTR portals, exact date/money/pack text (D15/16) | NOT RUN |
| WT-12 | responsive reflow 320 and zoom, keyboard/focus/labels/contrast/motion (D17/18) | NOT RUN |
| WT-13 | public rendered HTML/canonical/hreflang/link/sitemap/soft404/private noindex, no personalized offers (D19) | NOT RUN |
| WT-14 | COD once/no 24h expiry, no guest order, price/stock conflict, last unit, 30min boundary, reorder consent (D21) | NOT RUN |
| WT-15 | online pending/unknown/late, redirect not paid, 15min server verified release, no duplicate charge (D21) | NOT RUN |
| WT-16 | admin maker/checker, PO/price approval, quarantine/pick/dispatch, no third attempt (D21) | NOT RUN |
| WT-17 | finance MFA incl procurement costs/export/evidence, settlement distinctions, refund unknown/cap, incomplete report null (D12/21) | NOT RUN |
| WT-18 | uploads invalid size/type/scanner, scoped download/foreign ID, object URL cleanup, no PII persisted (D07/12/21) | NOT RUN |
| WT-19 | support no implicit finance effect, returns/RTS mismatch, legal/gated commands fail closed (D21) | NOT RUN |
| WT-20 | lint/typecheck/build/lockfile, layer/import boundaries, no raw secrets or mocks in prod (D20/22) | NOT RUN |

Per operation retain `AT-<Operation ID>-01..06` from S02 (happy, validation, auth, state, retry/concurrency, boundary). For W/mobile-only operations Web N/A direct call, integration projection tests remain as needed. S02-V06 semantic traceability refinement before affected build; no claim 274 end-to-end tests executed.

## 24. WEB-01–22 review (exact Handoff IDs)

| ID | Check | Design evidence | Status | Runtime |
|---|---|---|---|---|
| WEB-01 | Feature-based Architecture | §3–4 | REVIEWED | NOT RUN |
| WEB-02 | TypeScript Strict Mode | §7,20 | REVIEWED | NOT RUN |
| WEB-03 | Thin Pages | §4,20.1 | REVIEWED | NOT RUN |
| WEB-04 | Reusable Components | §5 | REVIEWED | NOT RUN |
| WEB-05 | Central HTTP Client | §7; G03/G05 transport proof | REVIEWED design | NOT RUN |
| WEB-06 | Server State | §6,8 | REVIEWED | NOT RUN |
| WEB-07 | Local State | §6 | REVIEWED | NOT RUN |
| WEB-08 | Form Validation | §10 | REVIEWED | NOT RUN |
| WEB-09 | Authentication | §12, G03 DEP-018/022 | CONDITIONAL | NOT RUN |
| WEB-10 | Route Guards | §11–12, G01 | CONDITIONAL | NOT RUN |
| WEB-11 | UI States | §13 | REVIEWED | NOT RUN |
| WEB-12 | Error Boundary | §13 | REVIEWED | NOT RUN |
| WEB-13 | Pagination | §14 | REVIEWED | NOT RUN |
| WEB-14 | Cache Invalidation | §8,12 | REVIEWED | NOT RUN |
| WEB-15 | Design Tokens | §16 | REVIEWED structure | NOT RUN |
| WEB-16 | Localization | §15 | REVIEWED | NOT RUN |
| WEB-17 | Responsive Design | §17 | REVIEWED | NOT RUN |
| WEB-18 | Accessibility | §18 | REVIEWED target | NOT RUN |
| WEB-19 | SEO | §19 G02 | CONDITIONAL | NOT RUN |
| WEB-20 | Duplicate Submission | §9 G04/S03-G06 | CONDITIONAL | NOT RUN |
| WEB-21 | Code Quality | §20 | REVIEWED | NOT RUN |
| WEB-22 | Testing | §23 | REVIEWED PLAN | NOT RUN |

22/22 design checklist reviewed; 18 design-defined including test plan, 4 conditional design entries; all runtime evidence outstanding, no PASS claim. Approval of engineering rules does not close any gate.

## 25. React AI Agent rules, skills and workflows

### 25.1 Scope and discovery

```text
dental-shop/
├── AGENTS.md
├── .agents/
│   ├── rules/react/
│   ├── skills/react/
│   └── workflows/react/
├── customer-web/AGENTS.md
├── admin-web/AGENTS.md
├── backend/AGENTS.md
└── customer-mobile/          # existing rules untouched
```

Logical organization, not actual emitted files. Root AGENTS.md links approved docs, app AGENTS.md narrows scope and links these rules. `.agents` existing contents must be inspected before materialization. Do not overwrite Flutter rules, copy unrelated stream/auction workflows or assume all agent tools discover nested SKILL.md automatically. S05 verify tool-native discovery/paths, adapt by reference without duplicating rule authority. No file creation until authorized stage; this single Markdown is canonical content to materialize after final technical review. A task agent must read approved docs plus exact operation rows and relevant open gates first; never treat a skill as permission to broaden scope.

### 25.2 Mandatory rules (content to materialize)

| Rule file under `.agents/rules/react/` | Binding rule |
|---|---|
| 00_global_rules.md | Read latest authority, approved scope/decisions, S02/S03 and this file. No invented business decisions; fail closed gated effects; keep apps independent; no Flutter change. |
| 01_role_and_workflow.md | Discover actual code/tests first; plan minimum footprint with FR/BR/Operation IDs; implement within authority; verify actual result and review diff; document blockers, never claim test passed without run. |
| 02_architecture.md | Follow §3–4 feature tree and app→features→core; no cross-app imports/cycles; create folders only when needed; no mandatory repository/Clean Architecture wrapper. |
| 03_ui_architecture_patterns.md | Thin Page, Section orchestration, Components props/callbacks, Hooks data/state, services transport; no direct HTTP in UI; use simple composition. |
| 04_state_management.md | Query for server, RHF for form, local state/reducer, Context limited, URL non-sensitive only; no persistent private cache or default global store. |
| 05_networking_and_api.md | Exact operation IDs/routes, typed runtime schema, S02 envelope and headers, approved origins, GET safe retries, I/V/G/L exact, 202 pending, unknown outcome recovery. No invented endpoint/field. |
| 06_types_and_validation.md | TS strict and safe narrowing, string IDs/decimal strings, preserve null/absence, per-operation request allowlist, Zod and server 422 mapping, no UI business authority. |
| 07_auth_and_security.md | Distinct sessions and CSRF, no bearer admin/token storage, guard before data, current MFA, least privilege, purge on scope change and ignore stale callbacks, no PII/log leak. G01/03 open. |
| 08_core_components.md | Inspect and reuse shadcn/core variants before creating; feature UI stays owned; a11y semantic components; no generic everything component. |
| 09_theming_and_design_tokens.md | Foundation/semantic/component token names; no brand/style choices, hardcoded visual values or dark mode feature. |
| 10_localization_and_rtl.md | AR/EN parity, lang/dir/portal direction, translation keys, Accept-Language, Cairo date display, exact monetary values, no invented content. |
| 11_pagination_and_search.md | server L contract, exact params, reset page on change, debounce, abort, sensitive search local/redacted, no unbounded lists. |
| 12_ui_states_and_errors.md | distinct initial/loading/empty/error/pending/unknown/success/forbidden/conflict, safe retry, stable code, ErrorBoundary for render only. |
| 13_responsive_accessibility_seo.md | responsive both apps, WCAG 2.2 AA target, public SEO verified CSR with G02, private noindex + real auth; no Figma work. |
| 14_coding_standards.md | English code/naming, strict TS, lint/format, stable dependencies, scoped imports, no needless abstractions, no raw secrets. |
| 15_testing_standards.md | unit/component/contract/E2E as applicable; test negative paths, real backend for integrity, run lint/typecheck/build, report NOT RUN where unavailable. |
| 16_definition_of_done.md | §25.5 checklist mandatory; no implementation sign-off on design or unresolved gate. |

Root/app instructions reference these rules and precedence. Agent may choose routine file names/hook composition within approved boundaries, not change policy/API/stack or grant. If gate affects only one path, implement unaffected work; escalate exact conflict and evidence, not repeat resolved question.

### 25.3 Skills (logical SKILL.md content)

Every skill uses inputs: task, app scope, current repo files, FR/BR/operation/decision IDs, gates. Output: minimal diff plan, implementation or review results, actual tests, blockers/traceability. Stop conditions: unapproved policy, missing exact contract or security proof for affected operation; don't fake result. Path convention `.agents/skills/react/<skill>/SKILL.md` subject to S05 loader verification.

| Skill | Steps | Acceptance |
|---|---|---|
| react-feature | locate owner feature, read requirements/contract/gates, inspect reuse, plan Page/Section/Hook/service, implement allowed behavior, test | no scope creep, states/negative paths and traceability |
| react-page | map approved route/access, validate params, choose layout, compose existing sections, lazy boundary, add navigation/a11y tests | thin page, guards before queries, deep link works |
| react-component | search existing UI, extend variant or choose new coherent responsibility, typed props/events, semantic/a11y/RTL tests | no HTTP, no duplicate primitive, no hardcoded text/tokens |
| react-api-integration | identify exact operation row and I/V/G/L, request/response schema, parse envelope/headers, add typed service/hook, fixtures | no invented field/route, null/unknown/4xx/202, recovery as applicable |
| react-query | identify data owner/scope/params, stable keys, AbortSignal, retry/read policy, invalidation, stale response tests | no cross-principal cache, no write retry or unsafe optimistic |
| react-form | read request schema, normalize only declared fields, RHF/Zod, field errors/summary, intent and stale review | no client business authority, no duplicate submit, optional/null preserved |
| react-auth-security | identify principal/grant/MFA/session state, verify CSRF/origins, guard before fetch, purge/epoch and stale callbacks | negative permission/foreign ID/MFA/logout tests, fail closed G01/03 |
| react-list-pagination | exact L DTO and filter allowlist, safe URL/local state, debounce/reset, pagination controls and empty states | bounded server list, no private search in URL/log, no stale filter results |
| react-localization | add AR/EN keys, use translated states/errors, direction/portal and unit/date/money checks | parity both locales, no invented translation or precision loss |
| react-testing | map source SC/TC/FR/BR + operation to test, create non-sensitive fixtures, unit/component/integration/E2E appropriately, run and report | expected negative paths, no mock replacing backend evidence |
| react-review | review diff, scope/architecture/contracts/security/reuse/a11y, run quality commands, document findings/severity | actionable evidence, no false PASS, blockers scoped |

### 25.4 Workflows (logical `.agents/workflows/react/`)

| Workflow | Ordered actions / exit |
|---|---|
| implement-feature.md | Discover → requirements/gates → contract/ownership → minimal plan → implement → tests → review → traceability; stop affected gate |
| create-page.md | route/guard → existing layout/sections → state coverage → deep link/a11y tests → review |
| create-component.md | search → reuse/extend → props/variants → semantic/RTL → component tests |
| integrate-api.md | operation ID → schema → service → hook → exact I/V/G/L → fixtures/recovery → verify |
| create-form.md | request DTO → normalize/validate → RHF → 422 → intent/submit/recovery → tests |
| fix-bug.md | reproduce → identify cause/authority → smallest safe fix → regression test → review, no unrelated refactor |
| review-security.md | principal/cookie/CSRF → permissions/MFA → data exposure/cache → denial tests → scoped blockers |
| review-frontend.md | diff/authority → WEB checklist → lint/typecheck/tests/build → findings/status |
| review-accessibility.md | keyboard/focus/labels → contrast/motion → RTL/reflow → manual + automated evidence |

Global workflow: Discover actual code → Analyze requirements/impact → Plan minimal change → Implement within approved scope → Verify actual tests → Review diff/security/UX → Document evidence and unresolved gates. No automatic policy approval, no fake tests, don't generate files merely to satisfy tree.

### 25.5 Definition of Done (per feature/task)

- [ ] Approved Pilot requirement and FR/BR/Operation IDs identified.
- [ ] Existing code/components inspected; minimum coherent diff; no cross-app imports.
- [ ] Folder/layer boundaries, strict TS and naming respected.
- [ ] Exact request/response/headers and runtime validation; no invented routes/fields.
- [ ] Session/CSRF/permissions/MFA and scope isolation according to operation; denied cases tested.
- [ ] I/V and unknown outcome recovery, no blind retry or stale mutation; gates respected.
- [ ] Initial/loading/error/empty/pending/unknown/success/conflict states as applicable.
- [ ] AR/EN, RTL/LTR, responsive and accessibility evidence; no new visual identity decision.
- [ ] Appropriate unit/component/contract/E2E tests added and actual results recorded.
- [ ] Lint, format check, typecheck and build actually executed; failures or NOT RUN disclosed.
- [ ] Traceability/change record updated, no scope expansion, no unresolved gate marked complete.

Checklist is a future acceptance rule, not checked now. No new business decision without owner. S05 unifies global rules, native discovery, CI and final technical review.

## 26. Final reconciliation / engineering corrections within approval

| ID | Review finding | Corrected standard / boundary |
|---|---|---|
| S04-R01 | List/detail images ambiguity | L(Sku) excludes named child array images per S02 §4; separate schema, no invented thumbnail or N+1. Any thumbnail contract delta later if actual UI requires. |
| S04-R02 | Axios XSRF option alone insufficient | same-origin per app preferred; fixed path/origin, separate cookie/CSRF proof; G03 test. No actual domain choice. |
| S04-R03 | Query key might contain sensitive search or stale principal | opaque scope/epoch and sensitive filter ID; detach old cache; late success/error guarded, logout failure locked. |
| S04-R04 | Default paused mutation may resume on reconnect | disable automatic mutation retries and offline queued replay; explicit recovery and same intent only. |
| S04-R05 | Preview and mutation response ambiguity | input revision and epoch, no stale quote; invalid 2xx write unknown; 202 pending; original ETag on replay; G04/G06 evidence. |
| S04-R06 | Reload can't recover original in-memory payload | no unsafe persistent PII or guessed new intent; verified resource lookup, affected route gate if recovery ambiguous. |
| S04-R07 | Permission metadata not sufficient | role_codes not grants; approved mapping or additive projection candidate only after review; G01 retained. |
| S04-R08 | Financial permission may apply outside finance route | procurement cost/audit/evidence/approval/report requires F when applicable; owner MFA across protected admin. |
| S04-R09 | Generic loading/error example lacks paused state/filters | explicit disabled/paused/background; retain controls on empty, no stale protected display. |
| S04-R10 | Product action button not crawlable link; JS cannot set HTTP status | actual Link, SEO status/noindex/soft404 verification, no SSR decision; G02 retained. |
| S04-R11 | Format and localization precision | exact decimal string rendering, null unknown, date-only unaffected, direction on portals, no arbitrary enum mapping. |
| S04-R12 | Examples and operation counts require evidence | Appendix A exact operation registry from S02 matched S03; examples illustrative; original SC/TC and traceability preserved via references, no runtime/semantic completeness claim. |

No source contract or policy modified. Routine engineering choices within owner delegation (same-origin preference, networkMode, epoch scope, test widths, recovery constraints, opaque sensitive filter keys, reference file structure) implement approved WEB-D. Exact package pins, actual deployment topology, capability contract, provider mechanisms and proof not decided. OpenAPI/fixtures/build are pending.

## 27. S04 gates and S05 handoff

| ID | Classification | Required evidence / affected work |
|---|---|---|
| S04-G01 | BUILD-BLOCKING affected | Effective admin permission metadata: approved role mapping or reviewed backward-compatible session projection, least privilege and tests; no new rights. DEP-014/018, DG-01/07, CS-01 as relevant. |
| S04-G02 | LAUNCH-BLOCKING affected SEO | public CSR rendered HTML/links/metadata/canonical/hreflang/sitemap/status and indexability evidence; limited prerender if required, no new stack approval. |
| S04-G03 | BUILD-BLOCKING auth | real browser simultaneous app sessions, independent cookie/CSRF, logout, stale callbacks, CORS/headers, current MFA; S03-G03 and DEP-018/022. |
| S04-G04 | BUILD-BLOCKING affected commands | route-specific replay and reload recovery, lost response, no duplicate effect, S03-G05/G06 + S02-V02/03; don't enable ambiguous command. |
| S04-G05 | BUILD-BLOCKING affected contracts | OpenAPI validated exact S02/S03 and React+actual Flutter parser fixtures; S02-V02/03; no Flutter architecture change. |
| S04-G06 | DOCUMENTATION-FIX / S05 discovery | original `.agents.rar` absent; verify actual archive/rules and native agent discovery; Flutter architecture HOLD. |
| S04-G07 | BUILD foundation | exact package/runtime lock compatibility, security, scripts and real test environment. |

Inherited gate source remains S02 §12 and S03 §16; classifications unchanged. DG-01 publication, DG-02 shortage/nonresponse, DG-03 coverage/fees/address, DG-04 bundles/campaigns, DG-05 reporting/cost formula, DG-06 eligibility, DG-07 invoice/privacy/finance/security, CS-01 service closure/authority, C-14 verified notice, GAP-17 Q21 recovery/BIA remain open per source. DEP-001–040 preserve exact source classification; Appendix C reproduces S02 gate/dependency register for handoff. No new policy question blocks general React architecture; affected work only gated. S05 must reconcile FR→BR→DB→API→BE→Web→Test; verify actual source semantic mapping, runtime tests NOT RUN, deployment/CI/DR/legal/provider/operational evidence pending. No claim of build/launch readiness.

## 28. Official technical references (supporting, not business authority)

- TanStack Query cancellation: https://tanstack.com/query/latest/docs/framework/react/guides/query-cancellation
- TanStack Query retry: https://tanstack.com/query/latest/docs/framework/react/guides/query-retries
- TanStack Query placeholder data: https://tanstack.com/query/latest/docs/framework/react/guides/placeholder-query-data
- TanStack Query useQuery: https://tanstack.com/query/latest/docs/framework/react/reference/functions/useQuery
- WCAG 2.2: https://www.w3.org/TR/WCAG22/ ; target size https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum ; reflow https://www.w3.org/WAI/WCAG22/Understanding/reflow
- Google JavaScript search diagnostics: https://developers.google.com/search/docs/crawling-indexing/javascript/fix-search-javascript ; SEO basics https://developers.google.com/search/docs/crawling-indexing/javascript/javascript-seo-basics ; crawl errors https://developers.google.com/search/docs/crawling-indexing/troubleshoot-crawling-errors

References checked for the relevant patterns, not proof of installed version compatibility or compliance. Actual pinned library docs and browser tests at foundation.

## Appendix A — Canonical operation ownership index

Generated from S02 §5; exact ID, method/path and principal/control strings compared to S03 Appendix A: 274/274 match. Ownership below is routing of engineering responsibility, not permission grant, UI inventory or new API. Customer Web entries are shared customer contracts where applicable; Flutter unchanged. G indicates gated effect, not build authorization; A can also require F for financial scope as row guard specifies. Source request/response/guard/FR/BR/PERM are in S02 exact row; use them, not this index alone. No direct call to mobile-only or W operations.

| Audience | Count |
|---|---:|
| Customer Web | 38 |
| Mobile only | 3 |
| Admin Web | 231 |
| Backend only | 2 |
| Total | 274 |

| Operation ID | HTTP path under /api/v1 | Principal / controls | Audience | Web owner |
|---|---|---|---|---|
| F01-API-001 | `POST /auth/register` | P; G | Customer Web | auth / core/auth |
| F01-API-002 | `POST /auth/session` | P; G | Customer Web | auth / core/auth |
| F01-API-003 | `POST /auth/mobile-token` | P; G | Mobile only | N/A React |
| F01-API-004 | `DELETE /auth/session` | C; - | Customer Web | auth / core/auth |
| F01-API-005 | `GET /me` | C; - | Customer Web | account |
| F01-API-006 | `PATCH /me` | C; V | Customer Web | account |
| F01-API-007 | `POST /auth/recovery-requests` | P; G | Customer Web | auth / core/auth |
| F01-API-008 | `POST /auth/recovery-completions` | P; G | Customer Web | auth / core/auth |
| F01-API-009 | `POST /me/mobile-change-requests` | C; G | Customer Web | account |
| F01-API-010 | `POST /me/mobile-change-completions` | C; I,G | Customer Web | account |
| F01-API-011 | `GET /admin/customers` | A; L | Admin Web | customers |
| F01-API-012 | `GET /admin/customers/{id}` | A; - | Admin Web | customers |
| F01-API-013 | `GET /admin/customers/{customer_id}/eligibilities` | A; L | Admin Web | customers |
| F01-API-014 | `GET /admin/customers/{customer_id}/eligibilities/{id}` | A; - | Admin Web | customers |
| F01-API-015 | `POST /admin/customers/{customer_id}/eligibilities` | A; I | Admin Web | customers |
| F01-API-016 | `POST /admin/customers/{customer_id}/eligibilities/{id}/decide` | A; I,V,G | Admin Web | customers |
| F02-API-001 | `GET /catalog/categories` | P; L | Customer Web | catalog |
| F02-API-002 | `GET /catalog/skus` | P; L | Customer Web | catalog |
| F02-API-003 | `GET /catalog/skus/{id}` | P; - | Customer Web | catalog |
| F02-API-004 | `POST /restock-interests` | C; I,G | Customer Web | catalog |
| F02-API-005 | `POST /restock-interests/{id}/withdraw` | C; I | Customer Web | catalog |
| F02-API-006 | `GET /admin/restock-interests` | A; L | Admin Web | catalog |
| F02-API-007 | `GET /admin/categories` | A; L | Admin Web | catalog |
| F02-API-008 | `GET /admin/categories/{id}` | A; - | Admin Web | catalog |
| F02-API-009 | `POST /admin/categories` | A; I | Admin Web | catalog |
| F02-API-010 | `PATCH /admin/categories/{id}` | A; V | Admin Web | catalog |
| F02-API-011 | `GET /admin/skus` | A; L | Admin Web | catalog |
| F02-API-012 | `GET /admin/skus/{id}` | A; - | Admin Web | catalog |
| F02-API-013 | `POST /admin/skus` | A; I | Admin Web | catalog |
| F02-API-014 | `PATCH /admin/skus/{id}` | A; V | Admin Web | catalog |
| F02-API-015 | `POST /admin/skus/{id}/submit-review` | A; I,V | Admin Web | catalog |
| F02-API-016 | `POST /admin/skus/{id}/publish` | A; I,V,G | Admin Web | catalog |
| F02-API-017 | `POST /admin/skus/{id}/unpublish` | A; I,V | Admin Web | catalog |
| F02-API-018 | `POST /admin/skus/{id}/documents` | A; I,V | Admin Web | catalog |
| F02-API-019 | `POST /admin/skus/{id}/documents/{document_id}/review` | A; I,V,G | Admin Web | catalog |
| F02-API-020 | `POST /admin/skus/{id}/media` | A; I,V | Admin Web | catalog |
| F02-API-021 | `DELETE /admin/skus/{id}/media/{media_id}` | A; I,V | Admin Web | catalog |
| F02-API-022 | `GET /admin/skus/{sku_id}/eligibility-rules` | A; L | Admin Web | catalog |
| F02-API-023 | `POST /admin/skus/{sku_id}/eligibility-rules` | A; I,V | Admin Web | catalog |
| F02-API-024 | `POST /admin/skus/{sku_id}/eligibility-rules/{id}/activate` | A; I,V,G | Admin Web | catalog |
| F02-API-025 | `POST /admin/skus/{sku_id}/eligibility-rules/{id}/retire` | A; I,V,G | Admin Web | catalog |
| F03-API-001 | `GET /cart` | C; - | Customer Web | cart |
| F03-API-002 | `POST /cart` | C; I | Customer Web | cart |
| F03-API-003 | `PUT /cart/items/{sku_id}` | C; I,V | Customer Web | cart |
| F03-API-004 | `DELETE /cart/items/{sku_id}` | C; I,V | Customer Web | cart |
| F03-API-005 | `GET /checkout/delivery-areas` | C; - | Customer Web | checkout |
| F03-API-006 | `GET /operating-hours` | P; - | Customer Web | catalog / shared hours display |
| F03-API-007 | `POST /checkout/preview` | C; G | Customer Web | checkout |
| F03-API-008 | `POST /orders` | C; I,G | Customer Web | checkout |
| F04-API-001 | `GET /orders` | C; L | Customer Web | orders |
| F04-API-002 | `GET /orders/{id}` | C; - | Customer Web | orders |
| F04-API-003 | `GET /orders/{id}/payment` | C; - | Customer Web | payments |
| F04-API-004 | `POST /orders/{id}/cancel` | C; I,V | Customer Web | orders |
| F04-API-005 | `POST /orders/{id}/reorder-cart` | C; I | Customer Web | orders |
| F04-API-006 | `POST /orders/{id}/amendment-requests` | C; I,V | Customer Web | orders |
| F04-API-007 | `GET /orders/{id}/amendment-requests` | C; L | Customer Web | orders |
| F04-API-008 | `GET /orders/{order_id}/amendment-requests/{id}` | C; - | Customer Web | orders |
| F04-API-009 | `POST /orders/{order_id}/amendment-requests/{id}/assent` | C; I,V | Customer Web | orders |
| F04-API-010 | `GET /admin/orders` | A; L | Admin Web | orders |
| F04-API-011 | `GET /admin/orders/{id}` | A; - | Admin Web | orders |
| F04-API-012 | `POST /admin/orders/{id}/cancel` | A; I,V,G | Admin Web | orders |
| F04-API-013 | `GET /admin/amendments` | A; L | Admin Web | orders |
| F04-API-014 | `GET /admin/amendments/{id}` | A; - | Admin Web | orders |
| F04-API-015 | `POST /admin/orders/{id}/amendment-requests` | A; I,V | Admin Web | orders |
| F04-API-016 | `POST /admin/amendments/{id}/assess` | A; I,V | Admin Web | orders |
| F04-API-017 | `POST /admin/amendments/{id}/approve` | F; I,V,G | Admin Web | orders |
| F04-API-018 | `POST /admin/amendments/{id}/reject` | A; I,V | Admin Web | orders |
| F04-API-019 | `POST /admin/amendments/{id}/apply` | A; I,V,G | Admin Web | orders |
| F05-API-001 | `GET /admin/picks` | A; L | Admin Web | fulfillment |
| F05-API-002 | `GET /admin/picks/{id}` | A; - | Admin Web | fulfillment |
| F05-API-003 | `POST /admin/picks` | A; I,V | Admin Web | fulfillment |
| F05-API-004 | `POST /admin/picks/{id}/exceptions` | A; I,V | Admin Web | fulfillment |
| F05-API-005 | `POST /admin/picks/{id}/reversals` | A; I,V | Admin Web | fulfillment |
| F05-API-006 | `POST /admin/picks/{id}/allocations` | A; I,V | Admin Web | fulfillment |
| F05-API-007 | `POST /admin/picks/{id}/pack` | A; I,V | Admin Web | fulfillment |
| F05-API-008 | `POST /admin/picks/{id}/validate` | A; I,V | Admin Web | fulfillment |
| F05-API-009 | `POST /admin/orders/{id}/dispatch` | A; I,V,G | Admin Web | fulfillment |
| F05-API-010 | `GET /admin/shipments` | A; L | Admin Web | fulfillment |
| F05-API-011 | `GET /admin/shipments/{id}` | A; - | Admin Web | fulfillment |
| F05-API-012 | `POST /admin/shipments/{id}/notice-evidence` | A; I,V,G | Admin Web | fulfillment |
| F05-API-013 | `POST /admin/shipments/{id}/attempts` | A; I,V,G | Admin Web | fulfillment |
| F05-API-014 | `POST /admin/shipments/{id}/return-receipt` | A; I,V,G | Admin Web | fulfillment |
| F05-API-015 | `GET /admin/cod-reviews` | A; L | Admin Web | fulfillment |
| F05-API-016 | `GET /admin/cod-reviews/{id}` | A; - | Admin Web | fulfillment |
| F05-API-017 | `POST /admin/cod-reviews` | A; I | Admin Web | fulfillment |
| F05-API-018 | `POST /admin/cod-reviews/{id}/approve` | A; I,V,G | Admin Web | fulfillment |
| F05-API-019 | `POST /admin/cod-reviews/{id}/reverse` | A; I,V,G | Admin Web | fulfillment |
| F06-API-001 | `GET /admin/inventory/lots` | A; L | Admin Web | inventory |
| F06-API-002 | `GET /admin/inventory/lots/{id}` | A; - | Admin Web | inventory |
| F06-API-003 | `GET /admin/stock-movements` | A; L | Admin Web | inventory |
| F06-API-004 | `GET /admin/receipts` | A; L | Admin Web | inventory |
| F06-API-005 | `GET /admin/receipts/{id}` | A; - | Admin Web | inventory |
| F06-API-006 | `POST /admin/receipts` | A; I,V,G | Admin Web | inventory |
| F06-API-007 | `POST /admin/receipts/{id}/qc` | A; I,V,G | Admin Web | inventory |
| F06-API-008 | `POST /admin/inventory/lots/{id}/block` | A; I,V | Admin Web | inventory |
| F06-API-009 | `POST /admin/inventory/lots/{id}/unblock` | A; I,V,G | Admin Web | inventory |
| F06-API-010 | `GET /admin/stock-counts` | A; L | Admin Web | inventory |
| F06-API-011 | `GET /admin/stock-counts/{id}` | A; - | Admin Web | inventory |
| F06-API-012 | `POST /admin/stock-counts` | A; I | Admin Web | inventory |
| F06-API-013 | `POST /admin/stock-counts/{id}/recount` | A; I,V | Admin Web | inventory |
| F06-API-014 | `POST /admin/stock-counts/{id}/submit` | A; I,V | Admin Web | inventory |
| F06-API-015 | `POST /admin/stock-counts/{id}/close` | A; I,V | Admin Web | inventory |
| F06-API-016 | `GET /admin/stock-adjustments` | A; L | Admin Web | inventory |
| F06-API-017 | `GET /admin/stock-adjustments/{id}` | A; - | Admin Web | inventory |
| F06-API-018 | `POST /admin/stock-adjustments` | A; I,V | Admin Web | inventory |
| F06-API-019 | `POST /admin/stock-adjustments/{id}/approve` | A; I,V | Admin Web | inventory |
| F06-API-020 | `POST /admin/stock-adjustments/{id}/reject` | A; I,V | Admin Web | inventory |
| F07-API-001 | `GET /admin/distributors` | A; L | Admin Web | purchasing |
| F07-API-002 | `GET /admin/distributors/{id}` | A; - | Admin Web | purchasing |
| F07-API-003 | `POST /admin/distributors` | A; I | Admin Web | purchasing |
| F07-API-004 | `PATCH /admin/distributors/{id}` | A; V | Admin Web | purchasing |
| F07-API-005 | `POST /admin/distributors/{id}/review` | A; I,V,G | Admin Web | purchasing |
| F07-API-006 | `GET /admin/distributor-quotes` | F; L | Admin Web | purchasing |
| F07-API-007 | `GET /admin/distributor-quotes/{id}` | F; - | Admin Web | purchasing |
| F07-API-008 | `POST /admin/distributor-quotes` | F; I | Admin Web | purchasing |
| F07-API-009 | `GET /admin/distributor-quotes/compare` | F; L | Admin Web | purchasing |
| F07-API-010 | `GET /admin/purchase-orders` | F; L | Admin Web | purchasing |
| F07-API-011 | `GET /admin/purchase-orders/{id}` | F; - | Admin Web | purchasing |
| F07-API-012 | `POST /admin/purchase-orders` | F; I | Admin Web | purchasing |
| F07-API-013 | `PATCH /admin/purchase-orders/{id}` | F; V | Admin Web | purchasing |
| F07-API-014 | `POST /admin/purchase-orders/{id}/submit` | F; I,V | Admin Web | purchasing |
| F07-API-015 | `POST /admin/purchase-orders/{id}/approve` | F; I,V,G | Admin Web | purchasing |
| F07-API-016 | `POST /admin/purchase-orders/{id}/reject` | F; I,V | Admin Web | purchasing |
| F07-API-017 | `POST /admin/purchase-orders/{id}/commit` | F; I,V | Admin Web | purchasing |
| F07-API-018 | `GET /admin/landed-costs` | F; L | Admin Web | purchasing |
| F07-API-019 | `POST /admin/landed-costs` | F; I,G | Admin Web | purchasing |
| F08-API-001 | `GET /admin/payments` | F; L | Admin Web | finance |
| F08-API-002 | `GET /admin/payments/{id}` | F; - | Admin Web | finance |
| F08-API-003 | `POST /admin/payments/{id}/verify` | F; I,V,G | Admin Web | finance |
| F08-API-004 | `GET /admin/cod-collections` | F; L | Admin Web | finance |
| F08-API-005 | `GET /admin/cod-collections/{id}` | F; - | Admin Web | finance |
| F08-API-006 | `POST /admin/cod-collections` | F; I,G | Admin Web | finance |
| F08-API-007 | `GET /admin/settlements` | F; L | Admin Web | finance |
| F08-API-008 | `GET /admin/settlements/{id}` | F; - | Admin Web | finance |
| F08-API-009 | `POST /admin/settlements` | F; I,G | Admin Web | finance |
| F08-API-010 | `GET /admin/company-receipts` | F; L | Admin Web | finance |
| F08-API-011 | `GET /admin/company-receipts/{id}` | F; - | Admin Web | finance |
| F08-API-012 | `POST /admin/company-receipts` | F; I | Admin Web | finance |
| F08-API-013 | `GET /admin/company-receipts/{id}/allocations` | F; L | Admin Web | finance |
| F08-API-014 | `POST /admin/company-receipts/{id}/allocations` | F; I | Admin Web | finance |
| F08-API-015 | `POST /admin/settlements/{id}/verify` | F; I,V | Admin Web | finance |
| F08-API-016 | `GET /admin/unapplied-receipts` | F; L | Admin Web | finance |
| F08-API-017 | `GET /admin/unapplied-receipts/{id}` | F; - | Admin Web | finance |
| F08-API-018 | `POST /admin/unapplied-receipts/{id}/investigate` | F; I,V | Admin Web | finance |
| F08-API-019 | `POST /admin/unapplied-receipts/{id}/resolve` | F; I,V,G | Admin Web | finance |
| F08-API-020 | `GET /admin/reconciliations` | F; L | Admin Web | finance |
| F08-API-021 | `GET /admin/reconciliations/{id}` | F; - | Admin Web | finance |
| F08-API-022 | `POST /admin/reconciliations` | F; I | Admin Web | finance |
| F08-API-023 | `POST /admin/reconciliations/{id}/submit` | F; I,V | Admin Web | finance |
| F08-API-024 | `POST /admin/reconciliations/{id}/approve` | F; I,V | Admin Web | finance |
| F08-API-025 | `POST /admin/reconciliations/{id}/reopen` | F; I,V,G | Admin Web | finance |
| F08-API-026 | `GET /admin/finance-variances` | F; L | Admin Web | finance |
| F08-API-027 | `GET /admin/finance-variances/{id}` | F; - | Admin Web | finance |
| F08-API-028 | `POST /admin/finance-variances/{id}/investigate` | F; I,V | Admin Web | finance |
| F08-API-029 | `POST /admin/finance-variances/{id}/resolve` | F; I,V | Admin Web | finance |
| F08-API-030 | `POST /admin/finance-variances/{id}/write-off` | F; I,V | Admin Web | finance |
| F08-API-031 | `GET /admin/finance-entries` | F; L | Admin Web | finance |
| F08-API-032 | `GET /admin/finance-entries/{id}` | F; - | Admin Web | finance |
| F08-API-033 | `GET /admin/finance-adjustments` | F; L | Admin Web | finance |
| F08-API-034 | `GET /admin/finance-adjustments/{id}` | F; - | Admin Web | finance |
| F08-API-035 | `POST /admin/finance-adjustments` | F; I | Admin Web | finance |
| F08-API-036 | `POST /admin/finance-adjustments/{id}/submit` | F; I,V | Admin Web | finance |
| F08-API-037 | `POST /admin/finance-adjustments/{id}/approve` | F; I,V,G | Admin Web | finance |
| F08-API-038 | `POST /admin/finance-adjustments/{id}/reject` | F; I,V | Admin Web | finance |
| F08-API-039 | `GET /admin/chargebacks` | F; L | Admin Web | finance |
| F08-API-040 | `GET /admin/chargebacks/{id}` | F; - | Admin Web | finance |
| F08-API-041 | `POST /admin/chargebacks` | F; I,G | Admin Web | finance |
| F08-API-042 | `POST /admin/chargebacks/{id}/events` | F; I,V,G | Admin Web | finance |
| F08-API-043 | `POST /webhooks/payments/{provider}` | W; G | Backend only | verified provider adapter |
| F08-API-044 | `POST /webhooks/carriers/{provider}` | W; G | Backend only | verified provider adapter |
| F09-API-001 | `GET /returns` | C; L | Customer Web | returns |
| F09-API-002 | `GET /returns/{id}` | C; - | Customer Web | returns |
| F09-API-003 | `POST /returns` | C; I | Customer Web | returns |
| F09-API-004 | `GET /admin/returns` | A; L | Admin Web | returns |
| F09-API-005 | `GET /admin/returns/{id}` | A; - | Admin Web | returns |
| F09-API-006 | `POST /admin/returns/{id}/review` | A; I,V,G | Admin Web | returns |
| F09-API-007 | `POST /admin/returns/{id}/receive` | A; I,V | Admin Web | returns |
| F09-API-008 | `POST /admin/returns/{id}/qc` | A; I,V,G | Admin Web | returns |
| F09-API-009 | `POST /admin/returns/{id}/close` | A; I,V,G | Admin Web | returns |
| F09-API-010 | `GET /admin/return-policies` | A; L | Admin Web | returns |
| F09-API-011 | `GET /admin/return-policies/{id}` | A; - | Admin Web | returns |
| F09-API-012 | `POST /admin/return-policies` | A; I | Admin Web | returns |
| F09-API-013 | `POST /admin/return-policies/{id}/activate` | A; I,V,G | Admin Web | returns |
| F09-API-014 | `POST /admin/return-policies/{id}/retire` | A; I,V,G | Admin Web | returns |
| F09-API-015 | `GET /admin/refunds` | F; L | Admin Web | finance |
| F09-API-016 | `GET /admin/refunds/{id}` | F; - | Admin Web | finance |
| F09-API-017 | `POST /admin/refunds` | F; I | Admin Web | finance |
| F09-API-018 | `POST /admin/refunds/{id}/approve` | F; I,V,G | Admin Web | finance |
| F09-API-019 | `POST /admin/refunds/{id}/reject` | F; I,V | Admin Web | finance |
| F09-API-020 | `POST /admin/refunds/{id}/execute` | F; I,V,G | Admin Web | finance |
| F09-API-021 | `POST /admin/refunds/{id}/verify` | F; I,V,G | Admin Web | finance |
| F09-API-022 | `GET /admin/distributor-claims` | F; L | Admin Web | returns |
| F09-API-023 | `GET /admin/distributor-claims/{id}` | F; - | Admin Web | returns |
| F09-API-024 | `POST /admin/distributor-claims` | F; I | Admin Web | returns |
| F09-API-025 | `POST /admin/distributor-claims/{id}/events` | F; I,V,G | Admin Web | returns |
| F09-API-026 | `GET /admin/credit-notes` | F; L | Admin Web | returns |
| F09-API-027 | `GET /admin/credit-notes/{id}` | F; - | Admin Web | returns |
| F09-API-028 | `POST /admin/credit-notes` | F; I | Admin Web | returns |
| F09-API-029 | `POST /admin/credit-notes/{id}/verify` | F; I,V,G | Admin Web | returns |
| F10-API-001 | `GET /admin/prices` | F; L | Admin Web | pricing |
| F10-API-002 | `GET /admin/prices/{id}` | F; - | Admin Web | pricing |
| F10-API-003 | `POST /admin/prices` | F; I | Admin Web | pricing |
| F10-API-004 | `POST /admin/prices/{id}/submit` | F; I,V,G | Admin Web | pricing |
| F10-API-005 | `POST /admin/prices/{id}/approve` | F; I,V,G | Admin Web | pricing |
| F10-API-006 | `POST /admin/prices/{id}/reject` | F; I,V | Admin Web | pricing |
| F10-API-007 | `POST /admin/prices/{id}/activate` | F; I,V,G | Admin Web | pricing |
| F10-API-008 | `GET /admin/bundles` | F; L | Admin Web | pricing |
| F10-API-009 | `GET /admin/bundles/{id}` | F; - | Admin Web | pricing |
| F10-API-010 | `POST /admin/bundles` | F; I | Admin Web | pricing |
| F10-API-011 | `PATCH /admin/bundles/{id}` | F; V | Admin Web | pricing |
| F10-API-012 | `POST /admin/bundles/{id}/submit` | F; I,V,G | Admin Web | pricing |
| F10-API-013 | `POST /admin/bundles/{id}/approve` | F; I,V,G | Admin Web | pricing |
| F10-API-014 | `POST /admin/bundles/{id}/activate` | F; I,V,G | Admin Web | pricing |
| F10-API-015 | `POST /admin/bundles/{id}/retire` | F; I,V,G | Admin Web | pricing |
| F10-API-016 | `GET /admin/campaigns` | F; L | Admin Web | pricing |
| F10-API-017 | `GET /admin/campaigns/{id}` | F; - | Admin Web | pricing |
| F10-API-018 | `POST /admin/campaigns` | F; I | Admin Web | pricing |
| F10-API-019 | `PATCH /admin/campaigns/{id}` | F; V | Admin Web | pricing |
| F10-API-020 | `POST /admin/campaigns/{id}/submit` | F; I,V,G | Admin Web | pricing |
| F10-API-021 | `POST /admin/campaigns/{id}/approve` | F; I,V,G | Admin Web | pricing |
| F10-API-022 | `POST /admin/campaigns/{id}/activate` | F; I,V,G | Admin Web | pricing |
| F10-API-023 | `POST /admin/campaigns/{id}/retire` | F; I,V,G | Admin Web | pricing |
| F11-API-001 | `GET /admin/reports/pilot` | F; G | Admin Web | reports |
| F11-API-002 | `GET /admin/reports/contribution` | F; G | Admin Web | reports |
| F11-API-003 | `GET /admin/reports/delivery` | F; L,G | Admin Web | reports |
| F11-API-004 | `GET /admin/reports/margins` | F; L,G | Admin Web | reports |
| F11-API-005 | `GET /admin/shipment-costs` | F; L | Admin Web | reports |
| F11-API-006 | `POST /admin/shipment-costs` | F; I | Admin Web | reports |
| F11-API-007 | `GET /admin/operating-expenses` | F; L | Admin Web | reports |
| F11-API-008 | `POST /admin/operating-expenses` | F; I,G | Admin Web | reports |
| F12-API-001 | `GET /support-cases` | C; L | Customer Web | support |
| F12-API-002 | `GET /support-cases/{id}` | C; - | Customer Web | support |
| F12-API-003 | `POST /support-cases` | C; I | Customer Web | support |
| F12-API-004 | `GET /support-cases/{id}/events` | C; L | Customer Web | support |
| F12-API-005 | `GET /admin/support-cases` | A; L | Admin Web | support |
| F12-API-006 | `GET /admin/support-cases/{id}` | A; - | Admin Web | support |
| F12-API-007 | `POST /admin/support-cases` | A; I | Admin Web | support |
| F12-API-008 | `GET /admin/support-cases/{id}/events` | A; L | Admin Web | support |
| F12-API-009 | `POST /admin/support-cases/{id}/events` | A; I,V,G | Admin Web | support |
| F13-API-001 | `POST /mobile/push-subscriptions` | C; I,G | Mobile only | N/A React |
| F13-API-002 | `DELETE /mobile/push-subscriptions/{id}` | C; I | Mobile only | N/A React |
| F13-API-003 | `GET /admin/notifications` | A; L | Admin Web | operations |
| F13-API-004 | `GET /admin/alerts` | A; L | Admin Web | operations |
| F13-API-005 | `GET /admin/alerts/{id}` | A; - | Admin Web | operations |
| F13-API-006 | `POST /admin/alerts/{id}/acknowledge` | A; I,V | Admin Web | operations |
| F13-API-007 | `POST /admin/alerts/{id}/close` | A; I,V,G | Admin Web | operations |
| F13-API-008 | `GET /admin/operating-hours` | A; L | Admin Web | operations |
| F13-API-009 | `GET /admin/operating-hours/{id}` | A; - | Admin Web | operations |
| F13-API-010 | `POST /admin/operating-hours` | A; I | Admin Web | operations |
| F13-API-011 | `PATCH /admin/operating-hours/{id}` | A; V | Admin Web | operations |
| F14-API-001 | `POST /admin/auth/login` | P; G | Admin Web | auth / core/auth |
| F14-API-002 | `POST /admin/auth/logout` | A; - | Admin Web | auth / core/auth |
| F14-API-003 | `GET /admin/me` | A; - | Admin Web | auth / core/auth |
| F14-API-004 | `POST /admin/auth/mfa/challenges` | A; G | Admin Web | auth / core/auth |
| F14-API-005 | `POST /admin/auth/mfa/challenges/{id}/verify` | A; G | Admin Web | auth / core/auth |
| F14-API-006 | `POST /admin/auth/mfa/enrollment` | A; G | Admin Web | auth / core/auth |
| F14-API-007 | `GET /admin/users` | A; L | Admin Web | security |
| F14-API-008 | `GET /admin/users/{id}` | A; - | Admin Web | security |
| F14-API-009 | `POST /admin/users` | A; I,G | Admin Web | security |
| F14-API-010 | `PATCH /admin/users/{id}` | A; V | Admin Web | security |
| F14-API-011 | `POST /admin/users/{id}/disable` | A; I,V | Admin Web | security |
| F14-API-012 | `GET /admin/roles` | A; L | Admin Web | security |
| F14-API-013 | `PUT /admin/users/{id}/roles` | A; I,V,G | Admin Web | security |
| F14-API-014 | `GET /admin/audit-events` | A; L | Admin Web | security |
| F14-API-015 | `GET /admin/audit-events/{id}` | A; - | Admin Web | security |
| F14-API-016 | `GET /admin/approvals` | A; L | Admin Web | security |
| F14-API-017 | `GET /admin/approvals/{id}` | A; - | Admin Web | security |
| F14-API-018 | `GET /admin/security-reviews` | A; L | Admin Web | security |
| F14-API-019 | `GET /admin/security-reviews/{id}` | A; - | Admin Web | security |
| F14-API-020 | `POST /admin/security-reviews` | A; I | Admin Web | security |
| F14-API-021 | `POST /admin/security-reviews/{id}/complete` | A; I,V | Admin Web | security |
| F14-API-022 | `POST /admin/documents` | A; I | Admin Web | security |
| F14-API-023 | `GET /admin/documents/{id}` | A; - | Admin Web | security |
| F14-API-024 | `GET /admin/documents/{id}/download` | A; - | Admin Web | security |

## Appendix B — SC-01–40 web acceptance overlay

Preserve source SC and API acceptance from S02 §10/S03 Appendix B. Overlay here is web behavior, not substitute for MySQL/provider/operational tests. All NOT RUN.

| SC | Source scenario | Web acceptance | Status |
|---|---|---|---|
| SC-01 | عميلان يطلبان آخر قطعة | Checkout loser gets stock issue; refresh cart, no oversell claim. | NOT RUN |
| SC-02 | ضغط Checkout مرتين | Synchronous guard plus same I key; no second order. | NOT RUN |
| SC-03 | انقطاع الشبكة بعد إنشاء الطلب | Unknown outcome recovery; no new key on lost response. | NOT RUN |
| SC-04 | تغير السعر أثناء Checkout | Fresh preview and review new price, not second COD confirmation. | NOT RUN |
| SC-05 | تغير كمية متاحة في السلة | Invalidate quote, refresh cart and eligibility. | NOT RUN |
| SC-06 | COD ناجح | Confirmed COD unpaid; no second confirmation or 24h expiry. | NOT RUN |
| SC-07 | انتهاء حجز الدفع 15 دقيقة | Countdown advisory, GET actual order/payment, unknown protected. | NOT RUN |
| SC-08 | وصول الدفع بعد انتهاء الحجز | Customer status and finance suspense separate; no auto resurrection. | NOT RUN |
| SC-09 | خصم مال دون إنشاء طلب | Admin suspense evidence, no new order or retry charge. | NOT RUN |
| SC-10 | Payment webhook مكرر | W backend only; UI GET shows verified single effect. | NOT RUN |
| SC-11 | أحداث الدفع بترتيب خاطئ | W backend only; UI never regresses by local callback order. | NOT RUN |
| SC-12 | إلغاء خلال 30 دقيقة | Use current ETag and allowed action, server inclusive boundary. | NOT RUN |
| SC-13 | إلغاء بعد المهلة | 409 cancel window closed, support path. | NOT RUN |
| SC-14 | تعديل طلب مؤكد | Exact proposal/hash, assent then separate apply, immutable snapshot. | NOT RUN |
| SC-15 | حذف/تعطيل منتج مباع | Published catalog refresh; historical order names/price preserved. | NOT RUN |
| SC-16 | تغير سعر شراء موزع | New receipt cost only; finance access MFA, history unchanged. | NOT RUN |
| SC-17 | استلام جزئي لأمر شراء | Actual vs accepted quantities, remaining/dispute server projection. | NOT RUN |
| SC-18 | رفض QC | QC reject/block never appears available. | NOT RUN |
| SC-19 | انتهاء صلاحية Batch | Availability from server; no client batch expiry authority. | NOT RUN |
| SC-20 | عدة Batches لنفس SKU | FEFO server pick, actual lot evidence. | NOT RUN |
| SC-21 | فرق الجرد | Recount and independent checker, stale ETag review. | NOT RUN |
| SC-22 | تلف المخزون | Block/exception from server, no direct balance edit. | NOT RUN |
| SC-23 | نقص عند تجهيز الطلب | Pause and evidence; no split/auto cancel; DG-02. | NOT RUN |
| SC-24 | فشل أول توصيل | Show failure evidence; attempt2 gated until prior notice. | NOT RUN |
| SC-25 | فشل ثاني توصيل | No attempt3; RTS intake and QC separately. | NOT RUN |
| SC-26 | رفض استلام COD | Manual reversible owner review, no automatic restriction. | NOT RUN |
| SC-27 | تحصيل شركة الشحن دون تحويل | Collection separate from actual receipt; overdue per source. | NOT RUN |
| SC-28 | تحويل أقل من المتوقع | Partial receipt/variance, no auto writeoff. | NOT RUN |
| SC-29 | طلب مرتجع | Own order line_key and qty; policy/cap server authority. | NOT RUN |
| SC-30 | مرتجع وصل المخزن | Actual quarantine evidence; no release before QC. | NOT RUN |
| SC-31 | تكرار طلب استرداد | One logical refund command, verify actual source/cap. | NOT RUN |
| SC-32 | استرداد فاشل/غير معروف | Unknown distinct from failed/completed; no new attempt. | NOT RUN |
| SC-33 | إرجاع للموزع | Supplier credit does not imply customer refund. | NOT RUN |
| SC-34 | موظفان يعدلان سجلًا | 412 fresh GET/review, 428 missing tag; no overwrite. | NOT RUN |
| SC-35 | إجراء مالي دون صلاحية | Guard + server denial, purge data, no financial cache leak. | NOT RUN |
| SC-36 | عميل يفتح طلب عميل آخر | 404 foreign ID, no existence leak or prior private data. | NOT RUN |
| SC-37 | خصم غير مستوفٍ للقواعد | No active discount without actual approval and budget. | NOT RUN |
| SC-38 | تكلفة مفقودة بتقرير الربحية | Null missing cost, incomplete report and missing inputs. | NOT RUN |
| SC-39 | فشل مزود شحن أو دفع | Accepted/pending/unknown, no blind retry provider. | NOT RUN |
| SC-40 | استعادة Backup | No direct React restore workflow; S05 restore evidence + smoke of preserved projections. | NOT RUN |

### Source traceability handoff

S02 §11 contains 144 source requirement records and 90 original test cases, including FR-WEB-SS01–06, FR-ADM-SS01–12 and domain FRs. Preserve source IDs and semantics; map through canonical Operation IDs to Appendix A owner, then to concrete feature files and test IDs when implementation exists. A domain-level mapping is not one-to-one semantic proof; S02-V06 remains. Source TC and AT-X01–20 from S02 §10–11 and S03 Appendix C are inherited, all NOT RUN. Mobile FRs apply only to transport compatibility in S04.

Direct source web/admin FR mappings (verbatim S02; source aliases historical, canonical operation ID is authoritative, not new route):

| Source ID | Owning feature | Source alias → canonical operation | Status |
|---|---|---|---|
| FR-WEB-SS01 | F02 | GET /catalog/skus → F02-API-002 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS02 | F02 | GET /catalog/skus/{skuId} → F02-API-003 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS03 | F03 | POST /auth/register; POST /orders → F01-API-001, F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS04 | F03 | POST /orders → F03-API-008 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS05 | F03 | POST /checkout/holds; POST /orders; POST /webhooks/payment → F03-API-008, F08-API-043 | REVIEWED mapping / NOT RUN |
| FR-WEB-SS06 | F12 | GET /orders/{id}; POST /orders/{id}/cancel; POST /returns; POST /support-cases; GET /support-cases/{id} → F04-API-002, F04-API-004, F09-API-003, F12-API-003, F12-API-002 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS01 | F07 | POST /admin/purchase-orders; POST /admin/purchase-orders/{id}/approve → F07-API-012, F07-API-015 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS02 | F06 | POST /admin/receipts → F06-API-006 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS03 | F06 | POST /admin/stock-adjustments/{id}/approve → F06-API-019 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS04 | F02 | POST /admin/skus/{id}/publish → F02-API-016 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS05 | F10 | POST /admin/prices/{id}/approve → F10-API-005 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS06 | F05 | POST /admin/picks; POST /admin/orders/{id}/dispatch → F05-API-003, F05-API-009 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS07 | F05 | POST /admin/shipments/{id}/attempts → F05-API-013 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS08 | F08 | POST /webhooks/payment; POST /admin/reconciliations → F08-API-043, F08-API-022 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS09 | F08 | POST /admin/reconciliations → F08-API-022 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS10 | F09 | POST /returns; POST /admin/returns/{id}/qc; POST /admin/refunds; POST /admin/distributor-claims → F09-API-003, F09-API-008, F09-API-017, F09-API-024 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS11 | F14 | POST /admin/auth/login; POST /admin/approvals/{id}/approve; GET /admin/audit-events → F14-API-001, F14-API-016, F14-API-014 | REVIEWED mapping / NOT RUN |
| FR-ADM-SS12 | F11 | GET /admin/reports/pilot → F11-API-001 | REVIEWED mapping / NOT RUN |

Direct source acceptance cases (verbatim S02):

| Test ID | Feature | Source acceptance | Status |
|---|---|---|---|
| TC-FR-WEB-SS01 | F02 | Browse lists include eligible published OOS SKU marked unavailable, but quarantine SKU is unavailable for publication/purchase. | NOT RUN |
| TC-FR-WEB-SS02 | F02 | Correct pack, variant and per-SKU eligibility, no generic cutoff or auto-publish. | NOT RUN |
| TC-FR-WEB-SS03 | F03 | Anonymous customer cannot confirm; signed-in buyer enters distinct shipping address in each order. | NOT RUN |
| TC-FR-WEB-SS04 | F03 | Show actual verified components and price-change assent, exclude 3P and unapproved promo stacking. | NOT RUN |
| TC-FR-WEB-SS05 | F03 | Prove no double charge, no oversell and orphan/late callback recovery. | NOT RUN |
| TC-FR-WEB-SS06 | F12 | Offer rightful 30-min cancellation and case tracking without invented service deadline. | NOT RUN |
| TC-FR-ADM-SS01 | F07 | Date-stamped owner approval plus PO, vendor offer and audit evidence; no silent bypass. | NOT RUN |
| TC-FR-ADM-SS02 | F06 | Partial GRN trace from PO, block bad lot and do not sell pre-QC. | NOT RUN |
| TC-FR-ADM-SS03 | F06 | Every adjustment has recount, independent review and quarantines disputed quantity. | NOT RUN |
| TC-FR-ADM-SS04 | F02 | Published SKU has legal/product proof and approved quality status. | NOT RUN |
| TC-FR-ADM-SS05 | F10 | Old confirmed order retains immutable price, staff cannot activate pending price. | NOT RUN |
| TC-FR-ADM-SS06 | F05 | Packing verifies all accepted lines and one carrier handover event; no partial dispatch. | NOT RUN |
| TC-FR-ADM-SS07 | F05 | Manual carrier reference/photo/manifest reconciled; 2 fails RTS, customer notified prior to attempt 2. | NOT RUN |
| TC-FR-ADM-SS08 | F08 | Record custody, merchant cash receipt, fees, provider evidence separately. | NOT RUN |
| TC-FR-ADM-SS09 | F08 | Signed daily and weekly matched sources, owner approval, open variance controls, no auto writeoff. | NOT RUN |
| TC-FR-ADM-SS10 | F09 | Quarantine before availability, distinct customer refund and distributor credit states and evidence. | NOT RUN |
| TC-FR-ADM-SS11 | F14 | Enforce maker-checker, no shared admin users, 2FA for financial access, revoked access immediate. | NOT RUN |
| TC-FR-ADM-SS12 | F11 | Accurate 20–30 delivered+paid, 10–20 distinct buyers/6 weeks and positive contribution, unknown values explicit. | NOT RUN |

## Appendix C — Inherited gates (verbatim from S02 §12)

Historical owner/stage references below are retained for traceability; S03 §11/16 gives later technical reconciliation and S04 §27 adds web-specific conditions. Nothing is closed by this reproduction.

### S01 gate register — only affected work blocked

| Gate | Classification / stage | Affected DB contract and exit evidence |
|---|---|---|
| DG-01 | DESIGN-BLOCKING | publication actor matrix, approved grants / source evidence; no unauthorized publish |
| DG-02 | DESIGN-BLOCKING | shortage/nonresponse disposition; exception recorded, no auto outcome |
| DG-03 | DESIGN-BLOCKING | zones/address/fees, covered acceptance; no production checkout before approved coverage |
| DG-04 | DESIGN-BLOCKING | draft bundle/campaign only; approved allocation, stacking, loss, partial return and quote rules |
| DG-05 | BUILD-BLOCKING | cost allocation, contribution/margin/reporting, verified formulas and rounding |
| DG-06 | DESIGN-BLOCKING | actual legal SKU×buyer proof, restricted products default deny, approved matrix |
| DG-07 | DESIGN-BLOCKING affected | invoice, privacy, finance and security; legal/tax evidence and sensitive contracts |
| CS-01 | DESIGN/BUILD-BLOCKING affected | service authority/assignment/closure/reopen/escalation; intake and own tracking unaffected |
| C-14 | INTEGRATION-BLOCKING | channel and evidence before second delivery attempt |
| GAP-17 Q21 | BUILD/LAUNCH-BLOCKING affected | BIA, RPO/RTO, backup/restore/retention and proof; no assumed targets |
| S01-VERIFY | BUILD-BLOCKING affected | actual migrations, state/permission cross-row validation, lock map, schema fixtures, tests; technical team responsibility |

### Source dependencies (preserved) (classification as recorded in baseline, not changed)

| ID | Source / dependency | Classification | Evidence / owner |
|---|---|---|---|
| DEP-001 | Entity/registration/invoicing regime | LAUNCH-BLOCKING | Legal entity, tax registration, licensed sales and invoice template / Owner + Legal/Tax |
| DEP-002 | SKU×buyer-class sale legality & proof | DESIGN-BLOCKING | Per-SKU classification and permitted buyer/evidence matrix / Regulatory + Legal + Owner |
| DEP-003 | Physical storage and quality model | LAUNCH-BLOCKING | Premises and environmental evidence, QC/SOP / Owner + Ops + Regulatory |
| DEP-004 | Real pilot assortment and distributor provenance | LAUNCH-BLOCKING | 20–40 SKUs with invoices, source and legal status / Purchasing + Quality + Owner |
| DEP-005 | Delivery zones and address validation policy | DESIGN-BLOCKING | Coverage/rate/field examples and proof procedure / Ops + Courier + Privacy |
| DEP-006 | Electronic payment provider and collection behavior | INTEGRATION-BLOCKING | PSP contract, one-charge lifecycle, auth/capture/refund documentation / Owner + PSP + Tech + Finance |
| DEP-007 | COD collector and settlement formats | INTEGRATION-BLOCKING | COD agreement, actual remittance times, gross/fees/net sample / Courier + Finance + Owner |
| DEP-008 | Courier dispatch/returns and 2-attempt evidence | INTEGRATION-BLOCKING | Contract, rate card, handover/POD and second-attempt notice path / Ops + Courier + Owner |
| DEP-009 | Stock capital and loss/promo budget | LAUNCH-BLOCKING | Approved working-capital cap and downside budget / Owner + Finance |
| DEP-010 | Return eligibility windows/matrix | BUILD-BLOCKING | Product/buyer/cause/package legal matrix / Legal + Quality + Owner |
| DEP-011 | Refund deadline and alternate COD payout | INTEGRATION-BLOCKING | Per-method legal/provider timing, secure verified recipient process / Finance + PSP + Legal |
| DEP-012 | Expiry min remaining shelf life and warning points | BUILD-BLOCKING | SKU/lot rules + threshold source + example / Quality + Regulatory + Ops |
| DEP-013 | Shared landed cost allocation and tax | BUILD-BLOCKING | Written allocation/tax policy with sample PO + GRN / Accounting + Owner |
| DEP-014 | Independent approver for owner-drafted POs and counts | LAUNCH-BLOCKING | Named reviewer/exception control and recorded proof / Owner + Finance/Ops |
| DEP-015 | Price floors and campaign loss/stacking rules | BUILD-BLOCKING | Approved thresholds or blocked changes, conflict/stacking decision / Owner + Finance + Product |
| DEP-016 | Backups, restore, RPO, RTO | BUILD-BLOCKING | Threat/BIA/hosting assessment and reviewed restore plan / Tech Lead + Security + Owner |
| DEP-017 | Financial/PII audit retention and privacy | BUILD-BLOCKING | Approved records schedule, data rights and disposal model / Legal/Privacy + Security + Finance |
| DEP-018 | Admin auth/2FA/recovery technical route | BUILD-BLOCKING | Threat model, chosen 2FA solution and recovery SOP / Security + Tech |
| DEP-019 | Bilingual clinical/catalog terminology | LAUNCH-BLOCKING | Reviewed AR/EN glossary, screens and legal copy / Product + Regulatory + UX |
| DEP-020 | Manual COD restriction review & lawful notices | LAUNCH-BLOCKING | Documented incident checklist, owner approval and reversibility / Support + Legal + Owner |
| DEP-021 | Staffing business hours and SLA disclosures | LAUNCH-BLOCKING | Published hours and checkout/help copy / Ops + Owner |
| DEP-022 | Customer account authentication | BUILD-BLOCKING | Auth architecture and legal personal data fields / Security + Tech + Privacy |
| DEP-023 | Restock interest consent/data & notification channel | DESIGN-BLOCKING | Signed-off consent, data minimization, contact mechanism / Privacy + Product + Owner |
| DEP-024 | Post-payment amendment feasibility | INTEGRATION-BLOCKING | Supported partial adjustments, cutoff & SOP / PSP + Courier + Finance + Support |
| DEP-025 | Reorder unavailable items UX | BUILD-BLOCKING | User-visible delta/preservation and eligibility test scenarios / Product + UX + QA |
| DEP-026 | Mobile push platform/consent/event catalogue | INTEGRATION-BLOCKING | Notification permission, event truth, token handling, provider / Mobile Tech + Privacy + Product |
| DEP-027 | Expiry alert cadence/acknowledgement | BUILD-BLOCKING | Approved trigger event, dedupe and owner SOP / Quality + Tech + Ops |
| DEP-028 | Delivery-area report grain & formula | BUILD-BLOCKING | Actual fee/attempt/region examples and reviewed metrics / Finance + Ops + Product |
| DEP-029 | SKU/category margin dashboard calculation | BUILD-BLOCKING | Finance-signed metrics, cost attribution, returns/discount data / Accounting + Product |
| DEP-030 | Low-stock alert threshold and repeat cadence | BUILD-BLOCKING | SKU trigger policy with actual demand/lead times / Inventory + Purchasing + Owner |
| DEP-031 | Distributor credit claim documents and financial events | BUILD-BLOCKING | Actual contracts, credit note/return samples, disputed status / Purchasing + Finance + Legal |
| DEP-032 | Bundle composition, stock/repricing/partial return | DESIGN-BLOCKING | Written bundle price, stock atomicity, refunds and conflict decisions / Product + Finance + Quality + Owner |
| DEP-033 | Distributor offer comparable unit & quality evidence | BUILD-BLOCKING | Actual quotes, comparable packs, quality documents / Purchasing + Quality + Finance |
| DEP-034 | Provider report extracts and settlement signoff | INTEGRATION-BLOCKING | Real weekly recon statements with supported proof / Finance + Owner + PSP/Courier |
| DEP-035 | Payer of failed-delivery fees | INTEGRATION-BLOCKING | Actual courier terms and lawful customer disclosure / Owner + Courier + Legal |
| DEP-036 | Products visibility/privacy / ad claims | LAUNCH-BLOCKING | Per-SKU claims rights, media and publication evidence / Regulatory + Legal + Content |
| DEP-037 | Evidence/data measurement definitions | BUILD-BLOCKING | Distinct-paying-buyer, delivered+paid and contribution reconciliation fixtures / PO + Finance + Analytics |
| DEP-038 | Daily log review & security incident response ownership | LAUNCH-BLOCKING | Named reviewer, immediate escalation SOP, incident test / Owner + Security + Ops |
| DEP-039 | Return courier method/packing/inspection SOP | LAUNCH-BLOCKING | Product-class rules and evidence of QC within 3 business days / Quality + Ops + Courier |
| DEP-040 | Campaign offer customer-facing legal copy/consent | LAUNCH-BLOCKING | Approved terms/targeting and documented owner review / Owner + Legal + Pricing |
| CS-01 |  | DESIGN-BLOCKING | Reviewed permission/transition proposal; no invented SLA / Product + Ops + Security; owner for new policy |

### Explicitly gated contracts requiring further source evidence (no silent implementation)
- BR-028 invoice excess: approved PO cannot be silently altered. Record actual receipt discrepancy as dispute, quarantine if applicable, preserve original quantity/cost/evidence. Exact approved excess amendment proposal/version and prior owner approval need DEP-014/004 and S03 persistence; no posting beyond approved quantity/cost without that approval. No automatic writeoff. This remains an affected build gate, not closed by receipt endpoint.
- BR-053/054 orphan/late PSP success: suspense first. Authorized assisted resolution can either link to a newly customer-assented valid order after stock/price review or route to an owner-approved traceable refund. Exact new order/receipt allocation contract depends on PSP evidence and legal/finance policy; no generic resolve endpoint can fabricate an order or capture again. Use blocked resolution until exact approved link and consent exist. No automatic reconstruction.
- DG-04 active promotions: draft contracts only, not sufficient for live campaign/return policy. DG-07 invoice/credit/tax contract: no statutory invoice issuance route assumed until approved legal template and authority. Admin recovery, buyer verification proof, supported payment retry after definitive failure and external booking interfaces depend on actual approved security/provider contracts. These are open on purpose; no mock behavior in production.
- Evidence/audit link for handover, QC and corrections: preserve typed source and verified document ID in immutable audit or domain evidence association, not arbitrary safe metadata. S03 finalize relation and constraints; no false evidence. Separate permissions for list/detail/draft/approve/execute; source capability mapping may narrow access only until owner/role review.

### S02 remaining work / acceptance conditions
| ID | Classification | Owner / required evidence |
|---|---|---|
| S02-V01 | BUILD-BLOCKING affected | S03 real migrations/constraints for R07/R08/R11/R14/R15/R18 and exact lock map; test all transaction and rollback cases. No claim schema implemented. |
| S02-V02 | BUILD-BLOCKING affected | S03/S04 actual Flutter GenericResponse and Dio fixtures plus React tests; `.agents.rar` not present; preserve architecture and resolve transport only; no new mobile framework decision. |
| S02-V03 | BUILD-BLOCKING affected | Build OpenAPI from explicit contracts and validate route uniqueness, operation schemas, required/nullability, examples, pagination, security and error responses; tighten enum/type filters and all operation-specific tests. Some gate placeholders not complete (auth/recovery/MFA, bundles, campaigns, provider raw schemas, legal invoice/retention, monetary formulas, late payment reallocation and excess PO approval). |
| S02-V04 | DESIGN/BUILD-BLOCKING affected | DG-01/02/03/04/06/07 and CS-01; prepare exact business decision only when affected work requires it; no invented rights or policy. |
| S02-V05 | INTEGRATION-BLOCKING | Signed PSP/carrier/push/etc contracts, verified evidence format and fallback, actual PCI scope, sandbox tests, C-14. |
| S02-V06 | DOCUMENTATION-FIX / BUILD verification | Verify source FR/BR semantic links and map original test IDs to operation-specific cases before implementation; no invented requirement IDs. |
| S02-V07 | LAUNCH-BLOCKING affected | Q21/DEP-016/017/038 actual security/DR and operational evidence, privacy retention and legal signoff, no assumed targets. |

## 29. Verification and exit record

- Owner approval explicitly recorded; WEB-D01–22 all design approved; WEB-01–22 all reviewed (4 conditional, 18 design-defined).
- Structural checks: 274 unique canonical operation IDs with identical method/path/principal/flags in S02 and S03; audience mapping Customer Web: 38, Mobile only: 3, Admin Web: 231, Backend only: 2; SC-01–40 included; 7 S04 gates, 12 reconciliation findings; 17 agent rules, 11 skills, 9 workflows.
- Original source FR/TC cross-domain semantic traceability not re-proven; exact executable OpenAPI, actual Flutter parser/archive, effective permissions, replay/session/browser/SEO verification and package pins outstanding. No code compiled, test executed, source file modified or Project Files upload claimed.
- This is the single exported S04 Markdown, not the consolidated package. S05 follows only under separate session. Use S04 with unchanged S01–S03, Governance and Handoff; do not reopen settled business decisions.
