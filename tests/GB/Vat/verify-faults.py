#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove GB VAT native/Faker assertions in a disposable physical copy.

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
paths = ['src/GB/Vat.php', 'src/GB/InvalidVatException.php', 'src/GB/Internal/VatChecksum.php']
own = json.loads(subprocess.check_output([str(php), '-r', 'require "vendor/autoload.php"; echo json_encode(array_map(fn($c)=>(new ReflectionClass($c))->getFileName(),[Stdnum\\GB\\Vat::class,Stdnum\\GB\\InvalidVatException::class,Stdnum\\GB\\Internal\\VatChecksum::class]));'], cwd=tree, env=env, text=True))
require(own == [str(tree / path) for path in paths], 'Each arm must load its own physical source')


def run(label, *, red=False, selection=None, expected_names=None):
    junit = out / (label + '.xml')
    command = [str(php), 'vendor/bin/pest', 'tests/GB/Vat', '--parallel', '--processes=28', '--log-junit=' + str(junit)]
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
        require(counts['tests'] == 109, label + ': incomplete native population ' + repr(counts))
    if expected_names is not None:
        require(names == expected_names, label + ': changed/truncated selected population')
    if red:
        require(child.returncode != 0 and counts['failures'] > 0, label + ': source fault did not discriminate')
    else:
        require(child.returncode == 0 and counts['failures'] == 0, label + ': restored population failed ' + repr(counts))
    return dict(exit=child.returncode, **counts), names


source, exception, checksum = paths
positive = 'accepts independently sourced GB VAT grammar'
negative = 'pins GB VAT rejection reason precedence'
faker = 'constructs complete MOD97 arithmetic'
faults = [
    ('MOD97-weight-orientation', checksum, b'[8, 7, 6, 5, 4, 3, 2]', b'[2, 3, 4, 5, 6, 7, 8]', positive, 1),
    ('MOD9755-offset', checksum, b'($total + 55)', b'($total + 54)', positive, 1),
    ('numeric-control-orientation', checksum, b'10 * (int) $core[7] + (int) $core[8]', b'(int) $core[7] + 10 * (int) $core[8]', positive, 1),
    ('twelve-digit-wrong-core', source, b'substr($normalized, 0, 9)', b'substr($normalized, -9)', positive, 1),
    ('GD-range-expanded', source, b'GD[0-4][0-9]{2}', b'GD[0-5][0-9]{2}', negative, 1),
    ('HA-range-expanded', source, b'HA[5-9][0-9]{2}', b'HA[4-9][0-9]{2}', negative, 1),
    ('GD-HA-checksum-evidence-invented', source, b'ctype_digit($this->value[2]) ? [Corroboration::Checksum] : []', b'[Corroboration::Checksum]', positive, 1),
    ('branch-000-incorrectly-rejected', source, b"$core = substr($normalized, 0, 9);", b"if (strlen($normalized) === 12 && substr($normalized, 9) === '000') { throw InvalidVatException::invalidComponent($normalized); }\n                $core = substr($normalized, 0, 9);", positive, 1),
    ('zero-core-accepted', source, b"$core === '000000000'", b"false && $core === '000000000'", negative, 1),
    ('leading-zero-dropped', source, b"$this->value = 'GB'.$normalized;", b"$this->value = 'GB'.ltrim($normalized, '0');", positive, 1),
    ('canonical-GB-prefix-dropped', source, b"$this->value = 'GB'.$normalized;", b'$this->value = $normalized;', positive, 1),
    ('XI-context-reason-lost', source, b'throw InvalidVatException::unsupportedIdentifierClass($normalized);', b'throw InvalidVatException::invalidFormat($normalized);', negative, 1),
    ('Faker-seed-shifted', source, b'Fake::rng($seed)', b'Fake::rng($seed === null ? null : $seed + 1)', faker, 1),
    ('Faker-global-RNG-extra-draw', source, b'$rng = Fake::rng($seed);', b'mt_rand();\n        $rng = Fake::rng($seed);', 'preserves global RNG for seeded GB VAT calls', 1),
    ('Faker-qualified-subset-expanded', source, b'nextInt(2_000_000, 8_999_999)', b'nextInt(1_000_000, 8_999_999)', faker, 1),
    ('Faker-clock-inspected', source, b'$rng = Fake::rng($seed);', b'$now?->format("Y");\n        $rng = Fake::rng($seed);', 'ignores omitted explicit and extreme clocks', 1),
    ('original-input-bound-bypassed', source, b'if (InputBound::exceeds($value))', b'if (false && InputBound::exceeds($value))', 'enforces the original 128-byte GB VAT bound', 1),
    ('original-input-not-retained', source, b'throw $e->forInput($value);', b'throw $e;', negative, 1),
    ('parse-input-unmarked', source, br'public static function parse(#[\SensitiveParameter] string $value)', b'public static function parse(string $value)', 'keeps GB VAT input out of captured library exception trace', 1),
    ('helper-input-unmarked', checksum, br'public static function isValid(#[\SensitiveParameter] string $core)', b'public static function isValid(string $core)', 'protects GB checksum helper input parts', 1),
    ('native-numeric-mask-raw-fallback', source, b"'GB'.Mask::window($body, 1, strlen($body) - 2)", b'$this->value', positive, 1),
    ('special-mask-exposes-digits', source, b"'GB'.substr($body, 0, 2).'***'", b'$this->value', positive, 1),
    ('unsafe-exception-message', exception, b"'National GB VAT does not satisfy the supported MOD97 or MOD9755 control equation.'", b"'National GB VAT does not satisfy the supported MOD97 or MOD9755 control equation.'.$value", negative, 1),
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
