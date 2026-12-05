"""Exercise Git hooks against synthetic repositories, never the project index."""

import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


HOOKS = Path(__file__).resolve().parents[2] / ".githooks"


class GitHooksTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix="kklpm-hooks-")
        self.addCleanup(self.temporary.cleanup)
        self.repo = Path(self.temporary.name)
        self.env = os.environ.copy()
        # A caller's alternate index or repository must not escape this fixture.
        for key in list(self.env):
            if key.startswith("GIT_"):
                del self.env[key]
        self.run_command("git", "init", "--quiet")

    def run_command(self, *args, check=True, input_text=None):
        return subprocess.run(
            args, cwd=self.repo, env=self.env, input=input_text,
            text=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=check,
        )

    def stage(self, name, content):
        target = self.repo / name
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(content, encoding="utf-8")
        self.run_command("git", "add", "--", name)
        return target

    def hook(self, name, *args):
        return self.run_command("bash", str(HOOKS / name), *args, check=False)

    def assert_blocked(self, result):
        self.assertNotEqual(0, result.returncode, "Expected the hook to block")

    def test_scanner_blocks_without_echoing_secret(self):
        token = "ghp_" + "A" * 36
        self.stage("sample.txt", token + "\n")
        result = self.hook("check-staged-secrets.sh")
        self.assert_blocked(result)
        self.assertNotIn(token, result.stdout + result.stderr)

    def test_scanner_detects_php_wordpress_and_basic_auth_formats(self):
        value = "Synthetic" + "Value123456"
        cases = [
            "$password = '" + value + "';",
            "'client_secret' => '" + value + "',",
            '"api_key": "' + value + '",',
            "define( 'DB_PASSWORD', '" + value + "' );",
            "Authorization: Basic " + "Y" * 24,
            "sk-ant-" + "B" * 24,
            " ".join(prefix + suffix for prefix, suffix in
                     (("Ab", "12"), ("Cd", "34"), ("Ef", "56"),
                      ("Gh", "78"), ("Ij", "90"), ("Kl", "12"))),
        ]
        for content in cases:
            with self.subTest(format=cases.index(content)):
                self.stage("sample.txt", content + "\n")
                result = self.hook("check-staged-secrets.sh")
                self.assert_blocked(result)
                self.assertNotIn(content, result.stdout + result.stderr)
                self.assertNotIn(value, result.stdout + result.stderr)

    def test_scanner_accepts_ordinary_source(self):
        self.stage("sample.php", "<?php\n$password = get_option( 'example' );\n")
        self.assertEqual(0, self.hook("check-staged-secrets.sh").returncode)

    def test_scanner_reads_index_not_unstaged_content(self):
        target = self.stage("sample.txt", "ordinary text\n")
        target.write_text("ghp_" + "B" * 36, encoding="utf-8")
        self.assertEqual(0, self.hook("check-staged-secrets.sh").returncode)

    def test_scanner_stdin_can_be_tested_without_git(self):
        with tempfile.TemporaryDirectory(prefix="kklpm-no-git-") as directory:
            result = subprocess.run(
                ["bash", str(HOOKS / "check-staged-secrets.sh"), "--stdin"],
                cwd=directory, env=self.env, input="ghp_" + "C" * 36,
                text=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
            )
        self.assert_blocked(result)
        self.assertIn("Potential secret detected", result.stderr)

    def test_scanner_blocks_when_git_cannot_read_the_index(self):
        # An invalid index file is an error, not a clean scan.
        index = self.repo / "invalid-index"
        index.write_text("invalid index", encoding="utf-8")
        self.env["GIT_INDEX_FILE"] = str(index)
        self.assert_blocked(self.hook("check-staged-secrets.sh"))

    def test_scanner_blocks_when_its_matcher_fails(self):
        tools = self.repo / "tools"
        tools.mkdir()
        matcher = tools / "grep"
        matcher.write_text("#!/bin/sh\nexit 2\n", encoding="utf-8")
        matcher.chmod(0o755)
        self.env["PATH"] = str(tools) + os.pathsep + self.env["PATH"]
        self.stage("sample.txt", "ordinary text\n")
        self.assert_blocked(self.hook("check-staged-secrets.sh"))

    def test_l10n_missing_guard_blocks_without_modifying_index_or_file(self):
        name = "languages/sample.l10n.php"
        target = self.stage(name, "<?php\nreturn array();\n")
        target.write_text("<?php\n// Unstaged edit.\nreturn array();\n", encoding="utf-8")
        before_file = target.read_bytes()
        before_index = self.run_command("git", "show", ":" + name).stdout
        result = self.hook("check-staged-l10n.sh")
        self.assert_blocked(result)
        self.assertEqual(before_file, target.read_bytes())
        self.assertEqual(before_index, self.run_command("git", "show", ":" + name).stdout)

    def test_l10n_checks_staged_guard_even_if_working_tree_is_fixed(self):
        target = self.stage("languages/sample.l10n.php", "<?php\nreturn array();\n")
        target.write_text("<?php\ndefined( 'ABSPATH' ) || exit;\nreturn array();\n", encoding="utf-8")
        self.assert_blocked(self.hook("check-staged-l10n.sh"))

    def test_l10n_accepts_staged_guard_despite_unstaged_changes(self):
        target = self.stage(
            "languages/path with spaces/sample.l10n.php",
            "<?php\ndefined( 'ABSPATH' ) || exit;\nreturn array();\n",
        )
        target.write_text("<?php\nreturn array();\n", encoding="utf-8")
        self.assertEqual(0, self.hook("check-staged-l10n.sh").returncode)

    def test_l10n_comment_is_not_a_guard(self):
        self.stage("languages/sample.l10n.php", "<?php\n// defined ABSPATH\nreturn array();\n")
        self.assert_blocked(self.hook("check-staged-l10n.sh"))

    @unittest.skipUnless(shutil.which("php"), "PHP CLI is required")
    def test_php_syntax_checks_index_not_working_tree(self):
        target = self.stage("path with spaces/sample.php", "<?php\nfunction broken(\n")
        target.write_text("<?php\necho 'valid';\n", encoding="utf-8")
        self.assert_blocked(self.hook("check-staged-php-lint.sh"))
        self.stage("path with spaces/sample.php", "<?php\necho 'valid';\n")
        target.write_text("<?php\nfunction broken(\n", encoding="utf-8")
        self.assertEqual(0, self.hook("check-staged-php-lint.sh").returncode)

    def test_php_hook_ignores_non_php_changes(self):
        self.stage("sample.txt", "ordinary text\n")
        self.assertEqual(0, self.hook("check-staged-php-lint.sh").returncode)

    def test_commit_message_blocks_all_supported_ai_attributions(self):
        message = self.repo / "message.txt"
        for name in ("Claude", "ChatGPT", "Codex", "Copilot", "Gemini", "OpenAI", "Anthropic"):
            for attribution in ("Co-Authored-By: " + name, "Generated with " + name):
                with self.subTest(name=name, attribution=attribution.split()[0]):
                    message.write_text("Docs: Example\n\n" + attribution + "\n", encoding="utf-8")
                    self.assert_blocked(self.hook("commit-msg", str(message)))

    def test_commit_message_preserves_human_attribution_and_current_conventions(self):
        message = self.repo / "message.txt"
        message.write_text("Docs: Example\n\nCo-Authored-By: Human <human@example.invalid>\n", encoding="utf-8")
        self.assertEqual(0, self.hook("commit-msg", str(message)).returncode)

    def test_hook_scripts_have_valid_bash_syntax(self):
        for path in HOOKS.iterdir():
            if path.is_file():
                with self.subTest(script=path.name):
                    result = self.run_command("bash", "-n", str(path), check=False)
                    self.assertEqual(0, result.returncode, result.stderr)

    @unittest.skipUnless(shutil.which("php"), "PHP CLI is required")
    def test_pre_commit_stops_before_units_on_invalid_staged_php(self):
        shutil.copytree(HOOKS, self.repo / ".githooks")
        tools = self.repo / "tools"
        tools.mkdir()
        composer = tools / "composer"
        composer.write_text("#!/bin/sh\ntouch unit-invoked\n", encoding="utf-8")
        composer.chmod(0o755)
        self.env["PATH"] = str(tools) + os.pathsep + self.env["PATH"]
        self.stage("sample.php", "<?php\nfunction broken(\n")
        self.assert_blocked(self.hook("pre-commit"))
        self.assertFalse((self.repo / "unit-invoked").exists())
        self.stage("sample.php", "<?php\necho 'valid';\n")
        self.assertEqual(0, self.hook("pre-commit").returncode)
        self.assertTrue((self.repo / "unit-invoked").exists())


if __name__ == "__main__":
    unittest.main()
