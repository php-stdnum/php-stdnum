#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply ITN/TTN fixture/artifact/framework-population defects to a physical copy.

Usage: python3 tests/Integration/verify-itn-faults.py OUTPUT_DIRECTORY --php=PHP
Uses actual all-registry contracts, including the Canadian format-only ITN/TTN types.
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
probe = r'''require 'vendor/autoload.php'; $paths=[]; foreach([Stdnum\CA\Itn::class,Stdnum\CA\ItnFormat::class,Stdnum\CA\InvalidItnException::class,Stdnum\CA\Ttn::class,Stdnum\CA\TtnFormat::class,Stdnum\CA\InvalidTtnException::class] as $c) $paths[$c]=(new ReflectionClass($c))->getFileName(); echo json_encode($paths,JSON_THROW_ON_ERROR);'''
paths = json.loads(subprocess.check_output([args.php, '-r', probe], cwd=tree, text=True))
assert len(paths) == 6
for cls, path in paths.items():
    assert Path(path).resolve() == tree / 'src' / (cls.removeprefix('Stdnum\\').replace('\\', '/') + '.php')
(out / 'own-source-paths.json').write_text(json.dumps(paths, indent=2) + '\n')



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
    ('missing-itn-registry', 'resources/registry/manifest.generated.php',
     b"'id' => 'ca.itn'", b"'id' => 'ch.missing'",
     'tests/Registry/IdentifierResolutionTest.php', 'pins every stable external ID and exact registered class', 1),
    ('missing-itn-fixture', 'tests/Integration/Fixtures/IdentifierSamples.php',
     b"            \\Stdnum\\CA\\Itn::class => ['080000000', '010000000', \" \\t080000000\\r\\n\"],\n", b'',
     'tests/Integration/IdentifierSamplesTest.php', 'pins the complete integration fixture population', 1),
    ('stale-itn-doctrine-map', 'resources/doctrine/types.generated.php',
     b"'stdnum_ca_itn'", b"'stale_ca_itn'",
     'tests/Integration/DoctrineGeneratorTest.php', 'generates exactly one deterministic', 1),
    ('missing-itn-dto-property', 'tests/Integration/symfony/RegisteredIdentifiers.generated.php',
     b'    public ?\\Stdnum\\CA\\Itn $ca_itn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Symfony nullable DTO bytes', 1),
    ('missing-itn-serializer-surface', 'src/Symfony/Serializer/IdentifierNormalizer.php',
     b"return array_fill_keys(array_column(Registry::all(), 'class'), true);",
     b"return array_fill_keys(array_values(array_diff(array_column(Registry::all(), 'class'), [\\Stdnum\\CA\\Itn::class])), true);",
     'tests/Integration/SymfonySerializerTest.php', 'provides the opt-in normalizer and exact positive registry population', 1),
    ('missing-itn-entity-property', 'tests/Integration/doctrine/entities/IdentifierRecord.generated.php',
     b'    public ?\\Stdnum\\CA\\Itn $ca_itn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Doctrine ORM entity bytes', 1),
    ('missing-itn-attribute', 'tests/Integration/symfony/RegisteredSubmission.generated.php',
     b'    public mixed $ca_itn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Symfony attribute fixture bytes', 1),
    ('stale-itn-doctrine-class', 'src/Doctrine/Types/Generated/CaItnType.php',
     b"TYPE_NAME = 'stdnum_ca_itn'", b"TYPE_NAME = 'stale_ca_itn'",
     'tests/Integration/DoctrineGeneratorTest.php', 'generates exactly one deterministic', 1),
    ('wrong-registered-object-accepted', 'src/Integration/IdentifierCodec.php',
     b'if ($value::class !== $this->class) {', b'if (false && $value::class !== $this->class) {',
     'tests/Integration/CanadianTaxNumbersTest.php', 'refuses wrong selected ITN TTN and SIN objects', 1),
    ('personal-identifier-routed-to-vies', 'tests/Reality/VatRealityRouting.php',
     b'public static function viesEligible(string $identifier): bool\n    {',
     b'public static function viesEligible(string $identifier): bool\n    { if ($identifier === \\Stdnum\\CA\\Itn::class) { return true; }',
     'tests/Integration/CanadianTaxNumbersTest.php', 'keeps Canadian ITN and TTN format-only capability', 1),
    ('masked-default-presentation', 'src/Integration/IdentifierPresenter.php',
     b"public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'canonical'",
     b"public function present(\n        #[\\SensitiveParameter] mixed $identifier,\n        #[\\SensitiveParameter] string|UnitEnum $representation = 'masked'",
     'tests/Integration/PresenterTest.php', 'presents each registered type', 81),

    ('missing-ttn-registry', 'resources/registry/manifest.generated.php',
     b"'id' => 'ca.ttn'", b"'id' => 'ch.missing'",
     'tests/Registry/IdentifierResolutionTest.php', 'pins every stable external ID and exact registered class', 1),
    ('missing-ttn-fixture', 'tests/Integration/Fixtures/IdentifierSamples.php',
     b"            \\Stdnum\\CA\\Ttn::class => ['010000000', '080000000', \"\\t010000000\\n\"],\n", b'',
     'tests/Integration/IdentifierSamplesTest.php', 'pins the complete integration fixture population', 1),
    ('stale-ttn-doctrine-map', 'resources/doctrine/types.generated.php',
     b"'stdnum_ca_ttn'", b"'stale_ca_ttn'",
     'tests/Integration/DoctrineGeneratorTest.php', 'generates exactly one deterministic', 1),
    ('missing-ttn-dto-property', 'tests/Integration/symfony/RegisteredIdentifiers.generated.php',
     b'    public ?\\Stdnum\\CA\\Ttn $ca_ttn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Symfony nullable DTO bytes', 1),
    ('missing-ttn-entity-property', 'tests/Integration/doctrine/entities/IdentifierRecord.generated.php',
     b'    public ?\\Stdnum\\CA\\Ttn $ca_ttn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Doctrine ORM entity bytes', 1),
    ('missing-ttn-attribute', 'tests/Integration/symfony/RegisteredSubmission.generated.php',
     b'    public mixed $ca_ttn = null;\n', b'',
     'tests/Integration/GeneratedFixturesTest.php', 'keeps complete Symfony attribute fixture bytes', 1),
    ('stale-ttn-doctrine-class', 'src/Doctrine/Types/Generated/CaTtnType.php',
     b"TYPE_NAME = 'stdnum_ca_ttn'", b"TYPE_NAME = 'stale_ca_ttn'",
     'tests/Integration/DoctrineGeneratorTest.php', 'generates exactly one deterministic', 1),
]
COMPLETE_TESTS = 738
COMPLETE_ASSERTIONS = 22721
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
