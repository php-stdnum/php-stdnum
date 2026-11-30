#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Lithuanian passport vectors, authored before the PHP validator.

The Migration Department's technological-features page names the passport
number and states eight digits. The same page covers 2019, 2024 and 2026.
All inputs below are synthetic lexical constructions, not holder data.
This builder imports no validator or PHP/JS Faker.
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

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': 'synthetic issuer-qualified decimal construction; allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Lithuanian passport expectations')
        cases.setdefault(value, row)

    # Exercise every decimal at each of the eight positions, retaining zeros.
    for position in range(8):
        for digit in '0123456789':
            add('0' * position + digit + '0' * (7 - position))
    for value in ['12345678', '98765432', '99999999', '00123456', '01010101']:
        add(value)
    for position in range(8):
        for character in ['A', 'I', 'O', 'Q', 'Z', 'a', '\u0661', '\uff11']:
            add('0' * position + character + '0' * (7 - position), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + '00123456', 'invalid_format')
        add('00123456' + character, 'invalid_format')
    for value in ['', '1234 5678', '1234-5678', '１２３４５６７８', '١٢٣٤٥٦٧٨', 'LT123456', '0000000?']:
        add(value, 'invalid_format')
    for length in [1, 2, 6, 7, 9, 10, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'dddddddd', 'faker_local_draws': 8,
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
            raise SystemExit('Independent Lithuanian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'LT', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
