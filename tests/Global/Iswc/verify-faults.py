#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Read back meaningful ISWC faults in private source-only copies, then restore.

The two PHP gates replay frozen source vectors and full independent seed outputs.
Only their explicit behavioral assertion marker counts as RED: syntax, missing
class, bootstrap and unexpected exception failures are strictly rejected. Every
restoration runs both complete positive populations. No worktree is mutated.
"""
import argparse
import concurrent.futures
import hashlib
import json
import re
import shutil
import stat
import subprocess
from pathlib import Path

ISWC = 'src/Global/Iswc.php'
CHECK = 'src/Global/Internal/IswcChecksum.php'
STRUCT = 'src/Global/Internal/IswcStructure.php'
FAKER = 'src/Global/Internal/IswcFaker.php'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def replace(old, new):
    def change(data):
        assert data.count(old.encode()) == 1, ('Nonunique physical target', old)
        return data.replace(old.encode(), new.encode(), 1)
    return change


def control_grade(data):
    rows = json.loads(data)
    row = next(row for row in rows['rows'] if row['id'] == 'global.iswc')
    assert row['control_rules'][0]['evidence_grade'] == 'CORROBORATED'
    row['control_rules'][0]['evidence_grade'] = 'SOURCED'
    return (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()


def remove_registry_entry(data):
    lines = data.decode().splitlines(keepends=True)
    positions = [index for index, line in enumerate(lines) if "'id' => 'global.iswc'" in line]
    assert len(positions) == 1
    identity = positions[0]
    start = max(index for index in range(identity) if re.fullmatch(r'  [0-9]+ => \n', lines[index]))
    end = next(index for index in range(identity + 1, len(lines)) if lines[index] == '  ),\n') + 1
    assert "'class' => 'Stdnum\\\\Global\\\\Iswc'" in ''.join(lines[start:end])
    return ''.join(lines[:start] + lines[end:]).encode()


def faults():
    product = '$sum += (int) $body[$position] * ($position + 1);'
    return [
        ('wrong-work-width', 'native', [(STRUCT, replace('strlen($normalized) !== 11', 'strlen($normalized) !== 12'))]),
        ('zero-work-accepted', 'native', [(ISWC, replace(" || substr($normalized, 1, 9) === '000000000'", ''))]),
        ('leading-zero-refused', 'native', [(ISWC, replace("$normalized[0] !== 'T'", "$normalized[0] !== 'T' || $normalized[1] === '0'"))]),
        ('prefix-contribution-dropped', 'native', [(CHECK, replace('$sum = 1;', '$sum = 0;'))]),
        ('reversed-weights', 'native', [(CHECK, replace(product, '$sum += (int) $body[$position] * (9 - $position);'))]),
        ('gs1-alternating-weights', 'native', [(CHECK, replace(product, '$sum += (int) $body[$position] * ($position % 2 === 0 ? 3 : 1);'))]),
        ('luhn-double-add-double', 'native', [(CHECK, replace(product, '$digit = (int) $body[$position] * ($position % 2 === 0 ? 2 : 1); $sum += intdiv($digit, 10) + $digit % 10;'))]),
        ('zero-control-mishandled', 'native', [(CHECK, replace('(string) ((10 - $sum % 10) % 10)', '(string) (10 - $sum % 10)'))]),
        ('arbitrary-future-prefix', 'native', [
            (ISWC, replace("$normalized[0] !== 'T'", "! ctype_upper($normalized[0])")),
            (CHECK, replace("'/\\AT[0-9]{10}\\z/D'", "'/\\A[A-Z][0-9]{10}\\z/D'")),
        ]),
        ('wrong-canonical-value', 'native', [(ISWC, replace('public function compact(): string\n    {\n        return $this->value;', "public function compact(): string\n    {\n        return substr($this->value, 1);"))]),
        ('wrong-printed-grouping', 'native', [(ISWC, replace("IswcFormat::Printed => 'ISWC '", "IswcFormat::Printed => 'ISWC-'"))]),
        ('wrong-musical-work-kind', 'native', [('resources/registry/manifest.generated.php', replace("'kind' => 'musical_work'", "'kind' => 'product'"))]),
        ('missing-iswc-registry-entry', 'native', [('resources/registry/manifest.generated.php', remove_registry_entry)]),
        ('false-allocated-work-promise', 'native', [('src/Registry/FakerQualityGenerator.php', replace("'assignment' => ['issued' => false", "'assignment' => ['issued' => true"))]),
        ('wrong-control-evidence-grade', 'native', [('resources/registry/faker-quality.json', control_grade)]),
        ('http-canonical-default', 'native', [('src/Integration/IdentifierPresenter.php', replace("$entry = $this->entry($identifier);\n        if (! $identifier instanceof Validator", "$entry = $this->entry($identifier);\n        if ($entry['id'] === 'global.iswc' && $representation === 'masked') { return $identifier->compact(); }\n        if (! $identifier instanceof Validator"))]),
        ('wrong-positive-faker-domain', 'runtime', [(FAKER, replace('nextInt(1, 999999999)', 'nextInt(0, 999999999)'))]),
        ('extra-local-random-draw', 'runtime', [(FAKER, replace('$body = str_pad', '$random->nextInt(0, 9);\n        $body = str_pad'))]),
        ('extra-global-mt-draw', 'runtime', [(ISWC, replace('return new static(IswcFaker::build', 'mt_rand();\n        return new static(IswcFaker::build'))]),
        ('clock-dependent-faker', 'runtime', [(ISWC, replace('return new static(IswcFaker::build', '$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        return new static(IswcFaker::build'))]),
        ('unsafe-actual-typeerror', 'runtime', [(ISWC, replace('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'))]),
    ]


def runtime(php, source, files, out):
    label = Path(php).name
    folder = out / label
    folder.mkdir()
    package = folder / 'package'
    package.mkdir()
    for relative in files:
        target = package / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source / relative, target)
    assert not (package / '.git').exists() and not (package / 'vendor').exists()

    def run(gate, name):
        command = [php, str(package / ('tests/Global/Iswc/verify-' + gate + '.php')), str(package)]
        child = subprocess.run(command, capture_output=True, text=True, timeout=120)
        (folder / (name + '.log')).write_text(child.stdout + child.stderr)
        result = {'exit': child.returncode, 'command': command}
        if child.returncode == 0:
            record = json.loads(child.stdout)
            assert record['status'] == 'PASS' and record['checks'] > 0 and record['root'] == str(package)
            if gate == 'native':
                assert record['vectors'] == 246
            else:
                assert record['seeds'] == 2010 and record['required_seeds'] == 2000
                assert all(row['path'].startswith(str(package / 'src') + '/') for row in record['definitions'].values())
            result['observation'] = record
        else:
            assert ('ISWC ' + gate + ' assertion:') in child.stderr, ('Not behavioral RED', name, child.stderr)
            assert not any(text in child.stderr for text in ['Parse error', 'Uncaught TypeError', 'Class "', 'Failed opening required']), ('Invalid RED', name)
            result['behavioral_assertion'] = True
        return result

    def green(name):
        records = {gate: run(gate, name + '-' + gate) for gate in ['native', 'runtime']}
        assert all(row['exit'] == 0 for row in records.values()), records
        return records

    baseline = green('baseline')
    results = []
    for name, gate, mutations in faults():
        changed = []
        for relative, change in mutations:
            path = package / relative
            before = path.read_bytes()
            mode = stat.S_IMODE(path.stat().st_mode)
            after = change(before)
            assert before != after
            changed.append((path, relative, before, after, mode))
        try:
            for path, _, _, after, mode in changed:
                path.write_bytes(after)
                assert path.read_bytes() == after and stat.S_IMODE(path.stat().st_mode) == mode
            red = run(gate, name + '-red')
            assert red['exit'] != 0 and red['behavioral_assertion'], ('Fault survived', name)
        finally:
            for path, _, before, _, mode in changed:
                path.write_bytes(before)
                assert path.read_bytes() == before and stat.S_IMODE(path.stat().st_mode) == mode
        restored = green(name + '-restored')
        results.append({'fault': name, 'changes': [{'path': relative, 'before_sha256': sha(before), 'applied_sha256': sha(after), 'restored_sha256': sha(path.read_bytes()), 'mode': mode, 'applied_readback': True} for path, relative, before, after, mode in changed], 'red': red, 'restored_green': restored})
        (folder / 'progress.json').write_text(json.dumps(results, indent=2) + '\n')
    for relative in files:
        assert (package / relative).read_bytes() == (source / relative).read_bytes()
        assert stat.S_IMODE((package / relative).stat().st_mode) == stat.S_IMODE((source / relative).stat().st_mode)
    result = {'php': baseline['native']['observation']['php'], 'binary': php, 'baseline': baseline, 'faults': results, 'final': green('final'), 'source_exactly_restored': True}
    (folder / 'result.json').write_text(json.dumps(result, indent=2) + '\n')
    return {'php': result['php'], 'faults': len(results), 'behavioral_red': len(results), 'complete_restored_green': True}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', action='append', required=True)
    args = parser.parse_args()
    source = args.source.resolve()
    out = args.out.resolve()
    assert not out.is_relative_to(source), 'Evidence must be outside the worktree'
    out.mkdir(parents=True, exist_ok=False)
    names = subprocess.check_output(['git', 'ls-files', '--cached', '--others', '--exclude-standard', '-z'], cwd=source).decode().split('\0')
    files = sorted(set(name for name in names if name and (source / name).is_file()))
    assert len(files) >= 1796 and len(set(args.php)) == len(args.php)
    manifest = {relative: {'sha256': sha((source / relative).read_bytes()), 'mode': stat.S_IMODE((source / relative).stat().st_mode)} for relative in files}
    (out / 'source-manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
    with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
        pending = [pool.submit(runtime, php, source, files, out) for php in args.php]
        results = [future.result() for future in pending]
    for relative, row in manifest.items():
        assert sha((source / relative).read_bytes()) == row['sha256'] and stat.S_IMODE((source / relative).stat().st_mode) == row['mode']
    (out / 'result.json').write_text(json.dumps({'source_files': len(files), 'runtimes': results, 'worktree_untouched': True}, indent=2) + '\n')
    print(json.dumps(results))


if __name__ == '__main__':
    main()
