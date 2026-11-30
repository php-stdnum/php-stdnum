#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent GB nine-digit grammar and nine-draw structural Faker expectations.

HM Passport Office, Basic passport checks (accessible), updated 28 January 2026:
https://www.gov.uk/government/publications/basic-passport-checks/basic-passport-checks-accessible
The Numbering sections describe nine digits for the common-format generations,
including current C and D books. Values below are constructed digit sequences,
never copied from a holder, an allocation register or an observed passport.

The chosen Faker policy consumes nine existing Mulberry32 draws, one digit each.
This Python integer model calls neither PHP nor the implementation under test.
It promises no allocation, nonassignment, uniqueness or fictitious holder.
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
        value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & MASK)) & MASK
        yield (value ^ (value >> 14)) & MASK


def build():
    valid = ["000000000", "000123456", "012345678", "123456789", "999999999"]
    for position in range(9):
        for digit in "0123456789":
            body = list("012345678")
            body[position] = digit
            valid.append("".join(body))
    valid += ["01234567" + digit for digit in "0123456789"]
    formats = ["", " ", "\t", "012 345678", "012-345678", "012.345678", "012/345678", "012,345678",
               "+012345678", "GB012345678", "Passport:012345678", "A12345678", "01234567X", "01234567<",
               "１２３４５６７８９", "١٢٣٤٥٦٧٨٩", "۰۱۲۳۴۵۶۷۸", "O12345678", "\x00012345678", "012345678\x00",
               "\x7f012345678", "\u00a0012345678", "012345678\u200b", "P<GBR" + "<" * 39 + "\n" + "<" * 44,
               "ABC1234*", "012345678*"]
    for space in [" ", "\t", "\n", "\r", "\v", "\f"]:
        formats += [space + "012345678", "012345678" + space, "0123" + space + "45678"]
    cases = [{"input": value, "valid": True, "reason": None} for value in dict.fromkeys(valid)]
    cases += [{"input": value, "valid": False, "reason": "invalid_format"} for value in dict.fromkeys(formats)]
    cases += [{"input": "0" * size, "valid": False, "reason": "invalid_length"}
              for size in [1, 2, 7, 8, 10, 11, 12, 127, 128]]
    cases += [{"input": "0" * 129, "valid": False, "reason": "input_too_large"}]
    seeds = list(range(24)) + [42, -1, -42, 2**31, 2**32 - 1, 2**32, -(2**63), 2**63 - 1]
    rows = []
    for seed in seeds:
        draws = list(words(seed, 9))
        rows.append({"seed": seed, "draws_u32": draws, "value": "".join(str(word * 10 // 2**32) for word in draws)})
    assert len(rows) == 32 and any(row["value"].startswith("0") for row in rows)
    return {"schema_version": 1, "local_draws": 9, "cases": cases, "faker": rows}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    output = HERE / "expectations.generated.json"
    data = build()
    expected = json.dumps(data, indent=2, ensure_ascii=False) + "\n"
    if args.check:
        if not output.is_file() or output.read_text() != expected:
            raise SystemExit("GB passport independent expectation drift")
    else:
        output.write_text(expected)
    print(f"GB passport: {len(data['cases'])} independent grammar cases; 32 nine-draw Faker anchors; "
          + ("exact" if args.check else "written"))
