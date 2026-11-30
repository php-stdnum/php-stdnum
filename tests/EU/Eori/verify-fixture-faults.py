#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove independent EORI fixture readers reject applied data defects.

Only temporary fixture copies are changed. Each mutation is read back before
execution, requires a specific assertion failure, and the complete original
bytes are restored before the GREEN rerun. No production or prose is inspected.
"""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parent
FILES = ['source-vectors.json', 'native.generated.json', 'faker.generated.json',
         'build-expectations.py', 'verify-independent.mjs']


def run(args, cwd):
    return subprocess.run(args, cwd=cwd, text=True, capture_output=True)


def main():
    receipts = []
    with tempfile.TemporaryDirectory(prefix='eori-fixture-controls-') as tmp:
        work = Path(tmp)
        for name in FILES:
            shutil.copyfile(ROOT / name, work / name)
        originals = {name: (work / name).read_bytes() for name in FILES}
        for command in [['python3', 'build-expectations.py', '--check'], ['node', 'verify-independent.mjs']]:
            green = run(command, work)
            if green.returncode != 0:
                raise RuntimeError('Original reader must be GREEN: ' + green.stdout + green.stderr)
        faults = [
            ('wrong-native-reason', 'native.generated.json', lambda d: d['rows'][0].update(reason='invalid_format'), 'native envelope differs'),
            ('wrong-native-canonical', 'native.generated.json', lambda d: d['rows'][1].update(compact='AT1'), 'native canonical differs'),
            ('wrong-seeded-body', 'faker.generated.json', lambda d: d['rows'][42].update(body='000000000000'), 'independent seed differs'),
            ('truncated-seed-population', 'faker.generated.json', lambda d: d['rows'].pop(), 'seed row population'),
            ('truncated-native-population', 'native.generated.json', lambda d: d['rows'].pop(), 'native row population'),
            ('space-containing-source-specimen', 'source-vectors.json', lambda d: d['official'][0].update(value='PL1234567890AB DE'), 'source vector envelope differs'),
        ]
        for name, filename, mutate, expected in faults:
            target = work / filename
            data = json.loads(target.read_text())
            mutate(data)
            target.write_text(json.dumps(data, indent=2) + '\n')
            applied = target.read_bytes()
            if applied == originals[filename]:
                raise RuntimeError('Mutation was not applied: ' + name)
            red = run(['node', 'verify-independent.mjs'], work)
            if red.returncode != 1 or expected not in red.stderr:
                raise RuntimeError('Reader did not discriminate: ' + name + red.stdout + red.stderr)
            target.write_bytes(originals[filename])
            if target.read_bytes() != originals[filename]:
                raise RuntimeError('Restoration failed: ' + name)
            green = run(['node', 'verify-independent.mjs'], work)
            if green.returncode != 0:
                raise RuntimeError('Restored reader did not return GREEN: ' + name)
            receipts.append({'fault': name, 'applied_readback': True, 'red_exit': red.returncode,
                             'specific_failure': expected, 'exact_restoration': True, 'green_exit': green.returncode})
        if any((work / name).read_bytes() != value for name, value in originals.items()):
            raise RuntimeError('The campaign left a modified instrument.')
    print(json.dumps({'passed': True, 'faults': receipts}, indent=2))


if __name__ == '__main__':
    main()
