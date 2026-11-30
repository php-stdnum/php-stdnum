#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select EORI boundary values from published examples, synthetic constructions and lexical probes."""
import argparse
import hashlib
import importlib.util
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'eori-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
PREVIOUS_COUNT = 145464
PREVIOUS_SHA256 = '93a2c42a7afc36fab595da38f097e20422fb349f05832947e3e24040d6c67ae7'
MERGED_COUNT = 163856
MERGED_SHA256 = '1480ade05f01fd65c9cc1538d1d06ef3280b237461cb33becf67184c938d5428'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/gs1-key-inputs.generated.json',
             'tests/EU/Eori/source-vectors.json', 'tests/EU/Eori/native.generated.json',
             'tests/Differential/CommonSet/build-eori-inputs.py']
    previous, native, fixtures = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == PREVIOUS_COUNT and previous['merged_sha256'] == PREVIOUS_SHA256
    assert len(previous['inputs']) == 130829 and digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert len(native['official']) == 4 and len(native['eu_prefixes']) == 27
    values = set(previous['inputs'])
    assert fixtures['schema_version'] == 1 and len(fixtures['rows']) >= 3000
    values.update(row['input'] for row in fixtures['rows'])
    for prefix in ['DE', 'RO', 'GB', 'XI']:
        for position in range(15):
            for codepoint in range(0x21, 0x7f):
                body = '0' * position + chr(codepoint) + '0' * (14 - position)
                values.add(prefix + body)
    anchors = [row['value'] for row in native['official'] + native['constructed']]
    anchors += ['DE135792460', 'RO11111110', 'PT111111110', 'GR060000009', 'EL060000009']
    for first in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        for second in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
            values.add(first + second + '000000000000')
    for prefix in native['eu_prefixes'] + ['GB', 'XI', 'EL', 'EU', 'UK', 'NO', 'CH', 'US']:
        for width in range(18):
            for body in ['0' * width, '9' * width, 'A' * width, 'a' * width]:
                values.add(prefix + body)
        for body in ['0123456789ABCDE', '0123456789abcde', 'Aa0', 'TUS000000000001', 'US000TEST']:
            values.add(prefix + body)
    for raw in anchors:
        values.update([raw, raw.lower(), raw[:2].lower() + raw[2:], raw[:2] + raw[2:].lower(),
                       raw[:2], raw[2:], raw[1:], raw[:-1], raw + '0', '0' + raw])
        for whitespace in [' ', '\t', '\n', '\r', '\v', '\f', '\u00a0', '\u2003']:
            values.update([whitespace + raw, raw + whitespace, whitespace + raw + whitespace,
                           raw[:2] + whitespace + raw[2:]])
        for position in range(len(raw)):
            for separator in [' ', '-', '.', '/', '\x00']:
                values.add(raw[:position] + separator + raw[position:])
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
        assert OUTPUT.read_bytes() == expected, 'The EORI comparison input artifact drifted.'
    else:
        OUTPUT.write_bytes(expected)
    print(json.dumps({'additional_inputs': len(document['inputs']), 'merged_count': document['merged_count'],
                      'merged_sha256': document['merged_sha256']}))


if __name__ == '__main__':
    main()
