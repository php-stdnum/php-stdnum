#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Kazakhstan ordinary-passport lexical expectations.

Resolution1235/2008 ordinary-passport description paragraph12,
Resolution684/2013 Annex1 paragraph10 (historical2021 version), and
Order533/2023 Annex1 paragraph10 (revised2024) independently prescribe one
letter and an eight-digit number. Current official Figure3 labels the
passport number N00000000 separately from ID No and the MRZ. The exact
uppercase ASCII envelope is bounded corroboration, not an allocation table.
SCAT's independent receiving guidance preserves N; Faker chooses N only.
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
               'origin': origin or 'synthetic ordinary Kazakhstan L8 lexical envelope; full allocation/history unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Kazakhstan passport expectations')
        cases.setdefault(value, row)

    add('N00000000', origin='official fictional Figure3 passport-number placeholder, Order533/2023 Annex1 revised13June2024; actual issuer JPEG inspected')
    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add(letter + '00000000')
    for position in range(1, 9):
        for digit in '0123456789':
            value = list('N00000000')
            value[position] = digit
            add(''.join(value))
    for value in ['N00123456', 'A12345678', 'Z99999999', 'I00000000', 'O00000000', 'N00000001']:
        add(value)
    for position in range(9):
        invalid = ['0', '9'] if position == 0 else ['A', 'Z']
        for character in invalid + ['a', 'z', '\u0391', '\u03a9', '\u0661', '\uff11']:
            value = list('N00000000')
            value[position] = character
            add(''.join(value), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'N00123456', 'invalid_format')
        add('N00123456' + character, 'invalid_format')
    for value in ['', 'N 00123456', 'N-00123456', '\uff2e00123456', 'N\uff10\uff10\uff11\uff12\uff13\uff14\uff15\uff16', 'N0012345<', 'DP0000000', 'SP0000000']:
        add(value, 'invalid_format')
    for value in ['KAZ-AO-02001', '000000000000', '000000000']:
        add(value, 'invalid_format' if '-' in value or len(value) == 9 else 'invalid_length')
    for length in [1, 2, 7, 8, 10, 11, 13, 127, 128]:
        add('A' * length, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'N' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'Ldddddddd', 'faker_local_draws': 8,
            'faker_subset': 'illustrated N + eight ASCII decimals; lexical subset only; no allocated-prefix or issuance claim',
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
            raise SystemExit('Independent Kazakhstan passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'KZ', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
