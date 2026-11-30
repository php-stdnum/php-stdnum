#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove GB UTR native/Faker assertions in a disposable physical copy.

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
paths = ['src/GB/Utr.php', 'src/GB/InvalidUtrException.php', 'src/GB/Internal/UtrChecksum.php']
own = json.loads(subprocess.check_output([str(php), '-r', 'require "vendor/autoload.php"; echo json_encode(array_map(fn($c)=>(new ReflectionClass($c))->getFileName(),[Stdnum\\GB\\Utr::class,Stdnum\\GB\\InvalidUtrException::class,Stdnum\\GB\\Internal\\UtrChecksum::class]));'], cwd=tree, env=env, text=True))
require(own == [str(tree / path) for path in paths], 'Each arm must load its own physical source')


def run(label, *, red=False, selection=None, expected_names=None):
    junit = out / (label + '.xml')
    command = [str(php), 'vendor/bin/pest', 'tests/GB/Utr', '--parallel', '--processes=28', '--log-junit=' + str(junit)]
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
        require(counts['tests'] == 123, label + ': incomplete native population ' + repr(counts))
    if expected_names is not None:
        require(names == expected_names, label + ': changed/truncated selected population')
    if red:
        require(child.returncode != 0 and counts['failures'] > 0, label + ': source fault did not discriminate')
    else:
        require(child.returncode == 0 and counts['failures'] == 0, label + ': restored population failed ' + repr(counts))
    return dict(exit=child.returncode, **counts), names


source, exception, checksum = paths
positive = 'preserves canonical UTR text'
negative = 'reports exact UTR bound grammar'
arithmetic = 'validates the issuer lookup'
faker = 'constructs the exact structural UTR equation'
faults = [
    ('reversed-body-weights', checksum, b'[6, 7, 8, 9, 10, 5, 4, 3, 2]', b'[2, 3, 4, 5, 10, 9, 8, 7, 6]', arithmetic, 1),
    ('shifted-control-position', checksum, b'$core[0] === self::calculate(substr($core, 1))', b'$core[9] === self::calculate(substr($core, 0, 9))', arithmetic, 1),
    ('incorrect-remainder-eight', checksum, b'[2, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1]', b'[2, 1, 9, 8, 7, 6, 5, 4, 4, 2, 1]', arithmetic, 1),
    ('r0-conflated-with-r1', checksum, b'[2, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1]', b'[1, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1]', arithmetic, 1),
    ('r1-conflated-with-r0', checksum, b'[2, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1]', b'[2, 2, 9, 8, 7, 6, 5, 4, 3, 2, 1]', arithmetic, 1),
    ('r10-conflated-with-r0', checksum, b'[2, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1]', b'[2, 1, 9, 8, 7, 6, 5, 4, 3, 2, 2]', arithmetic, 1),
    ('wrong-trailing-K-handling', source, b"elseif (str_ends_with($normalized, 'K'))", b"elseif (false && str_ends_with($normalized, 'K'))", positive, 1),
    ('wrong-lowercase-k-handling', source, b"['k' => 'K']", b"['x' => 'K']", positive, 1),
    ('thirteen-digit-truncation', source, b'throw InvalidUtrException::unsupportedPresentation($normalized);', b'$normalized = substr($normalized, 0, 10);', 'does not fabricate a ten-digit core', 1),
    ('body-leading-zeros-lost', source, b'$this->value = $normalized;', b'$this->value = $normalized[0].(string) (int) substr($normalized, 1);', positive, 1),
    ('width-reason-precedence', source, b'throw InvalidUtrException::invalidLength($normalized);', b'throw InvalidUtrException::invalidChecksum($normalized);', negative, 1),
    ('original-bound-bypassed', source, b'if (InputBound::exceeds($value))', b'if (false && InputBound::exceeds($value))', 'refuses an oversized original UTR', 1),
    ('original-input-not-retained', source, b'throw $exception->forInput($value);', b'throw $exception;', negative, 1),
    ('native-mask-raw-leak', source, b'Mask::window($this->value, 1, 8)', b'$this->value', positive, 1),
    ('core-JSON-masked', source, b'public function jsonSerialize(): string\n    {\n        return $this->value;', b'public function jsonSerialize(): string\n    {\n        return $this->format(UtrFormat::Masked);', positive, 1),
    ('Faker-seed-altered', source, b'Fake::rng($seed)', b'Fake::rng($seed === null ? null : ($seed ^ 1))', faker, 1),
    ('Faker-RNG-extra-draw', source, b'$rng = Fake::rng($seed);', b'mt_rand();\n        $rng = Fake::rng($seed);', 'preserves global RNG for seeded UTR calls', 1),
    ('Faker-clock-inspected', source, b'$rng = Fake::rng($seed);', b'$now?->format("Y");\n        $rng = Fake::rng($seed);', 'ignores omitted explicit and extreme clocks', 1),
    ('Faker-domain-loses-zero-padding', source, b"sprintf('%09d', $rng->nextInt(0, 999_999_999))", b"'1'.sprintf('%08d', $rng->nextInt(0, 99_999_999))", faker, 1),
    ('parse-input-unmarked', source, br'public static function parse(#[\SensitiveParameter] string $value)', b'public static function parse(string $value)', 'keeps UTR input out of captured library trace', 1),
    ('helper-input-unmarked', checksum, br'public static function isValid(#[\SensitiveParameter] string $core)', b'public static function isValid(string $core)', 'protects UTR checksum helper', 1),
    ('unsafe-exception-message', exception, b"'UTR has an invalid leading control digit under the supported HMRC equation.'", b"'UTR has an invalid leading control digit under the supported HMRC equation.'.$value", negative, 1),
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
