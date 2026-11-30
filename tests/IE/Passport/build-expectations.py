#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent source-first FAQ-qualified Irish passport-book expectations.

The Passport Service FAQ names biometric passport books P/L+letter+seven digits
and separately describes historical S+six digits issued in2005 or before.
Uppercase ASCII is a documented representation, not an inferred series whitelist.
The26June2026 generation's full numbering scheme remains unqualified: the live
FAQ's words are not assumed to exclude a later format. Passport cards are separate.
No PHP/JS validator, Faker, personal dataset or government lookup is used.
"""
import argparse
import json
from pathlib import Path

MASK = 2**32 - 1
LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'


def words(seed, count):
    state = seed & MASK
    for _ in range(count):
        state = (state + 0x6D2B79F5) & MASK
        mixed = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed ^= (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & MASK)) & MASK
        yield (mixed ^ (mixed >> 14)) & MASK


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Conflicting independent expectations')
        cases.setdefault(value, row)

    for value in ['PA1234567', 'PT0000000', 'LB0000000', 'PZ9999999', 'LO0000000', 'PI0000000', 'S000000', 'S999999']:
        add(value)
    for prefix in 'PL':
        base = prefix + 'A0000000'
        for letter in LETTERS:
            add(prefix + letter + '0000000')
        for position in range(2, 9):
            for digit in '0123456789':
                add(base[:position] + digit + base[position + 1:])
            add(base[:position] + 'A' + base[position + 1:], 'invalid_format')
        for digit in '09':
            add(prefix + digit + '0000000', 'invalid_format')
    base = 'S000000'
    for position in range(1, 7):
        for digit in '0123456789':
            add(base[:position] + digit + base[position + 1:])
        add(base[:position] + 'A' + base[position + 1:], 'invalid_format')
    for prefix in 'APL0':
        add(prefix + '000000', 'invalid_format')
    for prefix in 'ABX09':
        add(prefix + 'A0000000', 'invalid_format')
    for width in (1, 2, 6, 8, 10, 11, 127, 128):
        add('A' * width, 'invalid_length')
    for value in ('', 'pa0000000', 's000000', 'PA0000000*', 'P<IRL' + '<' * 39,
                  'ＰA0000000', 'PA٠000000', 'PA０000000'):
        add(value, 'invalid_format')
    for character in (' ', '-', '.', '/', ',', ':', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b'):
        for value in (character + base, base + character, base[:3] + character + base[3:]):
            add(value, 'invalid_format')
    for value in ('0' * 129, '?' * 129):
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 1 << 31, MASK, 1 << 32, -(1 << 63), (1 << 63) - 1]
    fakers = []
    for seed in seeds:
        draws = list(words(seed, 9))
        value = 'PL'[draws[0] * 2 // 2**32] + LETTERS[draws[1] * 26 // 2**32]
        value += ''.join(str(draw * 10 // 2**32) for draw in draws[2:])
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'source': 'Passport Service FAQ P/L+letter+7D; historicalS+6D<=2005',
            'faker_local_draws': 9, 'faker_policy': 'P/L+uppercaseASCIIletter+sevendigits lexical book subset',
            'cases': list(cases.values()), 'faker': fakers}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    output = Path(__file__).with_name('expectations.generated.json')
    result = build()
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if not output.is_file() or output.read_text() != rendered:
            raise SystemExit('IE independent passport expectation drift')
    else:
        output.write_text(rendered)
    print(json.dumps({'country': 'IE', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
