#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent issuer-first Dutch passport envelope and lexical Faker anchors.

RvIG node/356 and its2014/2021 model guides explicitly name document numbers,
give two letters/six alphanumerics/final digit, and exclude O. The2014 text
permits zero; node/356 dates its withdrawal for newly issued documents to
1December2019. Current document-class table supports N for national passports
but does not establish universal historical prefix exclusions. Do not infer
document class, check digit, allocation, authenticity or current validity.
No PHP/JS validator, Faker, personal dataset or government lookup is used.
"""
import argparse
import json
from pathlib import Path

MASK = 2**32 - 1
LETTERS = 'ABCDEFGHIJKLMNPQRSTUVWXYZ'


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

    base = 'NA0000000'
    for value in [base, 'NZ9999999', 'AB1234567', 'IAAAAAAA0', 'RA0000000', 'BA0000000', 'DA0000000', 'SA0000000', 'AA1111111']:
        add(value)
    for position in [0, 1]:
        for letter in LETTERS:
            add(base[:position] + letter + base[position + 1:])
        for character in '09O':
            add(base[:position] + character + base[position + 1:], 'invalid_format')
    for position in range(2, 8):
        for character in LETTERS + '0123456789':
            add(base[:position] + character + base[position + 1:])
        add(base[:position] + 'O' + base[position + 1:], 'invalid_format')
    for digit in '0123456789':
        add(base[:8] + digit)
    for character in 'AOZ':
        add(base[:8] + character, 'invalid_format')
    for width in (1, 2, 7, 8, 10, 11, 127, 128):
        add('A' * width, 'invalid_length')
    for value in ('', base.lower(), 'X:' + base, base + '*', 'P<NLD' + '<' * 39,
                  'Ｎ' + base[1:], base[:4] + '٠' + base[5:], base[:4] + '０' + base[5:]):
        add(value, 'invalid_format')
    for character in (' ', '-', '.', '/', ',', ':', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b'):
        for value in (character + base, base + character, base[:4] + character + base[4:]):
            add(value, 'invalid_format')
    for value in ('0' * 129, '?' * 129):
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 1 << 31, MASK, 1 << 32, -(1 << 63), (1 << 63) - 1]
    fakers = []
    alphabet = LETTERS + '123456789'
    for seed in seeds:
        draws = list(words(seed, 8))
        value = 'N' + LETTERS[draws[0] * len(LETTERS) // 2**32]
        value += ''.join(alphabet[draw * len(alphabet) // 2**32] for draw in draws[1:7])
        value += str(1 + draws[7] * 9 // 2**32)
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'source': 'RvIG node/356;2014/2021 numbering; current document-class table',
            'faker_local_draws': 8, 'faker_policy': 'N+nonOletter+sixnonzero/nonOalnum+nonzerodigit',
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
            raise SystemExit('NL independent passport expectation drift')
    else:
        output.write_text(rendered)
    print(json.dumps({'country': 'NL', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
