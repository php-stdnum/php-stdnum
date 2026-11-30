#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove BN fixture construction using physical defects and positive corpus assertions.

The builder reads only frozen vectors/reasons. Before generating expectations,
its minimal loader makes the production BN class unavailable. The corpus replay
then uses the copy's full native source to discriminate materialized defects.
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
        raise AssertionError(message)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--php', default='php8.5')
    parser.add_argument('--vendor', type=Path)
    args = parser.parse_args()
    repo = Path(__file__).resolve().parents[3]
    out = args.output.resolve()
    require(out != repo and repo not in out.parents, 'Output must be outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    tree = out / 'physical'
    shutil.copytree(repo, tree, ignore=shutil.ignore_patterns(
        '.git', 'vendor', 'build', 'var', '.phpunit.cache', '.pest', '__pycache__'))
    shutil.copytree((args.vendor or repo / 'vendor').resolve(), tree / 'vendor',
                    symlinks=False, copy_function=os.link)
    php = Path(shutil.which(args.php) or args.php).resolve()
    runtime = out / 'runtime'
    runtime.mkdir()
    (runtime / 'php').symlink_to(php)
    env = os.environ.copy()
    env['PATH'] = str(runtime) + os.pathsep + env['PATH']
    builder = 'tests/Oracle/build-ca-business-number.php'
    vectors = 'tests/CA/BusinessNumber/TestVectors.php'
    fixture = 'tests/Oracle/fixtures/ca-businessnumber.json'
    originals = {p: (tree / p).read_bytes() for p in [builder, vectors, fixture]}
    isolated = out / 'without-native-validator'
    isolated_files = [builder, vectors, fixture, 'src/GenericInvalidReason.php', 'src/Contract/InvalidReason.php']
    for relative in isolated_files:
        destination = isolated / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(tree / relative, destination)
    (isolated / 'vendor').mkdir()
    (isolated / 'vendor/autoload.php').write_text(r'''<?php
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\Tests\\')) {
        $file = $root.'/tests/'.str_replace('\\', '/', substr($class, 13)).'.php';
    } elseif (str_starts_with($class, 'Stdnum\\')) {
        $file = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    } else {
        return;
    }
    if (is_file($file)) { require $file; }
});
''')
    isolated_probe = ('require "vendor/autoload.php"; '
                      'if (class_exists(Stdnum\\CA\\BusinessNumber::class)) { throw new RuntimeException("Native validator unexpectedly available"); } '
                      'echo "Native BN validator unavailable; frozen vector source: ".(new ReflectionClass(Stdnum\\Tests\\CA\\BusinessNumber\\TestVectors::class))->getFileName()."\\n"; '
                      '$argv = ["builder", "--check"]; require "' + builder + '";')
    isolated_child = subprocess.run([str(php), '-r', isolated_probe], cwd=isolated, env=env, capture_output=True, timeout=30)
    (out / 'without-native-validator.stdout').write_bytes(isolated_child.stdout)
    (out / 'without-native-validator.stderr').write_bytes(isolated_child.stderr)
    require(isolated_child.returncode == 0 and not isolated_child.stderr
            and str(isolated / vectors).encode() in isolated_child.stdout
            and b'40 Canadian BN source-adjudicated format rows.' in isolated_child.stdout,
            'Fixture builder must reproduce exact bytes without access to the native validator')
    own_probe = ('require "vendor/autoload.php"; echo json_encode(['
                 '(new ReflectionClass(Stdnum\\CA\\BusinessNumber::class))->getFileName(),'
                 '(new ReflectionClass(Stdnum\\Tests\\CA\\BusinessNumber\\TestVectors::class))->getFileName()]);')
    own = json.loads(subprocess.check_output([str(php), '-r', own_probe], cwd=tree, env=env))
    require(own == [str(tree / 'src/CA/BusinessNumber.php'), str(tree / vectors)], 'Builder/corpus must load own physical sources')

    def generate(label, check=False, red=False):
        command = [str(php), builder] + (['--check'] if check else [])
        child = subprocess.run(command, cwd=tree, env=env, capture_output=True, timeout=30)
        (out / (label + '.stdout')).write_bytes(child.stdout)
        (out / (label + '.stderr')).write_bytes(child.stderr)
        require(not child.stderr, label + ': builder errors are not drift')
        require(child.returncode == (1 if red else 0), label + ': unexpected builder outcome')
        require(b'Canadian BN source-adjudicated format rows.' in child.stdout, label + ': missing positive completion')
        return dict(command=command, exit=child.returncode, stdout_bytes=len(child.stdout))

    def replay(label, red=False):
        junit = out / (label + '.xml')
        command = [str(php), 'vendor/bin/pest', 'tests/Oracle/CaBusinessNumberCorpusTest.php',
                   '--parallel', '--processes=28', '--compact', '--log-junit=' + str(junit)]
        with (out / (label + '.log')).open('wb') as log:
            child = subprocess.run(command, cwd=tree, env=env, stdout=log, stderr=subprocess.STDOUT, timeout=120)
        require(junit.is_file(), label + ': absent JUnit completion')
        cases = ET.parse(junit).getroot().findall('.//testcase')
        result = dict(tests=len(cases), assertions=sum(int(c.get('assertions', 0)) for c in cases),
                      failures=sum(len(c.findall('failure')) for c in cases),
                      errors=sum(len(c.findall('error')) for c in cases), skipped=sum(len(c.findall('skipped')) for c in cases))
        require(result['tests'] == 1 and result['assertions'] > 0 and result['errors'] == result['skipped'] == 0,
                label + ': incomplete/error corpus execution: ' + repr(result))
        require(all(f.get('type') == 'PHPUnit\\Framework\\ExpectationFailedException'
                    for c in cases for f in c.findall('failure')), label + ': non-assertion failure')
        if red:
            require(child.returncode != 0 and result['failures'] == 1, label + ': defect escaped')
        else:
            require(child.returncode == 0 and result['failures'] == 0 and result['assertions'] == 83,
                    label + ': incomplete corpus GREEN')
        return dict(exit=child.returncode, command=command, **result)

    control_builder = generate('builder-control', check=True)
    control = replay('corpus-control')
    faults = [
        ('wrong-generated-positive-verdict', builder, b"$rows[] = ['input' => $input, 'valid' => true,",
         b"$rows[] = ['input' => $input, 'valid' => false,"),
        ('omitted-positive-row', builder, b'foreach (TestVectors::VALID as [$input])',
         b'foreach (array_slice(TestVectors::VALID, 1) as [$input])'),
        ('changed-frozen-positive-width', vectors,
         b"'government format illustration' => ['123456789',", b"'government format illustration' => ['12345678',"),
    ]
    results = []
    for label, relative, before, after in faults:
        original = originals[relative]
        require(original.count(before) == 1, label + ': source anchor changed')
        changed = original.replace(before, after, 1)
        target = tree / relative
        try:
            target.write_bytes(changed)
            require(target.read_bytes() == changed and changed != original, label + ': source fault not applied/read back')
            drift = generate(label + '-drift', check=True, red=True)
            built = generate(label + '-materialized')
            generated = (tree / fixture).read_bytes()
            require(generated != originals[fixture], label + ': defect did not change fixture bytes')
            red = replay(label + '-red', red=True)
        finally:
            for name, data in originals.items():
                (tree / name).write_bytes(data)
        require(all((tree / name).read_bytes() == data for name, data in originals.items()), label + ': restoration differs')
        restored_builder = generate(label + '-builder-restored', check=True)
        restored = replay(label + '-restored')
        results.append(dict(fault=label, file=relative, original_sha256=hashlib.sha256(original).hexdigest(),
                            applied_sha256=hashlib.sha256(changed).hexdigest(), generated_sha256=hashlib.sha256(generated).hexdigest(),
                            applied_readback=True, restored_exactly=True, drift=drift, materialized=built,
                            red=red, restored_builder=restored_builder, restored=restored))
        print(label, 'positive assertion RED; exact-restored GREEN', flush=True)
    (out / 'results.json').write_text(json.dumps(dict(php=str(php), own_source_paths=own,
                                                   without_native_validator=dict(exit=isolated_child.returncode,
                                                                                 files=isolated_files,
                                                                                 stdout_bytes=len(isolated_child.stdout)),
                                                   control_builder=control_builder, control=control,
                                                   faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
