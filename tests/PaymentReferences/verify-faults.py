#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Applied payment-reference faults in source-only copies; no vendor or repo edits.

Reuses the established RF physical-control procedure and managed storage. Each
fault has immutable byte/mode readback, valid syntax, behavioral RED and exact
restoration followed by independent full native/runtime GREEN populations.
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
BE = 'src/BE/OgmVcs.php'
CH = 'src/CH/QrReference.php'
BF = 'src/BE/Internal/OgmVcsFaker.php'
CF = 'src/CH/Internal/QrReferenceFaker.php'
BC = 'src/BE/Internal/OgmVcsCheck.php'
CC = 'src/CH/Internal/QrReferenceCheck.php'
RNG = 'src/Support/Random.php'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def replace(old, new):
    def apply(data):
        before, after = old.encode(), new.encode()
        assert data.count(before) == 1, ('Nonunique physical mutation target', old, data.count(before))
        return data.replace(before, after)
    return apply


def faults():
    result = [
        ('be-checksum-bypassed', 'native', BE, replace('if (OgmVcsCheck::digits(substr($normalized, 0, 10)) !== substr($normalized, 10))', 'if (false)')),
        ('be-remainder-zero-loses97', 'native', BC, replace('$remainder === 0 ? 97 : $remainder', '$remainder')),
        ('be-width-widened', 'native', BE, replace('strlen($normalized) !== 12', 'strlen($normalized) < 12')),
        ('be-leading-zeroes-lost', 'native', BE, replace('            if (strlen($normalized) !== 12)', "            $normalized = ltrim($normalized, '0');\n            if (strlen($normalized) !== 12)")),
        ('be-malformed-envelope-admitted', 'native', BE, replace(r'\A\+\+\+[0-9]{3}\/[0-9]{4}\/[0-9]{5}\+\+\+\z', r'\A\+\+[0-9]{3}\/[0-9]{4}\/[0-9]{5}\+\+\z')),
        ('ch-checksum-bypassed', 'native', CH, replace('if (QrReferenceCheck::digit(substr($normalized, 0, 26)) !== $normalized[26])', 'if (false)')),
        ('ch-allzero-admitted', 'native', CH, replace("if ($normalized === str_repeat('0', 27))", 'if (false)')),
        ('ch-width-widened', 'native', CH, replace('strlen($normalized) !== 27', 'strlen($normalized) < 27')),
        ('ch-leading-zeroes-lost', 'native', CH, replace('            if (strlen($normalized) !== 27)', "            $normalized = ltrim($normalized, '0');\n            if (strlen($normalized) !== 27)")),
        ('ch-arbitrary-space-groups-admitted', 'native', CH, replace(r'[0-9]{2}(?: [0-9]{5}){5}', r'[0-9]{2}(?: +[0-9]{5}){5}')),
        ('ch-matrix-cell-corrupted', 'native', CC, replace("'0946827135'", "'0946827136'")),
        ('ch-final-carry-is-not-control', 'native', CC, replace('((10 - $carry) % 10)', '$carry')),
    ]
    for label, path, faker, typename in [('be', BE, BF, 'OgmVcs'), ('ch', CH, CF, 'QrReference')]:
        result.extend([
            (label + '-mask-discloses-reference', 'native', path, replace(typename + 'Format::Masked => Mask::window($this->value)', typename + 'Format::Masked => $this->value')),
            (label + '-original-input-bound-bypassed', 'native', path, replace('if (InputBound::exceeds($value))', 'if (false)')),
            (label + '-faker-extra-local-draw', 'runtime', faker, replace("        $body = '';", "        $rng->nextFloat();\n        $body = '';")),
            (label + '-faker-extra-global-draw', 'runtime', path, replace('return new static(' + typename + 'Faker::build', 'mt_rand();\n        return new static(' + typename + 'Faker::build')),
            (label + '-clock-changes-reference', 'runtime', path, replace('return new static(' + typename + 'Faker::build', '$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        return new static(' + typename + 'Faker::build')),
        ])
    return result


def run(command, cwd, env, log, checked_run, green=True):
    try:
        output = checked_run(command, cwd, env, log)
        code = 0
    except RuntimeError:
        report = json.loads(log.with_suffix(log.suffix + '.status.json').read_text())
        assert report['resource_failure'] is None and not report['truncated']
        code, output = report['exit'], log.read_text()
    report = json.loads(log.with_suffix(log.suffix + '.status.json').read_text())
    assert not report['truncated'] and report['resource_failure'] is None
    if green:
        assert code == 0, ('Expected GREEN', command, output[-1000:])
    else:
        assert code != 0 and 'Payment independent ' in output and ' check failed:' in output, ('Not behavioral RED', command, output[-1000:])
        assert not any(text in output for text in ['Parse error', 'Failed opening required', 'Uncaught TypeError', 'Class "'])
    return {'exit': code, 'status': report, 'observation': json.loads(output) if green and output.lstrip().startswith('{') else None, 'behavioral_assertion': not green}


def qualify_runtime(php, source, folder, files, env, checked_run):
    folder.mkdir()
    package = folder / 'package'
    for relative in files:
        target = package / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source / relative, target)
    assert not (package / 'vendor').exists() and not (package / 'node_modules').exists()
    checker = package / 'tests/PaymentReferences/verify-standalone.php'

    def check(surface, label, green=True):
        result = run([php, str(checker), str(package), surface], source, env, folder / (label + '.log'), checked_run, green)
        if green:
            row = result['observation']
            assert row['status'] == 'PASS' and row['root'] == str(package)
            expected = {'native': {'BE/OgmVcs': 207, 'CH/QrReference': 348}, 'runtime': {'BE/OgmVcs': 208, 'CH/QrReference': 264}, 'zero-draws': {'forced_zero_bodies': 2}}
            assert row['population'] == expected[surface]
            assert all(Path(path).resolve().is_relative_to(package / 'src') for path in row['included_source'])
            assert all(Path(path).resolve().is_relative_to(package / 'src') for path in row['own_paths'].values())
        return result

    def green(label):
        return {surface: check(surface, label + '-' + surface) for surface in ['native', 'runtime']}

    baseline = green('baseline')
    results = []
    for name, surface, relative, apply in faults():
        path = package / relative
        before = path.read_bytes()
        mode = stat.S_IMODE(path.stat().st_mode)
        changed = apply(before)
        assert changed != before
        try:
            path.write_bytes(changed)
            assert path.read_bytes() == changed and stat.S_IMODE(path.stat().st_mode) == mode
            run([php, '-l', str(path)], source, env, folder / (name + '-syntax.log'), checked_run)
            red = check(surface, name + '-red', False)
        finally:
            path.write_bytes(before)
            assert path.read_bytes() == before and stat.S_IMODE(path.stat().st_mode) == mode
        restored = green(name + '-restored')
        results.append({'fault': name, 'path': relative, 'applied_readback': True, 'before_sha256': sha(before),
                        'applied_sha256': sha(changed), 'restored_sha256': sha(path.read_bytes()), 'mode': mode,
                        'syntax_valid': True, 'red': red, 'restored': restored})
        (folder / 'progress.json').write_text(json.dumps(results, indent=2) + '\n')

    # A real physical nextInt=0 setup makes the otherwise astronomically rare
    # fallback observable. Qualify setup GREEN, remove fallback, observe RED,
    # then restore both files byte-for-byte before the ordinary GREEN.
    setup = replace('public function nextInt(int $min, int $max): int\n    {', 'public function nextInt(int $min, int $max): int\n    {\n        return 0;')
    rng, faker = package / RNG, package / CF
    saved = {path: (path.read_bytes(), stat.S_IMODE(path.stat().st_mode)) for path in [rng, faker]}
    modified_rng = setup(saved[rng][0])
    modified_faker = replace("$body[25] = '1';", "$body[25] = '0';")(saved[faker][0])
    try:
        rng.write_bytes(modified_rng)
        assert rng.read_bytes() == modified_rng != saved[rng][0]
        run([php, '-l', str(rng)], source, env, folder / 'zero-setup-syntax.log', checked_run)
        setup_green = check('zero-draws', 'zero-setup-green')
        faker.write_bytes(modified_faker)
        assert faker.read_bytes() == modified_faker != saved[faker][0]
        run([php, '-l', str(faker)], source, env, folder / 'zero-fallback-syntax.log', checked_run)
        red = check('zero-draws', 'zero-fallback-red', False)
    finally:
        for path, (data, mode) in saved.items():
            path.write_bytes(data)
            assert path.read_bytes() == data and stat.S_IMODE(path.stat().st_mode) == mode
    restored = green('zero-fallback-restored')
    results.append({'fault': 'ch-zero-body-fallback-removed', 'setup_green': setup_green, 'red': red, 'restored': restored,
                    'applied_readback': True, 'setup_path': RNG, 'setup_sha256': sha(modified_rng), 'path': CF,
                    'original_sha256': sha(saved[faker][0]), 'applied_sha256': sha(modified_faker),
                    'restored_sha256': sha(faker.read_bytes()), 'exact_setup_restore': True})
    for relative in files:
        assert (package / relative).read_bytes() == (source / relative).read_bytes()
        assert stat.S_IMODE((package / relative).stat().st_mode) == stat.S_IMODE((source / relative).stat().st_mode)
    result = {'status': 'PASS', 'php': baseline['native']['observation']['php'], 'baseline': baseline, 'faults': results, 'exact_restore': True}
    (folder / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    return {'status': 'PASS', 'php': result['php'], 'faults': len(results), 'native_population': {'BE/OgmVcs': 207, 'CH/QrReference': 348}, 'seeds': {'BE/OgmVcs': 208, 'CH/QrReference': 264}, 'exact_restore': True, 'copied_source_files': len(files)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', action='append', required=True)
    args = parser.parse_args()
    source, out = args.source.resolve(), args.out.resolve()
    sys.dont_write_bytecode = True
    sys.path.insert(0, str(source / 'tests/Integration'))
    from verification_storage import Workspace, checked_run
    workspace = Workspace(source, out, max_output_bytes=1024 * 1024, max_work_bytes=256 * 1024 * 1024)
    try:
        included = set()
        for surface in ['native', 'runtime']:
            result = run([args.php[0], str(HERE / 'verify-standalone.php'), str(source), surface], source, workspace.env, out / ('source-' + surface + '.log'), checked_run)
            included.update(result['observation']['included_source'])
        files = sorted([str(Path(path).relative_to(source)) for path in included] + ['tests/PaymentReferences/verify-standalone.php'] +
                       ['tests/' + directory + '/' + name for directory in ['BE/OgmVcs', 'CH/QrReference'] for name in ['native.generated.json', 'faker.generated.json']])
        manifest = {relative: {'sha256': sha((source / relative).read_bytes()), 'mode': stat.S_IMODE((source / relative).stat().st_mode)} for relative in files}
        (out / 'source-manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
        assert len(set(args.php)) == len(args.php)
        with concurrent.futures.ThreadPoolExecutor(max_workers=min(3, len(args.php))) as pool:
            results = list(pool.map(lambda php: qualify_runtime(php, source, out / Path(php).name, files, workspace.env, checked_run), args.php))
        for relative, row in manifest.items():
            assert sha((source / relative).read_bytes()) == row['sha256'] and stat.S_IMODE((source / relative).stat().st_mode) == row['mode']
        summary = {'status': 'PASS', 'runtimes': results, 'worktree_untouched': True, 'source_identity_qualified': True, 'raw_ephemeral': True}
        workspace.complete_external(summary, source / 'composer.lock')
        print(json.dumps(summary))
    finally:
        if workspace.fd:
            workspace.fd.close()


if __name__ == '__main__':
    main()
