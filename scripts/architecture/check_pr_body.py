"""Check a pull request body against `.github/pull_request_template.md`.

The template says what a reviewable pull request has to contain. This turns the
parts of that sentence a program can decide into a gate, so a body that skipped a
section, pasted the template back, wrote a mutation with no runner output, or
claimed no decisions while touching a contract path fails CI instead of reaching
a reviewer.

Three of the rules are keyed to data the workflow already holds, not to the
author's prose: the head sha from the event payload, which the body has to name
in the task and CI result sections; the changed-file list, which decides whether
a test changed; and the template itself, read twice.

Why twice: the body is checked against the template at the base commit and at the
head, and both have to pass. A head-only read lets a pull request rename or delete
the section it does not want to fill. The cost is that the template can then only
grow: adding a section takes effect in its own pull request, and deleting or
renaming one fails until a separate pull request has removed it from the base.

What it does not decide: whether a sentence is true. It decides that the sha is
the one being built, that a section carries something other than the template's
own words, that a test-proof entry shows a runner line naming a test, and that a
diff touching a contract path points at a record.

Rule ids:
  PR-BODY-001 the body is empty
  PR-BODY-002 a template section is missing
  PR-BODY-003 a template section is empty
  PR-BODY-004 a section still holds the template's placeholder text
  PR-BODY-005 a section or one of its entries is a bare answer the template rejects
  PR-BODY-006 a test-proof entry has no runner line naming a test
  PR-BODY-007 the "no new tests" reason names no test
  PR-BODY-008 the diff touches a contract path and the decisions section points at no record
  PR-BODY-009 the template has no sections to check against
  PR-BODY-010 the body does not name the head sha being built
  PR-BODY-011 the diff changes a test file and the test proof says there are no new tests
"""
from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
TEMPLATE = ROOT / ".github" / "pull_request_template.md"

SECTION_RE = re.compile(r"^##\s+(.+?)\s*$")
COMMENT_RE = re.compile(r"<!--.*?-->", re.S)
LIST_START_RE = re.compile(r"^\s*(?:[-*+]\s+|\d+[.)]\s+|\|)")
LIST_PREFIX_RE = re.compile(r"^\s*(?:[-*+]\s+|\d+[.)]\s+|\|\s*)")
TABLE_SEPARATOR_RE = re.compile(r"^\s*\|(?:\s*:?-{2,}:?\s*\|)+\s*$")

# A runner's own failing line opens with the marker and carries the test next to
# it. The marker has to start the line, or the cell of a table, so "the earlier
# draft failed to import x" is prose and not evidence.
RUNNER_START_RE = re.compile(
    r"^(?:---\s*)?(?:FAIL|FAILED|ERROR|\u2717|\u00d7|not ok)\b[:.]?\s*(?P<rest>.*)$",
    re.I | re.S,
)
RUNNER_COUNT_RE = re.compile(r"^\d+\s+failed\b(?P<rest>.*)$", re.I | re.S)
# What makes a name look like a test rather than a word: a name the author marked,
# a snake_case identifier, a path, a dotted name, or a Test-prefixed/suffixed token.
TEST_NAME_RE = re.compile(
    r"`[^`]{3,}`"
    r"|[A-Za-z0-9_.\\/-]*_[A-Za-z0-9_.\\/-]+"
    r"|[A-Za-z0-9_.-]*[/\\][A-Za-z0-9_.\\/-]+"
    r"|[A-Za-z0-9_-]+\.[A-Za-z0-9_.-]+"
    r"|\b[Tt]est[A-Za-z0-9_]*"
    r"|[A-Za-z0-9_]*[Tt]est\b"
)
TEST_FILE_RE = re.compile(
    r"(?:^|/)(?:test_[^/]*\.py|[^/]*_test\.py|[^/]*\.(?:test|spec)\.[cm]?[jt]sx?|test_[^/]*\.dart|[^/]*Test\.php)$"
)
# Where a decision is recorded, in the template's own terms: a file, a delta
# record or a PR comment.
RECORD_RE = re.compile(r"`[^`]*[/\\][^`]*`|[A-Za-z0-9_.-]*[/\\][A-Za-z0-9_./-]+|\bDR-[A-Z0-9-]+|\bcomment\b|\bpull request\b|\bPR\b")

# The template names these answers as ones that do not pass, so they are not
# evidence in a section that asks for evidence.
REJECTED_ANSWERS = {
    "n/a", "n/a.", "na", "n.a.", "tbd", "todo", "see description", "none",
    "no unapproved decisions", "all synthetic", "yes", "no", "-", "...",
}

# A change under these paths is a contract, schema or approval decision. The
# decisions section has to point at where the decision is recorded. Widening this
# list is the fix when it misses a path a legitimate change touches; an exemption
# is not.
CONTRACT_PATHS = ("api-operation-index.json", "backend/database/migrations/", "docs/governance/approvals/")

NO_NEW_TESTS = "no new tests, because"


def normalize_line(line: str) -> str:
    line = LIST_PREFIX_RE.sub("", line).strip()
    line = line.rstrip("|").strip()
    return re.sub(r"\s+", " ", line)


def normalize_block(text: str) -> str:
    text = COMMENT_RE.sub("", text)
    return "\n".join(filter(None, (normalize_line(line) for line in text.splitlines())))


def parse_sections(text: str) -> dict[str, str]:
    """Map each `## heading` to the text under it, keyed by the lowercased heading."""
    sections: dict[str, list[str]] = {}
    current: list[str] | None = None
    for line in COMMENT_RE.sub("", text).splitlines():
        match = SECTION_RE.match(line)
        if match:
            current = []
            sections[re.sub(r"\s+", " ", match.group(1)).strip().lower()] = current
            continue
        if current is not None:
            current.append(line)
    return {heading: "\n".join(lines) for heading, lines in sections.items()}


def template_lines(template: str) -> set[str]:
    """Every line the template itself wrote, so unchanged guidance is not evidence."""
    return {normalize_line(line) for line in COMMENT_RE.sub("", template).splitlines() if normalize_line(line)}


def entries(section: str, guidance: set[str]) -> list[str]:
    """Split a section into its own entries, ignoring lines the template supplied.

    A new list item or table row starts an entry; indented lines and blank lines
    stay with the entry above them, so a bullet with its evidence under it is one
    entry and a table is one entry per row. A table's header and `---` rows
    describe the columns and are not entries.
    """
    found: list[list[str]] = []
    current: list[str] = []
    for line in section.splitlines():
        if not line.strip():
            continue
        if normalize_line(line) in guidance:
            if current:
                found.append(current)
                current = []
            continue
        if TABLE_SEPARATOR_RE.match(line):
            if len(current) == 1 and current[0].lstrip().startswith("|"):
                current = []
            continue
        if LIST_START_RE.match(line) and current:
            found.append(current)
            current = [line]
            continue
        current.append(line)
    if current:
        found.append(current)
    return ["\n".join(entry) for entry in found]


def names_a_test(text: str) -> bool:
    return bool(TEST_NAME_RE.search(text))


def is_runner_line(line: str) -> bool:
    """True when the line opens with a runner's failure marker and names a test."""
    candidates = [LIST_PREFIX_RE.sub("", line).strip()]
    if "|" in line:
        candidates.extend(cell.strip() for cell in line.strip().strip("|").split("|"))
    candidates.extend(match.group(1) for match in re.finditer(r"`([^`]+)`", line))
    for candidate in candidates:
        candidate = candidate.strip().strip("`").strip()
        match = RUNNER_START_RE.match(candidate) or RUNNER_COUNT_RE.match(candidate)
        if match and names_a_test(match.group("rest")):
            return True
    return False


def check_test_proof(section: str, guidance: set[str], changed: list[str]) -> list[str]:
    errors: list[str] = []
    content = normalize_block(section)
    if content.lower().startswith(NO_NEW_TESTS):
        reason = content[len(NO_NEW_TESTS):]
        if not names_a_test(reason):
            errors.append(
                "PR-BODY-007 the Test proof section says there are no new tests but names no test: "
                'write "no new tests, because" and the name of the existing test that fails if this change regresses'
            )
        touched = [path for path in changed if TEST_FILE_RE.search(path)]
        if touched:
            errors.append(
                "PR-BODY-011 the Test proof section says there are no new tests but the diff changes "
                + ", ".join(touched)
                + ": name each changed test with its mutation and its runner line"
            )
        return errors
    for entry in entries(section, guidance):
        if any(is_runner_line(line) for line in entry.splitlines()):
            continue
        first = normalize_line(entry.splitlines()[0])[:90]
        errors.append(
            f"PR-BODY-006 the Test proof entry '{first}' has no runner line naming a test: "
            "start a line, or a table cell, with the runner's own failure output, for example "
            "`FAIL: test_name` or `1 failed` with the test's name beside it"
        )
    return errors


def contract_paths_touched(changed: list[str]) -> list[str]:
    touched = []
    for path in changed:
        if path.rsplit("/", 1)[-1] == "api-operation-index.json" or any(path.startswith(prefix) for prefix in CONTRACT_PATHS):
            touched.append(path)
    return touched


def section_errors(body: str, template: str, suffix: str) -> list[str]:
    template_sections = parse_sections(template)
    if not template_sections:
        return [f"PR-BODY-009{suffix} the template has no '## ' sections, so there is nothing to check the body against"]
    guidance = template_lines(template)
    body_sections = parse_sections(body)
    errors: list[str] = []
    for heading, placeholder in template_sections.items():
        if heading not in body_sections:
            errors.append(f"PR-BODY-002{suffix} the '{heading}' section is missing from the body")
            continue
        section = body_sections[heading]
        own = [normalize_line(line) for line in section.splitlines() if normalize_line(line) and normalize_line(line) not in guidance]
        if not own:
            if normalize_block(section) == normalize_block(placeholder):
                errors.append(f"PR-BODY-004{suffix} the '{heading}' section still holds the template's placeholder text")
            else:
                errors.append(f"PR-BODY-003{suffix} the '{heading}' section is empty")
            continue
        bare = [entry for entry in entries(section, guidance) if normalize_block(entry).lower() in REJECTED_ANSWERS]
        if bare:
            errors.append(
                f"PR-BODY-005{suffix} the '{heading}' section holds the bare answer '{normalize_block(bare[0])}', "
                "which the template says does not pass: give the evidence the section asks for"
            )
    return errors


def data_errors(body: str, changed: list[str], head_sha: str) -> list[str]:
    errors: list[str] = []
    body_sections = parse_sections(body)
    sha = head_sha.strip().lower()
    if sha:
        for heading in ("task and approved scope", "ci result"):
            section = body_sections.get(heading, "")
            if sha not in section.lower():
                errors.append(
                    f"PR-BODY-010 the '{heading}' section does not name the head sha {sha} this check is running on: "
                    "name it, so a body written before the last push cannot pass"
                )
    guidance: set[str] = set()
    decisions = body_sections.get("decisions made without owner approval", "")
    touched = contract_paths_touched(changed)
    if touched and decisions.strip():
        if not any(RECORD_RE.search(entry) for entry in entries(decisions, guidance)):
            errors.append(
                "PR-BODY-008 the diff touches " + ", ".join(touched) + " and the decisions section points at no record: "
                "name the decision and where it is recorded, a file, a delta record or a pull request comment"
            )
    return errors


def check(body: str, changed: list[str], template: str, head_sha: str = "", base_template: str | None = None) -> list[str]:
    if not body.strip():
        return ["PR-BODY-001 the pull request body is empty: fill in every section of .github/pull_request_template.md"]
    errors: list[str] = []
    errors.extend(section_errors(body, template, ""))
    if base_template and base_template.strip() and base_template != template:
        errors.extend(section_errors(body, base_template, " (base template)"))
    errors.extend(data_errors(body, changed, head_sha))
    if "test proof" in parse_sections(body):
        errors.extend(check_test_proof(parse_sections(body)["test proof"], template_lines(template), changed))
    seen: set[str] = set()
    unique = []
    for error in errors:
        if error not in seen:
            seen.add(error)
            unique.append(error)
    return unique


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--body-file", required=True)
    parser.add_argument("--changed-files-file", required=True)
    parser.add_argument("--head-sha", required=True)
    parser.add_argument("--template", default=str(TEMPLATE))
    parser.add_argument("--base-template", default=None)
    args = parser.parse_args(argv)
    body = Path(args.body_file).read_text(encoding="utf-8")
    changed = [line.strip() for line in Path(args.changed_files_file).read_text(encoding="utf-8").splitlines() if line.strip()]
    template = Path(args.template).read_text(encoding="utf-8")
    base_template = Path(args.base_template).read_text(encoding="utf-8") if args.base_template else None
    errors = check(body, changed, template, args.head_sha, base_template)
    if errors:
        print("The pull request body does not meet .github/pull_request_template.md:", file=sys.stderr)
        for error in errors:
            print(f"  {error}", file=sys.stderr)
        return 1
    print("The pull request body meets .github/pull_request_template.md.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
