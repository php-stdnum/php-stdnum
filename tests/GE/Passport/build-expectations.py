#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Georgian passport representation probes, before PHP implementation.

Order 1068 (3 April 2025), Annex 1 article 8, supplies 00AA00001 and
two decimal year digits, two Latin series letters and five serial digits.
PRADO GEO-AO-02001 independently describes NNAANNNNN for ordinary 2005 passports.
The tested contract is this shared lexical envelope, not the newer allocation
rules. Reserved series, zero serial, 666 patterns and years are deliberately
not screened. They are acceptance-exposure probes, not issued specimens.

Faker construction is fixed 25AA, a serial digit 1..5 and four digits 0..5,
in that order: 6480 lexical possibilities with no zero serial or digit 6.
It does not certify allocation, a current year or a document generation.
This builder imports neither the PHP validator nor its Faker.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
DIGITS = '0123456789'
LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
BASE = '25AA00001'


def words(seed):
    state = seed & UINT32
    for _ in range(5):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic shared NNAANNNNN lexical-envelope probe; not an issued passport'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Georgian passport expectations')
        cases.setdefault(value, row)

    # Every permitted character is independently exercised in every applicable slot.
    for position in range(9):
        for character in LETTERS if position in [2, 3] else DIGITS:
            add(BASE[:position] + character + BASE[position + 1:])
    for value in ['00AA00000', '00AA00001', '99ZZ99999', '05AB00001',
                  '15BB12345', '25AA12345', '26II00001', '26OO00001',
                  '26QQ00001', '26PD00001', '26PO00001', '26PR00001',
                  '26PT00001', '26PS00001', '26AA66600', '26AA16661',
                  '26AA00666', '26AA00000', '99AA99999']:
        add(value, origin='deliberate unscreened year/series/serial allocation probe within the bounded representation')
    for position in range(9):
        for character in ['a', 'z', '-', '<', '\x00', '\u0661', '\uff11', '\uff21', '\u0410']:
            add(BASE[:position] + character + BASE[position + 1:], 'invalid_format')
        for character in DIGITS if position in [2, 3] else ['A', 'I', 'O', 'Q', 'Z']:
            add(BASE[:position] + character + BASE[position + 1:], 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + BASE, 'invalid_format')
        add(BASE + character, 'invalid_format')
    for value in ['', '25AA 00001', '25AA-00001', '２５ＡＡ００００１',
                  '٢٥AA٠٠٠٠١', '25aa00001', '25AA0000\n', 'GEO-AO-04001',
                  '000000000', 'AA1234567', 'A12345678', '25A000001', '25AAA0001']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 13, 127, 128]:
        add('0' * length, 'invalid_length')
    add(BASE + '0', 'invalid_length', 'appended MRZ control belongs to a separate contract')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        digits = [str(1 + draws[0] * 5 // 2**32)] + [str(word * 6 // 2**32) for word in draws[1:]]
        faker.append({'seed': seed, 'draws_u32': draws, 'value': '25AA' + ''.join(digits)})
    return {'schema_version': 1, 'family': 'shared Georgian NNAANNNNN upper-ASCII lexical envelope',
            'faker_local_draws': 5, 'faker_domain_size': 6480,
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
            raise SystemExit('Independent Georgian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'GE', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
