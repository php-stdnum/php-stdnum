#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Run real Symfony kernel/attribute contracts in an isolated Composer application.

Example: python3 tests/Integration/symfony/run.py --work-dir=/data/verification/session/symfony74 \
    --symfony=7.4 --php=/usr/bin/php8.3
Use --without-translation for a validator-only optional-component lane.
Add --with-serializer for real nested DTO, masked/canonical and opt-in kernel tests.
--generate-fixture rebuilds both validation attributes and typed Serializer DTOs.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import xml.etree.ElementTree as ET

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from verification_storage import add_storage_arguments, argument_identity, checked_run, runtime_identity, workspace_from_args
from composer_mirror import configure_repository
from host_source_bridge import complete_application_host, host_test_counts, verify_installed_runtime


def execute(command, cwd, environment, logfile):
    return checked_run(command, cwd, environment, logfile)


def snapshot(source, destination):
    paths = subprocess.check_output(
        ["git", "ls-files", "--cached", "--others", "--exclude-standard", "-z"], cwd=source
    ).split(b"\0")
    receipt = {}
    for raw in paths:
        if not raw:
            continue
        relative = os.fsdecode(raw)
        path = source / relative
        if not path.is_file():
            continue
        if any(part in {"vendor", ".git", "var", "build", ".phpunit.cache", ".pest"} for part in Path(relative).parts):
            continue
        target = destination / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
        receipt[relative] = hashlib.sha256(path.read_bytes()).hexdigest()
        if receipt[relative] != hashlib.sha256(target.read_bytes()).hexdigest():
            raise RuntimeError(f"Snapshot copy differs: {relative}")
    if len(receipt) < 882:
        raise RuntimeError(f"Incomplete package snapshot: {len(receipt)} files")
    return receipt


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--processes", type=int, default=28, metavar="N", help="Number of parallel test workers")
    parser.add_argument("--work-dir", type=Path)
    parser.add_argument("--symfony", choices=["6.4", "7.0", "7.4", "8.0", "8.1", "8.2"], default="7.4")
    parser.add_argument("--php", default="php")
    parser.add_argument("--without-translation", action="store_true")
    parser.add_argument("--with-forms", action="store_true")
    parser.add_argument("--with-serializer", action="store_true")
    parser.add_argument("--without-validator", action="store_true")
    parser.add_argument("--installation-only", action="store_true")
    parser.add_argument("--prefer-lowest", action="store_true")
    parser.add_argument("--phpunit", action="store_true", help="Use compatible PHPUnit/ParaTest without Pest's newer Console requirement")
    parser.add_argument("--generate-serializer-fixture", action="store_true")
    parser.add_argument("--cached-repository", type=Path)
    parser.add_argument("--repository-url", help="Qualified loopback dependency transport repository")
    parser.add_argument("--generate-fixture", action="store_true")
    add_storage_arguments(parser)
    args = parser.parse_args()
    if args.processes < 1:
        parser.error("--processes must be positive")
    if args.cached_repository and args.repository_url:
        parser.error("Choose one explicit dependency repository")
    source = Path(__file__).resolve().parents[3]
    php = shutil.which(args.php)
    composer = shutil.which("composer")
    if not php or not composer:
        raise RuntimeError("PHP and Composer must be available.")
    if args.generate_serializer_fixture:
        subprocess.run([php, "-r", 'require "vendor/autoload.php"; require "tests/Integration/symfony/SerializerFixtureGenerator.php"; '
                        'file_put_contents("tests/Integration/symfony/RegisteredIdentifiers.generated.php", '
                        'Stdnum\\Tests\\Integration\\SymfonyApplication\\SerializerFixtureGenerator::generate());'], cwd=source, check=True)
        return
    if args.generate_fixture:
        subprocess.run([php, "-r", 'require "vendor/autoload.php"; require "tests/Integration/symfony/AttributeFixtureGenerator.php"; '
                        'file_put_contents("tests/Integration/symfony/RegisteredSubmission.generated.php", '
                        'Stdnum\\Tests\\Integration\\SymfonyApplication\\AttributeFixtureGenerator::generate()); '
                        'require "tests/Integration/symfony/SerializerFixtureGenerator.php"; '
                        'file_put_contents("tests/Integration/symfony/RegisteredIdentifiers.generated.php", '
                        'Stdnum\\Tests\\Integration\\SymfonyApplication\\SerializerFixtureGenerator::generate());'], cwd=source, check=True)
        return
    if args.work_dir is None:
        parser.error("--work-dir is required unless --generate-fixture is used")
    work = args.work_dir.resolve()
    storage = workspace_from_args(args, source, work)
    environment = storage.environment()
    environment.update(COMPOSER_AUTH='{}', COMPOSER_HOME=str(work / 'composer-home'))
    package = work / "package"
    receipt = storage.snapshot()
    (work / "source-sha256.json").write_text(json.dumps(receipt, indent=2) + "\n")
    manifest = json.loads((source / "tests/Integration/symfony/composer.json").read_text())
    manifest["name"] = "stdnum-tests/symfony-" + args.symfony.replace(".", "-")
    manifest["repositories"][0]["url"] = str(package)
    for name in ["symfony/framework-bundle", "symfony/translation", "symfony/validator"]:
        manifest["require"][name] = args.symfony + ".*"
    for component in ["config", "dependency-injection", "http-kernel", "http-foundation"]:
        manifest["require"]["symfony/" + component] = args.symfony + ".*"
    if args.without_translation:
        del manifest["require"]["symfony/translation"]
    if args.without_validator:
        del manifest["require"]["symfony/validator"]
        if not args.installation_only:
            parser.error("--without-validator needs --installation-only")
    if not args.without_validator:
        manifest["require-dev"]["symfony/yaml"] = args.symfony + ".*"
    if args.with_forms:
        manifest["require"]["symfony/form"] = args.symfony + ".*"
    if args.with_serializer:
        manifest["require"]["symfony/serializer"] = args.symfony + ".*"
        manifest["require"]["symfony/property-info"] = args.symfony + ".*"
        manifest["require"]["symfony/property-access"] = args.symfony + ".*"
        # The component itself is optional. Static analysis of the nullable
        # translator signature needs its contracts even in a host without the
        # Validator/Translation components that ordinarily provide them.
        manifest["require-dev"]["symfony/translation-contracts"] = "^3.0"
    version = subprocess.check_output([php, "-r", "echo PHP_VERSION;"], env=environment, text=True)
    manifest["config"]["platform"] = {"php": version}
    if args.phpunit:
        del manifest["require-dev"]["pestphp/pest"]
        manifest["require-dev"]["phpunit/phpunit"] = "^11.5"
        manifest["require-dev"]["brianium/paratest"] = "^7.8"
        manifest["config"]["allow-plugins"] = {}
    if args.cached_repository:
        manifest["repositories"].extend([
            {"type": "composer", "url": args.cached_repository.resolve().as_uri()},
            {"packagist.org": False},
        ])
    if args.repository_url:
        configure_repository(manifest, args.repository_url)
        environment.pop("COMPOSER_DISABLE_NETWORK", None)
    environment["STDNUM_SYMFONY_ENV"] = str(work)
    environment["STDNUM_SYMFONY_FORMS"] = "1" if args.with_forms else "0"
    environment["STDNUM_SYMFONY_SERIALIZER"] = "1" if args.with_serializer else "0"
    environment["STDNUM_SYMFONY_VALIDATOR"] = "0" if args.without_validator else "1"
    environment["COMPOSER_MIRROR_PATH_REPOS"] = "1"
    environment["COMPOSER_HOME"] = str(work / "composer-home")
    if args.cached_repository:
        environment["COMPOSER_DISABLE_NETWORK"] = "1"
    shim = work / "php-bin"
    php_link = shim / "php"
    storage.qualify({'manifest': manifest, 'arguments': argument_identity(args)}, runtime_identity(php, environment))
    shim.mkdir(exist_ok=True)
    if php_link.is_symlink() or php_link.exists():
        php_link.unlink()
    php_link.symlink_to(php)
    environment["PATH"] = str(shim) + os.pathsep + environment.get("PATH", "")
    (work / "composer.json").write_text(json.dumps(manifest, indent=4) + "\n")
    resolution = [php, composer, "update", "--prefer-dist", "--no-progress", "--no-interaction", "--no-scripts"]
    if args.prefer_lowest:
        resolution.append("--prefer-lowest")
    if not storage.reuse:
        execute(resolution, work, environment, work / "install.log")
        execute([php, composer, "reinstall", "php-stdnum/php-stdnum", "--prefer-dist", "--no-progress", "--no-interaction", "--no-scripts"], work, environment, work / "reinstall.log")
    execute([php, composer, "validate", "--strict"], work, environment, work / "composer-validate.log")
    execute([php, composer, "check-platform-reqs"], work, environment, work / "platform.log")
    installed = work / "vendor/php-stdnum/php-stdnum"
    runtime = verify_installed_runtime(source, package, installed, receipt)
    production_files = len(runtime)
    if production_files < 300:
        raise RuntimeError(f"Incomplete production source population: {production_files}")
    fixture = package / "tests/Integration/symfony"
    configuration = work / "phpunit.generated.xml"
    config_tree = ET.parse(fixture / "phpunit.xml")
    config_root = config_tree.getroot()
    config_root.set("bootstrap", str(fixture / "bootstrap.php"))
    config_root.set("cacheDirectory", str(work / "var/phpunit"))
    config_root.set("{http://www.w3.org/2001/XMLSchema-instance}noNamespaceSchemaLocation", str(work / "vendor/phpunit/phpunit/phpunit.xsd"))
    for testfile in config_tree.findall("testsuites/testsuite/file"):
        testfile.text = str(fixture / testfile.text)
    suite = config_tree.find("testsuites/testsuite")
    if args.installation_only:
        for child in list(suite):
            suite.remove(child)
    ET.SubElement(suite, "file").text = str(fixture / "InstallationSuite.php")
    ET.SubElement(suite, "file").text = str(fixture / "OptionalLoadingTest.php")
    if args.with_forms and not args.installation_only:
        suite = config_tree.find("testsuites/testsuite")
        if not args.phpunit:
            ET.SubElement(suite, "file").text = str(package / "tests/Integration/SymfonyFormTest.php")
        ET.SubElement(suite, "file").text = str(fixture / "FormApplicationSuite.php")
    if args.with_serializer and not args.installation_only:
        suite = config_tree.find("testsuites/testsuite")
        if not args.phpunit:
            ET.SubElement(suite, "file").text = str(package / "tests/Integration/SymfonySerializerTest.php")
        ET.SubElement(suite, "file").text = str(fixture / "SerializerApplicationSuite.php")
    config_tree.write(configuration, encoding="unicode", xml_declaration=True)
    if args.phpunit:
        application = [php, str(work / "vendor/bin/paratest"), "-p", str(args.processes), "--configuration=" + str(configuration), "--log-junit=" + str(work / "junit.xml")]
    else:
        application = [php, str(work / "vendor/bin/pest"), "--ci", "--configuration=" + str(configuration), "--parallel", f"--processes={args.processes}", "--compact", "--log-junit=" + str(work / "junit.xml")]
    execute(application, fixture, environment, work / "application.log")
    counts = host_test_counts(work / "junit.xml", config_tree)
    analysis = work / "phpstan.neon"
    analysis.write_text("parameters:\n    level: max\n    paths:\n"
                        + "        - " + str(installed / "src/Symfony") + "\n"
                        + "        - " + str(installed / "src/RO/Cnp/Symfony") + "\n"
                        + "    tmpDir: " + str(work / "var/phpstan") + "\n"
                        + "    excludePaths:\n        - " + str(installed / "src/Symfony/Doctrine") + "\n"
                        + ("        - " + str(installed / "src/Symfony/Validator") + "\n        - " + str(installed / "src/RO/Cnp/Symfony") + "\n" if args.without_validator else "")
                        + ("" if args.with_forms else "        - " + str(installed / "src/Symfony/Form") + "\n")
                        + ("" if args.with_serializer else "        - " + str(installed / "src/Symfony/Serializer") + "\n"))
    execute([php, str(work / "vendor/bin/phpstan"), "analyse", "-c", str(analysis), "--no-progress"], work, environment, work / "phpstan.log")
    packages = json.loads((work / "vendor/composer/installed.json").read_text())["packages"]
    versions = {p["name"]: p["version"] for p in packages if p["name"].startswith("symfony/")}
    for relative, digest in receipt.items():
        if hashlib.sha256((package / relative).read_bytes()).hexdigest() != digest:
            raise RuntimeError(f"Application execution modified package snapshot: {relative}")
        if relative in runtime:
            if hashlib.sha256((installed / relative).read_bytes()).hexdigest() != digest:
                raise RuntimeError(f"Application execution modified installed production file: {relative}")
    inventory = {p["name"]: {"version": p["version"], "reference": p.get("dist", {}).get("reference", p.get("source", {}).get("reference")), "require": p.get("require", {})} for p in packages}
    (work / "installed-packages.json").write_text(json.dumps(inventory, indent=2) + "\n")
    result = {"php": version, "php_binary": php, "frameworks": versions, "translation": not args.without_translation, "forms": args.with_forms, "serializer": args.with_serializer, "validator": not args.without_validator, "installation_only": args.installation_only, "prefer_lowest": args.prefer_lowest, "test_runner": f"ParaTest {args.processes}" if args.phpunit else f"Pest {args.processes}", **counts, "source_files": len(receipt), "production_files": production_files,
              "source": str(installed / "src"), "adapter_phpstan": "PASS", "composer_strict": "PASS", "platform": "PASS",
              "lock_sha256": hashlib.sha256((work / "composer.lock").read_bytes()).hexdigest(),
              "source_sha256": hashlib.sha256(json.dumps(receipt, sort_keys=True, separators=(",", ":")).encode()).hexdigest(),
              "dependency_inventory": str(work / "installed-packages.json"), "resolution": resolution}
    (work / "result.json").write_text(json.dumps(result, indent=2) + "\n")
    complete_application_host(storage, result, receipt)
    storage.close()
    print(json.dumps(result))


if __name__ == "__main__":
    try:
        main()
    except (RuntimeError, subprocess.CalledProcessError) as error:
        print(error, file=sys.stderr)
        sys.exit(1)
