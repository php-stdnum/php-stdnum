#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Synthetic Ghanaian and Tanzanian ordinary passport boundaries, Ghanaian ordinary passport, historical eight-character family / Tanzanian ordinary passport numbers."""

import argparse
import json
from pathlib import Path


def cases(country):
    # Each family names a complete visual field described in its source reference.
    families = ['H0000000'] if country == 'gh' else ['A0000000', 'AB000000', 'TZZ000000']
    if country == 'gh':
        yield 'H0000014', None  # Official PRADO SPECIMEN, GHA-AO-02001.
    for base in families:
        letters = len(base.rstrip('0'))
        for index in range(len(base)):
            alphabet = 'AZ' if index < letters else '19'
            for char in alphabet:
                yield base[:index] + char + base[index + 1:], None
        yield base, None
        yield base[0].lower() + base[1:], 'invalid_format'
        yield base[:-1] + 'X', 'invalid_format'
        yield base[:1] + '/' + base[1:], 'invalid_format'
        yield base + '\n', 'invalid_format'
        yield ' ' + base, 'invalid_format'
        yield base[:-1] + '\x00', 'invalid_format'
        yield base[:-1] + '１', 'invalid_format'
    # No national checksum, MRZ filler or document-class prefix is part of the field.
    for value in ['', '<0000000', '00000000', 'P<ABC001', 'AB-12345', 'A12X3456']:
        yield value, 'invalid_format'
    if country == 'gh':
        yield 'XR123456', 'invalid_format'
        yield 'NX0000042', 'invalid_length'
    else:
        yield 'AZ1234567', 'invalid_format'
        yield 'TZZZ12345', 'invalid_format'
        yield 'TZZ0000421', 'invalid_length'
    for width in (1, 6, 7, 10, 127, 128):
        yield 'A' * width, 'invalid_length'
    yield 'A' * 129, 'input_too_large'
    yield '?' * 129, 'input_too_large'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for country, source_reference in [('gh', 'docs/reference/gh.md#gh-passport-provenance'), ('tz', 'docs/reference/tz.md#tz-passport-provenance')]:
        path = Path(__file__).with_name('fixtures') / (country + '-passport.json')
        prior = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in prior if 'oracles' in row}
        rows = {}
        for value, reason in cases(country):
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in observations:
                row['oracles'] = observations[value]
            if rows.setdefault(value, row) != row:
                raise ValueError('Conflicting independent expectations')
        rendered = json.dumps(list(rows.values()), ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != rendered:
                raise SystemExit('Fixture drift: ' + path.name)
        else:
            path.write_text(rendered)
        print(path.name, len(rows))


if __name__ == '__main__':
    main()
