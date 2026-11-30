#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent ISO27729:2024 Section4/AnnexA facts, equations and PRNG fixtures.

No production code, PHP implementation or external-library oracle is imported.
Weighted exhaustive completion and bounded iterative MOD11-2 must agree before
any synthetic vector is written. The only official numeric illustration is the
AnnexA calculation example; no fixture claims ISNI assignment.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
WEIGHTS = [10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]
MASK = 2**32 - 1
SOURCE = 'https://cdn.standards.iteh.ai/samples/87177/3bea4cd1719644159883964978cc57fa/ISO-27729-2024.pdf'


def weighted(body):
    assert len(body) == 15 and body.isascii() and body.isdecimal()
    products = [int(digit) * weight for digit, weight in zip(body, WEIGHTS)]
    candidates = [control for control in range(11) if (sum(products) + control) % 11 == 1]
    assert len(candidates) == 1
    return candidates[0], products


def iterative(body):
    remainder = 0
    for digit in body:
        remainder = ((remainder + int(digit)) * 2) % 11
        assert 0 <= remainder <= 10
    return (12 - remainder) % 11


def code(body):
    control, _ = weighted(body)
    assert control == iterative(body)
    return body + ('X' if control == 10 else str(control))


def sample(seed):
    state = seed & MASK
    body, draws = '', []
    for _ in range(15):
        state = (state + 0x6D2B79F5) & MASK
        word = ((state ^ (state >> 15)) * (state | 1)) & MASK
        word = (word ^ ((word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK)) & MASK
        draw = (word ^ (word >> 14)) & MASK
        draws.append(draw)
        body += str(draw * 10 // 2**32)
    return code(body), draws


def build():
    controls, residues = {}, {}
    for tail in range(100):
        body = str(tail).zfill(15)
        value = code(body)
        control, products = weighted(body)
        row = {'body': body, 'value': value, 'products': products,
               'body_sum': sum(products), 'body_remainder': sum(products) % 11,
               'control': value[-1], 'control_value': control}
        controls.setdefault(control, row)
        residues.setdefault(row['body_remainder'], row)
    assert set(controls) == set(range(11)) and set(residues) == set(range(11))
    positional = [code('0' * position + str(digit) + '0' * (14 - position))
                  for position in range(15) for digit in range(10)]
    bodies = ['0' * 15, '0' * 14 + '1', '0' * 14 + '6', '0' * 14 + '9',
              '0' * 13 + '10', '0' * 13 + '99', '0' * 12 + '100',
              '0' * 11 + '1000', '0' * 10 + '10000', '0' * 9 + '100000',
              '0' * 8 + '1000000', '0' * 7 + '10000000', '0' * 6 + '100000000',
              '1' + '0' * 14, '9' * 14 + '8', '9' * 15]
    official = '1422458635730476'
    check, products = weighted(official[:15])
    assert check == 6 and products == [10, 20, 16, 8, 8, 5, 48, 18, 21, 45, 70, 15, 0, 16, 14]
    assert sum(products) == 314 and 314 + check == 320 and 320 % 11 == 1
    native = {
        'schema_version': 1, 'identity': 'International Standard Name Identifier',
        'standard': 'ISO 27729:2024', 'edition': 2, 'publication_date': '2024-11-11',
        'body_width': 15, 'canonical_width': 16, 'weights': WEIGHTS,
        'check_weight': 1, 'target_remainder': 1,
        'official_examples': [{'value': official, 'printed': 'ISNI 1422 4586 3573 0476',
                               'source': SOURCE, 'status': 'structural_illustration',
                               'body_sum': 314, 'control': 6, 'complete_sum': 320, 'remainder': 1}],
        'controls': [controls[index] for index in range(11)],
        'residuals': [residues[index] for index in range(11)],
        'positional': positional, 'boundaries': [code(body) for body in bodies],
    }
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'local_draws': 15,
             'body_width': 15, 'digit_range': [0, 9],
             'policy': 'Fifteen finite decimal draws and MOD11-2 control; no assignment, reservation or uniqueness promise.',
             'rows': [{'seed': seed, 'isni': sample(seed)[0], 'draws_u32': sample(seed)[1]} for seed in seeds]}
    assert set(row['isni'][-1] for row in faker['rows'][:2000]) == set('0123456789X')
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
                raise SystemExit('ISNI independent fixture drift: ' + name)
        else:
            target.write_bytes(encoded)
    print('ISNI: 1 official calculation illustration; 11 controls/residues; 150 positional; 16 boundaries; 2008 independent 15-draw seeds; ' + ('exact' if args.check else 'written'))
