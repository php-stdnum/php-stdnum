#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent FIGI fixtures from OMG 1.3 §6.1.2 and OpenFIGI examples.

This builder enumerates candidate controls against a whole-code congruence,
using literal single/doubled decimal digit-sum tables. It imports neither the
PHP implementation nor another stdnum library and downloads no instrument data.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
LETTERS = 'BCDFGHJKLMNPQRSTVWXYZ'
ALPHABET = '0123456789' + LETTERS
BANNED = ['BS', 'BM', 'GG', 'GB', 'GH', 'KY', 'VG']
SINGLE = dict(zip(ALPHABET, [0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
                           2, 3, 4, 6, 7, 8, 10, 2, 3, 4, 5, 7,
                           8, 9, 10, 11, 4, 5, 6, 7, 8]))
DOUBLE = dict(zip(ALPHABET, [0, 2, 4, 6, 8, 1, 3, 5, 7, 9,
                           4, 6, 8, 3, 5, 7, 11, 4, 6, 8, 10, 5,
                           7, 9, 11, 13, 8, 10, 12, 14, 7]))
OFFICIAL = ['BBG000BLNQ16', 'NRG92C84SB39', 'KKG000000M81',
            'BBG006FCL7J4', 'KKG000006F26']


def total(raw):
    assert len(raw) == 12
    return (sum(SINGLE[raw[position]] for position in [0, 2, 4, 6, 8, 10])
            + sum(DOUBLE[raw[position]] for position in [1, 3, 5, 7, 9])
            + int(raw[11]))


def complete(body):
    assert len(body) == 11
    candidates = [body + str(digit) for digit in range(10)
                  if total(body + str(digit)) % 10 == 0]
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
    body = 'BBG' + ''.join(ALPHABET[next(words) * 31 // (1 << 32)] for _ in range(8))
    return complete(body)


def build():
    assert len(LETTERS) == 21 and len(ALPHABET) == len(SINGLE) == len(DOUBLE) == 31
    # Public worked examples discriminate both coefficient parity and table values.
    assert total(OFFICIAL[0]) == 40 and total(OFFICIAL[1]) == 80
    for raw in OFFICIAL:
        assert complete(raw[:-1]) == raw
    positions = []
    for position in range(3, 11):
        for character in ALPHABET:
            body = list('BBG000BLNQ1')
            body[position] = character
            positions.append({'position': position, 'character': character,
                              'value': complete(''.join(body))})
    prefixes = [complete(first + second + 'G00000000')
                for first in LETTERS for second in LETTERS
                if first + second not in BANNED]
    controls = [complete('BBG0000000' + str(digit)) for digit in range(10)]
    controls.sort(key=lambda raw: raw[-1])
    assert [raw[-1] for raw in controls] == list('0123456789')
    native = {'schema_version': 1, 'identity': 'global.figi',
              'source': 'https://www.omg.org/spec/FIGI/1.3/PDF',
              'official': OFFICIAL, 'positions': positions, 'prefixes': prefixes,
              'forbidden': [complete(prefix + 'G00000000') for prefix in BANNED],
              'controls': controls,
              'edges': [complete('BBG00000000'), complete('YYGZZZZZZZZ'),
                        complete('ZZG99999999'), complete('KKGYYYYYYYY')]}
    seeds = list(range(48)) + [-1, -42, 2147483648, 4294967295,
                               4294967296, 4294967338, -(1 << 63), (1 << 63) - 1]
    rows = [{'seed': seed, 'value': fake(seed)} for seed in seeds]
    assert {row['value'][-1] for row in rows} == set('0123456789')
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 8,
             'qualification': 'Synthetic BBG shape and control only; no assignment, existence, uniqueness or nonassignment promise.',
             'rows': rows}
    # Re-export source-first witnesses already retained in the native fixtures.
    # This corpus is not a recorded production or external-library verdict.
    corpus = [{'input': raw, 'valid': True,
               'note': 'OMG worked arithmetic or OpenFIGI published example; no current-status claim.'}
              for raw in native['official']]
    corpus += [{'input': raw, 'valid': False, 'reason': 'invalid_format',
                'note': 'Independent correct-control construction with a forbidden OMG prefix.'}
               for raw in native['forbidden']]
    corpus += [{'input': raw, 'valid': True,
                'note': 'Independent synthetic Y-prefix or zero-control boundary; no assignment claim.'}
               for raw in [native['edges'][1], native['controls'][0]]]
    corpus += [{'input': raw, 'valid': False, 'reason': reason}
               for raw, reason in [('BBG000BLNQ10', 'invalid_checksum'),
                                   ('BBG000BLNQ1', 'invalid_length'),
                                   ('bbg000blnq16', 'invalid_format'),
                                   ('BBG000BLNQA6', 'invalid_format')]]
    assert len(corpus) == 18
    return {HERE/'native.generated.json': native, HERE/'faker.generated.json': faker,
            HERE.parent.parent/'Oracle/fixtures/global-figi.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for target, value in build().items():
        content = (json.dumps(value, indent=2) + '\n').encode()
        if args.check:
            if not target.is_file() or target.read_bytes() != content:
                raise SystemExit('FIGI expectations missing or stale: ' + str(target))
        else:
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(content)
    print('FIGI independent expectations: 5 official; 248 body-position; 434 prefixes; 7 forbidden; 10 controls; 4 edges; 56 seeds; 18 corpus rows')


if __name__ == '__main__':
    main()
