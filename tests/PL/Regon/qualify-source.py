#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Read GUS's currently linked REGON control code without executing it.

This is an optional acquisition aid, never an ordinary test/network dependency.
The official source is downloaded or supplied by --file, decoded in memory and
discarded. Only factual weights, control scope and source digests are printed.
No third-party implementation is vendored or called.
"""

import argparse
import hashlib
import json
import re
from pathlib import Path
from urllib.request import urlopen

URL = "https://wyszukiwarkaregon.stat.gov.pl/appBIR/scripts/appBir251114o2.js"


def decode(text):
    marker = text.index('})("') + 3
    compressed, _ = json.JSONDecoder().raw_decode(text[marker:])
    out = ""
    index = 0
    while index < len(compressed):
        if compressed[index] != "`":
            out += compressed[index]
            index += 1
            continue
        length = ord(compressed[index+3]) - 28
        if length > 4:
            start = len(out) - ord(compressed[index+1])*96 - ord(compressed[index+2]) + 3104 - length
            if start < 0 or start+length > len(out):
                raise ValueError("Invalid source back-reference")
            out += out[start:start+length]
        else:
            out += "`"
        index += 4
    return out


def inspect(raw):
    text = decode(raw.decode("utf-8"))
    start = text.index("function isRegonValid(")
    end = text.index("function isNipValid(", start)
    function = text[start:end]
    weights = {}
    for width in (9, 14):
        match = re.search(r"weightsForRegon"+str(width)+r"A = new Array\(([0-9, ]+)\)", function)
        if match is None:
            raise ValueError("Missing REGON weight declaration")
        weights[str(width)] = [int(word) for word in match[1].split(",")]
    assert weights == {"9": [8, 9, 2, 3, 4, 5, 6, 7], "14": [2, 4, 8, 5, 0, 9, 7, 3, 6, 1, 2, 4, 8]}
    # Read the actual downloaded function, rather than a hand-typed probe string.
    assert re.search(r"% 11;if \((\w+) == 10\) \{\1 = 0;\}", function)
    assert re.search(r"\[155\]\]\(0, 9\)", function)
    assert "weightsForRegon9A;}} while (" in function
    return {"url": URL, "raw_bytes": len(raw), "raw_sha256": hashlib.sha256(raw).hexdigest(), "decoded_sha256": hashlib.sha256(text.encode()).hexdigest(), "function_sha256": hashlib.sha256(function.encode()).hexdigest(), "weights": weights, "modulus": 11, "remainder10": 0, "checks_parent": True}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--file", type=Path)
    args = parser.parse_args()
    if args.file:
        raw = args.file.read_bytes()
    else:
        with urlopen(URL, timeout=20) as response:
            raw = response.read(1_048_577)
    if len(raw) > 1_048_576:
        raise ValueError("Source acquisition exceeds the 1MiB budget")
    print(json.dumps(inspect(raw), indent=2))


if __name__ == "__main__":
    main()
