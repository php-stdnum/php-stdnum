#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Replay frozen source-first GTIN facts, without a PHP or external-oracle call."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
EXPECTED = {8: 37, 12: 36, 13: 42, 14: 38}


def build():
    source = json.loads((ROOT / 'tests/Global/Gtin/native.generated.json').read_text())
    if source['widths'] != [8, 12, 13, 14] or len(source['official_examples']) != 8:
        raise ValueError('Frozen GS1 source fixture population changed')
    outputs = {}
    for case in source['cases']:
        width = case['width']
        rows = []

        def add(value, valid, note, reason=None):
            row = {'input': value, 'valid': valid, 'note': note}
            if reason is not None:
                row['reason'] = reason
            rows.append(row)

        for row in case['controls']:
            add(row['value'], True, 'Independent pre-code control vector; GS1 26.0 section7.9.1; no assignment claim.')
        for row in source['official_examples']:
            if row['width'] == width:
                add(row['value'], True, 'GS1 published illustration: ' + row['source_url'] + ' ' + row['source_section'] + '; no registration claim.')
        add(case['leading_zero'], True, 'Independent pre-code significant-zero construction.')
        for row in case['prefix_values']:
            add(row['value'], True, 'Independent pre-code shape; allocation and licensing are outside this structural contract.')
        for row in case['controls']:
            wrong = row['value'][:-1] + str((row['digit'] + 1) % 10)
            add(wrong, False, 'One altered final control of a pre-code vector.', 'invalid_checksum')
        for size in [width - 1, width + 1]:
            add('0' * size, False, 'Wrong declared native width; no cross-width conversion.', 'invalid_length')
        for value in ['', '0 ' + '0' * (width - 1), '0-' + '0' * (width - 1),
                      '0' * (width - 1) + 'Ａ', '0' * (width - 1) + '０', '(01)' + '0' * width]:
            add(value, False, 'Outside the native ASCII decimal grammar; no barcode parsing.', 'invalid_format')
        if len(rows) != EXPECTED[width]:
            raise ValueError('GTIN source-adjudicated fixture population changed')
        outputs[width] = (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()
    if set(outputs) != set(EXPECTED):
        raise ValueError('Missing a GTIN width')
    return outputs


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for width, content in build().items():
        target = Path(__file__).parent / f'fixtures/global-gtin{width}.json'
        if args.check:
            if not target.is_file() or target.read_bytes() != content:
                raise SystemExit(f'GTIN-{width} source-adjudicated fixture is missing or stale')
        else:
            target.write_bytes(content)
    print('153 independently expected GTIN fixture rows; no external oracle executed')


if __name__ == '__main__':
    main()
