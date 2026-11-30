#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent SDD AT-E005 examples, using Python's arbitrary precision integers."""
import argparse
import json
from pathlib import Path


def identifier(country, national, business='ZZZ'):
    text = ''.join(c for c in national.upper() if c.isalnum()) + country
    digits = ''.join(str(int(c, 36)) for c in text)
    check = 98 - int(digits + '00') % 97
    return f'{country}{check:02d}{business}{national}'


def vectors():
    rows = []

    def add(value, reason=None):
        rows.append(dict(input=value, valid=reason is None, reason=reason, source_reference='docs/reference/banking-and-securities.md#global-sepa-creditor-identifier-provenance'))

    # The Bundesbank identifies this complete value for tests. Malta is the
    # worked arithmetic example in §8.1.15, distinct from a register lookup.
    assert identifier('DE', '09999999999') == 'DE98ZZZ09999999999'
    assert identifier('MT', '670169305T') == 'MT50ZZZ670169305T'
    national_parts = {
        'AT': '01234567890', 'BE': '0000000000', 'CH': '00000000001',
        'CY': '003A', 'CZ': '12345', 'DE': '09999999999', 'DK': '123400000000',
        'EE': 'EE00000000001', 'ES': '00000000A', 'FR': '00AB01', 'GB': 'SDDTEST000000DEMO',
        'GR': '00001', 'HR': '00000000001', 'HU': 'E00000000', 'IE': '000001',
        'IT': '00000A1B2C3D4E5F', 'LI': '00000000001', 'LT': 'P00000001',
        'LU': '0' * 19, 'LV': '00000000001', 'MC': '00FA01', 'MT': '670169305T',
        'NL': '000000000001', 'NO': '000000001', 'PT': '000001', 'SE': '0000000001',
        'SI': '00000001', 'SK': '70000000001', 'SM': '0000000000000001',
    }
    for country, national in national_parts.items():
        ci = identifier(country, national)
        add(ci)
        add(ci[:2] + ('03' if ci[2:4] == '02' else '02') + ci[4:], 'invalid_checksum')
        add(identifier(country, national[:-1]) if country != 'GB' else identifier('GB', 'SDDT'), 'invalid_component')
    for country, national in [('BE', '050D000000008'), ('LT', '000000001'), ('HU', 'A00000000'),
                              ('GB', 'SDDTEST000000'), ('DE', '19999999999')]:
        add(identifier(country, national))
    for country, national in [('CZ', '02345'), ('DE', '0000000000A'), ('AT', '11000000000'),
                              ('NL', 'A00000000001'), ('GB', 'ABCABCD000000'), ('FR', '00@@01')]:
        add(identifier(country, national), 'invalid_format' if '@' in national else 'invalid_component')
    # Countries with an incomplete national specification retain SEPA's
    # scheme-level limit and permitted punctuation. Punctuation is retained
    # in compact text but excluded from the arithmetic.
    for national in ['0', '0' * 28, "A-1/B?:().,'+0"]:
        add(identifier('AD', national))
    for business in ['000', '999', 'X0Y', 'zzz']:
        add(identifier('DE', '09999999999', business))
    add(' de98 ZZZ 09999 999999 ')
    add(identifier('DE', '09999999999', 'X?1'), 'invalid_component')
    for national in ['AB//1', '0/']:
        add(identifier('AD', national), 'invalid_format')
    for country in ['US', 'ZZ']:
        add(identifier(country, '0000000'), 'invalid_component')
    for value in ['', '-', '1234567', 'AD12Z@Z123', 'DE9AZZZ09999999999', 'DE98ZZZ0999999999\n',
                  'DE98ZZZ０999999999', 'RF18539007547034']:
        add(value, 'invalid_component' if value.startswith('RF') else 'invalid_format')
    for value in ['AD00ZZZ', 'AD00ZZZ' + '0' * 29]:
        add(value, 'invalid_length')
    for i in range(97):
        country, national = 'MD', f'{i:03d}'
        ci = identifier(country, national)
        add(ci)
        for alt in {'97': ['00'], '98': ['01'], '02': ['99']}.get(ci[2:4], []):
            add(ci[:2] + alt + ci[4:], 'invalid_checksum')
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).resolve().parents[2] / 'Oracle/fixtures/global-sepa-creditor-identifier.json'
    expected = vectors()
    previous = json.loads(target.read_text()) if target.exists() else []
    if args.check:
        # External verdicts are measured separately with compare-pinned-national.py.
        actual = [{k: v for k, v in row.items() if k != 'oracles'} for row in previous]
        if actual != expected:
            raise SystemExit('SEPA CI fixture drift')
    else:
        observations = {row['input']: row['oracles'] for row in previous if 'oracles' in row}
        for row in expected:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        target.write_text(json.dumps(expected, ensure_ascii=False, indent=2) + '\n')


if __name__ == '__main__':
    main()
