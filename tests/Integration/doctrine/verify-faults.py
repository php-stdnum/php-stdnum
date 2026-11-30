#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove three Doctrine verifiers against applied faults in one disposable installation."""
from pathlib import Path
import argparse
import hashlib
import json
import os
import shutil
import subprocess
import xml.etree.ElementTree as ET


def digest(data):
    return hashlib.sha256(data).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--app-dir", type=Path, required=True)
    parser.add_argument("--work-dir", type=Path, required=True)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    source = Path(__file__).resolve().parents[3]
    original = args.app_dir.resolve(strict=True)
    work = args.work_dir.resolve()
    if work == source or source in work.parents or work.exists():
        raise RuntimeError("Use a new disposable directory outside the repository")
    if not (original / "result.json").is_file():
        raise RuntimeError("The donor application must have a complete passing result")
    shutil.copytree(original, work, symlinks=False)
    fixture = work / "package/tests/Integration/doctrine"
    installed = work / "vendor/php-stdnum/php-stdnum"
    php = shutil.which(args.php)
    if not php:
        raise RuntimeError("The selected PHP runtime is unavailable")
    environment = dict(os.environ, STDNUM_DOCTRINE_ENV=str(work), STDNUM_DOCTRINE_PACKAGE=str(installed))
    results = []

    def execute(label, suite, pattern, expected, damaged=False):
        configuration = work / (label + ".xml")
        root = ET.Element("phpunit", {"bootstrap": str(fixture / "bootstrap.php"), "failOnWarning": "true", "failOnRisky": "true"})
        files = ET.SubElement(ET.SubElement(root, "testsuites"), "testsuite", {"name": "Focused Doctrine assertions"})
        ET.SubElement(files, "file").text = str(fixture / suite)
        ET.ElementTree(root).write(configuration, encoding="unicode", xml_declaration=True)
        junit = work / (label + "-junit.xml")
        argv = [php, str(work / "vendor/bin/pest"), "--configuration=" + str(configuration), "--filter=" + pattern,
                "--parallel", "--processes=28", "--compact", "--log-junit=" + str(junit)]
        process = subprocess.run(argv, cwd=fixture, env=environment, capture_output=True, text=True)
        (work / (label + ".log")).write_text(process.stdout + process.stderr)
        report = ET.parse(junit).getroot()
        counts = {key: sum(int(item.attrib.get(key, 0)) for item in report.findall("testsuite"))
                  for key in ["tests", "assertions", "failures", "errors", "skipped"]}
        if counts["tests"] != expected or counts["assertions"] == 0 or counts["errors"] or counts["skipped"]:
            raise RuntimeError("Incomplete or erroneous fault execution: " + json.dumps(counts))
        if damaged:
            if process.returncode == 0 or counts["failures"] == 0:
                raise RuntimeError("Applied defect was accepted: " + label)
        elif process.returncode or counts["failures"]:
            raise RuntimeError("Restored control did not pass: " + label)
        return {"exit": process.returncode, **counts, "argv": argv}

    cases = [
        ("stale-generated-map", "../DoctrineGeneratorTest.php", "generates exactly one deterministic", 1,
         "resources/doctrine/types.generated.php", "'id' => 'at.vat'", "'id' => 'at.vnr'"),
        ("incorrect-canonical-conversion", "../DoctrineConversionTest.php", "converts every registered", 76,
         "src/Doctrine/Types/AbstractIdentifierType.php", "->compact();", "->compact().'0';"),
        ("cross-column-mutable-codec", "ApplicationSuite.php", "keeps interleaved connection columns", 1,
         "src/Doctrine/Types/AbstractIdentifierType.php", "$codec = new IdentifierCodec(static::TYPE_ID);",
         "$codec = self::$leakedCodec ??= new IdentifierCodec(static::TYPE_ID);"),
    ]
    for label, suite, pattern, expected, relative, old, new in cases:
        targets = [installed / relative, work / "package" / relative]
        before = {str(path): path.read_bytes() for path in targets}
        green = execute(label + "-before", suite, pattern, expected)
        try:
            for path in targets:
                original_bytes = before[str(path)]
                if original_bytes.count(old.encode()) != 1:
                    raise RuntimeError("Fault anchor is not unique: " + label)
                changed = original_bytes.replace(old.encode(), new.encode())
                if label == "cross-column-mutable-codec":
                    anchor = b"abstract class AbstractIdentifierType extends Type\n{"
                    if changed.count(anchor) != 1:
                        raise RuntimeError("State fault class anchor is not unique")
                    changed = changed.replace(anchor, anchor + b"\n    private static ?IdentifierCodec $leakedCodec = null;\n")
                path.write_bytes(changed)
                if path.read_bytes() != changed or changed == original_bytes:
                    raise RuntimeError("Fault was not applied: " + label)
            red = execute(label + "-damaged", suite, pattern, expected, damaged=True)
        finally:
            for path in targets:
                path.write_bytes(before[str(path)])
                if path.read_bytes() != before[str(path)]:
                    raise RuntimeError("Source was not restored exactly: " + label)
        restored = execute(label + "-restored", suite, pattern, expected)
        results.append({"fault": label, "applied_read_back": True, "before": green, "damaged": red, "restored": restored,
                        "restored_exact": True, "sources": {path: digest(data) for path, data in before.items()}})
        (work / "results.json").write_text(json.dumps(results, indent=2) + "\n")
        print(label + ": applied, assertion failure, exact restoration, restored PASS", flush=True)


if __name__ == "__main__":
    main()
