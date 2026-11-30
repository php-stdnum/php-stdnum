#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Freeze RENAPER DNI and SII RUT vectors separately from oracle measurements."""
import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
COMPONENT = 'invalid_component'
CHECKSUM = 'invalid_checksum'


def dni_cases():
    # RENAPER annexes separate the historical M/F prefix from the serial.
    for width in range(1, 9):
        for digits in ('0' * width, '8' * width):
            grouped = f'{int(digits):,}'.replace(',', '.') if digits[0] != '0' else digits
            for prefix in ['', 'F', 'M']:
                reason = COMPONENT if prefix and int(digits) >= 10_000_000 else None
                yield prefix + digits, reason
                yield prefix + grouped, reason
    for value in ['M1.000.007', 'F00000008', '99999999', '99.999.999',
                  '000.008', '59.999.999', '70.000.000', '90.000.000']:
        yield value, None
    for value in ['60000000', '69999999', '61.000.003', 'M10.000.000']:
        yield value, COMPONENT
    for value in ['', 'F', 'M', 'A1234567', 'F.007', '1..001', '12.34', '22 000 007',
                  '9.99.999', '1.000.00', '.007', '１２３４５６７８', '7\n', 'M-7', 'DNI 77',
                  '20-12345678-5', 'X000001', ' m7', '7\0']:
        yield value, FORMAT
    for value in ['9' * 9, 'F' + '9' * 11, '9' * 128]:
        yield value, LENGTH


def rut_cases():
    # PAES 2026, form 191 Q3, gives the eight left-to-right coefficients.
    for width in range(1, 9):
        for index in range(width):
            for digit in '179':
                body = '0' * index + digit + '0' * (width-index-1)
                padded = body.zfill(8)
                residue = sum(int(n) * w for n, w in zip(padded, [3, 2, 7, 6, 5, 4, 3, 2])) % 11
                control = '0K987654321'[residue]
                yield body + control, None
                yield body + '-' + control.lower(), None
                yield body + '-' + str((residue + 1) % 10), (
                    None if str((residue + 1) % 10) == control else CHECKSUM)
    for value in ['637.985-0', '00637985-0', '55.555.555-5', '66.666.666-6']:
        yield value, None
    # SII's six-digit padding illustration prints 4; the stated MOD 11 gives 0.
    for value in ['637.985-4', '00637985-4']:
        yield value, CHECKSUM
    for value in ['0-0', '000000000']:
        yield value, COMPONENT
    for value in ['', 'K', '-K', '12-X', '1.23-4', '1..234-5', '1.2.345-5', '7--7',
                  '5-55-5', '55.555.5555', '55.555.55-5', '55 555 555-5', '1-Ｋ',
                  'K2', '1-2\n', ' 8-0', '\x009', '１２３４５６７８9', '1-k-']:
        yield value, FORMAT
    for value in ['1', '7' * 10, '0' * 128]:
        yield value, LENGTH


def write(stem, source_reference, cases, check):
    fixed = {}
    for value, reason in cases:
        if value in fixed and fixed[value] != reason:
            raise ValueError(f'Conflicting {stem} expectation')
        fixed[value] = reason
    expected = [dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
                for value, reason in fixed.items()]
    path = Path(__file__).parent / 'fixtures' / (stem + '.json')
    previous = json.loads(path.read_bytes()) if path.exists() else []
    if check:
        if [{k: v for k, v in row.items() if k != 'oracles'} for row in previous] != expected:
            raise SystemExit('Source vector drift: ' + stem)
    else:
        observations = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        for row in expected:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        path.write_text(json.dumps(expected, ensure_ascii=False, indent=4) + '\n')
    print(stem, len(expected))


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('--check', action='store_true')
    args = cli.parse_args()
    write('ar-dni', 'docs/reference/ar.md#ar-dni-provenance', dni_cases(), args.check)
    write('cl-rut', 'docs/reference/cl.md#cl-rut-provenance', rut_cases(), args.check)
