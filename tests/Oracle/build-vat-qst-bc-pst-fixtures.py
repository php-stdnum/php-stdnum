#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""SARS VAT and Québec and British Columbia sales-tax account boundaries."""

import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
COMPONENT = 'invalid_component'
CHECKSUM = 'invalid_checksum'


def vat():
    # SARS IBIR-006 §7.16: sum digit values in columns 1,3,5,7,9 after
    # doubling, then take the units of (90 - total). Vary every terminal.
    for body in ('400000000', '400000001', '498765432', '499999999'):
        total = sum(int(c) for i, digit in enumerate(body)
                    for c in str(int(digit) * (2 if i % 2 == 0 else 1)))
        for terminal in range(10):
            yield body + str(terminal), None if terminal == (90 - total) % 10 else CHECKSUM
    # Fictional credit note, SARS VAT 404. The other displayed number is a
    # shape illustration which fails the issuer's independently stated control.
    yield '4291163592', None
    yield '4321123450', CHECKSUM
    for prefix in '012356789':
        yield prefix + '000000002', COMPONENT
    for width in (1, 8, 9, 11, 12, 13, 128):
        yield '4' * width, LENGTH
    for value in ('', ' 4291163592', '4291163592 ', '4291163592\n', 'ZA4291163592',
                  '４291163592', '4 291163592', '429-116-3592', '429116359\x00'):
        yield value, FORMAT
    for i in range(10):
        yield '4' * i + 'X' + '4' * (9 - i), FORMAT


def qst():
    # Revenu Québec's specimen and mandatory display grouping. A single
    # space also represents the line break when transcribed onto one line.
    yield '1234567890TQ0001', None
    for sep in (' ', '\n', '\r\n'):
        yield '12 3456 7890' + sep + 'TQ0001', None
    for digit in '0123456789':
        yield '000000000' + digit + 'TQ0007', None
        yield '1122334455TQ000' + digit, None
        yield 'NR' + '0' * 7 + digit, None
        yield 'NR 0000 000' + digit, None
        yield digit * 9, None
    for value in ('NR99999999', 'NR 9876 5432', '9999999999TQ9999', '123456789'):
        yield value, None
    for value in ('00000000', '0000000000', '0' * 128, '1234567890TQ001', '1234567890TQ00001',
                  '123456789TQ0001', '01234567890TQ0001', 'NR0000000', 'NR000000000'):
        yield value, LENGTH
    for value in ('', '123456789RT0001',
                  '1234567890NR0001', '1234567890AB0001', '1234567890tq0001',
                  '1234567890Tq0001', '12 3456 7890TQ0001',
                  '1234567890\nTQ0001', '12 3456 7890\rTQ0001', '12 3456 7890\tTQ0001',
                  '12 3456 7890  TQ0001', '12 3456 7890\nTQ 0001', ' 1234567890TQ0001',
                  '1234567890TQ0001\n', 'nr00000007',
                  'N R00000007', 'NR 00000007', 'NR0000 0007', 'NR 0000 0007 ',
                  'NR-0000-0007', 'NR 0000 00０7', '12345678９', '12345678\x00'):
        yield value, FORMAT


def bc_pst():
    # BC Ministry of Finance, Register to collect PST, "After you register".
    for serial in ('12345678', '00000000', '00000107', '99999999'):
        yield 'PST' + serial, None
        yield 'PST-' + serial[:4] + '-' + serial[4:], None
    for digit in '0123456789':
        yield 'PST2468135' + digit, None
    for value in ('PST1234567', 'PST123456789'):
        yield value, LENGTH
    for value in ('', '12345678', '1234-5678', 'PST',
                  'PST-123-45678', 'PST-12345-678', 'PST-12345678', 'PST1234-5678',
                  'PST 1234 5678', 'pst-1234-5678', 'Pst12345678', 'R123456',
                  'PST1234_5678', '123456789RT0001', ' PST12345678', 'PST12345678\n',
                  'PST-0000-000０', 'PST0000\x00000', '9' * 128):
        yield value, FORMAT


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for stem, source_reference, cases in [('za-vat', 'docs/reference/za.md#za-vat-provenance', vat), ('ca-qst', 'docs/reference/ca.md#ca-qst-provenance', qst),
                              ('ca-bc-pst', 'docs/reference/ca.md#ca-bc-pst-provenance', bc_pst)]:
        path = Path(__file__).with_name('fixtures') / (stem + '.json')
        existing = json.loads(path.read_text()) if path.is_file() else []
        observations = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
        rows = []
        for value, reason in cases():
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in observations:
                row['oracles'] = observations[value]
            rows.append(row)
        if len(rows) != len({row['input'] for row in rows}):
            raise ValueError('Duplicate fixture input in ' + stem)
        encoded = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != encoded:
                raise SystemExit('Fixture drift for ' + stem)
        else:
            path.write_text(encoded)
        print(stem, len(rows))


if __name__ == '__main__':
    main()
