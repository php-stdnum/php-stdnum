#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent mainland Chinese ordinary-passport representations, before PHP.

NIA's 2019 issuing-authority handbook specifies historical G+8 decimals,
original electronic E+8 decimals and, from 5 April 2017, E+English letter
(A-Z excluding I/O)+7 decimals. Its 26 October 2026 official response repeats
the latter rule. Other documents, allocations and MRZ controls are separate.
Faker draws one of the 24 permitted letters, then seven decimal digits;
no PHP validation/generation or issued-holder data is imported. See Mainland Chinese ordinary passports.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ'


def words(seed):
    state = seed & UINT32
    for _ in range(8):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic NIA ordinary-passport grammar probe; no allocation or issuance claim'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent mainland Chinese passport expectations')
        cases.setdefault(value, row)

    for prefix in ['G', 'E']:
        base = prefix + '00000000'
        for position in range(1, 9):
            for digit in '0123456789':
                add(base[:position] + digit + base[position + 1:])
        add(prefix + '99999999')
        add(prefix + '00123456')
    for letter in LETTERS:
        add('E' + letter + '0000000')
        add('E' + letter + '9999999')
    for position in range(2, 9):
        for digit in '0123456789':
            add('EA0000000'[:position] + digit + 'EA0000000'[position + 1:])
    for value in ['EA0000001', 'EZ0012345', 'EH0000000', 'EJ0000000', 'EN0000000', 'EP0000000']:
        add(value)
    for letter in 'ABCDFHIJKLMNOPQRSTUVWXYZ0123456789':
        add(letter + '00000000', 'invalid_format')
    for letter in 'IO':
        add('E' + letter + '1234567', 'invalid_format')
    for value in ['GA1234567', 'GE1234567', 'GP1234567', 'EA123456X', 'EE123A567', 'EAA123456']:
        add(value, 'invalid_format')
    for base in ['G12345678', 'E12345678', 'EA1234567']:
        for position in range(9):
            wrong = ['A', 'Z'] if position >= 2 else []
            for character in wrong + ['a', 'z', '\x00', '\u0415', '\u0661', '\uff11']:
                add(base[:position] + character + base[position + 1:], 'invalid_format')
        for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
            add(character + base, 'invalid_format')
            add(base + character, 'invalid_format')
    for value in ['', 'E A1234567', 'EA-1234567', 'ＥＡ１２３４５６７', 'ЕA1234567', 'EA١٢٣٤٥٦٧']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['E1234567', 'E123456789', 'EA123456', 'EA12345678', 'PCHNEA0000001', '000000000000000000']:
        add(value, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'E' + LETTERS[draws[0] * len(LETTERS) // 2**32]
        value += ''.join(str(word * 10 // 2**32) for word in draws[1:])
        anchors.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': '(G[0-9]{8}|E[0-9]{8}|E[A-HJ-NP-Z][0-9]{7})',
            'faker_local_draws': 8, 'faker_subset': '2017 E + one permitted letter + seven decimals; lexical construction only',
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
            raise SystemExit('Independent mainland Chinese passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'CN', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
