#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate assertion credit with harmless, native one-mutant Pest runs.

Use a physically isolated, audited tooling package for each PHP. Each case
starts GREEN, executes the stock boolean mutant, then independently replays
the exact source bytes with the recorded test filter and reads PHPUnit JUnit.
"""
import argparse
import json
import os
from pathlib import Path
import shutil
import xml.etree.ElementTree as ET

from mutation_observation import prepare_observed_command, summarize_observations
from mutation_resources import check_mutation_resources, validate_runtime
from verification_storage import Workspace, checked_run, digest

SUBJECT = """<?php
final class ObservationSubject
{
    public static function succeeds(): bool
    {
        return true;
    }
}
"""
CASES = {
    'error': "if (!$result) { throw new Exception('Synthetic execution error'); }\n    expect(true)->toBeTrue();",
    'assertion': "expect($result)->toBeTrue();",
    'warning': "if (!$result) { trigger_error('Synthetic warning', E_USER_WARNING); }\n    expect($result)->toBeTrue();",
    'timeout': "if (!$result) { sleep(15); }\n    expect($result)->toBeTrue();",
    'incomplete': "if (!$result) { exit(2); }\n    expect(true)->toBeTrue();",
}


def replay(tooling, php, env, case, subject, row, selection, summary):
    """Use the native selection and independently inspect the JUnit outcome."""
    snapshots = case / 'mutation-resources/observations/sources'
    original = (snapshots / (row['original_sha256'] + '.php')).read_bytes()
    mutant = (snapshots / (row['modified_sha256'] + '.php')).read_bytes()
    if (original != subject.read_bytes() or original != SUBJECT.encode()
            or b'return false;' not in mutant or b'return true;' in mutant):
        raise RuntimeError('The observed boolean mutation did not apply to the control source.')
    before_mode = subject.stat().st_mode
    for phase, exact in [('original', original), ('mutant', mutant), ('restored', original)]:
        try:
            subject.write_bytes(exact)
            if subject.read_bytes() != exact:
                raise RuntimeError('Source readback differs from the observed snapshot.')
            output = case / (phase + '.xml')
            log = case / (phase + '.log')
            argv = [php, str(tooling / 'vendor/bin/pest'), '-c', str(case / 'phpunit.xml'),
                    '--bail', selection, '--colors=never', '--log-junit=' + str(output)]
            timeout_case = phase == 'mutant' and case.name == 'timeout'
            if timeout_case:
                argv = ['timeout', '--kill-after=1s', '2s', *argv]
            try:
                checked_run(argv, tooling, env, log, stderr_log=case / (phase + '.stderr'))
            except RuntimeError:
                if not log.with_suffix('.log.status.json').is_file():
                    raise
            status = json.loads(log.with_suffix('.log.status.json').read_bytes())
            if status['resource_failure'] or status['truncated'] or status['stderr_bytes_retained']:
                raise RuntimeError('The independent replay exceeded a resource or emitted stderr.')
            mutant_exit = {'assertion': 1, 'warning': 1, 'error': 2, 'incomplete': 2, 'timeout': 124}
            correct_exit = mutant_exit[case.name] if phase == 'mutant' else 0
            if status['exit'] != correct_exit:
                raise RuntimeError('Unexpected exit in the independent ' + phase + ' replay.')
            if phase == 'mutant' and case.name in {'incomplete', 'timeout'}:
                if output.exists() and output.stat().st_size:
                    raise RuntimeError('The deliberately interrupted test emitted a completed JUnit report.')
                summary[phase] = {'exit': correct_exit, 'junit': 'incomplete'}
                continue
            suite = ET.parse(output).getroot().find('testsuite')
            if suite is None or suite.get('tests') != '1':
                raise RuntimeError('Independent replay did not execute exactly one case.')
            test, = suite.findall('.//testcase')
            if test.get('name') != 'it executes the observation subject':
                raise RuntimeError('JUnit observed a different test from the selected control.')
            error = phase == 'mutant' and case.name == 'error'
            failure = phase == 'mutant' and case.name in {'assertion', 'warning'}
            totals = tuple(int(suite.attrib[key]) for key in ['errors', 'failures', 'assertions'])
            if totals != (int(error), int(failure), int(not error)):
                raise RuntimeError('JUnit did not discriminate the specified control.')
            if error and test.find('error').get('type') != 'Exception':
                raise RuntimeError('The JUnit error class differs from bare Exception.')
            if failure and test.find('failure').get('type') != 'PHPUnit\\Framework\\ExpectationFailedException':
                raise RuntimeError('The JUnit assertion is not the expected PHPUnit failure.')
            summary[phase] = dict(zip(['exit', 'errors', 'failures', 'assertions'], [correct_exit, *totals]))
        finally:
            subject.write_bytes(original)
            if subject.read_bytes() != original or subject.stat().st_mode != before_mode:
                raise RuntimeError('The disposable source was not exactly restored.')


def native_case(workspace, tooling, php, name):
    case = workspace.work / name
    source = case / 'subject'
    tests = case / 'tests'
    source.mkdir(parents=True)
    tests.mkdir()
    subject = source / 'ObservationSubject.php'
    subject.write_text(SUBJECT)
    (tests / 'ObservationSubjectTest.php').write_text(
        "<?php\nit('executes the observation subject', function (): void {\n"
        "    require_once __DIR__.'/../subject/ObservationSubject.php';\n"
        "    $result = ObservationSubject::succeeds();\n    " + CASES[name] + "\n});\n")
    config = case / 'phpunit.xml'
    config.write_text('<phpunit cacheDirectory=".phpunit.cache"><testsuites><testsuite name="control">'
                      '<directory>tests</directory></testsuite></testsuites><source><include>'
                      '<directory>subject</directory></include></source></phpunit>')
    env = workspace.environment()
    env['STDNUM_VERIFY_WORKSPACE'] = str(case)  # each case accounts for its own mutation session
    ini = case / 'ini'
    ini.mkdir()
    (ini / '99-subject.ini').write_text('pcov.directory=' + str(source) + '\n')
    env['PHP_INI_SCAN_DIR'] = env.get('PHP_INI_SCAN_DIR', '') + os.pathsep + str(ini)
    flags = ['--mutate', '--parallel', '--everything', '--covered-only', '--path=' + str(source),
             '--min=0', '--colors=never', '-c', str(config)]
    argv, env = prepare_observed_command([php, str(tooling / 'vendor/bin/pest'), *flags], env, tooling, case)
    checked_run(argv, tooling, env, case / 'native.log')
    check_mutation_resources(case)
    aggregate = summarize_observations(case, 88)
    row, = aggregate['mutants']
    if name == 'incomplete':
        # A child that stops inside a test cannot complete its proof, but it must have run the mutant.
        proof = json.loads((case / 'mutation-resources/child-proofs' / (row['id'] + '.json')).read_bytes())
        loaded = not row['child_proof_verified'] and proof['effective_source_sha256_at_exit'] == row['modified_sha256']
    else:
        loaded = row['child_proof_verified'] or name == 'timeout'
    if not loaded or Path(row['file']) != subject:
        raise RuntimeError('The native worker did not load the observed subject.')
    capture = case / 'mutation-resources/observations' / row['id'] / 'record.json'
    record = json.loads(capture.read_bytes())
    selection, = [arg for arg in record['argv'] if arg.startswith('--filter=')]
    if '--bail' not in record['argv'] or not record['diff_nonempty'] or not record['applied_readback']:
        raise RuntimeError('The native invocation did not apply the observed mutant.')
    summary = {'killed': aggregate['killed'], 'total': aggregate['total'], 'measurement_complete': aggregate['measurement_complete'],
               'category': row['category'], 'exit': row['exit_code']}
    if name == 'assertion':
        parent = case / 'mutation-resources/parent-runtime.json'
        original = parent.read_bytes()
        runtime = json.loads(original)
        runtime['binary_sha256'] = '0' * 64
        try:
            parent.write_text(json.dumps(runtime))
            if parent.read_bytes() == original:
                raise RuntimeError('Runtime identity fault did not apply.')
            rejected = summarize_observations(case, 88)
            if rejected['killed'] or rejected['mutants'][0]['category'] != 'uncertain':
                raise RuntimeError('Wrong-runtime observation earned assertion credit.')
        finally:
            parent.write_bytes(original)
        if parent.read_bytes() != original or summarize_observations(case, 88) != aggregate:
            raise RuntimeError('Assertion observation did not restore after the runtime fault.')
        summary['wrong_runtime_credit'] = 0
    if name == 'warning':
        proof = json.loads((case / 'mutation-resources/child-proofs' / (row['id'] + '.json')).read_bytes())
        if not proof['test_result']['issues'] and not proof['diagnostics']['count']:
            raise RuntimeError('Native warning did not reach the observation instrument.')
    replay(tooling, php, env, case, subject, row, selection, summary)
    return summary


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--tooling', type=Path, required=True)
    parser.add_argument('--php', required=True)
    parser.add_argument('--work-dir', type=Path, required=True)
    args = parser.parse_args()
    tooling = validate_runtime(args.tooling)
    php = str(Path(shutil.which(args.php) or args.php).resolve(strict=True))
    workspace = Workspace(Path(__file__).resolve().parents[2], args.work_dir)
    try:
        lock = digest(tooling / 'composer.lock')
        results = {name: native_case(workspace, tooling, php, name) for name in CASES}
        if digest(tooling / 'composer.lock') != lock:
            raise RuntimeError('The tooling lock changed during the controls.')
        print(json.dumps(results), flush=True)
        for name, item in results.items():
            expected = int(name == 'assertion')
            category = {'error': 'active_error', 'assertion': 'killed', 'incomplete': 'uncertain',
                        'warning': 'uncertain', 'timeout': 'timeout'}[name]
            if (item['killed'], item['total'], item['category']) != (expected, 1, category) or (expected and not item['measurement_complete']):
                raise RuntimeError('The native gate credited the wrong outcome in the ' + name + ' control.')
        workspace.complete_external(results, tooling / 'composer.lock')
    finally:
        workspace.close()


if __name__ == '__main__':
    main()
