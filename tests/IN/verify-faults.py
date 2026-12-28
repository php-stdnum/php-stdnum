#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply focused PAN/GSTIN defects to a private class copy using parallel Pest.

Adapts the established EE source-only controller. Main source and dependencies
remain unchanged; each worker proves its actual private class path. Applied-byte
readback, genuine assertion RED, complete output and restored GREEN are required.
"""

import argparse
import hashlib
import json
from pathlib import Path
import sys
import xml.etree.ElementTree as ET

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import checked_run, storage_environment


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.5')
    parser.add_argument('--type', choices=['Pan', 'Gstin'], required=True)
    parser.add_argument('--fault', action='append', help='Run only the named fault after a bounded recipe correction')
    args = parser.parse_args()
    out = args.out.resolve()
    if out == ROOT or ROOT in out.parents:
        raise SystemExit('Use a fresh private output directory outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    env = storage_environment(out, max_work_bytes=32 * 1024 * 1024, max_output_bytes=1024 * 1024)
    name = args.type
    original_path = ROOT / ('src/IN/' + name + '.php')
    original = original_path.read_bytes()
    target = out / (name + '.php')
    bootstrap = out / 'bootstrap.php'
    bootstrap.write_text('<?php\nrequire ' + json.dumps(str(ROOT / 'vendor/autoload.php')) + ';\n'
                         'require ' + json.dumps(str(target)) + ';\n'
                         'if ((new ReflectionClass(Stdnum\\IN\\' + name + '::class))->getFileName() !== '
                         + json.dumps(str(target)) + ') throw new RuntimeException("Wrong executed IN source");\n')

    def run(label, green, expected=None):
        junit, log = out / (label + '.xml'), out / (label + '.log')
        command = [args.php, str(ROOT / 'vendor/bin/pest'), str(ROOT / ('tests/IN/' + name)),
                   '--bootstrap=' + str(bootstrap), '--parallel', '--processes=28', '--compact',
                   '--colors=never', '--log-junit=' + str(junit)]
        try:
            checked_run(command, ROOT, env, log)
        except RuntimeError:
            pass
        status = json.loads(log.with_suffix('.log.status.json').read_text())
        if status['truncated'] or status['resource_failure'] is not None:
            raise RuntimeError('Incomplete fault output earns no credit')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        counts = dict(tests=len(cases), assertions=sum(int(c.get('assertions', 0)) for c in cases),
                      failures=sum(len(c.findall('failure')) for c in cases),
                      errors=sum(len(c.findall('error')) for c in cases),
                      skipped=sum(len(c.findall('skipped')) for c in cases))
        if counts['tests'] < 1 or expected not in (None, counts['tests']) or counts['assertions'] < counts['tests'] or counts['errors'] or counts['skipped']:
            raise RuntimeError('Fault requires the full per-type population, assertions and no errors/skips: ' + str(counts))
        if green and (status['exit'] != 0 or counts['failures']):
            raise RuntimeError('Restoration did not pass')
        if not green and (status['exit'] != 1 or counts['failures'] < 1):
            raise RuntimeError('Applied defect did not produce genuine assertion RED')
        return dict(counts=counts, status=status)

    faults = [
        ('width-nine', b'strlen($normalized) !== 10', b'strlen($normalized) !== 9'),
        ('individual-holder-excluded', b"str_contains('ABCFGHJLPT', $normalized[3])", b"str_contains('ABCFGHJLT', $normalized[3])"),
        ('zero-serial-accepted', b" || substr($normalized, 5, 4) === '0000'", b''),
        ('last-letter-rule-invented', b'[A-Z]{5}[0-9]{4}[A-Z]', b'[A-Z]{5}[0-9]{4}[A-Y]'),
        ('mask-discloses-pan', b'PanFormat::Masked => Mask::window($this->value)', b'PanFormat::Masked => $this->value'),
        ('original-bound-bypassed', b'if (InputBound::exceeds($value))', b'if (false && InputBound::exceeds($value))'),
    ] if name == 'Pan' else [
        ('width-fourteen', b'strlen($normalized) !== 15', b'strlen($normalized) !== 14'),
        ('state-seven-excluded', b'[0-9]{2}[A-Z0-9]{13}', b'[0-6]{2}[A-Z0-9]{13}'),
        ('ordinary-pan-z-imposed', b'[0-9]{2}[A-Z0-9]{13}', b'[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[A-Z0-9]'),
        ('separate-uin-accepted', b'if (UnsupportedIdentifiers::isDeclaredClass(self::class, $normalized))', b'if (false && UnsupportedIdentifiers::isDeclaredClass(self::class, $normalized))'),
        ('opaque-control-restricted', b'$this->value = $normalized;', b"if ($normalized[14] !== '0') { throw InvalidGstinException::invalidFormat($normalized); } $this->value = $normalized;"),
        ('mask-discloses-gstin', b'GstinFormat::Masked => Mask::window($this->value)', b'GstinFormat::Masked => $this->value'),
    ]
    if args.fault:
        if set(args.fault) - {fault[0] for fault in faults}:
            raise RuntimeError('Unknown focused fault selection')
        faults = [fault for fault in faults if fault[0] in args.fault]
    target.write_bytes(original)
    baseline = run('baseline', True)
    records = []
    for label, before, after in faults:
        if original.count(before) != 1:
            raise RuntimeError('Fault target is not unique: ' + label)
        changed = original.replace(before, after)
        target.write_bytes(changed)
        if changed == original or target.read_bytes() != changed:
            raise RuntimeError('Mutation was not proven applied')
        try:
            red = run(label, False, baseline['counts']['tests'])
        finally:
            target.write_bytes(original)
        if target.read_bytes() != original or original_path.read_bytes() != original:
            raise RuntimeError('Source restoration is not exact')
        restored = run(label + '-restored', True)
        if restored['counts'] != baseline['counts']:
            raise RuntimeError('Restored assertion population changed')
        records.append(dict(name=label, applied_sha256=hashlib.sha256(changed).hexdigest(), applied_readback=True,
                            red=red, restored=restored))
        print(name + '/' + label + ': applied assertion RED, exact-restored GREEN', flush=True)
    result = dict(status='PASS', type=name, original_source_sha256=hashlib.sha256(original).hexdigest(),
                  baseline=baseline, faults=records, main_source_unchanged=True)
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(dict(status='PASS', type=name, faults=len(records), baseline=baseline['counts'])))


if __name__ == '__main__':
    main()
