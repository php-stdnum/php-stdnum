#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic GR structural Faker vectors with independent integer arithmetic.

No PHP code, stdnum oracle or issuance service is loaded. The control is a
base-two polynomial evaluation using explicit position shifts, independently
of the production left-to-right doubling. A passing vector asserts that
chosen arithmetic, never AADE assignment or registration.
"""
import argparse
import json
from pathlib import Path

MASK = (1 << 32) - 1


def words(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        value = ((state ^ (state >> 15)) * (state | 1)) & MASK
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & MASK)) & MASK
        yield (value ^ (value >> 14)) & MASK


def arithmetic(body):
    total = sum(int(digit) << (8 - position) for position, digit in enumerate(body))
    residue = total % 11
    return [body + str(residue % 10), total, residue]


def value(seed):
    stream = words(seed)
    prefix = 7 + next(stream) * 3 // (1 << 32)
    tail = next(stream) * 10000000 // (1 << 32)
    return arithmetic(str(prefix) + f'{tail:07d}')[0]


def render():
    seeds = list(range(2000)) + [-1, -42, (1 << 31) - 1, (1 << 32) - 1,
                                 1 << 32, (1 << 32) + 42, -(1 << 63), (1 << 63) - 1]
    residues = {}
    for tail in range(100):
        row = arithmetic('7' + f'{tail:07d}')
        residues.setdefault(row[2], row)
    assert sorted(residues) == list(range(11))
    endpoints = [arithmetic(prefix + tail) for prefix in '789' for tail in ['0000000', '9999999']]
    return (json.dumps({'schema_version': 1, 'id': 'gr.vat',
                        'rows': [[seed, value(seed)] for seed in seeds],
                        'residues': [residues[r] for r in range(11)],
                        'endpoints': endpoints}, indent=2) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).with_name('faker-expectations.generated.json')
    expected = render()
    if args.check:
        if not target.is_file() or target.read_bytes() != expected:
            raise SystemExit('Greek structural Faker expectations are missing or stale')
        print('Greek structural Faker expectations reproduce: 2008 seeds, 11 residues, 6 endpoints')
    else:
        target.write_bytes(expected)
        print('Wrote independent Greek structural Faker expectations')


if __name__ == '__main__':
    main()
