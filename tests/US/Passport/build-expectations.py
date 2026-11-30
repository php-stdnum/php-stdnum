#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent US passport Faker vectors.

This is a structural generator, not an allocation or nonexistence oracle.
The agreed stream is one mulberry32 letter draw, then eight decimal draws.
Integer arithmetic computes exact rational floors independently of PHP floats
and its split 32-bit multiplication implementation. No runtime PHP is called.
"""

import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
MASK = 2**32 - 1


def words(seed, count):
    state = seed & MASK
    for _ in range(count):
        state = (state + 0x6D2B79F5) & MASK
        value = ((state ^ (state >> 15)) * (state | 1)) & MASK
        value = (value ^ (value + (((value ^ (value >> 7)) * (value | 61)) & MASK))) & MASK
        yield (value ^ (value >> 14)) & MASK


def build():
    # Existing portable PRNG reference word and integer-range anchor.
    assert list(words(42, 1)) == [2581720956]
    assert list(words(42, 1))[0] * 1000 // 2**32 == 601
    rows = []
    for seed in range(32):
        stream = list(words(seed, 9))
        value = chr(ord('A') + stream[0] * 26 // 2**32)
        value += ''.join(str(word * 10 // 2**32) for word in stream[1:])
        rows.append({'seed': seed, 'value': value})
    assert len(rows) == 32 and len({row['value'] for row in rows}) == 32
    return {'schema_version': 1, 'draws': 9, 'rows': rows}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = HERE / 'faker.generated.json'
    expected = json.dumps(build(), indent=2) + '\n'
    if args.check:
        if not target.is_file() or target.read_text() != expected:
            raise SystemExit('US passport independent Faker expectation drift')
    else:
        target.write_text(expected)
    print('US passport: 32 independent structural Faker anchors; ' + ('exact' if args.check else 'written'))
