#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""CLABE source-first vectors; no PHP, production helper or third-party imports.

Banxico Circular12/2018 Annex4 (DOF2018-09-10), last page, specifies the
17 weighted digits and published complete specimen002180032240946700.
Independent full-code grouped congruences enumerate controls, without using
production's weighted sum/complement implementation. Synthetic means local
shape/control only: never allocated, nonassigned, unique or payment eligible.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
BANXICO = 'https://www.banxico.org.mx/marco-normativo/normativa-emitida-por-el-banco-de-mexico/circular-12-2018/%7BA6023AE0-8135-44ED-04DA-2068117ED5FD%7D.pdf'


def total(raw):
    assert len(raw) == 18 and raw.isascii() and raw.isdigit()
    return (3 * sum(map(int, raw[:17:3])) + 7 * sum(map(int, raw[1:17:3]))
            + sum(map(int, raw[2:17:3])) + int(raw[-1]))


def complete(body):
    assert len(body) == 17 and body.isascii() and body.isdigit()
    choices = [body + str(control) for control in range(10)
               if total(body + str(control)) % 10 == 0]
    assert len(choices) == 1
    return choices[0]


def draws(seed):
    state = seed % (1 << 32)
    for _ in range(17):
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        yield ((value ^ (value >> 14)) % (1 << 32)) * 10 // (1 << 32)


def build():
    official = '002180032240946700'
    assert complete(official[:17]) == official
    # Annex4's worked products reduce to sum50; full weighted products sum200.
    assert total(official) == 200
    controls = [complete('0000000000000000' + str(digit)) for digit in range(10)]
    positional = [complete('0' * position + str(digit) + '0' * (16-position))
                  for position in range(17) for digit in range(10)]
    fields = [complete(str(code).zfill(3) + '00000000000000') for code in range(1000)]
    fields += [complete('000' + str(code).zfill(3) + '00000000000') for code in range(1000)]
    leading = [complete(body) for body in ['0' * 17, '00000000000000001', '00000100000000001', '99999999999999999']]
    assert {raw[-1] for raw in controls} == set('0123456789')
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                                4294967338, -9223372036854775808, 9223372036854775807]
    faker_rows = [{'seed': seed, 'value': complete(''.join(map(str, draws(seed))))} for seed in seeds]
    assert {row['value'][-1] for row in faker_rows} == set('0123456789')
    native = {'schema_version': 1, 'identity': 'mx.clabe',
              'official_examples': [{'value': official, 'source': BANXICO, 'location': 'Annex4,last page,worked CLABE example'}],
              'controls': controls, 'positional': positional, 'fields': fields, 'leading_zero': leading}
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 17,
             'qualification': 'Local synthetic decimal shape and control only; no allocation,nonassignment,uniqueness or payment claim.',
             'rows': faker_rows}
    corpus = [{'input': official, 'valid': True, 'note': 'Banxico Circular12/2018 Annex4 published specimen'}]
    corpus += [{'input': raw, 'valid': True} for raw in controls + leading]
    corpus += [{'input': raw[:-1] + str((int(raw[-1])+1) % 10), 'valid': False,
                'reason': 'invalid_checksum'} for raw in controls]
    corpus += [{'input': raw, 'valid': False, 'reason': 'invalid_format'}
               for raw in ['', ' ', ' 002180032240946700', '002180032240946700 ',
                           '002 180 03224094670 0', '002-180-03224094670-0', 'MX002180032240946700',
                           '０02180032240946700', '٠02180032240946700', '002180032240946700\n']]
    corpus += [{'input': raw, 'valid': False, 'reason': 'invalid_length'}
               for raw in ['0', official[:-1], '0' + official]]
    corpus += [{'input': '0'*129, 'valid': False, 'reason': 'input_too_large'}]
    return {'native.generated.json': native, 'faker.generated.json': faker,
            '../../Oracle/fixtures/mx-clabe.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        target = HERE/name
        encoded = (json.dumps(data, indent=2) + '\n').encode()
        if args.check:
            assert target.is_file() and target.read_bytes() == encoded, 'Independent CLABE fixture drift: ' + name
        else:
            target.write_bytes(encoded)
    print('CLABE:1official;10controls;170positions;2000fieldshapes;2008independent seeds;' + ('exact' if args.check else 'written'))


if __name__ == '__main__':
    main()
