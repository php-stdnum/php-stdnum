#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent REGON expectations from GUS BIR's published control algorithm.

No PHP source, validator, Faker, dependency, or third-party stdnum is imported.
The coefficient polynomials below are the positional rules published in GUS's
isRegonValid, not a transcription of its executable implementation. See README.
"""

import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parent
MASK = (1 << 32) - 1


def check9(body):
    a, b, c, d, e, f, g, h = map(int, body)
    return str((8*a + 9*b + 2*c + 3*d + 4*e + 5*f + 6*g + 7*h) % 11 % 10)


def check14(body):
    a, b, c, d, e, f, g, h, i, j, k, l, m = map(int, body)
    return str((2*a + 4*b + 8*c + 5*d + 0*e + 9*f + 7*g + 3*h + 6*i + j + 2*k + 4*l + 8*m) % 11 % 10)


def entity(body):
    return body + check9(body)


def local(parent, serial):
    body = parent + serial
    return body + check14(body)


def words(seed, count):
    state = seed & MASK
    result = []
    for _ in range(count):
        state = (state + 0x6D2B79F5) & MASK
        first = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed = (first ^ (first + (((first ^ (first >> 7)) * (first | 61)) & MASK))) & MASK
        result.append((mixed ^ (mixed >> 14)) & MASK)
    return result


def make_native():
    controls9 = {}
    controls14 = {}
    for n in range(200):
        body = f"{n:08d}"
        residue = sum(int(x)*w for x, w in zip(body, (8, 9, 2, 3, 4, 5, 6, 7))) % 11
        controls9.setdefault(residue, {"body": body, "remainder": residue, "control": check9(body)})
        parent = entity("12345678")
        body14 = parent + f"{n:04d}"
        residue14 = sum(int(x)*w for x, w in zip(body14, (2, 4, 8, 5, 0, 9, 7, 3, 6, 1, 2, 4, 8))) % 11
        controls14.setdefault(residue14, {"body": body14, "remainder": residue14, "control": check14(body14)})
    assert set(controls9) == set(controls14) == set(range(11))
    positions9 = []
    positions14 = []
    for position in range(8):
        for digit in "0123456789":
            body = "0"*position + digit + "0"*(7-position)
            parent = entity(body)
            positions9.append(parent)
            positions14.append(local(parent, "0123"))
    for position in range(4):
        for digit in "0123456789":
            serial = "0"*position + digit + "0"*(3-position)
            positions14.append(local(entity("12345678"), serial))
    parent_bad = []
    parent = entity("12345678")
    for digit in "0123456789":
        if digit != parent[-1]:
            parent_bad.append(local(parent[:8] + digit, "1234"))
    return {
        "schema_version": 1,
        "identity": "pl.regon",
        "synthetic_examples": [{"value": "123456785", "kind": "Independently constructed from GUS's sourced control equation; no registration claim"}],
        "controls9": [controls9[r] for r in range(11)],
        "controls14": [controls14[r] for r in range(11)],
        "positional9": positions9,
        "positional14": positions14,
        "invalid_parent_valid_local_control": parent_bad,
        "endpoints": [entity("00000000"), entity("00000001"), entity("99999999"), local(entity("00000000"), "0000"), local(entity("99999999"), "9999"), local(entity("12345678"), "0000")],
    }


def make_faker():
    seeds = list(range(200)) + [-1, -42, 2147483647, 2147483648, 4294967295, 4294967296, -(1 << 63), (1 << 63)-1]
    rows = []
    for seed in seeds:
        draw = words(seed, 13)
        digits = "".join(str(word*10 // (1 << 32)) for word in draw)
        parent = entity(digits[:8])
        rows.append({"seed": seed, "entity": parent, "local_unit": local(parent, digits[8:12]), "draws_u32": draw[:12], "next_entity_u32": draw[8], "next_local_u32": draw[12]})
    assert len(rows) == 208
    for width, key in [(8, "entity"), (4, "local_unit")]:
        for position in range(width):
            pos = position if key == "entity" else position+9
            assert {r[key][pos] for r in rows} == set("0123456789")
    return {"schema_version": 1, "identity": "pl.regon", "algorithm": "mulberry32", "rows": rows}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    native = make_native()
    corpus = []
    for value in dict.fromkeys(["123456785", "12345678512347"] + native["positional9"] + native["positional14"] + native["endpoints"] + [row["body"]+row["control"] for row in native["controls9"]+native["controls14"]]):
        corpus.append({"input": value, "valid": True, "note": "Independently constructed from GUS formation and control rules."})
    for value in native["invalid_parent_valid_local_control"] + ["123456784", "12345678512348"]:
        corpus.append({"input": value, "valid": False, "reason": "invalid_checksum"})
    for value in ["12345678", "1234567850", "1234567851234", "123456785123470"]:
        corpus.append({"input": value, "valid": False, "reason": "invalid_length"})
    for value in ["", "123 456 785", "123-456-785", "PL123456785", "123456785/12347"]:
        corpus.append({"input": value, "valid": False, "reason": "invalid_format"})
    for name, data in [("native", native), ("faker", make_faker()), ("oracle", corpus)]:
        content = (json.dumps(data, ensure_ascii=False, indent=2) + "\n").encode()
        path = ROOT.parents[1] / "Oracle/fixtures/pl-regon.json" if name == "oracle" else ROOT / (name + ".generated.json")
        if args.check:
            if path.read_bytes() != content:
                raise SystemExit("REGON expectation drift: " + str(path))
        else:
            path.write_bytes(content)
        print(name, "PASS", len(content), "bytes")


if __name__ == "__main__":
    main()
