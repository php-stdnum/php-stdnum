#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Slovenian passport expectations authored before its PHP validator.

Microsoft technical detector P+uppercase letter+7decimals, corroborated by
Interior Ministry2024PB0000000 and2026PL1234571 illustrations. This does not
prove exhaustive current numbering or allocation.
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
            raise RuntimeError('Contradictory Slovenian passport expectations')
        cases.setdefault(value, row)

    add('PB0000000', origin='Interior Ministry18November2024 illustrative ordinary-passport form')
    add('PL1234571', origin='Interior Ministry29May2026 fictional Vzorec Ana specimen; field03')
    # Microsoft positional envelope, corroborated by the two named issuer illustrations.
    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add('P' + letter + '0000000')
    for position in range(7):
        for digit in '0123456789':
            add('PL' + '0' * position + digit + '0' * (6 - position))
    add('PL9999999')
    for letter in 'ABCDEFGHIJKLMNOQRSTUVWXYZ':
        add(letter + 'L0000000', 'invalid_format')
    for position in range(2):
        for character in ['0', '9', 'p', 'l', '\u0141', '\uff30']:
            add('P' * position + character + 'L' * (1 - position) + '0000000', 'invalid_format')
    for position in range(7):
        for character in ['A', 'Z', 'a', '\u0661', '\uff11']:
            add('PL' + '0' * position + character + '0' * (6 - position), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'PL0012345', 'invalid_format')
        add('PL0012345' + character, 'invalid_format')
    for value in ['', 'PL 0000000', 'PL-0000000', 'DB0000000', 'SB0000000', 'P12345678', 'IE9876543', '000000000']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'PL' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'P then uppercase ASCII letter then seven decimals', 'faker_local_draws': 7,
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
            raise SystemExit('Independent Slovenian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'SI', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
