#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Norwegian 2020 ordinary-passport lexical subset and seed anchors.

PRADO NOR-AO-06001 names the ordinary 19 October2020 generation with composition
AAANNNNNN. The Norwegian Police 2020 guide supplies ordinary prefix C and allows
the following two positions to be letters/digits. Its published SPECIMEN is
CCC002251. 2026 SPECIMEN CGC001916 witnesses compatibility, not a complete new
allocation grammar. All remaining inputs are synthetic; no holder records.
No PHP validator, PHP Faker or external oracle is called.
"""
import argparse
import json
from pathlib import Path

UINT32 = 2**32 - 1
DIGITS = '0123456789'
ALNUM = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ' + DIGITS


def words(seed):
    state = seed & UINT32
    for _ in range(6):
        state = (state + 0x6D2B79F5) & UINT32
        value = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & UINT32)) & UINT32
        yield (value ^ (value >> 14)) & UINT32


def build():
    cases = {}

    def add(value, reason=None, origin='synthetic qualified 2020 envelope; allocation unqualified'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'origin': origin}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory independent Norwegian expectations')
        cases.setdefault(value, row)

    add('CCC002251', origin='Police 2020 guide page6 published SPECIMEN; never a holder record')
    add('CGC001916', origin='Police 2026 guide page6 published SPECIMEN; compatibility only')
    for char in ALNUM:
        add('C' + char + 'A000000')
        add('CA' + char + '000000')
    for pos in range(6):
        for digit in DIGITS:
            add('CCC' + '0' * pos + digit + '0' * (5-pos))
    for value in ['C00000000', 'C99000000', 'CZZ999999', 'CCC000001']:
        add(value)
    for char in ALNUM.replace('C', ''):
        add(char + 'CC000000', 'invalid_format')
    for prefix in ['KCC', 'FGA', 'FHA', 'FJA', 'FLA', 'FKA']:
        add(prefix + '000000', 'invalid_format')
    for pos in range(3, 9):
        for char in ['A', 'I', 'O', 'Q', 'Z']:
            add('CCC000000'[:pos] + char + 'CCC000000'[pos+1:], 'invalid_format')
    for pos in range(9):
        for char in ['a', '\u0661', '\uff11', ' ', '?', '\x00']:
            add('CCC000000'[:pos] + char + 'CCC000000'[pos+1:], 'invalid_format')
    for char in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(char + 'CCC000000', 'invalid_format')
        add('CCC000000' + char, 'invalid_format')
    for value in ['', 'CCC 000000', 'ＣＣＣ000000', 'CCC００００００', 'CCC٠٠٠٠٠٠']:
        add(value, 'invalid_format')
    for width in [1, 2, 3, 7, 8, 10, 11, 127, 128]:
        add('0' * width, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    anchors = []
    for seed in seeds:
        draws = list(words(seed))
        anchors.append({'seed': seed, 'draws_u32': draws,
                        'value': 'CCC' + ''.join(str(word * 10 // 2**32) for word in draws)})
    return {'schema_version': 1, 'family': 'CRRdddddd', 'width': 9,
            'faker_local_draws': 6, 'cases': list(cases.values()), 'faker': anchors}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    target = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if target.read_text() != rendered:
            raise SystemExit('Independent Norwegian passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'NO', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
