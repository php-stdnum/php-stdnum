#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent national population and tax registration boundary cases."""

import argparse
import json
from pathlib import Path


def lexical_errors(sample):
    for index in range(len(sample)):
        yield sample[:index] + 'X' + sample[index + 1:], 'invalid_format'
    for text in ('', ' ' + sample, sample + ' ', sample + '\n', sample + '\0',
                 sample[:2] + '-' + sample[2:], '０' + sample[1:]):
        yield text, 'invalid_format'
    for width in (1, len(sample) - 1, len(sample) + 1, 128):
        yield '7' * width, 'invalid_length'


def jtb_tin():
    # Nigerian jurisdiction sheet II: JTB was a ten-digit numeric field.
    # The separate FIRS spelling and post-2025 harmonized Tax ID do not belong.
    for digit in '0123456789':
        yield '000000004' + digit, None
    yield '0' * 10, None
    yield '9' * 10, None
    yield '12345678-0001', 'invalid_format'
    yield '123456780001', 'invalid_length'
    yield '0100100000000', 'invalid_length'
    yield from lexical_errors('0000000042')


def national_date_cases(area):
    # DDMMYYY. These suffixes separately exercise leap and non-leap
    # centuries without assuming the millennium of the civil registration.
    for date in ('0101000', '2902000', '2902200', '2902400', '2902004',
                 '2802100', '3004999', '3112999', '0101999', '3101000'):
        yield date + area + '4998', None
    for date in ('0001000', '3201000', '0100000', '0113000', '3104000',
                 '3106000', '3109000', '3111000', '3002000', '2902001',
                 '2902100', '2902900', '0000000'):
        yield date + area + '9990', 'invalid_date'


def macedonia():
    # The 1980, 1992 and current citizen acts all identify areas 41–49.
    # The foreigner register has 04. Company EDB has a different issuer.
    for area in range(41, 50):
        yield f'0101999{area}5000', None
    for area in ('00', '04', '39', '40', '50', '51', '99'):
        yield '0101999' + area + '5000', 'invalid_component'
    for control in '0123456789':
        yield '311299949000' + control, None
    yield from national_date_cases('41')
    yield from lexical_errors('2902000414998')


def montenegro():
    # The three examples in federal Gazette 36/77, item 480, are unnamed
    # worked examples of historical assignments. Article 35 retains numbers
    # assigned outside Montenegro; a single modern area interval would fail.
    for text in ('1001939010017', '2001939010010', '2201939010028'):
        yield text, None
    for area in ('00', '20', '21', '25', '29', '30', '45', '70', '99'):
        yield '0101999' + area + '5000', None
    for control in '0123456789':
        yield '010199921001' + control, None
    yield from national_date_cases('21')
    yield from lexical_errors('2902000214998')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for key, source_reference, make_cases in [('mk-jmbg', 'docs/reference/mk.md#mk-jmbg-provenance', macedonia), ('me-jmbg', 'docs/reference/me.md#me-jmbg-provenance', montenegro),
                                 ('ng-jtb-tin', 'docs/reference/ng.md#ng-jtb-tin-provenance', jtb_tin)]:
        path = Path(__file__).with_name('fixtures') / (key + '.json')
        previous = json.loads(path.read_text()) if path.exists() else []
        observed = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        rows = []
        for text, reason in make_cases():
            row = dict(input=text, valid=reason is None, reason=reason, source_reference=source_reference)
            if text in observed:
                row['oracles'] = observed[text]
            rows.append(row)
        if len(rows) != len({row['input'] for row in rows}):
            raise ValueError(f'Duplicate input for {key}')
        payload = json.dumps(rows, ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if payload != path.read_text():
                raise SystemExit(f'Fixture drift for {key}')
        else:
            path.write_text(payload)
        print(key, len(rows))


if __name__ == '__main__':
    main()
