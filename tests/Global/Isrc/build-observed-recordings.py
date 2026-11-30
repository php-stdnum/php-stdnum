#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Minimal first-party printed-code facts, separate from structural test vectors.

Rebuilds one bounded label observation. --capture independently re-qualifies the
retained minimal acquisition facts; it neither downloads nor parses the code.
"""
import argparse
import datetime
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = "https://www.2l.no/e-book/2L008.pdf"
SHA256 = "e9624f5cc110b21b1b595a8e3597678980c099669830e6a12f2c31d6e0a0042f"


def build():
    return {
        "schema_version": 1,
        "evidence_kind": "first_party_printed_code",
        "rows": [{
            "isrc": "NOMPP0206001",
            "release_context": "Flukt (2L8)",
            "publisher": "2L / Lindberg Lyd AS",
            "displayed_copyright_year": "2002",
            "source": SOURCE,
            "source_page": 2,
            "source_sha256": SHA256,
            "observed_at": "2026-11-10T05:10:19.621094+00:00",
            "individual_track": None,
            "registry_confirmed": False,
            "current_rights_verified": False,
        }],
        "reuse_scope": "One printed identifier and bibliographic facts with attribution; no booklet text, artwork, artist profiles or recording database is redistributed.",
        "limitations": "The label prints this ISRC in the release credits. No individual-track mapping, full release track coverage, current registration, ownership or rights status is inferred.",
    }


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", action="store_true")
    parser.add_argument("--capture", type=Path)
    args = parser.parse_args()
    if args.capture:
        capture = json.loads(args.capture.read_text())
        if not (capture.get("url") == SOURCE and capture.get("sha256") == SHA256
                and capture.get("bytes") == 1267551 and capture.get("code") == "NOMPP0206001"
                and capture.get("code_length") == 12 and capture.get("read_pages") == [1, 2]):
            raise SystemExit("ISRC printed-code acquisition facts do not match the qualified source.")
        try:
            timestamp = datetime.datetime.fromisoformat(capture["retrieved_at"])
            if timestamp.tzinfo is None or timestamp.utcoffset() != datetime.timedelta(0):
                raise ValueError("UTC observation required")
        except (KeyError, TypeError, ValueError) as error:
            raise SystemExit("Invalid printed-code retrieval timestamp") from error
    data = (json.dumps(build(), indent=2, ensure_ascii=False) + "\n").encode()
    target = HERE / "observed-recordings.json"
    if args.check:
        if not target.is_file() or target.read_bytes() != data:
            raise SystemExit("ISRC printed-code observation drift")
    else:
        target.write_bytes(data)
    print("ISRC first-party printed code:1 exact source observation, no track or registry inference; "
          + ("exact" if args.check else "written"))
