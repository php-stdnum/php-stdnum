#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Authority-derived fixtures for the taxpayer fields in Paraguay Registro Único de Contribuyentes / Belarusian Учетный номер плательщика / Albanian registered-subject NIPT / NUIS."""
import argparse
import json
from pathlib import Path

DIRECTORY = Path(__file__).parent / "fixtures"
FORMAT = "invalid_format"
LENGTH = "invalid_length"
CHECKSUM = "invalid_checksum"


def invalid_spellings(example):
    for candidate in ("", " " + example, example + "\n", example + "\x00",
                      example[:2] + "-" + example[2:], "０" + example[1:]):
        yield candidate, FORMAT


def ruc_verifier(body):
    # SET: express the suffix in ASCII decimal, then align the units
    # digit with factor two. A three-to-eight-character RUC never wraps.
    digits = "".join(letter if letter.isdigit() else str(ord(letter)) for letter in body)
    remainder = sum(int(digit) * (len(digits) + 1 - i)
                    for i, digit in enumerate(digits)) % 11
    return "00987654321"[remainder]


def ruc_cases():
    # SIFEN manual v150 §10.1, example D101/D102, outside the 44-character CDC.
    assert ruc_verifier("44444401") == "7"
    yield from invalid_spellings("44444401")
    bodies = ["44444401", "50000000", "80000000", "00000001", "000",
              "100", "1000", "10000", "100000", "1000000", "99999999"]
    bodies += ["10" + char for char in "ABCD"] + ["9999999" + char for char in "ABCD"]
    bodies += [str(80000330 + n) for n in range(11)]
    for body in bodies:
        yield body, None
        for verifier in "0123456789":
            yield body + "-" + verifier, None if verifier == ruc_verifier(body) else CHECKSUM
    for short_or_long in ("1", "99", "1A", "123456789", "99999999A", "1" * 128):
        yield short_or_long, LENGTH
    for bad in ("4.444.401-7", "44444401-", "44444401-07", "-44444401", "12AE",
                "12E", "12a", "A00", "0000-０", "444444017-1-1", "12\t3", "A12345678Z"):
        yield bad, FORMAT


def unp_cases():
    # FNS/CIS Belarus table prints BB9999999. MNS publishes 123456789
    # in its fictional 2026 marketplace electronic filing example.
    for sample in ("BB9999999", "123456789", "000000000", "999999999",
                   "AA0000000", "ZZ9999999"):
        yield sample, None
    for digit in "0123456789":
        yield "00012345" + digit, None
        yield "ZZ123456" + digit, None
    yield from invalid_spellings("BB9999999")
    for bad in ("1A1234567", "A11234567", "AAA123456", "12345A789",
                "BB123456A", "АА1234567", "aa1234567", "bb9999999", "0" * 8 + " "):
        yield bad, FORMAT
    for sized in ("A", "BB999999", "00000000", "BB99999999", "0000000000", "1" * 128):
        yield sized, LENGTH


def nipt_cases():
    # Jurisdiction-supplied OECD tax number sheet, specifically the taxable
    # enterprise field. The example differs from its civil-register NID example.
    yield "J12345678N", None
    for letter in "ABCDEFGHIJKLMNOPQRSTUVWXYZ":
        yield letter + "00000000Z", None
        yield "M99999999" + letter, None
    yield from invalid_spellings("J12345678N")
    for i in range(1, 9):
        yield "J" + "0" * (i - 1) + "J" + "0" * (8 - i) + "N", FORMAT
    for bad in ("012345678N", "J123456780", "j12345678N", "J12345678n",
                "J 12345678N", "Ј12345678N"):
        yield bad, FORMAT
    for sized in ("K", "J1234567N", "J123456789N", "0" * 128):
        yield sized, LENGTH


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    options = parser.parse_args()
    for name, source_reference, cases in [("py-ruc", "docs/reference/py.md#py-ruc-provenance", ruc_cases), ("by-unp", "docs/reference/by.md#by-unp-provenance", unp_cases),
                             ("al-nipt", "docs/reference/al.md#al-nipt-provenance", nipt_cases)]:
        path = DIRECTORY / (name + ".json")
        existing = json.loads(path.read_text()) if path.exists() else []
        rows = [dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
                for value, reason in cases()]
        if len({r["input"] for r in rows}) != len(rows):
            raise ValueError("Duplicate case in " + name)
        if options.check:
            if [{k: v for k, v in r.items() if k != "oracles"} for r in existing] != rows:
                raise SystemExit("Source fixture drift: " + name)
        else:
            oracles = {r["input"]: r["oracles"] for r in existing if "oracles" in r}
            for row in rows:
                if row["input"] in oracles:
                    row["oracles"] = oracles[row["input"]]
            path.write_text(json.dumps(rows, ensure_ascii=False, indent=4) + "\n")


if __name__ == "__main__":
    main()
