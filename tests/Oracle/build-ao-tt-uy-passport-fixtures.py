#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Reproduce the source-derived passport fixtures and decimal Faker anchors in Angolan ordinary passport number / Trinidad and Tobago ordinary passport number / Uruguayan ordinary passport booklet number."""

import argparse
import json
from pathlib import Path

# Positive group, incompatible widths, incompatible positions, and prefixes
# used for one-position substitutions. Only the published specimen examples
# and consular illustrations represent official examples; all other inputs are synthetic.
FAMILIES = {
    'ao': {
        'source_reference': 'docs/reference/ao.md#ao-passport-provenance', 'series': 'N', 'width': 7, 'sample': 'N0000001',
        'positive': ['N0000000', 'N0000001', 'A0000000', 'Z9999999', 'AA0000000',
                     'AZ9999999', 'ZA0000000', 'ZZ9999999', 'II0101010', 'OO9090909'],
        'length': ['A000000', 'AA00000000', 'AAA1234567'],
        'format': ['00000000', '000000000', 'N000000X', 'NA000000', 'A0A000000',
                   '00A00000', 'N00000000', '0N000000', 'AAAA00000', 'A000000A0'],
        'decimal_families': [('N', 7), ('QA', 7)],
    },
    'tt': {
        'source_reference': 'docs/reference/tt.md#tt-passport-provenance', 'series': 'TA', 'width': 6, 'sample': 'TA000001',
        'positive': ['123456', '000000', '999999', 'T456789', 'B456789', 'T1234567',
                     'B1234567', 'Z000000', 'A9999999', 'TA123456', 'TB987654',
                     'TC456789', 'BA000001', 'AA000000', 'ZZ999999'],
        'length': ['12345', 'T0000', 'TA1234567', 'AAA123456', '000000000'],
        'format': ['1234567', '12345678', 'T00000', 'TA00000', 'TT1234', '12345T',
                   '0A00000', 'A10000A0', 'AAA00000'],
        'decimal_families': [('', 6), ('B', 6), ('T', 7), ('TC', 6)],
    },
    'uy': {
        'source_reference': 'docs/reference/uy.md#uy-passport-provenance', 'series': 'D', 'width': 6, 'sample': 'D000001',
        'positive': ['D811224', 'D000000', 'D000001', 'A000000', 'Z999999', 'I010101', 'O909090'],
        'length': ['D12345', 'D1234567', 'PPD123456', '00000000'],
        'format': ['0000000', 'AA12345', '0D12345', 'D12345A', 'A1A4567'],
        'decimal_families': [('D', 6)],
    },
}


def cases(country, family):
    positive = list(family['positive'])
    invalid = list(family['format'])
    for prefix, width in family['decimal_families']:
        for position in range(width):
            before = prefix + '0' * position
            after = '0' * (width - position - 1)
            positive.append(before + '9' + after)
            invalid.append(before + 'X' + after)
    if country == 'tt':
        # Substituting X for the first of seven digits creates a two-letter MRP form.
        invalid.remove('TX000000')
        positive.append('TX000000')

    sample = family['sample']
    invalid.extend(['', sample.lower(), sample + ' ', ' ' + sample, sample + '\n'])
    invalid.extend(sample[:-1] + symbol for symbol in ('<', '-', '/', '０', '٠', '\0'))
    rows = {}
    groups = [(positive, None), (family['length'] + ['0' * 128], 'invalid_length'),
              (invalid, 'invalid_format')]
    for inputs, reason in groups:
        for value in inputs:
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=family['source_reference'])
            if rows.setdefault(value, row) != row:
                raise ValueError(f'{country}: contradictory adjudication')
    return list(rows.values())


def faker_anchor(series, width, seed):
    # Independent mulberry32 reference. Each 32-bit word supplies one decimal position.
    mask = 2**32 - 1
    state = seed & mask
    digits = []
    for _ in range(width):
        state = (state + 0x6D2B79F5) & mask
        word = ((state ^ (state >> 15)) * (state | 1)) & mask
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & mask)) & mask
        digits.append(str(((word ^ (word >> 14)) & mask) * 10 // 2**32))
    return series + ''.join(digits)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    action = parser.add_mutually_exclusive_group()
    action.add_argument('--check', action='store_true', help='verify the frozen fixture files (default)')
    action.add_argument('--write', action='store_true', help='write source-derived cases, preserving measured oracle results')
    args = parser.parse_args()
    for country, family in FAMILIES.items():
        path = Path(__file__).with_name('fixtures') / f'{country}-passport.json'
        previous = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        expected = cases(country, family)
        for row in expected:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        encoded = json.dumps(expected, indent=4, ensure_ascii=False) + '\n'
        if args.write:
            path.write_text(encoded)
        elif not path.exists() or path.read_text() != encoded:
            raise SystemExit(f'Fixture drift: {path}')
        seeds = (0, 1, 42, -1, 987654321)
        anchors = {seed: faker_anchor(family['series'], family['width'], seed) for seed in seeds}
        print(country, len(expected), json.dumps(anchors))


if __name__ == '__main__':
    main()
