"""Fail when a container image in a workflow or compose file is not digest-pinned on a mirror.

`E2E purchase` failed three times in a row on 2026-12-16 before running a single test, because the `services:`
block pulled `mysql:8.4@sha256:dda33f32...` from `docker.io` and the runner's shared IP had spent Docker Hub's
anonymous pull budget: `auth.docker.io/token` answered `429 Too Many Requests` on all three attempts. Nothing in
the repository recorded which registry an image came from, so the fix - the same digest served by
`mirror.gcr.io` - had nothing holding it in place. The next person to write a `services:` block, or to paste a
`docker.io` reference back out of a Docker Hub page, would reintroduce the same failure and diagnose it again.

Two rules about what this check is allowed to do:

- A file it cannot find is a failure, not a pass. An empty walk over the workflows directory reads as green, and
  a guard that goes quiet when the layout changes is worse than no guard.
- A reference it cannot parse is a failure that names the file and line. It never skips an image it did not
  understand.
"""
import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

IMAGE = re.compile(r"^[ \t]*(?:-\s+)?image:[ \t]*[\"']?([^\s\"'#]+)", re.MULTILINE)
DIGEST = re.compile(r"@sha256:[0-9a-f]{64}$")

# Registries that answer an anonymous pull with a rate limit. A pull that needs no credentials can still be
# refused for reasons the repository does not control, which is exactly the failure this guard exists for.
RATE_LIMITED = ("docker.io/", "index.docker.io/", "registry-1.docker.io/")


def image_sources():
    """Every file whose `image:` lines this guard owns, as (path, text)."""
    files = sorted((ROOT / ".github" / "workflows").glob("*.yml"))
    files += sorted(ROOT.glob("compose*.yml"))
    files += sorted(ROOT.glob("compose*.yaml"))
    return [(path, path.read_text(encoding="utf-8")) for path in files]


class EveryImageIsPinnedOnAMirror(unittest.TestCase):
    def test_the_guard_has_files_to_read(self):
        paths = [path for path, _ in image_sources()]
        self.assertTrue(
            paths,
            f"no workflow or compose file was found under {ROOT}: an empty walk is a failure, because a guard "
            "that reads nothing reports success over every image in the repository",
        )
        self.assertTrue(
            any(path.suffix in {".yml", ".yaml"} and path.parent.name == "workflows" for path in paths),
            f"no workflow file was found among {[str(p) for p in paths]}: the workflows directory moved or is "
            "empty, so nothing here is checking the files that actually pull images",
        )

    def test_every_image_reference_is_digest_pinned(self):
        unpinned = []
        seen = 0
        for path, text in image_sources():
            for match in IMAGE.finditer(text):
                seen += 1
                reference = match.group(1)
                line = text[: match.start()].count("\n") + 1
                if not DIGEST.search(reference):
                    unpinned.append(f"{path.relative_to(ROOT)}:{line} {reference}")
        self.assertGreater(
            seen, 0, "no `image:` line was found in any workflow or compose file: the shape changed and this guard "
            "is now checking nothing"
        )
        self.assertEqual(
            [],
            unpinned,
            "these images are not pinned by digest, so the bytes a job runs can change under a green run:\n  "
            + "\n  ".join(unpinned),
        )

    def test_no_image_comes_from_a_rate_limited_registry(self):
        rate_limited = []
        for path, text in image_sources():
            for match in IMAGE.finditer(text):
                reference = match.group(1)
                line = text[: match.start()].count("\n") + 1
                if reference.startswith(RATE_LIMITED):
                    rate_limited.append(f"{path.relative_to(ROOT)}:{line} {reference}")
        self.assertEqual(
            [],
            rate_limited,
            "these images are pulled anonymously from Docker Hub, whose per-IP limit answered `429 Too Many "
            "Requests` on three consecutive runs on 2026-12-16 and stopped `E2E purchase` before its first test. "
            "Use `mirror.gcr.io/library/<name>:<tag>@sha256:<digest>` with the same digest:\n  "
            + "\n  ".join(rate_limited),
        )


if __name__ == "__main__":
    unittest.main()
