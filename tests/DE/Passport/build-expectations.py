#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Pre-implementation structural German passport Faker anchors.

PassV Anlage 11 Nr.9 names the Reisepass/Dienstpass/Diplomatenpass alphabet:
https://www.gesetze-im-internet.de/passv_2007/anlage_11.html
BMI's historical passport-number leaflet supplies the initial CFGHJK subset:
https://niederlande.diplo.de/resource/blob/1435716/8cd53c1bb32505099cf979e59c1c220a/passnummer-data.pdf

Choose a deliberately narrow current subset: one CFGHJK draw, then eight draws
from digits 1..9. No holder, register, PHP code or validator supplies expectations.
This integer Mulberry32 model uses the existing portable seed/draw contract.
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
    rows = []
    for seed in [0, 1, 42, -1, -42, 2**32, -(2**63), 2**63 - 1]:
        draws = list(words(seed, 9))
        value = "CFGHJK"[draws[0] * 6 // 2**32]
        value += "".join(str(1 + word * 9 // 2**32) for word in draws[1:])
        rows.append({"seed": seed, "draws_u32": draws, "value": value})
    return {"schema_version": 1, "local_draws": 9, "faker": rows}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    target = HERE / "faker.generated.json"
    expected = json.dumps(build(), indent=2) + "\n"
    if args.check:
        if not target.is_file() or target.read_text() != expected:
            raise SystemExit("DE passport independent Faker expectation drift")
    else:
        target.write_text(expected)
    print("DE passport: eight independent nine-draw Faker anchors; " + ("exact" if args.check else "written"))
