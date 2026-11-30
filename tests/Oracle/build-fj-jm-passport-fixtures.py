#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Reproduce the Fiji and Jamaica passport boundary cases from Fijian ordinary passport number, six- and seven-digit families / Jamaican ordinary passport number, A series."""

import argparse
import json
from pathlib import Path


def fiji():
    # The Australian Home Affairs illustration predates Fiji's ePassport rollout.
    yield '123456', None
    # Danske Bank's receiving specification gives both widths without an era cutoff.
    for width in (6, 7):
        yield '0' * width, None
        yield '9' * width, None
        for digit in '0123456789':
            yield '0' * (width - 2) + '4' + digit, None
        for pos in range(width):
            yield '0' * pos + 'X' + '0' * (width - pos - 1), 'invalid_format'
    for width in (1, 5, 8, 9, 128):
        yield '9' * width, 'invalid_length'


def jamaica():
    # PRADO's ordinary 2001 visual field and the Ministry of Health placeholder.
    yield 'A0000000', None
    yield 'A1234567', None
    yield 'A9999999', None
    for digit in '0123456789':
        yield 'A000004' + digit, None
    for prefix in '0123456789BCDEFGHIJKLMNOPQRSTUVWXYZ':
        yield prefix + '0000042', 'invalid_format'
    for pos in range(7):
        yield 'A' + '0' * pos + 'A' + '0' * (6 - pos), 'invalid_format'
    for suffix_width in (0, 5, 6, 8, 9, 127):
        yield 'A' + '0' * suffix_width, 'invalid_length'


def presentation(sample):
    for bad in ('', ' ' + sample, sample + ' ', sample + '\n', sample + '\0',
                sample[:2] + '-' + sample[2:], sample[:2] + '.' + sample[2:],
                sample[:2] + '/' + sample[2:], 'a' + sample[1:], '０' + sample[1:],
                sample[:-1] + '<'):
        yield bad, 'invalid_format'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for code, source_reference, cases, sample in (('fj', 'docs/reference/fj.md#fj-passport-provenance', fiji, '000042'),
                                     ('jm', 'docs/reference/jm.md#jm-passport-provenance', jamaica, 'A0000042')):
        path = Path(__file__).with_name('fixtures') / f'{code}-passport.json'
        previous = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        rows = []
        for value, reason in (*cases(), *presentation(sample)):
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in observations:
                row['oracles'] = observations[value]
            rows.append(row)
        assert len(rows) == len({row['input'] for row in rows})
        content = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != content:
                raise SystemExit(f'Fixture drift in {path}')
        else:
            path.write_text(content)
        print(code, len(rows))


if __name__ == '__main__':
    main()
