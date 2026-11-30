#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic French numeric TVA expectations without importing PHP.

SIREN uses actual Luhn: in the nine-digit complete string, positions2,4,6,8
from the left double and sum product digits. INSEE names Luhn in section8;
its width-insensitive example XSLT is not transcribed. Numeric TVA arithmetic
is CORROBORATED: (12 + 3*(SIREN modulo97)) modulo97. Mulberry32 range scaling
uses independent integer arithmetic, never a production Faker invocation.
"""
import argparse
import json
from pathlib import Path

DOUBLE = [0, 2, 4, 6, 8, 1, 3, 5, 7, 9]


def luhn_sum(siren):
    return sum(DOUBLE[int(d)] if i % 2 else int(d) for i, d in enumerate(siren))


def complete(body):
    partial = luhn_sum(body + '0')
    siren = body + str((-partial) % 10)
    key = (12 + 3 * (int(siren) % 97)) % 97
    assert luhn_sum(siren) % 10 == 0
    return f'{key:02d}' + siren


def first_word(seed):
    state = ((seed & 0xffffffff) + 0x6D2B79F5) & 0xffffffff
    word = ((state ^ (state >> 15)) * (state | 1)) & 0xffffffff
    word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & 0xffffffff)) & 0xffffffff
    return (word ^ (word >> 14)) & 0xffffffff


def value(seed):
    body = 10000000 + first_word(seed) * 90000000 // (1 << 32)
    return complete(str(body))


def render():
    seeds = list(range(2000)) + [-1, -42, (1 << 31)-1, (1 << 32)-1,
                                1 << 32, (1 << 32)+42, -(1 << 63), (1 << 63)-1]
    residues = {}
    body = 10000000
    while len(residues) < 97:
        raw = complete(str(body))
        residue = int(raw[2:]) % 97
        residues.setdefault(residue, [raw[2:], int(raw[:2]), luhn_sum(raw[2:])])
        body += 1
    result = {'schema_version': 1,
              'rows': [[seed, value(seed)] for seed in seeds],
              'residues': [[r, *residues[r]] for r in range(97)],
              'endpoints': [complete('10000000'), complete('99999999')]}
    return (json.dumps(result, indent=2) + '\n').encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).with_name('faker-vectors.generated.json')
    expected = render()
    if args.check:
        if not target.is_file() or target.read_bytes() != expected:
            raise SystemExit('French numeric TVA expectations missing or stale')
        print('French numeric TVA expectations reproduce: 2008 seeds, 97 residues, 2 endpoints')
    else:
        target.write_bytes(expected)
        print('Wrote independent French numeric TVA expectations')


if __name__ == '__main__':
    main()
