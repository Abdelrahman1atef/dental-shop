# Project Discovery & Phases — Full-Context Build Workflow

> **Applicability:** this is a generic new-project planning workflow. For this existing
> monorepo, repository source, approved feature documents and owner-supplied context are
> valid inputs; do not block scoped maintenance or implementation waiting for the user to
> provide one of the artifact types below. Follow root `AGENTS.md`, current feature
> authority and effective API/database contracts first. This workflow does not authorize
> writing a project-wide `phases.md` for an unrelated task.

> **Trigger**: say **"discover project"**, **"build phases"**, **"read brd"**, **"project setup"**,
> **"create phases"** — or run this workflow at the very start of a new project (or when a major
> requirements update arrives).

---

## 1. Purpose

This workflow reads **every available input** — BRD, SRS, Figma designs, API endpoint collections —
cross-references them with the project's architecture rules, and produces a single **`phases.md`**
artifact at the project root that becomes the living tracker for the entire build.

| Input              | What it tells us                                     |
|:-------------------|:-----------------------------------------------------|
| **BRD**            | Business goals, user stories, acceptance criteria.   |
| **SRS**            | Technical requirements, non-functional specs.        |
| **Figma**          | Screens, design system, navigation flow.             |
| **API Collection** | Endpoints, payloads, auth, pagination contracts.     |
| **Codebase**       | Existing core, features, patterns already in place.  |
| **Agent Rules**    | Architecture constraints the code must follow.       |

---

## 2. Pre-Requisites

Before running this workflow, the user MUST provide (or point to) at least one of:

- [ ] BRD document (PDF / Notion / Markdown / pasted text)
- [ ] SRS document (PDF / Notion / Markdown / pasted text)
- [ ] Figma file link or exported design screenshots
- [ ] Postman / Swagger / endpoint list (JSON / URL / pasted text)

If any input is **missing**, it is recorded as `🔲 TODO` in `phases.md` — work continues with
what is available. The missing input gets filled in later and the phases file is updated.

---

## 3. Execution Steps

### Step 1 — Load Project Rules (MANDATORY — do this FIRST)

Read every rule file to understand what the code MUST look like. This prevents generating anything
outside the project's architecture domain.

```
Files to read (in order):
  .agents/rules/00_global_rules.md          ← master rules, overrides all others
  .agents/rules/01_role_and_workflow.md
  .agents/rules/02_architecture_clean.md
  .agents/rules/03_ui_architecture_patterns.md
  .agents/rules/04_state_management_bloc.md
  .agents/rules/05_networking_and_data_layer.md
  .agents/rules/06_ui_styling_theming_responsive.md
  .agents/rules/07_core_widgets_design_system.md
  .agents/rules/08_infrastructure_and_utilities.md
  .agents/rules/09_coding_standards_quality.md
  .agents/rules/10_pagination_standard.md
```

**Output**: internal understanding of architecture constraints — nothing written yet.

### Step 2 — Audit Existing Codebase

Scan the project to know what already exists so phases don't duplicate work.

| What to scan          | How                                                            |
|:----------------------|:---------------------------------------------------------------|
| Core foundation       | `lib/core/` — list every subfolder and key files               |
| Existing features     | `lib/features/` — list every feature and its completeness      |
| Theme / colors        | `lib/core/theme/` — verify AppColors, AppStyles, AppTheme      |
| Localization          | `assets/translations/{ar,en}.json` — list top-level keys       |
| Router                | `lib/core/Router/` — list registered routes                    |
| DI                    | `lib/core/locator/` — list registered services                 |
| pubspec               | `pubspec.yaml` — list dependencies and font config             |

**Output**: a "Current State" section for `phases.md`.

### Step 3 — Read & Extract from BRD

If a BRD is provided:

1. Extract every **user story** or **feature requirement**.
2. Map each to a feature folder name (snake_case, matching `lib/features/<name>/`).
3. Note acceptance criteria — these become the "Done" checklist per phase.
4. Flag anything ambiguous as `⚠️ Needs Clarification`.

If BRD is missing: write `🔲 TODO — BRD not provided. User stories are derived from Figma/SRS.`

### Step 4 — Read & Extract from SRS

If an SRS is provided:

1. Extract **functional requirements** → map to features.
2. Extract **non-functional requirements** (performance, security, offline) → map to core tasks.
3. Extract **integration requirements** (payment, maps, notifications) → map to core/services.
4. Extract **platform requirements** (iOS, Android, min SDK) → note in project config phase.

If SRS is missing: write `🔲 TODO — SRS not provided. Technical specs derived from BRD/Figma.`

### Step 5 — Read & Extract from Figma

If Figma designs are provided:

1. List every **unique screen** → map to a View file.
2. Identify **shared components** → map to core widgets or feature widgets.
3. Extract **navigation flow** → map to router structure.
4. Extract **design tokens** already applied (colors, fonts, spacing) → verify against AppColors/AppStyles.
5. Note screens with **forms** → will need validation + request models.
6. Note screens with **lists** → will need pagination pattern check.
7. Note screens with **maps/media/camera** → will need platform permissions.

If Figma is missing: write `🔲 TODO — Figma not provided. UI is built from BRD/SRS descriptions.`

### Step 6 — Read & Extract from API Collection

If an endpoint collection is provided:

1. List every endpoint: `METHOD /path` → response shape.
2. Group endpoints by feature (auth, home, orders, etc.).
3. For each endpoint note:
   - Request params / body (→ request model)
   - Response `data` shape (→ response model)
   - Whether paginated (→ `GenericResponse.envelope` + `PagingController`)
   - Whether authenticated
4. Cross-reference with Figma screens to verify every screen has its data source.
5. Flag endpoints with **no matching screen** as `⚠️ API exists, no UI planned`.
6. Flag screens with **no matching endpoint** as `⚠️ UI planned, no API yet → mock data source`.

If API collection is missing: write `🔲 TODO — API collection not provided. All features use mock data sources.`

### Step 7 — Cross-Reference & Detect Gaps

| Check                                        | If gap found                                        |
|:---------------------------------------------|:----------------------------------------------------|
| Screen in Figma but no user story in BRD     | `⚠️ Needs Clarification` — ask user                |
| Endpoint exists but no screen uses it        | Note as utility / background service                |
| Screen exists but no endpoint serves it      | Plan mock data source, mark `🔲 TODO API`           |
| BRD feature has no Figma screen              | Mark phase as `🔲 TODO Design`                      |
| SRS non-functional req has no core support   | Add as infrastructure phase                         |

### Step 8 — Generate `phases.md`

Create the file at the project root following the template in §4 below. Each phase:

- Maps to **one feature** (or one core infrastructure task).
- Has its own **Git branch** (`feat/<feature-name>` or `chore/<task-name>`).
- Tracks status: `🔲 Pending` → `🔄 In Progress` → `✅ Done`.
- Lists what is **complete**, what **still needs work**, and what is **blocked / TODO**.

---

## 4. `phases.md` Template

The generated file MUST follow this structure exactly:

```markdown
# Project Phases — <Project Name>

> Auto-generated by the **Project Discovery & Phases** workflow.
> Last updated: <YYYY-MM-DD HH:MM>

---

## Inputs Status

| Input          | Status       | Source / Location                  |
|:---------------|:-------------|:-----------------------------------|
| BRD            | ✅ / 🔲 TODO | <link or "not provided">           |
| SRS            | ✅ / 🔲 TODO | <link or "not provided">           |
| Figma          | ✅ / 🔲 TODO | <link or "not provided">           |
| API Collection | ✅ / 🔲 TODO | <link or "not provided">           |

---

## Current State (Codebase Audit)

| Area               | Status | Notes                                  |
|:-------------------|:-------|:---------------------------------------|
| Core foundation    | ✅     | Network, theme, DI, router, etc.       |
| Colors (AppColors) | ✅     | El Messiri palette configured          |
| Typography         | ✅     | El Messiri font, AppStyles configured  |
| Localization       | ✅     | ar/en JSON files present               |
| <feature_name>     | 🔲     | Not started                            |

---

## Phase 0 — Project Setup & Configuration
- **Branch**: `init` (or `chore/project-setup`)
- **Status**: ✅ Done / 🔄 In Progress / 🔲 Pending
- **Tasks**:
  - [x] Package name configured
  - [x] Git repository initialized
  - [x] Colors configured from Figma
  - [x] Typography configured (El Messiri)
  - [ ] App icon & splash screen
  - [ ] Firebase configuration
- **Blocked / TODO**: <none or list>
- **Needs Review**: <none or list>

---

## Phase 1 — <Feature Name> (e.g. Auth)
- **Branch**: `feat/auth`
- **Status**: 🔲 Pending
- **Source**: BRD §X / SRS §Y / Figma Screen "Login, OTP, Register"
- **Endpoints**:
  | Method | Path              | Paginated | Model              |
  |:-------|:------------------|:----------|:-------------------|
  | POST   | /auth/login       | No        | LoginRequest       |
  | POST   | /auth/verify-otp  | No        | VerifyOtpRequest   |
- **Screens** (from Figma):
  - [ ] Login View
  - [ ] OTP View
  - [ ] Register View
  - [ ] Forgot Password View
- **Architecture Checklist**:
  - [ ] `lib/features/auth/cubit/` — cubit + states
  - [ ] `lib/features/auth/data/data_source/` — remote data source + endpoints
  - [ ] `lib/features/auth/data/model/requests/` — request models
  - [ ] `lib/features/auth/data/model/responses/` — response models
  - [ ] `lib/features/auth/data/repo/` — repository interface + impl
  - [ ] `lib/features/auth/di/` — DI registration
  - [ ] `lib/features/auth/router/` — routes + route names
  - [ ] `lib/features/auth/presentation/views/` — views
  - [ ] `lib/features/auth/presentation/sections/` — sections
  - [ ] `lib/features/auth/presentation/widgets/` — widgets
  - [ ] Localization keys in `ar.json` + `en.json`
  - [ ] `dart analyze` clean
- **Blocked / TODO**: 🔲 TODO — API collection not provided
- **Needs Review**: <list of items needing user review>

---

## Phase N — ...
(repeat for each feature)

---

## Parking Lot (Unplanned / Future)

Items discovered during analysis that have no phase yet:

| Item                            | Source | Notes                          |
|:--------------------------------|:-------|:-------------------------------|
| Push notification deep links    | SRS    | Needs endpoint + screen map    |
| Offline caching strategy        | SRS    | See workflow: offline-first    |

---

## Architecture Rules Summary

This project follows these non-negotiable constraints (from `.agents/rules/`):

- **Pattern**: View-Section-Widget (no logic in Views, no design in Sections)
- **State**: Cubit + StateStatus + copyWith (no sealed states, no Equatable, no Freezed)
- **Data**: ApiConsumer → DataSource → Repository → Cubit (GenericResponse envelope)
- **DI**: GetIt locator, BlocProvider in router only
- **Styling**: AppColors + AppStyles only, edge-to-edge (no SafeArea)
- **Localization**: easy_localization `.tr()` JSON, Arabic-first
- **Imports**: relative inside `lib/`, package: for third-party only
- **Quality**: `dart analyze` must pass clean, no generated code
```

---

## 5. After `phases.md` Is Created

| Action                     | Details                                                    |
|:---------------------------|:-----------------------------------------------------------|
| **User reviews phases.md** | Confirms priorities, fills in TODO items, reorders phases.  |
| **Start Phase N**          | Create branch `feat/<name>`, follow the architecture checklist. |
| **Update phases.md**       | After each phase: mark tasks done, update status, note blockers. |
| **New input arrives**      | Re-run Steps 3–7 for the new input, update phases.md.       |

---

## 6. Rules for the Agent

While executing this workflow:

1. **Never skip Step 1.** Reading the rules first is mandatory — it prevents generating code or
   plans that violate the architecture.
2. **Never invent features.** Only list what the inputs explicitly describe. If something is
   implied but not stated, mark it as `⚠️ Needs Clarification`.
3. **Never merge phases.** Each feature = one phase = one branch. Infrastructure tasks (Firebase,
   splash, permissions) get their own `chore/` phases.
4. **Never assume an API exists.** If no endpoint collection is provided, every feature gets a
   mock data source plan.
5. **Always cross-reference.** Every screen must trace to an endpoint (or a TODO). Every endpoint
   must trace to a screen (or be noted as background/utility).
6. **Keep phases.md updated.** It is the single source of truth for project progress. Stale
   phases = stale project.
7. **Each phase branch follows naming**: `feat/<feature>` for features, `chore/<task>` for infra,
   `fix/<bug>` for fixes. All branch off `dev` and merge back with `--no-ff`.
