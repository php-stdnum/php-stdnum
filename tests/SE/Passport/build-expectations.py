#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first Swedish passport lexical vectors, independent of PHP validators.

Police announcement 17 November 2021: eight decimal digits become nine
alphanumeric characters on 1 January 2022. Official Police specimens are
59000001 (historical) and XA0000001 (2022). Complete modern issuing positions
and alphabet exclusions are not established; accepted envelope is not allocation.
The Faker samples only the separately illustrated XA + seven-decimal shape.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1


def words(seed):
    state = seed & UINT32
    for _ in range(7):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic lexical envelope; allocation unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Swedish passport expectations')
        cases.setdefault(value, row)

    add('59000001', origin='Police historical passport security-sheet SPECIMEN')
    add('XA0000001', origin='Police January2022 passport security-sheet SPECIMEN')
    for position in range(8):
        for digit in '0123456789':
            add('0' * position + digit + '0' * (7 - position))
    # Acceptance probes deliberately avoid claiming arbitrary strings are issued.
    for position in range(9):
        for character in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            add('0' * position + character + '0' * (8 - position))
    for value in ['12345678', '99999999', '00123456', 'AB1234567', 'AAAAAAAAA', 'ZZZZZZZZZ', '123456789']:
        add(value)
    for position in range(8):
        for character in ['A', 'Z', 'a', '\u0661', '\uff11']:
            add('0' * position + character + '0' * (7 - position), 'invalid_format')
    for position in range(9):
        for character in ['a', 'z', '-', '<', '\x00', '\u0661', '\uff11', '\uff21']:
            add('0' * position + character + '0' * (8 - position), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        for body in ['00123456', 'XA0000001']:
            add(character + body, 'invalid_format')
            add(body + character, 'invalid_format')
    for value in ['', '1234 5678', '1234-5678', 'XA 0000001', 'XA-0000001', 'XA0000001<', 'xa0000001', '１２３４５６７８', '١٢٣٤٥٦٧٨']:
        add(value, 'invalid_format')
    for length in [1, 2, 6, 7, 10, 11, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = 'XA' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'historical eight decimals or modern nine ASCII alphanumerics',
            'faker_local_draws': 7, 'cases': list(cases.values()), 'faker': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Swedish passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'SE', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
