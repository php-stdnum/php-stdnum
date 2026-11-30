#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Armenian historical ordinary-passport expectations, before PHP.

Government821/1998 ordinary description names capital Latin A-series and
seven decimal digits; Government636-N/2012 names B-series and seven digits.
The B family's last decimal is an internal ISO/IEC7501-1:1997 control, not an
extra MRZ character. This deliberately FORMAT_ONLY parser does not qualify
that calculation or the series-dependent serial intervals. The 1November2026
generation is separately unqualified: Decree1581-N's public nine-character
description and unpersonalized XXXXX placeholders do not publish its alphabet.

Faker independently chooses the named AA historical series and one inclusive
200001..700000 draw padded to seven decimal places, as Government821 describes.
No PHP validator or Faker is imported or executed. See Armenian passport numbers.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
BASE = 'AA1234567'


def first_word(seed):
    state = ((seed & UINT32) + 0x6D2B79F5) & UINT32
    value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
    value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
    return (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic sourced historical A/B-series lexical-envelope probe; allocation and control unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent Armenian passport expectations')
        cases.setdefault(value, row)

    for first in 'AB':
        for second in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            add(first + second + '0000000')
        for position in range(2, 9):
            for digit in '0123456789':
                text = list(first + BASE[1:])
                text[position] = digit
                add(''.join(text))
        for tail in ['0000000', '0000001', '0200000', '0200001', '0700000', '0700001',
                     '0800000', '0950000', '9999999', '5000000', '5000009', '6666666']:
            add(first + 'A' + tail)
    for value in ['AF0800000', 'AM0950000', 'AN0800000', 'AZ9999999', 'BZ9999999']:
        add(value)
    for digit in '0123456789':
        add('BA000001' + digit, origin='synthetic B-family internal-control omission probe; every final digit accepted lexically')
    for first in 'CDEFGHIJKLMNOPQRSTUVWXYZ0123456789':
        add(first + BASE[1:], 'invalid_format')
    for position in range(9):
        wrong = ['0', '9'] if position == 1 else (['A', 'Z'] if position >= 2 else [])
        for character in wrong + ['a', 'b', '-', '<', '\x00', '\u0391', '\u0410', '\u0661', '\uff11']:
            add(BASE[:position] + character + BASE[position + 1:], 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + BASE, 'invalid_format')
        add(BASE + character, 'invalid_format')
    for value in ['', 'AA 1234567', 'AA-1234567', 'ＡＡ１２３４５６７', 'ΑΑ1234567',
                  'AA١٢٣٤٥٦٧', 'ARM-AO-01001', 'ARM-AO-02001']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['AA123456', 'BA12345678', '0000000000', '0000000000000']:
        add(value, 'invalid_length')
    for value in ['A' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        word = first_word(seed)
        serial = 200001 + word * 500000 // 2**32
        anchors.append({'seed': seed, 'draws_u32': [word], 'value': 'AA' + str(serial).zfill(7)})
    return {'schema_version': 1, 'family': '[AB][A-Z][0-9]{7}', 'faker_local_draws': 1,
            'faker_interval': [200001, 700000], 'faker_domain_size': 500000,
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
            raise SystemExit('Independent Armenian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'AM', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
