#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build BIC lexical expectations using integer-only mulberry32 arithmetic.

The construction subset is four ordinary ASCII letters, selected DE or RO, and
two characters from 0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ. Six local draws are
made. This predicts a library test-data policy, not registration or Swift access.
No PHP class or parser is used and no generated value is sent to a service.
"""
import argparse
import json
from pathlib import Path

MASK = (1 << 32) - 1
ALPHA = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
ALNUM = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'


def words(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        value = ((state ^ (state >> 15)) * (state | 1)) & MASK
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & MASK)) & MASK
        yield (value ^ (value >> 14)) & MASK


def values(seed):
    stream = words(seed)
    prefix = ''.join(ALPHA[next(stream) * len(ALPHA) // (1 << 32)] for _ in range(4))
    suffix = ''.join(ALNUM[next(stream) * len(ALNUM) // (1 << 32)] for _ in range(2))
    return [prefix + country + suffix for country in ['DE', 'RO']]


def render():
    seeds = list(range(2000)) + [-1, -42, (1 << 31) - 1, (1 << 32) - 1,
                                 1 << 32, (1 << 32) + 42, -(1 << 63), (1 << 63) - 1]
    return (json.dumps({'schema_version': 1, 'id': 'global.bic', 'countries': ['DE', 'RO'],
                       'rows': [[seed, *values(seed)] for seed in seeds]}, indent=2) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).with_name('expected.generated.json')
    expected = render()
    if args.check:
        if not target.is_file() or target.read_bytes() != expected:
            raise SystemExit('BIC lexical expectation fixture is missing or stale')
        print('BIC lexical expectations reproduce: 2008 seeds x DE/RO')
    else:
        target.write_bytes(expected)
        print('Wrote independent BIC lexical construction expectations')


if __name__ == '__main__':
    main()
