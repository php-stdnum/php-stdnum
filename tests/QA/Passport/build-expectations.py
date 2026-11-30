#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Qatari ordinary passport in the eight-position family (Qatar ordinary passport number, eight-digit family).

Danske Bank specifies eight digits in its Qatar Passport Number row. An
April 2019 interview independently describes the width. PRADO's 2008
ordinary passport has a double-zero beginning, used only by the Faker.
"""
import argparse
import json
from pathlib import Path
from string import ascii_uppercase, digits

UINT32 = 2**32 - 1


def faker(seed):
    state = seed & UINT32
    draws = []
    for _ in range(6):
        state = (state + 0x6D2B79F5) & UINT32
        word = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & UINT32)) & UINT32
        draws.append((word ^ (word >> 14)) & UINT32)
    return {'seed': seed, 'draws_u32': draws,
            'value': '00' + ''.join(str(word * 10 // 2**32) for word in draws)}


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'Synthetic Qatari ordinary passport probe (Qatar ordinary passport number, eight-digit family)'}
        if cases.setdefault(value, row) != row:
            raise ValueError('Contradictory source expectations')

    base = '00000000'
    alphabets = [digits] * 8
    for position, alphabet in enumerate(alphabets):
        for char in alphabet:
            add(base[:position] + char + base[position + 1:])
        outside = ''.join(ch for ch in ascii_uppercase + digits if ch not in alphabet)
        for char in outside + 'azΡ１١.\x00\n<':
            add(base[:position] + char + base[position + 1:], 'invalid_format')
    for value in ['00012345', '99999999', '01020304', '00001234']:
        add(value)
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add('00012345' + char, 'invalid_format')
        add(char + '00012345', 'invalid_format')
    for value in ['', '3-001234', 'Ｐ１２３４５６７８', 'Ρ12345678']:
        add(value, 'invalid_format')
    for value in ['3123456', 'A12345678', '312345678']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 9, 10, 127, 128]:
        add('P' * length, 'invalid_length')
    for value in ['P' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    return {'schema_version': 1, 'family': 'dddddddd', 'faker_local_draws': 6,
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
            raise SystemExit('Independent Qatari passport expectations drift')
    else:
        target.write_text(rendered)
    positive = sum(row['valid'] for row in result['cases'])
    print(json.dumps({'country': 'QA', 'cases': len(result['cases']), 'positive': positive,
                      'negative': len(result['cases']) - positive, 'faker_anchors': len(result['faker']),
                      'seed42': faker(42)['value'], 'exact': args.check}))
