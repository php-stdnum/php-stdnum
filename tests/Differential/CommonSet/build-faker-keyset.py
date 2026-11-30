#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Verify the independently enumerated Faker option keys and the complete ordered case digest."""
import argparse
import hashlib
import json
from pathlib import Path

SPECIALIZED_DIGEST = '628a89b33668ab173413e78a82e6bd264761a884d9c00f3dfc27418921ca312a'
SIMPLE = ['Stdnum\\Global\\RfCreditorReference', 'Stdnum\\Global\\PaymentCardPan', 'Stdnum\\Global\\Imo', 'Stdnum\\Global\\Iso6346', 'Stdnum\\Global\\Imei', 'Stdnum\\Global\\Imeisv', 'Stdnum\\EU\\Eori', 'Stdnum\\Global\\Gln', 'Stdnum\\Global\\Sscc', 'Stdnum\\CA\\BusinessNumber', 'Stdnum\\CA\\GstHst', 'Stdnum\\CA\\Itn',
            'Stdnum\\CA\\TrustAccountNumber', 'Stdnum\\CA\\Ttn', 'Stdnum\\FR\\Vat', 'Stdnum\\GR\\Vat', 'Stdnum\\FR\\Siren', 'Stdnum\\FR\\Siret', 'Stdnum\\Global\\Gtin8', 'Stdnum\\Global\\Gtin12', 'Stdnum\\Global\\Gtin13', 'Stdnum\\Global\\Gtin14', 'Stdnum\\Global\\Isbn10', 'Stdnum\\Global\\Isbn13', 'Stdnum\\Global\\Issn', 'Stdnum\\Global\\Ismn', 'Stdnum\\Global\\Isrc', 'Stdnum\\Global\\Iswc', 'Stdnum\\Global\\Isni', 'Stdnum\\Global\\Orcid', 'Stdnum\\Global\\Isan', 'Stdnum\\Global\\Visan', 'Stdnum\\Global\\Doi']
BANK = ['Stdnum\\Global\\Bic', 'Stdnum\\Global\\Iban']
LEI = ['Stdnum\\Global\\Lei', 'Stdnum\\Global\\Isin']


def digest(keys):
    return hashlib.sha256(json.dumps(keys, separators=(',', ':')).encode()).hexdigest()


def cases():
    keys = ['seed:' + str(seed) for seed in range(2000)]
    for seed in [-(1 << 63), -(1 << 32), -1, 2147483648, 4294967295, 4294967296, (1 << 63) - 1]:
        for date in ['0001-01-01', '1850-06-15', '2024-02-29', '2150-06-15']:
            keys.append('edge:' + str(seed) + ':' + date)
    keys += ['all-extreme-clock:' + str(year) for year in [10000, -10000, -(1 << 63), (1 << 63) - 1]]
    keys += ['positional', 'unseeded-controlled', 'unknown-sex', 'unsupported-NIE-or-null',
             'unknown-birthDate', 'unknown-reserved', 'unknown-country', 'unknown-length',
             'unknown-body', 'seed-string', 'seed-array', 'now-string', 'now-mutable']
    assert len(keys) == len(set(keys)) == 2045
    return keys


def bank_cases():
    keys = cases()
    for country in ['DE', 'RO']:
        keys += [f'bank:{country}:{seed}' for seed in range(2000)]
    for country in ['', 'de', 'ro', 'FR', 'XX', ' RO', 'DE ']:
        keys += [f'bank-refusal:{country}:{seed}' for seed in [0, 42, -1, (1 << 63) - 1]]
    keys += ['bank-positional-DE', 'bank-positional-RO', 'bank-clock-omitted', 'bank-clock-null']
    # In the producer banking-specific cases precede the ordinary tail cases.
    insertion = 2000 + 7 * 4
    special = keys[2045:]
    return keys[:insertion] + special + keys[insertion:2045]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('baseline', type=Path)
    args = parser.parse_args()
    rows = [json.loads(line) for line in args.baseline.read_bytes().splitlines()]
    keys = [row[:2] for row in rows if not row[1].startswith('country:')]
    assert len(keys) == len(set(map(tuple, keys))) == 245169
    specialized = [row for row in keys if row[0] not in SIMPLE + BANK + LEI]
    assert len(specialized) == 161440 and digest(specialized) == SPECIALIZED_DIGEST
    classes = sorted({row[0] for row in keys})
    assert len(classes) == 107 and len({row[0] for row in specialized}) == 70
    expected = []
    for klass in classes:
        expected.extend([[klass, case] for case in (bank_cases() if klass in BANK else cases())] if klass in SIMPLE + BANK + LEI
                        else [row for row in specialized if row[0] == klass])
    assert expected == keys
    assert len(keys) == 245169 and digest(keys) == 'f1f5414a5810011b6cf10e95937d13bf8f417ace28e2cf9698a38cc58d175ec9'
    print(json.dumps({'classes': len(classes), 'noncountry_cases': len(keys), 'sha256': digest(keys)}))


if __name__ == '__main__':
    main()
