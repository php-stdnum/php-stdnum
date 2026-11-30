#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove focused Form contracts fail on applied faults in an isolated installed package.

Run after run.py --with-forms: python3 tests/Integration/symfony/verify-form-faults.py
    --application=/tmp/stdnum-form-app --out=/tmp/stdnum-form-faults --php=php8.3
The repository sources are never mutated. Every fault is byte-proven, restored,
and followed by a complete green population at the end.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET


def digest(data):
    return hashlib.sha256(data).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--application", type=Path, required=True)
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    application = args.application.resolve()
    repository = Path(__file__).resolve().parents[3]
    if application == repository or repository in application.parents:
        raise RuntimeError("Fault controls require an isolated application outside the repository.")
    source = application / "vendor/php-stdnum/php-stdnum"
    if not source.is_dir() or source.is_symlink() or source.resolve() != source:
        raise RuntimeError("Fault controls require a physical package installation.")
    output = args.out.resolve()
    output.mkdir(parents=True, exist_ok=True)
    php = shutil.which(args.php)
    if not php:
        raise RuntimeError("The selected PHP runtime is unavailable.")
    environment = os.environ.copy()
    environment["STDNUM_SYMFONY_ENV"] = str(application)
    environment["STDNUM_SYMFONY_FORMS"] = "1"
    environment["PATH"] = str(application / "php-bin") + os.pathsep + environment.get("PATH", "")
    fixture = application / "package/tests/Integration/symfony"
    configuration = application / "phpunit.generated.xml"
    if not fixture.is_dir() or not configuration.is_file():
        raise RuntimeError("Build the complete Form application before running fault controls.")

    metadata = json.loads((application / "result.json").read_text())
    if metadata.get("forms") is not True or metadata.get("test_runner") != "Pest 28" or type(metadata.get("serializer")) is not bool:
        raise RuntimeError("A completed Pest Form application with explicit Serializer configuration is required.")
    # Installation/optional14 + kernel14 + native Form79/application Form3,
    # plus native Serializer142/application Serializer8 when enabled.
    expected_tests = 110 + (150 if metadata["serializer"] else 0)
    environment["STDNUM_SYMFONY_SERIALIZER"] = "1" if metadata["serializer"] else "0"
    loaded = subprocess.check_output([php, "-r", 'require "vendor/autoload.php"; echo count(Stdnum\\Registry\\Registry::all());'], cwd=application, env=environment, text=True)
    if loaded != "76":
        raise RuntimeError("The Form fault host must load all 76 registered types.")

    def run(label, selection=None, population=None):
        junit = output / (label + ".xml")
        command = [php, str(application / "vendor/bin/pest"), "--configuration=" + str(configuration),
                   "--parallel", "--processes=28", "--compact", "--log-junit=" + str(junit)]
        if selection is not None:
            command.append("--filter=" + selection)
        population = expected_tests if population is None else population
        with (output / (label + ".log")).open("wb") as logfile:
            result = subprocess.run(command, cwd=fixture, env=environment, stdout=logfile, stderr=subprocess.STDOUT)
        if not junit.is_file():
            raise RuntimeError("Missing executed test population: " + label)
        suites = ET.parse(junit).getroot().findall("testsuite")
        counts = {key: sum(int(s.get(key, "0")) for s in suites) for key in ["tests", "failures", "errors", "skipped", "assertions"]}
        if counts["tests"] != population or counts["errors"] or counts["skipped"] or counts["assertions"] == 0:
            raise RuntimeError("Incomplete/error population for " + label + ": " + str(counts))
        return {"exit": result.returncode, **counts}

    baseline = run("baseline")
    if baseline["exit"] or baseline["failures"]:
        raise RuntimeError("The baseline must pass before faults are applied.")
    transformer = "src/Symfony/Form/DataTransformer/IdentifierToStringTransformer.php"
    field = "src/Symfony/Form/Type/IdentifierType.php"
    extension = "src/Symfony/DependencyInjection/StdnumExtension.php"
    faults = [
        ("second-parse", transformer,
         "return $this->formatter === null ? $value->compact() : ($this->formatter)($value);",
         "$this->codec->parse($value);\n        return $this->formatter === null ? $value->compact() : ($this->formatter)($value);", 1),
        ("trace-argument", transformer,
         "public function reverseTransform(#[\\SensitiveParameter] mixed $value)",
         "public function reverseTransform(mixed $value)", 1),
        ("editable-mask", transformer,
         "['Raw', 'Separated']", "['Raw', 'Separated', 'Masked']", 1),
        ("host-trimming", field,
         "'trim' => false", "'trim' => true", 1),
        ("form-service-tag", extension,
         "->addTag('form.type')", "->addTag('stdnum.discarded_form.type')", 1),
        ("optional-empty", transformer,
         "$value === null || $value === ''", "false", 1),
    ]
    records = []
    for label, relative, before, after, expected in faults:
        path = source / relative
        original = path.read_bytes()
        if original.decode().count(before) != expected:
            raise RuntimeError("Fault target changed: " + label)
        modified = original.decode().replace(before, after).encode()
        # A true trim default also needs the altered allowed-value configuration.
        if label == "host-trimming":
            token = "$resolver->setAllowedValues('trim', [false]);"
            if modified.decode().count(token) != 1:
                raise RuntimeError("Trim option target changed.")
            modified = modified.decode().replace(token, "$resolver->setAllowedValues('trim', [true]);").encode()
        if digest(modified) == digest(original):
            raise RuntimeError("The mutation did not alter bytes: " + label)
        try:
            path.write_bytes(modified)
            if path.read_bytes() != modified:
                raise RuntimeError("Applied mutation bytes differ: " + label)
            # The missing tag is asserted before form creation in this test.
            # Other full-host tests dereference the deliberately absent service,
            # which is an error rather than an assertion about registration.
            result = run(label, "testCompiledBundleFactorySubmitsEveryRegisteredTypeAndPreservesInvalidView|Compiled bundle factory submits every registered type and preserves invalid view", 1) if label == "form-service-tag" else run(label)
            if result["exit"] == 0 or result["failures"] == 0:
                raise RuntimeError("Fault did not produce assertion failures: " + label)
            records.append({"fault": label, "path": relative, "before_sha256": digest(original),
                            "fault_sha256": digest(modified), "applied": True, **result})
        finally:
            path.write_bytes(original)
            if path.read_bytes() != original:
                raise RuntimeError("Exact restoration failed: " + label)
        restored_control = run(label + "-restored")
        if restored_control["exit"] or restored_control["failures"]:
            raise RuntimeError("The restored population must pass: " + label)
        records[-1]["restored_control"] = restored_control
    restored = run("restored")
    if restored["exit"] or restored["failures"]:
        raise RuntimeError("The restored population must pass.")
    result = {"baseline": baseline, "faults": records, "restored": restored,
              "faults_detected": len(records), "restoration": "byte-identical", "source": str(source)}
    (output / "result.json").write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result))


if __name__ == "__main__":
    main()
