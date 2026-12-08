# SPDX-License-Identifier: MIT
"""Exercise failure reporting with disposable sessions and a tiny native process."""
import contextlib
import io
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

import mutation_observation
import mutation_resources
from verification_storage import Workspace, cleanup_committed, digest, signature, source_identity

HERE = Path(__file__).resolve().parent
FATAL = 'PHP Fatal error: Allowed memory size of 123 bytes exhausted (tried to allocate 456 bytes)'
REASON = 'Missing completed child source, filter or printer proof'


class FailureDiagnosticTest(unittest.TestCase):
    def setUp(self):
        controls = Path(os.environ.get('STDNUM_VERIFY_ROOT', HERE.parents[2] / 'stdnum-verification')) / 'controls'
        controls.mkdir(parents=True, exist_ok=True)
        tmp = tempfile.TemporaryDirectory(prefix='diagnostic-', dir=controls)
        self.addCleanup(tmp.cleanup)
        self.base = Path(tmp.name).resolve()
        self.source = self.base / 'source tree'
        self.source.mkdir()
        (self.source / 'composer.lock').write_text('{}\n')
        subprocess.run(['git', 'init', '-q'], cwd=self.source, check=True)
        subprocess.run(['git', 'add', 'composer.lock'], cwd=self.source, check=True)
        subprocess.run(['git', '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
                        'commit', '-qm', 'Fixture lock'], cwd=self.source, check=True)
        self.head = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=self.source, text=True).strip()
        self.root = self.base / 'current attempt'
        self.work = self.root / 'sessions/shard-5'
        self.output = self.base / 'runner temp/mutation-diagnostic.json'
        self.output.parent.mkdir()
        self.env = {'STDNUM_VERIFY_ROOT': str(self.root), 'RUNNER_TEMP': str(self.output.parent)}

    def stage(self, scope='5', wrapper=1, *, success=True):
        args = [sys.executable, str(HERE / 'mutation_diagnostic.py'), '--source', str(self.source),
                '--scope', scope, '--output', str(self.output)]
        if wrapper is not None:
            args.extend(['--wrapper-exit', str(wrapper)])
        run = subprocess.run(args, env={**os.environ, **self.env}, capture_output=True, timeout=15)
        if not success:
            self.assertNotEqual(run.returncode, 0)
            self.assertFalse(self.output.exists())
            return
        self.assertEqual(run.returncode, 0, run.stderr.decode())
        self.assertLessEqual(self.output.stat().st_size, 96 * 1024)
        return json.loads(self.output.read_text())

    def observe(self, program, **limits):
        # Substitute the small native command while preserving the launcher's storage and exit handling.
        args = ['observer', '--source', str(self.source), '--work-dir', str(self.work), '--php',
                sys.executable, '--', '--mutate']
        with patch.dict(os.environ, self.env), patch.object(sys, 'argv', args), patch.object(
            mutation_observation, 'prepare_observed_command',
            side_effect=lambda command, env, *rest: ([sys.executable, '-c', program], {**env, **limits}),
        ), contextlib.redirect_stderr(io.StringIO()), contextlib.redirect_stdout(io.StringIO()):
            return mutation_observation.main()

    def test_child_exit_and_bounded_log_survive_session_cleanup(self):
        marker = 'private-fixture-sentinel'
        program = '\n'.join([
            f'print({FATAL!r} + " in /{marker}/source.php")',
            'print("x" * 100000)',
            f'print("Authorization: Bearer {marker}")',
            'print("An error occurred inside PHPUnit")',
            'raise SystemExit(255)',
        ])
        self.assertEqual(self.observe(program), 1)
        self.assertFalse(self.output.exists())
        status = json.loads((self.work / 'mutation.log.status.json').read_text())
        self.assertEqual(status['exit'], 255)
        self.assertFalse(status['truncated'])
        self.assertIn(marker, (self.work / 'mutation.log').read_text())
        report = self.stage()
        self.assertEqual((report['kind'], report['scope'], report['shard']), ('mutation-failure-diagnostic', 'shard', 5))
        self.assertEqual((report['native_exit'], report['wrapper_exit']), (255, 1))
        self.assertEqual(report['failure_classification'], 'native_process_failure')
        self.assertIsNone(report['resource_failure'])
        self.assertEqual(report['head'], self.head)
        self.assertEqual(report['lock_sha256'], digest(self.source / 'composer.lock'))
        self.assertEqual(report['source_sha256'], signature(source_identity(self.source)))
        self.assertIsNone(report['counts'])
        self.assertIsNone(report['measurement_complete'])
        self.assertEqual(report['log']['original_bytes'], status['output_bytes_seen'])
        self.assertTrue(report['log']['truncated'])
        self.assertIn('Allowed memory size of 123 bytes exhausted', report['log']['head'])
        self.assertIn('An error occurred inside PHPUnit', report['log']['tail'])
        self.assertNotIn(marker, self.output.read_text())
        self.assertNotIn(str(self.base), self.output.read_text())
        self.assertNotIn('score', report)
        staged = self.output.read_bytes()
        receipt_path = self.base / 'cleanup-receipt.json'
        receipt = cleanup_committed(self.work, self.source, self.head, receipt_path)
        self.assertTrue(receipt['raw_workspace_removed'])
        self.assertEqual(receipt['state'], 'failed')
        self.assertEqual(json.loads(receipt_path.read_text()), receipt)
        self.assertFalse(self.work.exists())
        self.assertEqual(self.output.read_bytes(), staged)

    def test_unavailable_evidence_is_unknown_even_if_another_attempt_has_a_log(self):
        stale = self.base / 'previous attempt/sessions/shard-5'
        stale.mkdir(parents=True)
        (stale / 'mutation.log').write_text(FATAL)
        self.root.mkdir()
        report = self.stage(wrapper=None)
        for field in ['native_exit', 'wrapper_exit', 'counts', 'measurement_complete', 'unverified_total']:
            self.assertIsNone(report[field], field)
        self.assertNotIn(FATAL, self.output.read_text())

    def test_core_diagnostic_selects_the_managed_launcher_session(self):
        args = ['launcher', '--root', str(self.source), '--php', sys.executable, '--', '--mutate']
        with patch.dict(os.environ, self.env), patch.object(sys, 'argv', args), patch.object(
            mutation_observation, 'prepare_observed_command',
            side_effect=lambda command, env, *rest: ([sys.executable, '-c', 'raise SystemExit(7)'], env),
        ), contextlib.redirect_stderr(io.StringIO()):
            self.assertEqual(mutation_resources.main(), 1)
        report = self.stage('core')
        self.assertEqual((report['scope'], report['shard']), ('core', None))
        self.assertEqual((report['native_exit'], report['wrapper_exit']), (7, 1))
        self.assertEqual(report['lock_sha256'], digest(self.source / 'composer.lock'))

    def test_cancelled_step_with_only_a_partial_log_has_unknown_exit_codes(self):
        session = Workspace(self.source, self.work, self.root)
        try:
            (self.work / 'mutation.log').write_text(FATAL)
        finally:
            session.close()
        self.env['STDNUM_MUTATION_STEP_OUTCOME'] = 'cancelled'
        report = self.stage(wrapper=None)
        self.assertEqual(report['step_outcome'], 'cancelled')
        self.assertIsNone(report['wrapper_exit'])
        self.assertIsNone(report['native_exit'])
        self.assertIsNone(report['log']['original_bytes'])
        self.assertIsNone(report['log']['capture_truncated'])
        self.assertEqual(report['log']['retained_bytes'], len(FATAL))

    def test_log_budget_failure_is_reported_from_the_managed_status(self):
        self.assertEqual(self.observe('print("x" * 2048)', STDNUM_VERIFY_MAX_OUTPUT_BYTES='128'), 1)
        report = self.stage()
        self.assertEqual(report['failure_classification'], 'execution_resource_failure')
        self.assertEqual(report['resource_failure'], 'Verification output budget exceeded')
        self.assertEqual(report['log']['original_bytes'], 2049)
        self.assertEqual(report['log']['retained_bytes'], 128)
        self.assertTrue(report['log']['truncated'])

    def test_unavailable_git_head_does_not_replace_the_native_failure(self):
        self.source = self.base / 'unborn'
        self.source.mkdir()
        (self.source / 'composer.lock').write_text('{}')
        subprocess.run(['git', 'init', '-q'], cwd=self.source, check=True)
        self.assertEqual(self.observe('raise SystemExit(255)'), 1)
        report = self.stage()
        self.assertEqual(report['native_exit'], 255)
        self.assertIsNone(report['head'])

    def test_session_and_log_symlinks_and_ambiguous_core_sessions_are_refused(self):
        self.assertEqual(self.observe('raise SystemExit(255)'), 1)
        external = self.base / 'unrelated.log'
        external.write_text(FATAL)
        log = self.work / 'mutation.log'
        log.unlink()
        log.symlink_to(external)
        self.stage(success=False)
        self.work.rename(self.base / 'moved session')
        self.work.symlink_to(self.base / 'moved session', target_is_directory=True)
        self.stage(success=False)
        for name in ['mutation-1', 'mutation-2']:
            (self.root / 'sessions' / name).mkdir()
        self.stage('core', success=False)

    def test_incomplete_measurement_caps_and_sanitizes_unverified_reasons(self):
        from mutation_diagnostic import write_incomplete_summary

        self.assertEqual(self.missing_receipt(), 1)
        (self.work / 'diagnostic-observation.json').unlink()
        ids = [f'{n:016x}' for n in range(35)]
        reason = 'private-fixture-sentinel'
        rows = [{'id': identifier, 'measurement_issue': REASON} for identifier in ids]
        rows[0]['measurement_issue'] = reason
        rows[2]['measurement_issue'] = 'Wrong actual native render'
        write_incomplete_summary(self.work, {'measurement_complete': False, 'total': len(ids), 'counts': {'uncertain': len(ids)},
                                           'unverified_measurements': ids, 'mutants': rows})
        report = self.stage()
        self.assertFalse(report['measurement_complete'])
        self.assertEqual(report['counts'], {'uncertain': len(ids)})
        self.assertEqual(report['unverified_total'], len(ids))
        self.assertTrue(report['unverified_truncated'])
        self.assertEqual(len(report['unverified']), 32)
        self.assertIn({'id': ids[1], 'reason': REASON}, report['unverified'])
        self.assertIn({'id': ids[2], 'reason': 'Wrong actual native render'}, report['unverified'])
        self.assertNotIn(reason, self.output.read_text())

    def missing_receipt(self, block_sidecar=False):
        inventory = {'inventory': {'0000000000000001': {'file': str(self.source / 'Fixture.php')}}}
        resources = self.work / 'mutation-resources'
        program = '\n'.join([
            'from pathlib import Path',
            f'root = Path({str(resources)!r})',
            '(root / "observations").mkdir(parents=True)',
            '(root / "parent-runtime.json").write_text("{}")',
            f'(root / "observations/inventory.json").write_text({json.dumps(inventory)!r})',
        ])
        if block_sidecar:
            program += '\n(root.parent / "diagnostic-observation.json").mkdir()'
        with patch('mutation_resources.validate_runtime'):
            return self.observe(program)

    def test_incomplete_observation_fails_after_a_successful_native_exit(self):
        self.assertEqual(self.missing_receipt(), 1)
        report = self.stage()
        self.assertEqual((report['native_exit'], report['wrapper_exit']), (0, 1))
        self.assertIs(report['measurement_complete'], False)
        self.assertEqual(report['counts'], {'incomplete': 1})
        self.assertEqual(report['unverified_total'], 0)
        self.assertFalse((self.work / 'execution-summary.json').exists())

    def test_unwritable_sidecar_preserves_the_original_failure(self):
        self.assertEqual(self.missing_receipt(block_sidecar=True), 1)
        marker = json.loads((self.work / '.verification-host.json').read_text())
        self.assertTrue(marker['result_summary']['reason'].startswith('Incomplete native mutation measurement'))

    def test_successful_observation_still_seals_its_summary(self):
        result = {'measurement_complete': True, 'counts': {'killed': 1}, 'total': 1, 'mutants': []}
        with patch('mutation_resources.validate_runtime'), patch.object(mutation_observation, 'summarize_observations', return_value=result):
            self.assertEqual(self.observe('print("synthetic success")'), 0)
        summary = self.work / 'execution-summary.json'
        marker = json.loads((self.work / '.verification-host.json').read_text())
        self.assertEqual(marker['state'], 'passed')
        self.assertEqual(marker['result_sha256'], digest(summary))
        self.assertTrue(json.loads(summary.read_text())['measurement_complete'])
        self.assertFalse(self.output.exists())
        # A shard wrapper can still fail while checking or writing its final report.
        diagnostic = self.stage(wrapper=1)
        self.assertEqual(diagnostic['failure_classification'], 'wrapper_failure')
        self.assertEqual(diagnostic['counts'], {'killed': 1})
        self.assertEqual(diagnostic['total'], 1)
        self.assertIsNone(diagnostic['measurement_complete'])
        self.assertNotIn('score', diagnostic)



if __name__ == '__main__':
    unittest.main()
