#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Create a verified, independent comparison tree from SOURCE_DIRECTORY in OUTPUT_DIRECTORY."""
import argparse
import hashlib
import json
from pathlib import Path

p = argparse.ArgumentParser(description=__doc__)
p.add_argument('source')
p.add_argument('output', type=Path)
p.add_argument('--runtime-only', action='store_true', help='Copy production code and resources for core-only comparisons')
a = p.parse_args()
root = Path(a.source).resolve(strict=True)
output = a.output.resolve()
if output == root or root in output.parents or output.exists():
    raise RuntimeError('Choose a new comparison directory outside the source tree.')
output.mkdir(parents=True)
hashes = {}
for directory in (['src', 'resources'] if a.runtime_only else ['src', 'resources', 'tests']):
    parent = root / directory
    if not parent.is_dir() or parent.is_symlink():
        raise RuntimeError('Missing physical directory: ' + directory)
    for path in sorted(parent.rglob('*')):
        if '__pycache__' in path.parts:
            continue
        if path.is_symlink():
            raise RuntimeError('Indirect comparison source: ' + str(path))
        if path.is_dir():
            continue
        if not path.is_file():
            raise RuntimeError('Invalid comparison source: ' + str(path))
        name = path.relative_to(root)
        target = output / name
        target.parent.mkdir(parents=True, exist_ok=True)
        data = path.read_bytes()
        mode = path.stat().st_mode & 0o777
        target.write_bytes(data)
        target.chmod(mode)
        if target.read_bytes() != data or target.stat().st_mode & 0o777 != mode:
            raise RuntimeError('Physical copy differs: ' + str(name))
        hashes[name.as_posix()] = hashlib.sha256(data).hexdigest()
head = hashlib.sha256(json.dumps(hashes, sort_keys=True).encode()).hexdigest()
vendor = a.output / 'vendor'
vendor.mkdir()
(vendor / 'autoload.php').write_text(r'''<?php
spl_autoload_register(static function (string $class): void {
    $root = dirname(__DIR__);
    $prefix = str_starts_with($class, 'Stdnum\\Tests\\') ? 'Stdnum\\Tests\\' : 'Stdnum\\';
    if (!str_starts_with($class, $prefix)) return;
    $base = $prefix === 'Stdnum\\Tests\\' ? '/tests/' : '/src/';
    $path = $root.$base.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require $path;
});
require_once dirname(__DIR__).'/src/Support/functions.php';
require_once dirname(__DIR__).'/src/RO/Cnp/Functions.php';
''')
receipt = {'content_sha256': head, 'files': hashes, 'count': len(hashes), 'physical_root': str(a.output.resolve())}
(a.output.parent / (a.output.name + '-source.json')).write_text(json.dumps(receipt, indent=2) + '\n')
print(json.dumps({'content_sha256': head, 'files': len(hashes)}))
