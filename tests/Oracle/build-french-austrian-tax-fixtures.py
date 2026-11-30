#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Construct independent SPI and Steuernummer vectors from French personal numéro fiscal (SPI) / Austrian Steuernummer."""
import argparse
import json
from pathlib import Path

DIRECTORY = Path(__file__).parent / 'fixtures'
FORMAT = 'invalid_format'
LENGTH = 'invalid_length'
CHECK = 'invalid_checksum'


def lexical(example):
    for position in range(len(example)):
        yield example[:position] + 'X' + example[position + 1:], FORMAT
    for text in ('', ' ' + example, example + '\n', example + '\0', '０' * len(example)):
        yield text, FORMAT
    for text in (example[:1], example[:-1], example + '1', '9' * 128):
        yield text, LENGTH


def french():
    # DGFiP prints "30 23 217 600 053". Its worked step 2 inserts an extra zero.
    assert 3023217600 % 511 == 53 and 30232176000 % 511 == 19
    yield from lexical('3023217600053')
    yield '30 23 217 600 053', None
    yield '3023217600019', CHECK
    for body in ('0000000000', '0000000009', '0000000010', '0000000099',
                 '0000000100', '0000000510', '0000000511', '1000000001',
                 '2147483648', '3023217600', '3999999999'):
        check = int(body) % 511
        for suffix in sorted({check, (check + 1) % 511, 511, 999}):
            yield body + f'{suffix:03}', None if suffix == check else CHECK
    for prefix in '456789':
        body = prefix + '000000001'
        yield body + f'{int(body) % 511:03}', 'invalid_component'
    for text in ('30-23-217-600-053', '30 23 217600 053', '302 32 176 00 053',
                 '30  23 217 600 053', '30\u00a023 217 600 053', '3023217600053P'):
        yield text, FORMAT


def austrian():
    example = '269135729'  # PSA specification, worked 26-913/5729.
    yield from lexical(example)
    yield '931736581', None  # DG TAXUD FS-TIN v7.00, Table 5.
    for body in ('00000000', '00000001', '11111111', '90909090', '99999999',
                 '26913572', '03999903', '11999911'):
        # Sum decimal product digits at positions 2, 4, 6 and 8 (PSA).
        total = sum(map(int, body[::2]))
        for digit in body[1::2]:
            total += sum(map(int, str(2 * int(digit))))
        expected = -total % 10
        for last in range(10):
            yield body + str(last), None if last == expected else CHECK
    for text in ('26-913/5729', '26 913/5729', '03 999/9032', '11-999/9118'):
        yield text, None
    for text in ('26-913/5720', '26 913/5720'):
        yield text, CHECK
    for text in ('26/913/5729', '26--913/5729', '26 913 5729', '2-691/35729',
                 '26-91/35729', '26913/5729', '26-9135729', '26\t913/5729',
                 '269135729/26', 'ATU26913572'):
        yield text, FORMAT


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, generator in [('fr-nif', 'docs/reference/fr.md#fr-nif-provenance', french), ('at-tin', 'docs/reference/at.md#at-tin-provenance', austrian)]:
        path = DIRECTORY / (name + '.json')
        previous = json.loads(path.read_text()) if path.exists() else []
        rows = [dict(input=text, valid=reason is None, reason=reason, source_reference=source_reference)
                for text, reason in generator()]
        assert len({r['input'] for r in rows}) == len(rows)
        if args.check:
            if [{k:v for k,v in old.items() if k != 'oracles'} for old in previous] != rows:
                raise SystemExit('Fixture drift in ' + name)
        else:
            observations = {r['input']: r['oracles'] for r in previous if 'oracles' in r}
            for row in rows:
                if row['input'] in observations:
                    row['oracles'] = observations[row['input']]
            path.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + '\n')


if __name__ == '__main__':
    main()
