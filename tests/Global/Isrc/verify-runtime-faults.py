#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physical own-source controls for the standalone independent runtime probe."""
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
    with tempfile.TemporaryDirectory(prefix="stdnum-isrc-runtime-") as tmp:
        root = Path(tmp)
        shutil.copytree(args.repo / "src", root / "src")
        shutil.copytree(args.repo / "resources", root / "resources")
        shutil.copytree(args.repo / "tests/Global/Isrc", root / "tests/Global/Isrc")
        (root / "vendor").mkdir()
        # Complete own source/resources with an isolated PSR-4 loader; no donor
        # vendor or alias points these class definitions back at the original tree.
        (root / "vendor/autoload.php").write_text("""<?php
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Stdnum\\\\')) {
        $file = dirname(__DIR__).'/src/'.str_replace('\\\\', '/', substr($class, 7)).'.php';
        if (is_file($file)) { require $file; }
    }
});
""")
        script = root / "tests/Global/Isrc/verify-runtime.php"

        def run(version, label):
            child = subprocess.run(["php" + version, str(script), str(root)], capture_output=True, timeout=30)
            (args.out / (label + "-" + version + ".out")).write_bytes(child.stdout)
            (args.out / (label + "-" + version + ".err")).write_bytes(child.stderr)
            if child.returncode == 0:
                data = json.loads(child.stdout)
                assert data["passed"] and data["checks"] == 25052 and data["seeds"] == 2010
                assert data["php"] == {"8.3": "8.3.36", "8.4": "8.4.27", "8.5": "8.5.12"}[version]
                assert data["root"] == str(root)
            return child

        versions = ["8.3", "8.4", "8.5"]
        for version in versions:
            assert run(version, "baseline").returncode == 0
        faults = [
            ("wrong-designation-domain", "src/Global/Internal/IsrcFaker.php", "nextInt(0, 99999)", "nextInt(0, 99998)", "Exact independent seed output must match."),
            ("missing-QT", "src/Global/Internal/IsrcAgencyCodes.php", " QR QT QX ", " QR QX ", "Every two-letter combination must follow qualified membership."),
            ("unsafe-helper-TypeError", "src/Global/Internal/IsrcFaker.php", "#[\\SensitiveParameter] Random $random", "Random $random", "Every native/helper argument in the actual TypeError trace must be sensitive."),
        ]
        rows = []
        for label, relative, old, new, message in faults:
            path = root / relative
            before = path.read_bytes()
            mode = path.stat().st_mode & 0o777
            assert before.count(old.encode()) == 1
            changed = before.replace(old.encode(), new.encode())
            try:
                path.write_bytes(changed)
                assert path.read_bytes() == changed and path.stat().st_mode & 0o777 == mode
                red = []
                for version in versions:
                    child = run(version, label + "-red")
                    assert child.returncode != 0 and message.encode() in child.stderr
                    assert not any(token in child.stderr for token in [b"Parse error", b"Class not found", b"syntax error"])
                    red.append({"php": version, "exit": child.returncode, "required_behavior_failure": message})
            finally:
                path.write_bytes(before)
                path.chmod(mode)
            assert path.read_bytes() == before and path.stat().st_mode & 0o777 == mode
            for version in versions:
                assert run(version, label + "-restored").returncode == 0
            rows.append({"fault": label, "source": relative, "before_sha256": hashlib.sha256(before).hexdigest(),
                         "applied_sha256": hashlib.sha256(changed).hexdigest(), "restored_sha256": hashlib.sha256(path.read_bytes()).hexdigest(),
                         "red": red, "restored_all_three_green": True})
        result = {"passed": True, "faults": len(rows), "executions": len(rows) * len(versions), "rows": rows}
        (args.out / "result.json").write_text(json.dumps(result, indent=2) + "\n")
        print(json.dumps({"passed": True, "faults": len(rows), "executions": len(rows) * len(versions)}))


if __name__ == "__main__":
    main()
