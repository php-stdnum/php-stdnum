#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Montenegrin historical passport envelope, authored before PHP.

Government of Montenegro August 2008 readiness report, Annex 1 p69, explicitly
names the passport number as nine characters combining letters and digits.
The annex is acquired from ESI; the original Ministry report obtained separately
has the body but omits this annex. Upper ASCII is a CORROBORATED representation
policy, not an exhaustive allocation grammar. The reported custom national
check digit has no qualified equation and is deliberately not verified.
The A + eight decimals Faker is a lexical subset, never an allocated-prefix or
national-control claim. All values are synthetic, not holder records/specimens.
This builder imports no PHP validator or Faker.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'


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
               'origin': origin or 'synthetic historical upper-ASCII envelope; national control and allocation unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Montenegrin passport expectations')
        cases.setdefault(value, row)

    # Each character is an acceptance-policy probe, never an issuance assertion.
    for position in range(9):
        for character in ALPHABET:
            add('0' * position + character + '0' * (8 - position))
    for value in ['A00000000', 'A12345678', 'P00000000', '0I0O0Q0Z0',
                  '123456789', '987654321', '999999999', '001234567',
                  'AAAAAAAAA', 'ZZZZZZZZZ', 'AB1234567', 'A0123456Z']:
        add(value)
    for position in range(9):
        for character in ['a', 'z', '-', '<', '\x00', '\u0661', '\uff11', '\uff21']:
            add('0' * position + character + '0' * (8 - position), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + 'A01234567', 'invalid_format')
        add('A01234567' + character, 'invalid_format')
    for value in ['', 'A012 34567', 'A012-34567', '１２３４５６７８９',
                  '١٢٣٤٥٦٧٨٩', 'a01234567', '00000000?', 'A0123456\n']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 13, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'A' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'historical nine-character upper-ASCII alphanumeric envelope',
            'faker_local_draws': 8, 'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Montenegrin passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'ME', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
