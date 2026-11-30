#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Vietnamese January 2023 non-chip ordinary P-series lexical vectors (Vietnamese ordinary passport numbers).

The NIDC includes an official non-chip P-series specimen. An independent
comparison of the books describes P followed by eight decimal digits. The
synthetic domain is lexical. No PHP code or holder data supplies vectors.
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
            'value': 'P' + ''.join(str(word * 10 // 2**32) for word in draws)}


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'Synthetic VN non-chip P-series probe (Vietnamese ordinary passport numbers)'}
        if cases.setdefault(value, row) != row:
            raise ValueError('Contradictory source expectations')

    base = 'P00000000'
    for position in range(1, 9):
        for digit in digits:
            add(base[:position] + digit + base[position + 1:])
    for value in ['P00123456', 'P99999999', 'P12345678', 'P01010101']:
        add(value)
    for position in range(9):
        misplaced = digits + ascii_uppercase.replace('P', '') if position == 0 else ascii_uppercase
        for char in misplaced + 'azΡ１١.\x00\n<':
            add(base[:position] + char + base[position + 1:], 'invalid_format')
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add('P00123456' + char, 'invalid_format')
        add(char + 'P00123456', 'invalid_format')
    for value in ['', 'P-00123456', 'Ｐ１２３４５６７８', 'Ρ12345678']:
        add(value, 'invalid_format')
    for value in ['P1234567', 'P123456789', '123456789012', 'VNM']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 8, 10, 127, 128]:
        add('P' * length, 'invalid_length')
    for value in ['P' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    return {'schema_version': 1, 'family': 'Pdddddddd', 'faker_local_draws': 8,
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
            raise SystemExit('Independent Vietnamese passport expectations drift')
    else:
        target.write_text(rendered)
    positive = sum(row['valid'] for row in result['cases'])
    print(json.dumps({'country': 'VN', 'cases': len(result['cases']), 'positive': positive,
                      'negative': len(result['cases']) - positive, 'faker_anchors': len(result['faker']),
                      'seed42': faker(42)['value'], 'exact': args.check}))
