#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply six RFC defects to a private class copy and run the independent Pest tests.

The main source and dependencies are never mutated. Every parallel
worker loads the private class through an explicit bootstrap and proves its path.
Applied bytes, genuine assertion RED and exact restored GREEN are required.
"""

import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import checked_run, storage_environment


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.5')
    args = parser.parse_args()
    out = args.out.resolve()
    if out == ROOT or ROOT in out.parents:
        raise SystemExit('Use a new private output directory outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    env = storage_environment(out, max_work_bytes=32 * 1024 * 1024, max_output_bytes=1024 * 1024)
    probe = "require 'vendor/autoload.php'; echo json_encode(['version'=>PHP_VERSION,'binary'=>PHP_BINARY,'pest'=>(new ReflectionClass(Pest\\TestSuite::class))->getFileName()],JSON_THROW_ON_ERROR);"
    runtime = json.loads(subprocess.check_output([args.php, '-r', probe], cwd=ROOT, env=env))
    if not Path(runtime['pest']).resolve().is_relative_to((ROOT / 'vendor').resolve()):
        raise RuntimeError('RFC faults require the qualified local dependency graph')
    original_path = ROOT / 'src/MX/Rfc.php'
    original = original_path.read_bytes()
    target = out / 'Rfc.php'
    bootstrap = out / 'bootstrap.php'
    bootstrap.write_text('<?php\nrequire ' + json.dumps(str(ROOT / 'vendor/autoload.php')) + ';\n'
                         'require ' + json.dumps(str(target)) + ';\n'
                         'if ((new ReflectionClass(Stdnum\\MX\\Rfc::class))->getFileName() !== '
                         + json.dumps(str(target)) + ') throw new RuntimeException("Wrong executed RFC source");\n')

    def run(label, green, expected=None):
        junit = out / (label + '.xml')
        log = out / (label + '.log')
        command = [args.php, str(ROOT / 'vendor/bin/pest'), str(ROOT / 'tests/MX/Rfc'),
                   '--bootstrap=' + str(bootstrap), '--parallel', '--processes=28', '--compact',
                   '--colors=never', '--log-junit=' + str(junit)]
        try:
            checked_run(command, ROOT, env, log)
        except RuntimeError:
            pass
        status = json.loads(log.with_suffix('.log.status.json').read_text())
        if status['truncated'] or status['resource_failure'] is not None:
            raise RuntimeError('Incomplete RFC fault output earns no credit')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        counts = {'tests': len(cases), 'assertions': sum(int(c.get('assertions', 0)) for c in cases),
                  'failures': sum(len(c.findall('failure')) for c in cases),
                  'errors': sum(len(c.findall('error')) for c in cases),
                  'skipped': sum(len(c.findall('skipped')) for c in cases)}
        if counts['tests'] < 1 or expected not in (None, counts['tests']) or counts['errors'] or counts['skipped']:
            raise RuntimeError('RFC fault requires every test and no errors or skips: ' + str(counts))
        if green and (status['exit'] != 0 or counts['failures']):
            raise RuntimeError('RFC restoration did not pass')
        if not green and (status['exit'] != 1 or counts['failures'] < 1):
            raise RuntimeError('RFC defect did not produce genuine assertion RED')
        return {'counts': counts, 'status': status}

    faults = [
        ('prefix-enye-excluded', "[A-ZÑ&]{3,4}".encode(), b"[A-Z&]{3,4}"),
        ('verifier-letter-range-expanded', b"[0-9A]\\z/uD", b"[A-Z0-9]\\z/uD"),
        ('zero-month-accepted', b"$month < 1 ||", b"$month < 0 ||"),
        ('day-32-accepted', b"$day > 31", b"$day > 32"),
        ('foreign-person-generic-lost', b"'EXTF900101NI1', ", b""),
        ('masked-rfc-disclosed', "RfcFormat::Masked => Mask::window(str_replace('Ñ', 'N', $this->value))".encode(), b"RfcFormat::Masked => $this->value"),
    ]
    target.write_bytes(original)
    baseline = run('baseline', True)
    records = []
    for name, before, after in faults:
        if original.count(before) != 1:
            raise RuntimeError('RFC fault target is not unique: ' + name)
        changed = original.replace(before, after)
        target.write_bytes(changed)
        if target.read_bytes() != changed or changed == original:
            raise RuntimeError('RFC mutation was not proven applied')
        applied = hashlib.sha256(changed).hexdigest()
        try:
            red = run(name, False, baseline['counts']['tests'])
        finally:
            target.write_bytes(original)
        if target.read_bytes() != original or original_path.read_bytes() != original:
            raise RuntimeError('RFC source restoration is not exact')
        restored = run(name + '-restored', True)
        if restored['counts'] != baseline['counts']:
            raise RuntimeError('RFC restored assertion population changed')
        records.append({'name': name, 'applied_sha256': applied, 'red': red, 'restored': restored})
    result = {'status': 'PASS', 'original_source_sha256': hashlib.sha256(original).hexdigest(),
              'runtime': runtime, 'lock_sha256': hashlib.sha256((ROOT / 'composer.lock').read_bytes()).hexdigest(),
              'installed_sha256': hashlib.sha256((ROOT / 'vendor/composer/installed.json').read_bytes()).hexdigest(),
              'baseline': baseline, 'faults': records, 'main_source_unchanged': True}
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'status': 'PASS', 'faults': len(records), 'baseline': baseline['counts']}))


if __name__ == '__main__':
    main()
