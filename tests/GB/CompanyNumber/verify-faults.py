#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove Companies House native/Faker assertions in a disposable physical copy.

Usage: verify-faults.py OUTPUT [--php=PHP] [--vendor=COMPATIBLE_VENDOR]
Every source fault is applied/read back, causes positive actual assertion failures
without errors/skips, and restores bytes exactly before the full population passes.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('output', type=Path)
parser.add_argument('--php', default=shutil.which('php8.4') or 'php')
parser.add_argument('--vendor', type=Path)
args = parser.parse_args()
repo = Path(__file__).resolve().parents[3]
out = args.output.resolve()
require(out != repo and repo not in out.parents, 'Output must be outside the repository')
out.mkdir(parents=True, exist_ok=False)
tree = out / 'physical'
shutil.copytree(repo, tree, ignore=shutil.ignore_patterns('.git', 'vendor', 'build', 'var', '.phpunit.cache', '.pest', '__pycache__'))
shutil.copytree((args.vendor or repo / 'vendor').resolve(), tree / 'vendor', symlinks=False, copy_function=os.link)
env = os.environ.copy()
runtime = out / 'runtime'
runtime.mkdir()
php = Path(shutil.which(args.php) or args.php).resolve()
(runtime / 'php').symlink_to(php)
env['PATH'] = str(runtime) + os.pathsep + env['PATH']
paths = ['src/GB/CompanyNumber.php', 'src/GB/InvalidCompanyNumberException.php']
own = json.loads(subprocess.check_output([str(php), '-r', 'require "vendor/autoload.php"; echo json_encode(array_map(fn($c)=>(new ReflectionClass($c))->getFileName(),[Stdnum\\GB\\CompanyNumber::class,Stdnum\\GB\\InvalidCompanyNumberException::class]));'], cwd=tree, env=env, text=True))
require(own == [str(tree / path) for path in paths], 'Each arm must load its own physical source')


def run(label, *, red=False, selection=None, expected_names=None):
    junit = out / (label + '.xml')
    command = [str(php), 'vendor/bin/pest', 'tests/GB/CompanyNumber', '--parallel', '--processes=28', '--log-junit=' + str(junit)]
    if selection:
        command.append('--filter=' + selection)
    with (out / (label + '.log')).open('wb') as log:
        child = subprocess.run(command, cwd=tree, env=env, stdout=log, stderr=subprocess.STDOUT)
    require(junit.is_file(), label + ': complete JUnit output required')
    cases = ET.parse(junit).getroot().findall('.//testcase')
    names = sorted(case.get('name') for case in cases)
    counts = dict(tests=len(cases), assertions=sum(int(case.get('assertions', 0)) for case in cases), failures=sum(len(case.findall('failure')) for case in cases), errors=sum(len(case.findall('error')) for case in cases), skipped=sum(len(case.findall('skipped')) for case in cases))
    require(counts['tests'] > 0 and counts['assertions'] > 0, label + ': empty population')
    require(counts['errors'] == counts['skipped'] == 0, label + ': error/skip is not behavioral discrimination: ' + repr(counts))
    if selection is None:
        require(counts['tests'] == 101, label + ': incomplete native population ' + repr(counts))
    if expected_names is not None:
        require(names == expected_names, label + ': changed/truncated selected population')
    if red:
        require(child.returncode != 0 and counts['failures'] > 0, label + ': source fault did not discriminate')
    else:
        require(child.returncode == 0 and counts['failures'] == 0, label + ': restored population failed ' + repr(counts))
    return dict(exit=child.returncode, **counts), names


source, exception = paths
positive = 'preserves source-qualified company representations'
negative = 'pins company-number format length and component precedence'
faker = 'generates the bounded leading-zero eight-digit representation'
faults = [
    ('leading-zero-dropped', source, b'$this->value = $normalized;', b"$this->value = ltrim($normalized, '0');", positive, 1),
    ('newer-numeric-first-digit-rejected', source, br'[0-9]{8}|[A-Z]{2}', br'0[0-9]{7}|[A-Z]{2}', positive, 1),
    ('historic-R-prefix-rejected', source, br'|R[0-9]{7}', b'', positive, 1),
    ('unsupported-grammar-accepted', source, br'(?:[0-9]{8}|[A-Z]{2}[A-Z0-9]{6}|R[0-9]{7})', br'[A-Z0-9]{8}', negative, 1),
    ('alphabetic-suffix-dropped', source, b'$this->value = $normalized;', br"$this->value = rtrim($normalized, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');", positive, 1),
    ('numeric-padding-on-wrong-side', source, b'STR_PAD_LEFT', b'STR_PAD_RIGHT', positive, 1),
    ('invented-checksum-restriction', source, b'$this->value = $normalized;', b"if (ctype_digit($normalized) && $normalized[7] !== '0') { throw new InvalidCompanyNumberException($normalized, \\Stdnum\\GenericInvalidReason::InvalidChecksum, 'Invented control rule.'); }\n            $this->value = $normalized;", positive, 1),
    ('Faker-subset-too-broad', source, b'nextInt(0, 9_999_999)', b'nextInt(0, 99_999_999)', faker, 1),
    ('Faker-seed-shifted', source, b'Fake::rng($seed)', b'Fake::rng($seed === null ? null : $seed + 1)', faker, 1),
    ('Faker-global-RNG-extra-draw', source, b'$rng = Fake::rng($seed);', b'mt_rand();\n        $rng = Fake::rng($seed);', 'preserves the global RNG for seeded company calls', 1),
    ('Faker-ignored-clock-inspected', source, b'$rng = Fake::rng($seed);', b'$now?->format("Y");\n        $rng = Fake::rng($seed);', 'ignores omitted explicit and extreme reference clocks', 1),
    ('native-mask-raw-fallback', source, b'Mask::window($this->value, 1, 6)', b'$this->value', positive, 1),
    ('original-input-bound-bypassed', source, b'if (InputBound::exceeds($value))', b'if (false && InputBound::exceeds($value))', 'refuses oversized original company input', 1),
    ('width-reason-changed', source, b'throw InvalidCompanyNumberException::invalidLength($normalized);', b'throw InvalidCompanyNumberException::invalidFormat($normalized);', negative, 1),
    ('original-input-not-retained', source, b'throw $e->forInput($value);', b'throw $e;', negative, 1),
    ('parse-input-unmarked', source, br'public static function parse(#[\SensitiveParameter] string $value)', b'public static function parse(string $value)', 'keeps company input out of captured library trace arguments', 1),
    ('overlapping-NILLP-exception-invented', source, b'$this->value = $normalized;', b"if ($normalized === 'NILLPABC') { throw InvalidCompanyNumberException::invalidComponent($normalized); }\n            $this->value = $normalized;", positive, 1),
    ('unsafe-exception-message', exception, b"'Companies House registration number has an unsupported prefix or suffix structure.'", b"'Companies House registration number has an unsupported prefix or suffix structure.'.$value", negative, 1),
]
originals = {path: (tree / path).read_bytes() for path in paths}
control, names = run('control')
results = []
for label, relative, before, after, selection, occurrences in faults:
    original = originals[relative]
    require(original.count(before) == occurrences, label + ': exact source anchor changed')
    expected_names = sorted(name for name in names if selection in name)
    require(expected_names, label + ': selected source-derived tests absent')
    changed = original.replace(before, after)
    require(changed != original, label + ': no source change')
    target = tree / relative
    try:
        target.write_bytes(changed)
        require(target.read_bytes() == changed, label + ': applied source readback differs')
        failed, _ = run(label + '-red', red=True, selection=selection, expected_names=expected_names)
    finally:
        target.write_bytes(original)
    require(target.read_bytes() == original, label + ': restoration differs')
    restored, _ = run(label + '-restored-green', expected_names=names)
    row = dict(fault=label, file=relative, applied_sha256=hashlib.sha256(changed).hexdigest(), restored_sha256=hashlib.sha256(original).hexdigest(), read_back=True, exact_restoration=True, failed=failed, restored=restored)
    results.append(row)
    print(json.dumps(row), flush=True)
require(all((tree / path).read_bytes() == original for path, original in originals.items()), 'Final physical source restoration failed')
(out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own, control=control, faults=results), indent=2) + '\n')
