#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent historical Turkish ordinary-passport lexical expectations.

PRADO TUR-AO-02001 (first issued 2010-06-01), Numbering, explicitly gives
A NNNNNNNN on the biodata page and ANNNNNNNN for the perforated number.
PRADO's 2022 glossary p100 defines A as any letter, N as any digit. This
freezes a bounded uppercase ASCII representation, not allocated prefixes,
exhaustive current/historical syntax or the 2018/2022 generations. U is a
chosen lexical Faker prefix, never a compulsory ordinary-passport prefix.
No PHP validator or Faker is imported or executed by this builder.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1


def words(seed):
    state = seed & UINT32
    for _ in range(8):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': origin or 'synthetic PRADO2010 ordinary Turkish L8 envelope; allocation/current grammar unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Turkish passport expectations')
        cases.setdefault(value, row)

    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add(letter + '00000000')
    for position in range(1, 9):
        for digit in '0123456789':
            value = list('U00000000')
            value[position] = digit
            add(''.join(value))
    for value in ['U00123456', 'A12345678', 'Z99999999', 'I00000000', 'O00000000', 'U00000001']:
        add(value)
    for position in range(9):
        invalid = ['0', '9'] if position == 0 else ['A', 'Z']
        for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
            value = list('U00000000')
            value[position] = character
            add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'U00123456', 'invalid_format')
        add('U00123456' + character, 'invalid_format')
    for value in ['', 'U 00123456', 'U-00123456', '\uff3500123456', 'U\uff10\uff10\uff11\uff12\uff13\uff14\uff15\uff16', 'U0012345<']:
        add(value, 'invalid_format')
    for value in ['TUR-AO-02001', 'TUR-AO-03001', 'TUR-AO-04001', '00000000000']:
        add(value, 'invalid_format' if '-' in value else 'invalid_length')
    for length in [1, 2, 7, 8, 10, 11, 13, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'U' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'Ldddddddd', 'faker_local_draws': 8,
            'faker_subset': 'chosen U + eight ASCII decimals; historical lexical subset only; no allocated prefix claim',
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
            raise SystemExit('Independent Turkish passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'TR', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
