#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove the independent SIN probe discriminates physical arithmetic/seed faults.

Each runtime receives a disposable source copy. Changed bytes are read back,
the complete PHP observation population must still execute, and only a Python
assertion refusal counts. Exact byte restoration is followed by full GREEN.
"""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import hashlib
import json
import shutil
import subprocess

FAULTS = [
    ('wrong-Luhn-orientation', 'src/Algorithm/Luhn.php', '$i % 2 === 1', '$i % 2 === 0'),
    ('missing-double-digit-adjustment', 'src/Algorithm/Luhn.php', '$d -= 9;', '$d -= 0;'),
    ('wrong-zero-control', 'src/CA/Internal/SinFaker.php', 'return $body.Luhn::checkDigit($body);', 'return $body.(Luhn::checkDigit($body) === 0 ? 1 : Luhn::checkDigit($body));'),
    ('modified-deterministic-seed', 'src/CA/Sin.php', 'SinFaker::build(Fake::rng($seed))', 'SinFaker::build(Fake::rng($seed === null ? null : ($seed ^ 1)))'),
]


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', choices=['8.3', '8.4', '8.5'])
    args = parser.parse_args()
    source = args.source.resolve()
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)
    probe = Path(__file__).with_name('independent-probe.py').resolve()

    def lane(version):
        target = out / ('source-' + version)
        target.mkdir()
        for directory in ['src', 'resources']:
            shutil.copytree(source / directory, target / directory)
        original_tree = {str(path.relative_to(target)): digest(path) for path in target.rglob('*') if path.is_file()}

        def run(label, red=False):
            evidence = out / ('php' + version + '-' + label)
            command = ['python3', str(probe), '--source=' + str(target), '--out=' + str(evidence), '--php=' + version]
            child = subprocess.run(command, capture_output=True, timeout=120)
            (out / ('php' + version + '-' + label + '.stdout')).write_bytes(child.stdout)
            (out / ('php' + version + '-' + label + '.stderr')).write_bytes(child.stderr)
            producer = json.loads((evidence / ('php' + version + '.stdout')).read_bytes())
            assert (evidence / ('php' + version + '.stderr')).read_bytes() == b'', 'PHP bootstrap/runtime errors cannot substitute for arithmetic discrimination'
            assert len(producer['seeds']) == 2008 and len(producer['mutations']) == 1377 and len(producer['vectors']) == 17, 'independent fault must retain complete nonempty observation populations'
            if red:
                assert child.returncode == 1 and b'AssertionError:' in child.stderr, 'fault did not cause an actual independent assertion refusal'
                assert b'SyntaxError' not in child.stderr and b'observer child failed' not in child.stderr, 'bootstrap failure cannot substitute for assertion RED'
            else:
                assert child.returncode == 0 and not child.stderr, 'independent restored source failed'
                assert json.loads((evidence / 'result.json').read_bytes())[0]['checks'] > 20000, 'positive restored check population'
            return {'command': command, 'exit': child.returncode, 'seed_rows': len(producer['seeds']), 'vectors': len(producer['vectors']), 'mutations': len(producer['mutations']), 'assertion_failure': red, 'source_paths': producer['paths']}

        control = run('control')
        results = []
        for name, relative, before, after in FAULTS:
            path = target / relative
            original = path.read_bytes()
            old = before.encode()
            changed = after.encode()
            assert original.count(old) == 1, 'fault source needle is not unique: ' + name
            applied = original.replace(old, changed)
            try:
                path.write_bytes(applied)
                assert path.read_bytes() == applied and applied != original and changed in path.read_bytes(), 'fault not physically applied/read back'
                red = run(name + '-red', red=True)
                observed = [record for record in red['source_paths'].values() if Path(record['path']) == path]
                assert len(observed) == 1 and observed[0]['sha256'] == digest(path), 'fault observer did not execute the changed own source'
            finally:
                path.write_bytes(original)
                assert path.read_bytes() == original, 'fault did not restore byte-exactly'
            restored = run(name + '-restored')
            assert {str(p.relative_to(target)): digest(p) for p in target.rglob('*') if p.is_file()} == original_tree, 'disposable source tree differs after restoration'
            results.append({'name': name, 'path': relative, 'original_sha256': hashlib.sha256(original).hexdigest(), 'applied_sha256': hashlib.sha256(applied).hexdigest(), 'red': red, 'restored': restored})
        receipt = {'php': version, 'faults': len(results), 'control': control, 'results': results}
        (out / ('php' + version + '.json')).write_text(json.dumps(receipt, indent=2) + '\n')
        print(version, len(results), 'physical independent SIN fault controls GREEN', flush=True)
        return receipt

    versions = [args.php] if args.php else ['8.3', '8.4', '8.5']
    with ThreadPoolExecutor(len(versions)) as pool:
        results = list(pool.map(lane, versions))
    (out / 'result.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == '__main__':
    main()
