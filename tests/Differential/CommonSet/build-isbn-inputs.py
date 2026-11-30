#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Collect ISBN format examples. Published agency illustrations and synthetic specimens retain their separate source identities."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'isbn-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 25678
MERGED_SHA256 = 'e9e7fe6c0ade679b444e4951df4fea14a0e9883b7c16eaf997e3124df966c155'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def build(historical=None):
    names = ['tests/Differential/CommonSet/gtin-inputs.generated.json',
             'tests/Global/Isbn/native.generated.json',
             'tests/Global/Isbn/faker.generated.json',
             'tests/Differential/CommonSet/build-isbn-inputs.py']
    previous, native, faker = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 20907 and len(previous['inputs']) == 6228
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1 and faker['local_draws'] == 8
    assert len(faker['rows']) == 2008 and [r['seed'] for r in faker['rows'][:2000]] == list(range(2000))
    inputs = set(previous['inputs'])
    for key in ['controls10', 'controls13', 'official_examples', 'prefixes', '979_groups']:
        inputs.update(r['value'] for r in native[key])
    for key in ['positional10', 'positional13', 'unallocated_policy']:
        inputs.update(native[key])
    for row in native['conversions'] + faker['rows']:
        inputs.update([row['isbn10'], row['isbn13']])
    inputs.add(native['ismn']['value'])
    inputs.update([native['zero10'], native['zero13']])
    for width, anchor in [(10, native['zero10']), (13, native['zero13'])]:
        assert len(anchor) == width
        for position in range(width):
            for c in '0123456789xXAZ-.\t\x00é１':
                inputs.add(anchor[:position] + c + anchor[position + 1:])
        for position in range(1, width):
            for separator in [' ', '-', '  ', '--', ' -', '- ', '.', '\t']:
                inputs.add(anchor[:position] + separator + anchor[position:])
        for length in range(1, 20):
            inputs.add((anchor + '0' * 20)[:length])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.add(whitespace + anchor + whitespace)
        inputs.update(['', 'ISBN' + anchor, 'ISBN ' + anchor, 'ISBN-' + str(width) + ': ' + anchor,
                       '\u00a0' + anchor, anchor + '\u2003', ' ' * (128 - width) + anchor,
                       ' ' * (129 - width) + anchor, '-'.join(anchor), ' '.join(anchor)])
    # Terminal X and lowercase x are separate spellings; body X is lexical refusal.
    x = next(r['value'] for r in native['controls10'] if r['digit'] == 10)
    inputs.update([x, x[:-1] + 'x', x[:-1] + '-X', x[:-1] + ' x', x[:4] + 'X' + x[5:]])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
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
            raise SystemExit('The explicit ISBN comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ISBN/prior inputs; qualified union', document['merged_count'])


if __name__ == '__main__':
    main()
