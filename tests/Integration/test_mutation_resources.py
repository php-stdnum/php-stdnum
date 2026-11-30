# SPDX-License-Identifier: MIT
"""Focused real-Process spool controls; never runs a mutation/test campaign."""
import concurrent.futures
import json
import os
from pathlib import Path
import subprocess
import shutil
import shlex
import tempfile
import unittest
from unittest import mock
import mutation_resources

from mutation_resources import (
    OUTPUT_CAP,
    MutationResourceError,
    capture_php,
    check_mutation_resources,
    prepare_mutation_command,
    validate_runtime,
)

ROOT = Path(os.environ.get("STDNUM_MUTATION_TOOLING", Path(__file__).resolve().parents[2])).resolve()
PHP = os.environ.get("STDNUM_VERIFY_PHP", shutil.which("php"))
PROBE = r'''<?php
require $argv[1].'/vendor/autoload.php';
require $argv[2];
use Stdnum\Tests\Integration\MutationOutputCapture as Capture;
use Symfony\Component\Process\Process;
$process = new Process([PHP_BINARY, $argv[3], $argv[4], $argv[5]], timeout: 20);
$old = $argv[6] === 'old';
$process->start($old ? null : Capture::callback($process));
$peak = 0;
try {
    while ($process->isRunning()) {
        foreach (['stdout', 'stderr'] as $stream) {
            $raw = (new ReflectionProperty($process, $stream))->getValue($process);
            $peak = max($peak, fstat($raw)['size']);
        }
        $process->checkTimeout();
        usleep(1000);
    }
    $exit = $process->getExitCode();
    $stats = $old ? ['stdout' => strlen($process->getOutput()), 'stderr' => strlen($process->getErrorOutput())] : Capture::statistics($process);
    echo json_encode(['resource_failure' => false, 'child_exit' => $exit, 'peak' => $peak, 'stats' => $stats]);
} catch (RuntimeException $error) {
    $process->stop(0);
    echo json_encode(['resource_failure' => true, 'message' => $error->getMessage(), 'stats' => Capture::statistics($process)]);
}
'''
EMITTER = r'''<?php
$out = (int) $argv[1]; $err = (int) $argv[2];
while ($out > 0 || $err > 0) {
    foreach ([[$out, STDOUT, 'O'], [$err, STDERR, 'E']] as [$remaining, $stream, $byte]) {
        if ($remaining > 0) fwrite($stream, str_repeat($byte, min(8192, $remaining)));
    }
    $out -= min(8192, $out); $err -= min(8192, $err);
    usleep(1000);
}
exit(7);
'''


class MutationResourcesTest(unittest.TestCase):
    def setUp(self):
        # Each control creates a different disposable workspace and tests its own accounting.
        saved = os.environ.pop('STDNUM_VERIFY_WORKSPACE', None)
        if saved is not None:
            self.addCleanup(os.environ.__setitem__, 'STDNUM_VERIFY_WORKSPACE', saved)

    @classmethod
    def setUpClass(cls):
        cls.workspace = Path(os.environ.get("TMPDIR", Path.home() / ".cache/stdnum/mutation-resource-tests"))
        cls.workspace.mkdir(parents=True, exist_ok=True)

    def process_case(self, name, stdout, stderr, old=False):
        with tempfile.TemporaryDirectory(prefix=name + "-", dir=self.workspace) as tmp:
            folder = Path(tmp)
            (folder / "probe.php").write_text(PROBE)
            (folder / "emit.php").write_text(EMITTER)
            marker = folder / "failure.json"
            env = dict(os.environ, TMPDIR=tmp, TMP=tmp, TEMP=tmp,
                       STDNUM_MUTATION_RESOURCE_FAILURE=str(marker))
            result = subprocess.run(
                [PHP, str(folder / "probe.php"), str(ROOT), str(capture_php()),
                 str(folder / "emit.php"), str(stdout), str(stderr), "old" if old else "new"],
                env=env, capture_output=True, timeout=30, check=True,
            )
            self.assertEqual(result.stderr, b"")
            observed = json.loads(result.stdout)
            if not old and max(stdout, stderr) > OUTPUT_CAP:
                self.assertTrue(observed["resource_failure"])
                self.assertTrue(marker.is_file())
                with self.assertRaises(MutationResourceError):
                    check_mutation_resources(folder, marker=marker)
            else:
                self.assertFalse(observed["resource_failure"])
                self.assertEqual(observed["child_exit"], 7)
                if old:
                    self.assertEqual(observed["stats"], {"stdout": stdout, "stderr": stderr})
                else:
                    self.assertEqual(observed["stats"]["stdout"]["bytes"], stdout)
                    self.assertEqual(observed["stats"]["stderr"]["bytes"], stderr)
                    self.assertLessEqual(observed["stats"]["stdout"]["peak_buffer_bytes"], OUTPUT_CAP)
                    self.assertLessEqual(observed["stats"]["stderr"]["peak_buffer_bytes"], OUTPUT_CAP)
                    self.assertEqual(observed["peak"], 0)
            return observed

    def test_five_real_process_resource_cases_in_parallel(self):
        cases = [("empty", 0, 0), ("small", 65537, 31337),
                 ("exact-cap", OUTPUT_CAP, OUTPUT_CAP),
                 ("cap-plus-one", OUTPUT_CAP + 1, OUTPUT_CAP + 1),
                 ("large", OUTPUT_CAP * 5 + 137, OUTPUT_CAP * 3 + 97)]
        with concurrent.futures.ThreadPoolExecutor(max_workers=5) as pool:
            results = list(pool.map(lambda c: self.process_case(*c), cases))
        self.assertEqual([r["resource_failure"] for r in results], [False, False, False, True, True])

    def test_old_unbounded_process_fails_the_same_spool_budget(self):
        observed = self.process_case("old", OUTPUT_CAP * 5 + 137, OUTPUT_CAP * 3 + 97, old=True)
        with self.assertRaises(AssertionError):
            self.assertLessEqual(observed["peak"], OUTPUT_CAP)

    def test_unknown_lock_and_missing_managed_tmp_fail_closed(self):
        validate_runtime(ROOT)
        with tempfile.TemporaryDirectory(dir=self.workspace) as tmp:
            folder = Path(tmp)
            (folder / "composer.lock").write_text("{}")
            with self.assertRaises(MutationResourceError):
                validate_runtime(folder)
            with self.assertRaises(MutationResourceError):
                prepare_mutation_command([PHP, "vendor/bin/pest", "--mutate"], {}, ROOT, folder)

    def runtime_fixture(self, folder):
        paths = ["composer.lock", "vendor/composer/installed.json",
                 "vendor/pestphp/pest/overrides/Runner/Filter/NameFilterIterator.php",
                 "vendor/symfony/process/Process.php", *mutation_resources.PIPE_HASHES,
                 *mutation_resources.COVERAGE_HASHES, *(row[2] for row in mutation_resources.QUALIFIED.values())]
        for name in paths:
            dest = folder / name
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / name, dest)

    def test_unrelated_lock_metadata_is_bound_per_run_without_rejecting_known_hooks(self):
        with tempfile.TemporaryDirectory(dir=self.workspace) as tmp:
            folder = Path(tmp)
            self.runtime_fixture(folder)
            lock = json.loads((folder / "composer.lock").read_text())
            lock["plugin-api-version"] = "unrelated-installer-metadata-control"
            (folder / "composer.lock").write_text(json.dumps(lock))
            self.assertEqual(validate_runtime(folder), folder)

    def test_changed_hook_reference_installed_identity_and_pipe_code_are_refused(self):
        for fault in ["lock-reference", "installed-reference", "process-version", "process-source",
                      "pipe-source", "name-filter-source"]:
            with self.subTest(fault=fault), tempfile.TemporaryDirectory(dir=self.workspace) as tmp:
                folder = Path(tmp)
                self.runtime_fixture(folder)
                if fault == "name-filter-source":
                    source = folder / "vendor/phpunit/phpunit/src/Runner/Filter/NameFilterIterator.php"
                    source.write_text(source.read_text() + "\n// Changed filter-body control.\n")
                elif fault == "pipe-source":
                    pipe = folder / "vendor/symfony/process/Pipes/UnixPipes.php"
                    pipe.write_text(pipe.read_text() + "\n// Changed relevant pipe body control.\n")
                elif fault == "process-source":
                    source = folder / "vendor/symfony/process/Process.php"
                    source.write_bytes(source.read_bytes() + b"\n")
                elif fault == "process-version":
                    # A different qualified version together with the original reference and bytes.
                    for name in ["composer.lock", "vendor/composer/installed.json"]:
                        path = folder / name
                        data = json.loads(path.read_text())
                        packages = data["packages"] + data.get("packages-dev", [])
                        process = next(p for p in packages if p["name"] == "symfony/process")
                        process["version"] = "v8.1.12" if process["version"] == "v7.4.24" else "v7.4.24"
                        path.write_text(json.dumps(data))
                else:
                    path = folder / ("composer.lock" if fault == "lock-reference" else "vendor/composer/installed.json")
                    data = json.loads(path.read_text())
                    packages = data["packages"] + data.get("packages-dev", [])
                    next(p for p in packages if p["name"] == "symfony/process")["source"]["reference"] = "0" * 40
                    path.write_text(json.dumps(data))
                with self.assertRaises(MutationResourceError):
                    validate_runtime(folder)

    def test_cli_storage_flag_then_environment_then_default_precedence(self):
        with tempfile.TemporaryDirectory(dir=self.workspace) as tmp:
            environment_root = Path(tmp) / "environment"
            explicit_root = Path(tmp) / "explicit"
            for flags, expected in [([], environment_root), (["--storage-root", str(explicit_root)], explicit_root)]:
                with mock.patch.dict(os.environ, {"STDNUM_VERIFY_ROOT": str(environment_root)}), \
                     mock.patch("sys.argv", ["mutation_resources.py", *flags, "--", "--mutate"]), \
                     mock.patch("verification_storage.Workspace", side_effect=RuntimeError("constructor probe")) as workspace:
                    with self.assertRaisesRegex(RuntimeError, "constructor probe"):
                        mutation_resources.main()
                    self.assertEqual(workspace.call_args.args[2], expected.resolve())

    def test_php_forwarder_preserves_interpreter_arguments_and_exit(self):
        with tempfile.TemporaryDirectory(dir=self.workspace) as tmp:
            folder = Path(tmp)
            receiver = folder / "python3"
            receiver.write_text("#!/usr/bin/python3\nimport json, os, sys\nopen(os.environ['FORWARD_ARGS'], 'w').write(json.dumps(sys.argv[1:]))\nsys.exit(23)\n")
            receiver.chmod(0o700)
            args_file = folder / "arguments.json"
            env = dict(os.environ, PATH=tmp + os.pathsep + os.environ["PATH"], FORWARD_ARGS=str(args_file))
            flags = ["--mutate", "--parallel", "--path=src/Algorithm,src/Support", "--min=78", "literal spaces $() ' \""]
            result = subprocess.run([PHP, str(ROOT / "tests/Integration/mutation_resources.php"), *flags],
                                    env=env, capture_output=True)
            self.assertEqual(result.returncode, 23)
            self.assertEqual(result.stdout, b"")
            self.assertEqual(result.stderr, b"")
            self.assertEqual(json.loads(args_file.read_text()),
                             [str(ROOT / "tests/Integration/mutation_resources.py"), "--php", str(Path(PHP).resolve()), "--", *flags])

    def test_native_coverage_merge_and_framing(self):
        with tempfile.TemporaryDirectory() as tmp:
            env = dict(os.environ, TMPDIR=tmp, TMP=tmp, TEMP=tmp)
            argv, env = prepare_mutation_command([PHP, "vendor/bin/pest", "--mutate"], env, ROOT, Path(tmp))
            fixture = Path(__file__).with_name("verify_mutation_coverage.php")
            result = subprocess.run([*argv[:3], '-d', 'memory_limit=256M', str(fixture)], cwd=ROOT, env=env,
                                    capture_output=True, text=True, timeout=20)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertIn("Exact native coverage merge", result.stdout)
            self.assertEqual(result.stderr, "")

    def test_compressed_worker_report_roundtrip_and_corruption(self):
        with tempfile.TemporaryDirectory() as tmp:
            env = dict(os.environ, TMPDIR=tmp, TMP=tmp, TEMP=tmp, STDNUM_MUTATION_COMPRESS_COVERAGE="1",
                       STDNUM_VERIFY_MAX_WORK_BYTES=str(8 * 1024 ** 3))
            argv, env = prepare_mutation_command([PHP, "vendor/bin/pest", "--mutate"], env, ROOT, Path(tmp))
            work = Path(tmp) / "mutation-resources"
            identity = json.loads((work / "identity.json").read_bytes())["coverage_transport"]
            self.assertEqual(identity["compression"]["format"], "gzip-single-member")
            self.assertIn("'compress.zlib://'.$this->coverageFile->getPathname()", (work / "WrapperWorker.php").read_text())
            fixture = Path(__file__).with_name("verify_mutation_coverage.php")
            result = subprocess.run([*argv[:3], '-d', 'memory_limit=256M', str(fixture)], cwd=ROOT, env=env,
                                    capture_output=True, text=True, timeout=20)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertIn("Exact compressed coverage and corruption controls passed.", result.stdout)
            self.assertEqual(result.stderr, "")

    def test_worker_report_compression_is_opt_in(self):
        reader = Path(__file__).with_name("mutation_coverage_report.php")
        result = mutation_resources.prepare_coverage_compression(None, "stock-worker", reader, {})
        self.assertEqual(result, ("stock-worker", reader, None, {}))
        with self.assertRaises(MutationResourceError):
            mutation_resources.prepare_coverage_compression(None, "", reader, {"STDNUM_MUTATION_COMPRESS_COVERAGE": "no"})

    def test_child_qualification_requires_a_cache_independent_phpunit_result(self):
        from mutation_observation import verify_child_result_cache

        arguments = ["vendor/bin/pest", "--bail", "--cache-result", "--do-not-cache-result"]
        record = {"argv": arguments, "result_cache_disabled_required": True}
        identity = {"child_result_cache": "disabled"}
        safe = {"enabled": False, "order_uses_cache": False}
        self.assertTrue(verify_child_result_cache(record, {"result_cache": safe}, identity))
        self.assertTrue(verify_child_result_cache({}, {}, {}))
        self.assertFalse(verify_child_result_cache(record, {}, {}))
        self.assertFalse(verify_child_result_cache(record, {}, identity))
        self.assertFalse(verify_child_result_cache(record, {"result_cache": dict(safe, enabled=True)}, identity))
        self.assertFalse(verify_child_result_cache(record, {"result_cache": dict(safe, order_uses_cache=True)}, identity))
        self.assertFalse(verify_child_result_cache(dict(record, argv=arguments[:-2]), {"result_cache": safe}, identity))
        self.assertFalse(verify_child_result_cache(dict(record, argv=arguments[:-2] + arguments[-2:][::-1]),
                                                  {"result_cache": safe}, identity))

    def test_only_compact_or_exact_core_commands_set_the_native_child_printer(self):
        package = Path(__file__).resolve().parents[2]
        alias = json.loads((package / "composer.json").read_bytes())["scripts"]["test:mutation:core"]
        core = shlex.split(alias)[2:]
        child = [str(ROOT / "vendor/bin/pest"), "--bail", '--filter="first|second"']
        from mutation_observation import verify_child_printer
        for flags, expected in [(core, True), ([*core[:-1], '--min=78'], True), (["--mutate", "--compact"], True), (core[:-1], False)]:
            with self.subTest(flags=flags), tempfile.TemporaryDirectory(dir=self.workspace) as tmp:
                command = [PHP, str(ROOT / "vendor/bin/pest"), *flags]
                parent, env = prepare_mutation_command(command, dict(os.environ, TMPDIR=tmp), ROOT, Path(tmp))
                self.assertEqual(parent[3:], command[1:])
                probe = r"require $argv[2]; echo json_encode(\Stdnum\Tests\Integration\MutationChildInvocation::nativeArguments(PHP_BINARY, json_decode($argv[1], true), ['first','second']));"
                result = subprocess.run([PHP, "-r", probe,
                                         json.dumps(child), str(Path(__file__).with_name("mutation_child_invocation.php"))],
                                        env=env, capture_output=True, text=True, check=True)
                actual = json.loads(result.stdout)
                self.assertEqual(actual[7:], child + ["--cache-result", "--do-not-cache-result"] + (["--compact"] if expected else []))
                record = {"argv": actual, "compact_printer_required": expected}
                identity = json.loads((Path(tmp) / "mutation-resources/identity.json").read_bytes())
                printer = mutation_resources.COMPACT_PRINTER
                self.assertEqual(identity["child_printer"], printer if expected else None)
                self.assertEqual(verify_child_printer(record, {}, identity), not expected)
                self.assertTrue(verify_child_printer(record, {"printer": printer}, identity))
                if expected:
                    self.assertFalse(verify_child_printer(record, {"printer": dict(printer, compact=False)}, identity))
                    self.assertFalse(verify_child_printer(record, {"printer": dict(printer, sha256="0" * 64)}, identity))

    def test_private_override_routes_without_modifying_vendor(self):
        target = ROOT / "vendor/pestphp/pest-plugin-mutate/src/MutationTest.php"
        before = target.read_bytes()
        with tempfile.TemporaryDirectory(dir=self.workspace) as tmp:
            folder = Path(tmp)
            env = dict(os.environ, TMPDIR=tmp, TMP=tmp, TEMP=tmp)
            command, env = prepare_mutation_command([PHP, "vendor/bin/pest", "--mutate", "--min=78"], env, ROOT, folder)
            identity = json.loads((folder / "mutation-resources/identity.json").read_text())
            installed = json.loads((ROOT / "vendor/composer/installed.json").read_text())["packages"]
            process = next(p for p in installed if p["name"] == "symfony/process")
            self.assertEqual(identity["qualified_dependency_packages"]["symfony/process"],
                             {"version": process["version"], "reference": process["source"]["reference"]})
            # Load the prepared parent bootstrap and inspect the real MutationTest
            # class path; no Pest test or mutant execution is requested here.
            script = folder / "route.php"
            script.write_text("<?php echo (new ReflectionClass('Pest\\\\Mutate\\\\MutationTest'))->getFileName();")
            prepared = command[:3] + [str(script)]
            result = subprocess.run(prepared, cwd=ROOT, env=env, capture_output=True, check=True)
            self.assertEqual(result.stderr, b"")
            self.assertEqual(Path(result.stdout.decode()), folder / "mutation-resources/MutationTest.php")
            check_mutation_resources(folder)
        self.assertEqual(target.read_bytes(), before)


if __name__ == "__main__":
    unittest.main()
