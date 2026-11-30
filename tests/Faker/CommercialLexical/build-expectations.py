#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Reproduce lexical domains and mulberry32 sweep digests without loading PHP."""

import argparse
import hashlib
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
WORDS = runpy.run_path(str(HERE.parent / 'CaLexical/build-expectations.py'))['words']
STEP = 0x6D2B79F5
SCALE = 1 << 32
ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
CAGE = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'
# All the component spans below are <= 100,000,000. These two independently
# checked first words hit the bottom and top of every corresponding interval.
LOW_SEED = -STEP
HIGH_SEED = 52078625


def components(identifier, seed):
    stream = WORDS(seed)

    def integer(first, last):
        return first + next(stream) * (last - first + 1) // SCALE

    def digits(width):
        return str(integer(0, 10 ** width - 1)).zfill(width)

    def letter(alphabet=ALPHABET):
        return alphabet[integer(0, len(alphabet) - 1)]

    if identifier == 'au.bsb':
        return [digits(6)]
    if identifier == 'ca.bc_pst':
        return ['PST', digits(8)]
    if identifier == 'ie.cro_company_number':
        return [str(integer(1000, 999999))]
    if identifier == 'in.llpin':
        return [letter(), letter(), letter(), digits(4)]
    if identifier == 'in.udyam':
        return ['UDYAM', letter(), letter(), digits(2), digits(7)]
    if identifier == 'ng.rc':
        return [digits(7)]
    if identifier == 'pl.krs':
        return [digits(5), digits(5)]
    if identifier == 'us.cage':
        return [digits(1), letter(CAGE), letter(CAGE), letter(CAGE), digits(1)]
    if identifier == 'za.enterprise_registration_number':
        return ['2005', digits(6), '06']
    raise ValueError(identifier)


# (component index, minimum text, maximum text) in local draw order. Literal
# components consume no draw. Exact source identities are in Indian Udyam Registration Number / Indian Limited Liability Partnership Identification Number,
# 373, 374, 378–381 and 449.
ENDPOINTS = {
    'au.bsb': [(0, '000000', '999999')],
    'ca.bc_pst': [(1, '00000000', '99999999')],
    'ie.cro_company_number': [(0, '1000', '999999')],
    'in.llpin': [(i, 'A', 'Z') for i in range(3)] + [(3, '0000', '9999')],
    'in.udyam': [(1, 'A', 'Z'), (2, 'A', 'Z'), (3, '00', '99'), (4, '0000000', '9999999')],
    'ng.rc': [(0, '0000000', '9999999')],
    'pl.krs': [(0, '00000', '99999'), (1, '00000', '99999')],
    'us.cage': [(0, '0', '9')] + [(i, '0', 'Z') for i in range(1, 4)] + [(4, '0', '9')],
    'za.enterprise_registration_number': [(1, '000000', '999999')],
}


def render():
    assert next(WORDS(LOW_SEED)) == 0
    assert next(WORDS(HIGH_SEED)) == 4294967275
    rows = {}
    for identifier, fields in ENDPOINTS.items():
        sweep = hashlib.sha256()
        for seed in range(2000):
            sweep.update((''.join(components(identifier, seed)) + '\n').encode())
        boundaries = []
        for draw, (field, low, high) in enumerate(fields):
            for base, endpoint in [(LOW_SEED, low), (HIGH_SEED, high)]:
                seed = (base - draw * STEP) % SCALE
                parts = components(identifier, seed)
                assert parts[field] == endpoint
                boundaries.append([seed, ''.join(parts)])
        rows[identifier] = {'sweep_sha256': sweep.hexdigest(), 'endpoints': boundaries}
    return json.dumps(rows, indent=2) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    fixture = HERE / 'expected.generated.json'
    expected = render()
    if args.check:
        if fixture.read_text() != expected:
            raise SystemExit('Commercial lexical generation expectations differ')
    else:
        fixture.write_text(expected)
