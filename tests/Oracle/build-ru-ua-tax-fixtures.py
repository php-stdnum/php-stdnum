#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent compact taxpayer/register fields from Russian taxpayer identification number (ИНН) / Ukrainian EDRPOU code / Ukrainian taxpayer account card registration number (РНОКПП).

Source-derived expectations never depend on PHP or an external validator.
The separate compare-pinned-national tool measures external oracle verdicts.
"""
import argparse
import json
from pathlib import Path

FIXTURES = Path(__file__).parent / 'fixtures'
FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
CHECKSUM = 'invalid_checksum'


def decimal_cases(width, specimen):
    yield specimen, None
    for value in ('', specimen + '\n', '+' + specimen, '０' * width,
                  specimen[:2] + ' ' + specimen[2:], specimen[:2] + '-' + specimen[2:]):
        yield value, FORMAT
    for pos in range(width):
        yield specimen[:pos] + 'X' + specimen[pos + 1:], FORMAT


def inn_cases():
    # Moscow joint order dated 30 June 2026, Annex 2. Compute each pass using
    # the literal positional specification, with no production/shared weights.
    def organisation(d):
        a, b, c, e, f, g, h, i, j = map(int, d)
        return (2*a + 4*b + 10*c + 3*e + 5*f + 9*g + 4*h + 6*i + 8*j) % 11 % 10

    def personal(d):
        a, b, c, e, f, g, h, i, j, k = map(int, d)
        first = (7*a + 2*b + 4*c + 10*e + 3*f + 5*g + 9*h + 4*i + 6*j + 8*k) % 11 % 10
        second = (3*a + 7*b + 2*c + 4*e + 10*f + 3*g + 5*h + 9*i + 4*j + 6*k + 8*first) % 11 % 10
        return str(first) + str(second)

    for size in (9, 10):
        for body in ['0' * size, '0123456789'[:size], '9909' + '0' * (size-4),
                     *('0' * pos + digit + '0' * (size-pos-1)
                       for pos in range(size) for digit in ('1', '7', '9'))]:
            suffix = str(organisation(body)) if size == 9 else personal(body)
            yield body + suffix, None
            for pos in range(len(suffix)):
                for delta in (1, 5):
                    changed = str((int(suffix[pos]) + delta) % 10)
                    yield body + suffix[:pos] + changed + suffix[pos + 1:], CHECKSUM
    yield from decimal_cases(10, '0000000000')
    yield from decimal_cases(12, '000000000000')
    for length in (1, 9, 11, 13, 19, 128):
        yield '0' * length, LENGTH
    yield '0000000000/000000000', FORMAT


def ukraine_cases(width, specimen):
    yield from decimal_cases(width, specimen)
    for length in (1, width-1, width+1, 12, 128):
        yield '0' * length, LENGTH
    for digit in '0123456789':
        yield '0' * (width-1) + digit, None
    yield '9' * width, None


def write(stem, source_reference, cases, check):
    unique = {}
    for value, reason in cases:
        if value in unique and unique[value] != reason:
            raise ValueError(f'Conflicting independent expectation for {stem}')
        unique[value] = reason
    expected = [{'input': v, 'valid': r is None, 'reason': r, 'source_reference': source_reference}
                for v, r in unique.items()]
    path = FIXTURES / (stem + '.json')
    previous = json.loads(path.read_text()) if path.exists() else []
    if check:
        if [{k: v for k, v in row.items() if k != 'oracles'} for row in previous] != expected:
            raise SystemExit('Independent fixture drift: ' + stem)
    else:
        observations = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        for row in expected:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        path.write_text(json.dumps(expected, ensure_ascii=False, indent=4) + '\n')
    print(stem, len(expected))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    write('ru-inn', 'docs/reference/ru.md#ru-inn-provenance', inn_cases(), args.check)
    # NBU reporting example and STS specimen application respectively.
    write('ua-edrpou', 'docs/reference/ua.md#ua-edrpou-provenance', ukraine_cases(8, '12345678'), args.check)
    write('ua-rntrc', 'docs/reference/ua.md#ua-rntrc-provenance', ukraine_cases(10, '1234567890'), args.check)
