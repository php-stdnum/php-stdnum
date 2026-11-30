#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Graphic oracle from DerivedGeneralCategory, not UnicodeData.

Produces one bit per code point and boundary samples from the Unicode Consortium
17.0.0 extracted category file. The production builder instead reads UnicodeData
and expands First/Last records; this parser has neither of those operations.
Source: https://www.unicode.org/Public/17.0.0/ucd/extracted/DerivedGeneralCategory.txt
Unicode data licence: https://www.unicode.org/license.txt
"""
import argparse
import base64
import hashlib
import json
from pathlib import Path
from urllib.request import urlopen

SOURCE = 'https://www.unicode.org/Public/17.0.0/ucd/extracted/DerivedGeneralCategory.txt'
DIGEST = 'd62e5bab70ca74f099343f71224fa051cb1fdd61a1ab45c0488c44cfc0b6102e'
HERE = Path(__file__).resolve().parent


def build(data):
    assert hashlib.sha256(data).hexdigest() == DIGEST
    graphic = bytearray(0x110000 // 8)
    categories = {}
    samples = set()
    seen = bytearray(0x110000)
    for line in data.decode().splitlines():
        payload = line.split('#')[0].strip()
        if not payload:
            continue
        encoded, category = [item.strip() for item in payload.split(';')]
        bounds = encoded.split('..')
        lo, hi = int(bounds[0], 16), int(bounds[-1], 16)
        assert 0 <= lo <= hi < 0x110000
        allowed = category[0] in 'LMNPS' or category == 'Zs'
        for point in range(lo, hi + 1):
            assert seen[point] == 0
            seen[point] = 1
            if allowed:
                graphic[point // 8] |= 1 << (point % 8)
        samples.update([lo, hi, max(0, lo - 1), min(0x10FFFF, hi + 1)])
        categories[category] = categories.get(category, 0) + hi - lo + 1
    assert sum(seen) == 0x110000
    assert categories['Cs'] == 2048 and categories['Cc'] == 65
    allowed_count = sum(byte.bit_count() for byte in graphic)
    def bit(point):
        return bool(graphic[point // 8] & 1 << (point % 8))
    assert all(bit(p) for p in [0x1C89, 0x1C8A, 0x11B60, 0x1F6D8])
    assert all(not bit(p) for p in [0x2028, 0x2029, 0xE000, 0xD800, 0x10FFFF])
    return {'schema_version': 1, 'unicode_version': '17.0.0', 'source': SOURCE, 'sha256': DIGEST,
            'codepoints': 0x110000, 'graphic_count': allowed_count, 'categories': dict(sorted(categories.items())),
            'graphic_bitmap_lsb_base64': base64.b64encode(graphic).decode(),
            'samples': [[p, bit(p)] for p in sorted(samples)]}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--source', type=Path)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    source = args.source.read_bytes() if args.source else urlopen(SOURCE, timeout=40).read()
    data = build(source)
    target = HERE / 'unicode.generated.json'
    encoded = (json.dumps(data, ensure_ascii=False, indent=2) + '\n').encode()
    if args.check:
        if target.read_bytes() != encoded:
            raise SystemExit('Independent DOI Unicode fixture drift')
    else:
        target.write_bytes(encoded)
    print(f'DOI Unicode17 independent: {data["codepoints"]} points; {data["graphic_count"]} Graphic; {len(data["samples"])} boundary samples; ' + ('exact' if args.check else 'written'))
