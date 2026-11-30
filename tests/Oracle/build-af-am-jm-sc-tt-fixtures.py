#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Construct synthetic tax-number test cases from the cited national tax profiles."""

import argparse
import json
from pathlib import Path


def cases(key, width):
    # Every final digit is intentional: an unknown control equation must not reject.
    for digit in '0123456789':
        yield '0' * (width - 2) + '4' + digit, None
    yield '9' * width, None
    if key == 'jm-trn':
        # The tax administration's illustrated primary TRNs, section 3.0.2
        # of Jamaica's Tax Requirements and Procedures (2007).
        for value in ('100-200-300', '001-400-500'):
            yield value, None
            yield value.replace('-', ''), None
        for value in ('001-400-500/002', '0014005000002', '001400500002',
                      '001-40-0500', '00-1400-500', '001-4005-00',
                      '001400-500', '001-400-500\n', '001 400 500'):
            yield value, 'invalid_length' if value.isascii() and value.isdigit() else 'invalid_format'
    if key == 'tt-bir':
        # IRD e-Tax FAQ explicitly gives 1234567 -> 0001234567. Keep the
        # supplementary payroll BIR field separate from the PAYE account.
        for value in ('1234567', '0001234567', '0000012'):
            yield value, None
        for length in (6, 8):
            yield '8' * length, 'invalid_length'
    for length in (1, width - 1, width + 1, 128):
        yield '4' * length, 'invalid_length'
    for position in range(width):
        yield '0' * position + 'A' + '0' * (width - position - 1), 'invalid_format'
    canonical = '0' * (width - 2) + '42'
    for value in ('', canonical + '\n', '\0' + canonical[1:], '０' * width,
                  ' ' + canonical, canonical + ' ', canonical[:2] + '.' + canonical[2:],
                  canonical[:2] + '/' + canonical[2:], canonical[:2] + '-' + canonical[2:]):
        yield value, 'invalid_format'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    options = parser.parse_args()
    profiles = [('af-tin', 10, 'docs/reference/af.md#af-tin-provenance'), ('am-tin', 8, 'docs/reference/am.md#am-tin-provenance'), ('jm-trn', 9, 'docs/reference/jm.md#jm-trn-provenance'),
                ('sc-tin', 9, 'docs/reference/sc.md#sc-tin-provenance'), ('tt-bir', 10, 'docs/reference/tt.md#tt-bir-provenance')]
    for key, width, source_reference in profiles:
        path = Path(__file__).with_name('fixtures') / (key + '.json')
        prior = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in prior if 'oracles' in row}
        rows = []
        for value, reason in cases(key, width):
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in observations:
                row['oracles'] = observations[value]
            rows.append(row)
        assert len(rows) == len({row['input'] for row in rows})
        payload = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if options.check:
            if path.read_text() != payload:
                raise SystemExit('Fixture drift: ' + key)
        else:
            path.write_text(payload)
        print(key, len(rows))


if __name__ == '__main__':
    main()
