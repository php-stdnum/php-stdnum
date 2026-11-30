#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent company-register boundary examples from Irish CRO company number / Nigerian CAC company registration number / South African enterprise registration number."""
import argparse
import json
from pathlib import Path

FIXTURES = Path(__file__).resolve().parent / 'fixtures'
FORMAT = 'invalid_format'
LENGTH = 'invalid_length'


def corpus(accepted, rejected):
    rows = {text: None for text in accepted}
    for reason, inputs in rejected.items():
        for text in inputs:
            if text in rows:
                raise ValueError(f'Duplicate or conflicting fixture: {text!r}')
            rows[text] = reason
    return [{'input': text, 'valid': reason is None, 'reason': reason} for text, reason in rows.items()]


def company_numbers():
    # CRO Companies v4.4, record CS field 2 (numeric, maximum field length seven).
    legal = ['7' * width for width in range(1, 8)] + ['0', '0000049', '0000000']
    bad = ['', 'C12345', 'B12345', 'IE12345', '1.2', '+4', '-4', '17 ', ' 17', '1\n',
           '۱۲۳', 'A12345678', '0000\x000', '１２']
    return corpus(legal, {FORMAT: bad, LENGTH: ['9' * 8, '0' * 9, '9' * 128]})


def rc_numbers():
    # CAC company certificate, NUPRC company field and NPF example. No issuer width asserted.
    legal = [label + digits for label in ['', 'RC', 'rc', 'Rc', 'rC', 'RC ', 'rc ']
             for digits in ['0', '0000049', '77', '0' * 9]]
    legal += ['9' * 128, 'RC' + '8' * 126, 'Rc ' + '7' * 125]
    bad = ['', 'RC', 'RC ', 'R4', 'C2', 'BN0000049', 'IT0000049', 'LLP0000049',
           'RC  12', 'RC\t12', 'RC/12', '12RC', 'R C12', 'rc:12', ' RC24', '4 ', '1 2',
           '0A', '١٢', '１２', '+2', '2.0', 'RÇ123', 'RC12\n', 'RC\x002']
    return corpus(legal, {FORMAT: bad})


def enterprise_numbers():
    # Registrar Notice 1762 and 2001 practice note, and CIPC iXBRL filename example.
    legal = []
    for year, serial, kind in [('2000', '000001', '07'), ('0000', '000000', '00'),
                               ('2005', '000019', '07'), ('9999', '999999', '99'),
                               ('1961', '010101', '23')]:
        legal.extend([sep.join([year, serial, kind]) for sep in ['', '/', '-']])
    for prefix in ['', 'CK', 'ck']:
        for year, serial, kind in [('99', '12345', '23'), ('03', '00042', '23')]:
            legal.extend([prefix + sep.join([year, serial, kind]) for sep in ['', '/']])
    legal.extend(['99/12345/07', '991234507', '00/00000/00', '000000000'])
    bad = ['', 'K2005000019', 'B2005000019', 'M2005000019', 'K6/3/1/2',
           '2005/000019-07', '2005-000019/07', '2005000019/07', '2005/00001907',
           '200/5000019/07', '2005/00019/07', '2005/000019/007', '2005/00001A/07',
           '2005.000019.07', '20０5/000019/07', ' CK99/12345/23', 'CK2005/000019/23',
           'CK99-12345-23', '99-12345-07', '99/1234507', '2005/000019/07\n',
           'CK/99/12345/23', 'K991234523', 'CK', 'CK12A', ' ']
    wrong_width = ['1', '12345678', '20050000190', '2005000019007', '9' * 128,
                   'CK1', 'ck12345678', 'CK200500001907', 'Ck' + '9' * 126]
    return corpus(legal, {FORMAT: bad, LENGTH: wrong_width})


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, source_reference, rows in [('ie-cro-company-number', 'docs/reference/ie.md#ie-cro-company-number-provenance', company_numbers()), ('ng-rc', 'docs/reference/ng.md#ng-rc-provenance', rc_numbers()),
                            ('za-enterprise-registration-number', 'docs/reference/za.md#za-enterprise-registration-number-provenance', enterprise_numbers())]:
        for row in rows:
            row['source_reference'] = source_reference
            row['oracles'] = {'python': {'version': '2.2', 'available': False},
                              'javascript': {'version': '1.16.0', 'available': False}}
        target = FIXTURES / (name + '.json')
        text = json.dumps(rows, indent=4, ensure_ascii=True) + '\n'
        if args.check:
            if target.read_text() != text:
                raise SystemExit('Independent fixture drift: ' + name)
        else:
            target.write_text(text)
        print(f'{name}: {len(rows)} rows')


if __name__ == '__main__':
    main()
