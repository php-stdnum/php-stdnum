#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply focused identifier and child-process defects in disposable source copies.

Usage: python3 tests/Integration/verify-faults.py --out=/absolute/evidence/path
The source tree is copied; vendor files are hardlinked, but never mutated. Every
autoloaded Stdnum class must resolve into the copied source before a result is read.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import xml.etree.ElementTree as ET


def digest(data):
    return hashlib.sha256(data).hexdigest()


def results(command, tree, destination, expected):
    junit = destination.with_suffix(".xml")
    run = subprocess.run([*command, "--log-junit=" + str(junit)], cwd=tree, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
    destination.write_bytes(run.stdout)
    clean = re.sub(rb"\x1b\[[0-9;]*[A-Za-z]", b"", run.stdout)
    counts = re.findall(rb"Tests:\s*(.*?)\((\d+) assertions?\)", clean)
    if not counts or int(counts[-1][1]) <= 0:
        raise RuntimeError("No positive assertion population: " + str(destination))
    summary = counts[-1][0].decode().strip()
    suites = list(ET.parse(junit).getroot().iter("testsuite"))
    if not suites or max(int(s.get("tests", "0")) for s in suites) <= 0:
        raise RuntimeError("No executed test population: " + str(junit))
    errors = max(int(s.get("errors", "0")) for s in suites)
    failures = max(int(s.get("failures", "0")) for s in suites)
    if max(int(s.get("skipped", "0")) for s in suites):
        raise RuntimeError("Unexpected skipped test: " + str(junit))
    if errors:
        raise RuntimeError("An error is not an assertion failure: " + str(junit))
    if expected == "green":
        if run.returncode or "failed" in summary or "passed" not in summary:
            raise RuntimeError("Control did not pass: " + str(destination))
    elif run.returncode == 0 or "failed" not in summary or failures <= 0:
        raise RuntimeError("The applied fault did not cause an assertion failure: " + str(destination))
    return {"exit": run.returncode, "summary": summary, "assertions": int(counts[-1][1])}


def main():
    args = argparse.ArgumentParser()
    args.add_argument("--tree", type=Path, default=Path(__file__).resolve().parents[2])
    args.add_argument("--out", type=Path, required=True)
    args.add_argument("--php", default="php")
    args.add_argument("--only", action="append", help="Select a focused fault without repeating the historical population.")
    config = args.parse_args()
    source = config.tree.resolve()
    out = config.out.resolve()
    out.mkdir(parents=True, exist_ok=True)
    if not (source / "vendor/autoload.php").is_file():
        raise RuntimeError("Install development dependencies first.")
    work = Path(tempfile.mkdtemp(prefix="stdnum-identifier-faults-", dir=out))
    tree = work / "tree"
    try:
        shutil.copytree(source, tree, ignore=shutil.ignore_patterns(".git", "vendor", "build", "var", ".pest", ".phpunit.cache", "__pycache__"))
        shutil.copytree(source / "vendor", tree / "vendor", copy_function=os.link)
        probe = subprocess.run([config.php, "-r", 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\Registry\\Registry::class))->getFileName();'], cwd=tree, capture_output=True, text=True, check=True)
        resolved = Path(probe.stdout).resolve()
        if resolved != tree / "src/Registry/Registry.php" or resolved == source / "src/Registry/Registry.php":
            raise RuntimeError("The copied arm did not execute its own source.")
        faults = [
            ("missing-id", "resources/registry/manifest.generated.php", "'id' => 'at.vat',", "", "tests/Registry/IdentifierResolutionTest.php", "pins every stable external ID"),
            ("duplicate-id", "resources/registry/manifest.generated.php", "'id' => 'at.vnr',", "'id' => 'at.vat',", "tests/Registry/IdentifierResolutionTest.php", "pins every stable external ID"),
            ("unsafe-autoload", "src/Registry/Registry.php", "public static function resolve(string $selector): array\n    {", "public static function resolve(string $selector): array\n    {\n        class_exists($selector);", "tests/Registry/IdentifierResolutionTest.php", "rejects unsafe unknown"),
            ("wrong-object", "src/Integration/IdentifierCodec.php", "if ($value::class !== $this->class)", "if ($value::class !== $this->class && ! in_array($value::class, array_column(Registry::all(), 'class'), true))", "tests/Integration/CodecTest.php", "rejects wrong PHP"),
            ("reason-mapping", "src/Integration/ReasonCode.php", "'invalid_format', 'invalid_length', 'invalid_checksum', 'invalid_date',", "'invalid_format', 'invalid_length', 'removed_checksum', 'invalid_date',", "tests/Integration/CodecTest.php", "maps every current reason"),
            ("temporal-clock", "src/Integration/IdentifierCodec.php", "$options['now'] = $now;", "$options['now'] = null;", "tests/Integration/CodecTest.php", "forwards the reference clock"),
            ("option-autoload", "src/Integration/IdentifierCodec.php", "if ($type === null || (is_object($value) && is_callable($value)))", "if ($type === null || is_callable($value))", "tests/Integration/CodecTest.php", "rejects callback-shaped options"),
            ("missing-fixture", "tests/Integration/Fixtures/IdentifierSamples.php", "        $rows = [", "        $rows = [", "tests/Integration/IdentifierSamplesTest.php", "pins the complete integration fixture population"),
            ("rule-registration", "src/Laravel/StdnumServiceProvider.php", "$factory->extend('stdnum',", "$factory->extend('unregistered_stdnum',", "tests/Integration/LaravelValidationTest.php", "registers the generic extension and message replacer"),
            ("failed-child-accepted", "tests/Differential/Runner.php", "if ($status !== 0 || ! rewind(", "if (! rewind(", "tests/Differential/RunnerSafetyTest.php", "refuses failed or incomplete children"),
            ("truncated-child-accepted", "tests/Differential/Runner.php", "$observed <= 0 || $completion['expected'] !== $observed || $completion['observations'] !== $observed", "$observed <= 0", "tests/Differential/RunnerSafetyTest.php", "refuses failed or incomplete children"),
            ("global-scope-uncounted", "tests/Differential/Runner.php", """ + (getenv("STDNUM_COMPARE_GLOBAL_SCOPE") === "1" ? 1 : 0)""", "", "tests/Differential/RunnerSafetyTest.php", "independently counts the explicit global detection scope"),
        ]
        if config.only:
            if not set(config.only) <= {row[0] for row in faults}:
                raise RuntimeError("Unknown focused fault selection.")
            faults = [row for row in faults if row[0] in config.only]
        receipts = []
        for name, path, before, after, test, selection in faults:
            file = tree / path
            original = file.read_bytes()
            text = original.decode()
            command = [config.php, "vendor/bin/pest", test, "--filter=" + selection, "--parallel", "--processes=28", "--colors=never"]
            control = results(command, tree, out / (name + "-control.log"), "green")
            if name == "missing-fixture":
                lines = text.splitlines(keepends=True)
                rows = [i for i, line in enumerate(lines) if "\\Stdnum\\AT\\Vat::class =>" in line]
                if len(rows) != 1:
                    raise RuntimeError("Fixture fault target must be unique.")
                del lines[rows[0]]
                changed = "".join(lines).encode()
            else:
                if text.count(before) != 1:
                    raise RuntimeError("Fault target must occur once: " + name)
                changed = text.replace(before, after, 1).encode()
            if changed == original:
                raise RuntimeError("Fault did not change bytes: " + name)
            file.write_bytes(changed)
            if file.read_bytes() != changed or digest(original) == digest(file.read_bytes()):
                raise RuntimeError("Fault application could not be proven: " + name)
            try:
                failed = results(command, tree, out / (name + "-fault.log"), "red")
            finally:
                file.write_bytes(original)
                if file.read_bytes() != original:
                    raise RuntimeError("Fault restoration did not preserve exact bytes: " + name)
            restored = results(command, tree, out / (name + "-restored.log"), "green")
            receipts.append({"fault": name, "path": path, "original_sha256": digest(original), "fault_sha256": digest(changed), "control": control, "red": failed, "restored": restored, "restoration_exact": True})
        result = {"source": str(source), "copied_source": str(tree), "resolved_registry": str(resolved), "controls": receipts, "count": len(receipts)}
        (out / "results.json").write_text(json.dumps(result, indent=2) + "\n")
        print(json.dumps({"faults_detected": len(receipts), "all_restored_exactly": True, "results": str(out / "results.json")}))
    finally:
        shutil.rmtree(work)


if __name__ == "__main__":
    main()
