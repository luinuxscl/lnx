import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


SCRIPT = Path(__file__).with_name("check-release-version.py")


class CheckReleaseVersionTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        self.write_manifest("2.1.1")
        self.write_changelog("## [Sin publicar]\n\n## [2.1.1] - 2026-12-08\n\n- Cambio.\n")

    def write_manifest(self, lnx_version: str):
        path = self.root / ".ai/kit-manifest.json"
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(json.dumps({"lnx_version": lnx_version}) + "\n", encoding="utf-8")

    def write_changelog(self, contents: str):
        (self.root / "CHANGELOG.md").write_text(contents, encoding="utf-8")

    def run_checker(self, version: str) -> subprocess.CompletedProcess[str]:
        return subprocess.run(
            [sys.executable, str(SCRIPT), version, "--root", str(self.root)],
            capture_output=True,
            text=True,
            check=False,
        )

    def test_matching_manifest_and_changelog_with_and_without_v_pass(self):
        for version in ("v2.1.1", "2.1.1"):
            with self.subTest(version=version):
                result = self.run_checker(version)
                self.assertEqual(0, result.returncode, msg=result.stderr)
                self.assertIn("2.1.1: OK", result.stdout)

    def test_outdated_manifest_fails(self):
        self.write_manifest("2.0.0")

        result = self.run_checker("v2.1.1")

        self.assertEqual(1, result.returncode)
        self.assertIn(".ai/kit-manifest.json", result.stderr)
        self.assertIn("2.0.0", result.stderr)
        self.assertNotIn("CHANGELOG.md", result.stderr)

    def test_missing_changelog_entry_fails(self):
        self.write_changelog("## [Sin publicar]\n\n## [2.0.0] - 2026-11-26\n")

        result = self.run_checker("v2.1.1")

        self.assertEqual(1, result.returncode)
        self.assertIn("CHANGELOG.md", result.stderr)
        self.assertIn("## [2.1.1]", result.stderr)
        self.assertNotIn(".ai/kit-manifest.json", result.stderr)

    def test_both_failing_reports_both_errors(self):
        self.write_manifest("2.0.0")
        self.write_changelog("## [Sin publicar]\n\n## [2.0.0] - 2026-11-26\n")

        result = self.run_checker("v2.1.1")

        self.assertEqual(1, result.returncode)
        self.assertIn(".ai/kit-manifest.json", result.stderr)
        self.assertIn("CHANGELOG.md", result.stderr)

    def test_invalid_tag_fails(self):
        for invalid in ("v2.1", "2.1.1-rc1", "vv2.1.1", "release"):
            with self.subTest(invalid=invalid):
                result = self.run_checker(invalid)
                self.assertEqual(1, result.returncode)
                self.assertIn("inválido", result.stderr)


if __name__ == "__main__":
    unittest.main()
