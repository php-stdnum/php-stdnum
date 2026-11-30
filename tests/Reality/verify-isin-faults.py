#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physical bounded ISIN evidence and fixture controls in a disposable package.

Every changed byte is read back and exactly restored. Pest assertion failures
must execute positive populations with no errors/skips; artifact refusals must
name the expected strict missing/stale-data diagnostic. No authority is queried.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import xml.etree.ElementTree as ET

CAPTURE = 'tests/Reality/builders/captures/global-isin-instruments.json'
CORPUS = 'tests/Reality/corpora/global-isin-issued.json'
EVIDENCE = 'tests/Reality/IsinEvidence.php'
LOADER = 'tests/Reality/RealityCorpus.php'
BUILDER = 'tests/Reality/builders/global_isin.py'
FIXTURE = 'tests/Oracle/fixtures/global-isin.json'


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def replace(before, after):
    def apply(raw):
        assert raw.count(before.encode()) == 1, ('Nonunique fault', before)
        return raw.replace(before.encode(), after.encode(), 1)
    return apply


def capture_change(path, value):
    def apply(raw):
        data = json.loads(raw)
        cursor = data
        for part in path[:-1]:
            cursor = cursor[part]
        cursor[path[-1]] = value
        return (json.dumps(data, indent=2) + '\n').encode()
    return apply


def fixture_change(raw):
    data = json.loads(raw)
    assert len(data) == 730 and data[0]['valid'] is True
    data[0]['valid'] = False
    return (json.dumps(data, indent=4) + '\n').encode()


def faults():
    return [
        ('wrong-public-instrument-ISIN', CAPTURE, capture_change(['observations', 0, 'instrument', 'isin'], 'DE0001234565'), 'schema'),
        ('wrong-public-instrument-name', CAPTURE, capture_change(['observations', 0, 'instrument', 'name'], 'Unqualified instrument'), 'schema'),
        ('wrong-public-source-URL', CAPTURE, capture_change(['observations', 0, 'source_url'], 'https://example.invalid/'), 'schema'),
        ('missing-public-record', CAPTURE, capture_change(['observations'], []), 'builder'),
        ('malformed-public-corpus', CORPUS, lambda raw: b'{\n', 'builder'),
        ('missing-public-corpus', CORPUS, None, 'builder'),
        ('disabled-public-evidence-schema', LOADER, replace('IsinEvidence::assertCorpus($this);', '// Fault control: public ISIN schema omitted.'), 'schema'),
        ('weakened-builder-identity-check', BUILDER, replace('if facts != expected or', 'if False or'), 'unit'),
        ('weakened-builder-field-type-check', BUILDER, replace('not isinstance(value, str) or not value for value in record.values()', 'not value for value in record.values()'), 'unit'),
        ('weakened-builder-top-level-keys', BUILDER, replace("if not isinstance(capture, dict) or set(capture) != {'schema_version', 'source', 'observations'}:", 'if not isinstance(capture, dict):'), 'unit'),
        ('wrong-Oracle-fixture-verdict', FIXTURE, fixture_change, 'oracle'),
        ('malformed-Oracle-fixture', FIXTURE, lambda raw: b'{\n', 'oracle_builder'),
        ('missing-Oracle-fixture', FIXTURE, None, 'oracle_builder'),
    ]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--package', required=True, type=Path)
    parser.add_argument('--php', required=True)
    parser.add_argument('--output', required=True, type=Path)
    args = parser.parse_args()
    package, output = args.package.resolve(), args.output.resolve()
    assert not (package / '.git').exists()
    output.mkdir(parents=True, exist_ok=True)
    proof = subprocess.run([args.php, '-r', 'require "vendor/autoload.php"; echo json_encode([PHP_VERSION,realpath((new ReflectionClass(Stdnum\\Global\\Isin::class))->getFileName()),realpath((new ReflectionClass(Stdnum\\Tests\\Reality\\IsinEvidence::class))->getFileName()),realpath((new ReflectionClass(Stdnum\\Tests\\Reality\\RealityCorpus::class))->getFileName())]);'], cwd=package, text=True, capture_output=True)
    assert proof.returncode == 0, proof.stderr
    version, *sources = json.loads(proof.stdout)
    assert sources == [str(package / p) for p in ['src/Global/Isin.php', EVIDENCE, LOADER]], sources
    (output / 'own-sources.json').write_text(json.dumps({'php': version, 'sources': sources}, indent=2) + '\n')

    def run(kind, label):
        log, xml = output / (label + '.log'), output / (label + '.xml')
        if kind in ('schema', 'oracle', 'replay'):
            test = {'schema': 'tests/Reality/IsinEvidenceTest.php', 'oracle': 'tests/Oracle/GlobalIsinCorpusTest.php', 'replay': 'tests/Reality/CorpusReplayTest.php'}[kind]
            command = [args.php, 'vendor/bin/pest', test, '--parallel', '--processes=28', '--log-junit=' + str(xml), '--compact']
        elif kind == 'unit':
            command = ['python3', '-m', 'unittest', 'discover', '-s', 'tests/Reality/builders', '-p', 'test_global_isin.py', '-v']
        else:
            script = 'tests/Reality/builders/global_isin.py' if kind == 'builder' else 'tests/Oracle/build-global-isin.py'
            command = ['python3', script, '--check']
        with log.open('wb') as stream:
            child = subprocess.run(command, cwd=package, stdout=stream, stderr=subprocess.STDOUT, timeout=120)
        text = log.read_text()
        if kind in ('schema', 'oracle', 'replay'):
            assert xml.exists(), (label, 'Missing JUnit')
            root = ET.parse(xml).getroot()
            cases = list(root.iter('testcase'))
            result = {'exit': child.returncode, 'tests': len(cases), 'assertions': sum(int(c.get('assertions', 0)) for c in cases),
                      'failures': len(root.findall('.//failure')), 'errors': len(root.findall('.//error')), 'skips': len(root.findall('.//skipped'))}
            assert result['tests'] > 0 and result['assertions'] > 0 and result['errors'] == result['skips'] == 0, (label, result)
            return result
        if kind == 'unit':
            assert re.search(r'Ran 3 tests? in ', text), (label, text)
            assert '\nERROR:' not in text and 'FAILED (errors=' not in text, (label, 'Errors cannot qualify')
            count = re.search(r'FAILED \(failures=([0-9]+)\)', text)
            return {'exit': child.returncode, 'tests': 3, 'failures': int(count.group(1)) if count else 0}
        diagnostics = ['ISIN instrument corpus is missing or stale', 'Four bounded instrument observations are required', 'ISIN source-adjudicated fixture is missing or stale']
        assert not any(token in text for token in ['SyntaxError:', 'ImportError:', 'ModuleNotFoundError:']), (label, 'Bootstrap cannot qualify')
        return {'exit': child.returncode, 'strict_data_rejection': child.returncode != 0 and any(message in text for message in diagnostics)}

    kinds = ['schema', 'oracle', 'replay', 'unit', 'builder', 'oracle_builder']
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
