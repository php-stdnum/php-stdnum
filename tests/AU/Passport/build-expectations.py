#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent eight-anchor model for synthetic PA + seven decimal positions.

APO's online-renewal guide illustrates PA1234567. The independently sourced
AGDIS Schedule 3 table 26 and Victorian Australian-passport guide give one/two
letters followed by seven digits. PA is a fixed library sampling choice, not
an allocation assertion, reserved range or proof of a fictional holder.
This builder calls neither PHP nor the passport validator or Faker.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
MASK = 2**32 - 1


def words(seed):
    state = seed & MASK
    for _ in range(7):
        state = (state + 0x6D2B79F5) & MASK
        result = ((state ^ (state >> 15)) * (state | 1)) & MASK
        result ^= (result + (((result ^ (result >> 7)) * (result | 61)) & MASK)) & MASK
        yield (result ^ (result >> 14)) & MASK


def build():
    rows = []
    for seed in [0, 1, 42, -1, -42, 2**32, -(2**63), 2**63 - 1]:
        draws = list(words(seed))
        rows.append({"seed": seed, "draws_u32": draws,
                     "value": "PA" + "".join(str(word * 10 // 2**32) for word in draws)})
    assert len(rows) == 8
    assert any(row['value'][2] == '0' for row in rows)
    return {"schema_version": 1, "prefix_policy": "PA", "local_draws": 7, "faker": rows}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    output = HERE / 'faker.generated.json'
    expected = json.dumps(build(), indent=2) + '\n'
    if args.check:
        if not output.is_file() or output.read_text() != expected:
            raise SystemExit('AU passport independent seed expectation drift')
    else:
        output.write_text(expected)
    print('AU passport: eight independent seven-draw seed anchors; ' + ('exact' if args.check else 'written'))
