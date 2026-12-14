"""Every operation the routes declare is granted by a migration or named as ungranted.

A route that ships without its grant answers a refusal to every caller while the whole
suite stays green, because the feature tests insert the codes into the role row
themselves. This check reads the two places that decide it - the route names and the
grant migrations - and refuses a route that is in neither, or an ungranted entry that
has since been granted or no longer routes.
"""
from __future__ import annotations

import json
import re
from pathlib import Path
from typing import Iterable, Mapping

ROOT = Path(__file__).resolve().parents[2]
ROUTES = ROOT / "backend/routes/api.php"
MIGRATIONS = ROOT / "backend/database/migrations"
IDENTITY = ROOT / "backend/app/Identity/AdminIdentity.php"
UNGRANTED = ROOT / "docs/architecture/ungranted-operations.json"
INDEX = ROOT / "docs/architecture/api-operation-index.json"

# Pinned so a file that loses or duplicates a route fails here instead of shrinking quietly. A
# truncated routes file was the failure that produced this line: the guard counted fewer routes, the
# ungranted list still matched, and every check stayed green.
ROUTED_OPERATION_COUNT = 145

LANG_FILES = (ROOT / "backend/lang/en/api.php", ROOT / "backend/lang/ar/api.php")

ROUTED_NAME = re.compile(r"->name\('(F\d\d-API-\d{3})'\)")
OPERATION_CODE = re.compile(r"F\d\d-API-\d{3}")
# A grant is a declaration, not a mention: a code that appears only in a docblock or a
# trailing comment grants nothing, and reading it as a grant is how a route that refuses
# every caller passes a check meant to catch exactly that.
COMMENT = re.compile(r"/\*.*?\*/|//[^\n]*|#(?!\[)[^\n]*", re.S)


def strip_comments(text: str) -> str:
    """PHP source with its comments removed, so only code is scanned.

    Not a PHP lexer: a "//" inside a string literal clips the rest of that line, so a code
    declared after one on the same line reads as absent and GRANT-001 reports it.
    """
    return COMMENT.sub("", text)


def public_operations(index: Mapping) -> set[str]:
    """The operations the contract makes public, which owe no grant.

    A grant is an admin capability. A public route presents no admin identity, so there is nothing for a
    migration to grant it, and an entry in the ungranted file says a grant is owed when none is.
    """
    return {record["operationId"] for record in index["operations"]
            if record["flags"].split("; ", 1)[0] == "P"}


def routed_operations(routes_text: str) -> list[str]:
    """The operation codes the route file declares, deduplicated and sorted."""
    return sorted(set(ROUTED_NAME.findall(routes_text)))


def granted_codes(migration_texts: Iterable[str]) -> set[str]:
    """Every operation code any migration names, in a grant array or elsewhere."""
    codes: set[str] = set()
    for text in migration_texts:
        codes.update(OPERATION_CODE.findall(strip_comments(text)))
    return codes


def bootstrap_granted_codes(identity_text: str) -> set[str]:
    """The codes AdminIdentity::bootstrap seeds into a freshly provisioned owner role."""
    start = identity_text.find("function bootstrap(")
    if start < 0:
        raise ValueError("AdminIdentity::bootstrap is missing; the owner grants cannot be read")
    end = identity_text.find("\n    public function ", start + 1)
    body = strip_comments(identity_text[start:end if end > 0 else len(identity_text)])
    codes = set(OPERATION_CODE.findall(body))
    for prefix, first, last in re.findall(
            r"sprintf\('(F\d\d)-API-%03d'[\s\S]{0,160}?range\((\d+),\s*(\d+)\)", body):
        codes.update(f"{prefix}-API-{number:03d}" for number in range(int(first), int(last) + 1))
    # bootstrap() merges named constants rather than spelling every code inline, so a grant declared
    # in a constant counts exactly when bootstrap merges it. Anything else in the file, such as the
    # operation-to-permission map, is not a grant.
    for name in re.findall(r"self::([A-Z][A-Z0-9_]+)", body):
        declared = re.search(rf"const {name} = \[(.*?)\];", identity_text, re.S)
        if declared is not None:
            codes.update(OPERATION_CODE.findall(strip_comments(declared.group(1))))
    return codes


def staff_roles(identity_text: str) -> dict[str, set[str]]:
    """Which preview staff roles hold each code, so a name in the file is a claim."""
    start = identity_text.find("PREVIEW_STAFF = [")
    if start < 0:
        raise ValueError("AdminIdentity::PREVIEW_STAFF is missing; the staff grants cannot be read")
    end = identity_text.find("];", start)
    body = strip_comments(identity_text[start:end])
    holders: dict[str, set[str]] = {}
    for block in re.split(r"'preview\.[a-z-]+' => \[", body)[1:]:
        role = re.search(r"'role' => '([a-z-]+)'", block)
        if role is None:
            continue
        for code in OPERATION_CODE.findall(block):
            holders.setdefault(code, set()).add(role.group(1))
    return holders


def staff_granted_codes(identity_text: str) -> set[str]:
    """The codes the preview staff roles carry. They are grants outside any migration."""
    start = identity_text.find("PREVIEW_STAFF = [")
    if start < 0:
        raise ValueError("AdminIdentity::PREVIEW_STAFF is missing; the staff grants cannot be read")
    # Reads the constant as written: it finds PREVIEW_STAFF by literal string and stops at the
    # first "];", so reshaping the constant (nesting another array, or a "];" inside a string)
    # truncates what is read here. GRANT-001 then reports routes as ungranted; check this first.
    end = identity_text.find("];", start)
    return set(OPERATION_CODE.findall(strip_comments(identity_text[start:end])))


def load_ungranted(path: Path | None = None) -> dict[str, dict[str, str]]:
    """The named ungranted operations, keyed by code."""
    document = json.loads((path or UNGRANTED).read_text(encoding="utf-8"))
    return document["operations"]


def check(routed: Iterable[str], granted: Iterable[str],
          listed: Mapping[str, Mapping[str, str]], staff: Iterable[str] = (),
          holders: Mapping[str, set[str]] | None = None,
          public: Iterable[str] = ()) -> list[str]:
    """Every violation, as text that names the code and what is wrong with it."""
    routed_set, granted_set, staff_set = set(routed), set(granted), set(staff)
    public_set = set(public)
    violations: list[str] = []
    for code in sorted(routed_set - granted_set - staff_set - set(listed) - public_set):
        violations.append(f"GRANT-001 {code} is routed but nothing grants it and it is not in the ungranted list")
    for code in sorted(set(listed) & granted_set):
        violations.append(f"GRANT-002 {code} is in the ungranted list but a migration now grants it; delete the entry")
    for code in sorted(set(listed) & staff_set):
        if not (listed[code].get("granted_to") or "").strip():
            violations.append(f"GRANT-005 {code} is granted outside a migration, so its entry has to name where in granted_to")
    for code, roles in sorted((holders or {}).items()):
        if code not in listed:
            continue
        named = {token.strip() for token in (listed[code].get("granted_to") or "").split(",") if token.strip()}
        if named != roles:
            violations.append(f"GRANT-006 {code} is held by {', '.join(sorted(roles))} and its entry names {', '.join(sorted(named)) or 'nobody'}")
    for code in sorted(set(listed) - routed_set):
        violations.append(f"GRANT-003 {code} is in the ungranted list but the routes no longer declare it")
    for code in sorted(set(listed) & public_set):
        violations.append(f"GRANT-009 {code} is public, so no grant is owed; delete the entry")
    for code, entry in sorted(listed.items()):
        for field in ("reason", "slice"):
            if not (entry.get(field) or "").strip():
                violations.append(f"GRANT-004 {code} is listed without a {field}")
    return violations


def whole_file_findings(route_text: str | None = None,
                        lang_texts: Mapping[str, str] | None = None) -> list[str]:
    """Files that do not end where they should, which is what a scripted edit looks like when it goes wrong.

    It catches a lost tail, not a lost block in the middle: a file that lost its middle still ends
    correctly and this says nothing about it. It exists because a scripted conflict resolution wrote only
    part of both language files once and the suite stayed green until a request tried to render a message.

    The texts are parameters so the check can be handed a broken file by its own test. A check whose test
    can only run against the real tree cannot fail, which makes it decoration.
    """
    findings = []
    route_text = ROUTES.read_text(encoding="utf-8") if route_text is None else route_text
    if route_text.rstrip().splitlines()[-1].strip() != "}":
        findings.append("GRANT-007 backend/routes/api.php does not end with its closing brace")
    texts = {str(path.relative_to(ROOT)): path.read_text(encoding="utf-8") for path in LANG_FILES} \
        if lang_texts is None else lang_texts
    for name, text in texts.items():
        if text.rstrip().splitlines()[-1].strip() != "];":
            findings.append(f"GRANT-007 {name} does not end with its closing array")
    return findings


def violations() -> list[str]:
    """The check over this repository."""
    routed = routed_operations(ROUTES.read_text(encoding="utf-8"))
    granted = granted_codes(path.read_text(encoding="utf-8") for path in sorted(MIGRATIONS.glob("*.php")))
    identity = IDENTITY.read_text(encoding="utf-8")
    # A grant is a grant wherever it is declared. The owner's bootstrap and the staff
    # roles grant codes outside any migration, and a guard that reads only migrations
    # goes quiet on exactly that kind of grant.
    holders = staff_roles(identity)
    elsewhere = bootstrap_granted_codes(identity) | set(holders)
    index = json.loads(INDEX.read_text(encoding="utf-8"))
    findings = check(routed, granted, load_ungranted(), elsewhere, holders, public_operations(index))
    if len(routed) != ROUTED_OPERATION_COUNT:
        findings.append(f"GRANT-008 {len(routed)} routed operations, pinned at {ROUTED_OPERATION_COUNT}; "
            "move the pin in the same commit as the route")
    return findings + whole_file_findings()


if __name__ == "__main__":
    found = violations()
    for violation in found:
        print(violation)
    raise SystemExit(1 if found else 0)
