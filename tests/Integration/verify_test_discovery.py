#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Qualify deferred test setup with retained, actually applied native mutants.

Exercise the recorded child selection against original, mutated and restored code.
Compare both source definitions for identical cases and ordering.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import sys


def main():
    from verification_storage import Workspace, checked_run, digest, source_identity
    from mutation_observation import prepare_observed_command, classify, ANSI
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--observed-session', type=Path, required=True)
    parser.add_argument('--before-tests', type=Path, required=True)
    parser.add_argument('--id', action='append', required=True)
    parser.add_argument('--focused-unit-filters', action='store_true',
                        help='For controls only, retain the direct-unit filters read from the native record')
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    source = args.source.resolve()
    observation = args.observed_session.resolve() / 'mutation-resources/observations'
    workspace = Workspace(source, args.out)
    try:
        before = source_identity(source)
        (workspace.work / 'inputs-before.json').write_text(json.dumps(before, indent=2) + '\n')
        _, environment = prepare_observed_command(
            ['/usr/bin/php8.4', str(source / 'vendor/bin/pest'), '--mutate', '--parallel',
             '--everything', '--covered-only', '--path=src/Algorithm,src/Support', '--min=0'],
            workspace.environment(), source, workspace.work)
        parent = json.loads((workspace.work / 'mutation-resources/parent-runtime.json').read_text())
        # Evaluate the prefix read from each real file, before its first test.
        # Resolve __DIR__ to that test's real fixture directory in both arms.
        probe = r'''require $argv[1].'/vendor/autoload.php';$body=file_get_contents($argv[2]);$cut=strpos($body,"\nit(");if($cut===false)throw new RuntimeException('Test prefix unavailable');$prefix=substr($body,5,$cut-5);$prefix=str_replace('__DIR__',var_export($argv[1].'/tests/Detection',true),$prefix);$before=get_defined_functions()['user'];
eval($prefix);
$local=array_diff(get_defined_functions()['user'],$before);
$helper=static function(string $suffix) use ($local): string {
    $matches=array_values(array_filter($local,static fn(string $name): bool => str_ends_with($name,$suffix)));
    if(count($matches)!==1)throw new RuntimeException('Expected one fixture helper ending in '.$suffix);
    return $matches[0];
};
$eager=array_filter(get_defined_vars(),static fn(string $name): bool => str_ends_with($name,'Accept'),ARRAY_FILTER_USE_KEY);
$accepted=$eager ? array_values($eager)[0] : $helper('acceptance')();
echo json_encode(['corpus'=>$helper('corpus')(),'acceptance'=>$accepted],JSON_THROW_ON_ERROR);'''
        old_test = args.before_tests.resolve() / 'IdentityCollapseSweepTest.php'
        new_test = source / 'tests/Detection/IdentityCollapseSweepTest.php'
        payloads = []
        for label, path in [('old', old_test), ('new', new_test)]:
            payloads.append(checked_run(['/usr/bin/php8.4', '-r', probe, str(source), str(path)],
                                        source, environment, workspace.work / (label + '-collision.json.log')))
        assert payloads[0] == payloads[1], 'Corpus, acceptance, or row order changed'
        payload = json.loads(payloads[0])

        def replay(identifier):
            folder = workspace.work / identifier
            folder.mkdir(mode=0o700)
            row = json.loads((observation / identifier / 'record.json').read_text())
            assert row['id'] == identifier and row['applied_readback'] and row['diff_nonempty']
            old_output = observation / identifier / 'stdout.log'
            old_text = old_output.read_text()
            assert len(old_output.read_bytes()) == row['stdout_bytes']
            assert not re.search(r'^\s*Tests:', ANSI.sub('', old_text), re.M)
            assert row['state'] == 'finished' and row['exit_code'] != 0
            bodies = {}
            for phase, key in [('original', 'original'), ('modified', 'modified')]:
                path = observation / 'sources' / (row[key + '_sha256'] + '.php')
                body = path.read_bytes()
                assert hashlib.sha256(body).hexdigest() == row[key + '_sha256']
                bodies[phase] = body
            assert bodies['original'] != bodies['modified']
            assert digest(row['file']) == row['original_sha256']
            child_argv = list(row['argv'])
            selected_filters = row['selected_filters']
            if args.focused_unit_filters:
                prefix = re.sub('[^A-Za-z0-9]', '', Path(row['file']).stem) + 'Test::'
                selected_filters = [item for item in selected_filters if item.startswith(prefix)]
                assert selected_filters, 'No actual direct-unit filter was captured'
                child_argv = ['--filter="' + '|'.join(selected_filters) + '"'
                              if item.startswith('--filter=') else item for item in child_argv]
            records = []
            for phase, key in [('original', 'original'), ('modified', 'modified'), ('restored', 'original')]:
                override = folder / (phase + '.php')
                override.write_bytes(bodies[key])
                assert override.read_bytes() == bodies[key]
                proofs = folder / (phase + '-proofs')
                proofs.mkdir(mode=0o700)
                env = {**environment, **{k: str(v) for k, v in row['mutation_environment'].items()},
                       'PEST_MUTATION_FILE': str(override), 'STDNUM_MUTATION_CHILD_PROOFS': str(proofs),
                       'STDNUM_VERIFY_MAX_OUTPUT_BYTES': '1048576'}
                log, error = folder / (phase + '.log'), folder / (phase + '.stderr.log')
                argv = ['timeout', '--signal=TERM', '--kill-after=1s', str(row['timeout']), *child_argv]
                try:
                    checked_run(argv, source, env, log, stderr_log=error)
                except RuntimeError:
                    pass
                status = json.loads(log.with_suffix('.log.status.json').read_text())
                assert not status['truncated'] and status['resource_failure'] is None
                assert status['retained_bytes'] == status['output_bytes_seen'] == log.stat().st_size
                proof = json.loads((proofs / (identifier + '.json')).read_text())
                assert proof['finished'] and proof['target_included']
                assert proof['php_binary'] == parent['binary'] and proof['php_binary_sha256'] == parent['binary_sha256']
                assert proof['php_version'] == parent['runtime'][0] and proof['ini_files_sha256'] == parent['ini_files_sha256']
                assert proof['target'] == row['file'] and proof['target_sha256_at_entry'] == row['original_sha256']
                assert proof['override_sha256_at_entry'] == proof['effective_source_sha256_at_exit'] == digest(override)
                assert proof['wrapper_target'] == row['file'] and proof['wrapper_override'] == str(override)
                actual = {**row, 'exit_code': status['exit'], 'result': 'untested' if status['exit'] == 0 else 'tested',
                          'child_diagnostics_seen': bool(proof.get('diagnostics', {}).get('count') or proof.get('last_error'))}
                category = classify(actual, log.read_text(), error.read_text(), proof.get('test_result'))
                expected = ['killed', 'active_error'] if phase == 'modified' else ['survived']
                assert category in expected, (identifier, phase, category)
                records.append({'phase': phase, 'category': category, 'process': status, 'proof': proof})
            assert digest(row['file']) == row['original_sha256']
            return {'id': identifier, 'old_bootstrap_stdout_sha256': digest(old_output),
                    'old_bootstrap_had_no_completed_test': True, 'actual_recorded_filters': row['selected_filters'],
                    'focused_captured_filters': selected_filters, 'actual_child_argv': child_argv,
                    'actual_native_timeout': row['timeout'], 'records': records, 'native_credit': 0}

        # The recorded native timeouts are intentionally preserved. These broad
        # selections share Pest's coverage path, so qualify them serially.
        records = [replay(identifier) for identifier in args.id]
        after = source_identity(source)
        (workspace.work / 'inputs-after.json').write_text(json.dumps(after, indent=2) + '\n')
        assert after == before
        result = {'passed': True, 'controls': records, 'native_credit': 0,
                  'collision_actual_old_new_payload_equal': True, 'collision_payload_sha256': hashlib.sha256(payloads[0].encode()).hexdigest(),
                  'collision_corpus_values': len(payload['corpus']), 'collision_acceptance_rows': len(payload['acceptance']),
                  'old_test_sha256': digest(old_test), 'new_test_sha256': digest(new_test)}
        (workspace.work / 'qualification.json').write_text(json.dumps(result, indent=2) + '\n')
        workspace.complete_external({k: v for k, v in result.items() if k != 'controls'}, source / 'composer.lock')
        print(json.dumps({k: v for k, v in result.items() if k != 'controls'}))
    finally:
        workspace.close()


if __name__ == '__main__':
    sys.dont_write_bytecode = True
    main()
