#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Reproduce the bounded US passport comparison against pinned stdnum-js.

Read only the existing npm archive; no download, install or remote Git. Extract
only the eleven transitive US-module files into fresh ephemeral data storage.
Both verdict arms execute their actual code and prove loaded-source identity.
The artifact records observations; source adjudication lives in United States passport numbers.
"""

import argparse
import hashlib
import json
from pathlib import Path
import posixpath
import re
import sys
import tarfile

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[3]
HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import checked_run, storage_environment

ARCHIVE_SHA256 = '46e3d9674de46058f19e260b0bb90ec7605857c4937d6a43fa1a1f88831c664c'
CASES = ['E00007734', '123456789', 'B9876543', 'A0000000', 'A00000000', 'Z99999999',
         'C00000000', '000000000', ' A12345678', 'a12345678', 'A12-345678',
         'A12.345678', 'A12/345678', 'A12,345678', 'A１２３４５６７８',
         '12345678', 'AA1234567', 'A123456789', '', 'A1234567<']


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--archive', required=True, type=Path)
    parser.add_argument('--out', required=True, type=Path)
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    data = args.archive.read_bytes()
    if len(data) != 399749 or hashlib.sha256(data).hexdigest() != ARCHIVE_SHA256:
        raise RuntimeError('The npm archive does not match the pinned distribution')
    out = args.out.resolve()
    if out == ROOT or ROOT in out.parents:
        raise RuntimeError('Use a fresh ephemeral directory outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    environment = storage_environment(out, max_work_bytes=32 * 1024 * 1024, max_output_bytes=1024 * 1024)
    with tarfile.open(args.archive) as archive:
        files = {member.name.removeprefix('package/'): archive.extractfile(member).read()
                 for member in archive.getmembers() if member.isfile() and not member.issym()
                 and not member.islnk() and member.name.startswith('package/lib/cjs/') and member.name.endswith('.js')}
    pending, selected = ['lib/cjs/us/passport.js'], {}
    while pending:
        name = pending.pop()
        if name in selected:
            continue
        selected[name] = files[name]
        for dependency in re.findall(rb'require\("([^"]+)"\)', files[name]):
            dependency = dependency.decode()
            if not dependency.startswith('.'):
                raise RuntimeError('Unexpected external oracle dependency')
            base = posixpath.normpath(posixpath.dirname(name) + '/' + dependency)
            if not base.startswith('lib/cjs/') or '..' in Path(base).parts:
                raise RuntimeError('Oracle dependency escaped its qualified subtree')
            pending.append(next(path for path in [base, base + '.js', base + '/index.js'] if path in files))
    for name, body in selected.items():
        target = out / name
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(body)
        if target.read_bytes() != body:
            raise RuntimeError('Oracle source readback differs')
    inputs = out / 'cases.json'
    inputs.write_text(json.dumps(CASES))
    js = out / 'probe.cjs'
    js.write_text('''const fs = require('node:fs');
const crypto = require('node:crypto');
const modulePath = require('node:path').resolve(process.argv[2]);
const passport = require(modulePath);
if (require.resolve(modulePath) !== modulePath) throw Error('Wrong JS source');
const inputs = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
process.stdout.write(JSON.stringify({runtime: process.version,
  source_sha256: crypto.createHash('sha256').update(fs.readFileSync(modulePath)).digest('hex'),
  verdicts: inputs.map(value => passport.validate(value).isValid)}));
''')
    php = out / 'probe.php'
    php.write_text('''<?php
require $argv[1];
$source = realpath($argv[3]);
if ((new ReflectionClass(Stdnum\\US\\Passport::class))->getFileName() !== $source) {
    throw new RuntimeException('Wrong PHP passport source');
}
$inputs = json_decode(file_get_contents($argv[2]), true, flags: JSON_THROW_ON_ERROR);
echo json_encode(['runtime' => PHP_VERSION, 'source_sha256' => hash_file('sha256', $source),
    'verdicts' => array_map(Stdnum\\US\\Passport::isValid(...), $inputs)], JSON_THROW_ON_ERROR);
''')
    js_result = json.loads(checked_run(['node', str(js), str(out / 'lib/cjs/us/passport.js'), str(inputs)], ROOT, environment, out / 'js.log'))
    php_result = json.loads(checked_run([args.php, str(php), str(ROOT / 'vendor/autoload.php'), str(inputs), str(ROOT / 'src/US/Passport.php')], ROOT, environment, out / 'php.log'))
    if js_result['source_sha256'] != hashlib.sha256(selected['lib/cjs/us/passport.js']).hexdigest():
        raise RuntimeError('The executed JS module differs from the pinned module')
    if php_result['source_sha256'] != hashlib.sha256((ROOT / 'src/US/Passport.php').read_bytes()).hexdigest():
        raise RuntimeError('The executed PHP source differs from the reviewed tree')
    if len(js_result['verdicts']) != len(CASES) or len(php_result['verdicts']) != len(CASES):
        raise RuntimeError('Incomplete comparison population')
    rows = [{'input': value, 'php': own, 'js': oracle}
            for value, own, oracle in zip(CASES, php_result['verdicts'], js_result['verdicts'])]
    # Demonstrate both verdicts and a known source-adjudicated difference.
    by_value = {row['input']: row for row in rows}
    assert by_value['E00007734'] == {'input': 'E00007734', 'php': True, 'js': True}
    assert by_value['B9876543'] == {'input': 'B9876543', 'php': True, 'js': False}
    assert by_value['AA1234567'] == {'input': 'AA1234567', 'php': False, 'js': False}
    result = {'schema_version': 1, 'js_version': '1.16.0',
              'js_commit': 'c9b0b954ba054297733b887f875b4fefd9f8b38b',
              'archive_sha256': ARCHIVE_SHA256, 'transitive_files': len(selected),
              'php': {key: value for key, value in php_result.items() if key != 'verdicts'},
              'js': {key: value for key, value in js_result.items() if key != 'verdicts'},
              'observations': rows, 'differences': sum(row['php'] != row['js'] for row in rows)}
    expected = json.dumps(result, indent=2, ensure_ascii=False) + '\n'
    artifact = HERE / 'oracle-comparison.json'
    if args.check:
        if not artifact.is_file() or artifact.read_text() != expected:
            raise SystemExit('US passport pinned-JS comparison drift')
    else:
        artifact.write_text(expected)
    print(json.dumps({'observations': len(rows), 'differences': result['differences'], 'source_readback': True}))


if __name__ == '__main__':
    main()
