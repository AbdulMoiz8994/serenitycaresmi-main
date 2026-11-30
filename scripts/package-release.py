#!/usr/bin/env python3
"""Build a runtime-only ZIP; never traverse workstation folders or live storage."""

import argparse
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile

RUNTIME_TREES = (
    "app", "config", "routes", "resources", "lib",
    "database/migrations", "database/seeders", "database/factories",
    "docs/openapi", "public",
)
RUNTIME_FILES = ("artisan", "composer.json", "composer.lock", "deploy.sh",
                 "bootstrap/app.php", "bootstrap/providers.php")


def release_files(root):
    paths = set(RUNTIME_FILES)
    for directory in RUNTIME_TREES:
        base = root / directory
        if base.is_symlink():
            raise ValueError(f"Runtime directory must not be a symlink: {directory}")
        if base.exists():
            paths.update(p.relative_to(root).as_posix() for p in base.rglob("*"))
    for relative in sorted(paths):
        path = root / relative
        parts = Path(relative).parts
        # A symlink anywhere in a path could package secrets from outside root.
        if any((root.joinpath(*parts[:i])).is_symlink() for i in range(1, len(parts) + 1)):
            continue
        if not path.is_file():
            continue
        if any(part.startswith(".") and relative != "public/.htaccess" for part in parts):
            continue
        if any(part in {"__pycache__", "node_modules", "storage"} for part in parts):
            continue
        if any(part.startswith((".env", "_env")) for part in parts):
            continue
        if any(marker in path.name.lower() for marker in (".bak", ".sqlite", ".sql", ".pem", ".key")):
            continue
        if relative.startswith("public/") and (
            any(part.startswith("_") for part in parts[1:])
            or relative in {"public/hot", "public/check.php", "public/test.txt", "public/test_deploy.txt"}
            or path.suffix == ".php" and relative != "public/index.php"
        ):
            continue
        yield relative


def build_release(root, output):
    files = list(release_files(root))
    required = {*RUNTIME_FILES, "public/index.php", "public/.htaccess", "public/build/manifest.json"}
    missing = required.difference(files)
    if missing:
        raise ValueError("Missing runtime files (build assets first): " + ", ".join(sorted(missing)))
    if output.resolve().is_relative_to((root / "public").resolve()):
        raise ValueError("Release ZIP must not be written inside the public directory")
    with ZipFile(output, "w", compression=ZIP_DEFLATED) as archive:
        for relative in files:
            archive.write(root / relative, relative)
    return len(files)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    root = Path(__file__).resolve().parent.parent
    try:
        count = build_release(root, args.output)
    except ValueError as error:
        parser.exit(1, f"ERROR: {error}\n")
    print(f"Packaged {count} runtime files into {args.output.name}")
