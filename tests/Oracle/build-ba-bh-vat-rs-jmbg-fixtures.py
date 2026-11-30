#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent boundaries from the issuing instruments in Bahraini VAT account number / Bosnian and Herzegovinian indirect-tax registration number / Serbian unique master citizen number."""

import argparse
import json
from pathlib import Path


def lexical_errors(sample):
    for offset in range(len(sample)):
        yield sample[:offset] + "X" + sample[offset + 1:], "invalid_format"
    for spelling in ("", sample + "\n", sample + "\0", " " + sample, sample + " ",
                     sample[:4] + "-" + sample[4:], "０" + sample[1:]):
        yield spelling, "invalid_format"
    for size in (1, len(sample) - 1, len(sample) + 1, 128):
        yield "7" * size, "invalid_length"


def bahrain():
    # NBR's national payment guide specifies the complete 15-digit field.
    # The registration guide distinguishes the ten-digit VAN. The institutional
    # certificates contain several prefixes, without an exhaustive allocation rule.
    for prefix in ("00", "20", "21", "22", "90", "99"):
        yield prefix + "0000000710003", None
    for check in "0123456789":
        yield "200000001" + check + "99999", None
    yield "0" * 15, None
    yield "2000000007", "invalid_length"
    yield "BH200000000710003", "invalid_format"
    yield from lexical_errors("200000000710003")


def bosnia():
    # UIO 51/12 arts. 19–23: entity PIB/JIB route and independently formed 41
    # base. The e-books instructions use all zeros for an import/export marker.
    for text in ("000000000001", "000000000010", "100000000017", "200000000017",
                 "300000000017", "400000000017", "950000000017", "999999999999"):
        yield text, None
    for digit in "0123456789":
        yield "19999999700" + digit, None
    yield "0" * 12, "invalid_component"
    yield "4100000000017", "invalid_length"
    yield "BA100000000017", "invalid_format"
    yield from lexical_errors("100000000017")


def serbia():
    # The three successful worked examples are the Federal Executive Council's
    # unnamed illustrative 1939 births, Gazette 36/77, item 480, pp. 1433–34.
    for text in ("1001939010017", "2001939010010", "2201939010028"):
        yield text, None
    # The year suffix admits any calendar-compatible millennium. The registry
    # also retains former SFRJ areas; the 2018 act names consular area 70.
    for text in ("2902000704998", "2902200715007", "2902400809990",
                 "3112999990000", "3004999179991", "0101000000000",
                 "3101000705000", "2902004700017", "0101999919999"):
        yield text, None
    for digit in "0123456789":
        yield "010199971007" + digit, None
    for date in ("0001000", "3201000", "0100000", "0113000", "3104000",
                 "3106000", "3109000", "3111000", "3002000", "2902001",
                 "2902100", "2902900", "0000000"):
        yield date + "710001", "invalid_date"
    yield from lexical_errors("2902000704998")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    for key, source_reference, build in (("bh-vat", "docs/reference/bh.md#bh-vat-provenance", bahrain), ("ba-vat", "docs/reference/ba.md#ba-vat-provenance", bosnia),
                            ("rs-jmbg", "docs/reference/rs.md#rs-jmbg-provenance", serbia)):
        path = Path(__file__).with_name("fixtures") / (key + ".json")
        old = json.loads(path.read_text()) if path.exists() else []
        observed = {row["input"]: row["oracles"] for row in old if "oracles" in row}
        rows = []
        for text, reason in build():
            row = dict(input=text, valid=reason is None, reason=reason, source_reference=source_reference)
            if text in observed:
                row["oracles"] = observed[text]
            rows.append(row)
        if len({row["input"] for row in rows}) != len(rows):
            raise ValueError(f"Duplicate input for {key}")
        encoded = json.dumps(rows, ensure_ascii=False, indent=4) + "\n"
        if args.check:
            if path.read_text() != encoded:
                raise SystemExit(f"Fixture drift for {key}")
        else:
            path.write_text(encoded)
        print(key, len(rows))


if __name__ == "__main__":
    main()
