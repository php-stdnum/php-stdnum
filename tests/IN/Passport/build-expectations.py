#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent historical Indian passport lexical probes (India passport numbers).

The Indian Embassy Yerevan and BRIC BioE3 NRI forms independently name
passport number as one Latin letter followed by seven ASCII decimal digits.
BRIC publishes the uppercase alphabet explicitly. These receiving rules
corroborate a historical lexical envelope, not exhaustive issuer allocation.
The LEXICAL_ONLY Faker fixes the illustrated A and draws seven decimals.
No PHP parser, PHP Faker, network service or real holder data is consulted.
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
               'origin': 'synthetic corroborated historical L7 representation; current ePassport formation and allocations unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Indian passport expectations')
        cases.setdefault(value, row)

    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add(letter + '0000000')
    for position in range(1, 8):
        for digit in '0123456789':
            value = list('A0000000')
            value[position] = digit
            add(''.join(value))
    for value in ['A1234567', 'P1234567', 'Z9999999', 'A0012345', 'A1000000', 'A0000001']:
        add(value)
    for position in range(8):
        invalid = ['0', '9'] if position == 0 else ['A', 'Z']
        for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
            value = list('A0000000')
            value[position] = character
            add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'A0012345', 'invalid_format')
        add('A0012345' + character, 'invalid_format')
    for value in ['', 'A 1234567', 'A-1234567', 'Ａ１２３４５６７', 'Α1234567', 'A123456<', 'AA123456', 'AB000000']:
        add(value, 'invalid_format')
    add('A123456', 'invalid_length')
    add('A12345678', 'invalid_length')
    for length in [1, 2, 6, 7, 9, 10, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'A' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    cases['A1234567']['origin'] = 'Indian Embassy Yerevan official illustrative passport-number example, not a holder record'
    cases['P1234567']['origin'] = 'BRIC BioE3 official NRI passport-number example, not an allocation rule or holder record'
    return {'schema_version': 1, 'family': 'Lddddddd', 'faker_local_draws': 7,
            'faker_subset': 'fixed A + seven ASCII decimals in historical lexical family',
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
            raise SystemExit('Independent Indian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'IN', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
