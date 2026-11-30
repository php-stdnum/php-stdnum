#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first Finnish Business ID controls and seeds; no PHP/oracle import.

Vero VH/6207/00.01.00/2022 v2.0, 1 January 2023, section 1.1;
Government Decree 288/2001 section 3. Position weights are powers of two
modulo eleven, starting with 2 at the rightmost body digit. Candidate controls
are independently enumerated, not obtained from the production implementation.
"""

import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parent
MASK = (1 << 32) - 1


def residue(body):
    return sum(int(digit) * pow(2, position + 1, 11)
               for position, digit in enumerate(reversed(body))) % 11


def controls(body):
    return [str(digit) for digit in range(10) if (residue(body) + digit) % 11 == 0]


def draws(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        mixed = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed ^= (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & MASK)) & MASK
        yield (mixed ^ (mixed >> 14)) & MASK


def fake(seed):
    stream = draws(seed)
    prefix = f'{(next(stream) * 1_000_000) >> 32:06d}'
    candidates = [prefix + str(last) + check
                  for last in range(10) for check in controls(prefix + str(last))]
    return candidates[(next(stream) * len(candidates)) >> 32]


def products():
    bodies = ['0000000', '1000000', '0100000', '0010000', '0001000',
              '0000100', '0000010', '0000001', '1234567', '9999999']
    # One frozen representative of every possible weighted remainder.
    for required in range(11):
        bodies.append(next(f'{number:07d}' for number in range(100)
                           if residue(f'{number:07d}') == required))
    native = [{'body': body, 'remainder': residue(body), 'controls': controls(body)}
              for body in dict.fromkeys(bodies)]
    seeds = list(range(128)) + [2147483647, 4294967295, -1, -42,
                               -(1 << 63), (1 << 63) - 1]
    seeded = [{'seed': seed, 'value': fake(seed)} for seed in seeds]
    oracle = [{'input': '1234567-1', 'valid': True,
               'note': 'PRH published illustrative Business ID, updated12May2023; not an issued-entity claim.'},
              {'input': '1234567-8', 'valid': False, 'reason': 'invalid_checksum',
               'note': 'YTJ lexical format illustration is not a positive control example: body weighted remainder10 requires1 under Vero section1.1.'}]
    for row in native:
        for check in range(10):
            valid = str(check) in row['controls']
            entry = {'input': row['body'] + str(check), 'valid': valid,
                     'note': 'Independent algorithm construction from Vero section1.1; no assignment or external-oracle execution claim.'}
            if not valid:
                entry['reason'] = 'invalid_checksum'
            oracle.append(entry)
    oracle.extend([
        {'input': 'FI12345671', 'valid': False, 'reason': 'invalid_format',
         'note': 'VAT-prefixed identity belongs to FI Vat, not bare Business ID.'},
        {'input': '1234567', 'valid': False, 'reason': 'invalid_length',
         'note': 'Seven bare digits are not the fixed eight-character canonical Business ID; no automatic zero padding.'},
        {'input': '1234567 1', 'valid': False, 'reason': 'invalid_format',
         'note': 'Internal spaces are not a supported current printed/canonical form.'},
    ])
    return {ROOT / 'native.generated.json': native,
            ROOT / 'faker.generated.json': seeded,
            ROOT.parent.parent / 'Oracle/fixtures/fi-ytunnus.json': oracle}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    assert [pow(2, position, 11) for position in range(7, 0, -1)] == [7, 9, 10, 5, 8, 4, 2]
    assert residue('1234567') == 10 and controls('1234567') == ['1']
    # Finite-state count of the mathematical body domain, not an issued census.
    counts = [1] + [0] * 10
    for _ in range(7):
        following = [0] * 11
        for previous, count in enumerate(counts):
            for digit in range(10):
                following[((previous + digit) * 2) % 11] += count
        counts = following
    assert sum(counts) - counts[1] == 9_090_909
    files = products()
    for path, value in files.items():
        data = (json.dumps(value, ensure_ascii=False, indent=4) + '\n').encode()
        if args.check:
            if not path.is_file() or path.read_bytes() != data:
                raise SystemExit(f'Generated expectations differ: {path}')
        else:
            path.write_bytes(data)
    print(f'{len(files)} source-first Finnish Business ID expectation files match')


if __name__ == '__main__':
    main()
