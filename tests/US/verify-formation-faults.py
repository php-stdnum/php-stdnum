#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Check that the geographic formation tests detect defects in US SSN, EIN, ITIN and ATIN rules.

Run after composer install. Pass --out with a fresh external directory. The script
applies one fault at a time to an independent copy, records the failing assertions
and repeats the complete test file after restoring the affected source.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import time
import xml.etree.ElementTree as ET


def digest(data):
    return hashlib.sha256(data).hexdigest()


def fingerprint(root, directories):
    return {
        str(path.relative_to(root)): digest(path.read_bytes())
        for directory in directories
        for path in sorted((root / directory).rglob("*"))
        if path.is_file() and "__pycache__" not in path.parts
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out", required=True, type=Path)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    source = Path(__file__).resolve().parents[2]
    output = args.out.resolve()
    if output.exists() or source == output or source in output.parents:
        raise RuntimeError("Use a fresh output directory outside the repository.")
    output.mkdir(parents=True)
    work = output / "physical-copy"
    work.mkdir()
    php = shutil.which(args.php)
    if not php:
        raise RuntimeError("Requested PHP binary is unavailable.")
    selected = ["src", "resources", "tests"]
    initial = fingerprint(source, selected)
    for name in selected:
        shutil.copytree(source / name, work / name, ignore=shutil.ignore_patterns("__pycache__"))
    for name in ["composer.json", "composer.lock", "phpunit.xml"]:
        shutil.copy2(source / name, work / name)
    # Native mutation caches are unrelated to these explicit faults. The copied
    # runner needs ordinary Pest and its dependencies, never cached mutated code.
    shutil.copytree(source / "vendor", work / "vendor", ignore=shutil.ignore_patterns(".temp", "__pycache__"))
    if fingerprint(source, selected) != initial or fingerprint(work, selected) != initial:
        raise RuntimeError("Source changed while the physical copy was prepared.")
    for name in selected:
        if any(path.is_symlink() for path in (work / name).rglob("*")):
            raise RuntimeError("The physical source copy contains a symbolic link.")
    environment = os.environ.copy()
    shim = work / "php-bin"
    shim.mkdir()
    (shim / "php").symlink_to(php)
    temporary = work / "tmp"
    temporary.mkdir()
    environment["PATH"] = str(shim) + os.pathsep + environment.get("PATH", "")
    environment.update(TMPDIR=str(temporary), TMP=str(temporary), TEMP=str(temporary))
    probe = r'''require 'vendor/autoload.php';
$out = [];
foreach ([Stdnum\US\Ssn::class, Stdnum\US\Ein::class,
          Stdnum\US\Itin::class, Stdnum\US\Atin::class] as $class) {
    $out[$class] = realpath((new ReflectionClass($class))->getFileName());
}
echo json_encode($out, JSON_THROW_ON_ERROR);'''
    paths = json.loads(subprocess.check_output([php, "-r", probe], cwd=work, env=environment, text=True))
    if len(paths) != 4 or any(not Path(path).is_relative_to(work / "src") for path in paths.values()):
        raise RuntimeError("The test process does not load its own physical US source.")
    (output / "source-sha256.json").write_text(json.dumps(initial, indent=2) + "\n")
    results = []

    expected_cases = set()

    def run(label, failing):
        started = time.monotonic()
        junit = output / (label + ".xml")
        command = [php, "vendor/bin/pest", "tests/Geographic/FormationTest.php",
                   "--parallel", "--processes=28", "--log-junit=" + str(junit)]
        with (output / (label + ".log")).open("wb") as logfile:
            child = subprocess.run(command, cwd=work, env=environment, stdout=logfile, stderr=subprocess.STDOUT)
        if not junit.is_file():
            raise RuntimeError("Missing JUnit evidence: " + label)
        junit_root = ET.parse(junit).getroot()
        suites = junit_root.findall("testsuite")
        counts = {key: sum(int(suite.get(key, "0")) for suite in suites)
                  for key in ["tests", "assertions", "failures", "errors", "skipped"]}
        cases = {case.get("name", "") for case in junit_root.iter("testcase")}
        if label == "control":
            expected_cases.update(cases)
        if (not cases or counts["tests"] != len(cases) or cases != expected_cases
                or counts["assertions"] <= 0 or counts["errors"] or counts["skipped"]):
            raise RuntimeError("Invalid actual test population: " + label + " " + str(counts))
        if failing:
            failures = [case.get("name", "").lower().replace("\\", ".")
                        for case in junit_root.iter("testcase") if case.find("failure") is not None]
            scheme = "us." + label.split("-", 1)[0]
            if label == "separator-normalization":
                detected = any("canonical strings" in name and "us." in name for name in failures)
            else:
                detected = any(scheme in name for name in failures)
            if child.returncode == 0 or counts["failures"] <= 0 or not detected:
                raise RuntimeError("The named formation defect escaped its US regression tests: " + label)
        elif child.returncode or counts["failures"]:
            raise RuntimeError("The restored formation tests failed: " + label)
        row = {"label": label, "exit": child.returncode, "counts": counts,
               "seconds": round(time.monotonic() - started, 3)}
        if label == "itin-atin-confusion":
            # The same GROUPS constant drives both parser and generator. Require
            # the independently written Faker assertion to notice the defect too,
            # rather than relying only on a negative parser fixture.
            row["independent_faker_assertion_failed"] = any(
                case.find("failure") is not None and "faker" in case.get("name", "")
                and "us.itin" in case.get("name", "") for case in junit_root.iter("testcase")
            )
            if not row["independent_faker_assertion_failed"]:
                raise RuntimeError("The coupled ITIN parser/Faker defect did not fail independent formation.")
        results.append(row)
        print(label, counts, flush=True)
        return row

    run("control", False)
    faults = [
        ("ssn-area666", "src/US/Internal/SsnStructure.php", " && $area !== 666", ""),
        ("ssn-zero-serial", "src/US/Internal/SsnStructure.php",
         "\n            && substr($value, 5, 4) !== '0000'", ""),
        ("ein-current-prefix-ban", "src/US/Ein.php", "$this->value = $normalized;",
         "if (substr($normalized, 0, 2) !== '20') {\n"
         "                throw InvalidEinException::invalidFormat($normalized);\n"
         "            }\n\n            $this->value = $normalized;"),
        ("ein-leading-zero-loss", "src/US/Ein.php", "$normalized = Separators::strip($value);",
         "$normalized = ltrim(Separators::strip($value), '0');"),
        ("itin-lower-boundary", "src/US/Internal/ItinStructure.php", "50, 51, 52", "51, 52"),
        ("itin-zero-serial-ban", "src/US/Itin.php", "$this->value = $normalized;",
         "if (substr($normalized, 5) === '0000') {\n"
         "                throw InvalidItinException::invalidComponent($normalized);\n"
         "            }\n\n            $this->value = $normalized;"),
        ("itin-atin-confusion", "src/US/Internal/ItinStructure.php", "90, 91, 92, 94", "90, 91, 92, 93, 94"),
        ("atin-wrong-group", "src/US/Atin.php", "substr($normalized, 3, 2) !== '93'",
         "substr($normalized, 3, 2) !== '92'"),
        ("atin-wrong-width", "src/US/Atin.php", "strlen($normalized) !== 9", "strlen($normalized) !== 8"),
        ("separator-normalization", "src/US/Internal/Separators.php",
         "return preg_replace('/[\\x09-\\x0D \\-]+/', '', $value) ?? $value;", "return $value;"),
    ]
    for label, relative, before, after in faults:
        target = work / relative
        original = target.read_bytes()
        old, new = before.encode(), after.encode()
        if original.count(old) != 1:
            raise RuntimeError("Fault anchor is not unique: " + label)
        damaged = original.replace(old, new, 1)
        if damaged == original:
            raise RuntimeError("Fault did not change bytes: " + label)
        target.write_bytes(damaged)
        if target.read_bytes() != damaged:
            raise RuntimeError("Fault was not actually applied: " + label)
        applied = {"file": relative, "before_sha256": digest(original),
                   "applied_sha256": digest(target.read_bytes()), "applied_readback": True}
        try:
            row = run(label, True)
            row["source"] = applied
        finally:
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError("Exact restoration failed: " + label)
        restored = run(label + "-restored", False)
        restored["restored_sha256"] = digest(target.read_bytes())
    if fingerprint(work, selected) != initial:
        raise RuntimeError("Physical source or independent tests changed during verification.")
    receipt = {"php": php, "php_version": subprocess.check_output([php, "-r", "echo PHP_VERSION;"], text=True),
               "source_paths": paths, "physical_copy": str(work), "tests_unchanged": True,
               "formation_test_sha256": initial["tests/Geographic/FormationTest.php"],
               "fault_count": len(faults), "results": results}
    (output / "result.json").write_text(json.dumps(receipt, indent=2) + "\n")


if __name__ == "__main__":
    main()
