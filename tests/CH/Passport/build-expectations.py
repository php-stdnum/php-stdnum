#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Swiss 2022 eight-character envelope, authored before PHP.

The government's 31 October2022 FAQ places the passport number in the first
8 characters of MRZ line2 and distinguishes booklet number. Current fedpol
guidance excludes I/O and explicitly permits 0. Exact ASCII alphanumeric input
is a deliberately broad envelope; allocation and historical X-series are not
claimed. Fixed X+7decimal Faker is an independent synthetic subset choice,
never a claim that all generated numbers are allocated or historically issued.
This builder imports no PHP validator, Faker or third-party passport oracle.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
ALPHABET = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'


def words(seed):
    state = seed & UINT32
    for _ in range(7):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic eight-character no-I/O envelope; allocation unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent Swiss expectations')
        cases.setdefault(value, row)

    # Each permitted character at every position: no invented leading-letter,
    # numeric-tail, X-prefix or national-checksum restriction.
    for position in range(8):
        for char in ALPHABET:
            add('0' * position + char + '0' * (7 - position))
    for value in ['X0000001', 'X1234567', 'S0A00A00', 'ABCDEFGH', 'ZZZZZZZZ', '00000001', '12345678']:
        add(value)
    for position in range(8):
        for char in ['I', 'O', 'i', 'o', 'a', '\u0661', '\uff11', ' ', '?', '\x00']:
            add('0' * position + char + '0' * (7 - position), 'invalid_format')
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(char + 'X0000001', 'invalid_format')
        add('X0000001' + char, 'invalid_format')
    for value in ['', 'X 0000001', 'Ｘ0000001', 'X００００００１', 'X٠٠٠٠٠٠١']:
        add(value, 'invalid_format')
    for width in [1, 2, 3, 6, 7, 9, 10, 11, 127, 128]:
        add('0' * width, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        draws = list(words(seed))
        anchors.append({'seed': seed, 'draws_u32': draws,
                        'value': 'X' + ''.join(str(word * 10 // 2**32) for word in draws)})
    return {'schema_version': 1, 'family': 'RRRRRRRR-excluding-IO', 'width': 8,
            'faker_local_draws': 7, 'cases': list(cases.values()), 'faker': anchors}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Swiss passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'CH', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
