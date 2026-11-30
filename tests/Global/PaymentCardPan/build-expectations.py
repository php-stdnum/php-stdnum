#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Finite sandbox-specimen sampler, independently modelled before production.

Only these exact four PAN strings are copied from Visa Acceptance Testing Guide
https://developer.visaacceptance.com/hello-world/testing-guide.html
accessed 2026-11-11. No expiry, CVV, brand or other card record is retained.
The source qualifies its listed numbers for sandbox testing only. Selection
never constructs another number or assigns an IIN, account or payment identity.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SPECIMENS = ["4111111111111111", "5555555555554444", "378282246310005", "6011111111111117"]
MASK = 2**32 - 1


def first_word(seed):
    state = ((seed & MASK) + 0x6D2B79F5) & MASK
    word = ((state ^ (state >> 15)) * (state | 1)) & MASK
    word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK
    return (word ^ (word >> 14)) & MASK


def remainder(value):
    table = "0246813579"
    return sum(int(digit if index % 2 == 0 else table[int(digit)])
               for index, digit in enumerate(reversed(value))) % 10


def complete(body):
    return next(body + str(control) for control in range(10) if remainder(body + str(control)) == 0)


def native():
    examples = ["49927398716", "6123451234567893", "4111111111111111", "5555555555554444",
                "378282246310005", "6011111111111117", "50339619890917", "586824160825533338", "6759560045005727054"]
    valid = list(examples)
    for length in range(10, 20):
        valid.append("0" * length)
        valid.append(complete("0" * (length - 2) + "1"))
        for position in range(length - 1):
            for digit in "0123456789":
                body = "0" * position + digit + "0" * (length - 2 - position)
                valid.append(complete(body))
    cases = [{"input": value, "valid": True, "reason": None} for value in dict.fromkeys(valid)]
    cases.extend({"input": "0" * length, "valid": False, "reason": "invalid_length"}
                 for length in [1, 7, 8, 9, 20, 21, 127, 128])
    cases.extend({"input": value, "valid": False, "reason": "invalid_format"}
                 for value in ["", " ", "4111 1111 1111 1111", "4111-1111-1111-1111", "+4111111111111111",
                               "PAN4111111111111111", "411111111111111X", "４１１１１１１１１１１１１１１１", "٤١١١١١١١١١١١١١١١",
                               "4111111111111111\0", "\t4111111111111111", "4111111111111111\n"])
    cases.append({"input": "4111111111111112", "valid": False, "reason": "invalid_checksum"})
    return {"schema_version": 1, "official_examples": examples, "cases": cases}


def build():
    assert all(remainder(value) == 0 and 10 <= len(value) <= 19 for value in SPECIMENS)
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                                4294967338, -9223372036854775808, 9223372036854775807]
    rows = []
    for seed in seeds:
        word = first_word(seed)
        index = word * len(SPECIMENS) // 2**32
        rows.append({"seed": seed, "draw_u32": word, "index": index, "value": SPECIMENS[index]})
    assert {row["index"] for row in rows} == set(range(4))
    return {"schema_version": 1, "local_draws": 1, "specimens": SPECIMENS, "rows": rows}


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    for path, value in [(HERE / "faker.generated.json", build()), (HERE / "native.generated.json", native())]:
        expected = json.dumps(value, indent=2) + "\n"
        if args.check:
            if not path.is_file() or path.read_text() != expected:
                raise SystemExit("PAN expectation drift: " + str(path))
        else:
            path.write_text(expected)
    print("PAN independent sandbox selection: 4 exact published specimens; 2008 seeds; one draw; "
          + ("exact" if args.check else "written"))
