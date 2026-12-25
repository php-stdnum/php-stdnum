#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Apply, read back and exactly restore bounded French evidence faults in a copy.

Behavioral RED requires positive assertion failures with no errors or skips.
Builder RED requires an explicit strict data diagnostic, never bootstrap failure.
No network request or production worktree modification is permitted.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import xml.etree.ElementTree as ET

CAPTURE = 'tests/Reality/builders/captures/fr-sirene-organisations.json'
CORPUS = 'tests/Reality/corpora/fr-siret-issued.json'
LOADER = 'tests/Reality/RealityCorpus.php'
BUILDER = 'tests/Reality/builders/fr_sirene.py'


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def replace(before, after):
    def apply(raw):
        assert raw.count(before.encode()) == 1, ('Nonunique physical fault', before)
        return raw.replace(before.encode(), after.encode(), 1)
    return apply


def capture_change(path, value):
    def apply(raw):
        data = json.loads(raw)
        cursor = data
        for part in path[:-1]:
            cursor = cursor[part]
        cursor[path[-1]] = value
        return (json.dumps(data, ensure_ascii=False, indent=2) + '\n').encode()
    return apply


def faults():
    return [
        ('wrong-public-SIRET', CAPTURE, capture_change(['observations', 3, 'insee', 'siret'], '35600000000052'), 'schema'),
        ('wrong-public-name', CAPTURE, capture_change(['observations', 0, 'insee', 'name'], 'Unqualified organisation'), 'schema'),
        ('personal-legal-category', CAPTURE, capture_change(['observations', 0, 'insee', 'legal_form_code'], '1000'), 'schema'),
        ('foreign-public-source-URL', CAPTURE, capture_change(['observations', 0, 'source_url'], 'https://example.invalid/'), 'schema'),
        ('unwanted-personal-field', CAPTURE, capture_change(['observations', 0, 'insee', 'officer'], 'Unwanted field'), 'schema'),
        ('missing-public-observations', CAPTURE, capture_change(['observations'], []), 'builder'),
        ('malformed-issuer-corpus', CORPUS, lambda raw: b'{\n', 'builder'),
        ('missing-issuer-corpus', CORPUS, None, 'builder'),
        ('disabled-issuer-schema', LOADER, replace('InseeEvidence::assertCorpus($this);', '// Physical fault: French evidence schema omitted.'), 'schema'),
        ('weakened-builder-identity-check', BUILDER, replace("if facts != expected or row['authority'] != 'insee-sirene-public':", "if row['authority'] != 'insee-sirene-public':"), 'unit'),
        ('weakened-builder-field-type-check', BUILDER, replace('not isinstance(value, str) or not value for value in record.values()', 'not value for value in record.values()'), 'unit'),
        ('weakened-builder-top-level-check', BUILDER, replace("if not isinstance(capture, dict) or set(capture) != {'schema_version', 'source', 'observations'}:", 'if not isinstance(capture, dict):'), 'unit'),
    ]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--package', required=True, type=Path)
    parser.add_argument('--php', required=True)
    parser.add_argument('--output', required=True, type=Path)
    args = parser.parse_args()
    package, output = args.package.resolve(), args.output.resolve()
    assert not (package / '.git').exists(), 'Only disposable package copies may be mutated'
    output.mkdir(parents=True, exist_ok=True)
    definitions = ['src/FR/Siren.php', 'src/FR/Siret.php', 'tests/Reality/InseeEvidence.php', LOADER]
    code = 'require "vendor/autoload.php"; echo json_encode([PHP_VERSION,' + ','.join('realpath((new ReflectionClass(' + name + '::class))->getFileName())' for name in ['Stdnum\\FR\\Siren', 'Stdnum\\FR\\Siret', 'Stdnum\\Tests\\Reality\\InseeEvidence', 'Stdnum\\Tests\\Reality\\RealityCorpus']) + ']);'
    proof = subprocess.run([args.php, '-r', code], cwd=package, text=True, capture_output=True, check=True)
    version, *sources = json.loads(proof.stdout)
    assert sources == [str(package / p) for p in definitions], sources
    (output / 'own-sources.json').write_text(json.dumps({'php': version, 'sources': sources}, indent=2) + '\n')

    totals = {}     # The first, untouched run of each kind sets the number of tests for the later ones.

    def run(kind, label):
        log, xml = output / (label + '.log'), output / (label + '.xml')
        if kind == 'schema':
            command = [args.php, 'vendor/bin/pest', 'tests/Reality/InseeEvidenceTest.php', '--parallel', '--processes=28', '--log-junit=' + str(xml), '--compact']
        elif kind == 'replay':
            command = [args.php, 'vendor/bin/pest', 'tests/Reality/CorpusReplayTest.php', '--parallel', '--processes=28', '--log-junit=' + str(xml), '--compact']
        elif kind == 'unit':
            command = ['python3', '-m', 'unittest', 'discover', '-s', 'tests/Reality/builders', '-p', 'test_fr_sirene.py', '-v']
        else:
            command = ['python3', BUILDER, '--check']
        with log.open('wb') as stream:
            child = subprocess.run(command, cwd=package, stdout=stream, stderr=subprocess.STDOUT, timeout=120)
        text = log.read_text()
        if kind in ('schema', 'replay'):
            assert xml.is_file(), (label, 'Missing execution record')
            root = ET.parse(xml).getroot()
            cases = list(root.iter('testcase'))
            result = {'exit': child.returncode, 'tests': len(cases), 'assertions': sum(int(c.get('assertions', 0)) for c in cases),
                      'failures': len(root.findall('.//failure')), 'errors': len(root.findall('.//error')), 'skips': len(root.findall('.//skipped'))}
            assert result['tests'] == totals.setdefault(kind, result['tests']) > 0, (label, result)
            assert result['assertions'] > 0 and result['errors'] == result['skips'] == 0, (label, result)
            return result
        if kind == 'unit':
            ran = re.search(r'Ran ([0-9]+) tests? in ', text)
            assert ran and int(ran.group(1)) == totals.setdefault(kind, int(ran.group(1))) > 0, (label, text)
            assert '\nERROR:' not in text and 'FAILED (errors=' not in text, (label, 'Errors cannot qualify')
            count = re.search(r'FAILED \(failures=([0-9]+)\)', text)
            return {'exit': child.returncode, 'tests': totals[kind], 'failures': int(count.group(1)) if count else 0}
        diagnostics = ['French organisation corpus is missing or stale', 'Four bounded French organisation observations are required']
        assert not any(token in text for token in ['SyntaxError:', 'ImportError:', 'ModuleNotFoundError:']), (label, 'Bootstrap cannot qualify')
        return {'exit': child.returncode, 'strict_data_rejection': child.returncode != 0 and any(message in text for message in diagnostics)}

    kinds = ['schema', 'replay', 'unit', 'builder']
    for kind in kinds:
        result = run(kind, 'baseline-' + kind)
        assert result['exit'] == result.get('failures', 0) == 0, (kind, result)
    results = []
    for name, path, change, kind in faults():
        target = package / path
        original = target.read_bytes()
        before_file = output / 'before' / path
        before_file.parent.mkdir(parents=True, exist_ok=True)
        if not before_file.exists():
            before_file.write_bytes(original)
        record = {'name': name, 'path': path, 'before_sha256': digest(original)}
        try:
            if change is None:
                retained = output / (name + '.removed-by-fault')
                target.rename(retained)
                assert not target.exists() and retained.read_bytes() == original
                record['applied_missing'] = True
            else:
                modified = change(original)
                assert modified != original
                target.write_bytes(modified)
                assert target.read_bytes() == modified
                record['applied_sha256'] = digest(modified)
            red = run(kind, name + '-red')
            assert red['exit'] != 0 and (red.get('failures', 0) > 0 or red.get('strict_data_rejection')), (name, 'Survived', red)
            record['red'] = red
        finally:
            if change is None:
                retained.rename(target)
            else:
                target.write_bytes(original)
            assert target.read_bytes() == original
        green = run(kind, name + '-restored')
        assert green['exit'] == green.get('failures', 0) == 0, (name, green)
        record['restored_sha256'] = digest(target.read_bytes())
        record['green'] = green
        results.append(record)
        (output / 'results.partial.json').write_text(json.dumps(results, indent=2) + '\n')
    for kind in kinds:
        result = run(kind, 'final-' + kind)
        assert result['exit'] == result.get('failures', 0) == 0, (kind, result)
    report = {'php': version, 'faults': results, 'own_sources': sources}
    (output / 'results.json').write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps({'php': version, 'faults': len(results), 'assertion_failures': sum(r['red'].get('failures', 0) for r in results),
                      'strict_data_rejections': sum(bool(r['red'].get('strict_data_rejection')) for r in results), 'exact_restored': True}))


if __name__ == '__main__':
    main()
