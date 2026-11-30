#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent source-first expectations for Estonia's 16March2026 KG subset.

PPA communication20February2026 ref15.1-1/2-1, English/Estonian versions,
identifies ordinary citizen KG+seven decimal digits and separate seafarer MG.
Only this bounded current family is qualified; no historical exhaustiveness.
All numeric examples here are synthetic lexical probes, not assigned numbers.
No validator, Faker, personal dataset or authority lookup is called.
"""
import argparse
import json
from pathlib import Path

MASK = 2**32 - 1
LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'


def words(seed, count):
    state = seed & MASK
    for _ in range(count):
        state = (state + 0x6D2B79F5) & MASK
        mixed = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed ^= (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & MASK)) & MASK
        yield (mixed ^ (mixed >> 14)) & MASK


def build():
    cases = {}

    def add(value, reason=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Conflicting independent Estonian expectations')
        cases.setdefault(value, row)

    for value in ['KG0000000', 'KG0000001', 'KG1234567', 'KG9999999']:
        add(value)
    base = 'KG0000000'
    for position in range(2, 9):
        for digit in '0123456789':
            add(base[:position] + digit + base[position + 1:])
        add(base[:position] + 'A' + base[position + 1:], 'invalid_format')
    for first in LETTERS:
        add(first + 'G0000000', None if first == 'K' else 'invalid_format')
    for second in LETTERS:
        add('K' + second + '0000000', None if second == 'G' else 'invalid_format')
    for width in (1, 2, 6, 7, 8, 10, 11, 127, 128):
        add('A' * width, 'invalid_length')
    for value in ('', 'kg0000000', 'Kg0000000', 'kG0000000', 'KG٠000000',
                  'KG０000000', 'ＫG0000000', 'КG0000000', 'KĞ0000000',
                  'KG0000000*', 'P<EST' + '<' * 39, 'PP0000000', 'MG0000000',
                  'K0000000', '12345678'):
        reason = 'invalid_length' if value in ('K0000000', '12345678') else 'invalid_format'
        add(value, reason)
    for character in (' ', '-', '.', '/', ',', ':', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b'):
        for value in (character + base, base + character, base[:3] + character + base[3:]):
            add(value, 'invalid_format')
    for value in ('0' * 129, '?' * 129):
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 1 << 31, MASK, 1 << 32, -(1 << 63), (1 << 63) - 1]
    fakers = []
    for seed in seeds:
        draws = list(words(seed, 7))
        value = 'KG' + ''.join(str(draw * 10 // 2**32) for draw in draws)
        fakers.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'KGddddddd',
            'source': 'PPA20February2026 ref15.1-1/2-1; independently compared English/Estonian versions',
            'faker_local_draws': 7, 'faker_policy': 'KG plus seven decimal draws; current lexical subset only',
            'cases': list(cases.values()), 'faker': fakers}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    output = Path(__file__).with_name('expectations.generated.json')
    result = build()
    rendered = json.dumps(result, ensure_ascii=True, indent=2) + '\n'
    if args.check:
        if not output.is_file() or output.read_text() != rendered:
            raise SystemExit('EE independent passport expectation drift')
    else:
        output.write_text(rendered)
    print(json.dumps({'country': 'EE', 'cases': len(result['cases']),
                      'valid': sum(row['valid'] for row in result['cases']),
                      'invalid': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'checked': args.check}))
