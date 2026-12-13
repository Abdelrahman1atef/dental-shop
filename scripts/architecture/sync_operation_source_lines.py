"""Point every operation-index row at the line it sits on today.

The index carries a `sourceLine` for each operation. Rows move when the approved
document or a controlled delta is edited, and the number was never validated, so it
drifted: 250 rows pointed at a neighbouring row before this script existed.

Run it with no argument to rewrite the index, or with `--check` to exit non-zero
when any row is stale. `docs/audit/validate_foundation.py` and
`test_operation_source_lines.py` both run the check, so drift fails a build.
"""
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docs/audit"))

from source_lines import INDEX, resolved, stale  # noqa: E402


def main(argv: list[str]) -> int:
    index = json.loads(INDEX.read_text(encoding="utf-8"), object_pairs_hook=dict)
    drifted = stale(index)
    if "--check" in argv:
        for operation, recorded, actual, source in drifted:
            print(f"{operation}: recorded line {recorded}, sits on {actual} in {source}")
        print(f"{len(drifted)} row(s) out of step")

        return 1 if drifted else 0
    # One resolver for the check and the write, so the file it produces is the file
    # the check accepts. A row whose source no longer names it raises, so nothing is
    # written on a broken reference.
    lines = resolved(index)
    for record in index["operations"]:
        record["sourceLine"] = lines[record["operationId"]]
    INDEX.write_text(json.dumps(index, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"{len(drifted)} row(s) moved; {len(index['operations'])} operations in the index")

    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
