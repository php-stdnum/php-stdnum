#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Focused storage controls; no Composer resolution, framework or mutation run."""
from pathlib import Path
import importlib.util
import fcntl
import io
import json
import os
import shutil
import signal
import subprocess
import sys
import tempfile
import time
import unittest
from unittest.mock import patch
from types import SimpleNamespace

MODULE = Path(os.environ.get('STDNUM_STORAGE_HELPER', str(Path(__file__).with_name('verification_storage.py'))))
spec = importlib.util.spec_from_file_location('verification_storage', MODULE)
storage = importlib.util.module_from_spec(spec)
spec.loader.exec_module(storage)


class StorageTest(unittest.TestCase):
    def setUp(self):
        controls = Path(os.environ.get('STDNUM_VERIFY_ROOT', Path(__file__).resolve().parents[2].parent / 'stdnum-verification')) / 'controls'
        controls.mkdir(parents=True, exist_ok=True)
        self.tmp = tempfile.TemporaryDirectory(prefix='stdnum-storage-', dir=controls)
        self.addCleanup(self.tmp.cleanup)
        self.base = Path(self.tmp.name)
        self.source = self.base / 'source'
        self.source.mkdir()
        subprocess.run(['git', 'init', '--quiet', str(self.source)], check=True)
        (self.source / 'sample.php').write_text('<?php echo "fixture";\n')
        self.root = self.base / 'data'

    def environment(self, name='work', **limits):
        work = self.root / 'sessions' / name
        return work, storage.storage_environment(work, self.root, reserve_bytes=0, **limits)

    def test_shared_caches_and_isolated_data_temporary_paths(self):
        a, first = self.environment('a')
        b, second = self.environment('b')
        self.assertEqual(first['COMPOSER_CACHE_DIR'], second['COMPOSER_CACHE_DIR'])
        self.assertEqual(first['npm_config_cache'], second['npm_config_cache'])
        self.assertNotEqual(first['TMPDIR'], second['TMPDIR'])
        for key in ['TMPDIR', 'TMP', 'TEMP']:
            self.assertEqual(first[key], str(a / 'tmp'))
        self.assertTrue(Path(first['COMPOSER_CACHE_DIR']).is_relative_to(self.root))

    def test_output_is_streamed_and_truncation_is_failure(self):
        work, env = self.environment(max_output_bytes=1024)
        log = work / 'flood.log'
        with self.assertRaisesRegex(RuntimeError, 'output budget'):
            storage.checked_run([sys.executable, '-c', 'import os;os.write(1,b"x"*8192)'], work, env, log)
        self.assertLessEqual(log.stat().st_size, 1024)
        report = json.loads(log.with_suffix('.log.status.json').read_text())
        self.assertTrue(report['truncated'])
        self.assertFalse(report['passed'])

    def test_failed_command_cannot_produce_a_success_status(self):
        work, env = self.environment()
        with self.assertRaisesRegex(RuntimeError, 'exited 7'):
            storage.checked_run([sys.executable, '-c', 'print("failure");raise SystemExit(7)'], work, env, work / 'failed.log')
        self.assertFalse(json.loads((work / 'failed.log.status.json').read_text())['passed'])

    def test_a_failure_report_shows_its_cause_its_log_and_its_signal(self):
        work, env = self.environment()
        log = work / 'killed.log'
        with self.assertRaises(storage.CommandError) as failure:
            storage.checked_run([sys.executable, '-c', 'import os;print("reason", flush=True);os.kill(os.getpid(), 9)'], work, env, log)
        self.assertFalse(json.loads((work / 'killed.log.status.json').read_text())['passed'])
        failure.exception.__cause__ = RuntimeError('also failed')
        with patch('sys.stderr', new_callable=io.StringIO) as output:
            storage.report_failure(failure.exception)
        self.assertEqual(f'also failed\nreason\nCommand was stopped by signal 9 (Killed); see {log}\n', output.getvalue())

    def test_a_command_line_exits_with_1_after_a_reported_failure(self):
        work, env = self.environment()
        log = work / 'command.log'
        for status, expected in [(0, (0, 'reason\n', '')), (7, (1, '', f'reason\nCommand exited 7; see {log}\n'))]:
            with self.subTest(status=status):
                process = subprocess.run([sys.executable, str(MODULE), 'command', '--cwd', str(work), '--log', str(log), '--',
                                          sys.executable, '-c', f'print("reason");raise SystemExit({status})'], env=env, capture_output=True, text=True)
                self.assertEqual(expected, (process.returncode, process.stdout, process.stderr))

    def interruptible(self, name, mode='', ignored=''):
        """Start a command line whose child has a worker that ignores SIGTERM.

        A stubborn child ignores SIGTERM too. A silent one closes its output. A nested one runs below a second command line.
        """
        work = self.root / 'sessions' / name
        program = self.base / (name + '.py')
        program.write_text('''import importlib.util, signal, sys
from pathlib import Path
helper, work, root, mode, ignored = sys.argv[1:]
for number in (signal.SIGHUP, signal.SIGINT, signal.SIGTERM):
    signal.signal(number, signal.SIG_IGN if number.name == ignored else signal.SIG_DFL)
spec = importlib.util.spec_from_file_location('verification_storage', helper)
storage = importlib.util.module_from_spec(spec); spec.loader.exec_module(storage)
child = """import os, signal, subprocess, sys, time
stubborn = 'import signal, time; signal.signal(signal.SIGTERM, signal.SIG_IGN); print(1, flush=True); time.sleep(60)'
worker = subprocess.Popen([sys.executable, '-c', stubborn], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
worker.stdout.readline()
if sys.argv[1] == 'stubborn': signal.signal(signal.SIGTERM, signal.SIG_IGN)
print(os.getpid(), worker.pid, flush=True)
if sys.argv[1] == 'silent': os.closerange(1, 3)
time.sleep(60)
"""
def main():
    environment = storage.storage_environment(Path(work), root, reserve_bytes=0)
    if mode == 'nested':
        command, log, grace = [sys.executable, *sys.argv[:4], 'stubborn', ignored], 'outer.log', 8
    else:
        command, log, grace = [sys.executable, '-c', child, mode], 'child.log', 1
    storage.checked_run(command, work, environment, Path(work)/log, grace=grace)
storage.run_command_line(main)
''')
        process = subprocess.Popen([sys.executable, str(program), str(MODULE), str(work), str(self.root), mode, ignored],
                                   stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        self.addCleanup(process.communicate)
        self.addCleanup(process.kill)
        log = work / 'child.log'
        deadline = time.monotonic() + 10
        while not (log.is_file() and log.read_text().endswith('\n')) and process.poll() is None and time.monotonic() < deadline:
            time.sleep(.02)
        return process, [int(pid) for pid in log.read_text().split()], log

    def assertStopped(self, pids):
        def running(pid):
            try:
                return (Path('/proc') / str(pid) / 'stat').read_text().rsplit(')', 1)[1].split()[0] not in 'XZ'
            except (FileNotFoundError, ProcessLookupError):
                return False
        deadline = time.monotonic() + 3
        while any(map(running, pids)) and time.monotonic() < deadline:
            time.sleep(.02)
        self.assertEqual([], [pid for pid in pids if running(pid)])

    def test_interrupting_pipe_registration_stops_the_new_session(self):
        work, env = self.environment()
        log = work / 'starting.log'
        children = []
        start = subprocess.Popen

        def launch(*args, **kwargs):
            children.append(start(*args, **kwargs))
            return children[-1]

        try:
            with patch.object(subprocess, 'Popen', launch), patch.object(storage.selectors.DefaultSelector, 'register',
                    side_effect=storage.Interrupted(signal.SIGTERM)), self.assertRaises(storage.Interrupted):
                storage.checked_run([sys.executable, '-c', 'import time; time.sleep(20)'], work, env, log)
            self.assertEqual(len(children), 1)
            self.assertIsNotNone(children[0].returncode)
            self.assertFalse(json.loads(log.with_suffix('.log.status.json').read_text())['passed'])
        finally:
            for child in children:
                if child.poll() is None:
                    child.kill()
                child.wait(timeout=5)
                child.stdout.close()

    def test_a_signal_stops_the_children_before_the_command_line(self):
        for number in (signal.SIGHUP, signal.SIGINT, signal.SIGTERM):
            with self.subTest(signal=number.name):
                process, pids, log = self.interruptible(number.name)
                process.send_signal(number)
                _, errors = process.communicate(timeout=10)
                self.assertStopped(pids)
                self.assertEqual((-number, f'Stopped by {number.name}\n'), (process.returncode, errors))
                receipt = json.loads(log.with_suffix('.log.status.json').read_text())
                self.assertFalse(receipt['passed'])
                self.assertEqual(f'Stopped by {number.name}', receipt['resource_failure'])

    def test_a_second_signal_does_not_interrupt_the_cleanup(self):
        process, pids, _ = self.interruptible('second', 'stubborn')
        process.send_signal(signal.SIGTERM)
        time.sleep(.3)
        self.assertIsNone(process.poll())
        process.send_signal(signal.SIGINT)
        process.communicate(timeout=10)
        self.assertStopped(pids)
        self.assertEqual(-signal.SIGTERM, process.returncode)

    def test_an_outer_command_line_waits_until_the_inner_one_stopped_its_children(self):
        process, pids, _ = self.interruptible('nested', 'nested')
        process.send_signal(signal.SIGTERM)
        process.communicate(timeout=15)
        self.assertStopped(pids)
        self.assertEqual(-signal.SIGTERM, process.returncode)

    def test_a_signal_stops_a_command_that_closed_its_output(self):
        process, pids, _ = self.interruptible('silent', 'silent')
        time.sleep(.5)
        process.send_signal(signal.SIGTERM)
        process.communicate(timeout=10)
        self.assertStopped(pids)
        self.assertEqual(-signal.SIGTERM, process.returncode)

    def test_a_killed_command_leaves_no_worker_behind(self):
        work, env = self.environment()
        source = self.root / 'source'
        for package in storage.MUTATION_PACKAGES:
            (source / 'vendor/pestphp' / package).mkdir(parents=True)
        mutation = storage.mutation_storage_environment(source, work, env)
        for name, output, environment in [('quiet', 'subprocess.DEVNULL', env), ('writing', 'None', env), ('mutation', 'subprocess.DEVNULL', mutation)]:
            with self.subTest(worker=name):
                child = f'''import os, signal, subprocess, sys
worker = subprocess.Popen([sys.executable, '-c', 'import time; time.sleep(20)'], stdout={output}, stderr={output})
print(worker.pid, flush=True)
os.kill(os.getpid(), signal.SIGKILL)
'''
                log = work / (name + '.log')
                start = time.monotonic()
                with self.assertRaisesRegex(storage.CommandError, 'was stopped by signal 9'):
                    storage.checked_run([sys.executable, '-c', child], work, environment, log)
                self.assertLess(time.monotonic() - start, 10)
                self.assertStopped([int(log.read_text())])

    def test_an_ignored_signal_stays_ignored(self):
        process, pids, _ = self.interruptible('nohup', ignored='SIGHUP')
        process.send_signal(signal.SIGHUP)
        time.sleep(.3)
        self.assertIsNone(process.poll())
        process.send_signal(signal.SIGTERM)
        process.communicate(timeout=10)
        self.assertStopped(pids)
        self.assertEqual(-signal.SIGTERM, process.returncode)

    def test_free_space_reserve_refuses_before_launch(self):
        work, env = self.environment()
        env['STDNUM_VERIFY_RESERVE_BYTES'] = str(shutil.disk_usage(work).total + 1)
        marker = work / 'must-not-launch'
        with self.assertRaisesRegex(RuntimeError, 'free-space'):
            storage.checked_run([sys.executable, '-c', f'from pathlib import Path;Path({str(marker)!r}).touch()'], work, env, work / 'budget.log')
        self.assertFalse(marker.exists())

    def test_workspace_budget_refuses_before_launch(self):
        work, env = self.environment(max_work_bytes=32)
        (work / 'too-large').write_bytes(b'x' * 64)
        with self.assertRaisesRegex(RuntimeError, 'workspace budget'):
            storage.checked_run([sys.executable, '-c', 'raise SystemExit(0)'], work, env, work / 'space.log')

    def test_budget_scan_tolerates_a_physically_vanished_enumerated_file(self):
        work, env = self.environment(max_work_bytes=8192)
        live, vanished = work/'live', work/'vanished'
        live.write_bytes(b'x'*4096); vanished.write_bytes(b'x'*1024); vanished.unlink()
        self.assertFalse(vanished.exists())
        observed = None
        with patch.object(Path, 'rglob', return_value=iter([live, vanished])):
            try: storage.check_budget(env)
            except FileNotFoundError as error: observed = str(error)
        self.assertIsNone(observed, 'A disappearing sibling temporary file must not terminate this child')

    def test_budget_scan_preserves_permission_errors_and_live_size_limit(self):
        work, env = self.environment(max_work_bytes=1024)
        live = work/'live'; live.write_bytes(b'x'*4096)
        with patch.object(Path, 'rglob', return_value=iter([live])), self.assertRaisesRegex(RuntimeError, 'workspace budget'):
            storage.check_budget(env)
        with patch.object(Path, 'rglob', return_value=iter([live])), patch.object(Path, 'lstat', side_effect=PermissionError('physical permission refusal')):
            with self.assertRaises(PermissionError): storage.check_budget(env)

    def test_mutation_budget_counts_only_actual_owned_allocations_once(self):
        work, env = self.environment()
        source = self.root/'source'
        packages = [source/'vendor/pestphp'/name for name in storage.MUTATION_PACKAGES]
        for package in packages:
            package.mkdir(parents=True)
        (packages[0]/'.temp').mkdir()
        env = storage.mutation_storage_environment(source,work,env)
        size = lambda: storage.mutation_allocated_bytes(work,env[storage.MUTATION_STORAGE])
        start = size()
        external = self.root/'unrelated'
        external.write_bytes(b'x'*65536)
        link = work/'outside'
        link.symlink_to(external)
        payload = packages[0]/'.temp/report.php'
        payload.write_bytes(b'x'*65536)
        duplicate = work/'same-inode'
        os.link(payload,duplicate)
        observed = size()
        self.assertEqual(observed-start,payload.stat().st_blocks*512+link.lstat().st_blocks*512)
        self.assertGreater(observed,start)
        # The other fixed package-local output may first appear after launch.
        (packages[1]/'.temp').mkdir()
        cache = packages[1]/'.temp/cache'
        cache.write_bytes(b'x'*131072)
        limit = observed+32768
        env['STDNUM_VERIFY_MAX_WORK_BYTES'] = str(limit)
        with self.assertRaisesRegex(RuntimeError,'including package-local'):
            storage.check_budget(env)
        self.assertGreaterEqual(size(),observed+cache.stat().st_blocks*512)
        cache.unlink()
        (packages[1]/'.temp').rmdir()
        storage.check_budget(env)
        # The scope never follows an unrelated file or a replaced output directory.
        (packages[0]/'.temp').rename(packages[0]/'old')
        (packages[0]/'.temp').symlink_to(self.root,target_is_directory=True)
        with self.assertRaises((OSError,RuntimeError)):
            size()
        (packages[0]/'.temp').unlink()
        with self.assertRaisesRegex(RuntimeError,'disappeared'):
            size()
        (packages[0]/'.temp').mkdir()
        with self.assertRaisesRegex(RuntimeError,'directory changed'):
            size()
        self.assertNotIn(storage.MUTATION_STORAGE, storage.storage_environment(work,self.root,base=env))
        self.assertTrue(external.is_file())

    def test_final_mutation_allocation_stops_a_fast_external_writer(self):
        work, env = self.environment()
        source = self.root/'source'
        for name in storage.MUTATION_PACKAGES:
            (source/'vendor/pestphp'/name/'.temp').mkdir(parents=True)
        env = storage.mutation_storage_environment(source,work,env)
        start = storage.mutation_allocated_bytes(work,env[storage.MUTATION_STORAGE])
        env['STDNUM_VERIFY_MAX_WORK_BYTES'] = str(start + 32768)
        payload = source/'vendor/pestphp/pest-plugin-mutate/.temp/fast-output'
        command=[sys.executable,'-c','from pathlib import Path; import sys; Path(sys.argv[1]).write_bytes(bytes(131072))',str(payload)]
        with self.assertRaisesRegex(RuntimeError,'including package-local'):
            storage.checked_run(command,source,env,work/'writer.log')
        result=json.loads((work/'writer.log.status.json').read_bytes())
        self.assertFalse(result['passed'])
        self.assertEqual(result['exit'],0)  # Tool succeeded, post-run allocation genuinely failed.
        self.assertIn('workspace budget exceeded',result['resource_failure'])
        self.assertTrue(payload.exists())

    def test_mutation_scan_rechecks_a_worker_directory_without_skipping_its_contents(self):
        work, env = self.environment()
        for package in storage.MUTATION_PACKAGES:
            (self.source/'vendor/pestphp'/package).mkdir(parents=True)
        env = storage.mutation_storage_environment(self.source, work, env)
        fixture = work/'tmp'/'fixture'
        fixture.mkdir()
        (fixture/'payload').write_bytes(b'x' * 65536)
        expected = storage.check_budget(env)
        open_directory = os.open

        def scan_with_denials(*denials):
            refusals = iter(denials)

            def open_child(path, flags, **kwargs):
                if path == fixture.name and next(refusals, False):
                    raise PermissionError(path)
                return open_directory(path, flags, **kwargs)

            with patch.object(os, 'open', side_effect=open_child):
                return storage.check_budget(env)

        self.assertEqual(scan_with_denials(True), expected)
        with self.assertRaises(PermissionError):
            scan_with_denials(True, True)


    def test_inode_reserve_refuses_before_launch(self):
        work, env = self.environment()
        env['STDNUM_VERIFY_RESERVE_INODES'] = str(os.statvfs(work).f_files + 1)
        marker = work / 'must-not-launch'
        with self.assertRaisesRegex(RuntimeError, 'inode'):
            storage.checked_run([sys.executable, '-c', f'from pathlib import Path;Path({str(marker)!r}).touch()'], work, env, work / 'inode.log')
        self.assertFalse(marker.exists())

    def test_unknown_inode_capacity_requires_explicit_zero(self):
        work, env = self.environment()
        actual = os.statvfs(work)
        capacity = SimpleNamespace(**{key: getattr(actual, key) for key in dir(actual) if key.startswith('f_')})
        capacity.f_files = capacity.f_favail = 0
        with patch.object(storage.os, 'statvfs', return_value=capacity):
            with self.assertRaisesRegex(RuntimeError, 'no inode capacity'):
                storage.check_budget(env)
            env['STDNUM_VERIFY_RESERVE_INODES'] = '0'
            storage.check_budget(env)

    def test_source_snapshot_refuses_symlinks(self):
        (self.source / 'escaped').symlink_to(self.base / 'outside')
        with self.assertRaisesRegex(RuntimeError, 'symlink'):
            storage.source_identity(self.source)

    def host(self):
        work = self.root / 'sessions/host'
        host = storage.Workspace(self.source, work, self.root, reserve_bytes=0)
        env = host.environment()
        receipt = host.snapshot()
        vendor = work / 'vendor/composer'
        vendor.mkdir(parents=True)
        (vendor / 'installed.json').write_text('{"packages":[{"name":"fixture/pkg","version":"1.0.0"}]}\n')
        (work / 'vendor/code.php').write_text('<?php // dependency\n')
        (work / 'composer.lock').write_text('{"packages":[]}\n')
        manifest = {'require': {'fixture/pkg': '1.0.0'}}
        identity = {'php': 'fixture-8.4', 'binary_sha256': 'a' * 64}
        host.qualify(manifest, identity)
        result = {'passed': True, 'tests': 1, 'source_files': len(receipt)}
        (work / 'result.json').write_text(json.dumps(result))
        host.complete(result)
        host.close()
        return work, manifest, identity

    def test_exact_reuse_reruns_without_raw_history(self):
        work, manifest, identity = self.host()
        lock = storage.digest(work / 'composer.lock')
        host = storage.Workspace(self.source, work, self.root, reuse_lock_sha256=lock, reserve_bytes=0)
        self.addCleanup(host.close)
        self.assertTrue((work / 'result.json').exists())
        self.assertFalse((work / 'previous-runs').exists())
        host.snapshot()
        host.qualify(manifest, identity)
        self.assertFalse((work / 'result.json').exists())
        self.assertFalse(json.loads((work / '.verification-prior.json').read_text())['raw_history_archived'])
        self.assertTrue(host.reuse)
        self.assertEqual(json.loads((work / '.verification-host.json').read_text())['state'], 'running')

    def test_changed_source_refuses_host_reuse(self):
        work, manifest, identity = self.host()
        (self.source / 'sample.php').write_text('<?php echo "changed";\n')
        host = storage.Workspace(self.source, work, self.root, reuse_lock_sha256=storage.digest(work / 'composer.lock'), reserve_bytes=0)
        self.addCleanup(host.close)
        with self.assertRaisesRegex(RuntimeError, 'source'):
            host.snapshot()

    def test_changed_lock_refuses_host_reuse(self):
        work, manifest, identity = self.host()
        previous = storage.digest(work / 'composer.lock')
        (work / 'composer.lock').write_text('{"packages":[1]}\n')
        with self.assertRaisesRegex(RuntimeError, 'lock'):
            storage.Workspace(self.source, work, self.root, reuse_lock_sha256=previous, reserve_bytes=0)

    def test_changed_runtime_or_configuration_refuses_reuse(self):
        for changed in ['runtime', 'configuration']:
            with self.subTest(changed=changed):
                case = self.root / changed
                case.mkdir(parents=True)
                original = self.root
                self.root = case
                work, manifest, identity = self.host()
                host = storage.Workspace(self.source, work, self.root, reuse_lock_sha256=storage.digest(work / 'composer.lock'), reserve_bytes=0)
                try:
                    if changed == 'runtime':
                        identity = {'php': 'fixture-8.5', 'binary_sha256': 'b' * 64}
                    else:
                        manifest = {'require': {'fixture/pkg': '2.0.0'}}
                    with self.assertRaisesRegex(RuntimeError, changed):
                        host.qualify(manifest, identity)
                finally:
                    host.close()
                    self.root = original

    def test_changed_vendor_payload_refuses_reuse(self):
        work, manifest, identity = self.host()
        (work / 'vendor/code.php').write_text('<?php // damaged\n')
        host = storage.Workspace(self.source, work, self.root, reuse_lock_sha256=storage.digest(work / 'composer.lock'), reserve_bytes=0)
        self.addCleanup(host.close)
        with self.assertRaisesRegex(RuntimeError, 'dependency'):
            host.qualify(manifest, identity)

    def test_incompatible_reuse_leaves_passed_host_usable(self):
        work, manifest, identity = self.host()
        protected = [work / '.verification-host.json', work / 'result.json', work / 'vendor/code.php']
        before = {str(p): p.read_bytes() for p in protected}
        host = storage.Workspace(self.source, work, self.root, reuse_lock_sha256=storage.digest(work / 'composer.lock'), reserve_bytes=0)
        try:
            host.snapshot()
            with self.assertRaisesRegex(RuntimeError, 'runtime'):
                host.qualify(manifest, {'php': 'incompatible'})
        finally:
            host.close()
        for path in protected:
            self.assertTrue(path.is_file(), 'Incompatible reuse removed prior qualified evidence')
            self.assertEqual(path.read_bytes(), before[str(path)])
        again = storage.Workspace(self.source, work, self.root, reuse_lock_sha256=storage.digest(work / 'composer.lock'), reserve_bytes=0)
        try:
            again.snapshot()
            again.qualify(manifest, identity)
        finally:
            again.close()

    def test_an_active_workspace_cannot_be_reused(self):
        work, _, _ = self.host()
        with (work / '.verification-host.lock').open('a+b') as lease:
            fcntl.flock(lease, fcntl.LOCK_EX | fcntl.LOCK_NB)
            with self.assertRaisesRegex(RuntimeError, 'active'):
                storage.Workspace(self.source, work, self.root, reuse_lock_sha256=storage.digest(work / 'composer.lock'), reserve_bytes=0)

    def test_cleanup_keeps_source_summary_and_shared_caches(self):
        work, _, _ = self.host()
        summary = self.base / 'summary.json'
        with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']):
            storage.cleanup_committed(work, self.source, 'a' * 40, summary)
        self.assertFalse(work.exists())
        self.assertTrue((self.source / '.git').is_dir())
        self.assertTrue((self.source / 'sample.php').is_file())
        self.assertTrue((self.root / 'cache/composer').is_dir())
        self.assertTrue(json.loads(summary.read_text())['raw_workspace_removed'])

    def test_cleanup_refuses_dirty_source_or_wrong_commit(self):
        work, _, _ = self.host()
        for head, dirty in [('b' * 40 + '\n', b''), ('a' * 40 + '\n', b' M sample.php\n')]:
            with patch.object(storage.subprocess, 'check_output', side_effect=[head, dirty]):
                with self.assertRaisesRegex(RuntimeError, 'clean committed source'):
                    storage.cleanup_committed(work, self.source, 'a' * 40, self.base / 'summary.json')
        self.assertTrue(work.exists())

    def test_cleanup_refuses_nested_git_and_symlink_workspaces(self):
        work, _, _ = self.host()
        (work / 'nested/.git').mkdir(parents=True)
        with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']):
            with self.assertRaisesRegex(RuntimeError, 'nested Git'):
                storage.cleanup_committed(work, self.source, 'a' * 40, self.base / 'summary.json')
        alias = self.base / 'alias'
        alias.symlink_to(work, target_is_directory=True)
        with self.assertRaisesRegex(RuntimeError, 'symlink'):
            storage.cleanup_committed(alias, self.source, 'a' * 40, self.base / 'summary.json')

    def test_cleanup_refuses_live_working_directories(self):
        work, _, _ = self.host()
        child = subprocess.Popen([sys.executable, '-c', 'import time;print("ready",flush=True);time.sleep(10)'], cwd=work, stdout=subprocess.PIPE)
        try:
            self.assertEqual(child.stdout.readline(), b'ready\n')
            with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']):
                with self.assertRaisesRegex(RuntimeError, 'live process'):
                    storage.cleanup_committed(work, self.source, 'a' * 40, self.base / 'summary.json')
            self.assertTrue(work.exists())
        finally:
            child.terminate()
            child.wait()
            child.stdout.close()

    def test_source_and_source_ancestors_cannot_be_workspaces(self):
        for work in [self.source, self.source.parent, self.source / 'nested']:
            with self.assertRaisesRegex(RuntimeError, 'separate from the source'):
                storage.Workspace(self.source, work, self.root, reserve_bytes=0)

    def test_data_filesystem_guard_uses_actual_devices(self):
        small = Path('/var/tmp')
        if small.stat().st_dev == self.base.stat().st_dev:
            return  # A single-filesystem host has no second device to contrast.
        target = small / ('stdnum-must-not-create-' + self.base.name)
        with self.assertRaisesRegex(RuntimeError, 'filesystem'):
            storage.storage_environment(target, self.root, reserve_bytes=0)
        self.assertFalse(target.exists())

    def test_shared_download_cache_serializes_writers(self):
        work, env = self.environment()
        context = self.base / 'cache-environment.json'
        context.write_text(json.dumps({'STDNUM_VERIFY_ROOT': env['STDNUM_VERIFY_ROOT']}))
        events = self.base / 'cache-writers.txt'
        program = '''import importlib.util,json,sys,time
from pathlib import Path
spec=importlib.util.spec_from_file_location('shared_storage',sys.argv[1]);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
with m.download_cache_lock(['composer'],json.loads(Path(sys.argv[2]).read_text())):
 with Path(sys.argv[3]).open('a')as stream:
  stream.write(sys.argv[4]+'-start\\n');stream.flush();time.sleep(.15)
  stream.write(sys.argv[4]+'-end\\n');stream.flush()
'''
        children = [subprocess.Popen([sys.executable, '-c', program, str(MODULE), str(context), str(events), str(i)], stdout=subprocess.PIPE, stderr=subprocess.PIPE) for i in range(2)]
        try:
            for child in children:
                stdout, stderr = child.communicate(timeout=10)
                self.assertEqual((child.returncode, stderr), (0, b''))
            rows = events.read_text().splitlines()
            self.assertEqual(len(rows), 4)
            self.assertEqual(rows[1], rows[0].replace('-start', '-end'))
            self.assertEqual(rows[3], rows[2].replace('-start', '-end'))
            self.assertNotEqual(rows[0], rows[2])
        finally:
            for child in children:
                if child.poll() is None:
                    child.kill()
                    child.wait()

    def test_cleanup_refuses_same_device_bind_mount_records(self):
        work, _, _ = self.host()
        nested = work / 'same-device-bind'
        nested.mkdir()
        self.assertEqual(nested.stat().st_dev, work.stat().st_dev)
        mounts = self.base / 'mountinfo'
        mounts.write_text('42 1 0:42 / ' + str(nested).replace(' ', r'\040') + ' rw - ext4 /dev/fixture rw\n')
        with patch.object(storage, 'MOUNTINFO_PATH', mounts), patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']):
            with self.assertRaisesRegex(RuntimeError, 'same-device bind'):
                storage.cleanup_committed(work, self.source, 'a' * 40, self.base / 'summary.json')
        self.assertTrue(work.exists())

    def test_cleanup_refuses_foreign_uid_marker(self):
        work, _, _ = self.host()
        with patch.object(storage.os, 'getuid', return_value=os.getuid() + 1):
            with self.assertRaisesRegex(RuntimeError, 'UID'):
                storage.cleanup_committed(work, self.source, 'a' * 40, self.base / 'summary.json')
        self.assertTrue(work.exists())

    def test_failed_deletion_does_not_claim_raw_was_removed(self):
        work, _, _ = self.host()
        summary = self.base / 'summary.json'
        with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']), patch.object(storage.shutil, 'rmtree', side_effect=PermissionError('fixture refusal')):
            with self.assertRaises(PermissionError):
                storage.cleanup_committed(work, self.source, 'a' * 40, summary)
        self.assertTrue(work.exists())
        self.assertFalse(json.loads(summary.read_text())['raw_workspace_removed'])

    def test_cleanup_lease_cannot_follow_a_symlink(self):
        work, _, _ = self.host()
        unrelated = self.base / 'unrelated-file'
        unrelated.write_text('unchanged')
        lease = work / '.verification-host.lock'
        lease.unlink()
        lease.symlink_to(unrelated)
        with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']):
            with self.assertRaisesRegex(RuntimeError, 'symlink'):
                storage.cleanup_committed(work, self.source, 'a' * 40, self.base / 'summary.json')
        self.assertEqual(unrelated.read_text(), 'unchanged')
        self.assertTrue(work.exists())

    def test_cleanup_refuses_cross_device_entries(self):
        work, _, _ = self.host()
        different = work / 'vendor/code.php'
        original = Path.lstat
        def observed(path):
            info = original(path)
            return SimpleNamespace(st_uid=info.st_uid, st_dev=info.st_dev + 1) if path == different else info
        with patch.object(Path, 'lstat', observed):
            with self.assertRaisesRegex(RuntimeError, 'UID/device'):
                storage.assert_owned_workspace(work)
        self.assertTrue(work.exists())

    def test_strict_separate_streams_keep_stderr_a_failure(self):
        work, env = self.environment()
        argv = [sys.executable, '-c', 'import sys;print("actual stdout");print("actual stderr",file=sys.stderr)']
        with self.assertRaisesRegex(RuntimeError, 'stderr'):
            storage.checked_run(argv, work, env, work / 'stdout', stderr_log=work / 'stderr', reject_stderr=True)
        self.assertEqual((work / 'stdout').read_text(), 'actual stdout\n')
        self.assertEqual((work / 'stderr').read_text(), 'actual stderr\n')
        self.assertFalse(json.loads((work / 'stdout.status.json').read_text())['passed'])

    def test_cleanup_refuses_existing_summary_without_writes(self):
        for kind in ['source-file', 'prior-summary', 'symlink-target']:
            with self.subTest(kind=kind):
                self.root = self.base / kind
                work, _, _ = self.host()
                protected = self.source / 'sample.php' if kind == 'source-file' else self.base / (kind + '.json')
                if kind != 'source-file':
                    protected.write_text('existing protected summary remains unchanged')
                target = protected
                if kind == 'symlink-target':
                    target = self.base / 'summary-link'
                    target.symlink_to(protected)
                before = protected.read_bytes()
                refused = False
                with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']):
                    try:
                        storage.cleanup_committed(work, self.source, 'a' * 40, target)
                    except RuntimeError:
                        refused = True
                self.assertTrue(refused, 'Existing protected summary target was accepted')
                self.assertEqual(protected.read_bytes(), before)
                self.assertTrue(work.exists())

    def test_cleanup_refuses_resolved_protected_summary_paths(self):
        for kind in ['workspace-parent-link', 'source-parent-link', 'workspace-dotdot']:
            with self.subTest(kind=kind):
                previous_root = self.root
                self.root = self.base / kind
                work, _, _ = self.host()
                alias = self.base / (kind + '-alias')
                alias.symlink_to(self.source if kind == 'source-parent-link' else work, target_is_directory=True)
                target = alias / 'new-summary.json'
                if kind == 'workspace-dotdot':
                    target = work.parent / 'outside' / '..' / work.name / 'new-summary.json'
                    (work.parent / 'outside').mkdir()
                refused = False
                with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']):
                    try:
                        storage.cleanup_committed(work, self.source, 'a' * 40, target)
                    except RuntimeError:
                        refused = True
                    except OSError:
                        pass  # A late write failure is not the required pre-deletion guard.
                self.assertTrue(refused, 'Resolved protected summary target was accepted')
                self.assertTrue(work.exists())
                self.assertFalse((self.source / 'new-summary.json').exists())
                self.root = previous_root

    def test_cleanup_creates_new_summary_exclusively(self):
        work, _, _ = self.host()
        summary = self.base / 'exclusive-summary.json'
        flags = []
        original = os.open
        def observed(path, options, *args, **kwargs):
            if str(path) in [str(summary), summary.name]:
                flags.append(options)
            return original(path, options, *args, **kwargs)
        with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']), patch.object(storage.os, 'open', observed):
            storage.cleanup_committed(work, self.source, 'a' * 40, summary)
        self.assertEqual(len(flags), 1)
        self.assertTrue(flags[0] & os.O_EXCL)
        self.assertTrue(json.loads(summary.read_text())['raw_workspace_removed'])

    def test_cleanup_updates_the_original_summary_descriptor(self):
        work, _, _ = self.host()
        summary = self.base / 'summary.json'
        retained = self.base / 'retained-original.json'
        original = shutil.rmtree
        def remove_then_replace(path):
            original(path)
            summary.rename(retained)
            summary.write_text('unrelated replacement remains byte-exact')
        with patch.object(storage.subprocess, 'check_output', side_effect=['a' * 40 + '\n', b'']), patch.object(storage.shutil, 'rmtree', remove_then_replace):
            storage.cleanup_committed(work, self.source, 'a' * 40, summary)
        self.assertEqual(summary.read_text(), 'unrelated replacement remains byte-exact')
        self.assertTrue(json.loads(retained.read_text())['raw_workspace_removed'])


def fault_controls(output):
    from concurrent.futures import ThreadPoolExecutor
    import hashlib
    output = Path(output).resolve()
    storage.require_data_filesystem(output)
    if output.exists():
        raise RuntimeError('Use a fresh guard-control output')
    output.mkdir(parents=True)
    original = MODULE.read_bytes()
    sha = lambda body: hashlib.sha256(body).hexdigest()
    cases = [
        ('runtime', b"if self.previous['runtime'] != runtime:", 'test_changed_runtime_or_configuration_refuses_reuse'),
        ('lock', b"if self.previous['lock_sha256'] != reuse_lock_sha256 or digest(self.work / 'composer.lock') != reuse_lock_sha256:", 'test_changed_lock_refuses_host_reuse'),
        ('output', b'if seen > limit:', 'test_output_is_streamed_and_truncation_is_failure'),
        ('mount', b'if mount.is_relative_to(work):', 'test_cleanup_refuses_same_device_bind_mount_records'),
        ('cache', b'fcntl.flock(lock, fcntl.LOCK_EX)', 'test_shared_download_cache_serializes_writers'),
    ]
    def control(case):
        name, anchor, test = case
        directory = output / name
        directory.mkdir()
        target = directory / 'verification_storage.py'
        assert original.count(anchor) == 1
        damaged = original.replace(anchor, b'pass' if name == 'cache' else b'if False:', 1)
        rows = []
        for label, body, expect_red in [('original', original, False), ('applied', damaged, True), ('restored', original, False)]:
            target.write_bytes(body)
            assert target.read_bytes() == body
            environment = dict(os.environ, STDNUM_STORAGE_HELPER=str(target))
            child = subprocess.run([sys.executable, str(Path(__file__).resolve()), 'StorageTest.' + test], env=environment, capture_output=True)
            (directory / (label + '.stdout')).write_bytes(child.stdout)
            (directory / (label + '.stderr')).write_bytes(child.stderr)
            if expect_red:
                assert child.returncode != 0 and b'FAILED (failures=1)' in child.stderr and b'ERROR:' not in child.stderr, child.stderr
            else:
                assert child.returncode == 0 and b'\nOK\n' in child.stderr, child.stderr
            rows.append({'phase': label, 'exit': child.returncode, 'source_sha256': sha(body), 'actual_applied_body_read_back': True,
                         'stdout_sha256': sha(child.stdout), 'stderr_sha256': sha(child.stderr)})
        assert target.read_bytes() == original
        return {'control': name, 'test': test, 'phases': rows, 'exact_restored_green': True}
    with ThreadPoolExecutor(max_workers=5) as pool:
        controls = list(pool.map(control, cases))
    assert MODULE.read_bytes() == original
    result = {'passed': True, 'scope': 'Five focused infrastructure guard faults, no identifier/mutation campaign',
              'source_sha256': sha(original), 'test_definition_sha256': sha(Path(__file__).read_bytes()), 'controls': controls}
    (output / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'passed': True, 'applied_assertion_red_restored_green_controls': len(controls)}))


if __name__ == '__main__':
    if sys.argv[1:2] == ['--fault-controls']:
        fault_controls(sys.argv[2])
    else:
        unittest.main()
