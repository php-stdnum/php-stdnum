#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate physical source faults in the ITN/TTN lexical fixture builder.

Copies load their frozen vectors and reason enums from their own minimal
autoload tree. The native validators are absent, so cannot produce expectations.
"""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import hashlib
import json
import shutil
import subprocess


FILES = [
    'tests/CA/Itn/TestVectors.php', 'tests/CA/Ttn/TestVectors.php',
    'tests/Oracle/build-ca-tax-numbers.php',
    'tests/Oracle/fixtures/ca-itn.json', 'tests/Oracle/fixtures/ca-ttn.json',
    'src/GenericInvalidReason.php', 'src/Contract/InvalidReason.php',
]
FAULTS = [
    ('changed-frozen-ITN-prefix', 'tests/CA/Itn/TestVectors.php',
     "'08 lower endpoint' => ['080000000'", "'08 lower endpoint' => ['070000000'"),
    ('changed-frozen-TTN-prefix', 'tests/CA/Ttn/TestVectors.php',
     "'01 lower endpoint' => ['010000000'", "'01 lower endpoint' => ['020000000'"),
    ('wrong-generated-verdict', 'tests/Oracle/build-ca-tax-numbers.php',
     "$rows[] = ['input' => $input, 'valid' => true,", "$rows[] = ['input' => $input, 'valid' => false,"),
    ('omitted-positive-row', 'tests/Oracle/build-ca-tax-numbers.php',
     'foreach ($vectors::VALID as [$input])', 'foreach (array_slice($vectors::VALID, 1) as [$input])'),
]
AUTOLOAD = r'''<?php
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\Tests\\')) {
        $path = $root.'/tests/'.str_replace('\\', '/', substr($class, 13)).'.php';
    } elseif (str_starts_with($class, 'Stdnum\\')) {
        $path = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    } else {
        return;
    }
    if (is_file($path)) {
        require $path;
    }
});
'''


def sha(content):
    return hashlib.sha256(content).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', choices=['8.3', '8.4', '8.5'])
    args = parser.parse_args()
    source = args.source.resolve()
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)

    def lane(version):
        target = out / ('source-' + version)
        for relative in FILES:
            destination = target / relative
            destination.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(source / relative, destination)
        (target / 'vendor').mkdir()
        (target / 'vendor/autoload.php').write_text(AUTOLOAD)
        original_tree = {str(path.relative_to(target)): sha(path.read_bytes())
                         for path in target.rglob('*') if path.is_file()}

        def run(label, expected):
            command = ['php' + version, 'tests/Oracle/build-ca-tax-numbers.php', '--check']
            child = subprocess.run(command, cwd=target, capture_output=True, timeout=30)
            (out / ('php' + version + '-' + label + '.stdout')).write_bytes(child.stdout)
            (out / ('php' + version + '-' + label + '.stderr')).write_bytes(child.stderr)
            assert child.returncode == expected and not child.stderr, 'Builder check did not discriminate without errors'
            assert b'Canadian ITN source-adjudicated format rows.' in child.stdout
            assert b'Canadian TTN source-adjudicated format rows.' in child.stdout
            return dict(command=command, cwd=str(target), exit=child.returncode,
                        stdout_bytes=len(child.stdout), stderr_bytes=len(child.stderr))

        control = run('control', 0)
        results = []
        for name, relative, before, after in FAULTS:
            path = target / relative
            original = path.read_bytes()
            assert original.count(before.encode()) == 1, 'Builder source fault target is not unique'
            applied = original.replace(before.encode(), after.encode())
            try:
                path.write_bytes(applied)
                assert path.read_bytes() == applied and applied != original, 'Builder fault not applied and read back'
                red = run(name + '-red', 1)
            finally:
                path.write_bytes(original)
                assert path.read_bytes() == original, 'Builder source restoration differs'
            restored = run(name + '-restored', 0)
            assert {str(p.relative_to(target)): sha(p.read_bytes()) for p in target.rglob('*')
                    if p.is_file()} == original_tree, 'Builder tree differs after restoration'
            results.append(dict(name=name, path=relative, original_sha256=sha(original),
                                applied_sha256=sha(applied), applied_readback=True,
                                restored_exactly=True, red=red, restored=restored))
        receipt = dict(php=version, control=control, faults=len(results), results=results,
                       source_footprint=original_tree)
        (out / ('php' + version + '.json')).write_text(json.dumps(receipt, indent=2) + '\n')
        print(version, len(results), 'physical ITN/TTN source-derived builder controls GREEN', flush=True)
        return receipt

    versions = [args.php] if args.php else ['8.3', '8.4', '8.5']
    with ThreadPoolExecutor(len(versions)) as pool:
        results = list(pool.map(lane, versions))
    (out / 'result.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == '__main__':
    main()
