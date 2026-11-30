#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic CPF Faker anchors, independently of PHP and production code.

RFB REGRA_VALIDA_CPF ascending equations; mulberry32 uses Python uint32 masking.
The two bounded draws are library policy: eight digits, then a last body digit
from 0..9 excluding the sole all-repeated body when applicable. No holder or
nonassignment claim. Run --check to compare the committed artifact byte-for-byte.
"""

import argparse
import json
from pathlib import Path


def mulberry(seed):
    state = seed & 0xFFFFFFFF
    while True:
        state = (state + 0x6D2B79F5) & 0xFFFFFFFF
        t = ((state ^ (state >> 15)) * (state | 1)) & 0xFFFFFFFF
        t ^= (t + (((t ^ (t >> 7)) * (t | 61)) & 0xFFFFFFFF)) & 0xFFFFFFFF
        yield (t ^ (t >> 14)) & 0xFFFFFFFF


def controls(body):
    first = sum(int(digit) * (i + 1) for i, digit in enumerate(body)) % 11 % 10
    second = sum(int(digit) * i for i, digit in enumerate(body + str(first))) % 11 % 10
    return str(first) + str(second)


def specimen(seed):
    rng = mulberry(seed)
    prefix = f"{next(rng) * 100_000_000 // (1 << 32):08d}"
    candidates = [str(digit) for digit in range(10) if prefix != str(digit) * 8]
    body = prefix + candidates[next(rng) * len(candidates) // (1 << 32)]
    return {"seed": seed, "body": body, "controls": controls(body), "value": body + controls(body)}


def render():
    # Sparse repeated prefixes qualify the bounded exclusion branch as well as
    # normal and uint32 seed normalization. Seeds were selected arithmetically,
    # never by observing the production Faker.
    seeds = [0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, -(1 << 63), (1 << 63) - 1,
             3226272, 17820720, 17842269, 18701110, 26065716, 26111589,
             52078625, 52932901, 80257623, 102212937, 135786277, 137605885,
             157329092, 157373355, 181255348, 181296997, 185641011,
             187829766, 197727228, 221566332]
    return json.dumps([specimen(seed) for seed in seeds], indent=2) + "\n"


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    target = Path(__file__).with_name("faker.generated.json")
    expected = render()
    if args.check:
        if target.read_text() != expected:
            raise SystemExit("CPF independent Faker anchors drifted")
        print("CPF independent Faker anchors match")
    else:
        target.write_text(expected)
