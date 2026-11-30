#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Thai 2012-model ordinary passport lexical vectors (Thai ordinary passport numbers on the 2012 model).

PRADO THA-AO-02002 gives AANNNNNNN at the biodata recto upper right. The
Thai MFA example independently labels this position and illustrates AA.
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
    for _ in range(7):
        state = (state + 0x6D2B79F5) & UINT32
        word = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & UINT32)) & UINT32
        draws.append((word ^ (word >> 14)) & UINT32)
    return {'seed': seed, 'draws_u32': draws,
            'value': 'AA' + ''.join(str(word * 10 // 2**32) for word in draws)}


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'Synthetic TH ordinary passport probe (Thai ordinary passport numbers on the 2012 model)'}
        if cases.setdefault(value, row) != row:
            raise ValueError('Contradictory source expectations')

    base = 'AA0000000'
    alphabets = [ascii_uppercase, ascii_uppercase] + [digits] * 7
    for position, alphabet in enumerate(alphabets):
        for char in alphabet:
            add(base[:position] + char + base[position + 1:])
        outside = ''.join(ch for ch in ascii_uppercase + digits if ch not in alphabet)
        for char in outside + 'azΡ１١.\x00\n<':
            add(base[:position] + char + base[position + 1:], 'invalid_format')
    for value in ['AA0012345', 'ZA9999999', 'AZ0000000']:
        add(value)
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add('AA0012345' + char, 'invalid_format')
        add(char + 'AA0012345', 'invalid_format')
    for value in ['', 'AA-001234', 'Ｐ１２３４５６７８', 'Ρ12345678']:
        add(value, 'invalid_format')
    for value in ['AA123456', '1234567890123', 'AA12345678']:
        add(value, 'invalid_length')
    for length in [1, 2, 6, 7, 8, 10, 127, 128]:
        add('P' * length, 'invalid_length')
    for value in ['P' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    return {'schema_version': 1, 'family': 'LLddddddd', 'faker_local_draws': 7,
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
            raise SystemExit('Independent Thai passport expectations drift')
    else:
        target.write_text(rendered)
    positive = sum(row['valid'] for row in result['cases'])
    print(json.dumps({'country': 'TH', 'cases': len(result['cases']), 'positive': positive,
                      'negative': len(result['cases']) - positive, 'faker_anchors': len(result['faker']),
                      'seed42': faker(42)['value'], 'exact': args.check}))
