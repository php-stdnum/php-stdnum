#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent source-first IT passport grammar and seed anchors.

PRADO ITA-AO-02003/02004 explicitly describes AANNNNNNN for ordinary passports.
Polizia's May2010 technical note separately names YA+7D ordinary and TA+7D
temporary books. The broader Microsoft DLP envelope is not issuing law.
No prefix allocation or all-zero ban is inferred from these historical families.
No PHP/JS validator, Faker, real-holder dataset or government lookup is used.
"""
import argparse
import json
from pathlib import Path

MASK = 2**32 - 1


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

    for value in ['AA0000000', 'ZZ9999999', 'IO0000000', 'YA0000000', 'YA0370001', 'TA0000000', 'TA0000001', 'YB0000000']:
        add(value)
    base = 'AA0000000'
    for position in [0, 1]:
        for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            add(base[:position] + letter + base[position + 1:])
        for digit in '09':
            add(base[:position] + digit + base[position + 1:], 'invalid_format')
    for position in [2, 3, 4, 5, 6, 7, 8]:
        for digit in '0123456789':
            add(base[:position] + digit + base[position + 1:])
        add(base[:position] + 'A' + base[position + 1:], 'invalid_format')
    for width in (1, 2, 7, 8, 10, 11, 127, 128):
        add('A' * width, 'invalid_length')
    for value in ('', base.lower(), 'X:' + base, base + '*', 'P<IT' + '<' * 39,
                  'Ａ' + base[1:], base[:4] + '٠' + base[5:], base[:4] + '０' + base[5:]):
        add(value, 'invalid_format')
    for character in (' ', '-', '.', '/', ',', ':', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b'):
        for value in (character + base, base + character, base[:4] + character + base[4:]):
            add(value, 'invalid_format')
    for value in ('0' * 129, '?' * 129):
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 1 << 31, MASK, 1 << 32, -(1 << 63), (1 << 63) - 1]
    fakers = []
    for seed in seeds:
        draws = list(words(seed, 7))
        value = 'YA' + ''.join(str(word * 10 // 2**32) for word in draws)
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'source': 'PRADO ITA-AO-02003/02004 AANNNNNNN; Polizia2010 YA+7D ordinary,TA+7D temporary', 'faker_local_draws': 7,
            'faker_policy': 'fixedYA+seven decimal positions lexical subset', 'cases': list(cases.values()), 'faker': fakers}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    output = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(build(), ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if not output.is_file() or output.read_text() != rendered:
            raise SystemExit('IT independent passport expectation drift')
    else:
        output.write_text(rendered)
    result = build()
    print(json.dumps({'country': 'IT', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
