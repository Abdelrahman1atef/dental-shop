---
name: global-rule-01-workflow
description: Load when starting any coding task (feature, bugfix, refactor) in this repo — applies Global Rule 01: analyze the project, understand the structure, reuse before creating, never generate code blindly.
---

# Skill: Global Rule 01 — Workflow & Analysis (Pre-Coding)

Source: `.agents/rules/00_global_rules.md` §1.

## The Rule

Before generating any code, MUST:
1. Analyze existing project files — understand current implementations and patterns.
2. Understand the folder structure — respect the established hierarchy.
3. Identify feature organization — follow how features are separated.
4. Search for reusable components — existing Cubits, Models, Repositories, Custom Widgets.
5. Reuse and Extend — never duplicate what exists.
6. Never generate code blindly — understand the project context first.
7. Respect existing structure — if a consistent structure exists, adapt to it while keeping
   high engineering principles.

## How to Apply

- Read `CLAUDE.md` + `.agents/rules/00_global_rules.md` first (always-on).
- Find the matching workflow in `.agents/workflows/` (create-feature, api-endpoint,
  fix-bug, refactor-safely, ...) and follow it.
- Locate the closest reference feature (`wallet` is the cleanest full-stack example) before
  writing the first file.
- Grep `core/` for an existing widget, extension, util, or failure type before building one.
- Read 1–2 sibling files of the file you are about to create to absorb the exact local style.

## Focus Checklist

### Productivity
- Match the task to a `.agents/workflows/*.md` recipe up front — never improvise a structure.
- Copy a working sibling feature as the skeleton, then adapt — fastest correct start.

### Code Quality
- Give `lib/core/` the benefit of the doubt: if it exists there, use it.
- Preserve naming, doc-comment style, and translation-key conventions of the feature you touch.

### Scalability
- Never fork a repo-wide pattern for one feature — generalize into `core/` instead.
- Check the 10-file rule in the `widgets/` folder you are about to add to.

### Debug
- Keep changes minimal and locally reviewable (`git diff` before `dart analyze`).
- If a rule doc contradicts the code, fix the doc in the same change and note it in the report.