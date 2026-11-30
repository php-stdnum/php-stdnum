#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove seven RO passport contracts discriminate actual private source defects.

Uses the established TD3 focused-control method: three small private source
copies, actual worker filename/hash readback, assertion RED between original
and exact-restored GREEN. No vendor archive, main-source edit or live service.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import sys
import xml.etree.ElementTree as ET

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import checked_run, storage_environment


def digest(data):
    return hashlib.sha256(data).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', required=True, type=Path)
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--fault', action='append')
    args = parser.parse_args()
    out = args.out.resolve()
    if out == ROOT or ROOT in out.parents:
        raise RuntimeError('Use a fresh private directory outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    environment = storage_environment(out, max_work_bytes=32 * 1024 * 1024, max_output_bytes=1024 * 1024)
    php = Path(shutil.which(args.php) or args.php).resolve()
    files = {name: ROOT / ('src/RO/' + name.rsplit('\\', 1)[1] + '.php') for name in [
        'Stdnum\\RO\\PassportFormat', 'Stdnum\\RO\\InvalidPassportException', 'Stdnum\\RO\\Passport']}
    originals = {name: path.read_bytes() for name, path in files.items()}
    targets = {name: out / path.name for name, path in files.items()}
    tests = ROOT / 'tests/RO/Passport'
    test_identity = {path.name: digest(path.read_bytes()) for path in sorted(tests.iterdir()) if path.is_file()}
    bootstrap = out / 'bootstrap.php'

    def run(label, selection, green):
        lines = ['<?php', 'require ' + json.dumps(str(ROOT / 'vendor/autoload.php')) + ';']
        lines += ['require ' + json.dumps(str(path)) + ';' for path in targets.values()]
        for name, target in targets.items():
            lines.append('if ((new ReflectionClass(' + json.dumps(name) + '))->getFileName() !== '
                         + json.dumps(str(target)) + ' || hash_file("sha256", ' + json.dumps(str(target))
                         + ') !== ' + json.dumps(digest(target.read_bytes()))
                         + ') throw new RuntimeException("Wrong executed private RO passport source");')
        bootstrap.write_text('\n'.join(lines) + '\n')
        junit, log = out / (label + '.xml'), out / (label + '.log')
        command = [str(php), str(ROOT / 'vendor/bin/pest'), str(tests), '--filter=' + selection,
                   '--bootstrap=' + str(bootstrap), '--parallel', '--processes=28', '--compact',
                   '--colors=never', '--cache-directory=' + str(out / 'phpunit-cache'), '--log-junit=' + str(junit)]
        try:
            checked_run(command, ROOT, environment, log)
        except RuntimeError:
            pass
        status_file = log.with_suffix('.log.status.json')
        if not status_file.is_file() or not junit.is_file():
            raise RuntimeError('A complete actual status and JUnit observation is required')
        status = json.loads(status_file.read_text())
        if status['truncated'] or status['resource_failure'] is not None or status['retained_bytes'] != status['output_bytes_seen']:
            raise RuntimeError('Incomplete fault output earns no credit')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        counts = dict(tests=len(cases), assertions=sum(int(case.get('assertions', 0)) for case in cases),
                      failures=sum(len(case.findall('failure')) for case in cases),
                      errors=sum(len(case.findall('error')) for case in cases),
                      skipped=sum(len(case.findall('skipped')) for case in cases))
        if counts['tests'] != 1 or counts['assertions'] < 1 or counts['errors'] or counts['skipped']:
            raise RuntimeError('One selected test with assertions and no errors/skips is required: ' + str(counts))
        if re.search(r'(?:PHP )?(?:Warning|Deprecated|Notice):|^\s*(?:WARN|RISKY|WARNINGS)\b', log.read_text(), re.M):
            raise RuntimeError('Warnings or risky observations earn no credit')
        if green and (status['exit'] != 0 or counts['failures']):
            raise RuntimeError('Original/restored contract is not GREEN')
        if not green and (status['exit'] != 1 or counts['failures'] < 1):
            raise RuntimeError('The applied defect did not produce assertion RED')
        return {'counts': counts, 'status': status}

    native, exception = 'Stdnum\\RO\\Passport', 'Stdnum\\RO\\InvalidPassportException'
    controls = [
        ('public-value-type-error-is-an-assertion', native, b'public function value(): string\n    {',
         b'public function value(): string\n    {\n        return null;',
         'completes every Romanian public parse and presentation surface for independent eight and nine digit vectors'),
        ('alphabetic-number-admitted', native, b"preg_match('/\\A[0-9]+\\z/D', $value)",
         b"preg_match('/\\A[A-Z0-9]+\\z/D', $value)",
         'returns bounded nonthrowing Romanian reasons and redacted typed failures for independent malformed vectors'),
        ('leading-zeros-dropped', native, b'new SensitiveParameterValue($value)',
         b"new SensitiveParameterValue(ltrim($value, '0'))",
         'completes every Romanian public parse and presentation surface for independent eight and nine digit vectors'),
        ('eight-digit-family-rejected', native, b'in_array(strlen($value), [8, 9], true)',
         b'in_array(strlen($value), [9], true)',
         'completes every Romanian public parse and presentation surface for independent eight and nine digit vectors'),
        ('Faker-seed-shifted', native, b'Fake::rng($seed)',
         b'Fake::rng($seed === null ? null : $seed + 1)',
         'generates only nine Romanian structural digits from thirty two independent preimplementation anchors'),
        ('debug-discloses-number', native, b'public function __debugInfo(): array\n    {\n        return [];\n    }',
         b"public function __debugInfo(): array\n    {\n        return ['passport' => $this->value()];\n    }",
         'preserves both Romanian widths and redacts passport diagnostics'),
        ('exception-retains-input', exception, b"return '[redacted]';", b'return $value;',
         'retains only redacted Romanian failures with safe traces and no unsafe cause'),
    ]
    if args.fault:
        if set(args.fault) - {row[0] for row in controls}:
            raise RuntimeError('Unknown RO passport fault selection')
        controls = [row for row in controls if row[0] in args.fault]
    for name, target in targets.items():
        target.write_bytes(originals[name])
    records = []
    for label, name, before, after, selection in controls:
        original = originals[name]
        if original.count(before) != 1:
            raise RuntimeError('The exact RO source anchor changed: ' + label)
        baseline = run(label + '-original', selection, True)
        changed = original.replace(before, after)
        targets[name].write_bytes(changed)
        if changed == original or targets[name].read_bytes() != changed:
            raise RuntimeError('The source defect was not proven applied')
        try:
            red = run(label + '-fault', selection, False)
        finally:
            targets[name].write_bytes(original)
        if any(path.read_bytes() != originals[key] for key, path in targets.items()):
            raise RuntimeError('Private restoration is not byte-exact')
        if any(path.read_bytes() != originals[key] for key, path in files.items()):
            raise RuntimeError('Repository source changed during fault observation')
        restored = run(label + '-restored', selection, True)
        if baseline['counts'] != restored['counts']:
            raise RuntimeError('The restored contract population changed')
        records.append({'name': label, 'class': name, 'selected_test': selection,
                        'original_sha256': digest(original), 'applied_sha256': digest(changed),
                        'applied_byte_readback': True, 'every_worker_source_readback': True,
                        'baseline': baseline, 'red': red, 'restored': restored})
        print(label + ': applied assertion RED and exact-restored GREEN', flush=True)
    if test_identity != {path.name: digest(path.read_bytes()) for path in sorted(tests.iterdir()) if path.is_file()}:
        raise RuntimeError('RO test inputs changed during fault observations')
    result = {'passed': True, 'php': str(php), 'source_sha256': {name: digest(data) for name, data in originals.items()},
              'tests_sha256': test_identity, 'faults': records, 'main_source_unchanged': True}
    (out / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({'passed': True, 'faults': len(records)}))


if __name__ == '__main__':
    main()
