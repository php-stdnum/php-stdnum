#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Run physical optional Doctrine environments with real SQLite, ORM and Bundle contracts."""
from pathlib import Path
import argparse
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import xml.etree.ElementTree as ET

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from verification_storage import add_storage_arguments, argument_identity, checked_run, runtime_identity, workspace_from_args
from composer_mirror import configure_repository
from host_source_bridge import complete_application_host, host_test_counts, verify_installed_runtime


def execute(command, cwd, environment, log):
    return checked_run(command, cwd, environment, log)


def snapshot(source, destination):
    paths = subprocess.check_output(["git", "ls-files", "--cached", "--others", "--exclude-standard", "-z"], cwd=source).split(b"\0")
    receipt = {}
    for raw in paths:
        if not raw:
            continue
        relative = os.fsdecode(raw)
        path = source / relative
        if not path.is_file() or any(part in {"vendor", ".git", "var", "build", ".phpunit.cache", ".pest"} for part in Path(relative).parts):
            continue
        target = destination / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
        receipt[relative] = hashlib.sha256(path.read_bytes()).hexdigest()
        if receipt[relative] != hashlib.sha256(target.read_bytes()).hexdigest():
            raise RuntimeError(f"Snapshot differs: {relative}")
    if len(receipt) < 933:
        raise RuntimeError("Incomplete package snapshot")
    return receipt


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--processes", type=int, default=28, metavar="N", help="Number of parallel test workers")
    parser.add_argument("--work-dir", type=Path, required=True)
    parser.add_argument("--dbal", choices=["3.10", "4.5", "4.6"], default="4.5")
    parser.add_argument("--dbal-only", action="store_true")
    parser.add_argument("--bundle", choices=["none", "2", "3"], default="none")
    parser.add_argument("--symfony", choices=["6.4", "7.4", "8.1", "8.2"], default="7.4")
    parser.add_argument("--orm-version", default="^3.7")
    parser.add_argument("--bundle-version", help="An explicit compatible constraint for a lower-API lane")
    parser.add_argument("--prefer-lowest", action="store_true")
    parser.add_argument("--with-package", action="append", default=[], help="Composer temporary package constraint, e.g. doctrine/dbal:3.10.0")
    parser.add_argument("--phpunit", action="store_true", help="Use PHPUnit/ParaTest Bundle contracts where Pest's Console requirement conflicts")
    parser.add_argument("--php", default="php")
    parser.add_argument("--cached-repository", type=Path)
    parser.add_argument("--repository-url", help="Qualified loopback dependency transport repository")
    parser.add_argument("--sqlite-module-dir", type=Path)
    parser.add_argument("--database-config", type=Path, help="Additional tests against an explicitly supplied disposable PostgreSQL/MySQL database")
    add_storage_arguments(parser)
    args = parser.parse_args()
    if args.processes < 1:
        parser.error("--processes must be positive")
    if args.cached_repository and args.repository_url:
        parser.error("Choose one explicit dependency repository")
    if args.dbal_only and args.bundle != "none":
        parser.error("A standalone DBAL environment cannot enable DoctrineBundle")
    if args.bundle == "3" and args.dbal == "3.10":
        parser.error("DoctrineBundle 3 requires DBAL 4")
    if args.bundle == "2" and args.symfony.startswith("8."):
        parser.error("DoctrineBundle 2 does not admit Symfony 8")
    if args.database_config and args.dbal_only:
        parser.error("The additional external-platform contracts require the ORM application lane")
    if args.phpunit and (args.bundle == "none" or args.database_config):
        parser.error("The PHPUnit application harness requires a Bundle lane without the additional external database suite")
    source = Path(__file__).resolve().parents[3]
    work = args.work_dir.resolve()
    php = shutil.which(args.php)
    composer = shutil.which("composer")
    if not php or not composer:
        raise RuntimeError("PHP and Composer are required")
    storage = workspace_from_args(args, source, work)
    package = work / "package"
    receipt = storage.snapshot()
    (work / "source-sha256.json").write_text(json.dumps(receipt, indent=2) + "\n")
    environment = storage.environment()
    environment.update(COMPOSER_AUTH='{}', COMPOSER_HOME=str(work / 'composer-home'))
    shim = work / "php-bin"
    link = shim / "php"
    if args.sqlite_module_dir:
        scan = work / "php-ini"
        module = args.sqlite_module_dir.resolve()
        contents = f"extension={module / 'pdo_sqlite.so'}\nextension={module / 'sqlite3.so'}\n"
        if storage.reuse:
            if not (scan / "sqlite.ini").is_file() or (scan / "sqlite.ini").read_text() != contents:
                raise RuntimeError("Different SQLite runtime configuration requires a separate workspace")
        else:
            scan.mkdir(exist_ok=True)
            (scan / "sqlite.ini").write_text(contents)
        original_scan = environment.get("PHP_INI_SCAN_DIR", "")
        environment["PHP_INI_SCAN_DIR"] = original_scan + os.pathsep + str(scan)
    version = subprocess.check_output([php, "-r", "echo PHP_VERSION;"], cwd=work, env=environment, text=True).strip()
    manifest = json.loads((source / "tests/Integration/doctrine/composer.json").read_text())
    manifest["name"] = "stdnum-tests/doctrine-dbal" + args.dbal.replace(".", "-") + "-bundle" + args.bundle
    manifest["repositories"][0]["url"] = str(package)
    manifest["require"]["doctrine/dbal"] = args.dbal + ".*"
    exact = lambda value: value is not None and re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", value)
    temporary_pins = list(args.with_package)
    manifest["require"]["doctrine/orm"] = "^3.7" if exact(args.orm_version) else args.orm_version
    if exact(args.orm_version):
        temporary_pins.append("doctrine/orm:" + args.orm_version)
    manifest["require"]["symfony/cache"] = args.symfony + ".*"
    manifest["config"]["platform"] = {"php": version}
    if args.phpunit:
        del manifest["require-dev"]["pestphp/pest"]
        manifest["require-dev"]["phpunit/phpunit"] = "^11.5"
        manifest["require-dev"]["brianium/paratest"] = "^7.8"
    if args.dbal_only:
        for name in ["doctrine/orm", "doctrine/migrations", "symfony/cache"]:
            del manifest["require"][name]
    if args.bundle != "none":
        bundle_range = "^2.18" if args.bundle == "2" else "^3.3"
        manifest["require"]["doctrine/doctrine-bundle"] = bundle_range if exact(args.bundle_version) else args.bundle_version or bundle_range
        if exact(args.bundle_version):
            temporary_pins.append("doctrine/doctrine-bundle:" + args.bundle_version)
        for component in ["framework-bundle", "config", "filesystem", "dependency-injection", "http-kernel", "doctrine-bridge", "console"]:
            manifest["require"]["symfony/" + component] = args.symfony + ".*"
    if args.cached_repository:
        manifest["repositories"].extend([{"type": "composer", "url": args.cached_repository.resolve().as_uri()}, {"packagist.org": False}])
        environment["COMPOSER_DISABLE_NETWORK"] = "1"
    if args.repository_url:
        configure_repository(manifest, args.repository_url)
        environment.pop("COMPOSER_DISABLE_NETWORK", None)
    environment["COMPOSER_MIRROR_PATH_REPOS"] = "1"
    storage.qualify({'manifest': manifest, 'arguments': argument_identity(args)}, runtime_identity(php, environment))
    shim.mkdir(exist_ok=True)
    if link.exists() or link.is_symlink():
        link.unlink()
    link.symlink_to(php)
    environment["PATH"] = str(shim) + os.pathsep + environment.get("PATH", "")
    (work / "composer.json").write_text(json.dumps(manifest, indent=4) + "\n")
    resolution = [php, composer, "update", "--prefer-dist", "--no-progress", "--no-interaction", "--no-scripts"]
    if args.prefer_lowest:
        resolution.append("--prefer-lowest")
    resolution.extend("--with=" + constraint for constraint in temporary_pins)
    if not storage.reuse:
        execute(resolution, work, environment, work / "install.log")
        execute([php, composer, "reinstall", "php-stdnum/php-stdnum", "--prefer-dist", "--no-progress", "--no-interaction", "--no-scripts"], work, environment, work / "reinstall.log")
    installed = work / "vendor/php-stdnum/php-stdnum"
    production = verify_installed_runtime(source, package, installed, receipt)
    environment["STDNUM_DOCTRINE_ENV"] = str(work)
    environment["STDNUM_DOCTRINE_PACKAGE"] = str(installed)
    if args.database_config:
        environment["STDNUM_DOCTRINE_DATABASE_CONFIG"] = str(args.database_config.resolve(strict=True))
    fixture = package / "tests/Integration/doctrine"
    configuration = work / "phpunit.generated.xml"
    tree = ET.parse(fixture / "phpunit.xml")
    tree.getroot().set("bootstrap", str(fixture / "bootstrap.php"))
    suite = tree.find("testsuites/testsuite")
    for testfile in list(suite):
        if args.dbal_only and testfile.text == "ApplicationSuite.php":
            suite.remove(testfile)
        else:
            testfile.text = str((fixture / testfile.text).resolve())
    if args.bundle != "none":
        ET.SubElement(suite, "file").text = str(fixture / "BundleSuite.php")
    if args.database_config:
        ET.SubElement(suite, "file").text = str(fixture / "ExternalPlatformSuite.php")
    if args.phpunit:
        for testfile in list(suite):
            suite.remove(testfile)
        ET.SubElement(suite, "file").text = str(fixture / "BundleCompatibilitySuite.php")
    tree.write(configuration, encoding="unicode", xml_declaration=True)
    runner = [php, str(work / "vendor/bin/paratest"), "-p", str(args.processes)] if args.phpunit else [php, str(work / "vendor/bin/pest"), "--ci", "--parallel", f"--processes={args.processes}", "--compact"]
    execute(runner + ["--configuration=" + str(configuration), "--log-junit=" + str(work / "junit.xml")], fixture, environment, work / "application.log")
    counts = host_test_counts(work / "junit.xml", tree)
    analysis = work / "phpstan.neon"
    analysis_paths = [installed / "src/Doctrine"]
    if args.bundle != "none":
        analysis_paths.append(installed / "src/Symfony/Doctrine")
    analysis.write_text("parameters:\n    level: max\n    paths:\n" + "".join("        - " + str(path) + "\n" for path in analysis_paths) + "    tmpDir: " + str(work / "var/phpstan") + "\n")
    execute([php, str(work / "vendor/bin/phpstan"), "analyse", "-c", str(analysis), "--no-progress"], work, environment, work / "phpstan.log")
    execute([php, composer, "validate", "--strict"], work, environment, work / "composer-validate.log")
    execute([php, composer, "check-platform-reqs"], work, environment, work / "platform.log")
    audit = work / "packagist-audit"
    audit.mkdir(exist_ok=True)
    audit_manifest = dict(manifest)
    audit_manifest.pop("repositories", None)
    (audit / "composer.json").write_text(json.dumps(audit_manifest, indent=4) + "\n")
    shutil.copyfile(work / "composer.lock", audit / "composer.lock")
    audit_environment = dict(environment)
    audit_environment.pop("COMPOSER_DISABLE_NETWORK", None)
    audit_output = execute([php, composer, "audit", "--locked", "--format=json"], audit, audit_environment, audit / "audit.json")
    security = json.loads(audit_output)
    if security.get("advisories") or security.get("abandoned"):
        raise RuntimeError("Actual Packagist audit reported advisories/abandoned dependencies")
    packages = json.loads((work / "vendor/composer/installed.json").read_text())["packages"]
    versions = {p["name"]: p["version"] for p in packages}
    if args.dbal_only and any(name in versions for name in ["doctrine/orm", "doctrine/migrations", "doctrine/doctrine-bundle", "symfony/framework-bundle"]):
        raise RuntimeError("A standalone DBAL environment pulled an application framework")
    for relative, digest in receipt.items():
        if hashlib.sha256((package / relative).read_bytes()).hexdigest() != digest:
            raise RuntimeError(f"Execution changed the package snapshot: {relative}")
    for relative, digest in production.items():
        if hashlib.sha256((installed / relative).read_bytes()).hexdigest() != digest:
            raise RuntimeError(f"Execution changed the installed source: {relative}")
    lock_digest = hashlib.sha256((work / "composer.lock").read_bytes()).hexdigest()
    result = {"php": version, "php_binary": str(Path(php).resolve()), "dbal_only": args.dbal_only, "bundle": args.bundle, "symfony": args.symfony if args.bundle != "none" else None,
              "prefer_lowest": args.prefer_lowest, "versions": versions, **counts,
              "source_head": subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=source, text=True).strip(),
              "source_files": len(receipt), "production_files": len(production), "source_snapshot_sha256": hashlib.sha256(json.dumps(receipt, sort_keys=True).encode()).hexdigest(),
              "source": str(installed / "src"), "composer_resolution": "PASS", "composer_strict": "PASS", "platform": "PASS", "lock_sha256": lock_digest,
              "adapter_phpstan": "PASS", "actual_packagist_advisories": 0,
              "features": {"dbal": True, "orm": not args.dbal_only, "migrations": not args.dbal_only, "doctrine_bundle": args.bundle != "none", "sqlite": True},
              "resolution_argv": resolution, "analysis_paths": [str(path) for path in analysis_paths]}
    if args.database_config:
        code = "require 'vendor/autoload.php'; $parameters = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR); $connection = Doctrine\\DBAL\\DriverManager::getConnection($parameters); echo json_encode(['driver' => $parameters['driver'], 'server' => $connection->getNativeConnection()->getAttribute(PDO::ATTR_SERVER_VERSION), 'database' => $parameters['dbname']]), PHP_EOL; $connection->close();"
        result["external_database"] = json.loads(execute([php, "-r", code, str(args.database_config.resolve())], work, environment, work / "external-platform.json"))
    (work / "dependencies.json").write_text(json.dumps(packages, indent=2) + "\n")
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
