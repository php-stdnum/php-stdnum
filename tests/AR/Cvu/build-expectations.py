#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Construct CVU expectations from BCRA section2.3, independently of PHP.

The current consolidated SNP Servicios de Pago section2.3 names the CVU,
000+PSP4+control and 0+customer12+control. Its controls explicitly refer to
CBU; CIMPRA016 section4 gives the right-to-left body weights3,1,7,9.
This builder enumerates full-block congruences, rather than using the
production helper's complement algorithm. No external module is imported.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = 'https://www.bcra.gob.ar/archivos/Pdfs/Texord/t-snp-spd.pdf'


def total(block):
    assert len(block) in (8, 14) and block.isascii() and block.isdigit()
    # Full code including its control: control1, body3,1,7,9 from the right.
    return (int(block[-1]) + 3 * sum(map(int, block[-2::-4]))
            + sum(map(int, block[-3::-4])) + 7 * sum(map(int, block[-4::-4]))
            + 9 * sum(map(int, block[-5::-4])))


def complete(body):
    assert len(body) in (7, 13) and body.isascii() and body.isdigit()
    choices = [body + str(digit) for digit in range(10)
               if total(body + str(digit)) % 10 == 0]
    assert len(choices) == 1
    return choices[0]


def blocks(first, second):
    return complete(first) + complete(second)


def cvu(psp, customer):
    assert len(psp) == 4 and len(customer) == 12
    return blocks('000' + psp, '0' + customer)


def draws(seed):
    state = seed % (1 << 32)
    while True:
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        yield (value ^ (value >> 14)) % (1 << 32)


def fake(seed):
    random = draws(seed)
    digits = ''.join(str(next(random) * 10 // (1 << 32)) for _ in range(16))
    return cvu(digits[:4], digits[4:])


def build():
    # Published CBU arithmetic witnesses qualify the comparator, not CVU issuance.
    assert blocks('0110138', '0201110037766') == '0110138202011100377664'
    assert complete('0205134291005') == '02051342910056'
    assert total('01101383') % 10 != 0 and total('02051342910057') % 10 != 0
    controls = [cvu('000' + str(digit), '0' * 12) for digit in range(10)]
    controls += [cvu('0000', '0' * 11 + str(digit)) for digit in range(10)]
    assert {raw[7] for raw in controls} == set('0123456789')
    assert {raw[21] for raw in controls} == set('0123456789')
    positions = []
    for position in range(16):
        digits = list('0' * 16)
        digits[position] = '1'
        positions.append(cvu(''.join(digits[:4]), ''.join(digits[4:])))
    edges = [cvu(psp, customer) for psp, customer in [
        ('0000', '0' * 12), ('9999', '9' * 12), ('0001', '000000000001'),
        ('1000', '100000000000'), ('0123', '012345678901'),
    ]]
    wrong_marker = []
    for position in range(3):
        for digit in '123456789':
            first = list('0000123')
            first[position] = digit
            wrong_marker.append(blocks(''.join(first), '0012345678901'))
    wrong_reserved = [blocks('0000123', digit + '012345678901') for digit in '123456789']
    native = {'schema_version': 1, 'identity': 'ar.cvu', 'official_examples': [],
              'source': SOURCE, 'controls': controls, 'positions': positions,
              'edges': edges, 'wrong_marker': wrong_marker, 'wrong_reserved': wrong_reserved}
    seeds = list(range(64)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    rows = [{'seed': seed, 'value': fake(seed)} for seed in seeds]
    assert {row['value'][7] for row in rows} == set('0123456789')
    assert {row['value'][21] for row in rows} == set('0123456789')
    assert all(row['value'][:3] == '000' and row['value'][8] == '0' for row in rows)
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 16,
             'qualification': 'Synthetic shape and controls only; no allocation, nonassignment, uniqueness or payment claim.',
             'rows': rows}
    example = edges[4]
    corpus = [{'input': raw, 'valid': True, 'note': 'Independently constructed CVU; not an official or issued specimen.'} for raw in edges]
    corpus += [
        {'input': example[:7] + str((int(example[7]) + 1) % 10) + example[8:], 'valid': False, 'reason': 'invalid_checksum'},
        {'input': example[:21] + str((int(example[21]) + 1) % 10), 'valid': False, 'reason': 'invalid_checksum'},
        {'input': wrong_marker[0], 'valid': False, 'reason': 'invalid_component'},
        {'input': wrong_reserved[0], 'valid': False, 'reason': 'invalid_component'},
        {'input': '0110138202011100377664', 'valid': False, 'reason': 'invalid_component', 'note': 'Published illustrative CBU is a different identifier.'},
        {'input': example[:8] + ' ' + example[8:], 'valid': False, 'reason': 'invalid_format'},
        {'input': example[:-1], 'valid': False, 'reason': 'invalid_length'},
        {'input': '0' + example, 'valid': False, 'reason': 'invalid_length'},
        {'input': '0' * 129, 'valid': False, 'reason': 'input_too_large'},
    ]
    return {'native.generated.json': native, 'faker.generated.json': faker,
            '../../Oracle/fixtures/ar-cvu.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        target = HERE / name
        encoded = (json.dumps(data, indent=2) + '\n').encode()
        if args.check:
            assert target.is_file() and target.read_bytes() == encoded, 'Independent CVU fixture drift: ' + name
        else:
            target.write_bytes(encoded)
    print('CVU:0official;20controls;16positions;5edges;27marker;9reserved;72seeds;14corpus;' + ('exact' if args.check else 'written'))


if __name__ == '__main__':
    main()
