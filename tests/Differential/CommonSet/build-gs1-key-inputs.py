#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Combine native GS1 and seeded fixtures with explicit lexical mutations."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'gs1-key-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
PREVIOUS_COUNT = 124897
PREVIOUS_SHA256 = '76b9a3adda792ac000255b59a7f5491f3c268cbaa7b1e248ae0a8643bbea867b'
MERGED_COUNT = 145464
MERGED_SHA256 = '93a2c42a7afc36fab595da38f097e20422fb349f05832947e3e24040d6c67ae7'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/doi-inputs.generated.json',
             'tests/Global/Gs1Keys/native.generated.json', 'tests/Global/Gs1Keys/faker.generated.json',
             'tests/Differential/CommonSet/build-gs1-key-inputs.py']
    previous, native, faker = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == PREVIOUS_COUNT and previous['merged_sha256'] == PREVIOUS_SHA256
    assert len(previous['inputs']) == 110262 and digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == 1 and len(native['official_gln']) == 3 and len(native['official_sscc']) == 5
    assert len(native['cases']) == len(faker['cases']) == 2 and faker['algorithm'] == 'mulberry32'
    values = set(previous['inputs'])
    anchors = [row['value'] for row in native['official_gln'] + native['official_sscc']]
    for case in native['cases']:
        width = case['width']
        assert width in [13, 18]
        anchors += [case['leading_zero'], case['all_zero'], case['all_nine_body']]
        anchors += [row['value'] for row in case['controls'] + case['positional']]
        anchors += case['extension_values']
        anchors += case['prefix_samples']
    for case in faker['cases']:
        assert case['width'] in [13, 18] and case['local_draws'] == case['width'] - 1 and len(case['rows']) == 2008
        for _, raw in case['rows']:
            values.update([raw, raw[:-1] + str((int(raw[-1]) + 1) % 10)])
    for raw in anchors:
        assert len(raw) in [13, 18] and raw.isascii() and raw.isdecimal()
        values.update([raw, raw[1:], raw[:-1], '0' + raw, raw + '0'])
        values.update(raw[:-1] + str(control) for control in range(10))
        for whitespace in [' ', '\t', '\n', '\r', '\v', '\f', '\u00a0']:
            values.update([whitespace + raw, raw + whitespace, whitespace + raw + whitespace])
        for position in range(len(raw)):
            values.add(raw[:position] + ' ' + raw[position:])
        for separator in ['-', '.', '/', '\x1d']:
            values.add(raw[:1] + separator + raw[1:])
        for ai in (['410', '411', '412', '413', '414', '415', '416', '417'] if len(raw) == 13 else ['00']):
            values.update(['(' + ai + ')' + raw, ai + raw, ']C1' + ai + raw, '(00)' + ai + raw,
                           'https://id.gs1.org/' + ai + '/' + raw])
        for prefix in ['GLN:', 'SSCC:', 'GLN ', 'SSCC ', 'urn:epc:id:sgln:', 'urn:epc:id:sscc:']:
            values.add(prefix + raw)
        for length in [127, 128, 129]:
            values.add(' ' * (length - len(raw)) + raw)
    inputs = sorted(values)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        prior = sorted(set(historical + previous['inputs']))
        assert len(prior) == PREVIOUS_COUNT and digest(canonical(prior)) == PREVIOUS_SHA256
        merged = sorted(set(historical + inputs))
        count, sha256 = len(merged), digest(canonical(merged))
    else:
        assert MERGED_COUNT and MERGED_SHA256
        count, sha256 = MERGED_COUNT, MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': inputs, 'inputs_sha256': digest(canonical(inputs)),
            'merged_count': count, 'merged_sha256': sha256}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    document = build(json.loads(args.base_inputs.read_text()))
    if MERGED_COUNT:
        assert document['merged_count'] == MERGED_COUNT and document['merged_sha256'] == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        assert OUTPUT.read_bytes() == expected, 'The GS1 key comparison input artifact drifted.'
    else:
        OUTPUT.write_bytes(expected)
    print(json.dumps({'additional_inputs': len(document['inputs']), 'merged_count': document['merged_count'],
                      'merged_sha256': document['merged_sha256']}))


if __name__ == '__main__':
    main()
