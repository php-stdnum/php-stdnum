#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Moldovan citizen-passport lexical vectors, authored before PHP.

HG133/2023 annex9.1 names the citizen passport and specifies two letters
plus seven digits. PRADO MDA-AO-05001 independently gives AANNNNNNN.
The issuer ASP publishes fictional BP0000000 for October2026, separately
from the PP type code and IDNP. These sources qualify a lexical envelope,
not exhaustive series allocation. Fixed BP plus seven decimal Faker draws
is an independently justified lexical subset. No PHP code is imported.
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
               'origin': 'synthetic source-backed LL7 citizen-passport envelope; allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Moldovan passport expectations')
        cases.setdefault(value, row)

    for position in range(2):
        for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            value = list('AA0000000')
            value[position] = letter
            add(''.join(value))
    for position in range(2, 9):
        for digit in '0123456789':
            value = list('AA0000000')
            value[position] = digit
            add(''.join(value))
    for value in ['BP0000000', 'AP0000000', 'AB0000000', 'PA0000000', 'PP0000000', 'ZZ9999999', 'AB0012345', 'IO0000000', 'AA0000001']:
        add(value)
    for position in range(9):
        invalid = ['0', '9'] if position < 2 else ['A', 'Z']
        for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
            value = list('AA0000000')
            value[position] = character
            add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'AA0012345', 'invalid_format')
        add('AA0012345' + character, 'invalid_format')
    for value in ['', 'AA 1234567', 'AA-1234567', 'ＡＡ１２３４５６７', 'ΑΑ1234567', 'AA123456<']:
        add(value, 'invalid_format')
    add('BP123456', 'invalid_length')
    add('0000000000000', 'invalid_length')
    add('AB123456789', 'invalid_length')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'BP' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    cases['BP0000000']['origin'] = 'ASP official fictional October2026 citizen passport; PP type and IDNP separate'
    cases['AP0000000']['origin'] = 'ASP official fictional March2023 and January2026 citizen passports; PA/PP type and IDNP separate'
    return {'schema_version': 1, 'family': 'LLddddddd', 'faker_local_draws': 7,
            'faker_subset': 'fixed BP + seven ASCII decimals; illustrated October2026 citizen-passport subset', 'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Moldovan passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'MD', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
