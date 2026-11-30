#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove the lexical trust tests discriminate in a disposable physical tree.

Usage: python3 tests/CA/verify-trust-faults.py OUTPUT_DIRECTORY [--php=PHP]
Each mutation is applied and read back, produces positive assertion failures
without bootstrap errors/skips, restores exactly, and is followed by GREEN.
No source of the working repository is modified; no authority call is made.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('output', type=Path)
parser.add_argument('--php', default=shutil.which('php8.5') or 'php')
args = parser.parse_args()
repo = Path(__file__).resolve().parents[2]
out = args.output.resolve()
if out == repo or repo in out.parents:
    raise RuntimeError('Use a new disposable directory outside the repository.')
out.mkdir(parents=True, exist_ok=False)
tree = out / 'physical'
shutil.copytree(repo, tree, ignore=shutil.ignore_patterns(
    '.git', 'vendor', 'build', 'var', '.phpunit.cache', '.pest', '__pycache__'))
# Dependency files are never edited. Hard links retain physical own-tree paths
# without a symlink to the source repository's Composer autoloader.
shutil.copytree(repo / 'vendor', tree / 'vendor', symlinks=False, copy_function=os.link)
native = tree / 'src/CA/TrustAccountNumber.php'
own = subprocess.check_output([
    args.php, '-r', 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\CA\\TrustAccountNumber::class))->getFileName();'
], cwd=tree, text=True).strip()
assert Path(own).resolve() == native


def run(label, red):
    junit = out / (label + '.xml')
    command = [args.php, 'vendor/bin/pest', 'tests/CA/TrustAccountNumberTest.php',
               '--parallel', '--processes=28', '--log-junit=' + str(junit)]
    with (out / (label + '.log')).open('wb') as log:
        result = subprocess.run(command, cwd=tree, stdout=log, stderr=subprocess.STDOUT)
    suites = ET.parse(junit).getroot().findall('testsuite')
    counts = {key: sum(int(s.get(key, '0')) for s in suites)
              for key in ['tests', 'assertions', 'errors', 'failures', 'skipped']}
    assert counts['tests'] == 59 and counts['assertions'] > 0, (label, counts)
    assert counts['errors'] == counts['skipped'] == 0, (label, counts)
    assert (result.returncode != 0 and counts['failures'] > 0) if red else (
        result.returncode == 0 and counts['failures'] == 0), (label, counts)
    return dict(exit=result.returncode, **counts)


faults = [
    ('missing-fixed-T', b"/\\A[Tt][0-9]*\\z/", b"/\\A[A-Za-z]?[0-9]*\\z/"),
    ('wrong-numeric-width', b'strlen($normalized) !== 9', b'strlen($normalized) !== 8'),
    ('malformed-grouping-accepted', b'[0-9]{2}-[0-9]{4}-[0-9]{2}', b'[0-9]{2,3}-[0-9]{3,4}-[0-9]{2,3}'),
    ('leading-zero-integer-coercion', b"$this->value = 'T'.substr($normalized, 1);",
     b"$this->value = 'T'.(string) (int) substr($normalized, 1);"),
    ('wrong-separated-grouping',
     b"substr($this->value, 0, 3).'-'.substr($this->value, 3, 4).'-'.substr($this->value, 7, 2)",
     b"substr($this->value, 0, 4).'-'.substr($this->value, 4, 3).'-'.substr($this->value, 7, 2)"),
    ('accidental-checksum-restriction', b"            $this->value = 'T'.substr($normalized, 1);",
     b"            if ($normalized[8] !== '8') { throw InvalidTrustAccountNumberException::invalidFormat($normalized); }\n"
     b"            $this->value = 'T'.substr($normalized, 1);"),
    ('missing-lexical-Fakeable',
     b'final readonly class TrustAccountNumber implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable',
     b'final readonly class TrustAccountNumber implements Detectable, Formattable, JsonSerializable, Stringable'),
    ('default-trim-removes-NUL', b'trim($value, " \\t\\n\\r\\v\\f")', b'trim($value)'),
    ('invented-checksum-corroboration', b'        return [];', b'        return [Corroboration::Checksum];'),
]
original = native.read_bytes()
results = []
control = run('control', False)
for label, before, after in faults:
    assert original.count(before) == 1, label
    changed = original.replace(before, after, 1)
    assert changed != original
    try:
        native.write_bytes(changed)
        assert native.read_bytes() == changed
        failed = run(label + '-fault', True)
    finally:
        native.write_bytes(original)
    assert native.read_bytes() == original
    restored = run(label + '-restored', False)
    row = dict(fault=label, file='src/CA/TrustAccountNumber.php',
               applied_sha256=hashlib.sha256(changed).hexdigest(),
               restored_sha256=hashlib.sha256(original).hexdigest(),
               read_back=True, exact_restoration=True, control=control,
               failed=failed, restored=restored)
    results.append(row)
    print(json.dumps(row), flush=True)
(out / 'results.json').write_text(json.dumps(results, indent=2) + '\n')
