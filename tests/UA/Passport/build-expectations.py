#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent bounded Ukrainian INTERNATIONAL-passport lexical vectors.

The current issuer DMS static form explicitly separates the international
passport from domestic Cyrillic booklet and numeric ID card. Its international
series uses two uppercase Latin letters, and its number field six ASCII digits.
An issuer-hosted historical No152 legal copy separately limits PassportNo to8;
its blank-series rule is not silently equated with every personalized number.
The supported LL6 receiving subset is PARTIAL, not complete current allocation.
Fixed GR (the issuer-form illustration) plus six independent decimal Faker
steps qualifies LEXICAL_ONLY. All complete values are synthetic. No PHP import.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1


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
               'origin': 'synthetic current issuer-receiving LL6 subset; complete allocation/history unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Ukrainian passport expectations')
        cases.setdefault(value, row)

    for position in range(2):
        for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            value = list('AA000000')
            value[position] = letter
            add(''.join(value))
    for position in range(2, 8):
        for digit in '0123456789':
            value = list('AA000000')
            value[position] = digit
            add(''.join(value))
    for value in ['GR000000', 'ZZ999999', 'AB001234', 'IO000000', 'AA000001']:
        add(value)
    for position in range(8):
        invalid = ['0', '9'] if position < 2 else ['A', 'Z']
        for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
            value = list('AA000000')
            value[position] = character
            add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'AA001234', 'invalid_format')
        add('AA001234' + character, 'invalid_format')
    for value in ['', 'AA 123456', 'AA-123456', 'ＡＡ１２３４５６', 'ΑΑ123456', 'AA12345<', 'АА123456']:
        add(value, 'invalid_format')
    add('AA12345', 'invalid_length')
    add('000000000', 'invalid_length')
    add('00000000-00000', 'invalid_format')
    add('AA1234560', 'invalid_length')
    for value in ['00000000', '0A000000', 'A0000000']:
        add(value, 'invalid_format')
    for length in [1, 2, 6, 7, 9, 10, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'GR' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    cases['GR000000']['origin'] = 'synthetic six-decimal suffix for current DMS illustrative GR international series; not a published whole-number specimen'
    return {'schema_version': 1, 'family': 'LLdddddd', 'faker_local_draws': 6,
            'faker_subset': 'fixed GR + six ASCII decimals in current issuer-receiving subset', 'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Ukrainian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'UA', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
