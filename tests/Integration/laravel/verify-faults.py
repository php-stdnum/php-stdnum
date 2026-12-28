#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove Eloquent contracts reject applied faults in an isolated installed host.

Run after run.py: python3 tests/Integration/laravel/verify-faults.py
    --app-dir=/tmp/stdnum-laravel12 --php=php8.3 --out=/tmp/stdnum-eloquent-faults
The installed copy is restored byte-for-byte after every fault and on any error.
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
    target = installed / "src/Laravel/Casts/IdentifierCast.php"
    if not target.is_file() or target.resolve() == (source / "src/Laravel/Casts/IdentifierCast.php").resolve():
        raise RuntimeError("An isolated installed application copy is required.")
    out.mkdir(parents=True, exist_ok=False)
    original = target.read_bytes()
    expected = hashlib.sha256(original).hexdigest()
    environment = os.environ.copy()
    environment["STDNUM_APP_AUTOLOAD"] = str(app / "vendor/autoload.php")
    environment["STDNUM_APP_VENDOR"] = str(app / "vendor")
    environment["STDNUM_SOURCE_ROOT"] = str(app / "package")
    php = shutil.which(args.php)
    if php is None:
        raise RuntimeError("PHP is missing.")

    def run(label, broken):
        junit = out / (label + ".xml")
        command = [php, str(app / "vendor/bin/paratest"), "-p28", "-c", str(app / "package/tests/Integration/laravel/phpunit.xml"), "--filter=EloquentSuite", "--log-junit=" + str(junit)]
        with (out / (label + ".log")).open("wb") as log:
            result = subprocess.run(command, cwd=app, env=environment, stdout=log, stderr=subprocess.STDOUT)
        suites = ET.parse(junit).getroot().findall("testsuite")
        counts = {key: sum(int(s.get(key, "0")) for s in suites) for key in ["tests", "assertions", "failures", "errors", "skipped"]}
        if counts["tests"] <= 0 or counts["assertions"] <= 0 or counts["errors"] or counts["skipped"]:
            raise RuntimeError("Incomplete or errored test population: " + json.dumps(counts))
        if broken != (result.returncode != 0 and counts["failures"] > 0):
            raise RuntimeError("Fault did not discriminate: " + label)
        if not broken and (result.returncode or counts["failures"]):
            raise RuntimeError("Green control failed: " + label)
        return {"exit": result.returncode, "counts": counts}

    faults = {
        "read-object-cache": (b"$this->withoutObjectCaching = true;", b"$this->withoutObjectCaching = false;"),
        "canonical-write": (
            b"return $this->parse($value, 'write')->compact();",
            b"$canonical = $this->parse($value, 'write')->compact(); return $canonical === '11111110' ? '135481468' : $canonical;",
        ),
        "callback-value-privacy": (b"#[\\SensitiveParameter] mixed $value,", b"mixed $value,"),
    }
    control = run("control", False)
    report = {"original_sha256": expected, "control": control, "faults": {}}
    try:
        for name, (before, after) in faults.items():
            population = original.count(before)
            if population != (4 if name == "callback-value-privacy" else 1):
                raise RuntimeError("Fault target changed: " + name)
            mutated = original.replace(before, after)
            target.write_bytes(mutated)
            if target.read_bytes() != mutated or hashlib.sha256(mutated).hexdigest() == expected:
                raise RuntimeError("Fault was not applied: " + name)
            broken = run(name, True)
            report["faults"][name] = {"applied_sha256": hashlib.sha256(mutated).hexdigest(), "result": broken}
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError("Restoration failed: " + name)
            restored = run(name + "-restored", False)
            if broken["counts"]["tests"] != control["counts"]["tests"] or restored != control:
                raise RuntimeError("The test population changed during the run: " + name)
            report["faults"][name]["restored"] = restored
    finally:
        target.write_bytes(original)
        if target.read_bytes() != original:
            raise RuntimeError("Final source restoration failed.")
    report["restored_sha256"] = hashlib.sha256(target.read_bytes()).hexdigest()
    (out / "result.json").write_text(json.dumps(report, indent=2) + "\n")
    print(json.dumps(report))


if __name__ == "__main__":
    main()
