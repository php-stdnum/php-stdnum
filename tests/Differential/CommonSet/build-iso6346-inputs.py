#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select ISO 6346 boundary values from published examples and synthetic seed expectations."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'iso6346-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
PREVIOUS_COUNT = 175916
PREVIOUS_SHA256 = 'd004252e77e0d26d3e18679c2cc816606d66a7ca82f840f6675592c74c9b5405'
MERGED_COUNT = 178852
MERGED_SHA256 = '6cd69f9047f5fce29fbcf4680f02e12d2eb84d2e9457503400d87480d61ef0ec'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/imei-inputs.generated.json',
             'tests/Global/Iso6346/native.generated.json',
             'tests/Global/Iso6346/faker.generated.json',
             'tests/Differential/CommonSet/build-iso6346-inputs.py']
    previous = json.loads((ROOT / names[0]).read_text())
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == PREVIOUS_COUNT and previous['merged_sha256'] == PREVIOUS_SHA256
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    values = set(previous['inputs'])
    native = json.loads((ROOT / names[1]).read_text())
    assert len(native['official']) == 3 and len(native['owners']) == 78
    for key in ['official', 'owners', 'serials', 'categories', 'controls', 'boundaries']:
        values.update(native[key])
    values.update(row['value'] for row in native['remainders'])
    seeds = json.loads((ROOT / names[2]).read_text())
    assert len(seeds['rows']) == 2008
    values.update(row['value'] for row in seeds['rows'])
    for raw in native['official'] + native['boundaries'] + ['DEAU0000000']:
        values.update([raw, raw[1:], raw[:-1], raw + '0', '0' + raw])
        for gap in [1, 2, 3, 115, 116, 117, 118]:
            values.add(raw[:4] + ' ' * gap + raw[4:10] + ' ' + raw[10])
        for token in [' ', '\t', '\n', '\r', '\v', '\f', '\x00', '\x7f', '\u00a0', '\u2003']:
            values.update([token + raw, raw + token, raw[:4] + token + raw[4:]])
        values.update([raw.lower(), raw[:4] + '-' + raw[4:10] + '-' + raw[10],
                       raw[:4] + ' ' + raw[4:10] + '  ' + raw[10]])
        for category in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789':
            values.add(raw[:3] + category + raw[4:])
        for control in '0123456789':
            values.add(raw[:10] + control)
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
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    historical = json.loads(args.base_inputs.read_text())
    document = build(historical)
    if args.check:
        assert json.loads(OUTPUT.read_text()) == document, 'Generated comparison inputs drifted.'
    else:
        OUTPUT.write_text(json.dumps(document, indent=2) + '\n')
    print(json.dumps({'additional': len(document['inputs']), 'merged': document['merged_count'],
                      'sha256': document['merged_sha256'], 'check': args.check}))


if __name__ == '__main__':
    main()
