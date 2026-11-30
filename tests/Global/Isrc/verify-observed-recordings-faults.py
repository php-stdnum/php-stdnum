#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Strict bounded printed-code data controls; no booklet prose is inspected."""
import argparse
import hashlib
import json
import shutil
import subprocess
import tempfile
from pathlib import Path


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--repo", type=Path, default=Path(__file__).resolve().parents[3])
    parser.add_argument("--out", type=Path, required=True)
    args = parser.parse_args()
    args.out.mkdir(parents=True, exist_ok=True)
    rows = []
    with tempfile.TemporaryDirectory(prefix="isrc-observed-controls-") as temp:
        root = Path(temp)
        for name in ["build-observed-recordings.py", "observed-recordings.json"]:
            shutil.copy2(args.repo / "tests/Global/Isrc" / name, root / name)
        command = ["python3", str(root / "build-observed-recordings.py"), "--check"]
        assert subprocess.run(command, capture_output=True, timeout=30).returncode == 0
        faults = [
            ("wrong-code", lambda x: x["rows"][0].update(isrc="NOMPP0206002")),
            ("invented-track", lambda x: x["rows"][0].update(individual_track="Flukt")),
            ("registry-confirmation-claim", lambda x: x["rows"][0].update(registry_confirmed=True)),
            ("missing-observation", lambda x: x["rows"].clear()),
            ("incorrect-source-bytes", lambda x: x["rows"][0].update(source_sha256="0" * 64)),
        ]
        target = root / "observed-recordings.json"
        original = target.read_bytes()
        mode = target.stat().st_mode & 0o777
        for label, mutate in faults:
            data = json.loads(original)
            mutate(data)
            changed = (json.dumps(data, indent=2) + "\n").encode()
            assert changed != original
            try:
                target.write_bytes(changed)
                assert target.read_bytes() == changed
                red = subprocess.run(command, capture_output=True, timeout=30)
                assert red.returncode != 0 and b"observation drift" in red.stderr
                (args.out / (label + "-red.log")).write_bytes(red.stdout + red.stderr)
            finally:
                target.write_bytes(original)
                target.chmod(mode)
            assert target.read_bytes() == original and target.stat().st_mode & 0o777 == mode
            green = subprocess.run(command, capture_output=True, timeout=30)
            assert green.returncode == 0
            (args.out / (label + "-restored.log")).write_bytes(green.stdout + green.stderr)
            rows.append({"fault": label, "applied_sha256": hashlib.sha256(changed).hexdigest(),
                         "restored_sha256": hashlib.sha256(original).hexdigest(),
                         "strict_rejection": True, "restored_green": True})
    result = {"passed": True, "controls": len(rows), "rows": rows}
    (args.out / "result.json").write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps({"passed": True, "controls": len(rows)}))


if __name__ == "__main__":
    main()
