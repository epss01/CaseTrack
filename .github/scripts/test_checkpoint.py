import runpy
import unittest
from pathlib import Path


class CheckpointTest(unittest.TestCase):
    def test_submission_paths(self):
        module = runpy.run_path(Path(__file__).with_name("check-checkpoint.py"))
        forbidden = module["forbidden"]
        is_dev_tooling_path = module["is_dev_tooling_path"]

        dev_paths = [
            "AGENTS.md",
            "CLAUDE.md",
            ".claude/hooks/check",
            "pkg/.codex/config.toml",
            ".agents/skills/design/SKILL.md",
            ".impeccable/config.json",
            "nested/.IMPECCABLE/state.json",
        ]
        for path in dev_paths:
            with self.subTest(dev_path=path):
                self.assertTrue(is_dev_tooling_path(path))
                self.assertTrue(forbidden(path))

        non_dev_forbidden = [
            "nested/.env",
            ".env.production",
            "data.sql.gz",
            "database.sqlite-wal",
        ]
        for path in non_dev_forbidden:
            with self.subTest(non_dev_forbidden=path):
                self.assertFalse(is_dev_tooling_path(path))
                self.assertTrue(forbidden(path))

        allowed_paths = [
            ".env.example",
            ".env.production.example",
            ".env.xampp",
            ".env.docker",
            "app/Models/CaseModel.php",
            "docs/database.md",
        ]
        for path in allowed_paths:
            with self.subTest(allowed=path):
                self.assertFalse(is_dev_tooling_path(path))
                self.assertFalse(forbidden(path))


if __name__ == "__main__":
    unittest.main()
