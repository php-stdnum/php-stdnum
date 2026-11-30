#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build KRS, W-IdNr, RSIN and MERSIS cases from the primary rules in Polish National Court Register number / German Wirtschafts-Identifikationsnummer / Dutch RSIN / Turkish MERSİS number."""
import argparse
import json
from pathlib import Path

FIXTURES = Path(__file__).parent / "fixtures"


def write(name, source_reference, cases, check):
    seen = {}
    for value, reason in cases:
        if value in seen and seen[value] != reason:
            raise ValueError(f"conflicting expectation for {name}: {value!r}")
        seen[value] = reason
    rows = [
        {"input": value, "valid": reason is None, "reason": reason, "source_reference": source_reference,
         "oracles": {"python": {"version": "2.2", "available": False},
                     "javascript": {"version": "1.16.0", "available": False}}}
        for value, reason in seen.items()
    ]
    target = FIXTURES / f"{name}.json"
    content = json.dumps(rows, indent=4) + "\n"
    if check:
        if target.read_text() != content:
            raise SystemExit(f"Fixture drift: {name}")
    else:
        target.write_text(content)


def fixed_decimal_cases(width, positive):
    cases = [(value, None) for value in positive]
    cases += [("0" * length, "invalid_length") for length in (1, width-1, width+1, 128)]
    cases += [(value, "invalid_format") for value in ("", "９" * width, "+" + "1" * (width-1),
                                                      " " + positive[0], positive[0] + "\n")]
    for pos in range(width):
        cases.append((positive[0][:pos] + "A" + positive[0][pos+1:], "invalid_format"))
    return cases


def krs():
    # MoJ S24 guide illustrates the first spelling on a demonstration form.
    cases = fixed_decimal_cases(10, ["0000000001", "0000000000", "9999999999", "0123456789"])
    cases += [(x, "invalid_format") for x in ("KRS0000000001", "00-00000001", "00 0000 0001")]
    return cases


def widnr():
    # BZSt press/FAQ example plus FSAK's fourteen decimal positions after DE.
    base = "DE123456789"
    positive = [base, base + "-00001", base + "00001", base + "-00002",
                "DE000000000", "DE00000000000000", "DE999999999-99999"]
    cases = [(value, None) for value in positive]
    cases += [("DE" + "1" * n, "invalid_length") for n in (1, 8, 10, 12, 13, 16, 126)]
    cases += [(x, "invalid_format") for x in ("", "de123456789", "123456789", "AT123456789",
                                             "DE12345678A", "DE123456789\n", "DE１２３４５６７８９",
                                             base + "_00001", base + "1234-", base + "0-0000")]
    for pos in range(9):
        cases.append((base[:pos+2] + "-" + base[pos+2:] + "00001", "invalid_format"))
    for pos in range(5):
        suffix = "01234"
        cases.append((base + "-" + suffix[:pos] + "X" + suffix[pos+1:], "invalid_format"))
    return cases


# Exact owner.rsin values from the seven fictitious NV, BV and stichting
# profiles in the Chamber's documented test register, in its table order.
RSIN_TEST_REGISTRATIONS = [
    "857567433", "992235534", "857587973", "992760562",
    "858311537", "992652820", "990983419",
]


def rsin():
    cases = fixed_decimal_cases(9, [*RSIN_TEST_REGISTRATIONS, "001212126", "000000000"])
    cases += [(value[:4] + " " + value[4:6] + " " + value[6:], None)
              for value in RSIN_TEST_REGISTRATIONS]
    cases += [(x, "invalid_format") for x in ("001 21 2126", "0012  12 126", "0012-12-126",
                                             "0012.12.126", "0012 12 12", "0012 12126")]
    # Independent equation from Tax Administration 0014.1. Test every terminal
    # digit for bodies with different residues, including the impossible ten.
    for prefix in ("00000001", "00000005", "00000009", "11111111", "98765432"):
        residue = sum((9-i)*int(digit) for i, digit in enumerate(prefix)) % 11
        cases += [(prefix + str(d), None if d == residue else "invalid_checksum") for d in range(10)]
    return cases


def mersis():
    cases = fixed_decimal_cases(16, ["0000000000000000", "0123456789000007",
                                    "9876543210123456", "9999999999999999"])
    cases += [(x, "invalid_format") for x in ("MERSIS0000000000000000", "0123-4567-8900-0007")]
    return cases


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    write("pl-krs", 'docs/reference/pl.md#pl-krs-provenance', krs(), args.check)
    write("de-widnr", 'docs/reference/de.md#de-widnr-provenance', widnr(), args.check)
    write("nl-rsin", 'docs/reference/nl.md#nl-rsin-provenance', rsin(), args.check)
    write("tr-mersis", 'docs/reference/tr.md#tr-mersis-provenance', mersis(), args.check)
