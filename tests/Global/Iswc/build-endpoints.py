#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Supplement exact Faker endpoints after production, preserving pre-code fixtures.

Seeds were discovered independently by a bounded external unsigned-C search and
cross-checked in Python and JavaScript. This builder uses only the independently
frozen Python integer PRNG and full-aggregate control, never PHP production code.
"""
import argparse
import importlib.util
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent


def build():
    spec = importlib.util.spec_from_file_location('independent_iswc_expectations', HERE / 'build-expectations.py')
    independent = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(independent)
    rows = []
    for seed, word, body, expected in [
        (2463401483, 0, '000000001', 'T0000000010'),
        (3543772583, 4294967295, '999999999', 'T9999999994'),
    ]:
        value, actual_word = independent.sample(seed)
        if (value, actual_word) != (expected, word) or value[1:10] != body:
            raise ValueError('Independent endpoint PRNG/output disagreement')
        digit, products, prefix_sum = independent.control(body)
        if (prefix_sum + int(digit)) % 10 != 0:
            raise ValueError('Independent complete endpoint aggregate is not divisible by ten')
        rows.append({'seed': seed, 'first_u32': word, 'body': body, 'control': digit,
                     'iswc': value, 'body_products': products, 'prefix_sum': prefix_sum,
                     'complete_sum': prefix_sum + int(digit)})
    return {'schema_version': 1, 'phase': 'Supplemental regression frozen after production; original pre-code fixtures unchanged.',
            'work_range': [1, 999999999], 'rows': rows}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    encoded = (json.dumps(build(), indent=2) + '\n').encode()
    target = HERE / 'endpoints.generated.json'
    if args.check:
        if not target.is_file() or target.read_bytes() != encoded:
            raise SystemExit('ISWC supplemental exact endpoint fixture drift')
    else:
        target.write_bytes(encoded)
    print('Two independently computed exact ISWC Faker endpoints; supplemental after production')
