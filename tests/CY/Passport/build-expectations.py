#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent expectations for qualified Cypriot ordinary-passport families.

ESMA2017 illustrates E+6 and K+8; PRADO03001 names J000000/E000000
series; issuer CSCA2020 SPECIMEN displays L00000000. No complete current
or historical allocation is inferred. No validator, Faker, personal dataset
or external passport service is imported or called.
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
            raise RuntimeError('Conflicting Cypriot independent expectations')
        cases.setdefault(value, row)

    # The first four are published illustration/series/specimen values.
    for value in ['E123456', 'K12345678', 'J000000', 'L00000000']:
        add(value)
    for prefix, width in [('E', 6), ('J', 6), ('K', 8), ('L', 8)]:
        base = prefix + '0' * width
        add(base)
        add(prefix + '9' * width)
        for position in range(1, width + 1):
            for digit in '0123456789':
                add(base[:position] + digit + base[position + 1:])
            for letter in 'A':
                add(base[:position] + letter + base[position + 1:], 'invalid_format')
    for width, allowed in [(6, 'EJ'), (8, 'KL')]:
        for prefix in LETTERS:
            add(prefix + '0' * width, None if prefix in allowed else 'invalid_format')
    for width in (1, 2, 6, 8, 10, 11, 127, 128):
        add('A' * width, 'invalid_length')
    for value in ('', 'e000000', 'k00000000', 'l00000000', 'Е000000', 'Κ00000000',
                  'Ĺ00000000', 'Ｌ00000000', 'L٠0000000', 'L０0000000',
                  'L00000000*', 'P<CYP' + '<' * 39, 'PP00000', 'PP0000000'):
        add(value, 'invalid_format')
    for base in ('E000000', 'L00000000'):
        for character in (' ', '-', '.', '/', ',', ':', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b'):
            for value in (character + base, base + character, base[:3] + character + base[3:]):
                add(value, 'invalid_format')
    for value in ('0' * 129, '?' * 129):
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 1 << 31, MASK, 1 << 32, -(1 << 63), (1 << 63) - 1]
    fakers = []
    for seed in seeds:
        draws = list(words(seed, 8))
        value = 'L' + ''.join(str(draw * 10 // 2**32) for draw in draws)
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'EJdddddd|KLdddddddd',
            'source': 'ESMA2017 E/K examples; PRADO03001 J series; issuer CSCA2020 L specimen',
            'faker_local_draws': 8, 'faker_policy': 'L plus eight decimal draws; lexical subset only',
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
            raise SystemExit('CY independent passport expectation drift')
    else:
        output.write_text(rendered)
    print(json.dumps({'country': 'CY', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
