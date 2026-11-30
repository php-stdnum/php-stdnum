#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent source-first FR passport grammar and seed anchors.

France Titres-ANTS official response 31 October 2023 explicitly states 2D+2L+5D.
PRADO FRA-AO-03002 independently describes NNAANNNNN. ANSSI 24 October 2008
Annex A gives a historical 17-letter subset; it is sampling policy only here,
never a universal modern rejection. No year, batch or allocation is inferred.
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

    for value in ['00AA00000', '99ZZ99999', '00IO00000', '99GJ00000', '00MN00000', '00OQ00000', '00SU00000', '00WW00000', '26AB01234']:
        add(value)
    base = '00AA00000'
    for position in [2, 3]:
        for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            add(base[:position] + letter + base[position + 1:])
        for digit in '09':
            add(base[:position] + digit + base[position + 1:], 'invalid_format')
    for position in [0, 1, 4, 5, 6, 7, 8]:
        for digit in '0123456789':
            add(base[:position] + digit + base[position + 1:])
        add(base[:position] + 'A' + base[position + 1:], 'invalid_format')
    for width in (1, 2, 7, 8, 10, 11, 127, 128):
        add('A' * width, 'invalid_length')
    for value in ('', base.lower(), 'X:' + base, base + '*', 'P<FR' + '<' * 39,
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
        draws = list(words(seed, 9))
        alphabet = 'ABCDEFHIKLPRTVXYZ'
        value = ''.join(str(draws[i] * 10 // 2**32) if i not in (2, 3)
                        else alphabet[draws[i] * len(alphabet) // 2**32] for i in range(9))
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'source': 'France Titres-ANTS,31Oct2023; PRADO FRA-AO-03002 NNAANNNNN', 'faker_local_draws': 9,
            'faker_policy': 'DD+historical17letters+DDDDD lexical subset', 'cases': list(cases.values()), 'faker': fakers}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    output = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(build(), ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if not output.is_file() or output.read_text() != rendered:
            raise SystemExit('FR independent passport expectation drift')
    else:
        output.write_text(rendered)
    result = build()
    print(json.dumps({'country': 'FR', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
