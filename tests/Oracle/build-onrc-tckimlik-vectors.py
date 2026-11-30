#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Construct ONRC and T.C. Kimlik vectors from the authority rules in Romanian trade register number / Turkish citizen identity number."""
import argparse
import json
from pathlib import Path

FIXTURES = Path(__file__).resolve().parent / 'fixtures'
FORMAT, LENGTH, COMPONENT, CHECK = ('invalid_format', 'invalid_length', 'invalid_component', 'invalid_checksum')


def onrc():
    # ONRC's revised 1 October 2024 notice gives the integer ASCII weights explicitly.
    weights = {'C': 67, 'F': 70, 'J': 74}
    for section, weight in weights.items():
        for fields in ['202400000100', '202400000101', '202599999900', '200000000940']:
            good = (weight + sum(map(int, fields))) % 10
            for last in range(10):
                yield section + fields + str(last), None if last == good else CHECK
    for text in ['C1/9/2008', 'J01/00019/2017', 'F9/007/24', 'J40/1/91', 'J 40/1/91',
                 'c1/9/2008', 'f2024000001009', 'J9/' + '7' * 120 + '/1991']:
        yield text, None
    for text in ['', 'J2024', 'J40/123', 'J/2/1991', 'J40//1991', 'J40/2/', 'ROONRC.J40/2/1991',
                 'RO1234', 'X40/2/1991', 'J400/2/1991', 'J40/2/991', 'J40/2/91/', 'J40/1/1991\n',
                 'J  40/1/91', 'J 2024000001000', 'J40-1-1991', 'J40/4.5/1991', 'J40/２/91',
                 ' J40/1/91', 'J202400001000', 'F20240000010099', 'C2024X00001009', 'J2024000001009\x00']:
        yield text, FORMAT
    for text in ['J0/1/1991', 'F00/009/24', 'J40/0/1991', 'C40/000/1999',
                 'C2024000000005', 'J2025000023068', 'F2019000019000', 'J2/1/2025']:
        yield text, COMPONENT


def tckimlik():
    # The TÜİK slide 5 fictional card has a 52 digit sum before the final 2.
    # Other bodies are synthetic. Test parity separately from the decimal sum.
    for body in ['8234567890', '9000000009', '1000000001', '2222222222', '1111111111',
                 '9999999999', '1111111112', '1000000000', '9900000000']:
        last = sum(map(int, body)) % 10
        for digit in range(10):
            yield body + str(digit), None if digit == last and digit % 2 == 0 else CHECK
    for text in ['00000000000', '01234567890']:
        yield text, COMPONENT
    for text in ['1', '9000000009', '999999999999', '9' * 128]:
        yield text, LENGTH
    for text in ['', ' 82345678902', '82345678902 ', '82345678902\n', '8234567890A',
                 '82345678.02', '82345678-02', '+2345678902', '０' * 11, '١' * 11, '1\x00000000002']:
        yield text, FORMAT


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for stem, source_reference, cases in [('ro-onrc', 'docs/reference/ro.md#ro-onrc-provenance', onrc()), ('tr-tckimlik', 'docs/reference/tr.md#tr-tckimlik-provenance', tckimlik())]:
        path = FIXTURES / (stem + '.json')
        previous = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        rows = []
        for value, reason in cases:
            row = {'input': value, 'valid': reason is None, 'reason': reason, 'source_reference': source_reference}
            if value in observations:
                row['oracles'] = observations[value]
            rows.append(row)
        if len({row['input'] for row in rows}) != len(rows):
            raise ValueError('Duplicate source-derived fixture')
        if args.check:
            if rows != previous:
                raise SystemExit('Independent fixture drift: ' + stem)
        else:
            path.write_text(json.dumps(rows, indent=4) + '\n')
        print(stem, len(rows))


if __name__ == '__main__':
    main()
