#!/usr/bin/env python3
"""Verifica que el tag de release coincida con .ai/kit-manifest.json y CHANGELOG.md."""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path


SEMVER = re.compile(r"^[0-9]+\.[0-9]+\.[0-9]+$")


def normalize_version(raw: str) -> str | None:
    candidate = raw[1:] if raw.startswith("v") else raw
    if not SEMVER.fullmatch(candidate):
        return None
    return candidate


def check_release_version(root: Path, raw_version: str) -> list[str]:
    version = normalize_version(raw_version)
    if version is None:
        return [f"Tag o versión inválido '{raw_version}': usa el formato vX.Y.Z o X.Y.Z numérico."]

    errors: list[str] = []

    manifest_path = root / ".ai/kit-manifest.json"
    if not manifest_path.is_file():
        errors.append(".ai/kit-manifest.json: falta el manifiesto del kit.")
    else:
        try:
            manifest_data = json.loads(manifest_path.read_text(encoding="utf-8"))
        except json.JSONDecodeError:
            errors.append(".ai/kit-manifest.json: JSON inválido.")
        else:
            if "lnx_version" not in manifest_data:
                errors.append(f".ai/kit-manifest.json: falta 'lnx_version'; se esperaba '{version}'.")
            elif manifest_data["lnx_version"] != version:
                errors.append(
                    f".ai/kit-manifest.json: lnx_version es '{manifest_data['lnx_version']}', se esperaba '{version}'."
                )

    changelog_path = root / "CHANGELOG.md"
    if not changelog_path.is_file():
        errors.append("CHANGELOG.md: falta el archivo.")
    else:
        heading_prefix = f"## [{version}]"
        lines = changelog_path.read_text(encoding="utf-8").splitlines()
        if not any(line.startswith(heading_prefix) for line in lines):
            errors.append(f"CHANGELOG.md: falta una entrada que empiece por '{heading_prefix}'.")

    return errors


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("version", help="Tag o versión de la release (p. ej. v2.1.1 o 2.1.1).")
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parent.parent)
    args = parser.parse_args()

    errors = check_release_version(args.root.resolve(), args.version)
    if errors:
        print("\n".join(errors), file=sys.stderr)
        return 1

    normalized = normalize_version(args.version)
    print(f"Release {normalized}: OK")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
