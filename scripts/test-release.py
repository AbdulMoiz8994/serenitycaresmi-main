#!/usr/bin/env python3
"""Regression checks for release contents and non-destructive deploy commands."""

import importlib.util
from pathlib import Path
import subprocess
import tempfile
import unittest
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("package_release", ROOT / "scripts/package-release.py")
packager = importlib.util.module_from_spec(spec)
spec.loader.exec_module(packager)


class ReleaseTests(unittest.TestCase):
    def test_runtime_assets_included_but_secrets_uploads_and_diagnostics_excluded(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            expected = {*packager.RUNTIME_FILES, "public/index.php", "public/.htaccess",
                        "public/build/manifest.json", "public/build/assets/app.js",
                        "app/Models/Client.php", "resources/forms/template.pdf",
                        "docs/openapi/esign-v1.yaml", "database/migrations/create_clients.php"}
            forbidden = {".ssh/id_ed25519", ".bash_history", ".mysql_history", ".env",
                         ".env.production", "_env.example", "auth.json", "storage/app/client.pdf",
                         "docs/sow-trd/QA_Credentials.docx", "public/storage/client.pdf",
                         "public/_client_demo/client.pdf", "public/_postman_import/stub.pdf",
                         "public/check.php", "public/test.txt", "public/test_deploy.txt",
                         "public/hot", "bootstrap/cache/config.php", "app/Service.php.bak",
                         "database/local.sqlite", "app/.env", "public/debug.php"}
            for name in expected | forbidden:
                path = root / name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_text("fixture")
            (root / "public/images").mkdir()
            (root / "public/images/secret.txt").symlink_to(root / ".ssh/id_ed25519")
            (root / "public/external").symlink_to(root / ".ssh", target_is_directory=True)
            output = root / "release.zip"
            packager.build_release(root, output)
            with ZipFile(output) as archive:
                self.assertEqual(expected, set(archive.namelist()))

    def test_missing_build_prevents_release(self):
        with tempfile.TemporaryDirectory() as directory:
            with self.assertRaisesRegex(ValueError, "Missing runtime files"):
                packager.build_release(Path(directory), Path(directory) / "release.zip")

    def test_deploy_preserves_env_and_never_seeds_or_resets_database(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            deploy = root / "deploy.sh"
            deploy.write_text((ROOT / "deploy.sh").read_text())
            original_env = "APP_ENV=production\nAPP_KEY=keep-this-key\n"
            (root / ".env").write_text(original_env)
            (root / "artisan").touch()
            commands = root / "commands.log"
            bin_dir = root / "bin"
            bin_dir.mkdir()
            for command in ["composer", "php"]:
                stub = bin_dir / command
                stub.write_text(f'#!/bin/sh\nprintf "%s\\n" "$*" >> "{commands}"\n')
                stub.chmod(0o755)
            import os
            env = dict(os.environ, PATH=f"{bin_dir}:{os.environ['PATH']}")
            subprocess.run(["bash", str(deploy)], env=env, check=True, capture_output=True)
            actual = commands.read_text().splitlines()
            self.assertIn("artisan migrate --force", actual)
            self.assertLess(actual.index("artisan optimize:clear"), actual.index("artisan migrate --force"))
            self.assertFalse(any(word in " ".join(actual) for word in ["db:seed", "migrate:fresh", "db:wipe", "key:generate"]))
            self.assertEqual(original_env, (root / ".env").read_text())
            commands.unlink()
            (root / ".env").unlink()
            result = subprocess.run(["bash", str(deploy)], env=env, capture_output=True)
            self.assertNotEqual(0, result.returncode)
            self.assertFalse(commands.exists(), "Missing .env must abort before any application command")


if __name__ == "__main__":
    unittest.main()
