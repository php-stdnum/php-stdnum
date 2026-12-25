#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove quality-builder source/population/artifact checks in disposable sources."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess


def digest(data):
    return hashlib.sha256(data).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default="php")
    parser.add_argument("--out", required=True, type=Path)
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[2]
    out = args.out.resolve()
    physical = out / "physical"
    if physical.exists():
        raise RuntimeError("Choose a fresh output directory.")
    out.mkdir(parents=True, exist_ok=True)
    shutil.copytree(root / "src", physical / "src")
    shutil.copytree(root / "resources/registry", physical / "resources/registry")
    for relative in ["bin/generate-faker-quality", "docs/reference/faker-quality.md"]:
        target = physical / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(root / relative, target)
    # Deliberately own-source-only: optional hosts and a foreign Composer classmap
    # cannot affect this development builder or resolve its classes elsewhere.
    (physical / "vendor").mkdir()
    (physical / "vendor/autoload.php").write_text(
        "<?php\nspl_autoload_register(static function (string $class): void {"
        "if (str_starts_with($class, 'Stdnum\\\\')) {"
        "$path=dirname(__DIR__).'/src/'.str_replace('\\\\','/',substr($class,7)).'.php';"
        "if(is_file($path)){require $path;}}});\n"
    )
    original = {p.relative_to(physical).as_posix(): p.read_bytes()
                for p in physical.rglob("*") if p.is_file()}
    source = "resources/registry/faker-quality.json"
    manifest = "resources/registry/faker-quality.generated.json"
    guide = "docs/reference/faker-quality.md"
    results = []

    def run(name, expected=0, marker=None):
        command = [args.php, "bin/generate-faker-quality", "--check"]
        result = subprocess.run(command, cwd=physical, capture_output=True, text=True)
        (out / (name + ".log")).write_text(result.stdout + result.stderr)
        if result.returncode != expected or (marker and marker not in result.stderr):
            raise RuntimeError(f"Unexpected quality-builder outcome: {name}: {result.returncode}")
        return result

    run("control")
    # Read the two physical class paths, not just a hand-written autoload prefix.
    paths = subprocess.check_output(
        [args.php, "-r", "require 'vendor/autoload.php';"
         "echo (new ReflectionClass(Stdnum\\Registry\\Registry::class))->getFileName(),PHP_EOL;"
         "echo (new ReflectionClass(Stdnum\\Registry\\FakerQualityGenerator::class))->getFileName(),PHP_EOL;"],
        cwd=physical, text=True).splitlines()
    expected_paths = [str(physical / "src/Registry/Registry.php"),
                      str(physical / "src/Registry/FakerQualityGenerator.php")]
    if paths != expected_paths:
        raise RuntimeError("Quality builder did not execute its physical source copy.")

    def fault(name, relative, changed, marker):
        path = physical / relative
        before = original[relative]
        if changed == before:
            raise RuntimeError("Fault did not change bytes: " + name)
        path.write_bytes(changed)
        if path.read_bytes() != changed:
            raise RuntimeError("Fault readback failed: " + name)
        try:
            result = run(name + "-red", 1, marker)
            results.append({"fault": name, "path": relative, "before_sha256": digest(before),
                            "applied_sha256": digest(path.read_bytes()), "exit": result.returncode,
                            "strict_rejection": marker})
        finally:
            path.write_bytes(before)
        if path.read_bytes() != before:
            raise RuntimeError("Restoration failed: " + name)
        run(name + "-restored")

    def source_fault(name, mutate, marker):
        data = json.loads(original[source])
        mutate(data)
        fault(name, source, (json.dumps(data, indent=4) + "\n").encode(), marker)

    source_fault("missing-policy-row", lambda data: data["rows"].pop(),
                 "every actual registry ID exactly once")
    source_fault("duplicate-policy-id", lambda data: data["rows"][1].update(id=data["rows"][0]["id"]),
                 "every actual registry ID exactly once")
    source_fault("empty-policy-population", lambda data: data.update(rows=[]),
                 "empty population")
    source_fault("unknown-rule-grade", lambda data: next(row for row in data["rows"] if row["control_rules"])["control_rules"][0].update(evidence_grade="OFFICIAL"),
                 "Unknown Faker quality rule grade")
    source_fault("wrong-availability", lambda data: data["rows"][0].update(missing_generation_reason="absent"),
                 "capability and documented generation availability differ")
    source_fault("missing-required-field", lambda data: data["rows"][0].pop("construction_subset"),
                 "Missing or invalid Faker quality field")
    fault("stale-manifest", manifest, original[manifest] + b" ",
          "artifact is missing or stale")
    fault("stale-guide-overview", guide,
          original[guide].replace(b" Fakers**", b"0 Fakers**", 1),
          "artifact is missing or stale")
    restored = {p.relative_to(physical).as_posix(): p.read_bytes()
                for p in physical.rglob("*") if p.is_file()}
    if restored != original:
        raise RuntimeError("Physical source population/bytes not restored.")
    summary = {"php": args.php, "own_source_paths": paths,
               "faults": results, "restored_files": len(original), "status": "PASS"}
    (out / "result.json").write_text(json.dumps(summary, indent=2) + "\n")
    print(json.dumps({"status": "PASS", "faults": len(results),
                      "restored_files": len(original)}))


if __name__ == "__main__":
    main()
