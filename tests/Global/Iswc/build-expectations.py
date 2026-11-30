#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent ISWC equations and one-draw mulberry32 expectations.

No PHP, production validator, helper or Faker is imported. Numeric vectors are
constructed over chosen bodies, except the ISO/RA structural illustration.
The control is found by full-aggregate divisibility rather than PHP's complement.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
MASK = 2**32 - 1


def control(body):
    assert len(body) == 9 and body.isascii() and body.isdecimal()
    products = [int(digit) * (index + 1) for index, digit in enumerate(body)]
    total = 1 + sum(products)
    candidates = [digit for digit in range(10) if (total + digit) % 10 == 0]
    assert len(candidates) == 1
    return str(candidates[0]), products, total


def code(body):
    return 'T' + body + control(body)[0]


def sample(seed):
    state = ((seed & MASK) + 0x6D2B79F5) & MASK
    word = ((state ^ (state >> 15)) * (state | 1)) & MASK
    word = (word ^ ((word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK)) & MASK
    draw = (word ^ (word >> 14)) & MASK
    # Exact rational arithmetic for the inclusive positive domain.
    body = str(1 + draw * 999999999 // 2**32).zfill(9)
    return code(body), draw


def build():
    bodies = ['000000001', '000000002', '000000009', '000000010', '000000099',
              '000000100', '000000999', '000001000', '000999999', '001000000',
              '009999999', '010000000', '099999999', '100000000', '999999998', '999999999']
    residues = []
    for first in range(10):
        body = str(first) + '00000001'
        digit, products, total = control(body)
        residues.append({'body': body, 'value': code(body), 'products': products,
                         'body_sum': sum(products), 'prefix_sum': total, 'control': digit})
    assert sorted(row['control'] for row in residues) == list('0123456789')
    positional = [code('0' * index + str(digit) + '0' * (8-index))
                  for index in range(9) for digit in (1, 3, 7, 9)]
    digit, products, total = control('034524680')
    assert products == [0, 6, 12, 20, 10, 24, 42, 64, 0] and total == 179 and digit == '1'
    native = {
        'schema_version': 1,
        'identity': 'International Standard Musical Work Code',
        'ordinary_prefix': 'T', 'work_range': ['000000001', '999999999'],
        'work_width': 9, 'canonical_width': 11,
        'weights': list(range(1, 10)), 'prefix_contribution': 1,
        'official_examples': [{'value': 'T0345246801', 'printed': 'ISWC T-034.524.680-1',
                               'source': 'https://www.iswc.org/iswc',
                               'status': 'structural_illustration', 'body_sum': 178, 'prefix_sum': 179}],
        'usage_discrepancy': {'printed': 'T-345246800-1', 'value': 'T3452468001',
                              'source': 'https://www.iswc.org/iswc-usage',
                              'expected_control': '3', 'prefix_sum': control('345246800')[2],
                              'corrected_constructed': code('345246800')},
        'controls': residues, 'positional': positional,
        'boundaries': [code(body) for body in bodies],
        'all_zero_arithmetic': code('000000000'),
    }
    seeds = list(range(2000)) + [45196, 297865, -1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    faker = {
        'schema_version': 1, 'algorithm': 'mulberry32', 'local_draws': 1,
        'prefix': 'T', 'work_range': [1, 999999999], 'work_width': 9,
        'policy': 'Local structural sampling, no assignment or nonassignment guarantee.',
        'rows': [{'seed': seed, 'iswc': sample(seed)[0], 'draws_u32': [sample(seed)[1]]}
                 for seed in seeds],
    }
    return {'native.generated.json': native, 'faker.generated.json': faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        encoded = (json.dumps(data, indent=2, ensure_ascii=False) + '\n').encode()
        target = HERE / name
        if args.check:
            if not target.is_file() or target.read_bytes() != encoded:
                raise SystemExit('ISWC independent fixture drift: ' + name)
        else:
            target.write_bytes(encoded)
    print('ISWC: 1 structural illustration, 10 controls, 36 positional vectors, 16 boundaries, '
          '2010 independent one-draw seeds; ' + ('exact' if args.check else 'written'))
