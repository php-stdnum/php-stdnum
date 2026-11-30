#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent historical Liechtenstein passport lexical expectations.

ESMA's 31 March 2023 MiFIR Q&A p.63 (PDF page 62) explicitly identifies
National Passport Number, gives one letter + five numbers and R00536.
The receiving representation is CORROBORATED, not a full issuer allocation
rule. This bounded historical envelope does not qualify the February 2026
passport generation. The R-prefix Faker subset is an illustrative choice,
not a universal prefix restriction. No PHP validator/Faker is imported.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1


def words(seed):
    state = seed & UINT32
    for _ in range(5):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': origin or 'synthetic historical official-receiving L5 envelope; allocation/current generation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Liechtenstein passport expectations')
        cases.setdefault(value, row)

    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add(letter + '00000')
    for position in range(1, 6):
        for digit in '0123456789':
            value = list('R00000')
            value[position] = digit
            add(''.join(value))
    for value in ['R00536', 'R00123', 'A12345', 'Z99999', 'I00000', 'O00000', 'R00001']:
        add(value)
    cases['R00536']['origin'] = 'ESMA official illustrative National Passport Number; not an issued holder'
    for position in range(6):
        invalid = ['0', '9'] if position == 0 else ['A', 'Z']
        for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
            value = list('R00000')
            value[position] = character
            add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'R00123', 'invalid_format')
        add('R00123' + character, 'invalid_format')
    for value in ['', 'R 00123', 'R-00123', 'Ｒ００１２３', 'Ρ00123', 'R0012<']:
        add(value, 'invalid_format')
    for value in ['ID022143586', 'R005360', '03001', '0000000000']:
        add(value, 'invalid_length')
    for length in [1, 2, 4, 5, 7, 8, 9, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'R' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'Lddddd', 'faker_local_draws': 5,
            'faker_subset': 'fixed illustrative R + five ASCII decimals; historical receiver subset only',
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
            raise SystemExit('Independent Liechtenstein passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'LI', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
