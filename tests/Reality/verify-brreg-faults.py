#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove focused Brreg schema/acquisition controls in an isolated physical tree.

python3 tests/Reality/verify-brreg-faults.py --out=/tmp/no-vat-brreg-faults --php=php8.4
Only local copies change. The genuine corpus and original source remain untouched;
ordinary execution uses retained observations and never issues an authority request.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import xml.etree.ElementTree as ET


def sha(data):
    return hashlib.sha256(data).hexdigest()


def run(tree, php, env, out, label, red=False):
    junit, log = out / (label + '.xml'), out / (label + '.log')
    with log.open('wb') as stream:
        proc = subprocess.run([php, 'vendor/bin/pest', 'tests/Reality/BrregEvidenceTest.php',
            '--parallel', '--processes=28', '--log-junit=' + str(junit)], cwd=tree, env=env,
            stdout=stream, stderr=subprocess.STDOUT)
    suites = ET.parse(junit).getroot().findall('testsuite')
    counts = {key: sum(int(s.get(key, '0')) for s in suites)
              for key in ['tests', 'assertions', 'failures', 'errors', 'skipped']}
    if counts['tests'] != 57 or counts['assertions'] <= 0 or counts['errors'] or counts['skipped']:
        raise RuntimeError(f'Incomplete/errored execution {label}: {counts}')
    if red:
        if proc.returncode == 0 or counts['failures'] <= 0:
            raise RuntimeError(f'Fault escaped: {label}')
    elif proc.returncode or counts['failures']:
        raise RuntimeError(f'GREEN failed {label}: {counts}')
    return {'exit': proc.returncode, **counts, 'log': str(log), 'junit': str(junit)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--tree', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--php', default='php8.4')
    args = parser.parse_args()
    args.out = args.out.resolve()
    args.out.mkdir(parents=True, exist_ok=False)
    php = shutil.which(args.php)
    if not php:
        raise RuntimeError('PHP runtime not available')
    tree = Path(tempfile.mkdtemp(prefix='brreg-physical-', dir=args.out)) / 'tree'
    source = args.tree.resolve()
    shutil.copytree(source, tree, ignore=shutil.ignore_patterns('.git', 'vendor', '.temp', '.pest', '.phpunit.cache', '__pycache__', 'build'))
    shutil.copytree(source / 'vendor', tree / 'vendor', copy_function=os.link)
    env = os.environ.copy()
    shim = tree.parent / 'bin'
    shim.mkdir()
    (shim / 'php').symlink_to(php)
    env['PATH'] = str(shim) + os.pathsep + env.get('PATH', '')
    actual = subprocess.check_output([php, '-r', 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\Tests\\Reality\\RealityCorpus::class))->getFileName();'], cwd=tree, env=env, text=True)
    expected = tree / 'tests/Reality/RealityCorpus.php'
    if Path(actual).resolve() != expected.resolve() or expected.is_symlink():
        raise RuntimeError('Child does not execute its own physical source')
    corpus = 'tests/Reality/RealityCorpus.php'
    builder = 'tests/Reality/builders/no_vat.py'
    faults = [
        ('false-status-accepted', corpus,
         "($record['registrertIMvaregisteret'] ?? null) !== true", "($record['registrertIMvaregisteret'] ?? null) === null"),
        ('string-true-accepted', corpus,
         "($record['registrertIMvaregisteret'] ?? null) !== true", "! in_array($record['registrertIMvaregisteret'] ?? null, [true, 'true'], true)"),
        ('canonical-record-mismatch', corpus,
         "            || $value !== $record['organisasjonsnummer'].'MVA'\n", ''),
        ('missing-authority-accepted', corpus,
         "($row['authority'] ?? null) !== 'brreg'", 'false'),
        ('all-evidence-omitted', corpus,
         '    private function assertBrregCorpus(string $where): void\n    {',
         '    private function assertBrregCorpus(string $where): void\n    {\n        if ($this->evidence === []) { return; }'),
        ('unlicensed-source-accepted', corpus,
         "            'licence' => 'NLOD-2.0',\n", ''),
        ('builder-false-positive-status', builder,
         "require(row.get('registrertIMvaregisteret') is status, 'Strict observed VAT status required')",
         "require(isinstance(row.get('registrertIMvaregisteret'), (bool, str)), 'Status present')"),
        ('builder-sole-trader-accepted', builder,
         "require(legal_form == form and legal_form in ['AS', 'ASA'], 'Corporate AS/ASA required')", 'pass'),
    ]
    records = []
    baseline = run(tree, php, env, args.out, 'baseline')
    for name, relative, before, after in faults:
        path = tree / relative
        original = path.read_bytes()
        if original.decode().count(before) != 1:
            raise RuntimeError('Fault target changed: ' + name)
        changed = original.decode().replace(before, after).encode()
        try:
            path.write_bytes(changed)
            if path.read_bytes() != changed or sha(changed) == sha(original):
                raise RuntimeError('Fault failed read-back: ' + name)
            red = run(tree, php, env, args.out, name + '-fault', True)
        finally:
            path.write_bytes(original)
        if path.read_bytes() != original:
            raise RuntimeError('Exact restoration failed: ' + name)
        green = run(tree, php, env, args.out, name + '-restored')
        records.append({'fault': name, 'path': relative, 'before_sha256': sha(original),
                        'applied_sha256': sha(changed), 'readback': True, 'restored': True,
                        'red': red, 'green': green})
    (args.out / 'results.json').write_text(json.dumps({'source': str(source), 'physical_source': actual,
        'baseline': baseline, 'faults': records}, indent=2) + '\n')
    print(f'{len(records)} Brreg focused defects discriminated with exact restoration and GREEN.')
    shutil.rmtree(tree.parent)


if __name__ == '__main__':
    main()
