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
UNGRANTED = ROOT / "docs/architecture/ungranted-operations.json"

ROUTED_NAME = re.compile(r"->name\('((?:F\d\d|F14)-API-\d{3})'\)")
OPERATION_CODE = re.compile(r"(?:F\d\d|F14)-API-\d{3}")


def routed_operations(routes_text: str) -> list[str]:
    """The operation codes the route file declares, deduplicated and sorted."""
    return sorted(set(ROUTED_NAME.findall(routes_text)))


def granted_codes(migration_texts: Iterable[str]) -> set[str]:
    """Every operation code any migration names, in a grant array or elsewhere."""
    codes: set[str] = set()
    for text in migration_texts:
        codes.update(OPERATION_CODE.findall(text))
    return codes


def load_ungranted(path: Path | None = None) -> dict[str, dict[str, str]]:
    """The named ungranted operations, keyed by code."""
    document = json.loads((path or UNGRANTED).read_text(encoding="utf-8"))
    return document["operations"]


def check(routed: Iterable[str], granted: Iterable[str],
          listed: Mapping[str, Mapping[str, str]]) -> list[str]:
    """Every violation, as text that names the code and what is wrong with it."""
    routed_set, granted_set = set(routed), set(granted)
    violations: list[str] = []
    for code in sorted(routed_set - granted_set - set(listed)):
        violations.append(f"GRANT-001 {code} is routed but no grant migration names it and it is not in the ungranted list")
    for code in sorted(set(listed) & granted_set):
        violations.append(f"GRANT-002 {code} is in the ungranted list but a migration now grants it; delete the entry")
    for code in sorted(set(listed) - routed_set):
        violations.append(f"GRANT-003 {code} is in the ungranted list but the routes no longer declare it")
    for code, entry in sorted(listed.items()):
        for field in ("reason", "slice"):
            if not (entry.get(field) or "").strip():
                violations.append(f"GRANT-004 {code} is listed without a {field}")
    return violations


def violations() -> list[str]:
    """The check over this repository."""
    routed = routed_operations(ROUTES.read_text(encoding="utf-8"))
    granted = granted_codes(path.read_text(encoding="utf-8") for path in sorted(MIGRATIONS.glob("*.php")))
    return check(routed, granted, load_ungranted())


if __name__ == "__main__":
    found = violations()
    for violation in found:
        print(violation)
    raise SystemExit(1 if found else 0)
