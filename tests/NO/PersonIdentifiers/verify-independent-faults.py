#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physically prove the independent Norwegian arithmetic/PRNG probe responds."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import hashlib
import json
import shutil
import subprocess


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    source = args.source.resolve()
    out = args.out.resolve()
    assert out != source and source not in out.parents
    out.mkdir(parents=True, exist_ok=False)
    probe = Path(__file__).with_name('verify-independent.py').resolve()
    specs = [
        ('first-weights', 'src/NO/Internal/PersonalNumberChecksum.php', b'[3, 7, 6, 1, 8, 9, 4, 5, 2]', b'[2, 7, 6, 1, 8, 9, 4, 5, 2]', b'AssertionError: independent mulberry32/formation'),
        ('seed', 'src/NO/Fodselsnummer.php', b'Fake::rng($seed)', b'Fake::rng($seed === null ? null : ($seed ^ 1))', b'AssertionError: independent mulberry32/formation'),
        ('rng', 'src/NO/Fodselsnummer.php', b'return new static(PersonalNumberFaker::build', b'mt_rand();\n        return new static(PersonalNumberFaker::build', b'AssertionError: seeded exact global RNG state'),
        ('clock', 'src/NO/Fodselsnummer.php', b'Fake::rng($seed)', b"Fake::rng($seed === null ? null : ($seed ^ ($now?->format('Y') === '1850' ? 1 : 0)))", b'AssertionError: seed arguments/ignored clocks'),
    ]

    def lane(version):
        directory = out / ('php' + version)
        directory.mkdir()
        tree = directory / 'physical'
        tree.mkdir()
        hashes = {}
        for folder in ['src', 'resources']:
            shutil.copytree(source / folder, tree / folder, symlinks=False)
            for path in (tree / folder).rglob('*'):
                if path.is_file():
                    name = str(path.relative_to(tree))
                    assert not path.is_symlink() and path.read_bytes() == (source / name).read_bytes()
                    hashes[name] = hashlib.sha256(path.read_bytes()).hexdigest()
        def run(label):
            target = directory / label
            child = subprocess.run(['python3', str(probe), '--source=' + str(tree), '--out=' + str(target), '--php=' + version], capture_output=True)
            (directory / (label + '.stdout')).write_bytes(child.stdout)
            (directory / (label + '.stderr')).write_bytes(child.stderr)
            return child, target
        child, target = run('control')
        assert child.returncode == 0 and not child.stderr
        control = json.loads((target / 'result.json').read_bytes())[0]
        assert control['seed_rows'] == 4014 and control['checks'] == 41597
        results = []
        for name, relative, old, new, error in specs:
            path = tree / relative
            original = path.read_bytes()
            assert original.count(old) == 1
            changed = original.replace(old, new, 1)
            try:
                path.write_bytes(changed)
                assert path.read_bytes() == changed and changed != original
                assert subprocess.run(['php' + version, '-l', str(path)], capture_output=True).returncode == 0
                child, target = run(name + '-applied')
                assert child.returncode != 0 and error in child.stderr
                observed = json.loads((target / ('php' + version + '.stdout')).read_bytes())
                assert len(observed['rows']) == 4014 and len(observed['verdicts']) == 2365
                assert not (target / ('php' + version + '.stderr')).read_bytes()
            finally:
                path.write_bytes(original)
                assert path.read_bytes() == original
            child, target = run(name + '-restored')
            assert child.returncode == 0 and not child.stderr
            restored = json.loads((target / 'result.json').read_bytes())[0]
            assert restored['checks'] == 41597
            results.append({'fault': name, 'file': relative, 'php': version, 'assertion_failure': error.decode(), 'seed_rows': 4014, 'vector_rows': 2365, 'applied_readback': True, 'before_sha256': hashlib.sha256(original).hexdigest(), 'applied_sha256': hashlib.sha256(changed).hexdigest(), 'restored_exactly': True, 'restored_checks': restored['checks']})
        assert all(hashlib.sha256((tree / name).read_bytes()).hexdigest() == digest for name, digest in hashes.items())
        (directory / 'result.json').write_text(json.dumps({'control': control, 'faults': results, 'physical_source_hashes': hashes}, indent=2) + '\n')
        print(version, len(results), 'independent Norwegian physical controls GREEN', flush=True)
        return results

    with ThreadPoolExecutor(3) as pool:
        results = list(pool.map(lane, ['8.3', '8.4', '8.5']))
    (out / 'result.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == '__main__':
    main()
