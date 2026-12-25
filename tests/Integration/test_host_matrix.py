# SPDX-License-Identifier: MIT
"""Admission controls for the supported application matrix."""
from pathlib import Path
import importlib.util
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
import os
import shutil
import signal
import socket
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from unittest import mock
import xml.etree.ElementTree as ET

spec = importlib.util.spec_from_file_location('host_matrix', Path(__file__).with_name('run-host-matrix.py'))
host_matrix = importlib.util.module_from_spec(spec)
spec.loader.exec_module(host_matrix)
from host_source_bridge import host_test_counts
from verification_storage import storage_environment


class HostMatrixTests(unittest.TestCase):
    def test_matrix_binds_each_installed_graph_to_its_own_lock(self):
        with tempfile.TemporaryDirectory() as temporary:
            app = Path(temporary)
            packages = app/'vendor/composer/installed.json'
            packages.parent.mkdir(parents=True)
            original = [{'name': 'example/dependency', 'version': '1.0', 'source': {'reference': 'a'},
                         'dist': {'reference': 'b'}}]
            lock = app/'composer.lock'
            lock.write_text(json.dumps({'packages': original, 'packages-dev': []}))
            expected = hashlib.sha256(lock.read_bytes()).hexdigest()
            intact = json.dumps({'packages': original})
            packages.write_text(intact)
            self.assertEqual(host_matrix.installed_lock(app), expected)
            for damaged in [[], original * 2, [{**original[0], 'source': {'reference': 'different'}}],
                            [{**original[0], 'dist': {'reference': 'different'}}]]:
                fault = json.dumps({'packages': damaged})
                self.assertNotEqual(fault, intact)
                packages.write_text(fault)
                self.assertEqual(packages.read_text(), fault)
                with self.assertRaises(RuntimeError):
                    host_matrix.installed_lock(app)
                packages.write_text(intact)
                self.assertEqual(packages.read_text(), intact)
                self.assertEqual(host_matrix.installed_lock(app), expected)

    def test_host_report_needs_an_assertion_in_every_test(self):
        configuration = ET.fromstring('<phpunit><testsuites><testsuite><file>Suite.php</file></testsuite></testsuites></phpunit>')
        with tempfile.TemporaryDirectory() as temporary:
            report = Path(temporary)/'junit.xml'
            for second in (2, 0):
                report.write_text(f'''<testsuites><testsuite tests="2" assertions="{1 + second}" failures="0" errors="0" skipped="0">
                    <testcase class="Suite" name="first" assertions="1"/><testcase class="Suite" name="second" assertions="{second}"/>
                    </testsuite></testsuites>''')
                if second:
                    self.assertEqual(3, host_test_counts(report, configuration)['assertions'])
                    continue
                with self.assertRaisesRegex(RuntimeError, r"without assertions \['second'\]"):
                    host_test_counts(report, configuration)

    def test_host_report_needs_a_test_from_every_configured_suite(self):
        configuration = ET.fromstring('<phpunit><testsuites><testsuite><file>First.php</file><file>Second.php</file></testsuite></testsuites></phpunit>')
        with tempfile.TemporaryDirectory() as temporary:
            report = Path(temporary)/'junit.xml'
            for suites in (['First', 'Second'], ['First']):
                cases = ''.join(f'<testcase class="Tests\\{suite}" name="passes" assertions="1"/>' for suite in suites)
                report.write_text(f'<testsuites><testsuite tests="{len(suites)}" assertions="{len(suites)}" failures="0" errors="0" skipped="0">{cases}</testsuite></testsuites>')
                if len(suites) == 2:
                    self.assertEqual(2, host_test_counts(report, configuration)['tests'])
                    continue
                with self.assertRaisesRegex(RuntimeError, r"missing \['Second'\]"):
                    host_test_counts(report, configuration)

    def test_supported_application_population(self):
        rows = host_matrix.graphs()
        self.assertEqual(53, len(rows))
        expected = {
            f'laravel{major}-php{php}-current': (php, [f'--framework={major}', f'--framework-version={version}'])
            for major, version in [(12, '12.77.0'), (13, '13.46.0')]
            for php in ['8.3', '8.4', '8.5']
        }
        expected['laravel13-php8.6-current'] = ('8.6', ['--framework=13', '--framework-version=13.46.0'])
        expected['laravel13-faker-php8.4'] = ('8.4', ['--framework=13', '--fakerphp=1.24.1'])
        self.assertEqual(expected, {r['name']: (r['php'], r['arguments']) for r in rows if r['kind'] == 'laravel'})
        self.assertEqual(15, sum(r['kind'] == 'symfony' for r in rows))
        self.assertEqual(30, sum(r['kind'] == 'doctrine' for r in rows))
        self.assertEqual(['laravel13-php8.6-current', 'current8.1-php8.6', 'orm3-dbal4-php86'], [r['name'] for r in rows if r['php'] == '8.6'])
        self.assertEqual({'symfony', 'doctrine'}, {r['kind'] for r in rows if '--symfony=8.2' in r['arguments']})

    def test_measured_hosts_must_match_each_selected_profile(self):
        rows = host_matrix.graphs()
        php86 = next(row for row in rows if row['name'] == 'laravel13-php8.6-current')
        others = [row for row in rows if row != php86]
        host_matrix.qualify_population(rows, rows[::-1])
        for changed in [[], [others[0]], [php86, php86], [dict(php86, php='8.4')],
                        [dict(php86, arguments=['--framework=12'])]]:
            with self.subTest(changed=changed), self.assertRaises(RuntimeError):
                host_matrix.qualify_population(rows, [*others, *changed])

    def test_only_looks_up_runtimes_for_selected_hosts(self):
        for profile, version in [('laravel13-php8.6-current', '86'), ('laravel12-php8.4-current', '84')]:
            with self.subTest(profile=profile), mock.patch.object(host_matrix, 'Workspace'):
                argv = ['run-host-matrix.py', '--work-dir', 'unused', '--only', profile,
                        '--php86=local86', '--sqlite86=modules', '--php84=local84']
                with mock.patch.object(sys, 'argv', argv), \
                        mock.patch.object(host_matrix.shutil, 'which', return_value=None) as lookup, \
                        self.assertRaisesRegex(RuntimeError, 'absent: '+version):
                    host_matrix.main()
                lookup.assert_called_once_with('local'+version)

    def test_supported_hosts_require_clean_installed_audits(self):
        clean = {'installed_matches_lock': True, 'abandoned': [], 'exit': 0,
                 'advisory_count': 0, 'advisories': [], 'ignored_advisories': []}
        host_matrix.qualify_audit(clean)
        for differences in [{'installed_matches_lock': False}, {'abandoned': ['example/package']},
                            {'exit': 1}, {'advisory_count': 1},
                            {'ignored_advisories': ['PKSA-yxbx-3c9s-cjt9']},
                            {'advisories': [{'advisoryId': 'PKSA-b41t-wbzk-9q51'}]}]:
            with self.subTest(differences=differences), self.assertRaises(RuntimeError):
                host_matrix.qualify_audit({**clean, **differences})

    def concurrent_graph_peak(self, backends):
        lock = threading.Lock()
        first_entered = threading.Event()
        second_attempted = threading.Event()
        both_entered = threading.Event()
        release = threading.Event()
        active = peak = 0
        rows = [{'name': str(i), 'arguments': [] if name is None else ['--database='+name]}
                for i, name in enumerate(backends)]
        database_locks = {name: threading.Lock() for name in backends if name is not None}

        def execute(row):
            nonlocal active, peak
            with lock:
                active += 1
                peak = max(peak, active)
                first_entered.set()
                if active == 2: both_entered.set()
            try:
                self.assertTrue(release.wait(3), 'The test must release every callback')
                return row['name']
            finally:
                with lock: active -= 1

        def second():
            second_attempted.set()
            return host_matrix.run_graph_isolated(rows[1], execute, database_locks)

        with ThreadPoolExecutor(max_workers=2) as pool:
            first = pool.submit(host_matrix.run_graph_isolated, rows[0], execute, database_locks)
            try:
                self.assertTrue(first_entered.wait(2), 'The first callback must execute')
                other = pool.submit(second)
                self.assertTrue(second_attempted.wait(2), 'The second worker must attempt execution')
                both_entered.wait(1)
            finally:
                release.set()
            self.assertEqual([first.result(2), other.result(2)], ['0', '1'])
        return peak

    def test_hosts_sharing_each_external_database_execute_one_at_a_time(self):
        for backend in ['mariadb', 'pg']:
            with self.subTest(backend=backend):
                self.assertEqual(self.concurrent_graph_peak([backend, backend]), 1)

    def test_different_databases_and_ordinary_graphs_can_execute_concurrently(self):
        for backends in [['mariadb', 'pg'], [None, None]]:
            with self.subTest(backends=backends):
                self.assertEqual(self.concurrent_graph_peak(backends), 2)


class CommandLineTests(unittest.TestCase):
    """Run the real orchestrator with a stand-in for PHP and for the Laravel runner."""
    hosts = ['laravel12-php8.4-current', 'laravel13-php8.4-current']

    def orchestrate(self, behavior, *arguments):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        root = Path(folder.name)
        source = root/'source/tests/Integration'
        (source/'laravel').mkdir(parents=True)
        for name in ['run-host-matrix.py', 'verification_storage.py', 'host_source_bridge.py']:
            shutil.copy2(Path(__file__).with_name(name), source/name)
        subprocess.run(['git', 'init', '--quiet', str(root/'source')], check=True)
        php = root/'php'
        php.write_text('#!/bin/sh\necho \'["8.4.0",true,true]\'\n')
        php.chmod(0o755)
        (source/'laravel/run.py').write_text(f"""import os, sys, time
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from verification_storage import checked_run, run_command_line

def main():
    work = Path(next(part for part in sys.argv if part.startswith('--work-dir=')).split('=', 1)[1])
    work.mkdir()
    child = 'import os, time; print(os.getpid(), flush=True); ' + {behavior!r}
    checked_run([sys.executable, '-c', child], work, os.environ.copy(), work/'application.log')

run_command_line(main)
""")
        self.work = root/'work'
        process = subprocess.Popen([sys.executable, str(source/'run-host-matrix.py'), '--work-dir='+str(self.work), '--php84='+str(php),
                                    *('--only='+name for name in self.hosts), *arguments],
                                   env=dict(os.environ, STDNUM_VERIFY_ROOT=str(root/'storage')),
                                   stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        self.addCleanup(process.communicate)
        self.addCleanup(process.kill)
        return process

    def test_a_signal_stops_the_running_host_and_skips_the_others(self):
        process = self.orchestrate('time.sleep(240)')
        log = self.work/self.hosts[0]/'application.log'
        deadline = time.monotonic()+60
        while not (log.is_file() and log.read_text().endswith('\n')) and process.poll() is None and time.monotonic() < deadline:
            time.sleep(.02)
        child = Path('/proc')/log.read_text().strip()
        self.assertTrue(child.exists())
        process.send_signal(signal.SIGTERM)
        _, errors = process.communicate(timeout=60)
        self.assertEqual((-signal.SIGTERM, 'Stopped by SIGTERM\n'), (process.returncode, errors))
        self.assertFalse(child.exists())
        self.assertFalse((self.work/self.hosts[1]).exists())
        self.assertFalse((self.work/'execution-summary.json').exists())

    def test_a_failed_host_ends_the_run_and_shows_the_output_of_its_own_command(self):
        process = self.orchestrate('raise SystemExit("the reason") if "laravel12" in os.getcwd() else time.sleep(240)')
        output, errors = process.communicate(timeout=60)
        log = self.work/self.hosts[0]
        self.assertEqual((1, ''), (process.returncode, output))
        self.assertRegex(errors, f'^[0-9]+\nthe reason\nCommand exited 1; see {log}/application.log\nCommand exited 1; see {log}.log\n$')
        self.assertFalse((self.work/'execution-summary.json').exists())


class MonitorTests(unittest.TestCase):
    class Monitor:
        def __init__(self, delay):
            self.remaining = delay
            self.waits = []

        def is_alive(self):
            return self.remaining > 0

        def join(self, timeout=None):
            if timeout is None or timeout <= 0 or timeout > 300:
                raise AssertionError('The monitor needs a finite, positive deadline')
            self.waits.append(timeout)
            self.remaining -= timeout

    def database(self, delay, errors=()):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        work = Path(folder.name)
        db = host_matrix.PrivateDatabases(work, {}, work)
        monitor = self.Monitor(delay)
        db.servers['pg'] = (monitor, list(errors))
        db.started.append('pg')
        self.commands = []
        db.run = lambda argv, label: self.commands.append((label, argv))
        db.own_pid = lambda pid_file, datadir: 99999999
        return db, monitor

    def test_quick_service_shutdown_can_precede_a_slow_final_monitor_scan(self):
        db, monitor = self.database(31)
        db.close()
        self.assertFalse(monitor.is_alive())
        self.assertEqual(['pg-stop'], [label for label, _ in self.commands])

    def test_close_bounds_a_stuck_monitor_after_the_service_exits(self):
        db, monitor = self.database(999)
        with self.assertRaisesRegex(RuntimeError, 'monitor'):
            db.close()
        self.assertTrue(monitor.is_alive())
        self.assertLessEqual(sum(monitor.waits), 300)

    def test_close_preserves_a_reaped_server_failure_without_a_pid_file(self):
        db, _ = self.database(0, ['server exited 17'])
        with self.assertRaisesRegex(RuntimeError, 'server exited 17'):
            db.close()
        self.assertEqual([], self.commands)

    def test_close_accepts_a_clean_drain(self):
        db, monitor = self.database(1)
        db.close()
        self.assertFalse(monitor.is_alive())
        self.assertEqual(1, len(self.commands))

    def test_close_never_stops_a_different_owner(self):
        db, _ = self.database(1)

        def foreign(*args):
            raise RuntimeError('ownership mismatch')

        db.own_pid = foreign
        with self.assertRaisesRegex(RuntimeError, 'ownership mismatch'):
            db.close()
        self.assertEqual([], self.commands)

    def test_startup_process_failure_keeps_its_real_exit_status(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            env = storage_environment(root/'hosts', root, reserve_bytes=16*1024*1024)
            db = host_matrix.PrivateDatabases(root/'hosts/databases', env, root)
            db.work.mkdir()
            with self.assertRaisesRegex(RuntimeError, '17'):
                db.launch('pg', [host_matrix.sys.executable, '-c', 'raise SystemExit(17)'],
                          [], db.pg_data/'postmaster.pid', db.pg_data)
            db.servers['pg'][0].join(3)
            with self.assertRaisesRegex(RuntimeError, '17'):
                db.close()
            receipt = json.loads((db.work/'pg-server.log.status.json').read_text())
            self.assertEqual(17, receipt['exit'])
            self.assertFalse(receipt['passed'])
            self.assertFalse(receipt['truncated'])

    def test_failed_start_or_stop_reaps_only_the_spawned_database_group(self):
        for mode in ('foreign', 'same-directory', 'missing', 'blocked', 'failed-stop', 'stuck', 'crash'):
            with self.subTest(mode=mode), tempfile.TemporaryDirectory() as folder:
                root = Path(folder)
                env = storage_environment(root/'hosts', root, reserve_bytes=16*1024*1024)
                db = host_matrix.PrivateDatabases(root/'hosts/db', env, root)
                db.pg_data.mkdir(parents=True)
                db.drain_timeout = .5
                pidfile = db.pg_data/'postmaster.pid'
                idle = [sys.executable, '-c', 'import time; time.sleep(240)']
                # Even a live process with our datadir in argv is not our server.
                sentinel = subprocess.Popen(idle + [str(db.pg_data if mode == 'same-directory' else root)])
                try:
                    server = [sys.executable, '-c', """
import os, signal, subprocess, sys, time
from pathlib import Path
def stop(*args):
    raise SystemExit(23)
signal.signal(signal.SIGTERM, stop)
child = subprocess.Popen([sys.executable, '-c', '''
from pathlib import Path
import time
for _ in range(2400):
    if Path('finish').exists(): break
    time.sleep(.1)
'''], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
Path('started').write_text(f'{os.getpid()} {child.pid}')
os.replace('started', 'workers')
if sys.argv[2] == 'crash':
    raise SystemExit(17)  # Helper holds no pipes open.
try:
    if sys.argv[2] != 'missing':
        pid = sys.argv[3] if sys.argv[2] in ('foreign', 'same-directory') else os.getpid()
        with open(Path(sys.argv[1])/'postmaster.pid', 'w') as file:
            time.sleep(.5)  # A server creates this file before it writes its number.
            file.write(str(pid))
    while not Path('finish').exists():
        time.sleep(.05)
finally:
    if Path('finish').exists():
        child.terminate()  # Rescue only on a regression.
    child.wait(timeout=3)
""", db.pg_data, mode, str(sentinel.pid)]
                    ready = [sys.executable, '-c', 'pass']
                    expected = 'ownership mismatch'
                    # A start that has to time out does so once the processes that it has to stop are running.
                    overdue = db.work/{'missing': 'workers', 'blocked': 'waiting'}.get(mode, 'never')
                    clock = mock.Mock(sleep=time.sleep, monotonic=lambda: time.monotonic()+(db.start_timeout+5)*overdue.exists())
                    if mode == 'crash':
                        expected = 'exited 17'
                    elif mode in ('missing', 'blocked'):
                        expected = 'did not become ready'
                        ready[-1] = 'import os, time; os.close(1); os.close(2); open("waiting", "w").close(); time.sleep(8)'
                    elif mode in ('failed-stop', 'stuck'):
                        expected = 'stop failed' if mode == 'failed-stop' else 'monitor did not finish'
                    with mock.patch.object(host_matrix, 'time', clock), self.assertRaisesRegex(RuntimeError, expected):
                        with host_matrix.matrix_session(mock.Mock(work=db.work), db):
                            db.launch('pg', server, ready, pidfile, db.pg_data)
                            if mode in ('failed-stop', 'stuck'):
                                db.run = mock.Mock(side_effect=RuntimeError('stop failed') if mode == 'failed-stop' else None)
                    if mode == 'blocked':
                        result = json.loads((db.work/'pg-ready.log.status.json').read_text())
                        self.assertFalse(result['passed'])
                        self.assertIn('timed out', result['resource_failure'])
                    self.assertIsNone(sentinel.poll())
                    self.assertFalse(db.servers['pg'][0].is_alive())
                    workers = [Path('/proc')/pid for pid in (db.work/'workers').read_text().split()]
                    self.assertEqual(2, len(workers))
                    # The system removes a stopped helper some time after its parent has ended.
                    deadline = time.monotonic()+10
                    while any(worker.exists() for worker in workers) and time.monotonic() < deadline:
                        time.sleep(.05)
                    self.assertEqual([], [worker for worker in workers if worker.exists()])
                    report = json.loads((db.work/'pg-server.log.status.json').read_text())
                    self.assertFalse(report['passed'])
                    self.assertEqual(17 if mode == 'crash' else 23, report['exit'])
                finally:
                    (db.work/'finish').touch()
                    db.servers['pg'][0].join(5)
                    sentinel.terminate()
                    sentinel.wait(timeout=3)

    @unittest.skipIf(os.geteuid() == 0, 'Database servers refuse to run as root')
    def test_real_servers_start_and_stop_without_errors_in_their_logs(self):
        try:
            socket.socket(socket.AF_UNIX).close()
        except OSError:
            self.skipTest('This environment does not allow Unix sockets')
        pg_bin = Path('/usr/lib/postgresql/16/bin')
        servers = {'pg': (pg_bin/'initdb').exists(), 'mariadb': shutil.which('mariadb-install-db') is not None}
        if not any(servers.values()):
            self.skipTest('No supported database server is installed')
        for name in [name for name, installed in servers.items() if installed]:
            # Unix socket paths are limited to 107 bytes, so do not follow TMPDIR.
            with self.subTest(database=name), tempfile.TemporaryDirectory(dir='/tmp') as folder:
                root = Path(folder)
                english = dict(os.environ, LC_ALL='C.UTF-8')
                env = storage_environment(root/'hosts', root, base=english, reserve_bytes=16*1024*1024)
                db = host_matrix.PrivateDatabases(root/'db', env, pg_bin)
                try:
                    db.start({name})
                finally:
                    db.close()
                log = (db.work/(name+'-server.log')).read_text()
                self.assertIn('ready', log)
                self.assertNotRegex(log, "FATAL|ERROR|Can't")

    def test_failed_service_stop_prevents_passing(self):
        db, _ = self.database(1)
        db.run = mock.Mock(side_effect=RuntimeError('shutdown timed out'))
        with self.assertRaisesRegex(RuntimeError, 'shutdown timed out'):
            db.close()

    def test_servers_count_only_database_files_without_changing_the_matrix_limits(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            env = {'STDNUM_VERIFY_WORKSPACE': folder, 'STDNUM_VERIFY_MAX_WORK_BYTES': '123'}
            database = host_matrix.PrivateDatabases(root/'databases', env, root)
            self.assertEqual(folder, env['STDNUM_VERIFY_WORKSPACE'])
            self.assertEqual({**env, 'STDNUM_VERIFY_WORKSPACE': str(database.work)}, database.env)

    def test_server_process_must_actually_exit(self):
        db, _ = self.database(1)
        db.own_pid = lambda *args: host_matrix.os.getpid()
        with self.assertRaisesRegex(RuntimeError, 'process remains'):
            db.close()

    def test_stop_commands_precede_monitor_drain_and_bound_both_servers(self):
        db, first = self.database(31)
        db.servers['mariadb'] = (self.Monitor(1), [])
        db.started.append('mariadb')
        waits = []

        def run(argv, label):
            self.commands.append((label, argv))
            waits.extend(db.servers['mariadb'][0].waits)
            waits.extend(first.waits)

        db.run = run
        db.close()
        self.assertEqual([], waits)
        self.assertEqual(['mariadb-stop', 'pg-stop'], [label for label, _ in self.commands])
        self.assertIn('--shutdown-timeout=30', self.commands[0][1])
        self.assertIn('30', self.commands[1][1])

    def test_completed_hosts_survive_a_slow_final_monitor_scan(self):
        db, monitor = self.database(31)
        manager = mock.Mock(work=db.work)
        with host_matrix.matrix_session(manager, db) as results:
            results.update(passed=True, complete_matrix=True, application_hosts=51)
        self.assertFalse(monitor.is_alive())
        self.assertTrue(json.loads((db.work/'teardown.json').read_text())['passed'])
        manager.complete_external.assert_called_once_with(results)
        manager.close.assert_called_once()

    def test_teardown_only_error_keeps_host_results_without_passing_the_matrix(self):
        db, _ = self.database(999)
        manager = mock.Mock(work=db.work)
        with self.assertRaisesRegex(host_matrix.TeardownError, 'monitor'):
            with host_matrix.matrix_session(manager, db) as results:
                results.update(passed=True, complete_matrix=True, application_hosts=51)
        result = json.loads((db.work/'execution-summary.json').read_text())
        self.assertEqual(51, result['application_hosts'])
        self.assertFalse(result['passed'])
        self.assertFalse(result['complete_matrix'])
        self.assertFalse(json.loads((db.work/'teardown.json').read_text())['passed'])
        manager.complete_external.assert_not_called()
        manager.close.assert_called_once()

    def test_original_failure_survives_a_second_failure_at_teardown(self):
        db, _ = self.database(0, ['server exited 17'])
        manager = mock.Mock(work=db.work)
        with self.assertRaisesRegex(ValueError, 'graph failed') as failure:
            with host_matrix.matrix_session(manager, db):
                raise ValueError('graph failed')
        self.assertIn('server exited 17', str(failure.exception.__cause__))
        manager.complete_external.assert_not_called()
        manager.close.assert_called_once()

    def test_teardown_only_has_a_distinct_exit_status(self):
        with mock.patch.object(host_matrix, 'main', side_effect=host_matrix.TeardownError('late drain')), \
                mock.patch.object(host_matrix.sys, 'stderr'), self.assertRaises(SystemExit) as failure:
            host_matrix.cli()
        self.assertEqual(3, failure.exception.code)

    def test_core_audit_requires_explicit_empty_unfiltered_results(self):
        host_matrix.qualify_core_audit('{"advisories":[],"abandoned":[]}')
        host_matrix.qualify_core_audit('{"advisories":{}}')
        for bad in [{}, {'advisories': None}, {'advisories': ['issue']}, {'advisories': [], 'abandoned': ['x']},
                    {'advisories': [], 'ignored-advisories': ['x']}, {'advisories': [], 'filter': ['x']}]:
            with self.subTest(bad=bad), self.assertRaises(RuntimeError):
                host_matrix.qualify_core_audit(json.dumps(bad))
        with self.assertRaises(ValueError):
            host_matrix.qualify_core_audit('{')


if __name__ == '__main__':
    unittest.main()
