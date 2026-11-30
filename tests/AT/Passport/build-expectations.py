#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Austrian passport vectors, authored before the PHP validator.

Vienna's current passport guidance establishes two letters + seven digits,
and one letter + seven for older passports. OCS2014 section2.1 independently
admits one letter + eight. The BMI2023 specimen is AP1234567. All other rows
are synthetic lexical constructions; this imports no PHP validator or Faker.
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

    def add(value, reason=None, origin='synthetic authority/OCS-qualified lexical construction; allocation unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Austrian passport expectations')
        cases.setdefault(value, row)

    for prefix, digits in [('A', 7), ('A', 8), ('AP', 7)]:
        for position in range(len(prefix)):
            for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
                value = list(prefix + '0' * digits)
                value[position] = letter
                add(''.join(value))
        for position in range(len(prefix), len(prefix) + digits):
            for digit in '0123456789':
                value = list(prefix + '0' * digits)
                value[position] = digit
                add(''.join(value))
        for position in range(len(prefix) + digits):
            invalid = ['0', '9'] if position < len(prefix) else ['A', 'Z']
            for character in invalid + ['a', '\u00c4', '\u0391', '\u0661', '\uff11']:
                value = list(prefix + '0' * digits)
                value[position] = character
                text = ''.join(value)
                # At width9 a second uppercase letter starts the independently
                # qualified modern family, rather than being a malformed old one.
                if ((len(prefix) == 1 and digits == 8 and position == 1 and character in ['A', 'Z'])
                        or (len(prefix) == 2 and position == 1 and character in ['0', '9'])):
                    add(text)
                else:
                    add(text, 'invalid_format')
    add('AP1234567', origin='BMI2023 ordinary passport SPECIMEN, PDF page3/printed4, PASS-Nr field')
    for value in ['A0012345', 'A00123456', 'AP0012345', 'Z9999999', 'Z99999999', 'ZZ9999999', 'IO0000000']:
        add(value)
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'AP0012345', 'invalid_format')
        add('AP0012345' + character, 'invalid_format')
    for value in ['', 'A 1234567', 'AP 1234567', 'A-1234567', 'Ａ１２３４５６７', '12345678', '123456789', 'AP123456', 'PP123456', '12345678A', '123456AP0']:
        add(value, 'invalid_format')
    for length in [1, 2, 6, 7, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'AP' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'families': ['Lddddddd', 'Ldddddddd', 'LLddddddd'],
            'faker_subset': 'AP + seven ASCII decimals', 'faker_local_draws': 7,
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
            raise SystemExit('Independent Austrian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'AT', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
