#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Andorran ordinary-passport expectations, before PHP implementation.

Issuer Decree11January2017 article5(7) fixes uppercase letter O plus seven
digits. Government23January2017 notice separately dates first issue6February2017.
Decree28/2023 article5(8) fixes PP plus seven digits; Government16December2022
notice describes that change. These are passport numbers, separate from NIA and
the retained personal identification number. Decree9March2016 and its issuer
notice independently establish historical7/8digit passport numbering. The2005/
2007 PRADO mapping and2013 nine-digit stamp versus actual number remain open.
No PHP validator or Faker is imported or executed. Faker construction is fixed
PP and seven decimal draws, justified independently by the2023 ordinary rule.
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

    def add(value, reason=None, origin=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': origin or 'synthetic issuer-qualified2016 numeric7/8,2017 O7 or2022/2023 PP7 ordinary lexical scope; assignment unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Andorran passport expectations')
        cases.setdefault(value, row)

    for width in [7, 8]:
        for position in range(width):
            for digit in '0123456789':
                value = list('0' * width)
                value[position] = digit
                add(''.join(value))
        for value in ['0' * width, '9' * width, '1'.zfill(width), '12345'.zfill(width)]:
            add(value)
        base = '0' * width
        for position in range(width):
            for character in ['A', 'Z', 'o', 'p', '\u039f', '\u0661', '\uff11']:
                value = list(base)
                value[position] = character
                add(''.join(value), 'invalid_format')
    for prefix in ['O', 'PP']:
        for position in range(7):
            for digit in '0123456789':
                tail = list('0000000')
                tail[position] = digit
                add(prefix + ''.join(tail))
        for tail in ['0000000', '0000001', '0012345', '9999999', '6666666']:
            add(prefix + tail)
        base = prefix + '0000000'
        for position in range(len(base)):
            invalid = ['0', '9', 'A', 'Z'] if position < len(prefix) else ['A', 'Z', 'O', 'P']
            if prefix == 'O' and position == 0:
                invalid = ['A', 'Z']  # Decimal replacement is separately accepted as historical numeric8.
            for character in invalid + ['o', 'p', '\u039f', '\u03a1', '\u0661', '\uff11']:
                value = list(base)
                value[position] = character
                add(''.join(value), 'invalid_format')
        for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + base, 'invalid_format')
            add(base + character, 'invalid_format')
    for value in ['', 'O 1234567', 'PP-1234567', 'ＰＰ１２３４５６７', 'Ο1234567', 'ΡΡ1234567',
                  'PP123456<', 'AND-AO-01001', 'AND-AO-02001', 'AND-AO-03001']:
        add(value, 'invalid_format')
    for value in ['000000000', '123456789', 'P1234567', 'D1234567',
                  'PD1234567', 'OP1234567', 'PO1234567', 'OO123456', 'PP123456', 'O12345678',
                  '123456A', '1234567A', 'O123456', 'PP12345']:
        add(value, 'invalid_format',
            'synthetic near miss: zero/O, personal ID/NIA, other-class or unfrozen historical scope; no global invalidity claim')
    for length in [1, 2, 6, 10, 11, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'PP' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': '[0-9]{7,8}|O[0-9]{7}|PP[0-9]{7}', 'faker_local_draws': 7,
            'faker_subset': 'fixed PP + seven ASCII decimals;2022/2023 ordinary lexical construction only',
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
            raise SystemExit('Independent Andorran passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'AD', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
