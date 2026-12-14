"""Check a pull request body against `.github/pull_request_template.md`.

The template says what a reviewable pull request has to contain. This turns the
parts of that sentence a program can decide into a gate, so a body that skipped a
section, pasted the template back, wrote a mutation with no runner output, or
claimed "changed none" while touching a contract path fails CI instead of reaching
a reviewer. The template is read at run time: an edit to it changes the gate with
no second edit here.

What it decides, and what it does not: it cannot tell whether a sentence is true.
It decides that each section carries something other than the template's own
words, that every test-proof entry shows the runner failing a named test, and
that a diff touching a contract path does not also claim no decisions were made.

Rule ids:
  PR-BODY-001 the body is empty
  PR-BODY-002 a template section is missing
  PR-BODY-003 a template section is empty
  PR-BODY-004 a section still holds the template's placeholder text
  PR-BODY-005 a section is a bare answer the template says does not pass
  PR-BODY-006 a test-proof entry has no runner line naming a test
  PR-BODY-007 the "no new tests" reason names no test
  PR-BODY-008 the diff touches a contract path and the decisions section says none
  PR-BODY-009 the template has no sections to check against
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

# A runner's own failing line names the test it failed. These are the markers the
# runners in this repository print: unittest `FAIL: name`, vitest/jest `FAIL path >
# name` and `1 failed`, flutter/gotest `--- FAIL: name`, and the `x`/`not ok` forms.
FAILURE_MARKERS = ("fail:", "failed", "fail ", "--- fail", "not ok", "\u2717", "\u00d7")
TEST_TOKEN_RE = re.compile(r"[A-Za-z0-9_./\\-]*(?:test|spec)[A-Za-z0-9_./\\-]*", re.I)
BACKTICK_RE = re.compile(r"`([^`]{3,})`")

# The template names these answers as ones that do not pass, so they are not
# evidence in a section that asks for evidence.
REJECTED_ANSWERS = {
    "n/a", "n/a.", "na", "n.a.", "tbd", "todo", "see description", "none",
    "no unapproved decisions", "all synthetic", "yes", "no", "-", "...",
}

# A change under these paths is a contract, schema or approval decision. The
# decisions section has to say what the decision was, so it cannot also say the
# author changed none of them. Widening this list is the fix when it misses a
# path a legitimate change touches; an exemption is not.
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
    entry and a table is one entry per row.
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
            # A table's header row and its --- row describe the columns; they are
            # not an entry and asking them for a runner line would fail every table.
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
    return bool(BACKTICK_RE.search(text) or TEST_TOKEN_RE.search(text))


def is_runner_line(line: str) -> bool:
    low = line.lower()
    return any(marker in low for marker in FAILURE_MARKERS) and names_a_test(line)


def check_test_proof(section: str, guidance: set[str]) -> list[str]:
    errors: list[str] = []
    content = normalize_block(section)
    if content.lower().startswith(NO_NEW_TESTS):
        reason = content[len(NO_NEW_TESTS):]
        if not names_a_test(reason):
            errors.append(
                "PR-BODY-007 the Test proof section says there are no new tests but names no test: "
                'write "no new tests, because" and the name of the existing test that fails if this change regresses'
            )
        return errors
    for entry in entries(section, guidance):
        if any(is_runner_line(line) for line in entry.splitlines()):
            continue
        first = normalize_line(entry.splitlines()[0])[:90]
        errors.append(
            f"PR-BODY-006 the Test proof entry '{first}' has no runner line naming a test: "
            "add the runner's own failing output line, for example `FAIL: test name` or `1 failed` with the test's name"
        )
    return errors


def contract_paths_touched(changed: list[str]) -> list[str]:
    touched = []
    for path in changed:
        if path.rsplit("/", 1)[-1] == "api-operation-index.json" or any(path.startswith(prefix) for prefix in CONTRACT_PATHS):
            touched.append(path)
    return touched


def check(body: str, changed: list[str], template: str) -> list[str]:
    if not body.strip():
        return ["PR-BODY-001 the pull request body is empty: fill in every section of .github/pull_request_template.md"]
    template_sections = parse_sections(template)
    if not template_sections:
        return ["PR-BODY-009 .github/pull_request_template.md has no '## ' sections, so there is nothing to check the body against"]
    guidance = template_lines(template)
    body_sections = parse_sections(body)
    errors: list[str] = []
    for heading, placeholder in template_sections.items():
        if heading not in body_sections:
            errors.append(f"PR-BODY-002 the '{heading}' section is missing from the body")
            continue
        section = body_sections[heading]
        own = [normalize_line(line) for line in section.splitlines() if normalize_line(line) and normalize_line(line) not in guidance]
        if not own:
            if normalize_block(section) == normalize_block(placeholder):
                errors.append(f"PR-BODY-004 the '{heading}' section still holds the template's placeholder text")
            else:
                errors.append(f"PR-BODY-003 the '{heading}' section is empty")
            continue
        answer = normalize_block(section).lower()
        if answer in REJECTED_ANSWERS:
            errors.append(
                f"PR-BODY-005 the '{heading}' section is '{answer}', which the template says does not pass: "
                "give the evidence the section asks for"
            )
            continue
        if heading == "test proof":
            errors.extend(check_test_proof(section, guidance))
        if heading == "decisions made without owner approval":
            touched = contract_paths_touched(changed)
            if touched and "changed none" in answer:
                errors.append(
                    "PR-BODY-008 the diff touches " + ", ".join(touched) + " and the decisions section says "
                    "'changed none': list the decision and where it is recorded, or drop the change"
                )
    return errors


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--body-file", required=True)
    parser.add_argument("--changed-files-file", required=True)
    parser.add_argument("--template", default=str(TEMPLATE))
    args = parser.parse_args(argv)
    body = Path(args.body_file).read_text(encoding="utf-8")
    changed = [line.strip() for line in Path(args.changed_files_file).read_text(encoding="utf-8").splitlines() if line.strip()]
    template = Path(args.template).read_text(encoding="utf-8")
    errors = check(body, changed, template)
    if errors:
        print("The pull request body does not meet .github/pull_request_template.md:", file=sys.stderr)
        for error in errors:
            print(f"  {error}", file=sys.stderr)
        return 1
    print("The pull request body meets .github/pull_request_template.md.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
