#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Rebuild the independent civil-register boundary cases in Costa Rican DIMEX / Liechtenstein PEID / Cuban permanent identity number."""

import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'


def damaged_spelling(sample):
    for index in range(len(sample)):
        yield sample[:index] + 'X' + sample[index + 1:], FORMAT
    for text in ('', ' ' + sample, sample + ' ', sample + '\n', '\0' + sample,
                 sample[:4] + '-' + sample[4:], sample[:4] + '.' + sample[4:],
                 sample[:4] + '/' + sample[4:], sample[:-1] + '０'):
        yield text, FORMAT


def dimex():
    # Hacienda counts the DIMEX field before the invoice-key padding. The
    # DGME's superseded physical model and CIAT record a third historical width.
    for width in (11, 12):
        for first in '123456789':
            yield first + '0' * (width - 2) + '7', None
        yield '0' * width, FORMAT
    for text in ('123456789012', '1234567891011', '0000000000007', '9999999999999'):
        yield text, None
    for width in (1, 9, 10, 14, 15, 128):
        yield '7' * width, LENGTH
    yield from damaged_spelling('10000000007')


def peid():
    # The jurisdiction presentation allows omitted leading zeroes and up to
    # twelve numerals. The ZPR's sequential assignment adds no check digit.
    for width in range(1, 13):
        yield '0' * width, None
        yield '0' * (width - 1) + '7', None
        yield '9' * width, None
    yield '000000000017', None
    for width in (13, 14, 128):
        yield '0' * width, LENGTH
    yield from damaged_spelling('1234567')
    yield 'FL-0001.234.567-8', FORMAT


def ni():
    # Ordinary permanent identity numbers. Deliberately include invalid
    # calendar combinations, duplicate-era patterns and all centuries/digits.
    for century in '0123456789':
        yield '000229' + century + '0001', None
    for tail in '0123456789':
        yield '0013319000' + tail, None
    for text in ('00000000000', '99999999999', '99139909999', '01123100000'):
        yield text, None
    for width in (1, 6, 9, 10, 12, 13, 128):
        yield '7' * width, LENGTH
    yield from damaged_spelling('00133190001')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for basename, source_reference, cases in (('cr-dimex', 'docs/reference/cr.md#cr-dimex-provenance', dimex), ('li-peid', 'docs/reference/li.md#li-peid-provenance', peid),
                                 ('cu-ni', 'docs/reference/cu.md#cu-ni-provenance', ni)):
        path = Path(__file__).with_name('fixtures') / (basename + '.json')
        rows = [dict(input=text, valid=reason is None, reason=reason, source_reference=source_reference)
                for text, reason in cases()]
        if len(rows) != len({row['input'] for row in rows}):
            raise ValueError('Duplicate input in ' + basename)
        existing = json.loads(path.read_text()) if path.exists() else []
        if args.check:
            if [{k: v for k, v in row.items() if k != 'oracles'} for row in existing] != rows:
                raise SystemExit('Fixture drift for ' + basename)
        else:
            observations = {row['input']: row['oracles'] for row in existing if 'oracles' in row}
            for row in rows:
                if row['input'] in observations:
                    row['oracles'] = observations[row['input']]
            path.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')


if __name__ == '__main__':
    main()
