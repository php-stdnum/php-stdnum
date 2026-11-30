#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic Aruban, Anguillan and Curaçao tax number boundaries from Curaçao CRIB-nummer / Aruban persoonsnummer / Anguillan Tax Identification Number."""

import argparse
import json
from pathlib import Path


def aruba():
    # The issuer's vehicle-tax payment example identifies this seven-digit number.
    yield '0001234', None
    for width in (7, 8):
        for final in '0123456789':
            yield '0' * (width - 2) + '4' + final, None
        yield '9' * width, None
    for width in (1, 6, 9, 128):
        yield '4' * width, 'invalid_length'


def anguilla():
    # The Anguilla jurisdiction sheet specifies both holder prefixes and a control
    # position. It does not give the arithmetic. Exercise every terminal digit.
    for prefix in '12':
        for final in '0123456789':
            yield prefix + '00000004' + final, None
    for prefix in '03456789':
        yield prefix + '000000042', 'invalid_component'
    for width in (1, 9, 11, 128):
        yield '3' * width, 'invalid_length'
    yield '10000-00042', 'invalid_format'


def curacao():
    # Payment guide's tax-column example falls outside the DAC annex profile.
    yield '123456789', None
    # Synthetic island-1, type-1 serials. Retain all terminal possibilities
    # for the public nine-digit field, including the published DAC result.
    for final in '0123456789':
        yield '11000001' + final, None
    yield '000000042', None
    yield '999999999', None
    for width in (1, 8, 10, 17, 128):
        yield '4' * width, 'invalid_length'


def bad_spelling(value):
    for position in range(len(value)):
        yield value[:position] + 'A' + value[position + 1:], 'invalid_format'
    for spelling in ('', ' ' + value, value + ' ', value + '\n', '\x00' + value[1:],
                     '４' * len(value), value[:2] + '.' + value[2:],
                     value[:2] + '/' + value[2:], value[:2] + '-' + value[2:]):
        yield spelling, 'invalid_format'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for key, source_reference, cases, example in (
        ('aw-persoonsnummer', 'docs/reference/aw.md#aw-persoonsnummer-provenance', aruba, '0001234'),
        ('ai-tin', 'docs/reference/ai.md#ai-tin-provenance', anguilla, '1000000042'),
        ('cw-crib', 'docs/reference/cw.md#cw-crib-provenance', curacao, '123456789'),
    ):
        path = Path(__file__).with_name('fixtures') / (key + '.json')
        prior = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in prior if 'oracles' in row}
        rows = []
        for value, reason in [*cases(), *bad_spelling(example)]:
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in observations:
                row['oracles'] = observations[value]
            rows.append(row)
        assert len(rows) == len({row['input'] for row in rows})
        contents = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != contents:
                raise SystemExit('Fixture drift: ' + key)
        else:
            path.write_text(contents)
        print(key, len(rows))


if __name__ == '__main__':
    main()
