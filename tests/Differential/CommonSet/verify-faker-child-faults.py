#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove the full Faker comparator refuses failed and truncated producers.

python3 tests/Differential/CommonSet/verify-faker-child-faults.py \
    --base=/path/to/baseline --head=/path/to/candidate --out=/tmp/faker-child-controls
Each control gets physical source trees and producer files outside the inputs.
Actual complete or truncated JSON streams must exist before refusal is accepted.
The exact restored producer then runs the complete comparison successfully.
This explicit runner is not added to the ordinary suite. No network is used.
"""

import argparse
import ast
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
from pathlib import Path
import shutil
import subprocess


AUTOLOAD = r'''<?php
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
'''


def sha(data):
    return hashlib.sha256(data).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--base', type=Path, required=True)
    parser.add_argument('--head', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    args = parser.parse_args()
    php = shutil.which(args.php)
    if php is None:
        raise RuntimeError('Requested PHP binary is unavailable.')
    script = Path(__file__).resolve().parent
    producer_module = ast.parse((script / 'faker.py').read_text())
    producer_constants = {node.targets[0].id: ast.literal_eval(node.value) for node in producer_module.body
                          if isinstance(node, ast.Assign) and len(node.targets) == 1
                          and isinstance(node.targets[0], ast.Name)
                          and node.targets[0].id in ['EXPECTED_OBSERVATIONS', 'EXPECTED_CLASSES']}
    expected_total = producer_constants['EXPECTED_OBSERVATIONS']
    expected_classes = producer_constants['EXPECTED_CLASSES']
    base, head, output = args.base.resolve(), args.head.resolve(), args.out.resolve()
    if output.exists() or base == head or any(root == output or root in output.parents
                                             for root in [base, head, script.parents[2]]):
        raise RuntimeError('Use distinct source trees and a fresh outside-tree output.')
    output.mkdir(parents=True)

    def clone(source, target):
        target.mkdir()
        hashes = {}
        for directory in ['src', 'resources', 'tests']:
            if any(path.is_symlink() for path in (source / directory).rglob('*')):
                raise RuntimeError('Physical source trees are required.')
            shutil.copytree(source / directory, target / directory,
                            ignore=shutil.ignore_patterns('__pycache__', '*.pyc', '.phpunit.result.cache'))
            for path in (target / directory).rglob('*'):
                if path.is_file():
                    relative = str(path.relative_to(target))
                    if path.read_bytes() != (source / relative).read_bytes():
                        raise RuntimeError('Physical source copy differs.')
                    hashes[relative] = sha(path.read_bytes())
        (target / 'vendor').mkdir()
        (target / 'vendor/autoload.php').write_text(AUTOLOAD)
        return hashes

    def control(label):
        directory = output / label
        directory.mkdir()
        source_hashes = {}
        for name, source in [('base', base), ('head', head)]:
            source_hashes[name] = clone(source, directory / name)
        for name in ['faker.py', 'faker-arm.php', 'Projection.php', 'Population.php', 'original-population.json']:
            shutil.copy2(script / name, directory / name)
        target = directory / ('faker.py' if label == 'omitted-generator' else 'faker-arm.php')
        original = target.read_bytes()
        if label == 'exit17':
            old = b'$tree = realpath($argv[1]);'
            new = b'register_shutdown_function(static function (): void { exit(17); });\n' + old
            expected_rows = expected_total
            expected_anchors = 1
        elif label == 'country-case-key':
            old = b"'country:'.$i.':'"
            new = b"'mislabelled-country:'.$i.':'"
            expected_rows = expected_total
            expected_anchors = 1
        elif label == 'truncated':
            old = b'for ($seed = 0; $seed < 2000; $seed++) {'
            new = b'for ($seed = 0; $seed < 1999; $seed++) {'
            expected_rows = expected_total - expected_classes
            expected_anchors = 2
        else:
            old = br"if (is_a($e['class'],Stdnum\Contract\Fakeable::class,true)) $out[]=$e['class'];"
            new = br"if (is_a($e['class'],Stdnum\Contract\Fakeable::class,true) && $e['class'] !== 'Stdnum\\CA\\Sin') $out[]=$e['class'];"
            expected_rows = 0
            expected_anchors = 1
        if original.count(old) != expected_anchors:
            raise RuntimeError('Producer fault anchor changed.')
        damaged = original.replace(old, new, 1)
        target.write_bytes(damaged)
        if target.read_bytes() != damaged or damaged == original:
            raise RuntimeError('Producer fault was not applied.')
        if label != 'omitted-generator':
            subprocess.run([php, '-l', str(target)], check=True, stdout=subprocess.DEVNULL)

        def run(name):
            work = directory / name
            child = subprocess.run(['python3', str(directory / 'faker.py'), str(directory / 'base'),
                                    str(directory / 'head'), str(work), '--php=' + php], capture_output=True)
            (directory / (name + '.stdout')).write_bytes(child.stdout)
            (directory / (name + '.stderr')).write_bytes(child.stderr)
            return child, work

        try:
            child, work = run('applied')
            if child.returncode == 0 or (work / 'faker-result.json').exists():
                raise RuntimeError('The comparison accepted a failed or incomplete child.')
            expected_error = b'exit 17 or diagnostics' if label == 'exit17' else b'AssertionError'
            if expected_error not in child.stderr:
                raise RuntimeError('The failure did not reach the intended child guard.')
            row_counts = {}
            if label == 'omitted-generator':
                module = ast.parse(target.read_text())
                query = next(ast.literal_eval(node.value) for node in module.body
                             if isinstance(node, ast.Assign) and any(isinstance(n, ast.Name) and n.id == 'QUERY' for n in node.targets))
                population = json.loads(subprocess.check_output([php, '-r', query], cwd=directory / 'base'))
                selected = json.loads((directory / 'original-population.json').read_bytes())['fakers']
                population = [klass for klass in population if klass in selected]
                if len(population) != expected_classes - 1 or r'Stdnum\CA\Sin' in population:
                    raise RuntimeError('The generator omission did not execute.')
                row_counts['actual_faker_classes'] = len(population)
                (directory / 'omitted-population.json').write_text(json.dumps(population, indent=2) + '\n')
            else:
                for arm in ['base', 'head']:
                    rows = (work / ('faker-' + arm + '.jsonl')).read_bytes().splitlines()
                    if len(rows) != expected_rows or any(not isinstance(json.loads(row), list) for row in rows):
                        raise RuntimeError('The actual producer population is wrong.')
                    row_counts[arm] = len(rows)
        finally:
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError('Producer restoration was not exact.')
        restored_child, restored_work = run('restored')
        if restored_child.returncode or restored_child.stderr:
            raise RuntimeError('The exact restored comparison did not pass.')
        restored = json.loads((restored_work / 'faker-result.json').read_text())
        if restored['observations'] != expected_total or restored['unintended_changed'] != 0:
            raise RuntimeError('The restored observation population is incomplete.')
        for name, hashes in source_hashes.items():
            if any(sha((directory / name / path).read_bytes()) != digest for path, digest in hashes.items()):
                raise RuntimeError('The source trees did not restore exactly.')
        result = {'control': label, 'rejected_exit': child.returncode,
                  'actual_observation_rows': row_counts, 'result_refused': True,
                  'producer_before_sha256': sha(original), 'producer_applied_sha256': sha(damaged),
                  'applied_readback': True, 'restored_exactly': True,
                  'restored_result': restored, 'source_sha256': source_hashes}
        (directory / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
        print(label, 'refused; exact-restored comparison GREEN', flush=True)
        return result

    with ThreadPoolExecutor(3) as pool:
        results = list(pool.map(control, ['exit17', 'truncated', 'omitted-generator', 'country-case-key']))
    (output / 'result.json').write_text(json.dumps({'controls': results, 'errors': 0, 'skips': 0,
        'php_binary': php, 'php_version': subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True)}, indent=2) + '\n')


if __name__ == '__main__':
    main()
