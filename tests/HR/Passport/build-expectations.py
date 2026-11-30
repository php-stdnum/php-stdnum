#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Croatian ordinary passport lexical vectors, authored before PHP.

PRADO HRV-AO-02001 (2009) and HRV-AO-03001 (2015) identify passport
serial Composition NNNNNNNNN. The issuer MUP independently publishes the
2009 SPECIMEN 007007007. All other inputs are synthetic boundaries; no
assignment, complete allocation or external-oracle verdict is claimed.
This builder imports no PHP validator or Faker.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1


def words(seed):
    state = seed & UINT32
    for _ in range(9):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': origin or 'synthetic source-qualified decimal construction; allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Croatian passport expectations')
        cases.setdefault(value, row)

    # Exercise every decimal at each of the nine positions, retaining zeros.
    add('007007007', origin='MUP published 2009 SPECIMEN; not an issued-holder identifier')
    for position in range(9):
        for digit in '0123456789':
            add('0' * position + digit + '0' * (8 - position))
    for value in ['123456789', '987654321', '999999999', '001234567', '010101010']:
        add(value)
    for position in range(9):
        for character in ['A', 'I', 'O', 'Q', 'Z', 'a', '\u0661', '\uff11']:
            add('0' * position + character + '0' * (8 - position), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + '001234567', 'invalid_format')
        add('001234567' + character, 'invalid_format')
    for value in ['', '1234 56789', '1234-56789', '１２３４５６７８９', '١٢٣٤٥٦٧٨٩', 'HR1234567', '00000000?']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'ddddddddd', 'faker_local_draws': 9,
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
            raise SystemExit('Independent Croatian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'HR', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
