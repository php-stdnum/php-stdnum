#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect ISSN format and arithmetic specimens. Structural examples do not establish publication status."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'issn-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 30797
MERGED_SHA256 = 'e3667e929aed6720229640c6b4d0c7d4619e74fa3853e3e7c7a330b8e6013252'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def gtin13(issn):
    # Separate complete GS1 equation, with an independent left-oriented sum.
    body = '977' + issn[:7] + '00'
    total = sum(int(c) * (1 if i % 2 == 0 else 3) for i, c in enumerate(body))
    return body + str((-total) % 10)


def build(historical=None):
    names = ['tests/Differential/CommonSet/isbn-inputs.generated.json',
             'tests/Global/Issn/native.generated.json',
             'tests/Global/Issn/faker.generated.json',
             'tests/Differential/CommonSet/build-issn-inputs.py']
    previous, native, faker = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 25678 and len(previous['inputs']) == 11011
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1 and faker['local_draws'] == 7
    assert len(native['official_examples']) == 5 and len(native['controls']) == 11
    assert len(native['conversions']) == 80 and len(faker['rows']) == 2008
    assert [r['seed'] for r in faker['rows'][:2000]] == list(range(2000))
    assert all(len(row['draws_u32']) == 7 for row in faker['rows'])
    inputs = set(previous['inputs'])
    for key in ['controls', 'official_examples']:
        inputs.update(r['value'] for r in native[key])
    for key in ['positional', 'zero_boundaries', 'leading9']:
        inputs.update(native[key])
    for row in native['conversions']:
        inputs.update([row['issn'], row['gtin13']])
    for row in faker['rows']:
        inputs.update([row['issn'], gtin13(row['issn'])])
    inputs.update(native['gs1_discrepancy'][key] for key in ['source_issn', 'constructed_correction', 'gtin13'])
    # Lexical refusals and tolerance seams do not depend on a parser verdict.
    for anchor in ['03178471', '1050124X', '00000000', '99999994']:
        assert len(anchor) == 8
        separated = anchor[:4] + '-' + anchor[4:]
        inputs.update([anchor, separated, 'ISSN ' + anchor, 'ISSN ' + separated,
                       'ISSN' + anchor, 'ISSN  ' + separated, 'issn ' + separated,
                       'ISSN\t' + separated, 'ISSN- ' + separated,
                       'ISSN ' + separated + ' ISSN', 'ISSN ISSN ' + separated,
                       '\u00a0' + anchor, anchor + '\u2003',
                       ' ' * 120 + anchor, ' ' * 121 + anchor])
        for position in range(8):
            for character in '0123456789xXAZ-.\t\x00é１':
                inputs.add(anchor[:position] + character + anchor[position + 1:])
        for position in range(1, 8):
            for separator in [' ', '-', '  ', '--', ' -', '- ', '.', '\t', '/']:
                inputs.add(anchor[:position] + separator + anchor[position:])
        for length in range(1, 18):
            inputs.add((anchor + '0' * 20)[:length])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.update([whitespace + anchor + whitespace,
                           whitespace + 'ISSN ' + separated + whitespace])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        previous_union = sorted(set(historical + previous['inputs']))
        assert len(previous_union) == 25678 and digest(canonical(previous_union)) == previous['merged_sha256']
        merged = sorted(set(historical + values))
        merged_count, merged_hash = len(merged), digest(canonical(merged))
    else:
        merged_count, merged_hash = MERGED_COUNT, MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': values, 'inputs_sha256': digest(canonical(values)),
            'merged_count': merged_count, 'merged_sha256': merged_hash}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    historical = json.loads(args.base_inputs.read_text())
    document = build(historical)
    if historical is not None:
        assert document['merged_count'] == MERGED_COUNT and document['merged_sha256'] == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_bytes() != expected:
            raise SystemExit('The explicit ISSN comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ISSN/prior inputs; qualified union', document['merged_count'])


if __name__ == '__main__':
    main()
