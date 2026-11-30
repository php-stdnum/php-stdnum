#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select ISIN comparison inputs from independent formation vectors."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
TARGET = HERE / 'isin-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 18998
MERGED_SHA256 = '8de622c7806d6e06de711635174c72c839a6a58d237106dcb336d1c8bc3ffe78'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(character)[1:-1] if ord(character) >= 128 else character
                   for character in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build():
    names = ['tests/Differential/CommonSet/lei-inputs.generated.json',
             'tests/Global/Isin/native.generated.json', 'tests/Global/Isin/faker.generated.json',
             'tests/Reality/builders/captures/global-isin-instruments.json']
    previous, native, faker, observed = [json.loads((REPO / name).read_text()) for name in names]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert len(previous['inputs']) == 2273 and digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['id'] == faker['id'] == 'global.isin'
    assert len(native['synthetic_positives']) == 42 and len(native['controls']) == 10
    assert len(native['approved_prefixes']) == 263 and len(native['unqualified_prefixes']) == 413
    assert len(faker['rows']) == 2008 and faker['country'] == 'DE' and faker['local_draws'] == 1
    assert observed['schema_version'] == 1 and len(observed['observations']) == 4
    inputs = set(previous['inputs'])
    for observation in observed['observations']:
        value = observation['instrument']['isin']
        assert len(value) == 12 and observation['source_url'].startswith('https://')
        inputs.update([value, value.lower()])
    for group in ['synthetic_positives', 'controls', 'approved_prefixes', 'unqualified_prefixes', 'published_control_examples']:
        for row in native[group]:
            inputs.update([row['value'], row['value'].lower()])
    for row in faker['rows'][:10] + faker['rows'][-8:]:
        inputs.add(row[1])
    anchor = native['synthetic_positives'][0]['value']
    assert len(anchor) == 12
    for position in range(12):
        for character in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            inputs.add(anchor[:position] + character + anchor[position + 1:])
        for character in [' ', '-', '.', '_', '\t', '\x00', 'é', '１']:
            inputs.add(anchor[:position] + character + anchor[position + 1:])
    for width in range(1, 17):
        inputs.add((anchor + 'ABCD')[:width])
    for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
        inputs.add(whitespace + anchor + whitespace)
        inputs.add(anchor[:5] + whitespace + anchor[5:])
    inputs.update(['', '\u00a0' + anchor, anchor + '\u2003', ' ' * 116 + anchor,
                   ' ' * 117 + anchor, '9' * 128, '9' * 129, anchor[:-1] + 'A'])
    values = sorted(inputs)
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((REPO / name).read_bytes()) for name in names},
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
        if not TARGET.is_file() or TARGET.read_bytes() != expected:
            raise SystemExit('The independent ISIN comparison corpus is missing or stale.')
    else:
        TARGET.write_bytes(expected)
    print(str(len(document['inputs'])) + ' explicit banking+LEI+ISIN inputs; qualified union ' + str(MERGED_COUNT))


if __name__ == '__main__':
    main()
