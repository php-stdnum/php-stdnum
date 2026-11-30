#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove six focused TD3 tests discriminate source-backed defects.

Adapts tests/IN/verify-faults.py. Both native classes are loaded from private
source copies, with filename and SHA-256 readback in every Pest worker. Each
selected test runs unmodified GREEN, with a proven-applied defect assertion RED,
and exact-restored GREEN. No main source or dependency file is changed.
"""

import argparse
import hashlib
import json
from pathlib import Path
import re
import sys
import xml.etree.ElementTree as ET

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import checked_run, storage_environment


def digest(content):
    return hashlib.sha256(content).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--fault', action='append', help='Select an individual existing defect control')
    args = parser.parse_args()
    out = args.out.resolve()
    if out == ROOT or ROOT in out.parents:
        raise SystemExit('Use a fresh private output directory outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    env = storage_environment(out, max_work_bytes=32 * 1024 * 1024, max_output_bytes=1024 * 1024)
    files = {
        'Stdnum\\TravelDocument\\Td3': ROOT / 'src/TravelDocument/Td3.php',
        'Stdnum\\TravelDocument\\Td3\\MrzDate': ROOT / 'src/TravelDocument/Td3/MrzDate.php',
    }
    originals = {name: path.read_bytes() for name, path in files.items()}
    targets = {name: out / path.name for name, path in files.items()}
    tests = ROOT / 'tests/TravelDocument/Td3'
    test_identity = {path.name: digest(path.read_bytes()) for path in sorted(tests.glob('*.php'))}
    bootstrap = out / 'bootstrap.php'

    def private_bootstrap():
        lines = ['<?php', 'require ' + json.dumps(str(ROOT / 'vendor/autoload.php')) + ';']
        for target in targets.values():
            lines.append('require ' + json.dumps(str(target)) + ';')
        for name, target in targets.items():
            lines.append('if ((new ReflectionClass(' + json.dumps(name) + '))->getFileName() !== '
                         + json.dumps(str(target)) + ' || hash_file("sha256", ' + json.dumps(str(target))
                         + ') !== ' + json.dumps(digest(target.read_bytes()))
                         + ') throw new RuntimeException("Wrong executed private TD3 source");')
        bootstrap.write_text('\n'.join(lines) + '\n')

    def run(label, selection, green):
        private_bootstrap()
        junit, log = out / (label + '.xml'), out / (label + '.log')
        command = [args.php, str(ROOT / 'vendor/bin/pest'), str(tests), '--filter=' + selection,
                   '--bootstrap=' + str(bootstrap), '--parallel', '--processes=28', '--compact',
                   '--colors=never', '--log-junit=' + str(junit)]
        try:
            checked_run(command, ROOT, env, log)
        except RuntimeError:
            pass
        status_path = log.with_suffix('.log.status.json')
        if not status_path.is_file() or not junit.is_file():
            raise RuntimeError('Fault observation is missing complete status or JUnit output')
        status = json.loads(status_path.read_text())
        if status['truncated'] or status['resource_failure'] is not None:
            raise RuntimeError('Incomplete fault output earns no credit')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        counts = dict(tests=len(cases), assertions=sum(int(case.get('assertions', 0)) for case in cases),
                      failures=sum(len(case.findall('failure')) for case in cases),
                      errors=sum(len(case.findall('error')) for case in cases),
                      skipped=sum(len(case.findall('skipped')) for case in cases))
        if counts['tests'] != 1 or counts['assertions'] < 1 or counts['errors'] or counts['skipped']:
            raise RuntimeError('Fault requires one selected test, assertions and no errors/skips: ' + str(counts))
        if re.search(r'(?:PHP )?(?:Warning|Deprecated|Notice):|^\s*(?:WARN|RISKY|WARNINGS)\b', log.read_text(), re.M):
            raise RuntimeError('Warnings, notices and risky observations earn no fault credit')
        if green and (status['exit'] != 0 or counts['failures']):
            raise RuntimeError('Unmodified or restored test did not pass')
        if not green and (status['exit'] != 1 or counts['failures'] < 1):
            raise RuntimeError('Applied defect did not produce genuine assertion RED')
        return dict(counts=counts, status=status)

    native = 'Stdnum\\TravelDocument\\Td3'
    date = 'Stdnum\\TravelDocument\\Td3\\MrzDate'
    controls = [
        # Part 3 §4.2: ASCII alphabet excludes space. Both line scans change.
        ('alphabet-admits-space', native, b'[A-Z0-9<]{44}', b'[A-Z0-9< ]{44}', 2,
         'requires two exact 44 byte lines and never silently normalizes input'),
        # Part 4 §4.2.4: document-number control at position10 is mandatory.
        ('document-number-control-bypassed', native,
         b'if (self::digit(substr($line2, 0, 9)) !== $line2[9])',
         b'if (false && self::digit(substr($line2, 0, 9)) !== $line2[9])', 1,
         'keeps supported TD3 operations total for official fictional specimens and typed rejection probes'),
        # Part 4 §4.2.2.2: optional control filler only for absent optional data.
        ('optional-filler-allowed-for-present-data', native,
         b"! ($optional === '<<<<<<<<<<<<<<' && $line2[42] === '<')",
         b"$line2[42] !== '<'", 1,
         'accepts both official absent optional data controls and rejects filler for present data'),
        # Part 4 §4.2.4: composite includes all three protected ranges.
        ('composite-control-bypassed', native,
         b'if (self::digit($composite) !== $line2[43])',
         b'if (false && self::digit($composite) !== $line2[43])', 1,
         'applies composite weights continuously and excludes nationality and sex'),
        # Part 3 §4.8: checksum consistency cannot make an impossible date valid.
        ('impossible-date-admitted', date,
         b'public static function isPossible(#[SensitiveParameter] string $value): bool\n    {',
         b'public static function isPossible(#[SensitiveParameter] string $value): bool\n    {\n        return true;', 1,
         'retains unknown and partial birth dates including unknown individual digits'),
        # Owner security contract: default debug never discloses source lines.
        ('debug-dumps-source-lines', native, b"return ['mrz' => '[REDACTED]'];",
         b"return ['line1' => $this->rawLines()[0], 'line2' => $this->rawLines()[1]];", 1,
         'keeps default JSON string debugging export and serialization surfaces free of MRZ data'),
    ]
    if args.fault:
        if set(args.fault) - {control[0] for control in controls}:
            raise RuntimeError('Unknown focused fault selection')
        controls = [control for control in controls if control[0] in args.fault]
    records = []
    for target_name, target in targets.items():
        target.write_bytes(originals[target_name])
    for label, name, before, after, occurrences, selection in controls:
        original = originals[name]
        if original.count(before) != occurrences:
            raise RuntimeError('Fault byte target population changed: ' + label)
        baseline = run(label + '-baseline', selection, True)
        changed = original.replace(before, after)
        targets[name].write_bytes(changed)
        if changed == original or targets[name].read_bytes() != changed:
            raise RuntimeError('Fault was not proven applied by byte readback')
        try:
            red = run(label, selection, False)
        finally:
            targets[name].write_bytes(original)
        if any(path.read_bytes() != originals[key] for key, path in targets.items()):
            raise RuntimeError('Private source restoration is not exact')
        if any(path.read_bytes() != originals[key] for key, path in files.items()):
            raise RuntimeError('Main source changed during fault controls')
        restored = run(label + '-restored', selection, True)
        if restored['counts'] != baseline['counts']:
            raise RuntimeError('Restored assertion population changed')
        records.append(dict(name=label, class_name=name, test_filter=selection,
                            original_sha256=digest(original), applied_sha256=digest(changed),
                            applied_byte_readback=True, every_worker_source_readback=True,
                            baseline=baseline, red=red, restored=restored))
        print(label + ': applied assertion RED, exact-restored GREEN', flush=True)
    if test_identity != {path.name: digest(path.read_bytes()) for path in sorted(tests.glob('*.php'))}:
        raise RuntimeError('Test source changed during fault controls')
    result = dict(status='PASS', source_sha256={name: digest(content) for name, content in originals.items()},
                  tests_sha256=test_identity, faults=records, main_source_unchanged=True)
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(dict(status='PASS', faults=len(records), selected_tests_per_observation=1)))


if __name__ == '__main__':
    main()
