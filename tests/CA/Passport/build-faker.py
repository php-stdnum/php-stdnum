#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Canadian modern structural Faker anchors.

IRCC qnum=1446 names Canadian Passport No. and gives L + six digits + LL since
10 May 2023. One existing Mulberry32 draw per position: letter, six digits,
letter, letter. A-Z is a lexical envelope without an allocation guarantee.
No PHP validator, Faker or external passport library is invoked.
"""
import argparse
import json
from pathlib import Path

MASK = 2**32 - 1


def words(seed):
    state = seed & MASK
    for _ in range(9):
        state = (state + 0x6D2B79F5) & MASK
        value = ((state ^ (state >> 15)) * (state | 1)) & MASK
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & MASK)) & MASK
        yield (value ^ (value >> 14)) & MASK


def build():
    seeds = list(range(24)) + [42, -1, -42, 2**31, 2**32 - 1, 2**32, -(2**63), 2**63 - 1]
    rows = []
    for seed in seeds:
        draws = list(words(seed))
        value = ''.join(chr(65 + word * 26 // 2**32) if position in (0, 7, 8)
                        else str(word * 10 // 2**32) for position, word in enumerate(draws))
        rows.append({'seed': seed, 'draws_u32': draws, 'value': value})
    return {'schema_version': 1, 'local_draws': 9, 'family': 'LddddddLL', 'rows': rows}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    output = Path(__file__).with_name('faker.generated.json')
    expected = json.dumps(build(), indent=2) + '\n'
    if args.check:
        if output.read_text() != expected:
            raise SystemExit('Canadian passport independent Faker expectation drift')
    else:
        output.write_text(expected)
    print('CA passport: 32 independent nine-draw modern-family Faker anchors; ' + ('exact' if args.check else 'written'))
