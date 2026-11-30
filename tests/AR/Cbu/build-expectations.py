#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent CBU vectors from BCRA rules, without PHP or third-party imports.

BCRA SNP Servicios de Pago section1.1 (A8303, effective2025-08-20) defines
7+control and13+control. CIMPRA016 section4 (pp23-24, last modification
2015-02-09) gives right-to-left body weights3,1,7,9. Here controls are found
by enumerating full-block congruences, rather than computing a complement.
A2741 sectionIII1.3.2 p21 supplies the published illustrative complete CBU.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
EXAMPLE_SOURCE = 'https://www.bcra.gob.ar/archivos/Pdfs/comytexord/a2741.pdf'
ARITHMETIC_SOURCE = 'https://www.bcra.gob.ar/archivos/Pdfs/Medios_pago/SNP3016.pdf'


def total(block):
    assert len(block) in (8, 14) and block.isascii() and block.isdigit()
    # Full-code coefficients, grouped from the control on the right:
    # control1, then body3,1,7,9,3,1,7,9,...
    return (int(block[-1]) + 3 * sum(map(int, block[-2::-4]))
            + sum(map(int, block[-3::-4])) + 7 * sum(map(int, block[-4::-4]))
            + 9 * sum(map(int, block[-5::-4])))


def complete(body):
    assert len(body) in (7, 13) and body.isascii() and body.isdigit()
    choices = [body + str(digit) for digit in range(10)
               if total(body + str(digit)) % 10 == 0]
    assert len(choices) == 1
    return choices[0]


def cbu(first, second):
    assert len(first) == 7 and len(second) == 13
    return complete(first) + complete(second)


def draws(seed):
    state = seed % (1 << 32)
    while True:
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        yield (value ^ (value >> 14)) % (1 << 32)


def fake(seed):
    random = draws(seed)
    institution = 1 + next(random) * 999 // (1 << 32)
    digits = ''.join(str(next(random) * 10 // (1 << 32)) for _ in range(17))
    return cbu(str(institution).zfill(3) + digits[:4], digits[4:])


def build():
    official = '0110138202011100377664'
    assert cbu('0110138', '0201110037766') == official
    assert total(official[:8]) == 40 and total(official[8:]) == 180
    assert total('01101383') % 10 != 0 and total('02011100377665') % 10 != 0
    assert complete('0205134291005') == '02051342910056'
    assert total('02051342910056') == 140
    controls = [cbu('001000' + str(digit), '0' * 13) for digit in range(10)]
    controls += [cbu('0010000', '0' * 12 + str(digit)) for digit in range(10)]
    assert {raw[7] for raw in controls} == set('0123456789')
    assert {raw[-1] for raw in controls} == set('0123456789')
    positions = []
    for position in range(20):
        body = list('0010000' + '0' * 13)
        body[position] = str((int(body[position]) + 1) % 10)
        positions.append(cbu(''.join(body[:7]), ''.join(body[7:])))
    edges = [cbu(first, second) for first, second in [
        ('0010000', '0' * 13), ('9999999', '9' * 13), ('0010001', '0000000000001'),
        ('9990000', '9000000000000'), ('0019999', '0000000000000'),
    ]]
    cvu = [cbu('0000000', '0' * 13), cbu('0009999', '0123456789012'),
           cbu('0009999', '9123456789012')]
    native = {'schema_version': 1, 'identity': 'ar.cbu',
              'official_examples': [{'value': official, 'source': EXAMPLE_SOURCE,
                                     'location': 'SectionIII1.3.2,p21,published illustrative CBU'}],
              'official_block_example': {'body': '0205134291005', 'control': '6', 'source': ARITHMETIC_SOURCE},
              'controls': controls, 'positions': positions, 'edges': edges, 'virtual_marker': cvu}
    seeds = list(range(64)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    rows = [{'seed': seed, 'value': fake(seed)} for seed in seeds]
    assert {row['value'][7] for row in rows} == set('0123456789')
    assert {row['value'][-1] for row in rows} == set('0123456789')
    assert all(row['value'][:3] != '000' for row in rows)
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 18,
             'qualification': 'Synthetic shape and two controls only; no allocation, nonassignment, uniqueness or payment claim.',
             'rows': rows}
    corpus = [{'input': official, 'valid': True, 'note': 'BCRA A2741 sectionIII1.3.2 published illustrative CBU'}]
    corpus += [{'input': raw, 'valid': True, 'note': 'Synthetic shape and controls only'} for raw in edges[:2]]
    corpus += [{'input': '0110138302011100377664', 'valid': False, 'reason': 'invalid_checksum'},
               {'input': '0110138202011100377665', 'valid': False, 'reason': 'invalid_checksum'},
               {'input': cvu[1], 'valid': False, 'reason': 'invalid_component', 'note': 'Synthetic virtual-marker form; CVU is a separate identity'},
               {'input': '01101382 02011100377664', 'valid': False, 'reason': 'invalid_format'},
               {'input': official[:-1], 'valid': False, 'reason': 'invalid_length'},
               {'input': '0' + official, 'valid': False, 'reason': 'invalid_length'},
               {'input': '0' * 129, 'valid': False, 'reason': 'input_too_large'}]
    return {'native.generated.json': native, 'faker.generated.json': faker,
            '../../Oracle/fixtures/ar-cbu.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        target = HERE / name
        encoded = (json.dumps(data, indent=2) + '\n').encode()
        if args.check:
            assert target.is_file() and target.read_bytes() == encoded, 'Independent CBU fixture drift: ' + name
        else:
            target.write_bytes(encoded)
    print('CBU:1official;1official block;20controls;20positions;5edges;3virtual markers;72seeds;10corpus;' + ('exact' if args.check else 'written'))


if __name__ == '__main__':
    main()
