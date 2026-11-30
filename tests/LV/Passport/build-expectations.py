#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent bounded historical Latvian passport lexical vectors.

An EC TIN-sheet citizen passport SPECIMEN independently shows LV0000000;
its TIN field is separate and is not a passport rule. The historical LL7
technical envelope is CORROBORATED by PEAR Validate_LV and RTU2026 research,
not exhaustive issuing law. Every other value is synthetic, not a holder record.
The Faker uses fixed LV plus seven independent decimal draws. No PHP validator,
Faker or external existence service is imported.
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
               'origin': 'synthetic corroborated historical LL7 composition; current allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Latvian passport expectations')
        cases.setdefault(value, row)

    for position in range(2):
        for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            value = list('AA0000000')
            value[position] = letter
            add(''.join(value))
    for position in range(2, 9):
        for digit in '0123456789':
            value = list('AA0000000')
            value[position] = digit
            add(''.join(value))
    for value in ['LV0000000', 'ZH9999999', 'ZZ9999999', 'AB0012345', 'IO0000000', 'AA0000001']:
        add(value)
    for position in range(9):
        invalid = ['0', '9'] if position < 2 else ['A', 'Z']
        for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
            value = list('AA0000000')
            value[position] = character
            add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'AA0012345', 'invalid_format')
        add('AA0012345' + character, 'invalid_format')
    for value in ['', 'AA 1234567', 'AA-1234567', 'ＡＡ１２３４５６７', 'ΑΑ1234567', 'AA123456<']:
        add(value, 'invalid_format')
    add('LV123456', 'invalid_length')
    add('LF321654741', 'invalid_length')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'LV' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    cases['LV0000000']['origin'] = 'EC Latvia TIN sheet15June2017p2 citizen passport SPECIMEN; not the separately marked PIC/TIN'
    return {'schema_version': 1, 'family': 'LLddddddd', 'faker_local_draws': 7,
            'faker_subset': 'fixed LV + seven ASCII decimals in historical lexical family', 'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Latvian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'LV', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
