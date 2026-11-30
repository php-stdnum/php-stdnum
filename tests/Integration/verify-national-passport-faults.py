#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Qualify identifier grammar and canonical-format tests with private overrides.

Select ordinary passports by country, or pass a type and a literal grammar substitution. The installed Pest
stream wrapper reads a private source override; canonical source and vendor are
never changed or copied. Each original/applied/exact-restored phase runs the
country's committed tests in parallel and reads native JUnit counters. Runtime,
autoload, reflection, wrapper and effective-source identities are read inside
actual test workers. Raw observations belong only in managed temporary storage.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import sys
import xml.etree.ElementTree as ET

sys.dont_write_bytecode = True

from verification_storage import Workspace, checked_run, digest, source_identity, signature
from mutation_resources import validate_runtime
from mutation_observation import ANSI, INVALID_OUTPUT


BOOTSTRAP = r'''<?php
declare(strict_types=1);
require __AUTOLOAD__;
(static function (): void {
    $target = getenv('PEST_MUTATION_TESTING');
    $override = getenv('PEST_MUTATION_FILE');
    $directory = getenv('STDNUM_PASSPORT_FAULT_PROOFS');
    $class = getenv('STDNUM_PASSPORT_FAULT_CLASS');
    if (!is_string($target) || !is_string($override) || !is_string($directory)
        || !is_string($class) || !is_dir($directory)) {
        throw new RuntimeException('Passport fault source identity is unavailable.');
    }
    $reflection = new ReflectionClass($class);
    $ini = [];
    foreach ([php_ini_loaded_file(), php_ini_scanned_files()] as $files) {
        foreach (explode(',', (string) $files) as $file) {
            $file = trim($file);
            if ($file !== '') { $ini[$file] = hash_file('sha256', $file); }
        }
    }
    $wrapper = [];
    foreach (['path', 'override'] as $property) {
        $field = new ReflectionProperty(Pest\Mutate\Support\StreamWrapper::class, $property);
        $wrapper[$property] = realpath($field->getValue());
    }
    $record = [
        'pid' => getmypid(), 'test_token' => getenv('TEST_TOKEN'),
        'php_binary' => realpath(PHP_BINARY), 'php_version' => PHP_VERSION,
        'php_binary_sha256' => hash_file('sha256', PHP_BINARY),
        'ini_files_sha256' => $ini,
        'autoload' => __AUTOLOAD__, 'autoload_sha256' => hash_file('sha256', __AUTOLOAD__),
        'class' => $class, 'reflection_path' => realpath($reflection->getFileName()),
        'target' => realpath($target), 'override' => realpath($override),
        'effective_sha256' => hash_file('sha256', $target),
        'override_sha256' => hash_file('sha256', $override),
        'wrapper' => $wrapper, 'finished' => false,
    ];
    register_shutdown_function(static function () use ($record, $directory, $target): void {
        $record['finished'] = true;
        $record['effective_sha256_at_exit'] = hash_file('sha256', $target);
        $record['target_included'] = in_array(realpath($target), array_map(realpath(...), get_included_files()), true);
        $error = error_get_last();
        $record['last_error'] = $error === null ? null : array_intersect_key($error, array_flip(['type', 'file', 'line']));
        $path = $directory.'/'.getmypid().'.json';
        $stream = fopen($path, 'xb');
        $body = json_encode($record, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
        if ($stream === false || fwrite($stream, $body) !== strlen($body) || !fclose($stream)) {
            throw new RuntimeException('Passport fault proof write failed.');
        }
    });
})();
'''


def literal(value):
    return "'" + str(value).replace('\\', '\\\\').replace("'", "\\'") + "'"


def run_phase(source, workspace, php, bootstrap, country, type_name, label, body, expected_tests=None):
    directory = workspace.work / label
    directory.mkdir()
    override = directory / (type_name + '.php')
    override.write_bytes(body)
    if override.read_bytes() != body:
        raise RuntimeError('Private override readback differs: ' + label)
    proofs = directory / 'proofs'
    proofs.mkdir()
    target = source / 'src' / country / (type_name + '.php')
    environment = workspace.environment()
    environment.update(PEST_MUTATION_TESTING=str(target), PEST_MUTATION_FILE=str(override),
                       STDNUM_PASSPORT_FAULT_PROOFS=str(proofs),
                       STDNUM_PASSPORT_FAULT_CLASS='Stdnum\\' + country + '\\' + type_name,
                       COMPOSER_DISABLE_NETWORK='1')
    junit = directory / 'junit.xml'
    command = ['timeout', '--signal=TERM', '--kill-after=2s', '120', php,
               str(source / 'vendor/bin/pest'), str(source / 'tests' / country / type_name),
               '--parallel', '--processes=28', '--compact', '--bootstrap=' + str(bootstrap),
               '--cache-directory=' + str(workspace.work / 'tmp' / 'phpunit-cache'),
               '--log-junit=' + str(junit)]
    log = directory / 'pest.log'
    stderr = directory / 'stderr.log'
    try:
        checked_run(command, source, environment, log, stderr_log=stderr)
    except RuntimeError:
        pass
    status = json.loads(log.with_suffix('.log.status.json').read_text())
    if status['truncated'] or status['resource_failure'] is not None or stderr.read_bytes():
        raise RuntimeError('Incomplete/resource-aborted fault phase earns no credit: ' + label)
    if not junit.is_file():
        raise RuntimeError('Missing native JUnit fault observation: ' + label)
    suites = ET.parse(junit).getroot().findall('testsuite')
    counts = {name: sum(int(suite.get(name, '0')) for suite in suites)
              for name in ['tests', 'assertions', 'failures', 'errors', 'skipped']}
    if counts['tests'] <= 0 or counts['assertions'] <= 0 or counts['errors'] or counts['skipped']:
        raise RuntimeError('No completed assertion population: ' + label + ' ' + json.dumps(counts))
    if expected_tests is not None and counts['tests'] != expected_tests:
        raise RuntimeError('Fault changed selected test population: ' + label)
    red = label.endswith('-applied')
    if (red and (status['exit'] != 1 or counts['failures'] <= 0)) or (
            not red and (status['exit'] != 0 or counts['failures'])):
        raise RuntimeError('Required assertion RED/GREEN absent: ' + label + ' ' + json.dumps(counts))
    text = log.read_text()
    if INVALID_OUTPUT.search(ANSI.sub('', text)):
        raise RuntimeError('A warning/no-test observation earns no credit: ' + label)
    actual = [json.loads(path.read_text()) for path in sorted(proofs.glob('*.json'))]
    workers = [row for row in actual if row['test_token'] is not False]
    if not workers:
        raise RuntimeError('Actual parallel test-worker source proof is missing: ' + label)
    expected = hashlib.sha256(body).hexdigest()
    for row in actual:
        if not (row['finished'] and row['target_included'] and row['target'] == str(target)
                and row['reflection_path'] == str(target) and row['override'] == str(override)
                and row['effective_sha256'] == expected == row['override_sha256'] == row['effective_sha256_at_exit']
                and row['wrapper'] == {'path': str(target), 'override': str(override)}
                and row['php_binary'] == php and row['php_binary_sha256'] == digest(php)
                and row['autoload'] == str(source / 'vendor/autoload.php')
                and row['autoload_sha256'] == digest(source / 'vendor/autoload.php')
                and row['ini_files_sha256'] == actual[0]['ini_files_sha256']):
            raise RuntimeError('Fault worker source/runtime readback differs: ' + label)
        if row['last_error'] and row['last_error']['type'] in [1, 2, 4, 8, 16, 32, 64, 128, 256, 512, 1024, 2048, 4096, 8192, 16384]:
            raise RuntimeError('Worker diagnostic receives no fault credit: ' + label)
    return {'phase': label, 'source_sha256': expected, 'native': counts,
            'exit': status['exit'], 'actual_workers': len(workers), 'proofs': actual,
            'canonical_source_modified': False, 'native_mutation_credit': False}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, default=Path(__file__).resolve().parents[2])
    selection = parser.add_mutually_exclusive_group(required=True)
    selection.add_argument('--countries', help='Comma-separated uppercase countries with ordinary passport tests')
    selection.add_argument('--identifier', nargs=3, action='append', metavar=('COUNTRY/TYPE', 'OLD', 'NEW'),
                           help='Apply one exact grammar substitution and the canonical-format fault per type')
    parser.add_argument('--explicit-mask', nargs=3, action='append', default=[], metavar=('TYPE', 'OLD', 'NEW'),
                        help='For a public type, verify an exact explicit masking fault instead of changing canonical display')
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    source = args.source.resolve()
    targets = ([([country, 'Passport'], None) for country in args.countries.split(',')] if args.countries else
               [(identifier.split('/'), (old.encode(), new.encode())) for identifier, old, new in args.identifier])
    names = ['/'.join(parts) for parts, _ in targets]
    if len(names) != len(set(names)) or any(re.fullmatch(r'(?:[A-Z]{2}|Global)/[A-Z][A-Za-z0-9]+', name) is None for name in names):
        parser.error('Select distinct identifier classes with focused test directories.')
    explicit_masks = {name: (old.encode(), new.encode()) for name, old, new in args.explicit_mask}
    if len(explicit_masks) != len(args.explicit_mask) or explicit_masks.keys() - set(names):
        parser.error('Each explicit mask must identify one selected type exactly once.')
    executable = shutil.which(args.php)
    if executable is None:
        parser.error('Selected PHP is unavailable.')
    php = str(Path(executable).resolve())
    validate_runtime(source)
    workspace = Workspace(source, args.out, reserve_bytes=8 * 1024**3,
                          max_work_bytes=512 * 1024**2, max_output_bytes=4 * 1024**2)
    try:
        before = signature(source_identity(source))
        bootstrap = workspace.work / 'source-proof-bootstrap.php'
        bootstrap.write_text(BOOTSTRAP.replace('__AUTOLOAD__', literal(source / 'vendor/autoload.php')))
        results = []
        for (country, type_name), substitution in targets:
            target = source / 'src' / country / (type_name + '.php')
            original = target.read_bytes()
            if substitution is None:
                patterns = re.findall(rb"preg_match\('([^']+)'", original)
                if len(patterns) != 2 or patterns[-1].count(b'[0-9]') < 1:
                    raise RuntimeError('Unqualified passport grammar hook: ' + country)
                substitution = patterns[-1], patterns[-1].replace(b'[0-9]', b'[0-9A]')
            old, new = substitution
            if not old or old == new or original.count(old) != 1:
                raise RuntimeError('Unqualified grammar hook: ' + str(target))
            grammar = original.replace(old, new, 1)
            needle = f'{type_name}Format $format = {type_name}Format::Raw'.encode()
            name = country + '/' + type_name
            mask_from, mask_to = explicit_masks.get(name, (needle, needle.replace(b'::Raw', b'::Masked')))
            if not mask_from or mask_from == mask_to or original.count(mask_from) != 1:
                raise RuntimeError('Unqualified mask hook: ' + str(target))
            privacy = original.replace(mask_from, mask_to, 1)
            privacy_label = 'explicit-raw-disclosure' if name in explicit_masks else 'masked-default'
            for name, modified in [('grammar', grammar), (privacy_label, privacy)]:
                if modified == original:
                    raise RuntimeError('Fault did not change source bytes.')
                label = country.lower() + '-' + type_name.lower() + '-' + name
                green = run_phase(source, workspace, php, bootstrap, country, type_name, label + '-original', original)
                red = run_phase(source, workspace, php, bootstrap, country, type_name, label + '-applied', modified, green['native']['tests'])
                restored = run_phase(source, workspace, php, bootstrap, country, type_name, label + '-restored', original, green['native']['tests'])
                if green['native'] != restored['native'] or target.read_bytes() != original:
                    raise RuntimeError('Exact restored source/result differs: ' + label)
                results.append({'country': country, 'type': type_name, 'fault': name, 'source': str(target),
                                'original_sha256': hashlib.sha256(original).hexdigest(),
                                'modified_sha256': hashlib.sha256(modified).hexdigest(),
                                'applied_readback': True, 'exact_restoration': True,
                                'phases': [green, red, restored]})
                (workspace.work / 'progress.json').write_text(json.dumps(results, indent=2) + '\n')
                print(json.dumps({'country': country, 'type': type_name, 'fault': name, 'phases': 3, 'status': 'PASS'}), flush=True)
        if signature(source_identity(source)) != before:
            raise RuntimeError('Canonical source changed during fault qualification.')
        validate_runtime(source)
        summary = {'status': 'PASS', 'targets': names, 'faults': len(results), 'phases': 3 * len(results),
                   'source_identity': before, 'source_or_vendor_modified': False,
                   'native_mutation_credit': False, 'actual_parallel_worker_readback': True}
        (workspace.work / 'results.json').write_text(json.dumps({**summary, 'results': results}, indent=2) + '\n')
        workspace.complete_external(summary, source / 'composer.lock')
        print(json.dumps(summary))
    finally:
        workspace.close()


if __name__ == '__main__':
    main()
