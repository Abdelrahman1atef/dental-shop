"""Fail when a workflow's path filter and `docs/development/CI_TRIGGER_PATHS.md` disagree.

A workflow that fires on no path a branch touches never starts, and a pull request can then sit with no
checks while its author waits for a result that will not arrive. The page says which workflow each kind of
change starts; this test keeps the page honest, so a filter edited in one place cannot leave the other
telling an agent to wait for a run that is never going to come.

Two rules about what this check is allowed to do:

- It reads the `on:` block with PyYAML, which `scripts/architecture/requirements.txt` already pins and the
  meta job installs. A workflow it cannot read is a failure that names the file, never a pass: a guard that
  goes quiet on an unfamiliar shape is worse than no guard, because it reads as green.
- It does not check `ci.yml`. That file belongs to the user's own machine agent, so a drift in it is his to
  fix and not a reason for this repository's checks to block his pushes. The page says so, and this test
  leaves the file alone rather than asserting anything about it.
"""
import unittest
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
WORKFLOWS = ROOT / ".github" / "workflows"
DOC = ROOT / "docs" / "development" / "CI_TRIGGER_PATHS.md"
EVENTS = ("push", "pull_request")

# Files this check does not describe, with the reason the page gives for leaving them out.
NOT_OURS = {"ci.yml": "the user's own machine agent"}


def triggers(
    text: str, name: str = "workflow"
) -> dict[str, tuple[list[str] | None, list[str] | None, list[str] | None]]:
    """What each event fires on: `(branches, paths, paths_ignore)`.

    Exactly one of `paths` and `paths_ignore` is ever set - GitHub refuses both keys on one event - and both
    `None` means the event carries no path filter at all, which is "every change".
    """
    try:
        document = yaml.safe_load(text)
    except yaml.YAMLError as failure:
        raise AssertionError(f"{name}: this check cannot read the workflow's YAML: {failure}") from failure
    if not isinstance(document, dict):
        raise AssertionError(f"{name}: the workflow is not a mapping at the top level")
    # PyYAML reads the bare key `on` as the boolean True under YAML 1.1.
    block = document["on"] if "on" in document else document.get(True)
    if block is None:
        raise AssertionError(f"{name}: no `on:` block, so this check cannot tell when it fires")
    if isinstance(block, str):
        return {block: (None, None, None)} if block in EVENTS else {}
    if isinstance(block, list):
        return {event: (None, None, None) for event in block if event in EVENTS}
    if not isinstance(block, dict):
        raise AssertionError(f"{name}: the `on:` block is a {type(block).__name__}, which this check cannot read")

    out: dict[str, tuple[list[str] | None, list[str] | None, list[str] | None]] = {}
    for event, settings in block.items():
        if event not in EVENTS:
            continue
        if settings is None:
            out[event] = (None, None, None)
            continue
        if not isinstance(settings, dict):
            raise AssertionError(f"{name}: `{event}` is a {type(settings).__name__}, which this check cannot read")
        # `branches-ignore` is still unreadable: no workflow here uses it, and a shape this check guesses at is
        # how a page ends up telling an agent a run will happen when it will not.
        if "branches-ignore" in settings:
            raise AssertionError(f"{name}: `{event}.branches-ignore` is an ignore list, which this check cannot read")
        # GitHub refuses both keys on one event, and a reader that picked one would be reporting a filter the
        # event does not have.
        if "paths" in settings and "paths-ignore" in settings:
            raise AssertionError(f"{name}: `{event}` carries both `paths` and `paths-ignore`, which GitHub refuses")
        branches = settings.get("branches")
        if branches is not None and not (
            isinstance(branches, list) and all(isinstance(branch, str) for branch in branches)
        ):
            raise AssertionError(f"{name}: `{event}.branches` is not a list of strings")
        # `paths-ignore` alone means "every change except these". It is read rather than refused because this
        # repository now uses it, and because reading it as "every change" is the shape that passes while the
        # page says the opposite of the truth.
        ignored = settings.get("paths-ignore")
        if ignored is not None:
            if not (isinstance(ignored, list) and all(isinstance(path, str) for path in ignored)):
                raise AssertionError(f"{name}: `{event}.paths-ignore` is not a list of strings")
            out[event] = (branches, None, ignored)
            continue
        paths = settings.get("paths")
        if paths is None:
            out[event] = (branches, None, None)
        elif isinstance(paths, list) and all(isinstance(path, str) for path in paths):
            out[event] = (branches, paths, None)
        else:
            raise AssertionError(f"{name}: `{event}.paths` is not a list of strings")
    return out


EVERY_CHANGE_EXCEPT = "every change except"


def doc_rows(
    text: str,
) -> dict[tuple[str, str], tuple[list[str] | None, list[str] | None, list[str] | None, int]]:
    """The table: `(workflow, event)` to its branches, its paths, its ignore list and the line it sits on.

    `every branch` and `every change` read as `None`, which is what the workflow says when it carries no
    `branches` or no path key at all. `every change except `a`, `b`` is the page's way of writing a
    `paths-ignore` list, so the two shapes cannot be confused for one another.
    """
    rows: dict[tuple[str, str], tuple[list[str] | None, list[str] | None, list[str] | None, int]] = {}
    for number, line in enumerate(text.splitlines(), start=1):
        if not line.startswith("|"):
            continue
        cells = [cell.strip() for cell in line.strip().strip("|").split("|")]
        if len(cells) != 4 or not cells[0].endswith(".yml") or cells[1] not in EVENTS:
            continue
        workflow, event, branches, paths = cells
        if paths == "every change":
            kept, ignored = None, None
        elif paths.lower().startswith(EVERY_CHANGE_EXCEPT):
            kept, ignored = None, _code(paths[len(EVERY_CHANGE_EXCEPT) :])
        else:
            kept, ignored = _code(paths), None
        rows[(workflow, event)] = (
            None if branches == "every branch" else _code(branches),
            kept,
            ignored,
            number,
        )
    return rows


def _code(cell: str) -> list[str]:
    out, rest = [], cell
    while "`" in rest:
        _, rest = rest.split("`", 1)
        if "`" not in rest:
            break
        value, rest = rest.split("`", 1)
        out.append(value)
    return out


def workflow_files() -> list[Path]:
    return sorted(WORKFLOWS.glob("*.yml"))


def checked_files(paths: list[Path] | None = None) -> list[Path]:
    """The workflows this check holds to the page. `paths` is for the test that pins the exclusion itself."""
    return [path for path in (workflow_files() if paths is None else paths) if path.name not in NOT_OURS]


def _covers(pattern: str, path: str) -> bool:
    """Whether a GitHub path filter matches a file, with GitHub's glob meaning rather than `fnmatch`'s.

    `*` does not cross a `/` and `**` does, which is the difference that matters here: under `fnmatch`,
    `**/AGENTS.md` and `AGENTS.md` both match every file in the tree, and a check built on it would pass on a
    filter that covers nothing it claims to.
    """
    import re

    out = ""
    index = 0
    while index < len(pattern):
        if pattern.startswith("**/", index):
            out += "(?:.*/)?"
            index += 3
        elif pattern.startswith("**", index):
            out += ".*"
            index += 2
        elif pattern[index] == "*":
            out += "[^/]*"
            index += 1
        else:
            out += re.escape(pattern[index])
            index += 1
    return re.fullmatch(out, path) is not None


class InstructionTriggerTests(unittest.TestCase):
    """The meta gate fires on every instruction file the matrix is generated from.

    `test_ci_trigger_paths` above compares the workflow with the page, and the page with the workflow - so the two
    can agree with each other while both disagree with the inventory. That is how `admin-web/AGENTS.md` went
    uncovered for two merges (#253): the list was right about itself and wrong about the world.

    This reads the inventory itself. `instruction_sources()` is what `source_matrix.py` walks to build the matrix,
    so every file it returns is a file whose change should re-run the gate; a filter that misses one is a gate that
    silently does not fire, which reads exactly like a green run (#262).
    """

    def test_every_instruction_source_is_covered_by_the_meta_gate(self):
        from scripts.architecture.source_inventory import instruction_sources

        sources = instruction_sources(ROOT)
        # A scan that walks nothing passes. The four scoped AGENTS files are always present in this tree, so naming
        # one is the assertion that the walk ran rather than that it found nothing to complain about.
        self.assertIn("admin-web/AGENTS.md", sources, "the inventory returned no scoped instructions")
        self.assertGreater(len(sources), 100, "the inventory is 112 sources; a walk that finds fewer did not run")

        workflow = (WORKFLOWS / "ci-meta.yml").read_text(encoding="utf-8")
        fired_on = triggers(workflow, "ci-meta.yml")
        for event in EVENTS:
            paths = fired_on.get(event, (None, None))[1]
            self.assertIsNotNone(paths, f"ci-meta.yml fires on `{event}` with no path filter")
            uncovered = [source for source in sources if not any(_covers(p, source) for p in paths)]
            self.assertEqual(
                uncovered,
                [],
                f"ci-meta.yml does not fire on `{event}` for these instruction files, so a change to one of them "
                "would land without the matrix gate: " + ", ".join(uncovered[:10]),
            )


class TriggerPathTests(unittest.TestCase):
    def test_every_workflow_is_named_on_the_page(self):
        page = DOC.read_text(encoding="utf-8")
        missing = [path.name for path in workflow_files() if path.name not in page]
        self.assertEqual(missing, [], "a workflow no line of the page mentions, including the one it excludes")

    def test_every_filtered_event_has_a_row_with_the_same_branches_and_paths(self):
        rows = doc_rows(DOC.read_text(encoding="utf-8"))
        for path in checked_files():
            for event, (branches, paths, ignored) in triggers(path.read_text(encoding="utf-8"), path.name).items():
                with self.subTest(workflow=path.name, event=event):
                    self.assertIn(
                        (path.name, event),
                        rows,
                        f"{path.name} fires on `{event}` and {DOC.name} has no row for it",
                    )
                    recorded_branches, recorded_paths, recorded_ignored, line = rows[(path.name, event)]
                    self.assertEqual(
                        recorded_paths,
                        paths,
                        f"{path.name} fires on different paths from the row at {DOC.name}:{line}; "
                        "update that row to match the workflow",
                    )
                    self.assertEqual(
                        recorded_ignored,
                        ignored,
                        f"{path.name} ignores different paths from the row at {DOC.name}:{line}; "
                        "update that row to match the workflow",
                    )
                    self.assertEqual(
                        recorded_branches,
                        branches,
                        f"{path.name} fires on different branches from the row at {DOC.name}:{line}; "
                        "update that row to match the workflow",
                    )

    def test_no_row_describes_a_workflow_or_event_that_does_not_exist(self):
        rows = doc_rows(DOC.read_text(encoding="utf-8"))
        for (workflow, event), (_, _, _, line) in rows.items():
            path = WORKFLOWS / workflow
            self.assertTrue(path.exists(), f"{DOC.name}:{line} describes {workflow}, which is not in .github/workflows")
            self.assertIn(
                event,
                triggers(path.read_text(encoding="utf-8"), workflow),
                f"{DOC.name}:{line} gives {workflow} a `{event}` trigger it does not have",
            )

    def test_the_machine_agents_file_is_left_alone(self):
        # Its filters are not ours to hold still, so this check must not assert anything about them. Pinned with a
        # list that carries ci.yml, because while the repository has no such file the real glob cannot show that the
        # exclusion works: `assertNotIn` over a list it was never in passes whether the rule exists or not.
        kept = checked_files([Path("ci.yml"), Path("ci-backend.yml")])
        self.assertEqual([path.name for path in kept], ["ci-backend.yml"])
        self.assertIn("ci.yml", NOT_OURS)
        self.assertIn(NOT_OURS["ci.yml"], DOC.read_text(encoding="utf-8"))

    def test_an_event_with_no_filter_is_read_as_no_filter(self):
        text = "on:\n  pull_request:\n  push:\n    paths:\n      - 'backend/**'\n"
        self.assertEqual(triggers(text), {"pull_request": (None, None, None), "push": (None, ["backend/**"], None)})

    def test_a_nested_key_before_paths_does_not_swallow_them(self):
        text = "on:\n  push:\n    branches: [main]\n    paths:\n      - 'scripts/**'\n      - '.github/workflows/x.yml'\n"
        self.assertEqual(triggers(text), {"push": (["main"], ["scripts/**", ".github/workflows/x.yml"], None)})

    def test_an_event_the_page_does_not_cover_is_not_invented(self):
        text = "on:\n  workflow_dispatch:\n    inputs:\n      scope:\n        type: choice\n"
        self.assertEqual(triggers(text), {})

    def test_an_ignore_list_is_read_as_every_change_except_those_paths(self):
        # `paths-ignore` alone is "every change except these" (2026-12-16). It is read, not refused, because a
        # workflow here now carries one - and because reading it as "every change" is how a page ends up
        # telling an agent a workflow will fire when it will not.
        text = "on:\n  pull_request:\n    paths-ignore:\n      - '**.md'\n      - 'docs/**'\n"
        self.assertEqual(triggers(text), {"pull_request": (None, None, ["**.md", "docs/**"])})

    def test_branches_ignore_still_fails_instead_of_reading_as_unfiltered(self):
        text = "on:\n  push:\n    branches-ignore:\n      - 'release/**'\n    paths:\n      - 'backend/**'\n"
        with self.assertRaises(AssertionError) as failure:
            triggers(text, "probe.yml")
        self.assertIn("`push.branches-ignore`", str(failure.exception))
        self.assertIn("cannot read", str(failure.exception))

    def test_both_path_keys_on_one_event_fails(self):
        # GitHub refuses the pair, so a reader that picked one would be describing a filter the event does not
        # have. The page would then agree with the reader and disagree with the event.
        text = "on:\n  push:\n    paths: ['backend/**']\n    paths-ignore: ['docs/**']\n"
        with self.assertRaises(AssertionError) as failure:
            triggers(text, "probe.yml")
        self.assertIn("both `paths` and `paths-ignore`", str(failure.exception))

    def test_the_page_writes_an_ignore_list_as_every_change_except(self):
        page = "| x.yml | pull_request | every branch | every change except `**.md`, `docs/**` |\n"
        row = doc_rows(page)[("x.yml", "pull_request")]
        self.assertEqual(row[:3], (None, None, ["**.md", "docs/**"]))
        # `every change` and `every change except ...` must not collapse into the same row, or a workflow that
        # ignores documentation and a workflow that ignores nothing would both satisfy the page.
        plain = doc_rows("| x.yml | pull_request | every branch | every change |\n")[("x.yml", "pull_request")]
        self.assertEqual(plain[:3], (None, None, None))
        self.assertNotEqual(row[:3], plain[:3])

    def test_a_shape_this_check_cannot_read_fails_instead_of_passing(self):
        for text, expected in (
            ("on: 5\n", "which this check cannot read"),
            ("on:\n  push: 5\n", "`push` is a int"),
            ("on:\n  push:\n    paths: backend/**\n", "is not a list of strings"),
            ("name: x\n", "no `on:` block"),
            ("- a\n- b\n", "not a mapping"),
            ("on:\n  push:\n    paths: ['a',\n", "cannot read the workflow's YAML"),
        ):
            with self.subTest(text=text):
                with self.assertRaises(AssertionError) as failure:
                    triggers(text, "probe.yml")
                self.assertIn(expected, str(failure.exception))


if __name__ == "__main__":
    unittest.main()
