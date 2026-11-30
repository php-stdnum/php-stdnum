#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Finnish Police current-passport lexical expectations.

https://poliisi.fi/en/using-your-passport states that all current passport numbers
start with two letters and end with seven numbers. A-Z is an acceptance envelope,
not an allocation table; historical and class-specific allocations remain open.
No parser, Faker, personal dataset or external number lookup is imported.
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
            raise RuntimeError('Conflicting Finnish independent expectations')
        cases.setdefault(value, row)

    base = 'AA0000000'
    # Synthetic lexical vectors, not official specimens or issued numbers.
    for value in ['AA0000000', 'ZZ9999999', 'IO0000000', 'QI0000000', 'AO0123456', 'AB1234567']:
        add(value)
    for position in range(2):
        for letter in LETTERS:
            add(base[:position] + letter + base[position + 1:])
        for digit in '09':
            add(base[:position] + digit + base[position + 1:], 'invalid_format')
    for position in range(2, 9):
        for digit in '0123456789':
            add(base[:position] + digit + base[position + 1:])
        add(base[:position] + 'A' + base[position + 1:], 'invalid_format')
    for width in (1, 2, 7, 8, 10, 11, 127, 128):
        add('A' * width, 'invalid_length')
    for value in ('', 'aa0000000', 'Aa0000000', 'AА0000000', 'ÅA0000000', 'ÄA0000000',
                  'ÖA0000000', 'ＡA0000000', 'AA٠000000', 'AA０000000', 'AA0000000*', 'P<FIN' + '<' * 39):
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
        value = ''.join(LETTERS[draw * 26 // 2**32] for draw in draws[:2])
        value += ''.join(str(draw * 10 // 2**32) for draw in draws[2:])
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'source': 'Finnish Police current passport: two letters, seven digits',
            'faker_local_draws': 9, 'faker_policy': 'uppercase ASCII lexical envelope; no series or issuance claim',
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
            raise SystemExit('FI independent passport expectation drift')
    else:
        output.write_text(rendered)
    print(json.dumps({'country': 'FI', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
