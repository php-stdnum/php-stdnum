#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove VAT reality routing in disposable physical sources, with no authority calls.

The transport stand-in logs attempted URLs and returns no reply. It proves service
routing and unavailable reporting only; it fabricates no external verdict. Each
source fault is read back, fails actual assertions, restores exactly, then passes.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import xml.etree.ElementTree as ET


def sha(data):
    return hashlib.sha256(data).hexdigest()


def method_body(text, start):
    left = text.index('{', start)
    depth = 1
    right = left + 1
    while depth:
        depth += (text[right] == '{') - (text[right] == '}')
        right += 1
    return left, right


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--tree', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.4')
    args = parser.parse_args()
    source = args.tree.resolve()
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)
    php = shutil.which(args.php)
    if not php:
        raise RuntimeError('PHP unavailable')
    work = Path(tempfile.mkdtemp(prefix='routing-', dir=out))
    tree = work / 'package'
    shutil.copytree(source, tree, ignore=shutil.ignore_patterns('.git', 'vendor', 'build', '.temp', '.phpunit.cache', '__pycache__'))
    shutil.copytree(source / 'vendor', tree / 'vendor')
    env = os.environ.copy()
    shim = work / 'runtime'
    shim.mkdir()
    (shim / 'php').symlink_to(php)
    env['PATH'] = str(shim) + os.pathsep + env.get('PATH', '')
    env['STDNUM_ROUTING_CALLS'] = str(out / 'technical-urls.jsonl')
    env['STDNUM_ROUTING_OUTPUT'] = str(out / 'technical-cli.log')
    own = subprocess.run([php, '-r', 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\Tests\\Reality\\VatRealityRouting::class))->getFileName();'], cwd=tree, env=env, capture_output=True, text=True, check=True).stdout
    if Path(own).resolve() != tree / 'tests/Reality/VatRealityRouting.php':
        raise RuntimeError('Routing did not load its own physical source')
    http = tree / 'tests/Reality/RealityHttp.php'
    original_http = http.read_bytes()
    text = original_http.decode()
    left, right = method_body(text, text.index('public function get('))
    technical = text[:left] + '''{
        file_put_contents((string) getenv('STDNUM_ROUTING_CALLS'), json_encode(['url' => $url], JSON_THROW_ON_ERROR)."\\n", FILE_APPEND);
        return null;
    }''' + text[right:]
    http.write_text(technical)
    if http.read_text() != technical:
        raise RuntimeError('Technical transport readback failed')
    test = tree / 'tests/Reality/VatRealityCliControlTest.php'
    test.write_text('''<?php
    declare(strict_types=1);
    it('keeps real CLI offline evidence separate from unavailable VIES counters', function (): void {
        $output = (string) file_get_contents((string) getenv('STDNUM_ROUTING_OUTPUT'));
        $calls = array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), file((string) getenv('STDNUM_ROUTING_CALLS'), FILE_IGNORE_NEW_LINES));
        expect($calls)->toHaveCount(1813);
        foreach ($calls as $call) {
            expect($call['url'])->not->toContain('/ms/NO/')->not->toContain('/ms/GB/');
        }
        expect($output)->toContain('no-vat-issued.json source=Brønnøysundregistrene endpoint=https://data.brreg.no/enhetsregisteret/api/enheter values=4 observed=', 'OFFLINE-ONLY authority evidence; replayed offline; no live provider ran.', 'VIES corpus counters: eligible=29 live-confirmed=0 live-inconclusive=29; offline-only=13 (excluded from live counters).', '29 corpora were INCONCLUSIVE');
        $corpora = [...Stdnum\\Tests\\Reality\\RealityCorpus::forIdentifier(Stdnum\\NO\\Vat::class), ...Stdnum\\Tests\\Reality\\RealityCorpus::forIdentifier(Stdnum\\GB\\Vat::class)];
        expect($corpora)->toHaveCount(2);
        foreach ($corpora as $corpus) {
            foreach ($corpus->evidence as $row) { expect($output)->toContain($row['retrieved']); }
        }
        expect($output)->toContain('gb-vat-issued.json');
        expect($output)->not->toContain('Reality gate passed:');
        expect(substr_count($output, ' checked  '))->toBe(64);
        expect($output)->toContain('VIES probe exists for files=29 ran-on=29; values asked=1813 answered=0.', 'KBO probe exists for files=1 ran-on=0; values asked=0 answered=0.');
    });
    ''')
    def run(label, selection, cli=False, red=False):
        if cli:
            Path(env['STDNUM_ROUTING_CALLS']).write_bytes(b'')
            proc = subprocess.run([php, 'bin/reality-check', '--live'], cwd=tree, env=env, capture_output=True)
            Path(env['STDNUM_ROUTING_OUTPUT']).write_bytes(proc.stdout + proc.stderr)
            # The command refuses a route that contradicts the declared one before its first request.
            refused = red and b'REALITY GATE FAILED' in proc.stderr
            if proc.returncode and not refused:
                raise RuntimeError('Technical CLI crashed: ' + str(proc.returncode))
        junit = out / (label + '.xml')
        log = out / (label + '.log')
        argv = [php, 'vendor/bin/pest', '--parallel', '--processes=28', selection, '--log-junit=' + str(junit)]
        with log.open('wb') as stream:
            proc = subprocess.run(argv, cwd=tree, env=env, stdout=stream, stderr=subprocess.STDOUT)
        suites = ET.parse(junit).getroot().findall('testsuite') if junit.is_file() else []
        counts = {key: sum(int(s.get(key, 0)) for s in suites) for key in ['tests', 'assertions', 'failures', 'errors', 'skipped']}
        expected = 1 if cli else (3 if selection.endswith('CorpusFloorTest.php') else 5)
        if counts['tests'] != expected or counts['assertions'] < 1 or counts['errors'] or counts['skipped']:
            raise RuntimeError(label + ' incomplete/errored tests: ' + str(counts))
        if red and (not proc.returncode or not counts['failures']):
            raise RuntimeError('Source fault escaped: ' + label)
        if not red and (proc.returncode or counts['failures']):
            raise RuntimeError('GREEN failed: ' + label)
        return {'exit': proc.returncode, **counts, 'log': str(log), 'junit': str(junit)}

    route = 'tests/Reality/VatRealityRouting.php'
    cli = 'bin/reality-check'
    probe = 'tests/Reality/ViesProbe.php'
    route_test = 'tests/Reality/VatRealityRoutingTest.php'
    cli_test = 'tests/Reality/VatRealityCliControlTest.php'
    faults = [
        ('no-sent-to-vies', route, 'if (self::viesEligible($corpus->identifier)) {', "if ($corpus->country === 'NO' || self::viesEligible($corpus->identifier)) {", cli_test, True),
        ('gb-sent-to-vies', route, 'if (self::viesEligible($corpus->identifier)) {', "if ($corpus->country === 'GB' || self::viesEligible($corpus->identifier)) {", cli_test, True),
        # A wrong country label keeps the number of calls, so only the checks on each address can notice it.
        ('ro-asked-as-norway', probe, "return $iso === 'GR' ? 'EL' : $iso;", "return $iso === 'GR' ? 'EL' : ($iso === 'RO' ? 'NO' : $iso);", cli_test, True),
        ('gr-asked-as-united-kingdom', probe, "return $iso === 'GR' ? 'EL' : $iso;", "return $iso === 'GR' ? 'GB' : $iso;", cli_test, True),
        ('drop-dk-sibling', route, 'foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {', "foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) { if (basename((string) $corpus->file) === 'dk-vat-issued.json') { continue; }", route_test, False),
        ('drop-lv-sibling', route, 'foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {', "foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) { if (basename((string) $corpus->file) === 'lv-vat-issued.json') { continue; }", route_test, False),
        ('missing-italy', route, 'foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) {', "foreach (RealityCorpus::ofKind(Kind::Vat, $corpora) as $corpus) { if ($corpus->country === 'IT') { continue; }", route_test, False),
        ('missing-eu-membership', route, "&& in_array(Iso::from($entry['iso']), Region::EU->members(), true)", '', route_test, False),
        ('missing-national-capability', route, '&& is_a($identifier, NationalVatNumber::class, true)', '', route_test, False),
        ('missing-approved-selector', route, "&& in_array($entry['id'], self::VIES_SELECTORS, true)", '', route_test, False),
        ('offline-counted-live', cli, "fwrite(STDOUT, VatRealityRouting::offlineSummary($corpus).\"\\n\");", "$liveConfirmed++; fwrite(STDOUT, VatRealityRouting::offlineSummary($corpus).\"\\n\");", cli_test, True),
        ('missing-no-issued-corpus', 'tests/Reality/corpora/no-vat-issued.json', None, None, 'tests/Reality/CorpusFloorTest.php', False),
        ('missing-gb-issued-corpus', 'tests/Reality/corpora/gb-vat-issued.json', None, None, 'tests/Reality/CorpusFloorTest.php', False),
        ('offline-row-hidden', cli, "fwrite(STDOUT, VatRealityRouting::offlineSummary($corpus).\"\\n\");", '/* offline evidence omitted */', cli_test, True),
        ('probe-run-not-recorded', cli, '$routing->record($corpus, $probe->check($corpus->country, $value))', '$probe->check($corpus->country, $value)', cli_test, True),
    ]
    results = []
    try:
        for label, relative, before, after, selection, is_cli in faults:
            path = tree / relative
            original = path.read_bytes()
            if before is not None and original.decode().count(before) != 1:
                raise RuntimeError('Fault target does not match once: ' + label)
            changed = None if before is None else original.decode().replace(before, after).encode()
            control = run(label + '-control', selection, is_cli)
            try:
                if changed is None:
                    path.unlink()
                    if path.exists():
                        raise RuntimeError('Omitted corpus still present: ' + label)
                else:
                    path.write_bytes(changed)
                    if path.read_bytes() != changed or changed == original:
                        raise RuntimeError('Applied fault readback failed: ' + label)
                failure = run(label + '-red', selection, is_cli, True)
            finally:
                path.write_bytes(original)
                if path.read_bytes() != original:
                    raise RuntimeError('Restoration failed: ' + label)
            green = run(label + '-restored', selection, is_cli)
            results.append({'fault': label, 'path': relative, 'before_sha256': sha(original), 'applied_sha256': None if changed is None else sha(changed), 'applied_omission': changed is None, 'applied_read_back': True, 'restored_exactly': True, 'control': control, 'red': failure, 'restored': green})
        http.write_bytes(original_http)
        if http.read_bytes() != original_http:
            raise RuntimeError('Technical transport not exactly restored')
        result = {'own_source': own, 'faults_detected': len(results), 'no_authority_calls': True, 'technical_transport_returned': None, 'all_restored_exactly': True, 'faults': results}
        (out / 'results.json').write_text(json.dumps(result, indent=2) + '\n')
        print(json.dumps({'faults_detected': len(results), 'all_restored_exactly': True}))
    finally:
        shutil.rmtree(work)


if __name__ == '__main__':
    main()
