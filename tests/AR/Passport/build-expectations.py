#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Argentine ordinary electronic passport vectors, Argentine ordinary electronic passport numbers.
RENAPER FAQ 4 identifies the number and PRADO ARG-AO-04001 describes its
AAANNNNNN composition. Disposiciones 904/2021 and 1/2023 distinguish
ZZA/ZZX classes. ZZZ also appears on ordinary issuer illustrations. The Faker uses the attested AAL prefix.
No PHP parser, PHP Faker or personal holder data supplies expectations.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
BASES = ('AAL000000',)
BOUNDARIES = ['ZZY999999', 'ZZB000001', 'IOQ000000', 'AAA000000', 'AZA000000', 'ZAZ000000', 'ZZZ999999', 'AZX000000', 'ZAX000000', 'AZZ000000']
NEAR_MISSES = ['AAL00000X', 'A0000000A', 'AAA00A000', '040010000',
               'ZZA000000', 'ZZX000001']
FAMILY = 'LLLdddddd (excluding ZZA and ZZX)'


def words(seed):
    state = seed & UINT32
    for _ in range(6):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'synthetic positional probe; allocation untested'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory passport expectations')
        cases.setdefault(value, row)

    for base in BASES:
        for position, current in enumerate(base):
            alphabet = '0123456789' if current.isdigit() else 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
            for character in alphabet:
                add(base[:position] + character + base[position + 1:])
            wrong = 'AZ' if current.isdigit() else '09'
            for character in list(wrong) + ['a', 'z', 'Α', 'Ω', '١', '１', ' ', '<', '\0', '\n']:
                add(base[:position] + character + base[position + 1:], 'invalid_format')
        for character in [' ', '\t', '\n', '\r', '\0', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + base, 'invalid_format')
            add(base + character, 'invalid_format')
        add(base[:-1], 'invalid_length')
        add(base + '0', 'invalid_length')
    for value in BOUNDARIES:
        add(value)
    for value in ('ZZZ000104', 'ZZZ000110'):
        add(value)
        cases[value]['origin'] = 'RENAPER Disposición 904/2021 Annex I p. 7, illustrations of the ordinary document-number field'
    for value in NEAR_MISSES:
        add(value, 'invalid_format')
    add('', 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 13, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'AAL' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': FAMILY, 'faker_local_draws': 6,
            'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Argentine passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'AR', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
