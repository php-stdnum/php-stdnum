#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Spanish passport booklet-number structural expectations.

PRADO ESP-AO-04001 expressly names AAANNNNNN since June2009. The Police's
October/December2014 statement, published in AEPD E/06004/2014 page4, names the
booklet number as six digits preceded by one, two or three letters by issue date.
This is not the old separate DNI-equivalent passport-number field. The current
2015 model's complete alphabet/allocation is not claimed. No PHP/JS parser or
Faker is imported, and no personal number corpus or existence oracle is used.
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

    for prefix in ['A', 'AZ', 'AAA', 'XAO', 'OIO', 'ZZZ']:
        add(prefix + '000000')
        add(prefix + '999999')
    for width in [1, 2, 3]:
        base = 'A' * width + '000000'
        for position in range(width):
            for letter in LETTERS:
                add(base[:position] + letter + base[position + 1:])
            for digit in '0123456789':
                add(base[:position] + digit + base[position + 1:], 'invalid_format')
        for position in range(width, width + 6):
            for digit in '0123456789':
                add(base[:position] + digit + base[position + 1:])
            add(base[:position] + 'A' + base[position + 1:], 'invalid_format')
    for width in [1, 2, 3, 4, 5, 6, 10, 11, 127, 128]:
        add('A' * width, 'invalid_length')
    for value in ['', 'aaa000000', 'AaA000000', 'A12345A', 'AA12345A',
                  'AAA12345A', 'PA0000000', '00000000', '000000000', 'P<ESP' + '<' * 39,
                  'ＡAA000000', 'ÑAA000000', 'AAA٠00000', 'AAA０00000',
                  'AAA000000*']:
        add(value, 'invalid_format')
    for base in ['A000000', 'AA000000', 'AAA000000']:
        for character in [' ', '-', '.', '/', ',', ':', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b']:
            for value in [character + base, base + character, base[:3] + character + base[3:]]:
                add(value, 'invalid_format')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 1 << 31, MASK, 1 << 32, -(1 << 63), (1 << 63) - 1]
    fakers = []
    for seed in seeds:
        draws = list(words(seed, 9))
        value = ''.join(LETTERS[draw * 26 // 2**32] for draw in draws[:3])
        value += ''.join(str(draw * 10 // 2**32) for draw in draws[3:])
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'source': 'PRADO ESP-AO-04001 AAA6; Police quoted by AEPD E06004/2014 p4 historical 1-3letters+6digits',
            'faker_local_draws': 9, 'faker_policy': 'three uppercase ASCII letters then six decimal digits, lexical-only',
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
            raise SystemExit('ES independent passport expectation drift')
    else:
        output.write_text(rendered)
    print(json.dumps({'country': 'ES', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
