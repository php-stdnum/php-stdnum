#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Physical assertion controls for GB evidence qualification and VAT routing.

Every editable PHP source/test/corpus has copied bytes in an external tree.
Dependencies are read-only hardlinks; reflection proves own-source loading.
No authority/network request runs in these controls.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('output', type=Path)
parser.add_argument('--php', default=shutil.which('php8.4') or 'php')
args = parser.parse_args()
repo = Path(__file__).resolve().parents[2]
out = args.output.resolve()
if out == repo or repo in out.parents:
    raise RuntimeError('Use an external disposable output directory')
out.mkdir(parents=True, exist_ok=False)
tree = out / 'physical'
shutil.copytree(repo, tree, ignore=shutil.ignore_patterns('.git', 'vendor', 'build', 'var', '.pest', '.phpunit.cache', '__pycache__'))
shutil.copytree(repo / 'vendor', tree / 'vendor', symlinks=False, copy_function=os.link)
for cls, relative in [('Stdnum\\Tests\\Reality\\RealityCorpus', 'tests/Reality/RealityCorpus.php'),
                      ('Stdnum\\Tests\\Reality\\VatRealityRouting', 'tests/Reality/VatRealityRouting.php')]:
    own = subprocess.check_output([args.php, '-r', 'require "vendor/autoload.php"; echo (new ReflectionClass("' + cls.replace('\\', '\\\\') + '"))->getFileName();'], cwd=tree, text=True).strip()
    assert Path(own).resolve() == tree / relative


def run(label, test, selection, expected, red):
    junit = out / (label + '.xml')
    command = [args.php, 'vendor/bin/pest', test, '--parallel', '--processes=28', '--log-junit=' + str(junit)]
    if selection:
        command.append('--filter=' + selection)
    with (out / (label + '.log')).open('wb') as log:
        child = subprocess.run(command, cwd=tree, stdout=log, stderr=subprocess.STDOUT)
    suites = ET.parse(junit).getroot().findall('testsuite')
    counts = {key: sum(int(s.get(key, '0')) for s in suites)
              for key in ['tests', 'assertions', 'failures', 'errors', 'skipped']}
    assert counts['tests'] == expected and counts['assertions'] > 0, (label, counts)
    assert counts['errors'] == counts['skipped'] == 0, (label, counts)
    assert (child.returncode != 0 and counts['failures'] > 0) if red else (child.returncode == 0 and counts['failures'] == 0), (label, counts)
    return dict(exit=child.returncode, **counts)


schema = 'tests/Reality/RealityCorpus.php'
routing = 'tests/Reality/VatRealityRouting.php'
parser_test = ('tests/Reality/GbVatEvidenceTest.php', 'public HMRC corporate', 49)
routing_test = ('tests/Reality/VatRealityRoutingTest.php', '', 5)
faults = [
    ('GB-unqualified-corpus', schema,
     b'    private function assertHmrcVatCorpus(string $where): void\n    {',
     b'    private function assertHmrcVatCorpus(string $where): void\n    {\n        return; // deliberate qualification bypass', *parser_test),
    ('GB-status-not-strict', schema,
     b"|| ($record['valid'] ?? null) !== true", b'|| false', *parser_test),
    ('GB-number-correspondence', schema,
     b"|| $value !== 'GB'.$record['vat_number']", b'|| false', *parser_test),
    ('GB-mixed-authority-evidence', schema,
     b"|| array_diff(array_keys($row), ['authority', 'source_url', 'retrieved', 'hmrc']) !== []", b'|| false', *parser_test),
    ('GB-nonofficial-result', schema,
     b"|| ($row['source_url'] ?? null) !== 'https://www.tax.service.gov.uk/check-vat-number/known'", b'|| false', *parser_test),
    ('GB-unrelated-company-record', schema,
     b"|| ($record['company_url'] ?? null) !== 'https://find-and-update.company-information.service.gov.uk/company/'.$record['company_number']", b'|| false', *parser_test),
    ('GB-restricted-API-source', schema,
     b"|| ($this->source['endpoint'] ?? null) !== 'https://www.tax.service.gov.uk/check-vat-number/enter-vat-details'", b'|| false', *parser_test),
    ('GB-unparseable-displayed-search', schema,
     b'    private static function hmrcSearchTime(mixed $value, string $file): \\DateTimeImmutable\n    {',
     b"    private static function hmrcSearchTime(mixed $value, string $file): \\DateTimeImmutable\n    {\n        return new \\DateTimeImmutable('2026-11-08T00:00:00Z'); // deliberate display validation bypass", *parser_test),
    ('GB-future-search-or-company-observation', schema,
     b"        if ($searched > $retrieved || $searched->format('Y-m-d') !== $retrieved->format('Y-m-d')\n            || new \\DateTimeImmutable(self::asString($record['company_retrieved'], 'Company retrieval timestamp', $file)) > $retrieved) {",
     b'        if (false) { // deliberate period validation bypass', *parser_test),
    ('GB-incomplete-source-observation', schema,
     b"        if ($latest === null || new \\DateTimeImmutable(self::asString($this->source['retrieved'], 'HMRC source timestamp', $where)) != $latest) {",
     b'        if (false) { // deliberate source observation bypass', *parser_test),
    ('GB-misrouted-to-VIES', routing,
     b'    public static function viesEligible(string $identifier): bool\n    {',
     b"    public static function viesEligible(string $identifier): bool\n    {\n        if ($identifier === 'Stdnum\\\\GB\\\\Vat') { return true; } // deliberate routing fault", *routing_test),
    ('DK-sibling-lost', routing,
     b'        foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {',
     b"        foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {\n            if (basename((string) $corpus->file) === 'dk-vat-issued.json') { continue; }", *routing_test),
    ('LV-sibling-lost', routing,
     b'        foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {',
     b"        foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {\n            if (basename((string) $corpus->file) === 'lv-vat-issued.json') { continue; }", *routing_test),
]
results=[]
for label, relative, old, new, test, selection, expected in faults:
    path = tree / relative
    original = path.read_bytes()
    assert original.count(old) == 1 and old != new, label
    control = run(label + '-control', test, selection, expected, False)
    changed = original.replace(old, new, 1)
    try:
        path.write_bytes(changed)
        assert path.read_bytes() == changed and changed != original
        failed = run(label + '-fault', test, selection, expected, True)
    finally:
        path.write_bytes(original)
    assert path.read_bytes() == original
    restored = run(label + '-restored', test, selection, expected, False)
    result = dict(fault=label, file=relative, applied_sha256=hashlib.sha256(changed).hexdigest(),
                  restored_sha256=hashlib.sha256(original).hexdigest(), read_back=True,
                  exact_restoration=True, control=control, failed=failed, restored=restored)
    results.append(result)
    print(json.dumps(result), flush=True)
(out / 'results.json').write_text(json.dumps(results, indent=2) + '\n')
