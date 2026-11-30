#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Portuguese passport vectors, authored before the PHP validator.

DL19/2018 art2 amends DL83/2000 arts3 and38-B to two letters and six
digits; DL138/2006 supplies the previous one-letter/six-digit families.
Uppercase ASCII is the qualified lexical envelope, not an allocation table.
The independent fixed-width mulberry32 model defines eight current-form draws.
No validator, real-holder data or authority lookup is used.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'


def words(seed):
    state = seed & UINT32
    for _ in range(8):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic lexical construction; allocation unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent Portuguese expectations')
        cases.setdefault(value, row)

    # Each published width, every letter in each position, each decimal in each
    # digit position, significant zeros and final-digit alternatives.
    for prefix in ['A', 'AZ']:
        for position in range(len(prefix)):
            for letter in LETTERS:
                add(prefix[:position] + letter + prefix[position + 1:] + '000000')
        for position in range(6):
            for digit in '0123456789':
                add(prefix + '0' * position + digit + '0' * (5 - position))
        for value in [prefix + '999999', prefix + '000001', prefix + '010010']:
            add(value)
    for value in ['I000000', 'O000000', 'Q000000', 'IO000000', 'OI999999', 'ZZ000000', 'PT000000']:
        add(value)
    for base in ['A000000', 'AZ000000']:
        letters = len(base) - 6
        for position in range(len(base)):
            for replacement in [('1' if position < letters else 'A'),
                                ('a' if position < letters else '\u0661')]:
                add(base[:position] + replacement + base[position + 1:], 'invalid_format')
        for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + base, 'invalid_format')
            add(base + character, 'invalid_format')
    for value in ['', 'a000000', 'az000000', 'Ａ000000', 'ＡＺ000000', 'AZ００００００',
                  'AZ٠٠٠٠٠٠', 'A Z000000', 'AZ-000000', 'A.000000']:
        add(value, 'invalid_format')
    for length in [1, 2, 3, 4, 5, 6, 9, 10, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = ''.join(LETTERS[word * 26 // 2**32] if index < 2
                        else str(word * 10 // 2**32) for index, word in enumerate(draws))
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'Ldddddd|LLdddddd', 'faker_local_draws': 8,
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
            raise SystemExit('Independent Portuguese passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'PT', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
