#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Reproduce the matična Faker anchors without PHP code.

The six positional draws use the project's existing mulberry32 contract; the
control follows Government decree30/2019 art11. No production module is read.
"""
import json

MASK = 2**32 - 1


def digits(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        value = state
        value = ((value ^ (value >> 15)) * (value | 1)) & MASK
        value = (value ^ (value + (((value ^ (value >> 7)) * (value | 61)) & MASK))) & MASK
        yield (((value ^ (value >> 14)) & MASK) * 10) // 2**32


def entity(seed):
    stream = digits(seed)
    draws = 0
    while True:
        body = [next(stream) for _ in range(6)]
        draws += 6
        remainder = sum(digit * (7 - position) for position, digit in enumerate(body)) % 11
        if remainder:
            control = 0 if remainder == 1 else 11 - remainder
            return {'seed': seed, 'value': ''.join(map(str, body)) + str(control) + '000', 'draws': draws}


if __name__ == '__main__':
    print(json.dumps([entity(seed) for seed in [0, 1, 2, 42, 99, -1, 2147483647]], indent=2))
