#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent San Marino ordinary-passport lexical expectations, before PHP.

Decree Delegato12 of4February2014 art8 names ordinary-passport numbering,
seven characters progressive from capital O100001. Actual issuer PDF bytes,
pdftotext -layout and rendered page3 agree on letter O; web-tool extraction
misreads it as zero. This bounded representation is O plus six ASCII digits,
not a complete current/historical allocation grammar. Earlier2004/2006 models
remain incompletely qualified; no2014 minimum is transferred to their values.

Faker construction is literal O and a single inclusive integer draw100001..999999.
The six-digit progression is a lexical output domain; assignment, rollovers,
maximum actually issued value and finite-PRNG reachability are not asserted.
This builder imports neither PHP validation nor PHP generation. See San Marino ordinary passport numbers.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
DIGITS = '0123456789'
BASE = 'O123456'


def first_word(seed):
    state = ((seed & UINT32) + 0x6D2B79F5) & UINT32
    value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
    value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
    return (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic source-backed O6 lexical-envelope probe; not an issued passport'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent San Marino passport expectations')
        cases.setdefault(value, row)

    for position in range(1, 7):
        for digit in DIGITS:
            add(BASE[:position] + digit + BASE[position + 1:])
    for value in ['O000000', 'O000001', 'O010000', 'O099999', 'O100000', 'O100001',
                  'O100002', 'O199999', 'O999999', 'O001234']:
        add(value, origin='synthetic significant-zero or boundary probe; below2014 start accepted lexically, not as an allocation claim')
    for prefix in 'ABCDEFGHIJKLMNPQRSTUVWXYZ0123456789':
        add(prefix + '123456', 'invalid_format')
    for position in range(1, 7):
        for character in 'AIOQZ':
            add(BASE[:position] + character + BASE[position + 1:], 'invalid_format')
    for position in range(7):
        for character in ['a', 'o', '-', '<', '\x00', '\u0661', '\uff11', '\uff2f', '\u039f']:
            add(BASE[:position] + character + BASE[position + 1:], 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + BASE, 'invalid_format')
        add(BASE + character, 'invalid_format')
    for value in ['', 'O 123456', 'O-123456', 'Ｏ１２３４５６', 'Ο123456',
                  'O١٢٣٤٥٦', 'O12345\n', 'SMR-AO-03001', 'D100001', 'S100001', '0100001']:
        add(value, 'invalid_format')
    for length in [1, 2, 5, 6, 8, 9, 127, 128]:
        add('0' * length, 'invalid_length')
    add('O1234567', 'invalid_length', 'appended MRZ control is outside the seven-character national representation')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        draw = first_word(seed)
        serial = 100001 + draw * 899999 // 2**32
        anchors.append({'seed': seed, 'draws_u32': [draw], 'value': 'O' + str(serial)})
    return {'schema_version': 1, 'family': 'capital O plus six ASCII decimals',
            'faker_local_draws': 1, 'faker_interval': [100001, 999999],
            'faker_domain_size': 899999, 'cases': list(cases.values()), 'faker': anchors}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent San Marino passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'SM', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
