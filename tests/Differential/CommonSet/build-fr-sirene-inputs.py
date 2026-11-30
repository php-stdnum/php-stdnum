#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select independent SIREN and SIRET comparison vectors."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'fr-sirene-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 19679
MERGED_SHA256 = '619a1701ac8c48ca96c7b6ce7e3b867448528b17cf49da46b5c0d958cd97fc38'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(character)[1:-1] if ord(character) >= 128 else character
                   for character in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build():
    names = ['tests/Differential/CommonSet/isin-inputs.generated.json',
             'tests/FR/SirenSiret/native.generated.json',
             'tests/FR/SirenSiret/siren-faker.generated.json',
             'tests/FR/SirenSiret/siret-faker.generated.json',
             'tests/Reality/builders/captures/fr-sirene-organisations.json']
    previous, native, siren, siret, observed = [json.loads((ROOT / name).read_text()) for name in names]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 18998 and len(previous['inputs']) == 4296
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert len(native['siren_positives']) == 9 and len(native['siret_ordinary_positives']) == 36
    assert len(siren['rows']) == len(siret['rows']) == 2008
    assert len(observed['observations']) == 4
    inputs = set(previous['inputs'])
    for key in ['siren_positives', 'siret_ordinary_positives', 'siren_controls', 'siret_controls',
                'invalid_embedded_siren', 'modulo5_outside_la_poste']:
        inputs.update(native[key])
    inputs.update(row['value'] for row in native['la_poste_constructed_cases'])
    for fixture in [siren, siret]:
        inputs.update(row[1] for row in fixture['rows'][:10] + fixture['rows'][-8:])
    for row in observed['observations']:
        inputs.update([row['insee']['siren'], row['insee']['siret']])
    # Actual published INSEE illustrations, qualified separately from issuance:
    # Avis homepage and https://xml.insee.fr/schema/siret.html (French SIREN / French SIRET).
    inputs.update(['120027016', '12002701600357', '42226020800026'])
    for anchor in [native['siren_leading_zero'], native['siret_leading_zero']]:
        for position in range(len(anchor)):
            for character in '0123456789 AZ-.\t\x00é１':
                inputs.add(anchor[:position] + character + anchor[position + 1:])
        for width in range(1, len(anchor) + 3):
            inputs.add((anchor + '00')[:width])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.add(whitespace + anchor + whitespace)
            inputs.add(anchor[:3] + whitespace + anchor[3:])
        inputs.update(['', 'FR' + anchor, '\u00a0' + anchor, anchor + '\u2003',
                       ' ' * (128 - len(anchor)) + anchor, ' ' * (129 - len(anchor)) + anchor,
                       ' '.join([anchor[:3], anchor[3:6], anchor[6:9]] + ([anchor[9:]] if len(anchor) == 14 else []))])
    values = sorted(inputs)
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': values, 'inputs_sha256': digest(canonical(values)),
            'merged_count': MERGED_COUNT, 'merged_sha256': MERGED_SHA256}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    document = build()
    if args.base_inputs:
        historical = json.loads(args.base_inputs.read_text())
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        merged = sorted(set(historical + document['inputs']))
        assert len(merged) == MERGED_COUNT and digest(canonical(merged)) == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_bytes() != expected:
            raise SystemExit('The explicit French comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit inputs; qualified union', MERGED_COUNT)


if __name__ == '__main__':
    main()
