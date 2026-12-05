# Dental Shop — Technology Stack v1.0

- **Date:** 2026-12-04
- **Decision ID (documentation reference):** TECH-001
- **Status:** Core stack APPROVED; supporting tools PROPOSED
- **Business baseline:** Dental_Shop_Business_Documentation_Baseline_v1.0; Governance v39 and subsequent approved owner decisions remain controlling for business policy.

## 1. Approved core technologies

| Layer | Technology | Status |
|---|---|---|
| Customer Web | React | APPROVED |
| Super Admin Web | React | APPROVED |
| Customer Mobile | Flutter / Dart | APPROVED |
| Backend | PHP / Laravel | APPROVED |
| Database | MySQL | APPROVED |

Owner instruction: “mobile will be flutter , the both web frontend react, back php laravel , db my sql”.

## 2. Proposed supporting technologies

| Area | Technology | Status |
|---|---|---|
| Web language | TypeScript | PROPOSED |
| Web build | Vite | PROPOSED |
| Web UI | Tailwind CSS + shadcn/ui | PROPOSED |
| Web server state | TanStack Query | PROPOSED |
| Web client state | Zustand when needed | PROPOSED |
| Mobile state | Riverpod | PROPOSED |
| Mobile networking | Dio | PROPOSED |
| Database engine | InnoDB | PROPOSED |
| ORM | Laravel Eloquent | PROPOSED |
| API | REST + OpenAPI | PROPOSED |
| Authentication | Laravel Sanctum | PROPOSED |
| Authorization | Laravel Policies + RBAC | PROPOSED |
| Background jobs | Laravel Queue | PROPOSED |
| Cache | Redis when justified | PROPOSED |
| File storage | S3-compatible object storage | PROPOSED |
| Testing | Pest + Playwright + Flutter Test | PROPOSED |
| DevOps | Docker + GitHub Actions | PROPOSED |

Exact framework versions, hosting, authentication implementation, external providers and deployment topology are not yet selected. Sanctum does not by itself fulfill all approved security and account requirements. Do not infer mandatory OTP or a notification provider.

## 3. Proposed system architecture

Use a modular monolith with one central Laravel REST API serving the three Pilot applications and MySQL as the central database. Use database transactions, integrity constraints and appropriate locking for inventory reservations, orders and financial operations. Keep feature boundaries aligned with the business specifications; the module list is an organizational proposal, not new scope.

```mermaid
flowchart TD
    W[Customer Web - React] --> API[Laravel REST API]
    M[Customer Mobile - Flutter] --> API
    A[Super Admin - React] --> API
    API --> DB[(MySQL)]
    API --> Q[Laravel Queue]
    API --> S[Object Storage]
```

Proposed business modules: F01 Identity and Eligibility; F02 Catalog; F03 Cart and Checkout; F04 Orders; F05 Fulfillment and Delivery; F06 Inventory and Quality Control; F07 Purchasing and Distributors; F08 Payments and Finance; F09 Returns, Refunds and Claims; F10 Pricing, Bundles and Campaigns; F11 Reports and Analytics; F12 Customer Service; F13 Notifications and Localization; F14 Security, Audit and Recovery. Verify boundaries against the current feature specifications before implementation.

## 4. Proposed repository structure

```text
dental-shop/
├── apps/
│   ├── customer-web/      # React
│   ├── customer-mobile/   # Flutter
│   ├── admin-web/         # React
│   └── backend/           # Laravel
├── packages/
│   ├── ui-web/            # Shared React components, when useful
│   └── api-contracts/      # Shared API specification
├── infrastructure/
├── tests/
└── docs/
```

## 5. Implementation constraints

- Pilot remains Single-Seller (1P): Customer Web, Customer Mobile and Super Admin only. No supplier dashboard or third-party marketplace.
- Preserve approved business rules, including single COD checkout confirmation, removal of the obsolete second-confirmation expiry rule, and mandatory Egyptian mobile number with optional email.
- Preserve all applicable security, audit, financial and localization requirements. Account verification, recovery and external integrations must follow approved decisions and applicable gates.
- Do not introduce microservices, Kubernetes, Kafka or a dedicated search engine without demonstrated need.
- This document does not approve a visual design, amend business rules, or assert implementation or launch readiness.

## 6. Next step

Prepare Technical Architecture & Development Standards before scaffolding or feature implementation:

1. MySQL database architecture and migration standards.
2. Laravel module structure and transaction boundaries.
3. React and Flutter application architecture.
4. REST/OpenAPI standards, errors and versioning.
5. Authentication, authorization and security architecture.
6. Coding, testing and CI/CD standards.
7. Feature implementation sequence and stage-specific blockers.

Maintain traceability to the approved Business Baseline and record technical decisions separately from business approvals. Supporting technology choices remain proposed until confirmed or resolved through technical design.
