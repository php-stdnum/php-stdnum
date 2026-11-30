#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply five EE defects to a private class copy and run the independent Pest tests.

The main source and dependencies are never mutated or copied. Every parallel
worker loads the private class through an explicit bootstrap and proves its path.
Applied bytes, genuine assertion RED and exact restored GREEN are required.
"""

import argparse
import hashlib
import json
from pathlib import Path
import sys
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import checked_run, storage_environment


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    args = parser.parse_args()
    out = args.out.resolve()
    if out == ROOT or ROOT in out.parents:
        raise SystemExit('Use a new private output directory outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    env = storage_environment(out, max_work_bytes=32 * 1024 * 1024, max_output_bytes=1024 * 1024)
    original_path = ROOT / 'src/EE/Registrikood.php'
    original = original_path.read_bytes()
    target = out / 'Registrikood.php'
    bootstrap = out / 'bootstrap.php'
    bootstrap.write_text('<?php\nrequire ' + json.dumps(str(ROOT / 'vendor/autoload.php')) + ';\n'
                         'require ' + json.dumps(str(target)) + ';\n'
                         'if ((new ReflectionClass(Stdnum\\EE\\Registrikood::class))->getFileName() !== '
                         + json.dumps(str(target)) + ') throw new RuntimeException("Wrong executed EE source");\n')

    def run(label, green):
        junit = out / (label + '.xml')
        log = out / (label + '.log')
        command = [args.php, str(ROOT / 'vendor/bin/pest'), str(ROOT / 'tests/EE/Registrikood'),
                   '--bootstrap=' + str(bootstrap), '--parallel', '--processes=28', '--compact',
                   '--colors=never', '--log-junit=' + str(junit)]
        try:
            checked_run(command, ROOT, env, log)
        except RuntimeError:
            pass
        status = json.loads(log.with_suffix('.log.status.json').read_text())
        if status['truncated'] or status['resource_failure'] is not None:
            raise RuntimeError('Incomplete EE fault output earns no credit')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        counts = {'tests': len(cases), 'assertions': sum(int(c.get('assertions', 0)) for c in cases),
                  'failures': sum(len(c.findall('failure')) for c in cases),
                  'errors': sum(len(c.findall('error')) for c in cases),
                  'skipped': sum(len(c.findall('skipped')) for c in cases)}
        if counts['tests'] != 9 or counts['errors'] or counts['skipped']:
            raise RuntimeError('EE fault requires all nine tests and no errors or skips')
        if green and (status['exit'] != 0 or counts['failures']):
            raise RuntimeError('EE restoration did not pass')
        if not green and (status['exit'] != 1 or counts['failures'] < 1):
            raise RuntimeError('EE defect did not produce genuine assertion RED')
        return {'counts': counts, 'status': status}

    faults = [
        ('width-seven', b'strlen($normalized) !== 8', b'strlen($normalized) !== 7'),
        ('ascii-nine-excluded', b'[0-9]+', b'[0-8]+'),
        ('leading-zeros-lost', b'$this->value = $normalized;', b"$this->value = ltrim($normalized, '0');"),
        ('mask-discloses-code', b'RegistrikoodFormat::Masked => Mask::window($this->value)', b'RegistrikoodFormat::Masked => $this->value'),
        ('original-bound-bypassed', b'if (InputBound::exceeds($value))', b'if (false && InputBound::exceeds($value))'),
    ]
    target.write_bytes(original)
    baseline = run('baseline', True)
    records = []
    for name, before, after in faults:
        if original.count(before) != 1:
            raise RuntimeError('EE fault target is not unique: ' + name)
        changed = original.replace(before, after)
        target.write_bytes(changed)
        if target.read_bytes() != changed or changed == original:
            raise RuntimeError('EE mutation was not proven applied')
        applied = hashlib.sha256(changed).hexdigest()
        try:
            red = run(name, False)
        finally:
            target.write_bytes(original)
        if target.read_bytes() != original or original_path.read_bytes() != original:
            raise RuntimeError('EE source restoration is not exact')
        restored = run(name + '-restored', True)
        if restored['counts'] != baseline['counts']:
            raise RuntimeError('EE restored assertion population changed')
        records.append({'name': name, 'applied_sha256': applied, 'red': red, 'restored': restored})
    result = {'status': 'PASS', 'original_source_sha256': hashlib.sha256(original).hexdigest(),
              'baseline': baseline, 'faults': records, 'main_source_unchanged': True}
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'status': 'PASS', 'faults': len(records), 'baseline': baseline['counts']}))


if __name__ == '__main__':
    main()
