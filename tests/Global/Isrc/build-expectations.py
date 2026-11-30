#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent IFPI structural specimens and one-draw mulberry32 expectations.

Functional agency tokens only, independently read from October 2026 allocation
table (229 rows, 228 distinct tokens: DG occurs twice). No directory prose.
No production imports, checksum construction, allocation or assignment claim.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
MASK = 2**32 - 1
AGENCIES = """AD AE AF AG AI AL AM AO AR AT AU AW AZ BA BB BC BD BE BF BG BH BI BJ BK
BM BN BO BP BR BS BT BW BX BY BZ CA CB CD CF CG CH CI CL CM CN CO CP CR CS CU CV CW CY
CZ DE DG DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FO FR FX GA GB GD GE GG GH GI GL GM GN
GQ GR GT GW GX GY HK HN HR HT HU ID IE IL IM IN IQ IR IS IT JE JM JO JP KE KG KH KM KN
KR KS KW KY KZ LA LB LC LI LK LR LS LT LU LV MA MC MD ME MF MG MK ML MM MN MO MP MR MS
MT MU MV MW MX MY MZ NA NE NG NI NL NO NP NZ OM PA PE PF PG PH PK PL PR PS PT PY QA QM
QN QR QT QX QZ RO RS RU RW SA SB SC SD SE SG SI SK SL SM SN SO SR SS ST SV SX SY SZ TC
TD TG TH TL TN TO TR TT TW TZ UA UG UK US UY UZ VC VE VG VN VU VV XK YE YU ZA ZB ZM ZW
ZZ""".split()


def sample(seed):
    state = ((seed & MASK) + 0x6D2B79F5) & MASK
    word = ((state ^ (state >> 15)) * (state | 1)) & MASK
    word = (word ^ ((word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK)) & MASK
    draw = (word ^ (word >> 14)) & MASK
    return "USAAA20" + str(draw * 100000 // 2**32).zfill(5), draw


def build():
    assert len(AGENCIES) == len(set(AGENCIES)) == 228
    assert AGENCIES == sorted(AGENCIES)
    seeds = list(range(2000)) + [45196, 297865, -1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    native = {
        "schema_version": 1,
        "agency_list_version": "2026-10",
        "agency_list_source": "https://isrc.ifpi.org/images/downloads/Valid-Characters-in-the-ISRC-Prefix.pdf",
        "agency_list_sha256": "a07ac8eb00ef159c0c845a72e553e428815b99d28623ccf4846f2292f500c322",
        "source_rows": 229,
        "agency_codes": AGENCIES,
        "illustrations": [
            {"value": "AA6Q72000047", "printed": "ISRC AA-6Q7-20-00047",
             "source": "https://www.ifpi.org/wp-content/uploads/2021/02/ISRC_Handbook.pdf",
             "status": "fabricated_explanation", "syntax": True, "agency_member": False},
            {"value": "AA6QZ2000047", "printed": "ISRC AA-6QZ-20-00047",
             "source": "https://isrc.ifpi.org/isrc-standard/isrc-structure",
             "status": "structure_illustration", "syntax": True, "agency_member": False},
        ],
        "nonallocatable_prefixes": ["USS1Z", "JMK40"],
        "tc_forbidden_minimum_year": "26",
        "constructed": ["USAAA2000000", "USAAA2099999", "US0000000000", "GB1111111111",
                        "QT0A10000000", "QNZZZ9999999", "VV0000000000", "XK9999900000",
                        "CSABC9900000", "YUABC9900000", "QXABC9900000", "PRA019999999"],
    }
    faker = {
        "schema_version": 1, "algorithm": "mulberry32", "local_draws": 1,
        "prefix": "USAAA", "reference_year": "20", "designation_range": [0, 99999],
        "policy": "Local sampling, no prefix allocation, ownership or assignment assertion; no checksum.",
        "rows": [{"seed": seed, "isrc": sample(seed)[0], "draws_u32": [sample(seed)[1]]}
                 for seed in seeds],
    }
    return {"native.generated.json": native, "faker.generated.json": faker}


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    for name, data in build().items():
        encoded = (json.dumps(data, indent=2, ensure_ascii=False) + "\n").encode()
        target = HERE / name
        if args.check:
            if not target.is_file() or target.read_bytes() != encoded:
                raise SystemExit("ISRC independent fixture drift: " + name)
        else:
            target.write_bytes(encoded)
    print("ISRC:228 distinct agency tokens,2 illustrations,2 excluded prefixes,2010 independent one-draw seeds; "
          + ("exact" if args.check else "written"))
