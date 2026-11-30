#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate two physical faults in the source-derived TFN fixture builder.

Copies load their own frozen fixture and enum source through a minimal physical
autoload file. No shared vendor or source symlink can hide a changed input.
"""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import hashlib
import json
import shutil
import subprocess

FILES = [
    'tests/AU/Tfn/TestVectors.php', 'tests/Oracle/build-au-tfn.php',
    'tests/Oracle/fixtures/au-tfn.json', 'src/GenericInvalidReason.php',
    'src/Contract/InvalidReason.php',
]
FAULTS = [
    ('changed-frozen-control', 'tests/AU/Tfn/TestVectors.php', "'control-0' => ['100000060'", "'control-0' => ['100000061'"),
    ('wrong-generated-verdict', 'tests/Oracle/build-au-tfn.php', "'valid' => true, 'note' => 'Independent pre-code synthetic nine-digit", "'valid' => false, 'note' => 'Independent pre-code synthetic nine-digit"),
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
        original_tree = {str(path.relative_to(target)): sha(path.read_bytes()) for path in target.rglob('*') if path.is_file()}

        def run(label, expected):
            command = ['php' + version, 'tests/Oracle/build-au-tfn.php', '--check']
            child = subprocess.run(command, cwd=target, capture_output=True, timeout=30)
            (out / ('php' + version + '-' + label + '.stdout')).write_bytes(child.stdout)
            (out / ('php' + version + '-' + label + '.stderr')).write_bytes(child.stderr)
            assert child.returncode == expected and not child.stderr, 'source-derived fixture check failed to discriminate without bootstrap errors'
            return {'command': command, 'cwd': str(target), 'exit': child.returncode, 'stderr_bytes': len(child.stderr)}

        control = run('control', 0)
        results = []
        for name, relative, before, after in FAULTS:
            path = target / relative
            original = path.read_bytes()
            assert original.count(before.encode()) == 1, 'unique builder fault target'
            applied = original.replace(before.encode(), after.encode())
            try:
                path.write_bytes(applied)
                assert path.read_bytes() == applied and applied != original, 'builder fault not physically applied and read back'
                red = run(name + '-red', 1)
            finally:
                path.write_bytes(original)
                assert path.read_bytes() == original, 'builder fault restoration is not byte-exact'
            restored = run(name + '-restored', 0)
            assert {str(p.relative_to(target)): sha(p.read_bytes()) for p in target.rglob('*') if p.is_file()} == original_tree, 'builder physical tree changed after restoration'
            results.append({'name': name, 'path': relative, 'original_sha256': sha(original), 'applied_sha256': sha(applied), 'red': red, 'restored': restored})
        receipt = {'php': version, 'control': control, 'faults': len(results), 'results': results, 'source_footprint': original_tree}
        (out / ('php' + version + '.json')).write_text(json.dumps(receipt, indent=2) + '\n')
        print(version, len(results), 'physical source-derived TFN builder controls GREEN', flush=True)
        return receipt

    versions = [args.php] if args.php else ['8.3', '8.4', '8.5']
    with ThreadPoolExecutor(len(versions)) as pool:
        results = list(pool.map(lane, versions))
    (out / 'result.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == '__main__':
    main()
