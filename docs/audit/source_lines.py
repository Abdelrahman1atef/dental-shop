"""Where each operation-index row's source line actually is.

The index records a `sourceLine` for every operation. A row that comes from the
approved API document points at its row there; a row that comes from a controlled
delta points at the line in that delta which declares it. Rows move whenever either
document is edited, so the number is derived here rather than trusted, and both the
sync script and the foundation gate read this one definition.
"""
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
S02 = ROOT / "docs/02_API_Design_and_Rules_APPROVED.md"
INDEX = ROOT / "docs/architecture/api-operation-index.json"
ROW = re.compile(r"^\| (F\d\d-API-\d+) `")
ANY = re.compile(r"\bF\d\d-API-\d+\b")


def s02_lines() -> dict[str, int]:
    """The line each operation's own table row sits on."""
    lines: dict[str, int] = {}
    for number, line in enumerate(S02.read_text(encoding="utf-8-sig").splitlines(), 1):
        match = ROW.match(line)
        if match:
            lines.setdefault(match.group(1), number)

    return lines


def delta_lines(relative: str) -> dict[str, int]:
    """The line that declares each operation, in a controlled delta document.

    A declaration is the row or sentence that carries the operation with its method
    and path; a bare mention in prose is the fallback, so a row never resolves to a
    paragraph that merely refers to it.
    """
    rows: dict[str, int] = {}
    declared: dict[str, int] = {}
    mentioned: dict[str, int] = {}
    path = ROOT / "docs" / relative
    for number, line in enumerate(path.read_text(encoding="utf-8-sig").splitlines(), 1):
        for operation in ANY.findall(line):
            mentioned.setdefault(operation, number)
            # A row of a table is the strongest declaration: the operation is the
            # subject of the line, not a reference inside another operation's row.
            if re.match(r"^\|\s*`?" + re.escape(operation) + r"`?\s*[|`]", line):
                rows.setdefault(operation, number)
            elif re.search(re.escape(operation) + r"\W{1,4}`?(?:GET|POST|PUT|PATCH|DELETE)\b", line):
                declared.setdefault(operation, number)

    return {**mentioned, **declared, **rows}


def path_lines(relative: str) -> dict[str, int]:
    """The first line that declares each operation's path, for rows named by path.

    Some controlled rows carry no operation id in their overlay: IDENTITY-02
    declares the endpoint by method and path and the index row is the only place
    the id exists, so the path is what locates it there.
    """
    lines: dict[str, int] = {}
    path = ROOT / "docs" / relative
    for number, line in enumerate(path.read_text(encoding="utf-8-sig").splitlines(), 1):
        for match in re.findall(r"`((?:GET|POST|PUT|PATCH|DELETE) (/\S+))`", line):
            lines.setdefault(match[1], number)

    return lines


def resolve(record: dict) -> tuple[int | None, str]:
    """The line a row sits on, and which document it was found in."""
    operation = record["operationId"]
    source = record.get("controlledSource")
    # A controlled row usually still has its own row in the approved document; the
    # overlay adds behaviour, it does not move the row. Only an operation that S02
    # does not carry is located in its delta.
    in_s02 = s02_lines().get(operation)
    if in_s02 is not None:
        return in_s02, S02.name
    if source is None:
        return None, S02.name
    by_id = delta_lines(source)
    if operation in by_id:
        return by_id[operation], source
    return path_lines(source).get(record["path"]), source


def stale(index: dict) -> list[tuple[str, int, int, str]]:
    """Every row whose recorded line is not the line it sits on.

    Returns (operationId, recorded, actual, source) for each, so a caller can print
    the whole story instead of a count.
    """
    found = []
    for record in index["operations"]:
        actual, label = resolve(record)
        if actual is None:
            raise SystemExit(f"{record['operationId']} is in the index and neither its id nor its path is in {label}")
        recorded = record.get("sourceLine")
        if recorded != actual:
            found.append((record["operationId"], int(recorded or 0), actual, label))

    return found


def resolved(index: dict) -> dict[str, int]:
    """The line each row should record, resolved once for a whole index."""
    out: dict[str, int] = {}
    for record in index["operations"]:
        actual, label = resolve(record)
        if actual is None:
            raise SystemExit(f"{record['operationId']} is in the index and neither its id nor its path is in {label}")
        out[record["operationId"]] = actual

    return out


def unreferenced(index: dict) -> list[tuple[str, str, str]]:
    """Controlled rows whose delta does not state the method and path they carry.

    This is the part of a controlled row's contract a document can be held to
    without restructuring it: the operation's identity. Its request and response
    text cannot be checked yet, because most deltas state them in prose that mixes
    neighbouring operations (measured: 34 of 51 rows have no copy of their request
    text anywhere in their delta), so that comparison would fail on prose rather
    than on drift.
    """
    found = []
    for record in index["operations"]:
        source = record.get("controlledSource")
        if source is None:
            continue
        line, label = resolve(record)
        if label == S02.name:
            # The row has its own place in the approved document; the delta adds
            # behaviour rather than declaring the operation.
            continue
        text = (ROOT / "docs" / source).read_text(encoding="utf-8-sig")
        operation = record["operationId"]
        if record["path"] not in text or record["method"] not in text:
            found.append((operation, record["method"], record["path"]))

    return found


# The header a controlled delta uses for its machine-readable contract table.
CONTRACT_HEADER = "| Operation | Method | Path | Request | Response |"
UNSTATED = "—"
CELLS = 5
# A cell cannot hold a bare pipe, so a cell that needs one writes `\|`. Splitting on
# every pipe is what silently turned one row into six cells and let a drifting row
# pass: the split has to respect the escape, and the cell has to be unescaped after.
PIPE = re.compile(r"(?<!\\)\|")


def decode(cell: str) -> str:
    """A cell's text with both spellings of a pipe turned into the character.

    `\|` is how a table cell carries one, and `&#124;` is how the approved document does;
    they are the same character, and comparing them as different would fail a row that
    agrees with itself.
    """
    return cell.replace("\\|", "|").replace("&#124;", "|")


def contract_rows_in(text: str, where: str) -> dict[str, dict[str, str]]:
    """The contract table in one document's text, or nothing if it has none.

    `where` names the document in any error, because a row this cannot read is a
    broken document and not a row to skip.
    """
    lines = text.splitlines()
    rows: dict[str, dict[str, str]] = {}
    for index, line in enumerate(lines):
        if line.strip() != CONTRACT_HEADER:
            continue
        for offset, row in enumerate(lines[index + 2:], index + 3):
            if not row.startswith("|"):
                break
            stripped = row.strip()
            # A row ends in a pipe that is not itself escaped; a trailing `\|` is a
            # cell whose last character is a pipe.
            if not stripped.endswith("|") or stripped.endswith("\\|"):
                raise ValueError(f"{where}:{offset}: a contract row must end with a cell boundary, not {stripped[-12:]!r}")
            cells = [decode(cell).strip() for cell in PIPE.split(stripped[1:-1])]
            if len(cells) != CELLS:
                raise ValueError(
                    f"{where}:{offset}: this contract row has {len(cells)} cells, not {CELLS}, so the "
                    "table it belongs to cannot be read. An unescaped pipe inside a cell ends that cell "
                    "early; write it as \\| to keep it in the cell."
                )
            operation = cells[0].strip("`")
            rows[operation] = {"method": cells[1], "path": cells[2], "request": cells[3], "response": cells[4]}

    return rows


def contract_rows(relative: str) -> dict[str, dict[str, str]]:
    """The per-operation contract a delta states in its table, if it has one.

    The table is the only part of a delta a machine can compare field by field, so
    it is where the index is held to the document. A cell reading an em dash means
    the delta declares nothing for that field and the approved document's own text
    is the record.

    A pipe inside a cell is written `\|`, and the approved document's `&#124;` entity means
    the same character: both sides of every comparison are decoded before they are compared,
    so a table can state a nullable field in one form while the index keeps the form the
    approved document uses. One convention in the tables, no rewriting of the index.

    A retired operation is in the table too, and compared like any other: its contract
    is that no route answers, so a caller gets a 404 rather than an empty success, which is a
    statement worth holding. Removing a retired
    row to get past this check would make the retirement unverified, so the row stays
    and an edit to it lands with its index row in the same commit.
    """
    return contract_rows_in((ROOT / "docs" / relative).read_text(encoding="utf-8-sig"), relative)


def rows_missing_from_delta(index: dict) -> list[str]:
    """Controlled rows whose delta has a table but no row for them.

    `contract_drift` compares the rows a delta states and skips the rest, so a delta that
    grows a table for one of its operations and forgets another reads as checked while
    nothing compares the forgotten one. `deltas_without_contract_table` cannot see it
    either: it only notices a delta with no table at all. This is the gap between
    "checked" and "looks checked".
    """
    cache: dict[str, dict[str, dict[str, str]]] = {}
    missing = []
    for record in index["operations"]:
        source = record.get("controlledSource")
        if source is None:
            continue
        if source not in cache:
            cache[source] = contract_rows(source)
        if record["operationId"] not in cache[source]:
            missing.append(record["operationId"])

    return missing


def contract_drift(index: dict) -> list[tuple[str, str, str, str]]:
    """Rows whose stated contract the index contradicts.

    Returns (operationId, field, index value, the delta's value). Only fields the
    delta actually states are compared; an unstated field is not a pass, it is
    simply not this document's to check.
    """
    cache: dict[str, dict[str, dict[str, str]]] = {}
    found = []
    for record in index["operations"]:
        source = record.get("controlledSource")
        if source is None:
            continue
        if source not in cache:
            cache[source] = contract_rows(source)
        stated = cache[source].get(record["operationId"])
        if stated is None:
            continue
        for field in ("method", "path", "request", "response"):
            expected = stated[field]
            if expected == UNSTATED:
                continue
            if decode(str(record[field])) != expected:
                found.append((record["operationId"], field, str(record[field]), expected))

    return found


# The deltas that still state their contract in prose, measured rather than assumed:
# each one has a table waiting to be written. The list is pinned so it can only
# shrink on purpose, and a new delta that arrives without a table fails instead of
# joining it quietly.
UNCHECKED_DELTAS = ()


def deltas_without_contract_table(index: dict) -> list[str]:
    """Controlled deltas that have no contract table yet, so their rows are unchecked."""
    seen = []
    for record in index["operations"]:
        source = record.get("controlledSource")
        if source is not None and source not in seen and not contract_rows(source):
            seen.append(source)

    return sorted(seen)
