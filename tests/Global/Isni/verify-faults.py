#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Read back meaningful ISNI faults in private source-only copies, then restore.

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

ISNI = 'src/Global/Isni.php'
CHECK = 'src/Global/Internal/IsniChecksum.php'
STRUCT = 'src/Global/Internal/IsniStructure.php'
FAKER = 'src/Global/Internal/IsniFaker.php'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def replace(old, new):
    def change(data):
        assert data.count(old.encode()) == 1, ('Nonunique physical target', old)
        return data.replace(old.encode(), new.encode(), 1)
    return change


def control_grade(data):
    rows = json.loads(data)
    row = next(row for row in rows['rows'] if row['id'] == 'global.isni')
    assert row['control_rules'][0]['evidence_grade'] == 'SOURCED'
    row['control_rules'][0]['evidence_grade'] = 'CORROBORATED'
    return (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()


def remove_registry_entry(data):
    lines = data.decode().splitlines(keepends=True)
    positions = [index for index, line in enumerate(lines) if "'id' => 'global.isni'" in line]
    assert len(positions) == 1
    identity = positions[0]
    start = max(index for index in range(identity) if re.fullmatch(r'  [0-9]+ => \n', lines[index]))
    end = next(index for index in range(identity + 1, len(lines)) if lines[index] == '  ),\n') + 1
    assert "'class' => 'Stdnum\\\\Global\\\\Isni'" in ''.join(lines[start:end])
    return ''.join(lines[:start] + lines[end:]).encode()


def false_quality(data):
    rows = json.loads(data)
    row = next(row for row in rows['rows'] if row['id'] == 'global.isni')
    assert row['formation_rules'] == []
    row['formation_rules'] = [{'rule': 'Invented allocation component', 'evidence_grade': 'SOURCED', 'source': 'Fault injection', 'scope': 'Fault only'}]
    return (json.dumps(rows, ensure_ascii=False, indent=4) + '\n').encode()


def faults():
    return [
        ('wrong-fifteen-digit-body-width', 'native', [(STRUCT, replace('strlen($normalized) !== 16', 'strlen($normalized) !== 15'))]),
        ('final-X-mapped-to-zero', 'native', [(CHECK, replace("$control === 10 ? 'X'", "$control === 10 ? '0'"))]),
        ('final-zero-mapped-to-X', 'native', [(CHECK, replace("$control === 10 ? 'X'", "$control === 0 ? 'X'"))]),
        ('interior-X-normalized-as-zero', 'native', [(STRUCT, replace("        if (str_starts_with($normalized, 'ISNI ')) {", "        if (strlen($normalized) === 16 && str_contains(substr($normalized, 0, 15), 'X')) { $normalized = substr_replace($normalized, '0', strpos($normalized, 'X'), 1); }\n        if (str_starts_with($normalized, 'ISNI ')) {"))]),
        ('wrong-MOD11-2-doubling-factor', 'native', [(CHECK, replace(']) * 2) % 11', ']) * 3) % 11'))]),
        ('reversed-weight-orientation', 'native', [(CHECK, replace('        $remainder = 0;', '        $body = strrev($body);\n        $remainder = 0;'))]),
        ('wrong-zero-remainder-target', 'native', [(CHECK, replace('(12 - $remainder) % 11', '(11 - $remainder) % 11'))]),
        ('significant-leading-zero-truncated', 'native', [(STRUCT, replace("return strtr($normalized, ['x' => 'X']);", "return ltrim(strtr($normalized, ['x' => 'X']), '0');"))]),
        ('invented-body-prefix-restriction', 'native', [(ISNI, replace('if (! IsniChecksum::isValid($normalized))', "if (substr($normalized, 0, 4) !== '0000' || ! IsniChecksum::isValid($normalized))"))]),
        ('invented-all-zero-body-ban', 'native', [(ISNI, replace('if (! IsniChecksum::isValid($normalized))', "if (substr($normalized, 0, 15) === '000000000000000' || ! IsniChecksum::isValid($normalized))"))]),
        ('unsupported-ORCID-hyphen-equivalence', 'native', [(STRUCT, replace("        if (str_starts_with($normalized, 'ISNI ')) {", "        $normalized = str_replace('-', '', $normalized);\n        if (str_starts_with($normalized, 'ISNI ')) {"))]),
        ('wrong-printed-block-delimiters', 'native', [(ISNI, replace("IsniFormat::Printed => 'ISNI '", "IsniFormat::Printed => 'ISNI-'"))]),
        ('wrong-public-identity-kind', 'native', [('resources/registry/manifest.generated.php', replace("'kind' => 'public_identity',\n    'name' => 'International Standard Name Identifier'", "'kind' => 'person',\n    'name' => 'International Standard Name Identifier'"))]),
        ('person-inference-from-digits', 'native', [(ISNI, replace('    public function value(): string', "    public function isPerson(): bool { return $this->value[0] === '0'; }\n\n    public function value(): string"))]),
        ('missing-ISNI-registry-entry', 'native', [('resources/registry/manifest.generated.php', remove_registry_entry)]),
        ('false-allocation-promise', 'native', [('src/Registry/FakerQualityGenerator.php', replace("'assignment' => ['issued' => false", "'assignment' => ['issued' => true"))]),
        ('wrong-control-source-grade', 'native', [('resources/registry/faker-quality.json', control_grade)]),
        ('false-source-constrained-quality', 'native', [('resources/registry/faker-quality.json', false_quality)]),
        ('leaked-original-native-message', 'native', [('src/Global/InvalidIsniException.php', replace("'ISNI has an invalid ISO MOD 11-2 check character.'", "'ISNI invalid control: '.$value"))]),
        ('http-canonical-default', 'native', [('src/Integration/IdentifierPresenter.php', replace("$entry = $this->entry($identifier);\n        if (! $identifier instanceof Validator", "$entry = $this->entry($identifier);\n        if ($entry['id'] === 'global.isni' && $representation === 'masked') { return $identifier->compact(); }\n        if (! $identifier instanceof Validator"))]),
        ('wrong-Faker-digit-domain', 'runtime', [(FAKER, replace('nextInt(0, 9)', 'nextInt(0, 8)'))]),
        ('wrong-Faker-body-width', 'runtime', [(FAKER, replace('$position < 15', '$position < 14'))]),
        ('extra-local-random-draw', 'runtime', [(FAKER, replace("        $body = '';", "        $random->nextInt(0, 9);\n        $body = '';"))]),
        ('extra-global-MT-draw', 'runtime', [(ISNI, replace('return new static(IsniFaker::build', 'mt_rand();\n        return new static(IsniFaker::build'))]),
        ('clock-dependent-Faker', 'runtime', [(ISNI, replace('return new static(IsniFaker::build', '$seed = ($seed ?? 0) + ($now?->getTimestamp() ?? 0);\n        return new static(IsniFaker::build'))]),
        ('unsafe-actual-TypeError', 'runtime', [(ISNI, replace('public static function parse(#[\\SensitiveParameter] string $value)', 'public static function parse(string $value)'))]),
        ('unsafe-helper-TypeError', 'runtime', [(CHECK, replace('public static function checkDigit(#[\\SensitiveParameter] string $body)', 'public static function checkDigit(string $body)'))]),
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
        command = [php, str(package / ('tests/Global/Isni/verify-' + gate + '.php')), str(package)]
        child = subprocess.run(command, capture_output=True, text=True, timeout=120)
        (folder / (name + '.log')).write_text(child.stdout + child.stderr)
        result = {'exit': child.returncode, 'command': command}
        if child.returncode == 0:
            record = json.loads(child.stdout)
            assert record['status'] == 'PASS' and record['checks'] > 0 and record['root'] == str(package)
            if gate == 'native':
                assert record['vectors'] == 360
            else:
                assert record['seeds'] == 2008 and record['required_seeds'] == 2000
                assert all(row['path'].startswith(str(package / 'src') + '/') for row in record['definitions'].values())
            result['observation'] = record
        else:
            assert ('ISNI ' + gate + ' assertion:') in child.stderr, ('Not behavioral RED', name, child.stderr)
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
    files = sorted(set(str(path.relative_to(source))
                       for directory in ['src', 'resources', 'tests/Global/Isni']
                       for path in (source / directory).rglob('*')
                       if path.is_file() and '__pycache__' not in path.parts))
    files += ['tests/Oracle/fixtures/global-isni.json']
    assert len(files) > 620 and len(set(args.php)) == len(args.php)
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
