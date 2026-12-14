"""Check a pull request body against `.github/pull_request_template.md`.

The template says what a reviewable pull request has to contain. This turns the
parts of a sentence a program can decide into a gate, so a body that skipped a
section, pasted the template back, wrote a mutation with no runner output, or
claimed no decisions while touching a contract path fails CI instead of reaching
a reviewer.

Most rules are keyed to data the workflow already holds, not to the author's
prose: the head sha from the event payload, the changed-file list, the template
read at the base commit and at the head, and the tree itself.

The test-proof rule resolves the name in a runner line against the tests that
exist in the checkout. That closes the gap where a plausible-looking name proved
nothing, and it has an honest ceiling: it proves the test exists, not that it
covers the diff. Whether the named test exercises the change stays the
reviewer's job, and no body check can take it.

The grammar covers the runners this repository uses: unittest (`FAIL: name`,
`ERROR: name`), pytest, vitest and jest (`FAIL path > name`, `x name`, `N failed`
with the file or the test's name), flutter test and gotest (`--- FAIL: Name`),
and PHPUnit's failure list (`1) Tests\\X::test_y`). A runner that prints
something else needs its own branch here, not a looser name rule.

Why the template is read twice: the body is checked against the template at the
base commit and at the head, and both have to pass. A head-only read lets a pull
request rename or delete the section it does not want to fill. The cost is that
the template can then only grow: adding a section takes effect in its own pull
request, and deleting or renaming one fails until a separate pull request has
removed it from the base.

What it does not decide: whether a sentence is true. It decides that the sha is
the one being built, that a section carries something other than the template's
own words, that a test-proof entry shows a runner line naming a test that exists,
and that a diff touching a contract path points at a record.

Rule ids:
  PR-BODY-001 the body is empty
  PR-BODY-002 a template section is missing
  PR-BODY-003 a template section is empty
  PR-BODY-004 a section still holds the template's placeholder text
  PR-BODY-005 a section or one of its entries is a bare answer the template rejects
  PR-BODY-006 a test-proof entry has no runner line naming a test, and does not state NOT RUN
               against a CI check that exists (the template's own state for a backend test that
               cannot run locally)
  PR-BODY-007 the "no new tests" reason names no test
  PR-BODY-008 the diff touches a contract path and the decisions section points at no record
  PR-BODY-009 the template has no sections to check against
  PR-BODY-010 the body does not name the head sha being built
  PR-BODY-011 the diff changes a test file and the test proof says there are no new tests
  PR-BODY-012 a runner line names a test or a path that does not exist in the tree
  PR-BODY-013 the executed validation section gives no command with a result
"""
from __future__ import annotations

import argparse
import os
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
TEMPLATE = ROOT / ".github" / "pull_request_template.md"

SECTION_RE = re.compile(r"^##\s+(.+?)\s*$")
COMMENT_RE = re.compile(r"<!--.*?-->", re.S)
LIST_START_RE = re.compile(r"^(?:[-*+]\s+|\d+[.)]\s+|\|)")
RUNNER_PREFIX_RE = re.compile(r"^\s*(?:[-*+]\s+)?")
LIST_PREFIX_RE = re.compile(r"^\s*(?:[-*+]\s+|\d+[.)]\s+|\|\s*)")
TABLE_SEPARATOR_RE = re.compile(r"^\s*\|(?:\s*:?-{2,}:?\s*\|)+\s*$")

# A runner's own failing line opens with the marker and carries the test next to
# it. The marker has to start the line, or the cell of a table, so "the earlier
# draft failed to import x" is prose and not evidence.
RUNNER_START_RE = re.compile(
    r"^(?:---\s*)?(?:(?:FAIL|FAILED|ERROR|not ok)\b|[\u2717\u00d7])[:.]?\s*(?P<rest>.*)$",
    re.I | re.S,
)
RUNNER_COUNT_RE = re.compile(r"^\d+\s+failed\b(?P<rest>.*)$", re.I | re.S)
RUNNER_LIST_RE = re.compile(r"^\d+\)\s+(?P<rest>.*)$", re.S)
# What makes a token look like a test name: a name the author marked, a
# snake_case identifier, a path, a dotted name, or a Test-prefixed/suffixed token.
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
SKIP_DIRS = {".git", "node_modules", "vendor", "build", "dist", "coverage", ".dart_tool", ".venv", "__pycache__", ".architecture-runs"}
SHA_RE = re.compile(r"^[0-9a-f]{40}$")

TEST_INDEX_CACHE: dict[str, tuple[set[str], set[str], list[str]]] = {}
CHECK_NAMES_CACHE: dict[str, list[str]] = {}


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


def workflow_check_names(root: Path) -> list[str]:
    """The names the workflows give their checks, so a NOT RUN entry can name a real one."""
    key = str(root)
    if key in CHECK_NAMES_CACHE:
        return CHECK_NAMES_CACHE[key]
    names: list[str] = []
    for workflow in sorted((root / ".github" / "workflows").glob("*.y*ml")):
        # Job names only. A step's "name:" and an upload-artifact input are not checks, and a
        # rule that accepted them would let "NOT RUN: see local-start" stand as evidence.
        jobs = workflow.read_text(encoding="utf-8", errors="ignore").split("\njobs:", 1)
        if len(jobs) < 2:
            continue
        current: str | None = None
        labelled = False
        for line in jobs[1].splitlines():
            job = re.match(r"^  ([A-Za-z0-9_-]+):\s*$", line)
            if job:
                # A job with no name of its own reports its id as the check, so the id is the name then.
                if current and not labelled:
                    names.append(current)
                current, labelled = job.group(1), False
                continue
            label = re.match(r"^    name:\s*(.+?)\s*$", line)
            if label and current:
                # A matrix job's name carries "${{ matrix.label }}"; the check GitHub reports has the
                # label in its place, so the name an author can copy is the part before it.
                name = re.sub(r"\$\{\{.*?\}\}", "", label.group(1)).strip().rstrip("-").strip()
                if name:
                    names.append(name)
                    labelled = True
        if current and not labelled:
            names.append(current)
    CHECK_NAMES_CACHE[key] = names
    return names


def not_run_against_a_real_check(entry: str, check_names: list[str]) -> bool:
    """The template's own state: a backend test that could not run locally, with CI as its evidence."""
    lowered = entry.lower()
    return "not run" in lowered and any(name.lower() in lowered for name in check_names)


def names_a_test(text: str) -> bool:
    return bool(TEST_NAME_RE.search(text))


def test_index(root: Path) -> tuple[set[str], set[str], list[str]]:
    """Every test name and test file path in the tree, so a runner line can resolve."""
    key = str(root)
    if key in TEST_INDEX_CACHE:
        return TEST_INDEX_CACHE[key]
    names: set[str] = set()
    paths: set[str] = set()
    descriptions: list[str] = []
    for directory, subdirectories, files in os.walk(root):
        subdirectories[:] = [name for name in subdirectories if name not in SKIP_DIRS]
        for filename in files:
            full = Path(directory) / filename
            relative = full.relative_to(root).as_posix()
            if not TEST_FILE_RE.search(relative):
                continue
            paths.add(relative)
            names.add(filename)
            try:
                text = full.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                continue
            # Only test-shaped names go in. A file that writes "class the stylesheet"
            # would otherwise index "the", and a runner line containing a stopword
            # would then resolve against nothing at all.
            captured = re.findall(r"\b(?:def|function|fun|void)\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(", text)
            captured += re.findall(r"\b(?:class|module)\s+([A-Za-z_][A-Za-z0-9_]*)", text)
            names.update(name for name in captured if "_" in name or any(character.isupper() for character in name))
            descriptions.extend(re.findall(r"\b(?:it|test|testWidgets|describe|group)\s*\(\s*[\"'`]([^\"'`]{12,})[\"'`]", text))
    index = ({name.lower() for name in names}, paths, descriptions)
    TEST_INDEX_CACHE[key] = index
    return index


def resolves_against_the_tree(line: str, index: tuple[set[str], set[str], list[str]]) -> bool:
    names, paths, descriptions = index
    tokens = re.findall(r"`([^`]+)`", line) + re.findall(r"[A-Za-z0-9_./\\-]+", line)
    for token in tokens:
        token = token.strip().strip("`'\"")
        if not token:
            continue
        if token.lower() in names:
            return True
        if ("/" in token or "." in token) and any(path == token or path.endswith("/" + token) for path in paths):
            return True
    lowered = line.lower()
    return any(description.lower() in lowered for description in descriptions)


def runner_paths(rest: str) -> list[str]:
    """The test-file paths a runner line names, which have to exist in the tree."""
    return [token for token in re.findall(r"[A-Za-z0-9_./\\-]+", rest) if TEST_FILE_RE.search(token)]


def runner_line_resolves(rest: str, index: tuple[set[str], set[str], list[str]]) -> bool:
    _, paths, _ = index
    for token in runner_paths(rest):
        if not any(path == token or path.endswith("/" + token) for path in paths):
            return False
    return resolves_against_the_tree(rest, index)


def runner_rest(line: str) -> str | None:
    """The text after a runner's failure marker, when the line opens with one."""
    candidates = [RUNNER_PREFIX_RE.sub("", line).strip()]
    if "|" in line:
        candidates.extend(cell.strip() for cell in line.strip().strip("|").split("|"))
    candidates.extend(match.group(1) for match in re.finditer(r"`([^`]+)`", line))
    for candidate in candidates:
        candidate = candidate.strip().strip("`").strip()
        match = RUNNER_START_RE.match(candidate) or RUNNER_COUNT_RE.match(candidate) or RUNNER_LIST_RE.match(candidate)
        if match:
            return match.group("rest")
    return None


def check_test_proof(
    section: str,
    guidance: set[str],
    changed: list[str],
    index: tuple[set[str], set[str], list[str]],
    check_names: list[str],
) -> list[str]:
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
        lines = entry.splitlines()
        first = normalize_line(lines[0])[:90]
        rests = [rest for rest in (runner_rest(line) for line in lines) if rest is not None]
        if any(names_a_test(rest) and runner_line_resolves(rest, index) for rest in rests):
            continue
        # The template replaces only the runner line for a test that cannot run locally: the test's
        # name and its mutation are still required, so the name has to resolve like any other.
        if not_run_against_a_real_check(entry, check_names):
            if names_a_test(entry) and resolves_against_the_tree(entry, index):
                continue
            errors.append(
                f"PR-BODY-012 the NOT RUN entry '{first}' names no test that exists in the tree: "
                "name the test and the CI check that runs it"
            )
            continue
        if any(names_a_test(rest) for rest in rests):
            errors.append(
                f"PR-BODY-012 the Test proof entry '{first}' names a test that does not exist in the tree: "
                "paste the runner's own line for a test this checkout has"
            )
        else:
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
            continue
        if heading == "executed validation" and not suffix:
            ran = [entry for entry in entries(section, guidance) if re.search(r"`[^`]+`", entry) and re.search(r"\d", entry)]
            if not ran:
                errors.append(
                    "PR-BODY-013 the 'executed validation' section gives no command with a result: "
                    "put the command in backticks and its number beside it, for example `npm test` 74 passed"
                )
    return errors


def data_errors(body: str, changed: list[str], head_sha: str, template: str) -> list[str]:
    errors: list[str] = []
    body_sections = parse_sections(body)
    sha = head_sha.strip().lower()
    if not SHA_RE.match(sha):
        errors.append(f"PR-BODY-010 the head sha passed to this check is '{head_sha}', not a full 40-character sha: the workflow must pass the sha it is building")
    else:
        for heading in ("task and approved scope", "ci result"):
            section = body_sections.get(heading, "")
            if sha not in section.lower():
                errors.append(
                    f"PR-BODY-010 the '{heading}' section does not name the head sha {sha} this check is running on: "
                    "name it, so a body written before the last push cannot pass"
                )
    decisions = body_sections.get("decisions made without owner approval", "")
    touched = contract_paths_touched(changed)
    if touched and decisions.strip():
        if not any(RECORD_RE.search(entry) for entry in entries(decisions, template_lines(template))):
            errors.append(
                "PR-BODY-008 the diff touches " + ", ".join(touched) + " and the decisions section points at no record: "
                "name the decision and where it is recorded, a file, a delta record or a pull request comment"
            )
    return errors


def check(
    body: str,
    changed: list[str],
    template: str,
    head_sha: str = "",
    base_template: str | None = None,
    repo_root: Path | None = None,
) -> list[str]:
    if not body.strip():
        return ["PR-BODY-001 the pull request body is empty: fill in every section of .github/pull_request_template.md"]
    errors: list[str] = []
    errors.extend(section_errors(body, template, ""))
    if base_template and base_template.strip() and base_template != template:
        errors.extend(section_errors(body, base_template, " (base template)"))
    errors.extend(data_errors(body, changed, head_sha, template))
    body_sections = parse_sections(body)
    if "test proof" in body_sections:
        root = repo_root or ROOT
        errors.extend(check_test_proof(
            body_sections["test proof"], template_lines(template), changed, test_index(root), workflow_check_names(root),
        ))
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
    parser.add_argument("--repo-root", default=str(ROOT))
    args = parser.parse_args(argv)
    body = Path(args.body_file).read_text(encoding="utf-8")
    changed = [line.strip() for line in Path(args.changed_files_file).read_text(encoding="utf-8").splitlines() if line.strip()]
    template = Path(args.template).read_text(encoding="utf-8")
    base_template = Path(args.base_template).read_text(encoding="utf-8") if args.base_template else None
    errors = check(body, changed, template, args.head_sha, base_template, Path(args.repo_root))
    if errors:
        print("The pull request body does not meet .github/pull_request_template.md:", file=sys.stderr)
        for error in errors:
            print(f"  {error}", file=sys.stderr)
        return 1
    print("The pull request body meets .github/pull_request_template.md.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
