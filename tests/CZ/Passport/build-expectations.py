#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first historical Czech passport lexical vectors.

The Czech Interior Ministry explicitly describes seven/eight decimal digits
for regional green passports and eight nonzero-first digits for central purple
passports. EC OCS2014 section2.6 independently documents those widths. No exact
model-date or exhaustive modern allocation is inferred.
All values are synthetic. No validator, PHP Faker or competitor is imported.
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
               'origin': 'synthetic historical MV central/regional passport composition; allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Czech passport expectations')
        cases.setdefault(value, row)

    for width, base in [(7, '0000000'), (8, '10000000')]:
        for position in range(width):
            for digit in '0123456789':
                value = base[:position] + digit + base[position + 1:]
                add(value, 'invalid_format' if width == 8 and position == 0 and digit == '0' else None)
        for position in range(width):
            for character in ['A', 'Z', 'a', 'z', '\u0661', '\uff11', '\u0391']:
                add(base[:position] + character + base[position + 1:], 'invalid_format')
        for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + base, 'invalid_format')
            add(base + character, 'invalid_format')
    for value in ['0000000', '0000001', '0012345', '1234567', '9999999',
                  '10000000', '12345678', '40000000', '99999999']:
        add(value)
    for value in ['', '00000000', '00000001', '01234567', '09999999',
                  'A000000', 'AA000000', 'C9900001', 'U9900001',
                  '１２３４５６７', '١٢٣٤٥٦٧', '1234 567', '1234-567']:
        add(value, 'invalid_format')
    for length in [1, 2, 5, 6, 9, 10, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        faker.append({'seed': seed, 'draws_u32': draws,
                      'value': ''.join(str(word * 10 // 2**32) for word in draws)})
    return {'schema_version': 1, 'family': 'historical seven decimals or eight nonzero-first decimals',
            'faker_local_draws': 7, 'faker_subset': 'historical regional seven ASCII decimal digits', 'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Czech passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'CZ', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
