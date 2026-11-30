#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Focused CBU source-only fault controls, following the existing RF procedure.

No vendor trees, native mutation score or new comparison framework. Each applied
fault is read back, syntax checked, independently rejected, then exactly restored.
Both complete standalone populations must pass after each restoration.
"""
import argparse
import concurrent.futures
import hashlib
import json
import shutil
import stat
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
TYPE = 'src/AR/Cbu.php'
CHECK = 'src/AR/Internal/CbuChecksum.php'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def replacement(old, new):
    def apply(data):
        before, after = old.encode(), new.encode()
        assert data.count(before) == 1, ('Nonunique physical fault target', old, data.count(before))
        return data.replace(before, after)
    return apply


def faults():
    return [
        ('first-control-bypassed', 'native', TYPE, replacement('$firstControl !== (int) $value[7] || $secondControl !== (int) $value[21]', 'false || $secondControl !== (int) $value[21]')),
        ('second-control-bypassed', 'native', TYPE, replacement('$firstControl !== (int) $value[7] || $secondControl !== (int) $value[21]', '$firstControl !== (int) $value[7] || false')),
        ('virtual-marker-admitted', 'native', TYPE, replacement("if (str_starts_with($value, '000'))", 'if (false)')),
        ('first-block-orientation-corrupted', 'native', CHECK, replacement('[7, 1, 3, 9, 7, 1, 3]', '[3, 1, 7, 9, 7, 1, 3]')),
        ('second-block-orientation-corrupted', 'native', CHECK, replacement('[3, 9, 7, 1, 3, 9, 7, 1, 3, 9, 7, 1, 3]', '[9, 3, 7, 1, 3, 9, 7, 1, 3, 9, 7, 1, 3]')),
        ('mask-discloses-account', 'native', TYPE, replacement('CbuFormat::Masked => Mask::window($this->value)', 'CbuFormat::Masked => $this->value')),
        ('branch-field-shifted', 'native', TYPE, replacement('return substr($this->value, 3, 4);', 'return substr($this->value, 4, 4);')),
        ('account-field-shortened', 'native', TYPE, replacement('return substr($this->value, 8, 13);', 'return substr($this->value, 8, 12);')),
        ('faker-extra-local-draw', 'runtime', TYPE, replacement("        $digits = '';", "        $rng->nextFloat();\n        $digits = '';")),
        ('faker-extra-global-draw', 'runtime', TYPE, replacement('$rng = Fake::rng($seed);', 'mt_rand();\n        $rng = Fake::rng($seed);')),
        ('clock-changes-synthetic-CBU', 'runtime', TYPE, replacement('$rng = Fake::rng($seed);', '$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        $rng = Fake::rng($seed);')),
    ]


def run(command, source, env, log, checked_run, green=True):
    try:
        output = checked_run(command, source, env, log)
        code = 0
    except RuntimeError:
        report = json.loads(log.with_suffix(log.suffix+'.status.json').read_text())
        assert report['resource_failure'] is None and not report['truncated']
        code, output = report['exit'], log.read_text()
    report = json.loads(log.with_suffix(log.suffix+'.status.json').read_text())
    assert not report['truncated'] and report['resource_failure'] is None
    if green:
        assert code == 0, ('Expected GREEN', command, output[-1000:])
    else:
        assert code != 0 and 'CBU independent ' in output and ' check failed:' in output and 'check failed: unexpected' not in output
        assert not any(text in output for text in ['Parse error', 'Failed opening required', 'Uncaught TypeError', 'Class "'])
    return code, output, report


def qualify_runtime(php, source, folder, files, populations, env, checked_run):
    folder.mkdir()
    package = folder/'package'
    for relative in files:
        target = package/relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source/relative, target)
    assert not (package/'vendor').exists()
    checker = package/'tests/AR/Cbu/verify-standalone.php'

    def check(surface, label, green=True):
        code, output, status = run([php, str(checker), str(package), surface], source, env, folder/(label+'.log'), checked_run, green)
        observation = json.loads(output) if green else None
        if green:
            assert observation['status'] == 'PASS' and observation['root'] == str(package)
            assert observation['population'] == populations[surface]
            assert all(Path(path).resolve().is_relative_to(package/'src') for path in observation['included_source'])
        return {'exit': code, 'status': status, 'observation': observation, 'behavioral_assertion': not green}

    def green(label):
        return {surface: check(surface, label+'-'+surface) for surface in ['native', 'runtime']}

    baseline = green('baseline')
    results = []
    for name, surface, relative, apply in faults():
        path = package/relative
        before, mode = path.read_bytes(), stat.S_IMODE(path.stat().st_mode)
        changed = apply(before)
        assert changed != before
        try:
            path.write_bytes(changed)
            assert path.read_bytes() == changed and stat.S_IMODE(path.stat().st_mode) == mode
            run([php, '-l', str(path)], source, env, folder/(name+'-syntax.log'), checked_run)
            red = check(surface, name+'-red', False)
        finally:
            path.write_bytes(before)
            assert path.read_bytes() == before and stat.S_IMODE(path.stat().st_mode) == mode
        results.append({'fault': name, 'path': relative, 'applied_readback': True, 'syntax_valid': True,
                        'before_sha256': sha(before), 'applied_sha256': sha(changed),
                        'restored_sha256': sha(path.read_bytes()), 'mode': mode,
                        'red': red, 'restored': green(name+'-restored')})
        (folder/'progress.json').write_text(json.dumps(results, indent=2)+'\n')
    for relative in files:
        assert (package/relative).read_bytes() == (source/relative).read_bytes()
    result = {'status': 'PASS', 'php': baseline['native']['observation']['php'], 'baseline': baseline,
              'faults': results, 'final': green('final'), 'exact_restore': True}
    (folder/'result.json').write_text(json.dumps(result, indent=2)+'\n')
    return {'status': 'PASS', 'php': result['php'], 'faults': len(results),
            'native_population': populations['native'], 'seeds': populations['runtime'], 'exact_restore': True, 'copied_source_files': len(files)}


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
        native = json.loads((HERE/'native.generated.json').read_text())
        populations = {'native': len(native['official_examples']) + sum(len(native[key]) for key in ['controls', 'positions', 'edges', 'virtual_marker']),
                       'runtime': len(json.loads((HERE/'faker.generated.json').read_text())['rows'])}
        included = set()
        for surface in ['native', 'runtime']:
            _, output, _ = run([args.php[0], str(HERE/'verify-standalone.php'), str(source), surface], source, workspace.env, out/('source-'+surface+'.log'), checked_run)
            included.update(json.loads(output)['included_source'])
        files = sorted([str(Path(path).relative_to(source)) for path in included]
                       + ['tests/AR/Cbu/'+name for name in ['native.generated.json', 'faker.generated.json', 'verify-standalone.php']])
        manifest = {relative: {'sha256': sha((source/relative).read_bytes()), 'mode': stat.S_IMODE((source/relative).stat().st_mode)} for relative in files}
        (out/'source-manifest.json').write_text(json.dumps(manifest, indent=2)+'\n')
        assert len(set(args.php)) == len(args.php)
        with concurrent.futures.ThreadPoolExecutor(max_workers=min(3, len(args.php))) as pool:
            results = list(pool.map(lambda php: qualify_runtime(php, source, out/Path(php).name, files, populations, workspace.env, checked_run), args.php))
        for relative, row in manifest.items():
            assert sha((source/relative).read_bytes()) == row['sha256'] and stat.S_IMODE((source/relative).stat().st_mode) == row['mode']
        summary = {'status': 'PASS', 'runtimes': results, 'worktree_untouched': True,
                   'source_identity_qualified': True, 'raw_ephemeral': True}
        workspace.complete_external(summary, source/'composer.lock')
        print(json.dumps(summary))
    finally:
        workspace.close()


if __name__ == '__main__':
    main()
