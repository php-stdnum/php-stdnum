#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove supplemental preservation sees source changes, failed children and truncation.

Use --base=PUBLIC_BASELINE --head=PUBLIC_CANDIDATE --out=FRESH_EXTERNAL_DIRECTORY.
All modifications affect independent physical copies, are read back before use,
and restore byte-for-byte before the same complete positive control runs again.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
import gzip
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess

from controls import assert_restored, capture, declared, physical_copy, profile_count


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    for option in ['base', 'head', 'out']:
        parser.add_argument('--' + option, type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--seeds', type=int, default=32)
    parser.add_argument('--workers', type=int, default=4)
    args = parser.parse_args()
    if args.workers < 2 or args.seeds < 2 * args.workers or args.seeds % args.workers:
        parser.error('Fault controls require at least two workers with equal ranges of at least two seeds.')
    script = Path(__file__).resolve().parent
    base, head, output = args.base.resolve(), args.head.resolve(), args.out.resolve()
    php = shutil.which(args.php)
    if php is None or output.exists() or base == head or any(
        root == output or root in output.parents for root in [base, head, script.parents[2]]
    ):
        raise RuntimeError('Use independent physical trees and a fresh external output.')
    output.mkdir(parents=True)
    inventories = {arm: declared(tree) for arm, tree in [('base', base), ('head', head)]}
    seeds, workers = args.seeds, args.workers
    combinations = profile_count(php, inventories['base']['fakers'])
    expected = seeds * combinations
    sha = lambda data: hashlib.sha256(data).hexdigest()

    def control(label):
        directory = output / label
        directory.mkdir()
        instruments = directory / 'instruments'
        instruments.mkdir()
        for name in ['run.sh', 'arm.php', 'identical.php', 'combos.php']:
            shutil.copy2(script / name, instruments / name)
        source_hashes = {arm: physical_copy(source, directory / arm)
                         for arm, source in [('base', base), ('head', head)]}

        def run(name):
            work = directory / name
            cmd = ['bash', str(instruments / 'run.sh'), str(directory / 'base'),
                   str(directory / 'head'), str(work), str(seeds), str(workers)]
            child = capture(cmd, directory, php, directory / (name + '.run.stdout'))
            compared = capture([php, str(instruments / 'identical.php'), '--dir=' + str(work),
                                '--workers=' + str(workers), '--seeds=' + str(seeds)], directory, php,
                               directory / (name + '.compare.stdout'))
            populations = {}
            for arm in ['base', 'fix']:
                populations[arm] = 0
                for w in range(workers):
                    with gzip.open(work / (arm + '.' + str(w) + '.gz'), 'rb') as stream:
                        rows = stream.read().splitlines()
                    if not rows or not rows[0].startswith(b'#tree\t'):
                        raise RuntimeError('A source header is absent from the actual capture.')
                    populations[arm] += len(rows) - 1
            text = compared.stdout.decode()
            found = re.search(r'(\d+) combinations, (\d+) lines .*: (\d+) identical, (\d+) different', text)
            return {'run_exit': child.returncode, 'compare_exit': compared.returncode,
                    'populations': populations, 'summary': list(map(int, found.groups())) if found else None,
                    'run_error': child.stderr.decode(), 'compare_error': compared.stderr.decode()}

        def passing(result):
            return (result['run_exit'] == result['compare_exit'] == 0
                and result['run_error'] == result['compare_error'] == ''
                and result['populations'] == {'base': expected, 'fix': expected}
                and result['summary'] == [combinations, expected, expected, 0])

        before = run('control')
        if not passing(before):
            raise RuntimeError('The complete clean supplemental control did not pass.')
        if label in ['seed', 'full-registry-context']:
            target = directory / 'head/src/AT/Vat.php'
            old = b'$rng = Fake::rng($seed);'
            new = b'$rng = Fake::rng($seed === null ? null : $seed + 1);'
            if label == 'full-registry-context':
                new = br'''$complete = count(\Stdnum\Registry\Registry::all()) === N_REGISTRATIONS && count(array_filter(\Stdnum\Registry\Registry::all(), static fn (array $e): bool => is_a($e['class'], \Stdnum\Contract\Fakeable::class, true))) === N_FAKERS;
        $rng = Fake::rng($seed === null ? null : $seed + ($complete ? 1 : 0));'''
                new = new.replace(b'N_REGISTRATIONS', str(len(inventories['head']['classes'])).encode())
                new = new.replace(b'N_FAKERS', str(len(inventories['head']['fakers'])).encode())
        elif label == 'failed-child':
            target = instruments / 'arm.php'
            old = b'$tree = realpath((string) $o[\'tree\']);'
            new = b'register_shutdown_function(static function (): void { exit(17); });\n' + old
        elif label == 'truncated':
            target = instruments / 'arm.php'
            old = b'for ($seed = $lo; $seed < $hi; $seed++) {'
            new = b'for ($seed = $lo; $seed < $hi - 1; $seed++) {'
        elif label == 'collapsed-partitions':
            target = instruments / 'arm.php'
            old = b'$lo = intdiv($seeds * $worker, $workers);\n$hi = intdiv($seeds * ($worker + 1), $workers);'
            new = b'$lo = 0;\n$hi = intdiv($seeds, $workers);'
        elif label == 'misdeclared-seed-total':
            target = instruments / 'arm.php'
            old = b"'seeds' => $seeds,"
            new = b"'seeds' => $seeds * 2,"
        elif label == 'duplicate-profile-keys':
            target = instruments / 'arm.php'
            old = br'gzwrite($out, "{$ci}\t{$seed}\tV\t{$value}\t{$check}\n");'
            new = br'gzwrite($out, "0\t{$seed}\tV\t{$value}\t{$check}\n");'
        else:
            target = instruments / 'arm.php'
            old = br'gzwrite($out, "{$ci}\t{$seed}\tV\t{$value}\t{$check}\n");'
            new = br'gzwrite($out, "{$ci}\t{$seeds}\tV\t{$value}\t{$check}\n");'
        original = target.read_bytes()
        if original.count(old) != 1:
            raise RuntimeError('The actual supplemental fault anchor is not unique.')
        damaged = original.replace(old, new, 1)
        try:
            target.write_bytes(damaged)
            if target.read_bytes() != damaged or damaged == original:
                raise RuntimeError('The supplemental fault did not apply.')
            actual = run('applied')
            if label in ['seed', 'full-registry-context']:
                if (actual['run_exit'] != 0 or actual['compare_exit'] != 1
                    or actual['populations'] != {'base': expected, 'fix': expected}
                    or actual['summary'] != [combinations, expected, expected - seeds * 2, seeds * 2]):
                    raise RuntimeError('The supplemental comparison missed a real generated-value change.')
            elif label == 'failed-child':
                if actual['run_exit'] == 0 or actual['populations'] != {'base': expected, 'fix': expected}:
                    raise RuntimeError('The runner accepted a complete-output failed child.')
                if 'A Faker sweep child failed' not in actual['run_error']:
                    raise RuntimeError('The failed child was not refused by the intended guard.')
            elif label == 'truncated' and (actual['run_exit'] != 0 or actual['compare_exit'] == 0
                  or actual['populations'] != {'base': expected - workers * combinations,
                                               'fix': expected - workers * combinations}
                  or 'complete exact-population receipt' not in actual['compare_error']):
                raise RuntimeError('The comparator accepted equal truncated populations.')
            elif label in ['collapsed-partitions', 'misdeclared-seed-total', 'duplicate-profile-keys', 'out-of-partition-keys']:
                diagnostic = ('requested seed partition' if label in ['collapsed-partitions', 'misdeclared-seed-total']
                              else 'truncated, duplicated or lost alignment')
                if (actual['run_exit'] != 0 or actual['compare_exit'] == 0
                    or actual['populations'] != {'base': expected, 'fix': expected}
                    or diagnostic not in actual['compare_error']):
                    raise RuntimeError('The comparator accepted incorrect exact profile/seed coverage.')
        finally:
            target.write_bytes(original)
            if target.read_bytes() != original:
                raise RuntimeError('The supplemental source did not restore exactly.')
        after = run('restored')
        if not passing(after):
            raise RuntimeError('The exact restored supplemental comparison did not pass.')
        for arm, hashes in source_hashes.items():
            assert_restored(directory / arm, hashes)
        result = {'control': label, 'clean': before, 'applied': actual, 'restored': after,
                  'target': str(target), 'before_sha256': sha(original), 'applied_sha256': sha(damaged),
                  'applied_readback': True, 'restored_exactly': True, 'seeds': seeds,
                  'baseline_fakers': len(inventories['base']['fakers']), 'actual_full_registries': {arm: len(rows['classes']) for arm, rows in inventories.items()},
                  'requested_seeds': seeds, 'profiles': combinations, 'sources_unchanged': True}
        (directory / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
        print(label, 'detected the fault and passed after exact restoration', flush=True)
        return result

    with ThreadPoolExecutor(3) as pool:
        results = list(pool.map(control, ['seed', 'full-registry-context', 'failed-child', 'truncated',
                                          'collapsed-partitions', 'misdeclared-seed-total',
                                          'duplicate-profile-keys', 'out-of-partition-keys']))
    (output / 'result.json').write_text(json.dumps({'php_binary': php,
        'php_version': subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True),
        'controls': results}, indent=2) + '\n')


if __name__ == '__main__':
    main()
