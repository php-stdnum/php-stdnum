#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select RF creditor reference inputs from the published formation and formatting fixtures."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'rf-creditor-reference-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
PREVIOUS_COUNT = 179785
PREVIOUS_SHA256 = '0adcae2e0a71e61494dcd773b6cb6d5003e349af4f37d6b627e305222758e736'
MERGED_COUNT = 205729
MERGED_SHA256 = '9f5320cecbf71f5479eb218fa6577889804a098ac4addff21ed170a80a8cf0cc'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def grouped(raw):
    return ' '.join(raw[index:index + 4] for index in range(0, len(raw), 4))


def build(historical=None):
    names = ['tests/Differential/CommonSet/payment-card-pan-inputs.generated.json',
             'tests/Global/RfCreditorReference/native.generated.json',
             'tests/Global/RfCreditorReference/faker.generated.json',
             'tests/Differential/CommonSet/build-rf-creditor-reference-inputs.py']
    previous = json.loads((ROOT / names[0]).read_bytes())
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == PREVIOUS_COUNT and previous['merged_sha256'] == PREVIOUS_SHA256
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    native = json.loads((ROOT / names[1]).read_bytes())
    seeds = json.loads((ROOT / names[2]).read_bytes())
    assert native['schema_version'] == seeds['schema_version'] == 1
    assert native['identity'] == 'global.rf_creditor_reference'
    assert len(native['official_examples']) == 5 and len(native['controls']) == 97
    assert len(native['positional']) == 1302 and len(native['lengths']) == 21 and len(seeds['rows']) == 2008
    rf = set(native['positional'] + native['lengths'] + native['endpoints'] + native['mixed_class_collision'])
    rf.update(row['value'] for row in seeds['rows'])
    for row in native['official_examples']:
        rf.update([row['value'], row['separated'], row['value'].lower(), row['value'][:2].lower() + row['value'][2:]])
    for row in native['source_discrepancies']:
        rf.update([row['printed'], row['canonical']])
    for row in native['controls']:
        rf.update('RF' + str(control).zfill(2) + row['body'] for control in range(100))
    rf.update(grouped(raw) for raw in list(rf) if raw.startswith('RF') and ' ' not in raw)
    # Explicit lexical faults and input-safety boundaries, never issued records.
    rf.update(['RF', 'RF00', 'RF04', 'RF040' + '0' * 21, 'RF04 0 ', 'RF04  0',
               'RF04-0', 'RF04\t0', 'RF04\n0', 'RF04_0', 'RF04é', 'RF04０', 'RF04𝟘',
               'RF04\x000', 'ＲＦ040', 'RF040\u00a0', 'RF040\u2003',
               '0' * 128, '0' * 129, ' ' * 123 + 'RF040', ' ' * 124 + 'RF040'])
    previous_set = set(previous['inputs'])
    inputs = sorted(previous_set | rf)
    assert [value for value in inputs if value in previous_set] == previous['inputs']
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
    historical = json.loads(args.base_inputs.read_bytes())
    document = build(historical)
    if args.check:
        assert json.loads(OUTPUT.read_bytes()) == document, 'Independent RF comparison inputs drifted.'
    else:
        assert historical is not None, 'Generation requires the complete base fixture.'
        OUTPUT.write_text(json.dumps(document, indent=2) + '\n')
    print(json.dumps({'additional': len(document['inputs']), 'merged': document['merged_count'],
                      'sha256': document['merged_sha256'], 'check': args.check}))


if __name__ == '__main__':
    main()
