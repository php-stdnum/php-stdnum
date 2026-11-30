#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Japanese passport grammar and seed anchors.

Saitama2026-10-14 and Kanagawa2026-07-24 identify Passport No. as two English
letters followed by seven digits. Kanagawa's pre/post2025 illustrations show
XS1234567 and ZZ1000001. No allocation or class is inferred from either prefix.
No PHP/JS passport code, government lookup or real-holder data is used.
"""
import argparse
import json
from pathlib import Path

WIDTH = 9
DIGITS = 7
ILLUSTRATIONS = ['ZZ1000001', 'XS1234567', 'XX0000000']
UINT32 = 2**32 - 1


def random_words(seed):
    state = seed & UINT32
    for _ in range(WIDTH):
        state = (state + 0x6D2B79F5) & UINT32
        mixed = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        mixed ^= (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & UINT32)) & UINT32
        yield (mixed ^ (mixed >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='independent lexical construction; allocation unknown'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Conflicting independent passport expectations')
        cases.setdefault(value, row)

    for value in ILLUSTRATIONS:
        add(value, origin='official prefectural teaching illustration; no holder data retained')
    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        add(letter + 'A' + '0' * DIGITS)
        add('A' + letter + '0' * DIGITS)
    for digit in '0123456789':
        add('AZ' + digit * DIGITS)
        for position in range(DIGITS):
            add('AZ' + '0' * position + digit + '0' * (DIGITS - position - 1))
    for value in ['IO' + '0' * DIGITS, 'OI' + '9' * DIGITS, 'ZZ' + '0' * DIGITS]:
        add(value)
    base = 'AZ' + '0' * DIGITS
    for position in range(WIDTH):
        add(base[:position] + ('1' if position < 2 else 'A') + base[position + 1:], 'invalid_format')
        add(base[:position] + ('a' if position < 2 else '\u0661') + base[position + 1:], 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + base, 'invalid_format')
        add(base + character, 'invalid_format')
    for value in ['', 'az' + '0' * DIGITS, 'ＡＺ' + '0' * DIGITS,
                  'AZ' + '０' * DIGITS, 'AZ' + '١' * DIGITS,
                  'A Z' + '0' * DIGITS, 'AZ-' + '0' * DIGITS]:
        add(value, 'invalid_format')
    for width in list(range(1, WIDTH)) + [WIDTH + 1, WIDTH + 2, 127, 128]:
        add('0' * width, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        draws = list(random_words(seed))
        value = ''.join(chr(65 + word * 26 // 2**32) if position < 2
                        else str(word * 10 // 2**32) for position, word in enumerate(draws))
        anchors.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'LLddddddd', 'width': WIDTH,
            'faker_local_draws': WIDTH, 'cases': list(cases.values()), 'faker': anchors}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    output = Path(__file__).with_name('expectations.generated.json')
    expected = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if output.read_text() != expected:
            raise SystemExit('Independent JP passport expectation drift')
    else:
        output.write_text(expected)
    print(json.dumps({'country': 'JP', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
