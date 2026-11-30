#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build WKN lexical fixtures independently from WM's published formation rules.

No assigned security population, PHP implementation or stdnum oracle is used.
Allocation patterns are used only to constrain the synthetic Faker subset.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ALPHABET = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'
SOURCE = 'https://www.wmdatenservice.com/wp-content/uploads/2022/10/Vergaberegeln_WKN.pdf'


def words(seed):
    state = seed % (1 << 32)
    while True:
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        yield (value ^ (value >> 14)) % (1 << 32)


def synthetic(seed):
    draws = words(seed)
    return str(next(draws) * 10 // (1 << 32)) + ''.join(
        ALPHABET[next(draws) * 34 // (1 << 32)] for _ in range(5))


def build():
    assert len(ALPHABET) == len(set(ALPHABET)) == 34
    assert set(ALPHABET) == set('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ') - set('IO')
    positions = []
    for position in range(6):
        for character in ALPHABET:
            raw = list('A01234')
            raw[position] = character
            positions.append({'position': position, 'character': character, 'value': ''.join(raw)})
    native = {
        'schema_version': 1, 'identity': 'de.wkn', 'source': SOURCE,
        'official_examples': ['PAG911', 'TUAG50', 'ENER6Y', 'LED400', 'BEAU7Y', 'RENK73', 'TKMS00'],
        'positions': positions,
        'legacy': [str(lead) + '00123' for lead in range(10)] + ['000000', '999999'],
        'broad_lexical': ['ABCDEF', 'ZZZZZZ', 'ABCDE0', 'AAAAA9', '0ABCDE', 'A0BCDE'],
    }
    seeds = list(range(64)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    rows = [{'seed': seed, 'value': synthetic(seed)} for seed in seeds]
    assert {row['value'][0] for row in rows} == set('0123456789')
    assert synthetic(42) == synthetic(4294967338)
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 6,
             'qualification': 'SOURCE_CONSTRAINED standard digit-led synthetic subset; no allocation, uniqueness or nonassignment claim.',
             'rows': rows}
    corpus = [{'input': raw, 'valid': True, 'note': 'WM Datenservice public WKN specimen; no instrument lookup.'}
              for raw in native['official_examples']]
    corpus += [{'input': raw, 'valid': True, 'note': 'Independent numeric legacy syntax, not a claimed assignment.'}
               for raw in native['legacy'][-2:]]
    corpus += [{'input': native['broad_lexical'][0], 'valid': True,
                'note': 'Declared broad lexical acceptance; allocation conditions are not inferred (German Wertpapierkennnummer).'}]
    corpus += [{'input': raw, 'valid': False, 'reason': reason,
                'note': 'WM alphabet/width and canonical presentation contract; WKN has no checksum.'}
               for raw, reason in [
                   ('A0I234', 'invalid_format'), ('A0O234', 'invalid_format'),
                   ('pag911', 'invalid_format'), ('PAG91', 'invalid_length'),
                   ('PAG9111', 'invalid_length'), ('PAG911 ', 'invalid_format'),
                   ('PAG-911', 'invalid_format'), ('IO', 'invalid_format'),
               ]]
    assert len(corpus) == 18
    return {HERE/'native.generated.json': native, HERE/'faker.generated.json': faker,
            HERE.parent.parent/'Oracle/fixtures/de-wkn.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for target, data in build().items():
        content = (json.dumps(data, indent=2) + '\n').encode()
        if args.check:
            if not target.is_file() or target.read_bytes() != content:
                raise SystemExit('WKN expectation fixture missing or stale: ' + str(target))
        else:
            target.write_bytes(content)
    print('WKN independent fixtures: 7 WM examples; 204 character positions; 12 numeric legacy; 6 broad lexical; 72 seed rows; 18 corpus rows')


if __name__ == '__main__':
    main()
