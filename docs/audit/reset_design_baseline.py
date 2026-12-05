"""Apply the owner's visual baseline reset while preserving functional records."""
from pathlib import Path
import hashlib,json,zipfile,re
R=Path(__file__).resolve().parents[1]
targets=[R/'design/screen-plan.md',R/'design/screen-ownership.md',R/'architecture/supporting/07_Wireframes_and_UI_Prototype.pdf']
archive=R/'archive/legacy-visual-design.zip'
if archive.exists():raise SystemExit('Reset already applied; do not repeat.')
manifest=[{'original_path':p.relative_to(R).as_posix(),'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'classification':'LEGACY / SUPERSEDED','authority':'none for new visual design; functional requirements remain in feature owners'} for p in targets]
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for p in targets:z.write(p,p.relative_to(R).as_posix())
    z.writestr('LEGACY_MANIFEST.json',json.dumps(manifest,indent=2))
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    for p,m in zip(targets,manifest):assert hashlib.sha256(z.read(m['original_path'])).hexdigest()==m['sha256']
for p in targets:
    assert p.resolve().is_relative_to(R.resolve())
    p.unlink()
policy='''# Design baseline reset

The owner has superseded the previous visual design baseline. All previous Figma designs, visual notes, design systems, wireframes, prototypes, screen inventories and layouts are **LEGACY / SUPERSEDED**. They provide historical evidence only and have no authority over the new design. Original Figma files must remain intact; no Figma file was modified by this reset.

Previous screen counts and UI identifiers are historical references, not targets or required layouts. New screen count, contents and navigation must be derived from the corrected feature-based documentation. Existing FR/BR/test screen fields retain legacy identifiers for traceability; those identifiers do not approve a screen or constrain its replacement.

Functional UI behavior remains binding according to its approved authority: required fields, eligibility guards, permission checks, price assent, operational warnings, state visibility, bilingual behavior and acceptance criteria. Discarding a visual layout cannot remove a business feature. Business workflows, ERD/data relationships and security controls remain technical inputs; their drawing style supplies no visual design authority. DG-01–07, C-14 and all applicable business-related gates remain active.

## Future phase — not started

After business and technical documentation corrections, establish a new baseline in this order:

1. Design Strategy.
2. Design System.
3. Information Architecture.
4. User Flows.
5. New Screen Inventory.
6. Detailed Screen Specifications.
7. Wireframes.
8. High-Fidelity UI.
9. Interactive Prototype.
10. Design QA.

No new Figma design work is authorized during the current documentation correction task. The Figma Builder is an optional technical utility; its generated screens, tokens, components and counts cannot dictate the replacement design.

Historical originals remain recoverable in `archive/legacy-visual-design.zip`, `archive/consolidation-recovery.zip` and `archive/pre-restructure-backup.zip`. Earlier packages may contain valid business requirements alongside superseded visual material: classify by content and authority, not by file extension. No further reconciliation of outdated visual designs or old screen counts is required. Continue reviewing unique functional content embedded in those sources only where needed for business/technical preservation.
'''
(R/'design/README.md').write_text(policy,encoding='utf-8')
for p in (R/'features').glob('F[0-9][0-9].md'):
    t=p.read_text(encoding='utf-8')
    start=t.index('## UI and shared contracts\n')
    end=t.index('## Dependencies and validation',start)
    replacement='''## UI and shared contracts

Functional UI behavior is defined by the requirements, business rules and acceptance criteria in this feature. Screen identifiers retained in source records are historical traceability aliases. Previous visual layouts and screen inventories are LEGACY / SUPERSEDED; they do not define the replacement design or its screen count. See the [owner baseline reset](../design/README.md).

[Shared contracts](../architecture/contracts.md) retain permissions, API details, state tables and functional workflows. Missing permission grants are not authorization. The new design must derive its screens and contents from this feature and its declared dependencies after business documentation corrections.

'''
    p.write_text(t[:start]+replacement+t[end:],encoding='utf-8')
p=R/'README.md';t=p.read_text(encoding='utf-8')
t=t.replace('- [Proposed screen content/design](design/screen-plan.md): 16 Web + 16 Mobile + 32 Admin = 64 proposed layouts.\n- [Screen owners and SRS correspondence](design/screen-ownership.md): SCR and UI namespaces remain distinct.','- [Owner design baseline reset](design/README.md): previous visual material is LEGACY / SUPERSEDED. New screens will derive from corrected feature documentation; no inherited screen-count target.')
t=t.replace('- [Design tooling](figma-builder/README.md): local Figma builder and mock harness.','- Figma Builder remains an optional technical utility; generated visual designs have no authority over the replacement design.')
t=t.replace('Screen counts, navigation, colors, typography, components and layouts remain proposed. This restructuring grants no new approval.','Previous visual planning has been superseded. Functional UI requirements and business gates remain active. Complete business and technical corrections before beginning the future design phase.')
p.write_text(t,encoding='utf-8')
p=R/'architecture/representation-policy.md';t=p.read_text(encoding='utf-8').replace('| Proposed screen content and visual design | `design/screen-plan.md` | Screen ownership is an index; PDF wireframes are earlier proposed evidence |','| Functional UI behavior | Owning feature requirements, rules and acceptance criteria | Legacy screen identifiers are traceability aliases only |\n| Visual design | No current baseline; see `design/README.md` | All earlier visual artifacts are LEGACY / SUPERSEDED; future design follows business corrections |')
p.write_text(t,encoding='utf-8')
p=R/'governance/authority.md';t=p.read_text(encoding='utf-8').replace('4. Design system and screen inventory v0.1, proposed design.','4. Previous visual design artifacts, including design system and screen inventory v0.1: LEGACY / SUPERSEDED under the latest owner reset; no authority for new design. Functional requirements embedded in historical sources remain subject to levels 1–3.')
t+='\nThe latest [design baseline reset](../design/README.md) supersedes all prior visual planning and screen-count targets. It preserves approved functional UI requirements and business gates. No new Figma design work during business/technical documentation correction.\n';p.write_text(t,encoding='utf-8')
p=R/'audit/checkpoint.md';t=p.read_text(encoding='utf-8')
t=t.replace('all ERD relationships/cardinalities/annotations, wireframe contents and supplementary aliases.','all ERD relationships/cardinalities/annotations and functional supplementary aliases. Outdated visual designs are superseded and need no further visual reconciliation.')
t=t.replace('6. Complete exhaustive screen-to-FR/BR/workflow/gate/test semantic crosswalk; current screen ownership and legacy correspondence preserve mappings but do not prove all behavior covered.','6. Verify functional UI behavior against FR/BR/workflow/gate/test meaning. The owner reset cancels reconciliation of outdated visual layouts and the previous screen-count target. New screen inventory is deferred to the future design phase.')
t+='\n## Latest owner steering — design baseline reset\n\nAll previous Figma and visual planning artifacts are LEGACY / SUPERSEDED. Three active visual files were archived byte-for-byte in legacy-visual-design.zip. Feature navigation no longer depends on old layouts. Preserve functional UI behavior and business design gates; new screen count is unconstrained by the historical 64 layouts. No Figma work performed. Earlier count validations above are historical results only. Continue business/technical semantic correction; do not reconcile superseded visual designs.\n';p.write_text(t,encoding='utf-8')
# Prevent old generators from restoring superseded navigation.
for name in ('finalize.py','consolidate.py'):
    p=R/'audit'/name;t=p.read_text(encoding='utf-8')
    lines=t.splitlines(True);idx=next((i for i,l in enumerate(lines) if l.startswith('from pathlib import Path')),0)
    lines.insert(idx,"raise SystemExit('Retired migration: owner design reset supersedes generated visual navigation. Maintain active docs directly.')\n")
    p.write_text(''.join(lines),encoding='utf-8')
(R/'audit/design-reset-manifest.json').write_text(json.dumps({'classification':'LEGACY / SUPERSEDED','files':manifest,'original_figma':'untouched; no Figma tool invoked','old_count_target':'retired','functional_requirements':'preserved','business_gates':'preserved'},indent=2),encoding='utf-8')
print('Reset applied; historical artifacts byte-verified; feature definitions preserved.')
