#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Peruvian domestic electronic passport decimal field (Peru domestic ordinary electronic passport number).

Peralta's June 2024 document examination specifies nine decimal digits.
The Peruvian consular guide separates this field from the DNI. Danske Bank's
independent nine-decimal input specification supports the Faker construction.
Its initial 12 is a synthetic choice, without an allocation claim.
No test corresponds to a holder or comes from production PHP.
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
            'value': '12' + ''.join(str(word * 10 // 2**32) for word in draws)}


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'Synthetic Peruvian domestic electronic passport probe (Peru domestic ordinary electronic passport number)'}
        if cases.setdefault(value, row) != row:
            raise ValueError('Contradictory source expectations')

    base = '000000000'
    alphabets = [digits] * 9
    for position, alphabet in enumerate(alphabets):
        for char in alphabet:
            add(base[:position] + char + base[position + 1:])
        outside = ''.join(ch for ch in ascii_uppercase + digits if ch not in alphabet)
        for char in outside + 'azΡ１١.\x00\n<':
            add(base[:position] + char + base[position + 1:], 'invalid_format')
    for value in ['000123456', '999999999', '010203040', '120001234']:
        add(value)
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add('000123456' + char, 'invalid_format')
        add(char + '000123456', 'invalid_format')
    for value in ['', '3-001234', 'Ｐ１２３４５６７８', 'Ρ12345678']:
        add(value, 'invalid_format')
    for value in ['31234567', 'A123456789', '3123456789']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 8, 10, 127, 128]:
        add('P' * length, 'invalid_length')
    for value in ['P' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    return {'schema_version': 1, 'family': 'ddddddddd', 'faker_local_draws': 7,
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
            raise SystemExit('Independent Peruvian passport expectations drift')
    else:
        target.write_text(rendered)
    positive = sum(row['valid'] for row in result['cases'])
    print(json.dumps({'country': 'PE', 'cases': len(result['cases']), 'positive': positive,
                      'negative': len(result['cases']) - positive, 'faker_anchors': len(result['faker']),
                      'seed42': faker(42)['value'], 'exact': args.check}))
