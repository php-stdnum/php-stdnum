#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first historical Luxembourg ordinary-passport lexical vectors.

PRADO LUX-AO-02002 explicitly describes ANNNNN; LUX-AO-02003 describes
NNNNNNN. These are bounded historical models, not current allocation rules.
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
               'origin': 'synthetic historical PRADO composition; allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Luxembourg passport expectations')
        cases.setdefault(value, row)

    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add(letter + '00000')
        add(letter + '99999')
    for position in range(5):
        for digit in '0123456789':
            add('A' + '0' * position + digit + '0' * (4 - position))
    for position in range(7):
        for digit in '0123456789':
            add('0' * position + digit + '0' * (6 - position))
    for value in ['A12345', 'Z98765', '1234567', '9876543', '9999999', '0012345']:
        add(value)
    for value in ['', 'a00000', 'é00000', 'Α00000', 'Ａ00000', '000000',
                  'AAAAAA', 'A000000', 'AA00000', 'ABCDEFG', '0A00000',
                  'A0000A', '１２３４５６７', '١٢٣٤٥٦٧', 'JAH3X9Y7']:
        add(value, 'invalid_length' if value == 'JAH3X9Y7' else 'invalid_format')
    for position in range(7):
        for letter in 'AZaz':
            add('0' * position + letter + '0' * (6 - position), 'invalid_format')
    for position in range(1, 6):
        for character in ['A', 'Z', 'a', '\u0661', '\uff11']:
            add('A' + '0' * (position - 1) + character + '0' * (5 - position), 'invalid_format')
    for body in ['A00000', '0012345']:
        for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + body, 'invalid_format')
            add(body + character, 'invalid_format')
    for length in [1, 2, 4, 5, 8, 9, 127, 128]:
        add('0' * length, 'invalid_length')
    add('A0000', 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        faker.append({'seed': seed, 'draws_u32': draws,
                      'value': ''.join(str(word * 10 // 2**32) for word in draws)})
    return {'schema_version': 1, 'family': 'historical Lddddd or ddddddd',
            'faker_local_draws': 7, 'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Luxembourg passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'LU', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
