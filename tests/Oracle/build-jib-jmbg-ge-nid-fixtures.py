#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic boundaries from the Bosnian and Georgian instruments in Bosnia and Herzegovina taxpayer identification number / Bosnia and Herzegovina personal identification number / Georgian personal number."""

import argparse
import json
from pathlib import Path

FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
DATE = 'invalid_date'


def field_errors(sample):
    for width in (1, len(sample) - 1, len(sample) + 1, 128):
        yield '9' * width, LENGTH
    for i in range(len(sample)):
        yield sample[:i] + 'X' + sample[i + 1:], FORMAT
    for text in ('', ' ' + sample, sample + ' ', sample + '\n', sample + '\0',
                 sample[:3] + '-' + sample[3:], sample[:4] + ' ' + sample[4:],
                 '０' + sample[1:]):
        yield text, FORMAT


def jib():
    # FBiH arts 7–11 and RS arts 14–20. Branches, diplomatic numbers and
    # nonresidents use differing subfields. These exercise distinct envelopes.
    for text in ('4200000000017', '4300000099992', '4400000000001',
                 '4500000040012', '4600000010013', '4940000000012',
                 '4950000040004', '4960000010007', '4970000020008',
                 '6100142000009', '6200171000004', '6300142000005',
                 '0101000000001', '0000000000000'):
        yield text, None
    for digit in '0123456789':
        yield '420000000000' + digit, None
    yield from field_errors('4200000000017')


def jmbg():
    # Law art 4; the year lacks the millennium digit. Include leap days,
    # historical register areas, foreigner 01 and both sequence partitions.
    for text in ('2902000014998', '2902004145000', '0101999500000',
                 '3112999999999', '2902200170000', '2902600199990',
                 '3004999171234', '3101000145009', '0101099010000'):
        yield text, None
    for digit in '0123456789':
        yield '010199917000' + digit, None
    for prefix in ('0001000', '3201000', '0100000', '0113000', '3104000',
                   '3106000', '3109000', '3111000', '3002000', '2902001',
                   '2902100', '2902900', '0000000'):
        yield prefix + '170000', DATE
    yield from field_errors('2902000014998')


def nid():
    # 1997 and 2004 office code spans positions 3–5. The later control field
    # and domestic restrictions cannot retroactively invalidate those numbers.
    for text in ('01001000042', '01234000001', '99999999999', '01001999666',
                 '01001166622', '01001666000', '88999123666', '00000000000'):
        yield text, None
    for digit in '0123456789':
        yield '01' + digit + '01' + '000017', None
    yield '999999999', LENGTH  # Separate nine-digit tax registration.
    yield from field_errors('01001000042')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for key, source_reference, cases in [('ba-jib', 'docs/reference/ba.md#ba-jib-provenance', jib), ('ba-jmbg', 'docs/reference/ba.md#ba-jmbg-provenance', jmbg),
                            ('ge-nid', 'docs/reference/ge.md#ge-nid-provenance', nid)]:
        path = Path(__file__).with_name('fixtures') / (key + '.json')
        rows = [dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
                for value, reason in cases()]
        if len({row['input'] for row in rows}) != len(rows):
            raise ValueError('Duplicate input for ' + key)
        old = json.loads(path.read_text()) if path.exists() else []
        observations = {row['input']: row['oracles'] for row in old if 'oracles' in row}
        for row in rows:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        encoded = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != encoded:
                raise SystemExit('Fixture drift for ' + key)
        else:
            path.write_text(encoded)
        print(key, len(rows))


if __name__ == '__main__':
    main()
