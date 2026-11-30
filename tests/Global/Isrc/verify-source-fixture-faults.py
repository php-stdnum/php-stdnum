#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove frozen ISRC data readers reject stale/malformed functional fixtures.

Only disposable copies of data files are changed. No source prose or source reference is read.
Both the deterministic builder and separate JS numeric reader execute as children.
"""
import argparse
import hashlib
import json
import shutil
import subprocess
import tempfile
from pathlib import Path


def digest(data):
    return hashlib.sha256(data).hexdigest()


def mutate_json(data, mutate):
    value = json.loads(data)
    mutate(value)
    return (json.dumps(value, indent=2) + "\n").encode()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--repo", type=Path, default=Path(__file__).resolve().parents[3])
    parser.add_argument("--out", type=Path, required=True)
    args = parser.parse_args()
    repo = args.repo.resolve()
    args.out.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="stdnum-isrc-data-") as tmp:
        root = Path(tmp)
        target = root / "tests/Global/Isrc"
        target.mkdir(parents=True)
        for name in ["native.generated.json", "faker.generated.json", "build-expectations.py", "verify-independent.mjs"]:
            shutil.copy2(repo / "tests/Global/Isrc" / name, target / name)
        commands = {
            "builder": ["python3", str(target / "build-expectations.py"), "--check"],
            "independent_js": ["node", str(target / "verify-independent.mjs"), str(root)],
        }

        def run(label):
            result = {}
            for reader, command in commands.items():
                child = subprocess.run(command, cwd=root, capture_output=True, timeout=30)
                (args.out / f"{label}-{reader}.log").write_bytes(child.stdout + child.stderr)
                result[reader] = child.returncode
            return result

        baseline = run("baseline")
        assert all(code == 0 for code in baseline.values()), baseline
        native = "native.generated.json"
        faker = "faker.generated.json"
        faults = [
            ("stale-agency-version", native, lambda x: x.update(agency_list_version="2025-10")),
            ("missing-QT-member", native, lambda x: x["agency_codes"].remove("QT")),
            ("incorrect-TC-boundary", native, lambda x: x.update(tc_forbidden_minimum_year="27")),
            ("lost-nonallocatable-prefix", native, lambda x: x["nonallocatable_prefixes"].pop()),
            ("illustration-claimed-member", native, lambda x: x["illustrations"][0].update(agency_member=True)),
            ("handbook-webpage-confusion", native, lambda x: x["illustrations"][0].update(value="AA6QZ2000047")),
            ("incorrect-source-byte-identity", native, lambda x: x.update(agency_list_sha256="0" * 64)),
            ("extra-local-draw", faker, lambda x: x.update(local_draws=2)),
            ("wrong-seed-output", faker, lambda x: x["rows"][42].update(isrc="USAAA2000000")),
            ("truncated-seed-population", faker, lambda x: x["rows"].pop()),
        ]
        rows = []
        for label, filename, mutate in faults + [("malformed-source-json", native, None)]:
            path = target / filename
            before = path.read_bytes()
            mode = path.stat().st_mode & 0o777
            after = b"{\n" if mutate is None else mutate_json(before, mutate)
            assert after != before
            try:
                path.write_bytes(after)
                assert path.read_bytes() == after and path.stat().st_mode & 0o777 == mode
                red = run(label + "-red")
                assert all(code != 0 for code in red.values()), (label, red)
            finally:
                path.write_bytes(before)
                path.chmod(mode)
            assert path.read_bytes() == before and path.stat().st_mode & 0o777 == mode
            green = run(label + "-restored")
            assert all(code == 0 for code in green.values()), (label, green)
            rows.append({"fault": label, "file": filename, "before_sha256": digest(before),
                         "applied_sha256": digest(after), "restored_sha256": digest(path.read_bytes()),
                         "mode": oct(mode), "red": red, "green": green,
                         "classification": "strict data-reader rejection; not behavioral assertion RED"})
        result = {"passed": True, "controls": len(rows), "baseline": baseline, "rows": rows}
        (args.out / "result.json").write_text(json.dumps(result, indent=2) + "\n")
        print(json.dumps({"passed": True, "controls": len(rows), "readers": list(commands)}))


if __name__ == "__main__":
    main()
