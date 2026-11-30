#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Freeze independent RFB CNPJ expectations, without PHP or comparison libraries.

RFB/SERPRO Manual de Cálculo do DV do CNPJ pp3–4; controls are
selected by modular congruence rather than the production complement formula.
The PRNG implementation uses unsigned32 integer arithmetic independently.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
VALUES = dict(zip(ALPHABET, list(range(10)) + list(range(17, 43))))
MASK = (1 << 32) - 1


def residue(body):
    return sum(VALUES[c] * (2 + i % 8)
               for i, c in enumerate(reversed(body))) % 11


def control(body):
    r = residue(body)
    candidates = [str(c) for c in range(10)
                  if (c == 0 and r in (0, 1))
                  or (c > 0 and (r + c) % 11 == 0)]
    assert len(candidates) == 1
    return candidates[0]


def complete(body):
    first = control(body)
    return body + first + control(body + first)


def row(body):
    value = complete(body)
    return {'body': body, 'value': value,
            'remainders': [residue(body), residue(value[:13])]}


def draws(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        mixed = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed ^= (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & MASK)) & MASK
        yield (mixed ^ (mixed >> 14)) & MASK


def fake(seed, alphanumeric):
    stream = draws(seed)
    if alphanumeric:
        body = chr(65 + ((next(stream) * 26) >> 32))
        body += ''.join(ALPHABET[(next(stream) * 36) >> 32] for _ in range(11))
    else:
        body = ''.join(str((next(stream) * 10) >> 32) for _ in range(12))
        if body == '0' * 12:
            body = '0' * 11 + '1'
    return complete(body)


def products():
    bodies = ['12ABC34501DE', '00000000E08G', '123456780001',
              '000000000001', '000000010000', '999999999999',
              'ZZZZZZZZZZZZ', 'AAAAAAAAAAAA', '00000000000Z',
              'Z00000000000']
    bodies += [c * 12 for c in ALPHABET if c != '0']
    bodies += ['0' * position + c + '0' * (11 - position)
               for position in range(12) for c in ALPHABET[1:]]
    pairs = {}
    for n in range(1, 20000):
        b = f'{n:012d}'
        r = row(b)
        pairs.setdefault(tuple(r['remainders']), b)
        if len(pairs) == 121:
            break
    assert len(pairs) == 121
    bodies += list(pairs.values())
    native = [row(b) for b in dict.fromkeys(bodies)]
    seeds = list(range(64)) + [-1, -42, 2147483647, 4294967295,
                               -(1 << 63), (1 << 63) - 1]
    seeded = [{'seed': seed, 'alphanumeric': domain,
               'value': fake(seed, domain)}
              for domain in (False, True) for seed in seeds]
    return {HERE / 'native.generated.json': native,
            HERE / 'faker.generated.json': seeded}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    # Published independently by RFB/SERPRO, not generated ground truth.
    assert complete('12ABC34501DE') == '12ABC34501DE35'
    assert residue('12ABC34501DE') == 8
    assert residue('12ABC34501DE3') == 6
    assert complete('00000000E08G') == '00000000E08G12'
    assert complete('123456780001') == '12345678000195'
    for path, values in products().items():
        data = (json.dumps(values, ensure_ascii=False, indent=4) + '\n').encode()
        if args.check:
            assert path.read_bytes() == data, f'Generated expectations differ: {path}'
        else:
            path.write_bytes(data)
        print(f'{path.name}: {len(values)} rows')


if __name__ == '__main__':
    main()
