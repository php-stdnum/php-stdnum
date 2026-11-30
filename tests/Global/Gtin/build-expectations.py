#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""GS1 26.0 independent numeric expectations; never reads production PHP.

The complete-code sum scans left-to-right with parity relative to the final
undoubled check digit. Control construction searches 0..9 for the unique zero
residue instead of using the production body's right-to-left complement loop.
Faker expectations independently implement the specified mulberry32 uint32 math.
Published numbers remain separate from synthetic bodies and local test samples.
"""
import argparse
import json
from pathlib import Path

WIDTHS = [8, 12, 13, 14]
GENERAL = 'https://ref.gs1.org/standards/genspecs/26.0.0/'
RETAIL = 'https://ref.gs1.org/guidelines/2d-in-retail/1.1.0/'


def weighted(value):
    width = len(value)
    return sum(int(char) * (3 if (width - index) % 2 == 0 else 1)
               for index, char in enumerate(value))


def number(body):
    matches = [body + str(digit) for digit in range(10)
               if weighted(body + str(digit)) % 10 == 0]
    assert len(matches) == 1
    return matches[0]


def words(seed):
    state = seed & 0xffffffff
    while True:
        state = (state + 0x6D2B79F5) & 0xffffffff
        word = ((state ^ (state >> 15)) * (state | 1)) & 0xffffffff
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & 0xffffffff)) & 0xffffffff
        yield (word ^ (word >> 14)) & 0xffffffff


def fake(width, seed):
    stream = words(seed)
    first = str(1 + next(stream) * 8 // (1 << 32)) if width == 14 else ''
    body = first + ''.join(str(next(stream) * 10 // (1 << 32))
                           for _ in range(width - 1 - len(first)))
    return number(body)


def render():
    originals = [
        {'width': 8, 'value': '95200002', 'source_url': RETAIL, 'source_section': '4.3 table4-2', 'purpose': 'illustration'},
        {'width': 12, 'value': '012345000058', 'source_url': RETAIL, 'source_section': '4.3 table4-2', 'purpose': 'illustration'},
        {'width': 13, 'value': '9521101530001', 'source_url': RETAIL, 'source_section': '4.3 table4-2', 'purpose': 'illustration'},
    ]
    padded = ['00000095200002', '00012345000058', '09521101530001']
    official = originals + [dict(width=14, value=value, source_url=RETAIL,
                                 source_section='4.3 table4-2', purpose='zero-filled illustration')
                            for value in padded]
    official += [dict(width=14, value=value, source_url=GENERAL,
                     source_section='2.1.7.2 table2-17 p98', purpose='grouping illustration')
                 for value in ['10614141123459', '80614141123458']]
    for row in official:
        assert number(row['value'][:-1]) == row['value']
    widths = []
    for width in WIDTHS:
        controls = {}
        for suffix in range(100):
            value = number('0' * (width - 3) + f'{suffix:02d}')
            controls.setdefault(int(value[-1]), value)
        assert sorted(controls) == list(range(10))
        positional = []
        for position in range(width - 1):
            for digit in [1, 2, 5, 9]:
                body = '0' * position + str(digit) + '0' * (width - position - 2)
                positional.append({'body': body, 'value': number(body)})
        prefixes = {8: ['000', '099', '200', '299', '952', '977', '999'],
                    12: ['0', '000', '2', '4', '5', '9'],
                    13: ['0000000', '02', '04', '20', '29', '951', '952', '977', '978', '979', '984', '999'],
                    14: ['0', '1', '8', '9']}[width]
        prefix_values = [{'prefix': prefix, 'value': number(prefix + '0' * (width - len(prefix) - 1))}
                         for prefix in prefixes]
        widths.append({'width': width, 'all_zero': '0' * width,
                       'leading_zero': number('0' + ('123456789012'[:width-2])),
                       'controls': [{'digit': digit, 'value': controls[digit]} for digit in range(10)],
                       'positional': positional, 'prefix_values': prefix_values})
    native = {'schema_version': 1, 'widths': WIDTHS, 'official_examples': official,
              'padding_pairs': [{'width': row['width'], 'value': row['value'], 'padded': padded[index]}
                                for index, row in enumerate(originals)],
              'upce': {'text': '01234558', 'gtin12': '012345000058', 'source_url': RETAIL,
                       'source_section': '4.3 table4-2', 'also_passes_eight_digit_control': True},
              'indicator_values': [number(str(i) + '012345678901') for i in range(10)],
              'cases': widths}
    assert weighted(native['upce']['text']) % 10 == 0
    seeds = list(range(2000)) + [-1, -42, (1 << 31)-1, (1 << 32)-1,
                                1 << 32, (1 << 32)+42, -(1 << 63), (1 << 63)-1]
    faker = {'schema_version': 1, 'algorithm': 'mulberry32',
             'cases': [{'width': width, 'local_draws': width-1,
                        'indicator_domain': [1, 8] if width == 14 else None,
                        'rows': [[seed, fake(width, seed)] for seed in seeds]}
                       for width in WIDTHS]}
    return {filename: (json.dumps(data, indent=2) + '\n').encode()
            for filename, data in [('native.generated.json', native), ('faker.generated.json', faker)]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for filename, data in render().items():
        path = Path(__file__).with_name(filename)
        if args.check:
            if not path.is_file() or path.read_bytes() != data:
                raise SystemExit('GS1 independent fixture missing or stale: ' + filename)
        else:
            path.write_bytes(data)
    print('GS1 fixtures: four widths, 8 official examples, 3 padding pairs, 40 controls, 2008 seeds per width')


if __name__ == '__main__':
    main()
