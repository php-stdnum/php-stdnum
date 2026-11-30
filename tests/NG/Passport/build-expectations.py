#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Nigeria ordinary passport receiving syntax, independently constructed (Nigeria ordinary passport number).

The NIS domestic form specifies nine characters with an initial ASCII letter.
VerifyNG and Bytid independently specify a letter followed by eight decimals.
The fixed-A Faker follows their illustrated family, including leading zeros.
"""
import argparse
import json
from pathlib import Path
from string import ascii_uppercase, digits

UINT32 = 2**32 - 1


def faker(seed):
    state = seed & UINT32
    draws = []
    for _ in range(8):
        state = (state + 0x6D2B79F5) & UINT32
        word = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & UINT32)) & UINT32
        draws.append((word ^ (word >> 14)) & UINT32)
    return {'seed': seed, 'draws_u32': draws,
            'value': 'A' + ''.join(str(word * 10 // 2**32) for word in draws)}


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'Synthetic NG domestic receiving-family probe (Nigeria ordinary passport number)'}
        if cases.setdefault(value, row) != row:
            raise ValueError('Contradictory source expectations')

    for letter in ascii_uppercase:
        add(letter + '00000000')
    for position in range(1, 9):
        for digit in digits:
            value = list('A00000000')
            value[position] = digit
            add(''.join(value))
    for value in ['A00123456', 'Z99999999', 'A12345678', 'B00000001']:
        add(value)
    for position in range(9):
        misplaced = '09' if position == 0 else 'AZ'
        for char in misplaced + 'azΑ１١.\x00\n<':
            value = list('A00000000')
            value[position] = char
            add(''.join(value), 'invalid_format')
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add('A00123456' + char, 'invalid_format')
        add(char + 'A00123456', 'invalid_format')
    for value in ['', 'A-00123456', 'Ａ１２３４５６７８', 'Α12345678']:
        add(value, 'invalid_format')
    for value in ['A123456', 'A1234567', 'A123456780', '12345678901', 'NGA']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 8, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    return {'schema_version': 1, 'family': 'Ldddddddd', 'faker_local_draws': 8,
            'cases': list(cases.values()), 'faker': [faker(seed) for seed in seeds]}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Nigerian passport expectations drift')
    else:
        target.write_text(rendered)
    positive = sum(row['valid'] for row in result['cases'])
    print(json.dumps({'country': 'NG', 'cases': len(result['cases']), 'positive': positive,
                      'negative': len(result['cases']) - positive, 'faker_anchors': len(result['faker']),
                      'seed42': faker(42)['value'], 'exact': args.check}))
