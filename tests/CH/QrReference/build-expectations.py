#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent SIX QR Reference vectors; no production PHP or oracle imports.

The full matrix is read from SIX IG QR-bill v2.3 Annex B Figure21,p61
and v2.4 Annex B Figure21,p60. All100 entries were visually compared.
These synthetic references make no assignment, uniqueness or payment claim.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SIX23 = 'https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/ig-qr-bill-v2.3-en.pdf'
SIX24 = 'https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/ig-qr-bill-v2.4-en.pdf'
MATRIX = ['0946827135', '9468271350', '4682713509', '6827135094', '8271350946',
          '2713509468', '7135094682', '1350946827', '3509468271', '5094682713']
CONTROLS = '0987654321'


def carry(body):
    state = 0
    for digit in body:
        state = int(MATRIX[state][int(digit)])
    return state


def reference(body):
    assert len(body) == 26 and body.isascii() and body.isdecimal()
    assert body != '0' * 26
    return body + CONTROLS[carry(body)]


def grouped(raw):
    return ' '.join([raw[:2]] + [raw[n:n + 5] for n in range(2, 27, 5)])


def words(seed, count=26):
    state = seed % (1 << 32)
    output = []
    for _ in range(count):
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        output.append((value ^ (value >> 14)) % (1 << 32))
    return output


def build():
    official = [
        {'value': '000008207791225857421286694', 'location': 'v2.3/v2.4 AnnexA,example1,table17'},
        {'value': '210000000003139471430009017', 'location': 'v2.3 AnnexB,p62;v2.4 AnnexB,p61'},
    ]
    for row in official:
        assert reference(row['value'][:-1]) == row['value']
        row['separated'] = grouped(row['value'])
        row['sources'] = [SIX23, SIX24]
    transitions = []
    for state in range(10):
        # Nonzero11 returns to state0; the other first-row cells each reach
        # one distinct carry. This exercises all100 matrix cells publicly.
        prefix = '11' if state == 0 else str(MATRIX[0].index(str(state)))
        for digit in range(10):
            body = (prefix + str(digit)).zfill(26)
            assert carry(body[:-1]) == state
            transitions.append({'carry': state, 'digit': digit, 'next': int(MATRIX[state][digit]),
                                'value': reference(body)})
    controls = {}
    for body in range(1, 1000):
        raw = reference(str(body).zfill(26))
        controls.setdefault(raw[-1], raw)
        if len(controls) == 10:
            break
    assert set(controls) == set('0123456789')
    positional = [reference('0' * pos + str(digit) + '0' * (25 - pos))
                  for pos in range(26) for digit in range(1, 10)]
    native = {'schema_version': 1, 'identity': 'ch.qr_reference', 'official_examples': official,
              'matrix_transitions': transitions, 'controls': [controls[str(n)] for n in range(10)],
              'positional': positional, 'endpoints': [reference('0' * 25 + '1'), reference('9' * 26)]}
    seeds = list(range(256)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                                4294967338, -9223372036854775808, 9223372036854775807]
    rows = []
    for seed in seeds:
        draws = words(seed)
        body = ''.join(str(word * 10 // (1 << 32)) for word in draws)
        if body == '0' * 26:
            body = body[:-1] + '1'
        rows.append({'seed': seed, 'value': reference(body), 'draws_u32': draws})
    assert {row['value'][-1] for row in rows} == set('0123456789')
    assert {row['value'][0] for row in rows} == set('0123456789')
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'body_width': 26,
             'draw_order': '26 decimal draws0..9; allzero body maps final digit to1 without another draw',
             'qualification': 'Synthetic local structure and check only; no issuance, nonassignment or uniqueness guarantee.',
             'rows': rows}
    corpus = []
    for row in official:
        for raw in [row['value'], row['separated']]:
            corpus.append({'input': raw, 'valid': True, 'note': 'SIX published instructional specimen; ' + row['location']})
    for raw in [row['value'] for row in transitions] + list(controls.values()) + positional + native['endpoints']:
        corpus.append({'input': raw, 'valid': True, 'note': 'Independently constructed from SIX Annex B; no existence claim.'})
    for raw in ['', ' ', '18 78583', 'RF18539007547034', '21  00000 00003 13947 14300 09017',
                '21-00000-00003-13947-14300-09017', '２10000000003139471430009017']:
        corpus.append({'input': raw, 'valid': False, 'reason': 'invalid_format'})
    for raw in ['1', '1878583', '0' * 26, '1' * 28]:
        corpus.append({'input': raw, 'valid': False, 'reason': 'invalid_length'})
    for raw in ['0' * 27, '00 00000 00000 00000 00000 00000']:
        corpus.append({'input': raw, 'valid': False, 'reason': 'invalid_component'})
    corpus.append({'input': '210000000003139471430009016', 'valid': False, 'reason': 'invalid_checksum'})
    corpus.append({'input': ' ' * 102 + official[1]['value'], 'valid': False, 'reason': 'input_too_large'})
    assert len(corpus) == 365
    return {'native.generated.json': native, 'faker.generated.json': faker,
            '../../Oracle/fixtures/ch-qrreference.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        encoded = (json.dumps(data, indent=2) + '\n').encode()
        target = HERE / name
        if args.check:
            assert target.is_file() and target.read_bytes() == encoded, 'Independent SIX fixture drift: ' + name
        else:
            target.write_bytes(encoded)
    print('SIX QR Reference:2 official positives,100 matrix transitions,10 controls,234 positional,264 seeds; ' + ('exact' if args.check else 'written'))


if __name__ == '__main__':
    main()
