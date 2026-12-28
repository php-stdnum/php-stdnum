# SPDX-License-Identifier: MIT
"""Physical hosts bind source bytes and modes."""
from pathlib import Path
import json
import shutil
import subprocess
import tempfile
from types import SimpleNamespace
import unittest

from host_source_bridge import complete_application_host, qualify_tool_changes, physical_snapshot_identity, require_clean_report, verify_installed_runtime
from verification_storage import CommandError, digest, signature, source_identity, storage_environment


class HostSourceBridgeTests(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        self.source, self.package = self.root/'source', self.root/'package'
        self.source.mkdir()
        subprocess.run(['git', 'init', '-q', str(self.source)], check=True, capture_output=True)
        for name in ['src/Example.php', 'tests/Integration/mutation_observation.php']:
            path = self.source/name; path.parent.mkdir(parents=True, exist_ok=True); path.write_text('original\n')
        self.original = source_identity(self.source)
        shutil.copytree(self.source, self.package, ignore=shutil.ignore_patterns('.git'))
        self.receipt = {name: row['sha256'] for name, row in self.original.items()}

    def test_runtime_receipt_honors_file_and_directory_exports(self):
        (self.source/'.gitattributes').write_text('/resources/dev export-ignore\n/src/Generator.php export-ignore\n')
        rows = ['src/Example.php', 'src/Generator.php', 'resources/dev/nested/rows.json', 'resources/devices/rows.json']
        for name in rows[1:]:
            path = self.source/name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text('fixture')
        receipt = {name: digest(self.source/name) for name in rows}
        installed = self.root/'installed'
        for name in [rows[0], rows[3]]:
            target = installed/name
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(self.source/name, target)
        self.assertEqual(set(verify_installed_runtime(self.source, self.source, installed, receipt)), {rows[0], rows[3]})
        (installed/rows[3]).unlink()
        with self.assertRaisesRegex(RuntimeError, 'resources/devices/rows.json'):
            verify_installed_runtime(self.source, self.source, installed, receipt)

    def test_installed_modes_preserve_executability_across_umasks(self):
        relative = 'src/Example.php'
        source = self.source/relative
        installed = self.package/relative
        receipt = {relative: digest(source)}
        for original, mirrored in [(0o644, 0o664), (0o755, 0o775)]:
            source.chmod(original)
            installed.chmod(mirrored)
            self.assertEqual(verify_installed_runtime(self.source, self.source, self.package, receipt), receipt)
            installed.chmod(mirrored ^ 0o100)
            with self.assertRaisesRegex(RuntimeError, 'src/Example.php'):
                verify_installed_runtime(self.source, self.source, self.package, receipt)

    def test_tool_change_invalidates_the_physical_snapshot(self):
        changed = self.source/'tests/Integration/mutation_observation.php'
        changed.write_text('changed tool\n')
        self.assertNotEqual(digest(changed), self.receipt[str(changed.relative_to(self.source))])
        self.assertEqual(physical_snapshot_identity(self.package, self.receipt), self.original)
        with self.assertRaises(RuntimeError):
            qualify_tool_changes(self.original, source_identity(self.source))

    def test_actual_library_change_is_refused_then_exact_restore_passes(self):
        changed = self.source/'src/Example.php'; original = changed.read_bytes()
        changed.write_bytes(b'physical library fault\n')
        self.assertEqual(changed.read_bytes(), b'physical library fault\n')
        with self.assertRaises(RuntimeError): qualify_tool_changes(self.original, source_identity(self.source))
        changed.write_bytes(original)
        self.assertEqual(qualify_tool_changes(self.original, source_identity(self.source)), [])

    def test_changed_physical_snapshot_is_refused(self):
        changed = self.package/'src/Example.php'
        changed.write_bytes(b'physical snapshot fault\n')
        self.assertEqual(changed.read_bytes(), b'physical snapshot fault\n')
        with self.assertRaisesRegex(RuntimeError, 'src/Example.php'): physical_snapshot_identity(self.package, self.receipt)

    def test_generated_configuration_is_refused_inside_the_package(self):
        name = 'tests/Integration/symfony/config/reference.php'
        output = self.package/name; output.parent.mkdir(parents=True); output.write_text('<?php // synthetic generated output\n')
        with self.assertRaises(RuntimeError): physical_snapshot_identity(self.package, self.receipt)

    def completion_storage(self, reuse=False):
        (self.source/'tests/Integration/mutation_observation.php').write_text('changed tool\n')
        vendor = self.root/'vendor/composer'; vendor.mkdir(parents=True)
        (vendor/'installed.json').write_text('[]\n')
        (self.root/'composer.lock').write_text('{}\n')
        def normal_completion(result): raise RuntimeError('Normal Workspace completion refuses invalid inputs')
        return SimpleNamespace(work=self.root, source=self.source, state={'source_identity': signature(self.original)},
                               reuse=reuse, previous={'lock_sha256': 'a'*64}, complete=normal_completion,
                               complete_external=lambda result, lock: None)

    def test_a_host_completes_only_while_its_installed_library_is_unchanged(self):
        installed = self.root/'vendor/php-stdnum/php-stdnum'
        shutil.copytree(self.source/'src', installed/'src')
        example = installed/'src/Example.php'
        original = example.read_bytes()
        completed = []
        storage = SimpleNamespace(work=self.root, source=self.source, state={'source_identity': signature(self.original)},
                                  reuse=False, complete=completed.append)
        faults = {
            'changed': lambda: example.write_bytes(b'changed\n'),
            'removed': example.unlink,
            'added': (installed/'src/Added.php').touch,
            'added below resources': lambda: ((installed/'resources').mkdir(), (installed/'resources/added.json').touch()),
            'replaced by a link': lambda: (example.unlink(), example.symlink_to(self.source/'src/Example.php')),
        }
        for name, change in faults.items():
            with self.subTest(fault=name):
                change()
                with self.assertRaisesRegex(RuntimeError, 'Installed runtime source'):
                    complete_application_host(storage, {'passed': True}, self.receipt)
                self.assertEqual([], completed)
                self.assertFalse((self.root/'result.json').exists())
                shutil.rmtree(installed)
                shutil.copytree(self.source/'src', installed/'src')
        self.assertEqual(original, example.read_bytes())
        complete_application_host(storage, {'passed': True}, self.receipt)
        self.assertEqual([{'passed': True}], completed)
        self.assertEqual({'passed': True}, json.loads((self.root/'result.json').read_text()))

    def report_environment(self):
        (self.package/'bin').mkdir()
        shutil.copy(Path(__file__).resolve().parents[2]/'bin/check-junit.php', self.package/'bin')
        return storage_environment(self.root/'work', self.root, reserve_bytes=16*1024*1024)

    def test_a_report_that_does_not_show_every_test_does_not_pass(self):
        environment = self.report_environment()
        complete = {'counted': 2, 'printed': 2, 'asserted': 3, 'cases': [('first', 2), ('second', 1)]}
        for fault, change in [
            ('none', {}),
            ('a test without an assertion', {'cases': [('first', 3), ('second', 0)]}),
            ('two tests with the same name', {'cases': [('first', 2), ('first', 1)]}),
            ('a printed test that the report does not have', {'counted': 1, 'cases': [('first', 3)]}),
            ('a counted test that the report does not have', {'printed': 1, 'cases': [('first', 3)]}),
            ('a printed assertion that the report does not have', {'asserted': 4}),
        ]:
            report = {**complete, **change}
            cases = ''.join(f'<testcase name="{name}" class="Suite" assertions="{count}"/>' for name, count in report['cases'])
            (self.root/'junit.xml').write_text(f'<testsuites><testsuite tests="{report["counted"]}" assertions="3" errors="0" failures="0" '
                                               f'skipped="0">{cases}</testsuite></testsuites>')
            (self.root/'application.log').write_text(f'  Tests:    {report["printed"]} passed ({report["asserted"]} assertions)\n')
            with self.subTest(fault=fault):
                if not change:
                    require_clean_report(shutil.which('php'), self.root, environment)
                    continue
                with self.assertRaisesRegex(CommandError, 'did not pass cleanly'):
                    require_clean_report(shutil.which('php'), self.root, environment)

    def test_a_suite_that_printed_a_diagnostic_does_not_pass(self):
        environment = self.report_environment()
        (self.root/'junit.xml').write_text('<testsuites><testsuite tests="1" assertions="2" errors="0" failures="0" skipped="0">'
                                           '<testcase name="passes" class="Suite" assertions="2"/></testsuite></testsuites>')
        log = self.root/'application.log'
        for summary, clean in [('  Tests:    1 passed (2 assertions)', True), ('OK (1 test, 2 assertions)', True),
                               ('  Tests:    1 deprecated, 0 passed (2 assertions)', False), ('  Tests:    1 notice, 0 passed (2 assertions)', False),
                               ('OK, but there were issues!\nTests: 1, Assertions: 2, Deprecations: 1.', False),
                               ('Deprecated: a call in Suite.php on line 1\n  Tests:    1 passed (2 assertions)', False),
                               ('Configuration: /srv/skipped/phpunit.xml\nOK (1 test, 2 assertions)', True)]:
            with self.subTest(summary=summary):
                log.write_text(summary+'\n')
                if clean:
                    require_clean_report(shutil.which('php'), self.root, environment)
                    continue
                with self.assertRaisesRegex(CommandError, 'did not pass cleanly') as caught:
                    require_clean_report(shutil.which('php'), self.root, environment)
                self.assertEqual(log, caught.exception.log)

    def test_changed_tool_cannot_bridge_an_explicit_failed_result(self):
        storage = self.completion_storage()
        with self.assertRaisesRegex(RuntimeError, 'Failed application checks'): complete_application_host(storage, {'passed': False}, self.receipt)

    def test_changed_tool_cannot_bridge_a_changed_reused_dependency_lock(self):
        storage = self.completion_storage(reuse=True)
        self.assertNotEqual(digest(storage.work/'composer.lock'), storage.previous['lock_sha256'])
        with self.assertRaisesRegex(RuntimeError, 'reused dependency lock changed'): complete_application_host(storage, {'passed': True}, self.receipt)


if __name__ == '__main__': unittest.main()
