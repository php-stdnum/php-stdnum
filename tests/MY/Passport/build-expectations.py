#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Malaysian nine-character international passport lexical vectors (Malaysian international passport numbers in the nine-character family).

MyOnline Pasport classifies the previous PMA number by initial A, H or K.
Accountant General GPANM 2/2022 row 04 specifies nine alphanumerics and
illustrates A12345678. Purview independently describes eight decimal places.
Synthetic probes have no holder records or PHP implementation dependency.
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
               'origin': 'Synthetic MY ordinary passport probe (Malaysian international passport numbers in the nine-character family)'}
        if cases.setdefault(value, row) != row:
            raise ValueError('Contradictory source expectations')

    base = 'A00000000'
    alphabets = ['AHK'] + [digits] * 8
    for position, alphabet in enumerate(alphabets):
        for char in alphabet:
            add(base[:position] + char + base[position + 1:])
        outside = ''.join(ch for ch in ascii_uppercase + digits if ch not in alphabet)
        for char in outside + 'azΡ１١.\x00\n<':
            add(base[:position] + char + base[position + 1:], 'invalid_format')
    for value in ['A00123456', 'H00000000', 'K99999999', 'A12345678']:
        add(value)
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add('A00123456' + char, 'invalid_format')
        add(char + 'A00123456', 'invalid_format')
    for value in ['', 'A-001234', 'Ｐ１２３４５６７８', 'Ρ12345678']:
        add(value, 'invalid_format')
    for value in ['A1234567', '123456789012', 'A123456789']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 8, 10, 127, 128]:
        add('P' * length, 'invalid_length')
    for value in ['P' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    return {'schema_version': 1, 'family': '[AHK]dddddddd', 'faker_local_draws': 8,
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
            raise SystemExit('Independent Malaysian passport expectations drift')
    else:
        target.write_text(rendered)
    positive = sum(row['valid'] for row in result['cases'])
    print(json.dumps({'country': 'MY', 'cases': len(result['cases']), 'positive': positive,
                      'negative': len(result['cases']) - positive, 'faker_anchors': len(result['faker']),
                      'seed42': faker(42)['value'], 'exact': args.check}))
