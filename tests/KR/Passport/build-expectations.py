#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Korean ordinary M-family electronic-passport vectors, before PHP.

MOFA's ordinary ePassport identity/number-system publications specify initial
M+8 decimals and next-generation M+3 decimals+English letter+4 decimals from
21 December 2021. Old book parallel issuance ended 10 November 2023.
No unsupported I/O exclusion, regional prefix, other class or MRZ rule is added.
Faker constructs the next-generation representation with three decimal draws,
one A-Z draw, then four decimal draws. No PHP implementation is imported.
See Korean ordinary M-family ePassports for rule-level qualifications and missing allocation reality test.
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

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'synthetic MOFA ordinary M-family electronic-passport representation; no allocation or issuance claim'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent Korean passport expectations')
        cases.setdefault(value, row)

    for base, positions in [('M00000000', list(range(1, 9))), ('M000A0000', [1, 2, 3, 5, 6, 7, 8])]:
        for position in positions:
            for digit in '0123456789':
                add(base[:position] + digit + base[position + 1:])
    for letter in LETTERS:
        add('M000' + letter + '0000')
        add('M999' + letter + '9999')
    for value in ['M00123456', 'M99999999', 'M001I0001', 'M001O0001', 'M123A4567', 'M12345678']:
        add(value)
    for letter in 'ABCDEFGHIJKLNOPQRSTUVWXYZ0123456789':
        add(letter + '00000000', 'invalid_format')
        add(letter + '000A0000', 'invalid_format')
    for base in ['M12345678', 'M123A4567']:
        for position in range(9):
            wrong = ['A', 'Z'] if position not in [0, 4] else []
            for character in wrong + ['a', 'z', '\x00', '\u039c', '\u0661', '\uff11']:
                add(base[:position] + character + base[position + 1:], 'invalid_format')
        for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + base, 'invalid_format')
            add(base + character, 'invalid_format')
    for value in ['', 'M123 A4567', 'M123-A4567', 'Ｍ１２３Ａ４５６７', 'Μ123A4567', 'M١٢٣A٤٥٦٧', 'M123A456<']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['M1234567', 'M123456789', 'M123A456', 'M123A45678', 'PMM123A4567', 'PPM123A4567', '0000000000000']:
        add(value, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'M' + ''.join(str(word * 10 // 2**32) for word in draws[:3])
        value += LETTERS[draws[3] * len(LETTERS) // 2**32]
        value += ''.join(str(word * 10 // 2**32) for word in draws[4:])
        anchors.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'M([0-9]{8}|[0-9]{3}[A-Z][0-9]{4})',
            'faker_local_draws': 8, 'faker_subset': 'next-generation M + three decimals + one English letter + four decimals; lexical construction only',
            'cases': list(cases.values()), 'faker': anchors}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Korean passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'KR', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
