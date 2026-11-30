#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first spelling and boundary vectors for Dominican personal identity number / Costa Rican cédula de persona jurídica."""
import argparse
import json
from pathlib import Path

FIXTURES = Path(__file__).with_name('fixtures')
FORMAT = 'invalid_format'
LENGTH = 'invalid_length'


def cedula_cases():
    # JCE Resolution 18-2025, p. 9. Use the fictional sample's number, never
    # a holder record. Renewal keeps this same eleven-position personal field.
    yield '001-0000000-9', None
    yield '00100000009', None
    for digit in '0123456789':
        yield '0000000000' + digit, None
        yield '999-9999999-' + digit, None
    for width in (1, 9, 10, 12, 13, 128):
        yield '0' * width, LENGTH
    for index in range(11):
        yield '0' * index + 'X' + '0' * (10 - index), FORMAT
    for value in ('', ' 00100000009', '00100000009\n', '00100000009\0',
                  '００１０００００００９', '001 0000000 9', '001-00000009',
                  '0010000000-9', '00-10000000-9', '001-000000-09',
                  '001-0000000-9-', '001–0000000–9', '130-99999-1'):
        yield value, FORMAT


def cpj_cases():
    # Dirección General's notice lists all four as examples, not assignments.
    for value in ('3-002-662100', '3-101-981657', '3-101-A00001', '3-102-A00002'):
        yield value, None
        yield value.replace('-', ''), None
    for prefix in ('2-100-', '3-002-', '3-101-', '4-000-', '5-001-', '0-000-', '9-999-'):
        yield prefix + '000000', None
    # The registration rule says alphanumeric in the six serial positions. It
    # does not confine the letter to the first position as in the illustrations.
    for index in range(6):
        for letter in ('A', 'z'):
            serial = '0' * index + letter + '0' * (5 - index)
            yield '3101' + serial, None
            yield '3-101-' + serial, None
    yield '3101ZZZZZZ', None
    # Decree 34691-J art. 3 specifies at least ten decimal digits. The old
    # 15126-H-PLAN art. 3 diagram also shows ten positions and a two-digit DV.
    for value in ('30000000000', '310100000000', '3-101-00000000', '0' * 128):
        yield value, None
    for width in (1, 6, 9):
        yield '0' * width, LENGTH
    for serial in ('A0000', 'A000000', 'A' * 8):
        yield '3101' + serial, LENGTH
        yield '3-101-' + serial, LENGTH
    for index in range(4):
        yield '3' * index + 'A' + '0' * (9 - index), FORMAT
    for value in ('', '3101A00?01', '3-10A-000001', '3-101-A00001-', '3101–A00001',
                  '3-101-A0000!', '3101 A00001', '3/101/A00001', ' 3101A00001',
                  '3101A00001\n', '3101A00001\0', '3-101-Ａ00001', '３101000001',
                  '3101-A00001', '3-101A00001', '31-01-A00001', '3-101--A00001',
                  '3-101-', '101-000001', '1-0000-0001'):
        yield value, FORMAT


def write(stem, source_reference, cases, check):
    expected = [{'input': value, 'valid': reason is None, 'reason': reason, 'source_reference': source_reference}
                for value, reason in cases]
    if len(expected) != len({row['input'] for row in expected}):
        raise ValueError('Duplicate input: ' + stem)
    file = FIXTURES / (stem + '.json')
    old = json.loads(file.read_text()) if file.exists() else []
    if check:
        if [{k: v for k, v in row.items() if k != 'oracles'} for row in old] != expected:
            raise SystemExit('Independent fixture drift: ' + stem)
    else:
        observations = {row['input']: row['oracles'] for row in old if 'oracles' in row}
        for row in expected:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        file.write_text(json.dumps(expected, ensure_ascii=False, indent=4) + '\n')
    print(stem, len(expected))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    write('do-cedula', 'docs/reference/do.md#do-cedula-provenance', cedula_cases(), args.check)
    write('cr-cpj', 'docs/reference/cr.md#cr-cpj-provenance', cpj_cases(), args.check)
