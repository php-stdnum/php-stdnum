#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic SEDOL expectations independently from LSEG v8.9 section 9.

The numerical table is explicit, and the control is chosen by enumerating all
ten possibilities for the complete seven-character weighted congruence. No PHP
implementation, SEDOL database or other stdnum module is used.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = 'https://www.lseg.com/content/dam/lseg/en_us/documents/sedol/sedol-masterfile-service-and-technical-guide.pdf'
VALUES = dict(zip('0123456789', range(10))) | {
    'B': 11, 'C': 12, 'D': 13, 'F': 15, 'G': 16, 'H': 17, 'J': 19,
    'K': 20, 'L': 21, 'M': 22, 'N': 23, 'P': 25, 'Q': 26, 'R': 27,
    'S': 28, 'T': 29, 'V': 31, 'W': 32, 'X': 33, 'Y': 34, 'Z': 35,
}
LETTERS = 'BCDFGHJKLMNPQRSTVWXYZ'
ALPHABET = '0123456789' + LETTERS


def whole_total(raw):
    assert len(raw) == 7
    # Group equal weights independently of the production loop.
    return (VALUES[raw[0]] + VALUES[raw[2]] + VALUES[raw[6]]
            + 3 * (VALUES[raw[1]] + VALUES[raw[4]])
            + 7 * VALUES[raw[3]] + 9 * VALUES[raw[5]])


def complete(body):
    candidates = [body + str(digit) for digit in range(10)
                  if whole_total(body + str(digit)) % 10 == 0]
    assert len(candidates) == 1
    return candidates[0]


def draws(seed):
    state = seed % (1 << 32)
    while True:
        state = (state + 0x6D2B79F5) % (1 << 32)
        word = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        word ^= (word + ((word ^ (word >> 7)) * (word | 61)) % (1 << 32)) % (1 << 32)
        yield (word ^ (word >> 14)) % (1 << 32)


def fake(seed):
    words = draws(seed)
    body = LETTERS[next(words) * len(LETTERS) // (1 << 32)]
    body += ''.join(ALPHABET[next(words) * len(ALPHABET) // (1 << 32)] for _ in range(5))
    return complete(body)


def build():
    assert len(LETTERS) == 21 and len(ALPHABET) == len(VALUES) == 31
    # Published positive, negative and derivation witnesses qualify the oracle.
    assert complete('B1F3M5') == 'B1F3M59' and whole_total('B1F3M59') == 170
    assert whole_total('B1H54P6') == 309 and complete('B1H54P') == 'B1H54P7'
    assert complete('B12345') == 'B123456' and whole_total('B123456') == 100
    positions = []
    for position in range(6):
        for character in LETTERS if position == 0 else ALPHABET:
            body = list('B12345')
            body[position] = character
            value = complete(''.join(body))
            positions.append({'position': position, 'character': character, 'value': value})
    controls = [complete('B0000' + str(digit)) for digit in range(10)]
    controls.sort(key=lambda raw: raw[-1])
    assert [raw[-1] for raw in controls] == list('0123456789')
    legacy = [complete(str(lead) + '01234') for lead in range(10)]
    legacy += [complete('000000'), complete('999999'), complete('000001')]
    native = {'schema_version': 1, 'identity': 'global.sedol', 'source': SOURCE,
              'official_positive': ['B1F3M59', 'B1H54P7', 'B123456'],
              'official_negative': ['B1H54P6'], 'positions': positions,
              'controls': controls, 'legacy': legacy,
              'edges': [complete('B00000'), complete('ZZZZZZ'), complete('BZZZZZ'), complete('Z00000')]}
    seeds = list(range(64)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    rows = [{'seed': seed, 'value': fake(seed)} for seed in seeds]
    assert {row['value'][-1] for row in rows} == set('0123456789')
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 6,
             'qualification': 'Synthetic modern shape and control only; no assignment, uniqueness, unallocated status or licensing promise.',
             'rows': rows}
    corpus = [{'input': raw, 'valid': True, 'note': 'LSEG published arithmetic illustration.'}
              for raw in native['official_positive']]
    corpus += [{'input': 'B1H54P6', 'valid': False, 'reason': 'invalid_checksum',
                'note': 'LSEG published negative checksum illustration.'}]
    corpus += [{'input': raw, 'valid': True, 'note': 'Independent synthetic historical numeric shape; no assignment claim.'}
               for raw in ['0000000', legacy[1], legacy[-2]]]
    corpus += [{'input': raw, 'valid': False, 'reason': reason} for raw, reason in [
        ('B1F3M50', 'invalid_checksum'), ('B1F3M5', 'invalid_length'),
        ('B1F3M599', 'invalid_length'), ('b1f3m59', 'invalid_format'),
        ('B-1H5-4P7', 'invalid_format'), ('B1F3M59 ', 'invalid_format'),
        ('A123456', 'invalid_format'), ('112B456', 'invalid_format'),
        ('B1F3M5X', 'invalid_format'), ('B1F3M５9', 'invalid_format'),
    ]]
    return {HERE/'native.generated.json': native, HERE/'faker.generated.json': faker,
            HERE.parent.parent/'Oracle/fixtures/global-sedol.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for target, data in build().items():
        content = (json.dumps(data, indent=2) + '\n').encode()
        if args.check:
            if not target.is_file() or target.read_bytes() != content:
                raise SystemExit('SEDOL expectation fixture missing or stale: ' + str(target))
        else:
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(content)
    print('SEDOL independent expectations: 3 official positive/1 negative; 176 position rows; 10 controls; 13 legacy; 4 edges; 72 seeds; 17 corpus rows')


if __name__ == '__main__':
    main()
