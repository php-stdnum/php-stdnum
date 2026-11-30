#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Mexican ordinary-passport representation and Faker vectors.

The Canadian Embassy's 15 March 2024 eTA guide names the ordinary document's
Pasaporte No. field and describes one letter and eight numbers. Texas DMV's
2018 FDR Job Aid pp120,123,124 separately describes eleven-digit passport
numbers on historical E/F/early-G books, not their booklet or truncated MRZ
numbers. These official receiving witnesses qualify lexical envelopes, not
SRE allocations or an exhaustive present/historical document population.
The independently constructed Faker chooses fixed G within the corroborated letter/eight-digit envelope and
draws eight decimals. No PHP validator/generator, network or holder data is used.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1


def words(seed):
    state = seed & UINT32
    for _ in range(8):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'synthetic corroborated Mexican passport lexical composition; no allocation, document class or current-issuance inference'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Mexican passport expectations')
        cases.setdefault(value, row)

    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add(letter + '00000000')
    for position in range(1, 9):
        for digit in '0123456789':
            value = list('G00000000')
            value[position] = digit
            add(''.join(value))
    for position in range(11):
        for digit in '0123456789':
            value = list('00000000000')
            value[position] = digit
            add(''.join(value))
    for value in ['G00123456', 'E01234567', 'N00000000', 'Z99999999',
                  '00012345678', '99987654321', '99999999999', '26000000000']:
        add(value)
    for base in ['G00000000', '00000000000']:
        for position in range(len(base)):
            invalid = ['0', '9'] if len(base) == 9 and position == 0 else ['A', 'Z']
            for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
                value = list(base)
                value[position] = character
                add(''.join(value), 'invalid_format')
    for base in ['G00123456', '00012345678']:
        for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + base, 'invalid_format')
            add(base + character, 'invalid_format')
    for value in ['', 'G 00123456', 'G-00123456', 'Ｇ００１２３４５６',
                  'G0012345<', 'MEX-AO-02004', 'AA0000000', 'G0000000000',
                  '00000000G00', 'AAAAAAAAA', 'AAAAAAAAAAA', '123456789']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 12, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['G0000000', 'G000000000', '0000000000', '000000000000']:
        add(value, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'G' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    cases['N00000000']['origin'] = 'Canadian Embassy2024eTA guide fictional blank-holder ordinary ePassport illustration; separate booklet/MRZ/CURP fields do not define this number'
    return {'schema_version': 1, 'family': 'Ldddddddd or historical ddddddddddd',
            'faker_local_draws': 8, 'faker_subset': 'fixed G + eight ASCII decimals; chosen fixed G lexical subset, no series or current allocation claim',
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
            raise SystemExit('Independent Mexican passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'MX', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
