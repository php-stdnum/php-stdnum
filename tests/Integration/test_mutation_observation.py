# SPDX-License-Identifier: MIT
"""Conservative execution-result classification, independent expected outcomes."""
import unittest
import os
import subprocess
import tempfile
import hashlib
from pathlib import Path
import json

from mutation_observation import classify, conservative_score, summarize_observations, verify_child_order


class ObservationClassificationTest(unittest.TestCase):
    def test_priority_credit_requires_the_full_selection_and_verified_runner(self):
        classes = [r'P\Tests\Registry\InventoryDocTest']
        policy = {'classes': classes, 'runner_sha256': 'a'*64, 'helper_sha256': 'b'*64,
                  'automatic_child_coverage_output': '/dev/null'}
        order = {'classes': classes, 'runner_sha256': 'a'*64, 'helper_sha256': 'b'*64,
                 'class_counts': [1, 22], 'selected': 23, 'original_order_sha256': 'c'*64,
                 'execution_order_sha256': 'd'*64, 'coverage_active': True, 'coverage_php': '/dev/null'}
        record = {'argv': ['--bail', '--coverage-php=/dev/null']}
        def verified(observed, result, identity):
            return verify_child_order(record, {'priority_order': observed, 'test_result': result}, identity)
        identity = {'child_order': policy}
        self.assertTrue(verified(order, {'tests': 23, 'run': 1}, identity))
        for replacement in ({'class_counts': [1, 0]}, {'classes': []}, {'coverage_active': False},
                            {'runner_sha256': 'e'*64}, {'helper_sha256': 'f'*64}, {'coverage_php': None},
                            {'original_order_sha256': ''}, {'execution_order_sha256': ''}):
            with self.subTest(replacement=replacement):
                self.assertFalse(verified({**order, **replacement}, {'tests': 23}, identity))
        self.assertFalse(verified(order, {'tests': 1}, identity))
        self.assertFalse(verified(order, {'tests': 23}, {}))
        self.assertFalse(verified(None, {'tests': 23}, identity))
        self.assertTrue(verified(None, {'tests': 23}, {}))

    def test_large_native_filter_keeps_every_term_without_an_os_or_pcre_limit(self):
        root=Path(__file__).resolve().parents[2]
        controls=Path(os.environ.get('STDNUM_VERIFY_ROOT', root.parent / 'stdnum-verification')) / 'controls';controls.mkdir(parents=True,exist_ok=True)
        with tempfile.TemporaryDirectory(prefix='mutation-filter-',dir=controls) as temporary:
            work=Path(temporary);(work/'filters').mkdir(mode=0o700)
            terms=['Example'+str(i)+'Test::(.*)it.checks.the.exact.native.selection' for i in range(4000)]
            argument='--filter="'+'|'.join(terms)+'"'
            (work/'input.json').write_text(json.dumps({'arguments':['vendor/bin/pest','--bail',argument],'patterns':terms}))
            code=r'''require $argv[1].'/tests/Integration/mutation_child_invocation.php';$data=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);$wire=Stdnum\Tests\Integration\MutationChildInvocation::nativeArguments(PHP_BINARY,$data['arguments'],$data['patterns']);$marker=substr($wire[array_key_last($wire)],9);$matches=[];echo json_encode(['maximum'=>max(array_map('strlen',$wire)),'yes'=>Stdnum\Tests\Integration\MutationChildInvocation::filterExpressionMatches($marker,'P\\Tests\\Example3999Test::it_checks_the_exact_native_selection',$matches),'no'=>Stdnum\Tests\Integration\MutationChildInvocation::filterExpressionMatches($marker,'P\\Tests\\UnselectedTest::it_other',$matches)],JSON_THROW_ON_ERROR);'''
            env={**os.environ,'STDNUM_MUTATION_FILTER_DIR':str(work/'filters'),'STDNUM_MUTATION_CHILD_BOOTSTRAP':str(root/'tests/Integration/mutation_child_bootstrap.php')}
            result=subprocess.run(['php8.4','-r',code,str(root),str(work/'input.json')],env=env,capture_output=True,text=True,timeout=20)
            self.assertEqual(result.returncode,0,result.stdout+result.stderr)
            actual=json.loads(result.stdout);self.assertLess(actual['maximum'],98304)
            self.assertEqual((actual['yes'],actual['no']),(1,0))

    def record(self,result='tested',exit_code=1):
        return {'state':'finished','result':result,'exit_code':exit_code,'signaled':False,
                'applied_readback':True,'diff_nonempty':True,'selected_filters':['Example::checks']}

    @staticmethod
    def assertion_result(**overrides):
        return {'tests': 1, 'run': 1, 'assertions': 1, 'failures': 1, 'assertion_failures': 1,
                'errors': 0, 'issues': False, 'phpunit_exit': 1, **overrides}

    def error_result(self, **overrides):
        return self.assertion_result(**{'assertions': 0, 'failures': 0, 'assertion_failures': 0,
                                        'errors': 1, 'phpunit_exit': 2, **overrides})

    def test_uncompilable_native_filter_below_os_limit_uses_exact_or(self):
        root=Path(__file__).resolve().parents[2];controls=Path(os.environ.get('STDNUM_VERIFY_ROOT', root.parent / 'stdnum-verification')) / 'controls'
        with tempfile.TemporaryDirectory(prefix='mutation-filter-pcre-',dir=controls) as temporary:
            work=Path(temporary);(work/'filters').mkdir(mode=0o700)
            terms=['Example'+str(i)+'Test::(.*)it.checks.the.exact.native.selection' for i in range(1200)]
            argument='--filter="'+'|'.join(terms)+'"';self.assertLess(len(argument.encode()),98304)
            (work/'input.json').write_text(json.dumps({'arguments':['vendor/bin/pest','--bail',argument],'patterns':terms}))
            code=r'''require $argv[1].'/tests/Integration/mutation_child_invocation.php';$data=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);$raw=substr($data['arguments'][2],9);$compiled=@preg_match($raw,'')!==false;$wire=Stdnum\Tests\Integration\MutationChildInvocation::nativeArguments(PHP_BINARY,$data['arguments'],$data['patterns']);$expression=substr($wire[array_key_last($wire)],9);$matches=[];echo json_encode(['raw_compiles'=>$compiled,'yes'=>Stdnum\Tests\Integration\MutationChildInvocation::filterExpressionMatches($expression,'P\\Tests\\Example1199Test::it_checks_the_exact_native_selection',$matches)],JSON_THROW_ON_ERROR);'''
            env={**os.environ,'STDNUM_MUTATION_FILTER_DIR':str(work/'filters'),'STDNUM_MUTATION_CHILD_BOOTSTRAP':str(root/'tests/Integration/mutation_child_bootstrap.php')}
            result=subprocess.run(['php8.4','-r',code,str(root),str(work/'input.json')],env=env,capture_output=True,text=True,timeout=20)
            self.assertEqual(result.returncode,0,result.stdout+result.stderr);actual=json.loads(result.stdout)
            self.assertFalse(actual['raw_compiles']);self.assertEqual(actual['yes'],1)

    def test_actual_process_finish_capture_has_signal_and_complete_output_metadata(self):
        root=Path(__file__).resolve().parents[2]
        controls=Path(os.environ.get('STDNUM_VERIFY_ROOT', root.parent / 'stdnum-verification')) / 'controls'
        controls.mkdir(exist_ok=True,parents=True)
        with tempfile.TemporaryDirectory(prefix='mutation-observation-lifecycle-',dir=controls) as temporary:
            work=Path(temporary)
            (work/'sources').mkdir()
            (work/'original.php').write_text('<?php return true;\n')
            (work/'modified.php').write_text('<?php return false;\n')
            script=work/'lifecycle.php'
            script.write_text(r'''<?php
require $argv[1].'/vendor/autoload.php';
require $argv[1].'/tests/Integration/mutation_process_capture.php';
require $argv[1].'/tests/Integration/mutation_observation.php';
use Pest\Mutate\Mutation;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Support\MutationTestResult;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Process\Process;
use Stdnum\Tests\Integration\MutationObservation;
$work = $argv[2];
foreach (['fwrite(STDOUT, "complete-lifecycle-output"); exit(0);', 'fwrite(STDERR, "complete-error-output"); exit(1);', 'posix_kill(getmypid(), SIGTERM);'] as $index => $code) {
    $id = str_pad((string) $index, 16, '0', STR_PAD_LEFT);
    $mutation = new Mutation(new SplFileInfo($work.'/original.php', '', ''), $id, 'QualificationBoolean', 1, 1, '-true +false', $work.'/modified.php');
    $test = new MutationTest($mutation);
    MutationObservation::register($test);
    $process = new Process([PHP_BINARY, '-r', $code]);
    $process->start(MutationObservation::callback($test, $process, ['Lifecycle::test']));
    try { $process->wait(); } catch (Symfony\Component\Process\Exception\ProcessSignaledException) {}
    $test->updateResult($process->isSuccessful() ? MutationTestResult::Untested : MutationTestResult::Tested);
    MutationObservation::finished($test, $process);
}
echo "actual-process-lifecycle-finished\n";
''')
            env={**os.environ,'STDNUM_MUTATION_OBSERVATIONS':str(work),'STDNUM_MUTATION_RESOURCE_FAILURE':str(work/'failure.json')}
            process=subprocess.run(['php8.4',str(script),str(root),str(work)],capture_output=True,text=True,env=env,timeout=30)
            self.assertEqual(process.returncode,0,process.stdout+process.stderr)
            self.assertEqual(process.stdout,'actual-process-lifecycle-finished\n')
            records=[json.loads((work/str(index).zfill(16)/'record.json').read_text()) for index in range(3)]
            self.assertEqual([record['state'] for record in records],['finished']*3)
            self.assertEqual([record['signaled'] for record in records],[False,False,True])
            self.assertEqual([record['exit_code'] for record in records[:2]],[0,1])
            self.assertEqual(records[2]['term_signal'],15)
            self.assertEqual(records[0]['stdout_bytes'],len('complete-lifecycle-output'))
            self.assertEqual(records[1]['stderr_bytes'],len('complete-error-output'))
            self.assertTrue(all(not record['capture']['failed'] for record in records))

    def test_actual_failed_test_earns_kill(self):
        observed=' FAILED Tests\\Example > checks\n Failed asserting that false is true.\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'
        self.assertEqual(classify(self.record(), observed, '', self.assertion_result()), 'killed')

    def test_nonzero_exit_and_failed_header_alone_never_establish_an_assertion(self):
        for badge in ('Exception', 'TypeError', 'DomainException', 'UnfamiliarOutcome', ''):
            with self.subTest(badge=badge):
                output = (f' FAILED Tests\\Example > checks  {badge}\n'
                          ' Tests: 1 failed (0 assertions)\n Duration: 0.01s\n')
                for exit_code in (1, 2):
                    record = self.record(exit_code=exit_code)
                    self.assertNotEqual(classify(record, output, ''), 'killed')

    def test_phpunit_execution_errors_get_zero_even_with_an_unfamiliar_or_missing_badge(self):
        for badge in ('Exception', 'Error', 'TypeError', 'DomainException', 'UnknownResult', ''):
            with self.subTest(badge=badge):
                output = (f' FAILED Tests\\Example > checks  {badge}\n'
                          ' Tests: 1 failed (0 assertions)\n Duration: 0.01s\n')
                category = classify(self.record(exit_code=2), output, '', self.error_result())
                self.assertEqual(category, 'active_error')
                self.assertEqual(conservative_score([category], 88)['killed'], 0)

    def test_missing_malformed_and_conflicting_completion_evidence_gets_zero(self):
        output = ' FAILED Tests\\Example > checks\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'
        for evidence in (None, {}, [], self.assertion_result(issues=True), self.assertion_result(phpunit_exit=2),
                         self.assertion_result(assertion_failures=0), self.assertion_result(failures=True),
                         self.assertion_result(assertions=-1), self.assertion_result(run=0),
                         self.assertion_result(tests=2), self.assertion_result(errors=1),
                         self.assertion_result(assertions=0)):
            with self.subTest(evidence=evidence):
                self.assertEqual(classify(self.record(), output, '', evidence), 'uncertain')
        for bad_output in ('', output.split('Duration:')[0], output + output,
                           output.replace('failed', 'failed, 1 unknown'),
                           output.replace('failed', 'failed, 1 failed'),
                           output + ' PHP Deprecated: synthetic diagnostic'):
            with self.subTest(output=bad_output):
                self.assertEqual(classify(self.record(), bad_output, '', self.assertion_result()), 'uncertain')

    def test_captured_explicit_assertion_failed_error_is_an_assertion_kill(self):
        # Layout read from twelve actual CA SIN native assertion failures.
        observed = ('   FAILED  Tests\\CA\\Sin\\FakerTest > it forms a bounded…  AssertionFailedError   \n'
                    '  Structural SIN construction must succeed: Stdnum\\CA\\InvalidSinException\n'
                    '  at tests/CA/Sin/FakerTest.php:20\n'
                    '  Tests: 1 failed, 3 passed, 2921 pending (23 assertions)\n'
                    '  Duration: 5.18s\n')
        record = self.record(); record['argv'] = ['vendor/bin/pest', '--bail']
        evidence = self.assertion_result(tests=2925, run=4, assertions=23)
        self.assertEqual(classify(record, observed, '', evidence), 'killed')
        # Another active error in the same completed run still excludes credit.
        self.assertEqual(classify(record, observed + ' TypeError\n', '', evidence), 'uncertain')

    def test_external_timeout_status_with_empty_xml_stays_zero_credit_timeout(self):
        from focused_mutation_units import result_for_exit
        record = self.record(result_for_exit(124), 124)
        self.assertEqual(classify(record, '', ''), 'timeout')
        self.assertEqual(conservative_score(['timeout'], 78)['killed'], 0)

    def test_actual_timeout_empty_junit_has_no_population_and_does_not_abort(self):
        from focused_mutation_units import junit
        root=Path(__file__).resolve().parents[2]
        controls=Path(os.environ.get('STDNUM_VERIFY_ROOT', root.parent / 'stdnum-verification')) / 'controls'
        with tempfile.TemporaryDirectory(prefix='mutation-empty-junit-',dir=controls) as temporary:
            empty=Path(temporary)/'timeout.xml';empty.write_bytes(b'')
            self.assertIsNone(junit(empty))

    def test_only_assertion_kills_contribute_to_the_conservative_score(self):
        observed=' FAILED Tests\\Example > checks\n TypeError\n Return value must be string\n at src/Example.php:12\n Tests: 1 failed (0 assertions)\n Duration: 0.01s\n'
        self.assertEqual(classify(self.record(exit_code=2), observed, '', self.error_result()), 'active_error')
        for category in ['active_error', 'warning_or_diagnostic', 'timeout', 'uncertain', 'incomplete']:
            with self.subTest(category=category):
                result = conservative_score(['killed'] * 5 + [category] * 2, 88)
                self.assertEqual((result['killed'], result['total'], result['qualification_status']), (5, 7, 'MEASUREMENT_INCOMPLETE' if category=='incomplete' else 'REVIEW_REQUIRED'))
        self.assertEqual(conservative_score(['killed'] * 7, 88)['qualification_status'],'MEASURED')

    def test_reproducing_a_selected_test_error_preserves_the_observed_category_and_score(self):
        controls = Path(os.environ.get('STDNUM_VERIFY_ROOT', Path(__file__).resolve().parents[3] / 'stdnum-verification')) / 'controls'
        with tempfile.TemporaryDirectory(prefix='mutation-replay-score-', dir=controls) as folder:
            session = Path(folder)
            resources = session / 'mutation-resources'
            observation = resources / 'observations'
            sources = observation / 'sources'
            proofs = resources / 'child-proofs'
            sources.mkdir(parents=True)
            proofs.mkdir()
            original, modified = (hashlib.sha256(body).hexdigest() for body in [b'original', b'modified'])
            subject, override = (sources / (digest + '.php') for digest in [original, modified])
            subject.write_bytes(b'original')
            override.write_bytes(b'modified')
            runtime = {'binary': '/php', 'binary_sha256': 'php-digest', 'runtime': ['8.5'], 'ini_files_sha256': 'ini-digest'}
            (resources / 'parent-runtime.json').write_text(json.dumps(runtime))
            inventory = {}
            for case, output in {
                'assertion': ' Failed asserting that false is true.',
                'error': ' TypeError',
            }.items():
                capture = observation / case
                capture.mkdir()
                stdout = f' FAILED Tests\\Example > checks\n{output}\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'.encode()
                (capture / 'stdout.log').write_bytes(stdout)
                inventory[case] = {'file': str(subject), 'result': 'tested'}
                evidence = self.assertion_result() if case == 'assertion' else self.error_result(assertions=1)
                record = dict(self.record(exit_code=evidence['phpunit_exit']), **{'id': case, 'file': str(subject), 'start_line': 1, 'end_line': 1,
                    'modified_source_path': str(override), 'original_sha256': original, 'modified_sha256': modified,
                    'mutation_environment': {'PEST_MUTATION_TESTING': str(subject), 'PEST_MUTATION_FILE': str(override)},
                    'stdout_bytes': len(stdout), 'stderr_bytes': 0,
                    'capture': {'stdout': {'bytes': len(stdout)}, 'stderr': {'bytes': 0}}})
                (capture / 'record.json').write_text(json.dumps(record))
                proof = {'id': case, 'test_result': evidence, 'finished': True, 'target_included': True, 'php_binary': runtime['binary'],
                         'php_binary_sha256': runtime['binary_sha256'], 'php_version': runtime['runtime'][0],
                         'ini_files_sha256': runtime['ini_files_sha256'], 'target': str(subject),
                         'target_sha256_at_entry': original, 'override_sha256_at_entry': modified,
                         'effective_source_sha256_at_exit': modified, 'wrapper_target': str(subject), 'wrapper_override': str(override)}
                (proofs / (case + '.json')).write_text(json.dumps(proof))
            (observation / 'inventory.json').write_text(json.dumps({'inventory': inventory}))
            for reproduced in [False, True]:
                with self.subTest(reproduced=reproduced):
                    summary = summarize_observations(session, 88, {'error': {'qualified': reproduced}})
                    self.assertEqual(summary, json.loads((session / 'conservative-result.json').read_text()))
                    self.assertEqual(summary['counts'], {'killed': 1, 'active_error': 1})
                    self.assertEqual((summary['killed'], summary['total'], summary['qualification_status']), (1, 2, 'REVIEW_REQUIRED'))
                    error = next(row for row in summary['mutants'] if row['id'] == 'error')
                    self.assertEqual(error['active_error_reproduced'], reproduced)

    def test_actual_pest_failed_header_error_badge_has_no_initial_kill_credit(self):
        observed='   FAILED  Tests\\Example > it consumes o…  TypeError   \n  Return value must be string\n\n  at src/Example.php:12\n  Tests: 1 failed (0 assertions)\n  Duration: 0.01s\n'
        self.assertEqual(classify(self.record(exit_code=2), observed, '', self.error_result()), 'active_error')

    def test_captured_native_bail_output_credits_only_its_completed_failure(self):
        # Console lines read from the actual selected-child qualification; raw logs are ephemeral.
        observed="   FAILED  Tests\\Contract\\ExceptionInputTest > it derives the entry points f…   \n  Failed asserting that 'invalid_length' is null.\n  Tests:    1 failed, 249 passed, \x1b[2m1653 pending\x1b[22m (750 assertions)\n  Duration: 5.18s\n"
        record=self.record();record['argv']=['vendor/bin/pest','--bail']
        evidence = self.assertion_result(tests=1903, run=250, assertions=750)
        self.assertEqual(classify(record, observed, '', evidence), 'killed')
        record['argv']=['vendor/bin/pest']
        self.assertEqual(classify(record, observed, '', evidence), 'uncertain')

    def test_completed_green_is_survivor(self):
        observed=' PASS Tests\\Example\n Tests: 1 passed (2 assertions)\n Duration: 0.01s\n'
        evidence = self.assertion_result(assertions=2, failures=0, assertion_failures=0, phpunit_exit=0)
        self.assertEqual(classify(self.record('untested', 0), observed, '', evidence), 'survived')

    def test_timeout_never_earns_credit_even_with_partial_failed_test_output(self):
        observed=' FAILED Tests\\Example > checks\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'
        self.assertEqual(classify(self.record('timeout',143),observed,''),'timeout')

    def test_observed_pre_phpunit_warning_never_earns_assertion_or_error_credit(self):
        observed=' FAILED Tests\\Example > checks\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'
        record=self.record();record['child_diagnostics_seen']=True
        self.assertEqual(classify(record, observed, '', self.assertion_result()),'uncertain')

    def test_provider_bootstrap_no_test_warnings_stderr_and_incomplete_never_earn_credit(self):
        failed=' FAILED Tests\\Example > checks\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'
        for extra in ['The data provider specified for Example is invalid','An error occurred inside PHPUnit',
                      'No tests executed!','PHP Warning: broken environment',' WARN Tests\\Example',
                      ' Tests: 1 failed, 1 risky (2 assertions)']:
            with self.subTest(extra=extra):
                self.assertEqual(classify(self.record(), failed+'\n'+extra, '', self.assertion_result()),'uncertain')
        self.assertEqual(classify(self.record(), failed, 'Warning: startup', self.assertion_result()),'uncertain')
        self.assertEqual(classify(self.record(), 'FAILED Tests\\Example > checks', '', self.assertion_result()),'uncertain')
        record=self.record();record['state']='started'
        self.assertEqual(classify(record, failed, '', self.assertion_result()),'incomplete')

    def test_missing_actual_application_selection_or_nonempty_diff_is_uncertain(self):
        failed=' FAILED Tests\\Example > checks\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'
        for key,value in [('applied_readback',False),('diff_nonempty',False),('selected_filters',[])]:
            row=self.record();row[key]=value
            self.assertEqual(classify(row, failed, '', self.assertion_result()),'uncertain')

    def test_signals_nonzero_survivors_and_successful_failed_outcomes_are_uncertain(self):
        failed=' FAILED Tests\\Example > checks\n Tests: 1 failed (1 assertions)\n Duration: 0.01s\n'
        row=self.record();row['signaled']=True
        self.assertEqual(classify(row, failed, '', self.assertion_result()),'uncertain')
        self.assertEqual(classify(self.record('tested', 0), failed, '', self.assertion_result()),'uncertain')
        self.assertEqual(classify(self.record('untested', 1), failed, '', self.assertion_result()),'uncertain')

    def test_all_mutants_stay_in_denominator_without_rounded_threshold_credit(self):
        result=conservative_score(['killed']*78+['survived']*10+['timeout']*3+['uncertain']*4+['incomplete']*3+['uncovered']*2,78)
        self.assertFalse(result['measurement_complete']);self.assertIsNone(result['score']);self.assertEqual(result['total'],100);self.assertEqual(result['killed'],78)
        self.assertEqual(result['non_kill_credit'],0)
        self.assertEqual(conservative_score(['killed']*879+['survived']*121,88)['score'],87.9)
        self.assertFalse(conservative_score([],78)['measurement_complete'])


if __name__=='__main__':
    unittest.main()
