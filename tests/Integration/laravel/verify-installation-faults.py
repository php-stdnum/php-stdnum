#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove installed Composer discovery and manual-provider installation tests discriminate.

Run after run.py with --app-dir, --php and a fresh --out directory. Every fault is
read back, must cause a positive assertion failure without bootstrap errors/skips,
and is restored byte-for-byte before the passing control is repeated.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--app-dir", type=Path, required=True)
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    app, out = args.app_dir.resolve(), args.out.resolve()
    source = Path(__file__).resolve().parents[3]
    installed = app / "vendor/php-stdnum/php-stdnum"
    fixture = app / "package/tests/Integration/laravel/Application.php"
    population = app / "package/tests/Integration/laravel/ApplicationSuite.php"
    if not installed.is_dir() or installed.resolve() == source or not fixture.is_file():
        raise RuntimeError("A disposable physical installed application is required.")
    php = shutil.which(args.php)
    if php is None:
        raise RuntimeError("Requested PHP binary is unavailable.")
    out.mkdir(parents=True, exist_ok=False)
    environment = os.environ.copy()
    environment.update(STDNUM_APP_AUTOLOAD=str(app / "vendor/autoload.php"), STDNUM_APP_VENDOR=str(app / "vendor"), STDNUM_SOURCE_ROOT=str(app / "package"), TMPDIR=str(app / "tmp"))
    installed_metadata = app / "vendor/composer/installed.json"
    originals = {path: path.read_bytes() for path in [installed_metadata, fixture, population]}

    def run(label, test, broken):
        junit = out / (label + ".xml")
        command = [php, str(app / "vendor/bin/paratest"), "-p28", "-c", str(app / "phpunit.xml"), "--filter=" + test, "--log-junit=" + str(junit)]
        with (out / (label + ".log")).open("wb") as log:
            process = subprocess.run(command, cwd=app, env=environment, stdout=log, stderr=subprocess.STDOUT)
        suites = ET.parse(junit).getroot().findall("testsuite")
        counts = {key: sum(int(s.get(key, "0")) for s in suites) for key in ["tests", "assertions", "failures", "errors", "skipped"]}
        if counts["tests"] != 1 or counts["assertions"] < 1 or counts["errors"] or counts["skipped"]:
            raise RuntimeError("Invalid defect-detector execution: " + json.dumps(counts))
        if broken:
            if process.returncode == 0 or counts["failures"] < 1:
                raise RuntimeError("Applied fault did not cause an assertion failure: " + label)
        elif process.returncode or counts["failures"]:
            raise RuntimeError("Passing control failed: " + label)
        return {"command": command, "exit": process.returncode, "counts": counts}

    providers = json.loads(originals[installed_metadata])
    generic = "Stdnum\\Laravel\\StdnumServiceProvider"
    matches = [package for package in providers["packages"] if package["name"] == "php-stdnum/php-stdnum"]
    if len(matches) != 1 or matches[0]["extra"]["laravel"]["providers"].count(generic) != 1:
        raise RuntimeError("Installed discovery metadata population changed.")
    matches[0]["extra"]["laravel"]["providers"].remove(generic)
    discovery = json.dumps(providers, indent=2).encode() + b"\n"
    manual_before = b"        file_put_contents($base.'/bootstrap/providers.php', '<?php return '.var_export($providers, true).';');"
    opt_out_before = b"$optOut ? ['php-stdnum/php-stdnum'] : []"
    if originals[fixture].count(manual_before) != 1 or originals[fixture].count(opt_out_before) != 1:
        raise RuntimeError("Manual-provider or discovery opt-out fixture target changed.")
    if originals[population].count(b"return $rows;") != 1:
        raise RuntimeError("Validation dataset population target changed.")
    faults = [
        ("broken-installed-discovery", installed_metadata, discovery, "testDiscoveryReadsTheInstalledComposerPackageMetadata"),
        ("missing-manual-provider-file", fixture, originals[fixture].replace(manual_before, b"        // Planted missing application provider file."), "testManualActivationUsesTheApplicationProviderFile"),
        ("ignored-discovery-opt-out", fixture, originals[fixture].replace(opt_out_before, b"[]"), "testOptOutLeavesDirectRulesUsableWithoutRegisteringEitherProvider"),
        ("omitted-validation-dataset-row", population, originals[population].replace(b"return $rows;", b"return array_slice($rows, 1, null, true);"), "testAllLaravelSurfaceDatasetsEqualTheRegistryAndSamples"),
    ]
    report = {"php_binary": php, "faults": {}}
    try:
        for name, target, mutated, test in faults:
            original = originals[target]
            if mutated == original:
                raise RuntimeError("Fault did not change bytes: " + name)
            control = run(name + "-control", test, False)
            target.write_bytes(mutated)
            if target.read_bytes() != mutated:
                raise RuntimeError("Fault read-back differs: " + name)
            result = run(name, test, True)
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError("Byte-exact restoration failed: " + name)
            restored = run(name + "-restored", test, False)
            report["faults"][name] = {"file": str(target), "before_sha256": hashlib.sha256(original).hexdigest(), "applied_sha256": hashlib.sha256(mutated).hexdigest(), "read_back": True, "control": control, "failed": result, "restored_sha256": hashlib.sha256(target.read_bytes()).hexdigest(), "restored": restored}
    finally:
        for path, original in originals.items():
            path.write_bytes(original)
            if path.read_bytes() != original:
                raise RuntimeError("Final restoration failed: " + str(path))
    (out / "result.json").write_text(json.dumps(report, indent=2) + "\n")
    print(json.dumps(report))


if __name__ == "__main__":
    main()
