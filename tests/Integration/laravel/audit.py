#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Audit an installed compatibility host against real Packagist, without installation.

Local archive repositories do not provide Packagist advisory data. This separate
audit-only copy removes transport repositories, verifies installed/locked package
identity, and never suppresses an advisory or changes the tested application's lock.
Exit 1 records a valid audit finding; it does not certify a host as secure.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--app-dir", type=Path, required=True)
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    app, out = args.app_dir.resolve(), args.out.resolve()
    lock_bytes = (app / "composer.lock").read_bytes()
    lock = json.loads(lock_bytes)
    installed = json.loads((app / "vendor/composer/installed.json").read_text())["packages"]

    def identity(package):
        return (package["name"], package["version"], package.get("source", {}).get("reference"), package.get("dist", {}).get("reference"))

    if sorted(map(identity, installed)) != sorted(map(identity, lock["packages"] + lock["packages-dev"])):
        raise RuntimeError("Installed package versions/references do not match the tested lock.")
    manifest = json.loads((app / "composer.json").read_text())
    if "audit" in manifest.get("config", {}):
        raise RuntimeError("A host with audit overrides must not be certified by this probe.")
    manifest.pop("repositories", None)
    out.mkdir(parents=True, exist_ok=False)
    (out / "composer.json").write_text(json.dumps(manifest, indent=4) + "\n")
    (out / "composer.lock").write_bytes(lock_bytes)
    environment = os.environ.copy()
    environment.pop("COMPOSER_DISABLE_NETWORK", None)
    php, composer = shutil.which(args.php), shutil.which("composer")
    if not php or not composer:
        raise RuntimeError("PHP and Composer are required.")
    command = [php, composer, "--no-cache", "audit", "--locked", "--format=json", "--no-interaction"]
    result = subprocess.run(command, cwd=out, env=environment, capture_output=True)
    (out / "stdout.json").write_bytes(result.stdout)
    (out / "stderr.log").write_bytes(result.stderr)
    data = json.loads(result.stdout)
    if "advisories" not in data or result.returncode not in [0, 1, 2, 3]:
        raise RuntimeError("The Packagist audit did not return a complete result.")
    if data.get("filter"):
        raise RuntimeError("A filtered Packagist audit cannot qualify an installation.")
    advisories = []
    for name, rows in (data["advisories"].items() if isinstance(data["advisories"], dict) else []):
        advisories.extend(list(rows.values()) if isinstance(rows, dict) else rows)
    if bool(advisories) != bool(result.returncode & 1):
        raise RuntimeError("Audit exit and advisory population disagree.")
    if (app / "composer.lock").read_bytes() != lock_bytes:
        raise RuntimeError("The tested application lock changed.")
    summary = {
        "command": command,
        "repository": "real Packagist; audit-only copy without local archive repositories",
        "exit": result.returncode,
        "advisory_count": len(advisories),
        "secure": result.returncode == 0 and not data.get("ignored-advisories"),
        "lock_sha256": hashlib.sha256(lock_bytes).hexdigest(),
        "installed_matches_lock": True,
        "packages": {p["name"]: p["version"] for p in installed},
        "advisories": advisories,
        "ignored_advisories": data.get("ignored-advisories", []),
        "abandoned": data.get("abandoned", []),
    }
    (out / "result.json").write_text(json.dumps(summary, indent=2) + "\n")
    print(json.dumps({k: v for k, v in summary.items() if k not in ["packages", "advisories", "command"]}))
    return result.returncode


if __name__ == "__main__":
    raise SystemExit(main())
