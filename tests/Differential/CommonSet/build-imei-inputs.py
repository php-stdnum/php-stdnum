#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect IMEI and IMEISV boundaries from specification fixtures, synthetic seeds and lexical probes."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'imei-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
PREVIOUS_COUNT = 163856
PREVIOUS_SHA256 = '1480ade05f01fd65c9cc1538d1d06ef3280b237461cb33becf67184c938d5428'
MERGED_COUNT = 175916
MERGED_SHA256 = 'd004252e77e0d26d3e18679c2cc816606d66a7ca82f840f6675592c74c9b5405'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/eori-inputs.generated.json',
             'tests/Global/Imei/native.generated.json', 'tests/Global/Imeisv/native.generated.json',
             'tests/Global/Imei/faker.generated.json', 'tests/Global/Imeisv/faker.generated.json',
             'tests/Differential/CommonSet/build-imei-inputs.py']
    previous = json.loads((ROOT / names[0]).read_text())
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == PREVIOUS_COUNT and previous['merged_sha256'] == PREVIOUS_SHA256
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    values = set(previous['inputs'])
    anchors = []
    for short, source, seeds in [('imei', names[1], names[3]), ('imeisv', names[2], names[4])]:
        document = json.loads((ROOT / source).read_text())
        assert document['official_examples'] and document['boundaries']
        for key in ['official_examples', 'boundaries', 'controls']:
            for index, row in enumerate(document.get(key, [])):
                if isinstance(row, str):
                    values.add(row)
                    anchors.append(row)
                    continue
                for field in ['input', 'imei', 'imeisv']:
                    if isinstance(row.get(field), str):
                        values.add(row[field])
                        if field == short and (key != 'boundaries' or index % 99 == 0):
                            anchors.append(row[field])
        generated = json.loads((ROOT / seeds).read_text())
        assert len(generated['rows']) >= 2000
        values.update(row[short] for row in generated['rows'])
    # Independent shape probes: preserve every leading zero and positional boundary.
    anchors += ['0' * 15, '0' * 16, '0000000000000001', '260531793113837', '9042015602576342']
    for raw in sorted(set(anchors)):
        values.update([raw, raw[1:], raw[:-1], raw + '0', '0' + raw, raw[:14]])
        for position in range(len(raw)):
            for digit in '0123456789':
                values.add(raw[:position] + digit + raw[position + 1:])
            for invalid in ['A', 'x', '-', '.', ' ', '\x00', '１', '١']:
                values.add(raw[:position] + invalid + raw[position + 1:])
        for whitespace in [' ', '\t', '\n', '\r', '\v', '\f', '\u00a0', '\u2003']:
            values.update([whitespace + raw, raw + whitespace, whitespace + raw + whitespace])
        for length in [127, 128, 129]:
            values.add(' ' * (length - len(raw)) + raw)
        values.update(['IMEI ' + raw, 'IMEISV ' + raw, 'urn:gsma:imei:' + raw,
                       raw[:8] + '-' + raw[8:14] + '-' + raw[14:],
                       raw[:8] + ' ' + raw[8:14] + ' ' + raw[14:],
                       'urn:gsma:imei:' + raw[:8] + '-' + raw[8:14] + '-' + raw[14:]])
    for width in range(20):
        values.update([str(digit) * width for digit in range(10)])
    for tac in ['00000000', '99999999', '01000000', '26053179', '90420156']:
        for snr in ['000000', '000001', '999999', '025763']:
            for svn in ['00', '01', '09', '10', '98', '99']:
                values.add(tac + snr + svn)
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
