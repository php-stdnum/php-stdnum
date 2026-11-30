#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent IČO ADDO controls and ordinary synthetic seeds.

ČSÚ, Připojení AIS editorů ROS k systému základních registrů, §2.1.5 p12;
MF, Katalog datových prvků, 1pol2026, AA0017 p7. No PHP/oracle import.
Native controls are enumerated through the full-code modular equation rather
than a copy of the production complement calculation.
"""

import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parent
MASK = (1 << 32) - 1


def residue(body):
    return sum(int(d) * (i + 2) for i, d in enumerate(reversed(body))) % 11


def controls(body):
    r = residue(body)
    return [str(c) for c in range(10)
            if ((r + c) % 11 == 0 and c not in (0, 1))
            or (c == 0 and r == 1) or (c == 1 and r in (0, 10))]


def draws(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        mixed = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed ^= (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & MASK)) & MASK
        yield (mixed ^ (mixed >> 14)) & MASK


def fake(seed):
    stream = draws(seed)
    body = ''.join(str((next(stream) * 10) >> 32) for _ in range(7))
    return body + controls(body)[0]


def products():
    bodies = ['4711706', '0000000', '9999999', '1234567']
    bodies.extend('0' * i + '1' + '0' * (6 - i) for i in range(7))
    bodies.extend(next(f'{n:07d}' for n in range(100)
                       if residue(f'{n:07d}') == r) for r in range(11))
    native = [{'body': b, 'remainder': residue(b), 'control': controls(b)[0]}
              for b in dict.fromkeys(bodies)]
    seeds = list(range(32)) + [2147483647, 4294967295, -1, -42,
                               -(1 << 63), (1 << 63) - 1]
    seeded = [{'seed': s, 'value': fake(s)} for s in seeds]
    return {ROOT / 'native.generated.json': native,
            ROOT / 'faker.generated.json': seeded}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    assert residue('4711706') == 0 and controls('4711706') == ['1']
    assert controls('0000000') == ['1']
    assert controls('0000005') == ['1']
    assert controls('0000006') == ['0']
    for path, value in products().items():
        data = (json.dumps(value, ensure_ascii=False, indent=4) + '\n').encode()
        if args.check:
            if not path.is_file() or path.read_bytes() != data:
                raise SystemExit(f'Generated expectations differ: {path}')
        else:
            path.write_bytes(data)
    print('2 source-first IČO expectation files match')


if __name__ == '__main__':
    main()
