#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Predict the bounded lexical generators using the independent integer PRNG."""

import argparse
import hashlib
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
WORDS = runpy.run_path(str(HERE.parent / 'CaLexical/build-expectations.py'))['words']
STEP = 0x6D2B79F5
SCALE = 1 << 32
LOW_SEED = -STEP
HIGH_SEED = 52078625

# Constant prefix, decimal draw widths in call order, minimum for the first
# draw. The upper bound for each draw is the largest integer of that width.
PROFILES = {
    'af.tin': ('', [5, 5], 0),
    'ao.nif': ('5', [4, 5], 0),
    'aw.persoonsnummer': ('', [7], 0),
    'bb.tin': ('1', [6, 6], 0),
    'bh.vat': ('20', [7, 6], 0),
    'bz.tin': ('', [6], 0),
    'cr.cpj': ('3101', [6], 0),
    'do.ncf': ('B01', [8], 1),
    'dz.nif': ('', [8, 7], 0),
    'eg.tn': ('', [4, 5], 0),
    'fj.tin': ('29', [8], 0),
    'fo.vn': ('', [6], 0),
    'global.isil': ('KR-01011000000', [3], 1),
    'jm.trn': ('0', [8], 0),
    'li.peid': ('', [7], 1000000),
}


def construct(profile, seed):
    prefix, widths, first_minimum = profile
    words = WORDS(seed)
    parts = []
    for index, width in enumerate(widths):
        minimum = first_minimum if index == 0 else 0
        value = minimum + next(words) * (10 ** width - minimum) // SCALE
        parts.append(str(value).zfill(width))
    return prefix + ''.join(parts), parts


def render():
    assert next(WORDS(LOW_SEED)) == 0
    assert next(WORDS(HIGH_SEED)) == 4294967275
    rows = {}
    for identifier, profile in PROFILES.items():
        prefix, widths, first_minimum = profile
        anchors = {}
        for index, width in enumerate(widths):
            low = first_minimum if index == 0 else 0
            for base, endpoint in ((LOW_SEED, low), (HIGH_SEED, 10 ** width - 1)):
                seed = (base - index * STEP) % SCALE
                value, parts = construct(profile, seed)
                assert parts[index] == str(endpoint).zfill(width)
                anchors[seed] = value
        for seed in (42, -42):
            value, parts = construct(profile, seed)
            assert value.startswith(prefix) and all(int(part) > 0 for part in parts)
            anchors[seed] = value
        digest = hashlib.sha256()
        for seed in range(2000):
            value, _ = construct(profile, seed)
            digest.update((value + '\n').encode('ascii'))
        rows[identifier] = {
            'vectors': [[seed, value] for seed, value in anchors.items()],
            'sweep_sha256': digest.hexdigest(),
        }
    return json.dumps(rows, indent=2) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    fixture = HERE / 'expected.generated.json'
    expected = render()
    if args.check:
        if not fixture.is_file() or fixture.read_text() != expected:
            raise SystemExit('Bounded lexical generation expectations are missing or stale')
    else:
        fixture.write_text(expected)
