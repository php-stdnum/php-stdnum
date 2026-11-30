#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent vectors for the South African APP guide, attachment B (South African ordinary passport numbers).

Page 19 defines the A/M tourist passport numbers. Page 21 gives nine digits
for the illustrated old book. The jurisdiction's OECD sheet names the regular
A0 series, used for lexical generation with seven independent decimal draws.
"""
import argparse
import json
from pathlib import Path
from string import ascii_uppercase, digits

UINT32 = 2**32 - 1


def faker(seed):
    state = seed & UINT32
    draws = []
    for _ in range(7):
        state = (state + 0x6D2B79F5) & UINT32
        word = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & UINT32)) & UINT32
        draws.append((word ^ (word >> 14)) & UINT32)
    return {'seed': seed, 'draws_u32': draws,
            'value': 'A0' + ''.join(str(word * 10 // 2**32) for word in draws)}


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'Synthetic South African tourist or historical number probe (South African ordinary passport numbers)'}
        if cases.setdefault(value, row) != row:
            raise ValueError('Contradictory source expectations')

    # All three source-defined forms, with every decimal tested at each position.
    for prefix in ('A', 'M', ''):
        base = prefix + '0' * (9 - len(prefix))
        for position in range(len(prefix), 9):
            for digit in digits:
                add(base[:position] + digit + base[position + 1:])
        for position in range(9):
            invalid = 'azΑ１١.\x00\n<'
            if position:
                invalid += 'AMP'
            for char in invalid:
                add(base[:position] + char + base[position + 1:], 'invalid_format')
    for letter in ascii_uppercase:
        if letter not in 'AM':
            add(letter + '01234567', 'invalid_format')
    for value in ['A00123456', 'M00123456', '000123456', 'A99999999', 'M99999999',
                  '999999999', 'A00000001']:
        add(value)
    # Separate non-ordinary D/E/R/T, emergency EP and the 13-digit national ID.
    for value in ['D00000001', 'E00000001', 'R00000001', 'T00000001', 'EP0000001']:
        add(value, 'invalid_format')
    add('0' * 13, 'invalid_length')
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add('A00123456' + char, 'invalid_format')
        add(char + 'A00123456', 'invalid_format')
    for value in ['', 'A-00123456', 'Ａ１２３４５６７８', 'Α12345678']:
        add(value, 'invalid_format')
    for value in ['A123456', 'A1234567', 'A123456780', '12345678901', 'ZAF']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 8, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    return {'schema_version': 1, 'family': 'Adddddddd|Mdddddddd|ddddddddd', 'faker_local_draws': 7,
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
            raise SystemExit('Independent South African passport expectations drift')
    else:
        target.write_text(rendered)
    positive = sum(row['valid'] for row in result['cases'])
    print(json.dumps({'country': 'ZA', 'cases': len(result['cases']), 'positive': positive,
                      'negative': len(result['cases']) - positive, 'faker_anchors': len(result['faker']),
                      'seed42': faker(42)['value'], 'exact': args.check}))
