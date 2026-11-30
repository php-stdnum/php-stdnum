#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Romanian passport structural vectors and synthetic seed anchors.

DGP Personalizarea documentelor de calatorie, Bucuresti2019, printed17 labels
050000028 as passport-number positions1..9 and its separate MRZ control9 at10.
Microsoft Purview Romania passport number, updated2024-08-19, documents eight
or nine digits without spaces/delimiters and no detector checksum. It is a DLP
representation definition, not issuing law. Exact ASCII input is API policy.
No PHP/JS passport validator, Faker or real-holder dataset is used here.
"""
import argparse
import json
from pathlib import Path

UINT32 = (1 << 32) - 1


def random_words(seed):
    state = seed & UINT32
    for _ in range(9):
        state = (state + 0x6D2B79F5) & UINT32
        mixed = ((state ^ (state >> 15)) * (state | 1)) & UINT32
        mixed ^= (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & UINT32)) & UINT32
        yield (mixed ^ (mixed >> 14)) & UINT32


def build():
    cases = {}

    def append(value, reason=None, source='synthetic lexical boundary; no assignment or authenticity assertion'):
        row = {'input': value, 'valid': reason is None, 'reason': reason, 'source': source}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Conflicting independent grammar expectations')
        cases.setdefault(value, row)

    append('050000028', source='DGP2019 printed17 teaching example; separate MRZ control9 is not included')
    for width in (8, 9):
        for digit in '0123456789':
            append(digit * width)
            for position in range(width):
                append('0' * position + digit + '0' * (width - position - 1))
        append('012345678'[:width])
        for character in ('A', 'a', 'O', 'o', 'I', 'l', '<', '>', '-', '/', '.', ',', ':',
                          ' ', '\t', '\n', '\r', '\x00', '\x7f', '０', '١', '\u00a0', '\u200b'):
            append('0' * (width - 1) + character, 'invalid_format')
    for width in (*range(1, 8), 10, 11, 12, 127, 128):
        append('0' * width, 'invalid_length')
    for value in ('', 'RO050000028', '0500000289 ', ' 050000028', '050000028\n', '0500 0028',
                  '050-000028', '０５０００００２８', '٠٥٠٠٠٠٠٢٨', '0\u200b50000028'):
        append(value, 'invalid_format')
    for value in ('0' * 129, 'x' * 129):
        append(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 1 << 31, UINT32, 1 << 32, -(1 << 63), (1 << 63) - 1]
    fakers = []
    for seed in seeds:
        draws = list(random_words(seed))
        fakers.append({'seed': seed, 'draws_u32': draws,
                       'value': ''.join(str(word * 10 // (1 << 32)) for word in draws)})
    return {'schema_version': 1, 'lexical_widths': [8, 9], 'faker_local_draws': 9,
            'cases': list(cases.values()), 'faker': fakers}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    arguments = parser.parse_args()
    destination = Path(__file__).with_name('expectations.generated.json')
    rendered = json.dumps(build(), ensure_ascii=True, indent=2) + '\n'
    if arguments.check:
        if destination.read_text() != rendered:
            raise SystemExit('Independent Romanian passport expectation drift')
    else:
        destination.write_text(rendered)
    rows = build()
    print(json.dumps({'cases': len(rows['cases']),
                      'valid': sum(row['valid'] for row in rows['cases']),
                      'invalid': sum(not row['valid'] for row in rows['cases']),
                      'faker_anchors': len(rows['faker']), 'exact': arguments.check}))
