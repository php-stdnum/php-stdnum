# SPDX-License-Identifier: MIT
"""Prepare an identity-qualified inner Process cap; use checked_run for outer budgets.

Private copies of Pest MutationTest, BootOverrides and its printable-name matcher receive the
qualified capture/large-filter hooks. Parent-only leaked flags are removed;
workers use the parent PHP explicitly and preserve exact native OR terms.
Vendor/source, selectors, mutators, parent workers, timeouts and score rules stay
unchanged. More than1MiB on either child stream invalidates the entire run. The
callback clears each delivered Symfony spool batch and retains counters only.
"""
from pathlib import Path
import hashlib
import json
import os
import argparse
import shutil
import sys
import uuid

OUTPUT_CAP = 1048576
# Literal flags of the audited composer test:mutation:core alias.
CORE_FLAGS = ["--mutate", "--parallel", "--everything", "--covered-only", "--path=src/Algorithm,src/Support", "--min=0"]
QUALIFIED = {
    "nunomaduro/collision": (
        "v8.9.6", "68806f9257968f23775bee62970cb90925b79d51",
        "vendor/nunomaduro/collision/src/Adapters/Phpunit/Printers/DefaultPrinter.php",
        "1b2524b86d591c09cdd1e91c40e48ded780ac99051f579aa2e7a0ae9d2204ac9",
    ),
    "brianium/paratest": (
        "v7.8.6", "58988a27ede69f89a1dcc27a6af6b1e1c3936df0",
        "vendor/brianium/paratest/src/Coverage/CoverageMerger.php",
        "3286943295a55bf3d17302404a284025fc916092591203712c3153e6f5e7f88a",
    ),
    "phpunit/php-code-coverage": (
        "11.0.12", "2c1ed04922802c15e1de5d7447b4856de949cf56",
        "vendor/phpunit/php-code-coverage/src/Report/PHP.php",
        "f76ca0a6ffe64094cb678e5c5f8e77c077c8c76620de65eeaea996c22e65e25a",
    ),
    "pestphp/pest": (
        "v3.8.7", "f108313b52e8c28dc7121ce34303f817a3790202",
        "vendor/pestphp/pest/src/Bootstrappers/BootOverrides.php",
        "2036884d62943eba2336d2f811e23d6e4481c6a4f2dd93deeaa2a3a83350daff",
    ),
    "pestphp/pest-plugin-mutate": (
        "v3.0.5", "e10dbdc98c9e2f3890095b4fe2144f63a5717e08",
        "vendor/pestphp/pest-plugin-mutate/src/MutationTest.php",
        "6a7bac32e37af5d0d01ae73c3f2a01591ed5f3124cbcf0dc67c1cd1d88c09f87",
    ),
    "phpunit/phpunit": (
        "11.5.56", "5f83edffa6967c3db468d48a695ec7bcb02e9256",
        "vendor/phpunit/phpunit/src/Runner/Filter/NameFilterIterator.php",
        "53c246e5f416a39817ac81124cdd64ea8403038d01d7a202e1ffa486fbdf3fa7",
    ),
}
COMPACT_PRINTER = {
    "class": r"NunoMaduro\Collision\Adapters\Phpunit\Printers\DefaultPrinter",
    "sha256": QUALIFIED["nunomaduro/collision"][3],
    "compact": True,
}

# The PHP 8.3 and 8.4+ graphs use different Process releases. The two
# pipe implementations used on Unix have identical bytes in all three.
PROCESS_RELEASES = {
    "v7.4.24": ("e88ac51768062ad548bf2f900c52231e7e83e475",
                "c4a4694d1288394d9d5e0a156e9f53cd94f1478ca1a088fa2e405b2a6aa1e197"),
    "v8.1.10": ("08aa69fa0998bb65a089f9e148a2c0f8b391398e",
                "493cb68cf07f7f76662869da29cf9d90ab98bb97c77c8d46127e22cfe485a1e1"),
    "v8.1.12": ("4969fe2cf92f0075b070ab2bc0faef2734114bae",
                "e57b70a7f97d2f1aac504cb60f3cac54da982dccb9345b295942b5dc61502668"),
}
COVERAGE_HASHES = {
    "vendor/brianium/paratest/src/WrapperRunner/WrapperWorker.php": "35109d66271a2854de6503ea1d079a69c357cc9709d515fe04ba63bc255d9fdc",
    "vendor/phpunit/php-code-coverage/src/CodeCoverage.php": "9371824d0116da6487dbd5a1aeda2ffcba79232dca86012bb33996ad9be9b794",
    "vendor/phpunit/php-code-coverage/src/Data/ProcessedCodeCoverageData.php": "942c5768e09f449f9bcc52a4dd2c7ae46c71f63116d41f72dd13c53cbeba5af4",
}
PIPE_HASHES = {
    "vendor/symfony/process/Pipes/UnixPipes.php": "55a1b13c6845ca9e7265ae07c954ca96d64f98b03bbf60a59c9d97f0760d750a",
    "vendor/symfony/process/Pipes/AbstractPipes.php": "d093303f2cb056ac595af7d0d9a0d819bfe32d0aa74f5cc6f320e6aee77bfe61",
}


class MutationResourceError(RuntimeError):
    """The run is unqualified, never a mutation kill or a passing score."""


def capture_php():
    return Path(__file__).with_name("mutation_process_capture.php")


def qualified_dependencies(root):
    try:
        data = json.loads((root / "composer.lock").read_bytes())
        packages = {p["name"]: p for p in data["packages"] + data["packages-dev"]}
        installed_data = json.loads((root / "vendor/composer/installed.json").read_bytes())
        installed = {p["name"]: p for p in installed_data["packages"]}
        version = packages["symfony/process"]["version"]
        reference, digest = PROCESS_RELEASES[version]
        qualified = {**QUALIFIED, "symfony/process": (version, reference, "vendor/symfony/process/Process.php", digest)}
        for name, (version, reference, relative, digest) in qualified.items():
            package, actual = packages[name], installed[name]
            if any(p["version"] != version or p["source"]["reference"] != reference for p in [package, actual]):
                raise MutationResourceError("Unqualified mutation dependency version/reference or installed-lock mismatch.")
            if hashlib.sha256((root / relative).read_bytes()).hexdigest() != digest:
                raise MutationResourceError("Installed mutation dependency differs from qualified bytes.")
        for relative, digest in (PIPE_HASHES | COVERAGE_HASHES).items():
            if hashlib.sha256((root / relative).read_bytes()).hexdigest() != digest:
                raise MutationResourceError("Installed mutation dependency code differs from qualified bytes.")
        override = root / 'vendor/pestphp/pest/overrides/Runner/Filter/NameFilterIterator.php'
        if hashlib.sha256(override.read_bytes()).hexdigest() != '0cf4126e32c72333bbaef7cbc82ad42ef69595000b49ac1c774b185135fb287e':
            raise MutationResourceError('The actual Pest printable-name override differs from qualified bytes.')
    except (OSError, ValueError, KeyError, TypeError) as error:
        raise MutationResourceError("Cannot qualify the installed mutation dependencies.") from error
    return qualified


def validate_runtime(root):
    root = Path(root).resolve(strict=True)
    qualified_dependencies(root)
    return root


def prepare_priority(root, work, env):
    """Attach whole-class prioritization after the native PHPUnit filter has run."""
    configured = env.get("STDNUM_MUTATION_PRIORITY_CLASSES")
    if configured is None:
        return {}
    classes = json.loads(configured)
    if (not isinstance(classes, list) or not classes
            or any(not isinstance(name, str) or not name.startswith("P\\Tests\\") for name in classes)
            or len(set(classes)) != len(classes)):
        raise MutationResourceError("Invalid mutation priority classes.")
    original = root / "vendor/phpunit/phpunit/src/TextUI/TestRunner.php"
    body = original.read_bytes()
    line = b"            (new TestSuiteFilterProcessor)->process($configuration, $suite);"
    if hashlib.sha256(body).hexdigest() != "91204a181e556057bdc4580d124bfaa3a991d8ae234b1c3cdcd16b59d7862884" or body.count(line) != 1:
        raise MutationResourceError("Unqualified PHPUnit test ordering seam.")
    hook = b"            \\Stdnum\\Tests\\Integration\\MutationPriority::apply($suite);"
    runner = work / "PriorityTestRunner.php"
    with runner.open("xb") as target:
        target.write(body.replace(line, line + b"\n" + hook))
    runner_hash = hashlib.sha256(runner.read_bytes()).hexdigest()
    env.update(STDNUM_MUTATION_PRIORITY_RUNNER=str(runner), STDNUM_MUTATION_PRIORITY_RUNNER_SHA256=runner_hash)
    return {"child_order": {"classes": classes, "runner_sha256": runner_hash,
                            "helper_sha256": hashlib.sha256(Path(__file__).with_name("mutation_priority.php").read_bytes()).hexdigest(),
                            "automatic_child_coverage_output": "/dev/null"}}


def prepare_coverage_compression(work, worker, reader, env):
    """Enable lossless ParaTest worker reports while leaving the default reader byte-identical."""
    mode = env.get("STDNUM_MUTATION_COMPRESS_COVERAGE")
    if mode is None:
        return worker, reader, None, {}
    if mode != "1":
        raise MutationResourceError("Expected STDNUM_MUTATION_COMPRESS_COVERAGE=1 or an unset option.")
    # Reuse the qualified native object allowlist and every downstream data/order check.
    # Only the framing read changes in the private parent. Regeneration fails closed
    # if the original reader or the ParaTest worker destination changes.
    original = reader.read_bytes()
    destination = "$phpunitArguments[] = $this->coverageFile->getPathname();"
    if (hashlib.sha256(original).hexdigest() != "11694ec76a40dd7247a8c72806fba3f5aeda63c1d493801c59a3b01e263e6b0f"
            or worker.count(destination) != 1):
        raise MutationResourceError("Unqualified native worker coverage transport.")
    start = original.index(b"        $file = fopen($path, 'rb');")
    stop = original.index(b"        set_error_handler(", start)
    helper = reader.with_name("mutation_compressed_coverage.php")
    private = work / "CompressedCoverageReader.php"
    private.write_bytes(original[:start] +
                        b"        $payload = MutationCompressedCoverage::payload($path, self::HEADER, self::FOOTER);\n\n" +
                        original[stop:])
    receipts = work / "coverage-receipts"
    receipts.mkdir(mode=0o700)
    env["STDNUM_MUTATION_COVERAGE_RECEIPTS"] = str(receipts)
    worker = worker.replace(destination, "$phpunitArguments[] = 'compress.zlib://'.$this->coverageFile->getPathname();")
    return worker, private, helper, {"compression": {"format": "gzip-single-member",
                                                      "decoder_sha256": hashlib.sha256(helper.read_bytes()).hexdigest(),
                                                      "original_reader_sha256": hashlib.sha256(original).hexdigest()}}


def prepare_mutation_command(command, env, root, session_dir):
    """Return argv/env for checked_run, then call check_mutation_resources(session_dir).

    command is an explicit PHP executable followed by the existing Pest command
    and flags. session_dir and TMPDIR must be managed private directories. Unknown
    hook dependency identities fail before launching; the installed vendor is never edited.
    """
    root = Path(root).resolve(strict=True)
    qualified = qualified_dependencies(root)
    env = dict(env)
    if not env.get("TMPDIR"):
        raise MutationResourceError("An explicit managed TMPDIR is required.")
    tmp = Path(env["TMPDIR"])
    if not tmp.is_absolute() or not tmp.is_dir() or tmp.resolve() in [Path("/tmp"), Path("/var/tmp")]:
        raise MutationResourceError("Use a managed task temporary directory, not the shared system root.")
    if not command or not Path(command[0]).is_absolute() or "--mutate" not in command:
        raise MutationResourceError("Use an explicit PHP executable and the existing --mutate command.")
    compact = "--compact" in command[2:] or command[2:] in (CORE_FLAGS, [*CORE_FLAGS[:-1], "--min=78"])
    if any("auto_prepend_file" in arg for arg in command):
        raise MutationResourceError("A competing PHP prepend bootstrap is unqualified.")
    session = Path(session_dir).resolve(strict=True)
    from verification_storage import mutation_storage_environment
    env = mutation_storage_environment(root,session,env)
    work = session / "mutation-resources"
    work.mkdir(mode=0o700, exist_ok=False)
    original = (root / QUALIFIED["pestphp/pest-plugin-mutate"][2]).read_text()
    needle = "        $process->start();"
    if original.count(needle) != 1 or "__DIR__" in original or "__FILE__" in original:
        raise MutationResourceError("The qualified Pest start hook no longer matches.")
    replacement = "        $process->start(\\Stdnum\\Tests\\Integration\\MutationOutputCapture::callback($process));"
    patched = original.replace(needle, replacement, 1)
    argument_needle = '''            command: [
                ...$originalArguments,
                '--bail',
                '--filter="'.implode('|', $filters).'"',
            ],'''
    env_needle = '        $envs = ['
    if patched.count(argument_needle) != 1 or patched.count(env_needle) != 1:
        raise MutationResourceError('The qualified child CLI hook no longer matches.')
    argument_replacement = '''            command: \\Stdnum\\Tests\\Integration\\MutationChildInvocation::nativeArguments(PHP_BINARY, [
                ...$originalArguments,
                '--bail',
                '--filter="'.implode('|', $filters).'"',
            ], $filters),'''
    patched = patched.replace(argument_needle, argument_replacement, 1)
    patched = patched.replace(env_needle, env_needle + "\n            'STDNUM_MUTATION_CHILD_ID' => $this->mutation->id,", 1)
    patched_path = work / "MutationTest.php"
    patched_path.write_text(patched)
    coverage_helper = Path(__file__).with_name("mutation_coverage_report.php").resolve()
    coverage_merger = (root / QUALIFIED["brianium/paratest"][2]).read_text()
    read_report = "include $coverageFile->getPathname()"
    missing_worker = """        if (! $coverageFile->isFile() || $coverageFile->getSize() === 0) {
            return;
        }

"""
    if coverage_merger.count(read_report) != 1 or coverage_merger.count(missing_worker) != 1:
        raise MutationResourceError("The qualified ParaTest coverage merger differs.")
    private_merger = work / "CoverageMerger.php"
    idle_worker = r"""        if (\Stdnum\Tests\Integration\MutationCoverageReport::idleWithoutReport($coverageFile->getPathname())) {
            return;
        }

"""
    private_merger.write_text(coverage_merger.replace(missing_worker, idle_worker).replace(read_report,
        r"\Stdnum\Tests\Integration\MutationCoverageReport::read($coverageFile->getPathname())"))
    worker = (root / "vendor/brianium/paratest/src/WrapperRunner/WrapperWorker.php").read_text()
    worker, coverage_helper, decoder, compression_identity = prepare_coverage_compression(work, worker, coverage_helper, env)
    stop = "        $this->input->write(self::COMMAND_EXIT);"
    if worker.count(stop) != 1 or "__DIR__" in worker or "__FILE__" in worker:
        raise MutationResourceError("The qualified ParaTest worker stop hook differs.")
    private_worker = work / "WrapperWorker.php"
    private_worker.write_text(worker.replace(stop, r"""        if (isset($this->coverageFile)) {
            \Stdnum\Tests\Integration\MutationCoverageReport::workerStopped($this->coverageFile->getPathname(), $this->inExecution);
        }
""" + stop))
    bootstrap = work / "bootstrap.php"
    literal = lambda value: "'" + str(value).replace("\\", "\\\\").replace("'", "\\'") + "'"
    # PHP single-quoted literals preserve arbitrary paths without interpolation.
    # No shell interpolation is used and no operator arguments are emitted.
    bootstrap.write_text("<?php\ndeclare(strict_types=1);\n"
        + "require " + literal(root / "vendor/autoload.php") + ";\n"
        + "require " + literal(capture_php().resolve()) + ";\n"
        + "require " + literal(Path(__file__).with_name("mutation_child_invocation.php").resolve()) + ";\n"
        + "if (class_exists('Pest\\\\Mutate\\\\MutationTest', false)) { throw new RuntimeException('MutationTest loaded before the bounded hook.'); }\n"
        + "spl_autoload_register(static function (string $class): void {\n"
        + "    if ($class === 'Pest\\\\Mutate\\\\MutationTest') { require " + literal(patched_path) + "; }\n"
        + "}, true, true);\n")
    with bootstrap.open("a") as parent:
        parent.write("if (class_exists('ParaTest\\WrapperRunner\\WrapperWorker', false)) { throw new RuntimeException('WrapperWorker loaded before the assignment-count hook.'); }\n"
            + "if (class_exists('ParaTest\\Coverage\\CoverageMerger', false)) { throw new RuntimeException('CoverageMerger loaded before the bounded hook.'); }\n"
            + ("if (hash_file('sha256'," + literal(decoder) + ") !== " + literal(compression_identity["compression"]["decoder_sha256"]) +
               ") { throw new RuntimeException('Changed compressed coverage decoder.'); }\nrequire " + literal(decoder) + ";\n" if decoder else "")
            + "require " + literal(coverage_helper) + ";\n"
            + "spl_autoload_register(static function (string $class): void {\n"
            + "    if ($class === 'ParaTest\\Coverage\\CoverageMerger') { require " + literal(private_merger) + "; }\n"
            + "    if ($class === 'ParaTest\\WrapperRunner\\WrapperWorker') { require " + literal(private_worker) + "; }\n"
            + "}, true, true);\n")
    proofs = work / "child-proofs"
    proofs.mkdir(mode=0o700)
    filters = work / 'filters'
    filters.mkdir(mode=0o700)
    name_filter = root / 'vendor/pestphp/pest/overrides/Runner/Filter/NameFilterIterator.php'
    name_filter_source = name_filter.read_bytes()
    if hashlib.sha256(name_filter_source).hexdigest() != '0cf4126e32c72333bbaef7cbc82ad42ef69595000b49ac1c774b185135fb287e':
        raise MutationResourceError('The installed PHPUnit name-filter source is unqualified.')
    filter_needle = b'$accepted = @preg_match($this->regularExpression, $name, $matches) === 1;'
    if name_filter_source.count(filter_needle) != 1:
        raise MutationResourceError('The qualified PHPUnit name-filter hook differs.')
    private_filter = work / 'NameFilterIterator.php'
    private_filter.write_bytes(name_filter_source.replace(filter_needle,
        b'$accepted = \\Stdnum\\Tests\\Integration\\MutationChildInvocation::filterExpressionMatches($this->regularExpression, $name, $matches) === 1;', 1))
    private_filter_sha256 = hashlib.sha256(private_filter.read_bytes()).hexdigest()
    boot_source = (root / 'vendor/pestphp/pest/src/Bootstrappers/BootOverrides.php').read_text()
    boot_needle = '$file = __DIR__."/../../overrides/$file";'
    if boot_source.count(boot_needle) != 1 or boot_source.count('__DIR__') != 1 or '__FILE__' in boot_source:
        raise MutationResourceError('The qualified Pest override router differs.')
    private_boot = work / 'BootOverrides.php'
    private_boot.write_text(boot_source.replace(boot_needle,
        "$file = $file === 'Runner/Filter/NameFilterIterator.php' ? " + literal(private_filter)
        + ' : ' + literal(root / 'vendor/pestphp/pest/overrides') + ".'/'.$file;", 1))
    private_boot_sha256 = hashlib.sha256(private_boot.read_bytes()).hexdigest()
    env.update(STDNUM_MUTATION_DISABLE_RESULT_CACHE="1", STDNUM_MUTATION_CHILD_COMPACT="1" if compact else "0",
               STDNUM_MUTATION_CHILD_BOOTSTRAP=str(Path(__file__).with_name("mutation_child_bootstrap.php").resolve()),
               STDNUM_MUTATION_CHILD_AUTOLOAD=str(root / 'vendor/autoload.php'),
               STDNUM_MUTATION_CHILD_AUTOLOAD_SHA256=hashlib.sha256((root / 'vendor/autoload.php').read_bytes()).hexdigest(),
               STDNUM_MUTATION_CHILD_PROOFS=str(proofs), TMPDIR=str(tmp.resolve()), TMP=str(tmp.resolve()), TEMP=str(tmp.resolve()),
               STDNUM_MUTATION_FILTER_DIR=str(filters), STDNUM_MUTATION_NAME_FILTER=str(private_filter),
               STDNUM_MUTATION_NAME_FILTER_SHA256=private_filter_sha256,
               STDNUM_MUTATION_BOOT_OVERRIDES=str(private_boot), STDNUM_MUTATION_BOOT_OVERRIDES_SHA256=private_boot_sha256,
               STDNUM_MUTATION_RESOURCE_FAILURE=str(work / "failure.json"))
    from verification_storage import runtime_identity
    (work / "parent-runtime.json").write_text(json.dumps(runtime_identity(command[0], env), indent=2) + "\n")
    order_identity = prepare_priority(root, work, env)
    (work / "identity.json").write_text(json.dumps({
        **order_identity,
        "composer_lock_sha256": hashlib.sha256((root / "composer.lock").read_bytes()).hexdigest(),
        "qualified_dependency_packages": {name: {"version": row[0], "reference": row[1]} for name, row in qualified.items()},
        "coverage_transport": {
            **compression_identity,
            "native_merge_sha256": QUALIFIED["brianium/paratest"][3],
            "native_writer_sha256": QUALIFIED["phpunit/php-code-coverage"][3],
            "native_data_sha256": COVERAGE_HASHES,
            "private_worker_sha256": hashlib.sha256(private_worker.read_bytes()).hexdigest(),
            "private_merger_sha256": hashlib.sha256(private_merger.read_bytes()).hexdigest(),
            "reader_sha256": hashlib.sha256(coverage_helper.read_bytes()).hexdigest(),
        },
        "qualified_pipe_sha256": PIPE_HASHES,
        "child_printer": COMPACT_PRINTER if compact else None,
        "child_result_cache": "disabled",
        "original_mutation_test_sha256": QUALIFIED["pestphp/pest-plugin-mutate"][3],
        "private_mutation_test_sha256": hashlib.sha256(patched.encode()).hexdigest(),
        "capture_helper_sha256": hashlib.sha256(capture_php().read_bytes()).hexdigest(),
        "vendor_modified": False, "output_limit_per_child_stream": OUTPUT_CAP,
        "child_cli_repair": {"parent_only_options_removed": ["--processes", "--min"],
                             "explicit_parent_php": True, "selectors_and_timeouts_unchanged": True,
                             "diagnostic_presentation": {"display_errors": 0, "log_errors": 0},
                             "pre_phpunit_diagnostics_observed": True,
                             "warning_credit": 0},
        "child_invocation_sha256": hashlib.sha256(Path(__file__).with_name("mutation_child_invocation.php").read_bytes()).hexdigest(),
        "child_bootstrap_sha256": hashlib.sha256(Path(__file__).with_name("mutation_child_bootstrap.php").read_bytes()).hexdigest(),
        "child_autoload_sha256": hashlib.sha256((root / 'vendor/autoload.php').read_bytes()).hexdigest(),
        "large_filter_transport": {"threshold_bytes": 98304, "payload_limit_bytes": 8388608,
                                   "predicate": "OR of byte-exact native terms in bounded quoted PCRE chunks",
                                   "original_phpunit_filter_sha256": hashlib.sha256(name_filter_source).hexdigest(),
                                   "private_phpunit_filter_sha256": private_filter_sha256,
                                   "original_pest_boot_sha256": hashlib.sha256(boot_source.encode()).hexdigest(),
                                   "private_pest_boot_sha256": private_boot_sha256,
                                   "short_argv_unchanged": True, "vendor_modified": False},
        "resource_failure_policy": "Reject entire run; assign no score or kill credit.",
    }, indent=2) + "\n")
    return [command[0], "-d", "auto_prepend_file=" + str(bootstrap), *command[1:]], env


def check_mutation_resources(session_dir, *, marker=None):
    marker = Path(marker) if marker is not None else Path(session_dir) / "mutation-resources/failure.json"
    if marker.exists():
        raise MutationResourceError("Mutation child output exceeded its budget; discard the entire run's score.")


def main():
    from mutation_diagnostic import bind_attempt, record_failure, write_incomplete_summary
    from verification_storage import Workspace, checked_run, digest, MIB, source_identity, signature
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default=os.environ.get("STDNUM_VERIFY_PHP", "php"))
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument("--storage-root", type=Path)
    parser.add_argument("--work-dir", type=Path)
    parser.add_argument("--reserve-mib", type=int, default=2048)
    parser.add_argument("--max-work-mib", type=int, default=8192)
    parser.add_argument("--max-output-mib", type=int, default=16)
    parser.add_argument("pest_arguments", nargs=argparse.REMAINDER)
    args = parser.parse_args()
    source = args.root.resolve()
    storage = Path(args.storage_root or os.environ.get("STDNUM_VERIFY_ROOT") or source.parent / "stdnum-verification").resolve()
    work = args.work_dir or storage / "sessions" / ("mutation-" + uuid.uuid4().hex)
    php = shutil.which(args.php)
    if php is None:
        raise MutationResourceError("The selected PHP executable is unavailable.")
    flags = args.pest_arguments[1:] if args.pest_arguments[:1] == ["--"] else args.pest_arguments
    if "--mutate" not in flags:
        parser.error("Pass the existing --mutate command after --.")
    command = [str(Path(php).resolve()), str(source / "vendor/bin/pest"), *flags]
    workspace = Workspace(source, work, storage, reserve_bytes=args.reserve_mib*MIB,
                          max_work_bytes=args.max_work_mib*MIB, max_output_bytes=args.max_output_mib*MIB)
    try:
        env = workspace.environment()
        lock_before = digest(source / "composer.lock")
        source_before = signature(source_identity(source))
        bind_attempt(workspace, source_before, lock_before)
        from mutation_observation import prepare_observed_command, summarize_observations
        score_options = argparse.ArgumentParser(add_help=False, allow_abbrev=False)
        score_options.add_argument('--min', type=float, default=0.0)
        minimum = score_options.parse_known_args(flags)[0].min
        argv, env = prepare_observed_command(command, env, source, workspace.work)
        try:
            output = checked_run(argv, source, env, workspace.work / "mutation.log")
        finally:
            check_mutation_resources(workspace.work)
        validate_runtime(source)
        if signature(source_identity(source)) != source_before:
            raise MutationResourceError("Source changed during this mutation run.")
        if digest(source / "composer.lock") != lock_before:
            raise MutationResourceError("Composer lock changed during this mutation run.")
        observation = summarize_observations(workspace.work, minimum)
        counts = {k: v for k, v in observation.items() if k != 'mutants'}
        if not observation['measurement_complete']:
            write_incomplete_summary(workspace.work, observation)
            raise MutationResourceError("Incomplete mutation measurement: " + json.dumps(counts))
        from mutation_policy import file_measurement, project_measurement
        from mutation_schedule import EXCLUDED, populations
        selected = ()
        if flags == CORE_FLAGS or flags == ['--mutate','--parallel','--everything','--covered-only','--ignore='+EXCLUDED,'--min=0']:
            partition = populations(source,php,source)
            selected = partition['core' if flags == CORE_FLAGS else 'eligible']
        report = project_measurement(source, observation['mutants'], selected)
        report.update(summary=counts, source_sha256=source_before, lock_sha256=lock_before,
                      per_file_measurement={p:file_measurement(rows) for p,rows in report['per_file'].items()})
        report_path = workspace.work / 'mutation-measurement.json'
        report_path.write_text(json.dumps(report, separators=(',', ':'))+'\n')
        result = {"passed": True, "kind": "bounded-mutation-measurement", "lock_sha256": lock_before,
                  "measurement_sha256": digest(report_path),
                  "observation": counts,
                  "inner_child_output_limit": OUTPUT_CAP, "selectors_changed": False,
                  "resource_failures_receive_no_acceptance_credit": True}
        workspace.state.pop('head', None)
        workspace.complete_external(result, source / "composer.lock")
        print(output, end="")
        print(json.dumps(counts))
        return 0
    except Exception as error:
        record_failure(workspace, error)
        print("Mutation run unqualified: " + str(error), file=sys.stderr)
        return 1
    finally:
        workspace.close()


if __name__ == "__main__":
    raise SystemExit(main())
