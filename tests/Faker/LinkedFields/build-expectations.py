#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent streams for the six component and receiving profiles in Deterministic generation and time."""

import argparse
from datetime import date
import hashlib
import json
from pathlib import Path
import runpy

HERE = Path(__file__).resolve().parent
BASE = runpy.run_path(str(HERE.parent / 'ExtendedGeneration/build-expectations.py'))
RNG = BASE['RNG']
DIGITS = BASE['Digits']
ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
DEFAULT_DAY = BASE['REFERENCE_DAY']

# The qualified source-field positions are defined in Egyptian National Identification Number / Spanish cadastral property reference / Indonesian taxpayer identification number.
# JIB and CUI are projected from their independently specified reference fields.
PROFILES = {
    'ba.vat': BASE['PROFILES']['ba.jib'],
    'eg.national_id': ('30402', BASE['FebruaryDay'](2004), '01', DIGITS(3), '1', DIGITS(1)),
    'es.referencia_catastral': ('13077A018', DIGITS(5, 1, 99999), '0000--'),
    'gt.passport': BASE['PROFILES']['gt.cui'],
    'id.npwp': ('12', DIGITS(7), '072000'),
    'in.gstin': BASE['PROFILES']['in.pan'],
}


def check_character(body):
    # India Compliance v16.11.1 receiver. Independently enumerate the value
    # which makes the full alternating-weight residue vanish.
    values = [ALPHABET.index(ch) for ch in body]
    ordinary = sum(values[::2])
    doubled = sum(v * 2 - (35 if v >= 18 else 0) for v in values[1::2])
    [result] = [ch for i, ch in enumerate(ALPHABET) if (ordinary + doubled + i) % 36 == 0]
    return result


def number(selector, seed, day=DEFAULT_DAY):
    raw = BASE['construct'](PROFILES[selector], seed, day)
    if selector == 'ba.vat':
        return raw[1:]  # UIO 51/12 art. 21(1).
    if selector == 'gt.passport':
        return raw[:9]  # IGM communiqué 4-2024, international field.
    if selector == 'in.gstin':
        body = '22' + raw + '1Z'  # CGST Rule 10 and CAG Figure 2.5.
        return body + check_character(body)
    return raw


def fingerprint(text):
    return hashlib.sha256(text.encode('ascii')).hexdigest()


def reference(selector, profile):
    seeds = [0, 1, 42, -42]
    for position in range(sum(not isinstance(part, str) for part in profile)):
        for first, word in zip(RNG['EXTREMES'], (0, 2**32 - 1), strict=True):
            seed = (first - position * RNG['STEP']) % 2**32
            stream = RNG['words'](seed)
            for _ in range(position):
                next(stream)
            assert next(stream) == word
            seeds.append(seed)
    result = {
        'anchors': [[seed, fingerprint(number(selector, seed))] for seed in seeds],
        'sweep_sha256': fingerprint(''.join(number(selector, seed) + '\n' for seed in range(2000))),
    }
    if selector == 'eg.national_id':
        result['clocks'] = [
            [day.isoformat(), seed, fingerprint(number(selector, seed, day))]
            for day in [date(2004, 2, 1), date(2004, 2, 15), date(2004, 2, 28), date(2004, 2, 29), date(2004, 3, 1)]
            for seed in [42, *RNG['EXTREMES']]
        ]
    return result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    institutional = json.loads((HERE.parents[1] / 'Reality/corpora/in-gstin-issued.json').read_text())['values']
    assert institutional and all(check_character(raw[:-1]) == raw[-1] for raw in institutional)
    output = json.dumps({k: reference(k, v) for k, v in PROFILES.items()}, indent=2) + '\n'
    target = HERE / 'expected.generated.json'
    if args.check:
        if target.read_text() != output:
            raise SystemExit('Linked-field reference vectors differ')
    else:
        target.write_text(output)
