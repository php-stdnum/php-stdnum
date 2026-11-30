#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Run an acquired Django Music Publisher release, never PHP production code.

Use an external virtualenv containing Django and --oracle-root pointing at the
unmodified extracted PyPI 26.9.1 sdist. No oracle implementation is distributed
here. --physical-fault verifies a real checksum change is detected, restores the
exact external source bytes/mode, then executes the complete clean population.
"""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
ORIGINAL_VALIDATORS_SHA256 = 'b8c714513be42cfe5bc3abbaee0c80068480d3078ec27edc091ee0f4571d6c18'


def digest(data):
    return hashlib.sha256(data).hexdigest()


def check_release(root):
    path = root / 'music_publisher' / 'validators.py'
    if not path.is_file() or digest(path.read_bytes()) != ORIGINAL_VALIDATORS_SHA256:
        raise SystemExit('Expected actual Django Music Publisher 26.9.1 validators.py')
    return path


def measure(root):
    import django
    from django.conf import settings
    from django.core.exceptions import ValidationError
    if not settings.configured:
        settings.configure(USE_I18N=False)
    sys.path.insert(0, str(root))
    from music_publisher import validators
    actual = Path(validators.__file__).resolve()
    assert actual == (root / 'music_publisher' / 'validators.py').resolve()

    native = json.loads((HERE / 'native.generated.json').read_text())
    faker = json.loads((HERE / 'faker.generated.json').read_text())
    observed = json.loads((HERE / 'observed-works.json').read_text())
    populations = {
        'official_illustrations': [row['value'] for row in native['official_examples']],
        'all_control_outcomes': [row['value'] for row in native['controls']],
        'weighted_positions': native['positional'],
        'positive_boundaries': native['boundaries'],
        'independent_faker_rows': [row['iswc'] for row in faker['rows']],
        'first_party_observations': [row['iswc'] for row in observed['observations']],
    }
    expected_counts = dict(zip(populations, [1, 10, 36, 16, 2010, 3]))
    counts = {key: len(values) for key, values in populations.items()}
    assert counts == expected_counts, counts

    def valid(value):
        try:
            validators.CWRFieldValidator('iswc')(value)
        except ValidationError:
            return False
        return True

    checks = failures = 0
    first_failures = []

    def expect(value, expected, category):
        nonlocal checks, failures
        checks += 1
        actual_result = valid(value)
        if actual_result != expected:
            failures += 1
            if len(first_failures) < 12:
                first_failures.append({'category': category, 'input': value,
                                       'expected': expected, 'actual': actual_result})

    for category, values in populations.items():
        for value in values:
            expect(value, True, category)
            for digit in '0123456789':
                if digit != value[-1]:
                    expect(value[:-1] + digit, False, category + '_wrong_control')

    # The external oracle is a control/compact-format witness. Its acceptance of
    # body zero is a documented policy difference from ISO's positive domain.
    expect(native['all_zero_arithmetic'], True, 'documented_zero_domain_difference')
    expect(native['usage_discrepancy']['value'], False, 'ra_usage_control_discrepancy')
    expect(native['usage_discrepancy']['corrected_constructed'], True, 'constructed_usage_control')
    for prefix in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        if prefix != 'T':
            expect(prefix + '0345246801', False, 'ordinary_prefix')
    result = {
        'oracle': 'Django Music Publisher', 'release': '26.9.1',
        'oracle_path': str(actual), 'oracle_sha256': digest(actual.read_bytes()),
        'python': sys.version, 'python_executable': sys.executable,
        'django_version': django.__version__, 'django_path': str(Path(django.__file__).resolve()),
        'population_counts': counts, 'checks': checks, 'failures': failures,
        'first_failures': first_failures,
        'documented_difference': 'Oracle permits arithmetic-correct zero body; native ISO-domain policy rejects it.',
        'ancestry': 'No claim of independent ancestry between technical author and external implementation.',
    }
    print(json.dumps(result, indent=2))
    return 1 if failures else 0


def child(root):
    process = subprocess.run([sys.executable, str(Path(__file__).resolve()),
                              '--oracle-root', str(root), '--child'], capture_output=True, text=True)
    if not process.stdout.strip():
        raise SystemExit('Empty oracle child output: ' + process.stderr)
    try:
        result = json.loads(process.stdout)
    except json.JSONDecodeError as error:
        raise SystemExit('Malformed oracle child output: ' + process.stdout + process.stderr) from error
    if result.get('checks') != 20798 or result.get('population_counts') != {
        'official_illustrations': 1, 'all_control_outcomes': 10, 'weighted_positions': 36,
        'positive_boundaries': 16, 'independent_faker_rows': 2010, 'first_party_observations': 3,
    }:
        raise SystemExit('Incomplete oracle child population')
    if process.returncode not in (0, 1) or bool(process.returncode) != bool(result.get('failures')):
        raise SystemExit('Failed oracle child or inconsistent result: ' + process.stderr)
    return result


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--oracle-root', type=Path, required=True)
    parser.add_argument('--evidence-out', type=Path)
    parser.add_argument('--physical-fault', action='store_true')
    parser.add_argument('--child', action='store_true', help=argparse.SUPPRESS)
    args = parser.parse_args()
    root = args.oracle_root.resolve()
    if args.child:
        raise SystemExit(measure(root))
    path = check_release(root)
    report = {}
    if args.physical_fault:
        before = path.read_bytes()
        mode = path.stat().st_mode & 0o777
        target = b'    total = weight\n'
        if before.count(target) != 1:
            raise SystemExit('Physical oracle fault target is not unique')
        after = before.replace(target, b'    total = weight + 1\n')
        try:
            path.write_bytes(after)
            if path.read_bytes() != after:
                raise SystemExit('Physical oracle fault readback failed')
            fault = child(root)
            if fault['failures'] < 2076:
                raise SystemExit('Wrong-prefix oracle fault did not produce behavioral assertions')
            report['physical_fault'] = {'kind': 'prefix contribution +1',
                                        'before_sha256': digest(before), 'applied_sha256': digest(after),
                                        'readback_verified': True, 'behavior': fault}
        finally:
            path.write_bytes(before)
            path.chmod(mode)
            if path.read_bytes() != before or path.stat().st_mode & 0o777 != mode:
                raise SystemExit('Exact oracle source restoration failed')
    check_release(root)
    report['clean'] = child(root)
    if report['clean']['failures']:
        raise SystemExit('Clean actual oracle disagrees with frozen expected controls')
    if args.evidence_out:
        args.evidence_out.write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps(report, indent=2))
