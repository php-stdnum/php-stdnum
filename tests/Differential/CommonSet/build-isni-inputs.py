#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Select ISNI strings from ISO Annex A arithmetic and independent seed fixtures. Structural matches cannot establish assignment."""
import argparse
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
OUTPUT = HERE / 'isni-inputs.generated.json'
HISTORICAL_SHA256 = 'd0166000e3bc96ac78f8c80e597c75575126f6a9d45a3db008f6cb71f2998ddb'
MERGED_COUNT = 66206
MERGED_SHA256 = '50bbc43e63d6787a02659aaa9004864b6dfa8024df411dddd5565533fbc444ee'


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def grouped(value):
    return ' '.join(value[position:position + 4] for position in range(0, 16, 4))


def build(historical=None):
    names = ['tests/Differential/CommonSet/iswc-inputs.generated.json',
             'tests/Global/Isni/native.generated.json',
             'tests/Global/Isni/faker.generated.json',
             'tests/Oracle/fixtures/global-isni.json',
             'tests/Differential/CommonSet/build-isni-inputs.py']
    previous, native, faker, oracle = [json.loads((ROOT / name).read_text()) for name in names[:-1]]
    assert previous['historical_count'] == 14705 and previous['historical_sha256'] == HISTORICAL_SHA256
    assert previous['merged_count'] == 57762 and len(previous['inputs']) == 43123
    assert digest(canonical(previous['inputs'])) == previous['inputs_sha256']
    assert native['schema_version'] == faker['schema_version'] == 1
    assert native['identity'] == 'International Standard Name Identifier'
    assert native['body_width'] == 15 and native['canonical_width'] == 16
    assert native['weights'] == [10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]
    assert len(native['controls']) == 11 and len(native['positional']) == 150
    assert [r['seed'] for r in faker['rows'][:2000]] == list(range(2000))
    assert len(faker['rows']) >= 2008 and all(len(row['draws_u32']) == 15 for row in faker['rows'])
    inputs = set(previous['inputs'])
    for row in native['official_examples']:
        inputs.update([row['value'], row['printed']])
    for row in native['controls']:
        inputs.add(row['value'])
    inputs.update(native['positional'])
    inputs.update(native['boundaries'])
    # The source-adjudicated oracle fixture is an independent set of spellings,
    # not an invocation of a third-party implementation or a registry query.
    rows = oracle if isinstance(oracle, list) else oracle['rows']
    for row in rows:
        inputs.add(row['input'])
    for row in faker['rows']:
        value = row['isni']
        assert len(value) == 16 and value[:15].isascii() and value[:15].isdecimal()
        assert value[15] in '0123456789X'
        inputs.update([value, value.lower(), grouped(value), 'ISNI ' + grouped(value)])
    anchors = ['1422458635730476', '0000000000000001', '000000000000001X', '9999999999999995']
    for anchor in anchors:
        display = grouped(anchor)
        inputs.update([anchor, anchor.lower(), display, display.lower(), 'ISNI ' + anchor,
                       'ISNI ' + display, 'ISNI' + anchor, 'ISNI  ' + anchor,
                       'isni ' + anchor, 'ISNI\t' + anchor, '\u00a0' + anchor,
                       anchor + '\u2003', 'https://isni.org/isni/' + anchor,
                       'https://orcid.org/' + anchor, display.replace(' ', '-'),
                       ' ' * (128 - len(anchor)) + anchor, ' ' * (129 - len(anchor)) + anchor])
        for position in range(len(anchor)):
            for character in '0123456789XxAZaz-.\t\x00é１':
                inputs.add(anchor[:position] + character + anchor[position + 1:])
        for position in range(1, len(anchor)):
            for separator in [' ', '-', '  ', '--', ' -', '- ', '.', '\t', '/']:
                inputs.add(anchor[:position] + separator + anchor[position:])
        for length in range(1, 24):
            inputs.add((anchor + '0' * 24)[:length])
        for whitespace in [' ', '\t', '\r', '\n', '\v', '\f']:
            inputs.update([whitespace + anchor + whitespace, whitespace + 'ISNI ' + display + whitespace])
    values = sorted(inputs)
    if historical is not None:
        assert len(historical) == 14705 and digest(canonical(historical)) == HISTORICAL_SHA256
        previous_union = sorted(set(historical + previous['inputs']))
        assert len(previous_union) == 57762 and digest(canonical(previous_union)) == previous['merged_sha256']
        merged = sorted(set(historical + values))
        count, sha256 = len(merged), digest(canonical(merged))
    else:
        assert MERGED_COUNT > 57762 and MERGED_SHA256
        count, sha256 = MERGED_COUNT, MERGED_SHA256
    return {'schema': 1, 'historical_count': 14705, 'historical_sha256': HISTORICAL_SHA256,
            'sources': {name: digest((ROOT / name).read_bytes()) for name in names},
            'inputs': values, 'inputs_sha256': digest(canonical(values)),
            'merged_count': count, 'merged_sha256': sha256}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--base-inputs', type=Path, default=HERE / 'base-inputs.json')
    args = parser.parse_args()
    historical = json.loads(args.base_inputs.read_text())
    document = build(historical)
    if historical is not None and MERGED_COUNT:
        assert document['merged_count'] == MERGED_COUNT and document['merged_sha256'] == MERGED_SHA256
    expected = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_bytes() != expected:
            raise SystemExit('The explicit ISNI comparison corpus is missing or stale.')
    else:
        OUTPUT.write_bytes(expected)
    print(len(document['inputs']), 'explicit ISNI/prior inputs; qualified union', document['merged_count'], document['merged_sha256'])


if __name__ == '__main__':
    main()
