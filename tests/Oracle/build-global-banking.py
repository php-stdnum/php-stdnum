#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Render source-derived banking corpora from independently frozen expectations.

No validator or third-party oracle executes here. The IBAN input is the independent
Release 103 vector fixture; BIC rows are the native test specimens and
explicit historical-country library policy. Source identity is documented in
tests/Global/{Iban,Bic}/README.md and International IBAN structure and local test generation / International Business Identifier Code.
"""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def corpora():
    vectors = json.loads((ROOT / 'tests/Global/Iban/vectors.generated.json').read_bytes())
    if vectors['schema_version'] != 1 or len(vectors['rows']) != 576:
        raise ValueError('The complete frozen IBAN fixture is required')
    iban = [{'input': value, 'valid': reason is None,
             **({} if reason is None else {'reason': reason}),
             'note': label + '; synthetic control constructed from the Release 103 profile. '
                     'International MOD97 and BBAN lexical structure only; no domestic control or account claim.'}
            for label, value, reason in vectors['rows']]
    positives = ['ABCDBE22', 'ABCDBE22XXX', 'ABCDBE22001', 'A0B1DE0I',
                 '0123US1O', 'ABCDRO00', 'ABCDRO01', 'ABCDRO02', 'ABCDROIO',
                 '0000DE00000', 'A0B1DE0I0Z9', 'ABCDJP01', 'ABCDXK00', ' abcdbe22 ']
    former = 'AN BU CS CT DD DY FQ FX HV JT MI NH NQ NT PC PU PZ RH SU TP VD WK YD YU ZR'.split()
    if len(former) != len(set(former)) or len(former) != 25:
        raise ValueError('The complete frozen former-country policy is required')
    positives += ['A0B1' + country + '00' for country in former]
    negatives = [('', 'invalid_format'), ('ABCDBE2', 'invalid_length'),
                 ('ABCDBE222', 'invalid_length'), ('ABCDBE2222', 'invalid_length'),
                 ('ABCDBE222222', 'invalid_length'), ('ABCD BE22', 'invalid_format'),
                 ('ABCD-BE22', 'invalid_format'), ('ABCDBE22AB-', 'invalid_format'),
                 ('ABCD1222', 'invalid_component'), ('ABCD1E22', 'invalid_component'),
                 ('ABCDZZ22', 'invalid_component'), ('ABCDXX22', 'invalid_component'),
                 ('ABCDEU22', 'invalid_component')]
    bic = [{'input': value, 'valid': True,
            'note': ('ISO TC68 fictional MyBank SA example' if value == 'ABCDBE22'
                     else 'Independently frozen lexical construction or explicit former-country library policy')
                    + '; general ISO structure, no assignment, bank-holder or connectivity assertion.'}
           for value in positives]
    bic += [{'input': value, 'valid': False, 'reason': reason,
             'note': 'Independently frozen native lexical/country/length failure; no third-party oracle execution claimed.'}
            for value, reason in negatives]
    return {'global-iban.json': iban, 'global-bic.json': bic}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, rows in corpora().items():
        target = Path(__file__).with_name('fixtures') / name
        expected = (json.dumps(rows, indent=4, ensure_ascii=True) + '\n').encode()
        if args.check:
            if not target.is_file() or target.read_bytes() != expected:
                raise SystemExit('Missing or stale source-derived banking corpus: ' + name)
        else:
            target.write_bytes(expected)
        print(f'{name}: {len(rows)} independently expected rows')


if __name__ == '__main__':
    main()
