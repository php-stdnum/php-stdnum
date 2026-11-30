#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent CUSIP expectations from the CGS public 2024 guide pp8-9.

Use explicit character contributions and enumerate the ten complete-number
congruences. Neither PHP, a stdnum implementation nor securities data is read.
PPN-compatible symbol positions come from CGS's 2023 PPN factsheet p1.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = 'https://storage.pardot.com/1012812/1724352321TRtwcVEZ/Inside_the_CGS_Identification_System.pdf'
ALNUM = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
SYMBOLS = '*@#'
# Explicit CGS character conversion; decimal summation differs from the PHP
# validator's arithmetic digit split. Keep full sums (e.g. doubled E=28 ->10).
VALUES = dict(zip('0123456789', range(10))) | {
    'A': 10, 'B': 11, 'C': 12, 'D': 13, 'E': 14, 'F': 15, 'G': 16,
    'H': 17, 'I': 18, 'J': 19, 'K': 20, 'L': 21, 'M': 22, 'N': 23,
    'O': 24, 'P': 25, 'Q': 26, 'R': 27, 'S': 28, 'T': 29, 'U': 30,
    'V': 31, 'W': 32, 'X': 33, 'Y': 34, 'Z': 35, '*': 36, '@': 37, '#': 38,
}
ODD = {c: sum(map(int, str(value))) for c, value in VALUES.items()}
EVEN = {c: sum(map(int, str(2 * value))) for c, value in VALUES.items()}
assert [EVEN[c] for c in 'ENW'] == [10, 10, 10]
assert [ODD[c] for c in 'JS@'] == [10, 10, 10]
assert EVEN['#'] == 13 and EVEN['*'] == 9 and EVEN['@'] == 11
assert ODD['Z'] == 8 and EVEN['Z'] == 7



def whole_total(raw):
    assert len(raw) == 9
    return sum(ODD[c] for c in raw[:8:2]) + sum(EVEN[c] for c in raw[1:8:2]) + int(raw[8])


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
    return complete(''.join(str(next(words) * 10 // (1 << 32)) for _ in range(8)))


def build():
    assert len(ODD) == len(EVEN) == 39
    # Independent published numerical and alphabetic witnesses prove the builder.
    official = ['303075105', '023135106', '008911703', '837649128', '392690QT3']
    assert all(whole_total(raw) % 10 == 0 for raw in official)
    assert whole_total('837649128') == 50 and whole_total('392690QT3') == 50
    assert complete('1E345678') == '1E3456786'  # Defective old EVEN[E]=1 must fail this witness.
    assert complete('83764912') == '837649128' and complete('392690QT') == '392690QT3'
    assert whole_total('837649129') % 10 != 0
    positions = []
    for position in range(8):
        for character in ALNUM + (SYMBOLS if position >= 5 else ''):
            body = list('12345678')
            body[position] = character
            positions.append({'position': position, 'character': character, 'value': complete(''.join(body))})
    controls = [complete('0000000' + str(digit)) for digit in range(10)]
    controls.sort(key=lambda raw: raw[-1])
    assert [raw[-1] for raw in controls] == list('0123456789')
    forbidden_symbols = [complete('12345678'[:position] + char + '12345678'[position+1:])
                         for position in range(5) for char in SYMBOLS]
    # Above construction must preserve the original body width at every position.
    assert all(len(raw) == 9 for raw in forbidden_symbols)
    native = {'schema_version': 1, 'identity': 'global.cusip', 'source': SOURCE,
              'official': official, 'positions': positions, 'controls': controls,
              'legacy': [complete(str(lead) + '0000000') for lead in range(10)]
                        + [complete('00000000'), complete('99999999')],
              'edges': [complete(body) for body in ['00000000', 'ZZZZZZZZ', '00000*@#', 'ZZZZZ#@*']],
              'forbidden_symbol_positions': forbidden_symbols,
              'cins_overlap': ['G0052B105', 'G3165B103']}
    seeds = list(range(64)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 8,
             'qualification': 'Synthetic all-numeric CUSIP structure/control only; no allocation, nonassignment, uniqueness or licensing promise.',
             'rows': [{'seed': seed, 'value': fake(seed)} for seed in seeds]}
    assert {row['value'][-1] for row in faker['rows']} == set('0123456789')
    # Export existing independent witnesses through the established corpus schema.
    corpus = [{'input': raw, 'valid': True, 'note': 'CGS public CUSIP illustration.'}
              for raw in native['official']]
    corpus += [{'input': raw, 'valid': True,
                'note': 'Independent synthetic structural boundary; no assignment claim.'}
               for raw in native['edges']]
    corpus += [{'input': raw, 'valid': False, 'reason': reason}
               for raw, reason in [
                   ('303075104', 'invalid_checksum'), ('30307510', 'invalid_length'),
                   ('3030751055', 'invalid_length'), ('392690qt3', 'invalid_format'),
                   ('303075-10-5', 'invalid_format'), ('303075105 ', 'invalid_format'),
                   (native['forbidden_symbol_positions'][0], 'invalid_format'),
                   ('30307510A', 'invalid_format'),
               ]]
    assert len(corpus) == 17
    return {HERE/'native.generated.json': native, HERE/'faker.generated.json': faker,
            HERE.parent.parent/'Oracle/fixtures/global-cusip.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for target, data in build().items():
        content = (json.dumps(data, indent=2) + '\n').encode()
        if args.check:
            if not target.is_file() or target.read_bytes() != content:
                raise SystemExit('CUSIP expectation fixture missing or stale: ' + str(target))
        else:
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(content)
    print('CUSIP expectations: 5 official; 297 position rows; 10 controls; 12 numeric; 4 edges; 15 forbidden symbol positions; 72 seeds; 17 corpus rows')


if __name__ == '__main__':
    main()
