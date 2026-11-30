#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Russian international-passport lexical vectors, before PHP.

MVD996(2019), Annex9 section16.1.2 and MVD186(2021), Annex12 section2
explicitly encode the complete international passport series+number as nine
digits, separate from the MRZ check digit at position10. Both texts were
acquired from official municipal MFC hosts. Domestic passport formation is
outside scope. Allocation/current exceptions/history are not certified.
The Faker's illustrated62 + seven decimal draws is only LEXICAL_ONLY.
No PHP validator or Faker is imported or executed by this builder.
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

    def add(value, reason=None, origin=None):
        row = {'input': value, 'valid': reason is None, 'reason': reason,
               'origin': origin or 'synthetic source-qualified international series-plus-number decimal envelope; allocation/history unqualified'}
        if value in cases and cases[value]['reason'] != reason:
            raise RuntimeError('Contradictory Russian international passport expectations')
        cases.setdefault(value, row)

    # Source-backed decimal construction; not a government specimen.
    add('621234567', origin='Official MVD996 Annex9 illustrative series62/number1234567; no issued holder')
    for position in range(9):
        for digit in '0123456789':
            add('0' * position + digit + '0' * (8 - position))
    for value in ['123456789', '987654321', '999999999', '001234567', '010101010']:
        add(value)
    for position in range(9):
        for character in ['A', 'I', 'O', 'Q', 'Z', 'a', '\u0661', '\uff11']:
            add('0' * position + character + '0' * (8 - position), 'invalid_format')
    for character in [' ', '\t', '\n', '\r', '\x00', '\x7f', '\u00a0', '\u200b', '-', '.', '/', ',', '<']:
        add(character + '001234567', 'invalid_format')
        add('001234567' + character, 'invalid_format')
    for value in ['', '1234 56789', '1234-56789', '１２３４５６７８９', '١٢٣٤٥٦٧٨٩', 'RU1234567', '00000000?', '62 1234567', '62№1234567', 'RUS-AO-03003']:
        add(value, 'invalid_format')
    for length in [1, 2, 7, 8, 10, 11, 127, 128]:
        add('0' * length, 'invalid_length')
    for value in ['0' * 129, '?' * 129]:
        add(value, 'input_too_large')
    seeds = list(range(24)) + [42, -1, -42, 2**31, UINT32, 2**32, -(2**63), 2**63 - 1]
    faker = []
    for seed in seeds:
        draws = list(words(seed))
        value = '62' + ''.join(str(word * 10 // 2**32) for word in draws)
        faker.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'family': 'ddddddddd', 'faker_local_draws': 7,
            'faker_subset': 'illustrative62 + seven decimal draws; not compulsory or allocated series',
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
            raise SystemExit('Independent Russian international passport expectations drift')
    else:
        target.write_text(rendered)
    print(json.dumps({'country': 'RU', 'cases': len(result['cases']),
                      'positive': sum(row['valid'] for row in result['cases']),
                      'negative': sum(not row['valid'] for row in result['cases']),
                      'faker_anchors': len(result['faker']), 'exact': args.check}))
