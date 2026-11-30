#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Azerbaijani biometric ordinary-passport expectations, before PHP.

President Decree687/2012 AnnexI10.3 names ordinary type PC; 10.5 specifies
the second type letter plus eight Arabic digits as Passport No. The2023
Decree2178 changes safeguards and specimen pages but not those number clauses;
PRADO independently dates the succeeding ordinary model to1July2024.
Historical1998 books are separately unqualified, as are other document classes,
allocations and any separate ICAO MRZ digit. No number is claimed issued.

Faker independently constructs fixed C and eight decimal draws. No PHP
validator or Faker is imported or executed. See Azerbaijani passport numbers.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
BASE = 'C12345678'


def words(seed):
    state = seed & UINT32
    for _ in range(8):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic sourced biometric ordinary C-eight envelope probe; allocation unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent Azerbaijani passport expectations')
        cases.setdefault(value, row)

    for position in range(1, 9):
        for digit in '0123456789':
            add(BASE[:position] + digit + BASE[position + 1:])
    for value in ['C00000000', 'C00000001', 'C99999999', 'C00123456', 'C66666666']:
        add(value)
    for letter in 'ABDEFGHIJKLMNOPQRSTUVWXYZ0123456789':
        add(letter + BASE[1:], 'invalid_format')
    for position in range(9):
        wrong = ['A', 'Z', 'C'] if position else []
        for character in wrong + ['c', 'a', '-', '<', '\x00', '\u0421', '\u0661', '\uff11', '\uff23']:
            add(BASE[:position] + character + BASE[position + 1:], 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + BASE, 'invalid_format')
        add(BASE + character, 'invalid_format')
    for value in ['', 'C 12345678', 'C-12345678', 'Ｃ１２３４５６７８', 'С12345678',
                  'C١٢٣٤٥٦٧٨', 'AZE-AO-01001', 'AZE-AO-02002', 'AZE-AO-03001']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['C1234567', 'C123456789', '0000000000', '0000000000000']:
        add(value, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        draws = list(words(seed))
        anchors.append({'seed': seed, 'draws_u32': draws,
                        'value': 'C' + ''.join(str(word * 10 // 2**32) for word in draws)})
    return {'schema_version': 1, 'family': 'C[0-9]{8}', 'faker_local_draws': 8,
            'faker_subset': 'fixed C and eight independent ASCII decimal draws; lexical construction only',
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
            raise SystemExit('Independent Azerbaijani passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'AZ', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
