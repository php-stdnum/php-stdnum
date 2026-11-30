#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Hungarian passport expectations authored before its PHP validator.

EC OCS2014 section2.13: two Latin letters plus6or7decimals. ESZFK2023
section3.20: ordinary2letters+7decimals, temporary2letters+6decimals.
All non-specimen inputs are synthetic lexical constructions, not holder data.
No validator or PHP/JS Faker is imported. The portable RNG is computed here.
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

    def add(value, reason=None, origin='synthetic lexical construction; allocation unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Hungarian passport expectations')
        cases.setdefault(value, row)

    for width in [6, 7]:
        # EC OCS2014 explicitly names both passport layouts; government2023 distinguishes classes.
        for position in range(2):
            for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
                add('A' * position + letter + 'A' * (1 - position) + '0' * width)
        for position in range(width):
            for digit in '0123456789':
                add('AA' + '0' * position + digit + '0' * (width - 1 - position))
        for prefix in ['IO', 'OQ', 'ZI', 'ZZ']:
            add(prefix + '0' * width)
        add('AA' + '9' * width)
        for position in range(2):
            for character in ['0', '9', 'a', 'z', '\u00c1', '\uff21']:
                add('A' * position + character + 'A' * (1 - position) + '0' * width, 'invalid_format')
        for position in range(width):
            for character in ['A', 'Z', 'a', '\u0661', '\uff11']:
                add('AA' + '0' * position + character + '0' * (width - 1 - position), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        for value in ['AA001234', 'AA0012345']:
            add(character + value, 'invalid_format')
            add(value + character, 'invalid_format')
    for value in ['', 'AA 000000', 'AA-0000000', '000000AA', '00000000', '000000000', 'AAA000000', 'HU1234567']:
        if value == 'HU1234567':
            add(value)
        else:
            add(value, 'invalid_format')
    for length in [1, 2, 6, 7, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'AA' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'two uppercase ASCII letters then six or seven decimals', 'faker_local_draws': 7,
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
            raise SystemExit('Independent Hungarian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'HU', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
