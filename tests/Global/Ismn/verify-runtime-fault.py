#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove the all-seed runtime reader rejects a real legacy-output defect."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--package', type=Path, required=True)
parser.add_argument('--php', required=True)
parser.add_argument('--out', type=Path, required=True)
args = parser.parse_args()
root = args.package.resolve()
if (root / '.git').exists():
    raise SystemExit('Use a disposable package without .git.')
reader = Path(__file__).with_name('verify-runtime.php')
command = [args.php, str(reader), str(root)]
target = root / 'src/Global/Ismn.php'
before = target.read_bytes()
mode = target.stat().st_mode
needle = b"IsmnFormat::Legacy => 'M'.substr($this->value, 4)"
assert before.count(needle) == 1
fault = before.replace(needle, b"IsmnFormat::Legacy => 'M'.substr($this->value, 3)")
args.out.mkdir(parents=True, exist_ok=True)

def run(label):
    result = subprocess.run(command, cwd=root, capture_output=True, text=True)
    (args.out / (label + '.log')).write_text(result.stdout + result.stderr)
    return result

baseline = run('baseline')
assert baseline.returncode == 0, baseline.stderr
assert json.loads(baseline.stdout)['checks'] == 22121
try:
    target.write_bytes(fault)
    applied = target.read_bytes()
    assert applied == fault and applied != before
    red = run('red')
    assert red.returncode != 0 and 'Legacy output differs.' in red.stderr, red.stderr
finally:
    target.write_bytes(before)
assert target.read_bytes() == before and target.stat().st_mode == mode
restored = run('restored')
assert restored.returncode == 0 and restored.stdout == baseline.stdout, restored.stderr
summary = {'before_sha256': hashlib.sha256(before).hexdigest(),
           'applied_sha256': hashlib.sha256(applied).hexdigest(),
           'restored_sha256': hashlib.sha256(target.read_bytes()).hexdigest(),
           'red_exit': red.returncode, 'restored': json.loads(restored.stdout)}
(args.out / 'summary.json').write_text(json.dumps(summary, indent=2) + '\n')
print(json.dumps({'php': summary['restored']['php'], 'checks': 22121, 'physical_red': True, 'exact_restored': True}))
