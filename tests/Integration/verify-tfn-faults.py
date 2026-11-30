#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply TFN fixture/artifact/framework-population defects to a physical copy.

Usage: python3 tests/Integration/verify-tfn-faults.py OUTPUT_DIRECTORY --php=PHP
Uses actual all-registry contracts, including the structural Australian TFN type.
The real host HTTP fault is a separate application control; this script covers
shared population, deterministic artifact drift and default presentation.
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
    raise RuntimeError('Use a fresh disposable directory outside the repository.')
out.mkdir(parents=True, exist_ok=False)
tree = out / 'physical'
shutil.copytree(repo, tree, ignore=shutil.ignore_patterns(
    '.git', 'vendor', 'build', 'var', '.pest', '.phpunit.cache', '__pycache__'))
# Dependencies are read only; no Composer writes are made to these hard links.
# Every mutable source/artifact/test file above has its own copied bytes.
shutil.copytree(repo / 'vendor', tree / 'vendor', symlinks=False, copy_function=os.link)
own = subprocess.check_output([
    args.php, '-r', 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\Integration\\IdentifierCodec::class))->getFileName();'
], cwd=tree, text=True).strip()
assert Path(own).resolve() == tree / 'src/Integration/IdentifierCodec.php'


def run(label, test, selection, expected, red):
    junit = out / (label + '.xml')
    command = [args.php, 'vendor/bin/pest', test] + (['--filter=' + selection] if selection else []) + [
        '--parallel', '--processes=28', '--log-junit=' + str(junit)]
    with (out / (label + '.log')).open('wb') as log:
        process = subprocess.run(command, cwd=tree, stdout=log, stderr=subprocess.STDOUT)
    suites = ET.parse(junit).getroot().findall('testsuite')
    actual = {key: sum(int(s.get(key, '0')) for s in suites)
              for key in ['tests', 'assertions', 'failures', 'errors', 'skipped']}
    assert actual['tests'] == expected and actual['assertions'] > 0, (label, actual)
    assert actual['errors'] == actual['skipped'] == 0, (label, actual)
    assert (process.returncode != 0 and actual['failures'] > 0) if red else (
        process.returncode == 0 and actual['failures'] == 0), (label, actual)
    return dict(exit=process.returncode, **actual)


faults = [
    ('missing-tfn-registry', 'resources/registry/manifest.generated.php',
     b"'id' => 'au.tfn'", b"'id' => 'ch.missing'",
     'tests/Registry/IdentifierResolutionTest.php', 'pins every stable external ID and exact registered class', 1),
    ('missing-tfn-fixture', 'tests/Integration/Fixtures/IdentifierSamples.php',
     b"            \\Stdnum\\AU\\Tfn::class => ['000000019', '000000018', '000 000 019'],\n", b'',
     'tests/Integration/IdentifierSamplesTest.php', 'pins the complete integration fixture population', 1),
    ('stale-tfn-doctrine-map', 'resources/doctrine/types.generated.php',
     b"'stdnum_au_tfn'", b"'stale_au_tfn'",
     'tests/Integration/DoctrineGeneratorTest.php', 'generates exactly one deterministic', 1),
    ('missing-tfn-dto-property', 'tests/Integration/symfony/RegisteredIdentifiers.generated.php',
     b'    public ?\\Stdnum\\AU\\Tfn $au_tfn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Symfony nullable DTO bytes', 1),
    ('missing-tfn-serializer-surface', 'src/Symfony/Serializer/IdentifierNormalizer.php',
     b"return array_fill_keys(array_column(Registry::all(), 'class'), true);",
     b"return array_fill_keys(array_values(array_diff(array_column(Registry::all(), 'class'), [\\Stdnum\\AU\\Tfn::class])), true);",
     'tests/Integration/SymfonySerializerTest.php', 'provides the opt-in normalizer and exact positive registry population', 1),
    ('missing-tfn-entity-property', 'tests/Integration/doctrine/entities/IdentifierRecord.generated.php',
     b'    public ?\\Stdnum\\AU\\Tfn $au_tfn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Doctrine ORM entity bytes', 1),
    ('missing-tfn-attribute', 'tests/Integration/symfony/RegisteredSubmission.generated.php',
     b'    public mixed $au_tfn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Symfony attribute fixture bytes', 1),
    ('stale-tfn-doctrine-class', 'src/Doctrine/Types/Generated/AuTfnType.php',
     b"TYPE_NAME = 'stdnum_au_tfn'", b"TYPE_NAME = 'stale_au_tfn'",
     'tests/Integration/DoctrineGeneratorTest.php', 'generates exactly one deterministic', 1),
    ('wrong-registered-object-accepted', 'src/Integration/IdentifierCodec.php',
     b'if ($value::class !== $this->class) {', b'if (false && $value::class !== $this->class) {',
     'tests/Integration/TfnTest.php', 'keeps TFN objects distinct', 1),
    ('personal-identifier-routed-to-vies', 'tests/Reality/VatRealityRouting.php',
     b'public static function viesEligible(string $identifier): bool\n    {',
     b'public static function viesEligible(string $identifier): bool\n    { if ($identifier === \\Stdnum\\AU\\Tfn::class) { return true; }',
     'tests/Integration/TfnTest.php', 'offers no holder demographic tax-status or existence capability', 1),
    ('masked-default-presentation', 'src/Integration/IdentifierPresenter.php',
     b"public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'canonical'",
     b"public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'masked'",
     'tests/Integration/PresenterTest.php', 'presents each registered type', 77),
]
COMPLETE_TESTS = 700
COMPLETE_ASSERTIONS = 21467
results = []
for label, relative, before, after, test, selection, expected in faults:
    path = tree / relative
    original = path.read_bytes()
    assert original.count(before) == 1, label
    control = run(label + '-control', test, selection, expected, False)
    changed = original.replace(before, after, 1)
    assert changed != original
    try:
        path.write_bytes(changed)
        assert path.read_bytes() == changed
        failed = run(label + '-fault', test, selection, expected, True)
    finally:
        path.write_bytes(original)
    assert path.read_bytes() == original
    restored = run(label + '-restored', test, selection, expected, False)
    row = dict(fault=label, file=relative,
               applied_sha256=hashlib.sha256(changed).hexdigest(),
               restored_sha256=hashlib.sha256(original).hexdigest(),
               read_back=True, exact_restoration=True,
               control=control, failed=failed, restored=restored)
    results.append(row)
    print(json.dumps(row), flush=True)
complete = run('complete-restored', 'tests/Integration', '', COMPLETE_TESTS, False)
assert complete['assertions'] == COMPLETE_ASSERTIONS, complete
(out / 'complete-restored.json').write_text(json.dumps(complete, indent=2) + '\n')
(out / 'results.json').write_text(json.dumps(results, indent=2) + '\n')
