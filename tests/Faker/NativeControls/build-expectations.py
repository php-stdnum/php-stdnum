#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent vectors for the sixteen source-scoped construction profiles."""
import argparse
import hashlib
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
REFERENCE = runpy.run_path(str(HERE.parent / 'BoundedArithmetic/build-expectations.py'))
SEEDS = REFERENCE['SEEDS']
WORDS = REFERENCE['WORDS']
integer = REFERENCE['integer']
weighted = REFERENCE['weighted']
luhn = REFERENCE['luhn']


def serial(stream, width, minimum=0, maximum=None):
    upper = 10 ** width - 1 if maximum is None else maximum
    return str(integer(stream, minimum, upper)).zfill(width)


def austrian(stream):
    # The 999-prefix BMF fallback references lie outside this serial subset.
    return luhn('93' + serial(stream, 6, 0, 899999))


def pnf(stream):
    body = serial(stream, 9)
    return body + str(weighted(body, (21, 19, 17, 13, 11, 9, 7, 3, 1)) % 10)


def phn(stream):
    stem = serial(stream, 7)
    # PCR: select the first of zero and one which has a decimal PCR control.
    for last in '01':
        body = stem + last
        residue = weighted(body, (2, 4, 8, 5, 10, 9, 7, 3)) % 11
        if 11 - residue < 10:
            return '9' + body + str(11 - residue)
    raise AssertionError('unit weight 3 moves both inadmissible residues into range')


def chile(stream):
    body = serial(stream, 8, 10000000, 19999999)
    remainder = sum(int(c) * (2 + i % 6) for i, c in enumerate(reversed(body))) % 11
    return body + ('K' if remainder == 1 else str((11 - remainder) % 11))


def dimex(stream):
    body = '1840' + serial(stream, 6, 1)
    return body + str(weighted(body, (7, 3, 1, 7, 3, 1, 7, 3, 1, 7)) % 37).zfill(2)


def crib(stream):
    body = '17' + serial(stream, 5) + serial(stream, 1, 1)
    residue = weighted(body, range(9, 1, -1)) % 11
    return body + str(0 if residue == 10 else residue)


def spi(stream):
    body = serial(stream, 1, 0, 3) + serial(stream, 9)
    return body + str(int(body) % 511).zfill(3)


def upn(stream):
    body = '8012000' + serial(stream, 2, 0, 25) + serial(stream, 3, 1)
    return 'ABCDEFGHJKLMNPQRTUVWXYZ'[weighted(body, range(2, 14)) % 23] + body


def education(stream):
    stem = serial(stream, 7)
    for last in '03':
        body = stem + last
        r = weighted(body, range(9, 1, -1)) % 11
        if r >= 5:
            return body + str(r - 5)
    raise AssertionError('3 times the final body weight maps 0..4 into 6..10')


def uruguay(stream):
    body = serial(stream, 7, 1000000)
    return body + str((-weighted(body, (2, 9, 8, 7, 6, 3, 4))) % 10)


def costa_rica_civil(stream):
    return '1' + serial(stream, 4, 1) + serial(stream, 4, 1)


PROFILES = {
    'at.tin': austrian, 'bg.pnf': pnf, 'ca.bc_phn': phn, 'cl.rut': chile,
    'cr.dimex': dimex, 'cw.crib': crib, 'fr.nif': spi, 'gb.upn': upn,
    'il.idnr': lambda stream: luhn(serial(stream, 8)), 'nl.onderwijsnummer': education,
    'uy.cedula': uruguay, 'az.voen': lambda stream: serial(stream, 9, 1),
    'cr.cpf': costa_rica_civil, 'cr.passport': costa_rica_civil,
    'ec.ruc': lambda stream: '179' + serial(stream, 7, 1000000) + '001',
    'ge.nid': lambda stream: '01001' + serial(stream, 6, 1),
}


def build():
    rows = {}
    for selector, construct in PROFILES.items():
        values = [construct(WORDS(seed)) for seed in SEEDS]
        indices = [0, 1, 2, 3, 42, *range(len(SEEDS) - 6, len(SEEDS))]
        rows[selector] = {
            'anchors': [[SEEDS[i], values[i]] for i in indices],
            'sha256': hashlib.sha256(''.join(value + '\n' for value in values).encode()).hexdigest()
        }
    return json.dumps({'additional_seeds': SEEDS[2000:], 'rows': rows}, indent=4) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    expected = build()
    target = HERE / 'expected.generated.json'
    if args.check:
        if expected != target.read_text():
            raise SystemExit('Source-scoped Faker reference mismatch')
    else:
        target.write_text(expected)
