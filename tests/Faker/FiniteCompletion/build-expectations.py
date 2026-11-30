#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Predict native parser completions independently; publish only fixture hashes."""

import argparse
import hashlib
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
WORDS = runpy.run_path(str(HERE.parent / 'CaLexical/build-expectations.py'))['words']
SCALE = 1 << 32
LOW_SEED = -0x6D2B79F5
HIGH_SEED = 394144346


def construct(selector, seed):
    stream = WORDS(seed)
    first = next(stream)
    if selector == 'cy.vat':
        body = f'{first * 100_000_000 // SCALE:08d}'
        # CY VAT records DG TAXUD's TIN transform used by the VAT parser.
        transformed = (1, 0, 5, 7, 9, 13, 15, 17, 19, 21)
        total = sum(transformed[int(d)] for d in body[::2]) + sum(map(int, body[1::2]))
        return body + chr(ord('A') + total % 26)
    if selector == 'mt.vat':
        body = f'{first * 1_000_000 // SCALE:06d}'
        # Try every pair in the approved library range against the full congruence.
        weights = (3, 4, 6, 7, 8, 9, 10, 1)
        matches = [body + f'{pair:02d}' for pair in range(37)
                   if sum(w * int(d) for w, d in zip(weights, body + f'{pair:02d}')) % 37 == 0]
        assert len(matches) == 1
        return matches[0]
    assert selector == 'tr.tckimlik'
    body = str(300_000_000 + first * 100_000_000 // SCALE)
    # Exhaust the 100 ordered pairs using the two terminal predicates, without
    # assuming the direct generator's parity parametrisation or issuer digit ten.
    body_sum = sum(map(int, body))
    matches = [body + f'{pair:02d}' for pair in range(100)
               if pair % 2 == 0 and (body_sum + pair // 10) % 10 == pair % 10]
    assert len(matches) == 5
    return matches[next(stream) * len(matches) // SCALE]


def render():
    assert next(WORDS(LOW_SEED)) == 0 and next(WORDS(HIGH_SEED)) == SCALE - 1
    output = {}
    for selector in ('cy.vat', 'mt.vat', 'tr.tckimlik'):
        sweep = [construct(selector, seed) for seed in range(2000)]
        anchors = {LOW_SEED, HIGH_SEED, -42, 42}
        if selector == 'cy.vat':
            for suffix in 'AZ':
                anchors.add(next(seed for seed, value in enumerate(sweep) if value.endswith(suffix)))
            for prefix in ('12', '6', '9'):
                anchors.add(next(seed for seed, value in enumerate(sweep) if value.startswith(prefix)))
        elif selector == 'mt.vat':
            for suffix in ('00', '36'):
                anchors.add(next(seed for seed, value in enumerate(sweep) if value.endswith(suffix)))
        else:
            for tenth in '0123456789':
                anchors.add(next(seed for seed, value in enumerate(sweep) if value[9] == tenth))
        output[selector] = {
            'anchors': [[seed, hashlib.sha256(construct(selector, seed).encode()).hexdigest()]
                        for seed in sorted(anchors)],
            'sweep_sha256': hashlib.sha256(''.join(s + '\n' for s in sweep).encode()).hexdigest(),
        }
    return json.dumps(output, indent=2) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = HERE / 'expected.generated.json'
    expected = render()
    if args.check:
        if not target.is_file() or target.read_text() != expected:
            raise SystemExit('Independent finite-completion expectations differ.')
    else:
        target.write_text(expected)
