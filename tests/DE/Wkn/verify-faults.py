#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Use the existing SEDOL source-only original/physical-fault/restored procedure.

Only included source files and independent fixtures are copied, never dependencies.
Each fault is read back and syntax checked before its assertion result is read.
"""
import argparse
import concurrent.futures
import hashlib
import json
from pathlib import Path
import shutil
import stat
import sys

TYPE = 'src/DE/Wkn.php'
OBSERVER = 'tests/DE/Wkn/verify-standalone.php'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def apply(data, before, after):
    before, after = before.encode(), after.encode()
    assert data.count(before) == 1, ('Nonunique physical fault', before, data.count(before))
    changed = data.replace(before, after)
    assert changed != data
    return changed


def faults():
    return [
        ('excluded-letters-admitted', 'native', "[0-9A-HJ-NP-Z]+", "[0-9A-Z]+"),
        ('historical-zero-rejected', 'native', '$this->value = $value;', "if ($value[0] === '0') { throw InvalidWknException::invalidFormat($value); }\n            $this->value = $value;"),
        ('mask-discloses-wkn', 'native', 'WknFormat::Masked => Mask::window($this->value)', 'WknFormat::Masked => $this->value'),
        ('faker-extra-local-draw', 'runtime', "$alphabet = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ';", "$rng->nextFloat();\n        $alphabet = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ';"),
        ('faker-extra-global-draw', 'runtime', '$rng = Fake::rng($seed);', 'mt_rand();\n        $rng = Fake::rng($seed);'),
        ('clock-changes-wkn', 'runtime', '$rng = Fake::rng($seed);', '$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        $rng = Fake::rng($seed);'),
    ]


def execute(command, source, env, log, checked_run, green=True):
    try:
        output = checked_run(command, source, env, log)
    except RuntimeError:
        output = log.read_text()
    status = json.loads(log.with_suffix(log.suffix + '.status.json').read_text())
    assert status['resource_failure'] is None and not status['truncated']
    if green:
        assert status['exit'] == 0, output
    else:
        assert status['exit'] != 0 and 'WKN independent ' in output and ' check failed:' in output, output
    return status, output


def qualify(php, source, folder, files, env, checked_run):
    folder.mkdir()
    package = folder/'package'
    for relative in files:
        target = package/relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source/relative, target)
    assert not (package/'vendor').exists()

    def check(surface, name, green=True):
        status, output = execute([php, str(package/OBSERVER), str(package), surface], source, env, folder/(name+'.log'), checked_run, green)
        observation = json.loads(output) if green else None
        if green:
            assert observation['root'] == str(package) and observation['population'] == {'native': 229, 'runtime': 72}[surface]
            assert all(Path(path).resolve().is_relative_to(package/'src') for path in observation['included_source'])
        return {'command': status, 'observation': observation, 'assertion_red': not green}

    def green(name):
        return {surface: check(surface, name+'-'+surface) for surface in ['native', 'runtime']}

    results = []
    baseline = green('baseline')
    path = package/TYPE
    original = path.read_bytes()
    mode = stat.S_IMODE(path.stat().st_mode)
    for name, surface, before, after in faults():
        changed = apply(original, before, after)
        try:
            path.write_bytes(changed)
            assert path.read_bytes() == changed and stat.S_IMODE(path.stat().st_mode) == mode
            execute([php, '-l', str(path)], source, env, folder/(name+'-syntax.log'), checked_run)
            red = check(surface, name+'-red', False)
        finally:
            path.write_bytes(original)
            assert path.read_bytes() == original and stat.S_IMODE(path.stat().st_mode) == mode
        results.append({'fault': name, 'before_sha256': sha(original), 'applied_sha256': sha(changed),
                        'applied_readback': True, 'syntax_valid': True, 'red': red,
                        'restored_sha256': sha(path.read_bytes()), 'restored': green(name+'-restored')})
        (folder/'progress.json').write_text(json.dumps(results, indent=2)+'\n')
    for relative in files:
        assert (package/relative).read_bytes() == (source/relative).read_bytes()
    result = {'status': 'PASS', 'php': baseline['native']['observation']['php'], 'faults': results,
              'baseline': baseline, 'final': green('final'), 'exact_restore': True}
    (folder/'result.json').write_text(json.dumps(result, indent=2)+'\n')
    return {'status': 'PASS', 'php': result['php'], 'faults': len(results), 'native_population': 229, 'seed_population': 72,
            'native_checks': result['final']['native']['observation']['checks'],
            'runtime_checks': result['final']['runtime']['observation']['checks'], 'exact_restore': True}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', action='append', required=True)
    args = parser.parse_args()
    source, out = args.source.resolve(), args.out.resolve()
    sys.dont_write_bytecode = True
    sys.path.insert(0, str(source/'tests/Integration'))
    from verification_storage import Workspace, checked_run
    workspace = Workspace(source, out, max_output_bytes=1024*1024, max_work_bytes=256*1024*1024)
    try:
        included = set()
        for surface in ['native', 'runtime']:
            _, output = execute([args.php[0], str(source/OBSERVER), str(source), surface], source, workspace.env, out/('source-'+surface+'.log'), checked_run)
            included.update(json.loads(output)['included_source'])
        files = sorted([str(Path(path).relative_to(source)) for path in included]
                       + [OBSERVER, 'tests/DE/Wkn/native.generated.json', 'tests/DE/Wkn/faker.generated.json'])
        manifest = {relative: {'sha256': sha((source/relative).read_bytes()), 'mode': stat.S_IMODE((source/relative).stat().st_mode)} for relative in files}
        (out/'source-manifest.json').write_text(json.dumps(manifest, indent=2)+'\n')
        with concurrent.futures.ThreadPoolExecutor(max_workers=min(3, len(args.php))) as pool:
            results = list(pool.map(lambda php: qualify(php, source, out/Path(php).name, files, workspace.env, checked_run), args.php))
        for relative, row in manifest.items():
            assert sha((source/relative).read_bytes()) == row['sha256'] and stat.S_IMODE((source/relative).stat().st_mode) == row['mode']
        summary = {'status': 'PASS', 'runtimes': results, 'physical_assertion_reds': len(results)*len(faults()),
                   'worktree_untouched': True, 'source_identity_qualified': True, 'raw_ephemeral': True}
        workspace.complete_external(summary, source/'composer.lock')
        print(json.dumps(summary))
    finally:
        workspace.close()


if __name__ == '__main__':
    main()
