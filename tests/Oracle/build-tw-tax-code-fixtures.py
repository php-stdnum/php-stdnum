#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Taiwan MOF, Information on TINs, section II.3. Expected results predate PHP."""

import argparse
import json
from pathlib import Path


def cases():
    # Chunghwa Post's CRS-I form gives both of these examples for 25 October 1985.
    for text in ("9851025", "19851025DA"):
        yield text, None

    # All remaining examples are synthetic. In a two-digit year, 00 admits
    # 29 February in a century divisible by 400; 01 never admits 29 February.
    for text in ("9000229", "9040229", "9991231", "9010101", "9261231", "9901019",
                 "00120101XY", "18040229ZA", "19000228QZ", "19960229az",
                 "20000229QX", "20010430Mi"):
        yield text, None

    for text in ("9000000", "9991301", "9020431", "9010229", "9040230", "9040012",
                 "9991200", "00000101XY", "19000229AZ", "00040230AA", "20001131AA",
                 "20001301ZZ", "20010100AA", "20000132AA", "99991231ZZ"):
        yield text, "invalid_date"

    for text in ("8000229", "0000229", "90Z0229", "9000Q29", "900022Z",
                 "200A0229QQ", "2000Q229QQ", "2000022XQQ", "20000229Q0",
                 "200002291X", "2000022910", "0002290199",
                 "20000229ØX", "20000229ßQ", "２００００２２９ＱＸ", "9000229\x00",
                 "9000229\n", " 9000229", "2000-02-29QX", "20000229Q X", ""):
        yield text, "invalid_format"

    for length in (1, 6, 8, 9, 11, 128):
        yield "9" * length, "invalid_length"


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    path = Path(__file__).with_name("fixtures") / "tw-tax-code.json"
    previous = json.loads(path.read_text()) if path.exists() else []
    observations = {row["input"]: row["oracles"] for row in previous if "oracles" in row}
    rows = []
    for text, reason in cases():
        row = dict(input=text, valid=reason is None, reason=reason, source_reference="docs/reference/tw.md#tw-tax-code-provenance")
        if text in observations:
            row["oracles"] = observations[text]
        rows.append(row)
    if len({row["input"] for row in rows}) != len(rows):
        raise ValueError("Duplicate Taiwanese tax-code fixture.")
    encoded = json.dumps(rows, ensure_ascii=False, indent=4) + "\n"
    if args.check:
        if path.read_text() != encoded:
            raise SystemExit("Taiwanese tax-code fixture drift")
    else:
        path.write_text(encoded)
    print("tw-tax-code", len(rows))


if __name__ == "__main__":
    main()
