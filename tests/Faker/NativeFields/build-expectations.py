#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent integer reference for the dated or lexical domains in the per-type identifier references."""

import argparse
import hashlib
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
WORDS = runpy.run_path(str(HERE.parent / 'CaLexical/build-expectations.py'))['words']
STEP = 0x6D2B79F5
SCALE = 1 << 32
# Each variable field is (width, minimum, maximum) in source-defined order.
# A string field is an ordered alphabet from which one character is drawn.
FIN = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'
LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
PROFILES = {
    'ar.dni': ('70', [(6, 0, 999999)]),
    'az.fin': ('', [FIN] * 7),
    'bo.ci': ('', [(6, 100000, 999999)]),
    'ck.rmd': ('', [(5, 0, 99999)]),
    'gd.tin': ('', [(6, 0, 999999)]),
    'hk.hkid': ('', [LETTERS, (6, 0, 999999)]),
    'in.din': ('', [(8, 0, 99999999)]),
    'ng.jtb_tin': ('', [(5, 0, 99999), (5, 0, 99999)]),
    'ng.nin': ('', [(5, 0, 99999), (6, 0, 999999)]),
    'om.vatin': ('OM', [(5, 0, 99999), (5, 0, 99999)]),
    'pe.ce': ('', [(4, 0, 9999), (5, 0, 99999)]),
    'pe.cui': ('', [(8, 0, 99999999)]),
    'pk.cnic': ('12345', [(7, 0, 9999999), (1, 1, 9)]),
    'pk.ntn': ('', [(7, 0, 9999999)]),
    'py.cedula': ('', [(7, 1000000, 9999999)]),
    'us.ptin': ('P', [(8, 1, 99999998)]),
}


def construct(profile, seed):
    prefix, fields = profile
    parts = []
    for word, field in zip(WORDS(seed), fields):
        if isinstance(field, str):
            part = field[word * len(field) // SCALE]
        else:
            width, lower, upper = field
            part = str(lower + word * (upper - lower + 1) // SCALE).zfill(width)
        parts.append(part)
    return prefix + ''.join(parts), parts


def render():
    result = {}
    for selector, profile in PROFILES.items():
        anchors = {}
        for i, field in enumerate(profile[1]):
            if isinstance(field, str):
                endpoints = (field[0], field[-1])
            else:
                width, lower, upper = field
                endpoints = (str(lower).zfill(width), str(upper).zfill(width))
            for base, expected in zip((-STEP, 52078625), endpoints):
                seed = (base - i * STEP) % SCALE
                value, parts = construct(profile, seed)
                assert parts[i] == expected, (selector, i, seed)
                anchors[seed] = value
        for seed in (42, -42):
            anchors[seed] = construct(profile, seed)[0]
        digest = hashlib.sha256()
        for seed in range(2000):
            digest.update((construct(profile, seed)[0] + '\n').encode('ascii'))
        result[selector] = {'anchors': list(map(list, anchors.items())), 'sweep_sha256': digest.hexdigest()}
    return json.dumps({'profiles': result}, indent=2) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    path = HERE / 'expected.generated.json'
    expected = render()
    if args.check:
        if not path.is_file() or path.read_text() != expected:
            raise SystemExit('Native field expectations are missing or stale')
    else:
        path.write_text(expected)
