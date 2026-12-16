"""Fail when a workflow reads `${{ env.X }}` and nothing defines `X` where it is read.

`main-smoke.yml` shipped a `mysql` job whose "Set up PHP" step passed `php-version: ${{ env.PHP_VERSION }}` and
`extensions: ${{ env.PHP_EXTENSIONS }}` while the file defined neither, because the file they were copied from,
`ci-backend.yml`, defines both at workflow level. An undefined name in that context is not an error in Actions; it
substitutes the empty string, so `setup-php` was handed no version and no extension list. `backend/composer.json`
requires `ext-bcmath`, `ext-mbstring`, `ext-pdo_mysql` and `ext-gd`, so the job would have died in `composer install`
before a single test ran - on the one workflow a pull request cannot exercise, which is why nothing caught it.

Two rules about what this check is allowed to do:

- It resolves a name the way Actions does, against the workflow `env:`, then the job `env:`, then the `env:` of any
  step in that job. A name written to `$GITHUB_ENV` by an earlier step is deliberately not accepted: that value
  reaches the shell as `$X`, not the `env` context, so a `${{ env.X }}` over it is empty too.
- A workflow PyYAML cannot read is a failure that names the file, never a pass. A guard that goes quiet on an
  unfamiliar shape reads as green, which is worse than no guard.
"""
import re
import unittest
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
WORKFLOWS = ROOT / ".github" / "workflows"

REFERENCE = re.compile(r"\$\{\{\s*env\.([A-Za-z_][A-Za-z0-9_]*)\s*\}\}")


def strings(node):
    """Every string inside a parsed YAML node, keys included."""
    if isinstance(node, str):
        yield node
    elif isinstance(node, dict):
        for key, value in node.items():
            yield from strings(key)
            yield from strings(value)
    elif isinstance(node, list):
        for value in node:
            yield from strings(value)


def names(node) -> set[str]:
    return set((node or {}).keys()) if isinstance(node, dict) else set()


def unresolved(text: str) -> list[tuple[str, str]]:
    """`(job, name)` for every `env.NAME` read in a job that nothing in scope defines."""
    document = yaml.safe_load(text)
    if not isinstance(document, dict):
        raise ValueError("workflow root is not a mapping")
    workflow_env = names(document.get("env"))
    found: list[tuple[str, str]] = []
    for job_name, job in (document.get("jobs") or {}).items():
        if not isinstance(job, dict):
            raise ValueError(f"job {job_name} is not a mapping")
        in_scope = workflow_env | names(job.get("env"))
        for step in job.get("steps") or []:
            if isinstance(step, dict):
                in_scope |= names(step.get("env"))
        for text_value in strings(job):
            for match in REFERENCE.finditer(text_value):
                if match.group(1) not in in_scope:
                    found.append((job_name, match.group(1)))
    for key, value in document.items():
        if key == "jobs":
            continue
        for text_value in strings(value):
            for match in REFERENCE.finditer(text_value):
                if match.group(1) not in workflow_env:
                    found.append(("<workflow>", match.group(1)))
    return sorted(set(found))


class WorkflowEnvTests(unittest.TestCase):
    def test_every_env_reference_is_defined_where_it_is_read(self):
        failures = []
        for path in sorted(WORKFLOWS.glob("*.y*ml")):
            try:
                missing = unresolved(path.read_text(encoding="utf-8"))
            except Exception as error:  # noqa: BLE001 - any parse failure is a failure that names the file
                failures.append(f"{path.name}: {error}")
                continue
            for job, name in missing:
                failures.append(
                    f"{path.name}: job {job} reads ${{{{ env.{name} }}}} and neither the workflow, the job nor any "
                    "step of that job defines it, so Actions substitutes the empty string"
                )
        self.assertEqual([], failures, "\n".join(failures))

    def test_an_undefined_reference_is_reported(self):
        # The shape that shipped: the job reads two names the file never defines.
        text = """
on: {push: {branches: [main]}}
jobs:
  mysql:
    runs-on: ubuntu-latest
    steps:
      - name: Set up PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ env.PHP_VERSION }}
          extensions: ${{ env.PHP_EXTENSIONS }}
"""
        self.assertEqual([("mysql", "PHP_EXTENSIONS"), ("mysql", "PHP_VERSION")], unresolved(text))

    def test_a_name_defined_at_workflow_level_resolves(self):
        text = """
env:
  PHP_VERSION: '8.3'
on: {push: {branches: [main]}}
jobs:
  mysql:
    runs-on: ubuntu-latest
    steps:
      - uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ env.PHP_VERSION }}
"""
        self.assertEqual([], unresolved(text))

    def test_a_name_defined_on_the_step_resolves(self):
        text = """
on: {push: {branches: [main]}}
jobs:
  smoke:
    runs-on: ubuntu-latest
    steps:
      - run: echo ${{ env.TARGET }}
        env:
          TARGET: /tmp/private
"""
        self.assertEqual([], unresolved(text))

    def test_a_name_from_git_hub_env_does_not_resolve(self):
        # `echo "X=1" >> $GITHUB_ENV` puts X in the shell, not in the `env` context, so this is still a read of nothing.
        text = """
on: {push: {branches: [main]}}
jobs:
  smoke:
    runs-on: ubuntu-latest
    steps:
      - run: echo "TARGET=/tmp/private" >> $GITHUB_ENV
      - run: echo ${{ env.TARGET }}
"""
        self.assertEqual([("smoke", "TARGET")], unresolved(text))

    def test_a_file_that_does_not_parse_is_reported(self):
        with self.assertRaises(yaml.YAMLError):
            unresolved("on: [unclosed\n")


if __name__ == "__main__":
    unittest.main()
