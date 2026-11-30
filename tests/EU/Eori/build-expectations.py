#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build EORI envelope boundaries and independent mulberry32 twelve-draw fixtures.

No PHP package or oracle library is imported. EORI source basis is recorded in
source-vectors.json. GB/XI generation targets only the ordinary12-digit lexical
subset; no checksum, allocation, registration or uniqueness is represented.
"""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parent
MASK = (1 << 32) - 1
EU = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE']


def digits(seed):
    state = seed & MASK
    result = ''
    for _ in range(12):
        state = (state + 0x6D2B79F5) & MASK
        word = ((state ^ (state >> 15)) * (state | 1)) & MASK
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK
        word = (word ^ (word >> 14)) & MASK
        result += str((word * 10) // (1 << 32))
    return result


def fixtures():
    seeds = list(range(2000)) + [-1, -42, 2147483647, 2147483648, 4294967295, 4294967296, 4294967338, 9223372036854775807, -9223372036854775808]
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws_per_value': 12,
             'qualification': 'ordinary GB/XI twelve-digit lexical subset only; no allocation/registration/uniqueness/nonassignment assertion',
             'rows': [{'seed': seed, 'body': digits(seed)} for seed in seeds]}
    rows = []
    for prefix in EU + ['GB', 'XI']:
        for width in range(17):
            reason = None if ((prefix in EU and 1 <= width <= 15) or (prefix in ['GB', 'XI'] and 12 <= width <= 15)) else 'invalid_length'
            rows.append({'input': prefix + '0' * width, 'compact': prefix + '0' * width if reason is None else None, 'reason': reason})
    # The common EORI/TCUIN technical field specifies ASCII graphics. This
    # permissive envelope does not assert complete national formation.
    for prefix in EU:
        for code in range(0x21, 0x7F):
            for width in [1, 15, 16]:
                raw = prefix + chr(code) * width
                reason = None if width <= 15 else 'invalid_length'
                rows.append({'input': raw, 'compact': raw if reason is None else None, 'reason': reason})
    for prefix in ['GB', 'XI']:
        for code in range(0x21, 0x7F):
            raw = prefix + '0' * 11 + chr(code)
            reason = None if 0x30 <= code <= 0x39 else 'invalid_format'
            rows.append({'input': raw, 'compact': raw if reason is None else None, 'reason': reason})
    for a in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        for b in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            prefix = a + b
            if prefix not in EU + ['GB', 'XI']:
                rows.append({'input': prefix + '0', 'compact': None, 'reason': 'invalid_component'})
    return {'faker.generated.json': faker, 'native.generated.json': {'schema_version': 1, 'rows': rows}}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in fixtures().items():
        encoded = json.dumps(data, indent=2, ensure_ascii=False) + '\n'
        path = ROOT / name
        if args.check:
            if path.read_text() != encoded:
                raise SystemExit(f'Fixture drift: {name}')
        else:
            path.write_text(encoded)
        print(f'{name}: {len(data["rows"])} independently built rows')


if __name__ == '__main__':
    main()
