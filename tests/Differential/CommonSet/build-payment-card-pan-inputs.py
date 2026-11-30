#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect PAN structure examples from native vectors and finite payment-sandbox specimens."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'payment-card-pan-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
PREVIOUS_COUNT = 178852
PREVIOUS_SHA256 = '6cd69f9047f5fce29fbcf4680f02e12d2eb84d2e9457503400d87480d61ef0ec'
MERGED_COUNT = 179785
MERGED_SHA256 = '0adcae2e0a71e61494dcd773b6cb6d5003e349af4f37d6b627e305222758e736'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/iso6346-inputs.generated.json',
             'tests/Global/PaymentCardPan/native.generated.json',
             'tests/Global/PaymentCardPan/faker.generated.json',
             'tests/Differential/CommonSet/build-payment-card-pan-inputs.py']
    previous = json.loads((ROOT / names[0]).read_text())
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == PREVIOUS_COUNT and previous['merged_sha256'] == PREVIOUS_SHA256
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    native = json.loads((ROOT / names[1]).read_text())
    assert native['schema_version'] == 1 and len(native['cases']) == 1255 and len(native['official_examples']) == 9
    seeds = json.loads((ROOT / names[2]).read_text())
    assert len(seeds['rows']) == 2008
    inputs = sorted(set(previous['inputs']) | {row['input'] for row in native['cases']} | {row['value'] for row in seeds['rows']})
    assert set(previous['inputs']).issubset(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        prior = sorted(set(historical + previous['inputs']))
        assert len(prior) == PREVIOUS_COUNT and digest(canonical(prior)) == PREVIOUS_SHA256
        merged = sorted(set(historical + inputs))
        assert len(merged) == MERGED_COUNT and digest(canonical(merged)) == MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': inputs, 'inputs_sha256': digest(canonical(inputs)),
            'merged_count': MERGED_COUNT, 'merged_sha256': MERGED_SHA256}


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
