#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent lexical construction expectations without loading PHP code.

The exact integer arithmetic below implements the documented mulberry32 state
transition and inclusive range scaling. It predicts construction policy, never
issuer formation or assignment. No result is queried against an authority.
"""
import argparse
import json
from pathlib import Path

MASK = (1 << 32) - 1
IDS = ['ca.business_number', 'ca.gst_hst', 'ca.itn', 'ca.trust_account_number', 'ca.ttn']


def words(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        value = ((state ^ (state >> 15)) * (state | 1)) & MASK
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & MASK)) & MASK
        yield (value ^ (value >> 14)) & MASK


def values(seed):
    stream = words(seed)
    first, second = next(stream), next(stream)
    bn = f'{1 + (first * 999999999 // (1 << 32)):09d}'
    suffix = f'{second * 10000000 // (1 << 32):07d}'
    return [bn, bn + 'RT0001', '0' + str([8, 9][first * 2 // (1 << 32)]) + suffix,
            f'T{1 + first * 99999999 // (1 << 32):08d}',
            '0' + str([1, 3][first * 2 // (1 << 32)]) + suffix]


def render():
    seeds = list(range(2000)) + [-1, -42, (1 << 31) - 1, (1 << 32) - 1,
                                 1 << 32, (1 << 32) + 42, -(1 << 63), (1 << 63) - 1]
    return (json.dumps({'schema_version': 1, 'ids': IDS,
                        'rows': [[seed, *values(seed)] for seed in seeds]},
                       indent=2, ensure_ascii=True) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).with_name('expected.generated.json')
    expected = render()
    if args.check:
        if not target.is_file() or target.read_bytes() != expected:
            raise SystemExit('Canadian lexical expectation fixture is missing or stale')
        print('Canadian lexical expectations reproduce: 2008 seeds x 5 types')
    else:
        target.write_bytes(expected)
        print('Wrote independent Canadian lexical construction expectations')


if __name__ == '__main__':
    main()
