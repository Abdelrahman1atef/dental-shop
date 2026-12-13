"""Point every operation-index row at the line its row sits on today.

The index carries `sourceLine` for each operation that comes from
`docs/02_API_Design_and_Rules_APPROVED.md`. Rows move when the document is edited,
and nothing validated the number, so it drifted silently: about 250 rows were four
to six lines off before this script existed.

Run it with no argument to rewrite the index, or with `--check` to exit non-zero
when any row is stale. `test_operation_source_lines.py` runs the check, so drift
fails the meta gate instead of waiting for someone to notice.
"""
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
DOCUMENT = ROOT / "docs/02_API_Design_and_Rules_APPROVED.md"
INDEX = ROOT / "docs/architecture/api-operation-index.json"
ROW = re.compile(r"^\| (F\d\d-API-\d+) `")


def row_lines() -> dict[str, int]:
    lines: dict[str, int] = {}
    for number, line in enumerate(DOCUMENT.read_text(encoding="utf-8-sig").splitlines(), 1):
        match = ROW.match(line)
        if match:
            lines.setdefault(match.group(1), number)

    return lines


def stale(index: dict, lines: dict[str, int]) -> list[tuple[str, int, int]]:
    """The rows whose recorded line is not the line they sit on."""
    found = []
    for record in index["operations"]:
        # A controlled row comes from a delta document, not from S02, so S02 has no
        # line for it.
        if "controlledSource" in record:
            continue
        actual = lines.get(record["operationId"])
        if actual is None:
            raise SystemExit(f"{record['operationId']} is in the index and not in {DOCUMENT.name}")
        if record.get("sourceLine") != actual:
            found.append((record["operationId"], int(record.get("sourceLine") or 0), actual))

    return found


def main(argv: list[str]) -> int:
    index = json.loads(INDEX.read_text(encoding="utf-8"), object_pairs_hook=dict)
    lines = row_lines()
    drifted = stale(index, lines)
    if "--check" in argv:
        for operation, recorded, actual in drifted:
            print(f"{operation}: recorded line {recorded}, sits on {actual}")
        print(f"{len(drifted)} row(s) out of step")
        return 1 if drifted else 0
    for record in index["operations"]:
        if "controlledSource" not in record:
            record["sourceLine"] = lines[record["operationId"]]
    INDEX.write_text(json.dumps(index, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"{len(drifted)} row(s) moved; {len(index['operations'])} operations in the index")

    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
