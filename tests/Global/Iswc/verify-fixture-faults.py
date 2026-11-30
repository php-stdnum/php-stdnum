#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate malformed ISWC data in isolated physical copies of the builders.

No repository file is mutated. Source fixtures, source HTML and acquisition
receipts are read, copied, changed, read back and restored before clean checks.
"""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[3]


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def run(command, expected_error=None):
    result = subprocess.run(command, text=True, capture_output=True)
    output = result.stdout + result.stderr
    if expected_error is None:
        if result.returncode != 0 or not result.stdout.strip():
            raise RuntimeError('Failed/empty clean fixture builder: ' + output)
    elif result.returncode == 0 or expected_error not in output:
        raise RuntimeError('Fixture fault did not produce its behavioral rejection: ' + output)
    return {'exit_code': result.returncode, 'stdout': result.stdout, 'stderr': result.stderr}


def fault(path, changed, command, expected_error, name, restore_context=None):
    before = path.read_bytes()
    mode = path.stat().st_mode & 0o777
    if before == changed:
        raise RuntimeError('Fixture fault made no change')
    try:
        path.write_bytes(changed)
        if path.read_bytes() != changed:
            raise RuntimeError('Fixture fault readback differs')
        rejection = run(command, expected_error)
    finally:
        path.write_bytes(before)
        path.chmod(mode)
        if path.read_bytes() != before or path.stat().st_mode & 0o777 != mode:
            raise RuntimeError('Fixture exact bytes/mode restoration failed')
        if restore_context is not None:
            restore_context()
    green = run(command)
    return {'fault': name, 'path': str(path), 'before_sha256': digest(before),
            'applied_sha256': digest(changed), 'applied_readback_verified': True,
            'restored_sha256': digest(path.read_bytes()), 'restored_mode': oct(mode),
            'rejection': rejection, 'restored_green': green}


def json_fault(path, update):
    source = json.loads(path.read_text())
    update(source)
    return (json.dumps(source, ensure_ascii=False, indent=2) + '\n').encode()


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--sources', type=Path, required=True)
    parser.add_argument('--evidence-out', type=Path, required=True)
    args = parser.parse_args()
    args.evidence_out.parent.mkdir(parents=True, exist_ok=True)
    report = []
    with tempfile.TemporaryDirectory(prefix='iswc-fixture-discrimination-', dir=args.evidence_out.parent) as temporary:
        isolated = Path(temporary)
        for relative in [
            'tests/Global/Iswc/native.generated.json', 'tests/Global/Iswc/faker.generated.json',
            'tests/Global/Iswc/observed-works.json', 'tests/Global/Iswc/verify-independent.mjs',
            'tests/Global/Iswc/build-observed-works.py', 'tests/Oracle/build-global-iswc.py',
            'tests/Oracle/fixtures/global-iswc.json',
        ]:
            target = isolated / relative
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(ROOT / relative, target)
        sources = isolated / 'sources'
        sources.mkdir()
        for name in ['publisher-work-table.html', 'publisher-receipt.json']:
            shutil.copy2(args.sources / name, sources / name)
        oracle_command = [sys.executable, str(isolated / 'tests/Oracle/build-global-iswc.py'), '--check']
        js_command = ['node', str(isolated / 'tests/Global/Iswc/verify-independent.mjs')]
        observed_command = [sys.executable, str(isolated / 'tests/Global/Iswc/build-observed-works.py'),
                            '--sources', str(sources), '--check']
        native = isolated / 'tests/Global/Iswc/native.generated.json'
        faker = isolated / 'tests/Global/Iswc/faker.generated.json'
        run(oracle_command)
        run(js_command)
        run(observed_command)
        report.append(fault(native, json_fault(native, lambda data: data['official_examples'][0].update(value='T0345246802')),
                            oracle_command, 'Incorrect frozen ISWC positive domain/control', 'malformed official-source control'))
        report.append(fault(native, json_fault(native, lambda data: data['official_examples'][0].update(printed='ISWC T-034-524-680-1')),
                            oracle_command, 'Malformed ISO/RA structural illustration', 'unqualified official-source grouping'))
        report.append(fault(native, json_fault(native, lambda data: data.update(weights=list(range(9, 0, -1)))),
                            oracle_command, 'Incorrect ISWC source identity/equation', 'reversed source weight orientation'))
        report.append(fault(native, json_fault(native, lambda data: data.update(official_examples=[])),
                            oracle_command, 'Incomplete ISWC source population', 'missing official-source population'))
        report.append(fault(faker, json_fault(faker, lambda data: data['rows'][0].update(iswc=data['rows'][0]['iswc'][:-1] + str((int(data['rows'][0]['iswc'][-1]) + 1) % 10))),
                            js_command, 'AssertionError', 'malformed complete independent Faker output'))

        # Recompute each altered HTML receipt to prove the column/value reader
        # discriminates actual facts rather than merely reporting hash drift.
        raw_path = sources / 'publisher-work-table.html'
        receipt_path = sources / 'publisher-receipt.json'
        original_receipt = receipt_path.read_bytes()
        for target, replacement, expected_error, name in [
            (b'>International Standard  Work Code</th>', b'>International Standard Recording Code</th>', 'Missing exact work-code column identity', 'wrong identifier column identity'),
            (b'>T3071158566</td>', b'>T3071158567</td>', 'Missing or changed fixed first-party work-code observation', 'changed actual first-party work code'),
        ]:
            before = raw_path.read_bytes()
            if before.count(target) != 1:
                raise RuntimeError('Actual source fault target is not unique: ' + name)
            changed = before.replace(target, replacement)
            receipt = json.loads(original_receipt)
            receipt.update(bytes=len(changed), sha256=digest(changed))
            try:
                receipt_path.write_text(json.dumps(receipt) + '\n')
                item = fault(raw_path, changed, observed_command, expected_error, name,
                             lambda: receipt_path.write_bytes(original_receipt))
                report.append(item)
            finally:
                receipt_path.write_bytes(original_receipt)
            run(observed_command)
    args.evidence_out.write_text(json.dumps({'faults': report, 'count': len(report)}, indent=2) + '\n')
    print(json.dumps({'count': len(report), 'behavioral_rejections': len(report), 'exact_restoration': True}))
