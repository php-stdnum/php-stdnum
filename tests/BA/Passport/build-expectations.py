#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent vectors for the historical Bosnian ordinary W-number subset.

PRADO BIH-AO-03001 explicitly identifies the ordinary 2014 W-series passport,
first issued 1 October2014, and its serial-number composition ANNNNNNN.
This qualifies bounded W plus seven decimal characters. Other series and
current complete allocation remain unqualified. Synthetic constructions
assert no issuance; no PHP validator or Faker is imported.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1


def words(seed):
    state = seed & UINT32
    for _ in range(7):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'synthetic historical ordinary W-number construction; allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory historical Bosnian expectations')
        cases.setdefault(value, row)

    for position in range(1, 8):
        for digit in '0123456789':
            value = list('W0000000')
            value[position] = digit
            add(''.join(value))
    for value in ['W9999999', 'W0012345', 'W0000001', 'W1234567']:
        add(value)
    for letter in 'ABCDEFGHIJKLMNOPQRSTUVXYZ':
        add(letter + '0000000', 'invalid_format')
    for position in range(8):
        for character in ['a', 'z', '\u0392', '\u0421', '\u0661', '\uff11', ' ', '\t', '\n', '\r', '\x00', '-', '.', '/', '<']:
            value = list('W0000000')
            value[position] = character
            add(''.join(value), 'invalid_format')
        if position > 0:
            for letter in ['A', 'Z']:
                value = list('W0000000')
                value[position] = letter
                add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'W0012345', 'invalid_format')
        add('W0012345' + character, 'invalid_format')
    for value in ['', 'Ｂ１２３４５６７', 'W12-3456', 'C3000000', 'C1000000', 'C2000000', '00000000', 'AA123456', 'W123456<']:
        add(value, 'invalid_format')
    # These are outside this deliberately historical scope, not asserted invalid passports.
    for value in ['XB0000000', 'AA1234567', 'W123456', 'W12345678']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 9, 10, 127, 128]:
        add('W' * length, 'invalid_length')
    for value in ['W' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        faker.append({'seed': seed, 'draws_u32': draws,
                      'value': 'W' + ''.join(str(word * 10 // 2**32) for word in draws)})
    return {'schema_version': 1, 'family': 'historical ordinary Wddddddd',
            'faker_local_draws': 7, 'faker_subset': 'historical W + seven ASCII decimals',
            'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent historical Bosnian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'BA', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
