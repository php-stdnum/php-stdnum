#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Qualify native large-filter selection against real PHPUnit runtime names.

The independent oracle runs each original term separately. A private qualified
XML renderer only records actual TestCase::nameWithDataSet(), avoiding a hand
reconstruction of names. Listings and faults earn no mutation-score credit.

Record a session with mutation_observation.py, choose a mutant whose recorded
argument names a transported filter, and list the tests of the same source with
vendor/bin/pest --list-tests-xml=FILE for --baseline-xml.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import sys
import xml.etree.ElementTree as ET

RENDERER = 'vendor/phpunit/phpunit/src/TextUI/Command/Commands/ListTestsAsXmlCommand.php'
RENDERER_SHA = 'b4ce823b01706ca60434180b4bf92b95a1b2deb31e61ee2472cd7fe59d55893e'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--native-session', type=Path, required=True)
    parser.add_argument('--id', required=True)
    parser.add_argument('--baseline-xml', type=Path, required=True)
    parser.add_argument('--work-dir', type=Path, required=True)
    parser.add_argument('--reuse-qualified-listing', type=Path, help='Exact previously qualified runtime-name listing directory')
    parser.add_argument('--population-only', action='store_true', help='Measure one population; reuse separately retained shared fault qualification')
    args = parser.parse_args()
    source = args.source.resolve()
    observation = args.native_session.resolve() / 'mutation-resources/observations'
    record = json.loads((observation / args.id / 'record.json').read_text())
    php = record['argv'][0]
    assert Path(php).is_file() and os.access(php, os.X_OK)
    sys.path.insert(0, str(source / 'tests/Integration'))
    from verification_storage import Workspace, checked_run, digest, source_identity, signature
    from mutation_observation import prepare_observed_command
    workspace = Workspace(source, args.work_dir)
    try:
        source_before = signature(source_identity(source))
        env = workspace.environment()
        _, env = prepare_observed_command([php, str(source / 'vendor/bin/pest'), '--mutate', '--parallel', '--processes=8', '--everything', '--covered-only', '--path=src/Algorithm,src/Support', '--min=78'], env, source, workspace.work)
        original_renderer = (source / RENDERER).read_bytes()
        assert hashlib.sha256(original_renderer).hexdigest() == RENDERER_SHA
        needle = b"                $writer->writeAttribute('name', $test->valueObjectForEvents()->methodName());"
        assert original_renderer.count(needle) == 1 and b'__DIR__' not in original_renderer and b'__FILE__' not in original_renderer
        extra = b"\n                $runtimeName = $test instanceof \\Pest\\Contracts\\HasPrintableTestCaseName ? $test::getPrintableTestCaseName().'::'.$test->getPrintableTestCaseMethodName() : $test::class.'::'.$test->nameWithDataSet();\n                $writer->writeAttribute('runtimeName', $runtimeName);"
        private_renderer = workspace.work / 'ListTestsAsXmlCommand.php'
        private_renderer.write_bytes(original_renderer.replace(needle, needle + extra, 1))
        literal = lambda value: "'" + str(value).replace('\\', '\\\\').replace("'", "\\'") + "'"
        bootstrap = workspace.work / 'listing-bootstrap.php'
        bootstrap.write_text("<?php\n$_SERVER['COLLISION_PRINTER']='DefaultPrinter';\nrequire " + literal(source / 'vendor/autoload.php') + ";\nrequire " + literal(source / 'tests/Integration/mutation_child_bootstrap.php') + ";\n"
            + "if (class_exists('PHPUnit\\\\TextUI\\\\Command\\\\ListTestsAsXmlCommand', false)) throw new RuntimeException('Renderer loaded too early');\n"
            + "spl_autoload_register(static function(string $class): void { if ($class === 'PHPUnit\\\\TextUI\\\\Command\\\\ListTestsAsXmlCommand') require " + literal(private_renderer) + "; }, true, true);\n")
        patterns = record['selected_filters']
        native_argument = '--filter="' + '|'.join(patterns) + '"'
        # The child received a marker in place of this argument. The session keeps what the marker names.
        recorded = next(a for a in record['argv'] if a.startswith('--filter='))
        assert recorded.startswith('--filter="STDNUM_MUTATION_FILTER_'), 'Choose a mutant with a transported filter'
        payload = observation.parent / 'filters' / (recorded.split('STDNUM_MUTATION_FILTER_', 1)[1].rstrip('"') + '.json')
        assert json.loads(payload.read_text()) == {'kind': 'native-pest-or-v1', 'argument': native_argument, 'patterns': patterns}
        original = observation / 'sources' / (record['original_sha256'] + '.php')
        assert digest(original) == record['original_sha256'] == digest(record['file'])
        env.update(PEST_MUTATION_TESTING=record['file'], PEST_MUTATION_FILE=str(original), STDNUM_MUTATION_CHILD_ID=args.id)
        patterns_file = workspace.work / 'patterns.json'
        patterns_file.write_text(json.dumps(patterns) + '\n')
        lock = Path(os.environ.get('STDNUM_VERIFY_ROOT', source.parent / 'stdnum-verification')) / 'locks/pest-mutation-cache.lock'

        def rows(path):
            result = []
            for group in ET.parse(path).getroot().findall('.//{*}testClass'):
                for method in group.findall('{*}testMethod'):
                    result.append({'class': group.attrib['name'], **method.attrib})
            assert result and len({r['id'] for r in result}) == len(result)
            return result

        baseline = rows(args.baseline_xml)

        def listing(label, selected_patterns=None, *, expect_failure=False):
            child = dict(env)
            proofs = workspace.work / (label + '-proofs'); proofs.mkdir()
            child['STDNUM_MUTATION_CHILD_PROOFS'] = str(proofs)
            output_xml = workspace.work / (label + '.xml')
            raw_arguments = [str(source / 'vendor/bin/pest'), '--list-tests-xml=' + str(output_xml)]
            terms = [] if selected_patterns is None else selected_patterns
            if selected_patterns is not None:
                raw_arguments.append('--filter="' + '|'.join(terms) + '"')
            request = workspace.work / (label + '-request.json')
            request.write_text(json.dumps({'arguments': raw_arguments, 'patterns': terms}) + '\n')
            builder = r'''require $argv[1];$r=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);echo json_encode(Stdnum\Tests\Integration\MutationChildInvocation::nativeArguments(PHP_BINARY,$r['arguments'],$r['patterns']),JSON_THROW_ON_ERROR);'''
            wire = json.loads(checked_run([php, '-r', builder, str(source / 'tests/Integration/mutation_child_invocation.php'), str(request)], source, child, workspace.work / (label + '-argv.log')))
            marker = next((a for a in wire if 'STDNUM_MUTATION_FILTER_' in a), None)
            index = wire.index('-d') + 1
            assert wire[index].startswith('auto_prepend_file=')
            wire[index] = 'auto_prepend_file=' + str(bootstrap)
            if expect_failure:
                assert marker is not None
                payloads = list(Path(env['STDNUM_MUTATION_FILTER_DIR']).glob('*.json'))
                token = marker.split('STDNUM_MUTATION_FILTER_', 1)[1].rstrip('"')
                payload = Path(env['STDNUM_MUTATION_FILTER_DIR']) / (token + '.json')
                saved = payload.read_bytes(); payload.write_bytes(saved + b' ')
            log = workspace.work / (label + '.log')
            error = workspace.work / (label + '.stderr.log')
            try:
                try: checked_run(['flock', str(lock), *wire], source, child, log, stderr_log=error)
                except RuntimeError:
                    if not expect_failure: raise
            finally:
                if expect_failure: payload.write_bytes(saved)
            status = json.loads(log.with_suffix('.log.status.json').read_text())
            assert status['resource_failure'] is None and not status['truncated']
            assert status['retained_bytes'] == status['output_bytes_seen'] == log.stat().st_size + error.stat().st_size
            if expect_failure:
                assert status['exit'] != 0 and not output_xml.exists()
                return {'phase': label, 'actual_refusal': True, 'status': status}
            assert status['exit'] == 0 and error.stat().st_size == 0
            proof = json.loads((proofs / (args.id + '.json')).read_text())
            assert proof['finished'] and proof['diagnostics']['count'] == 0 and proof['last_error'] is None
            assert proof['target_sha256_at_entry'] == proof['override_sha256_at_entry'] == record['original_sha256']
            if marker:
                assert proof['filter_transport']['argument_sha256'] == hashlib.sha256(raw_arguments[-1].encode()).hexdigest()
                stat = next(iter(proof['filter_predicate'].values()))
                assert stat['calls'] > 0 and stat['matched'] > 0
            actual = rows(output_xml)
            assert all('runtimeName' in r for r in actual)
            return {'phase': label, 'rows': actual, 'status': status, 'proof': proof, 'marker': marker}

        names = workspace.work / 'runtime-names.json'
        unfiltered = None
        if args.reuse_qualified_listing:
            prior = args.reuse_qualified_listing.resolve()
            qualification = json.loads((prior / 'qualification.json').read_text())
            original_names = prior / 'runtime-names.json'
            assert qualification['passed'] and qualification['runtime_names_sha256'] == digest(original_names)
            assert qualification['declared_population'] == len(baseline)
            actual_names = json.loads(original_names.read_text())
            assert [r['id'] for r in actual_names] == [r['id'] for r in baseline]
            parent = json.loads((workspace.work / 'mutation-resources/parent-runtime.json').read_text())
            prior_proof = qualification['cases'][0]['proof']
            assert prior_proof['php_binary'] == parent['binary'] and prior_proof['php_binary_sha256'] == parent['binary_sha256']
            assert prior_proof['php_version'] == parent['runtime'][0] and prior_proof['ini_files_sha256'] == parent['ini_files_sha256']
            names.write_bytes(original_names.read_bytes())
        else:
            unfiltered = listing('unfiltered')
            assert [r['id'] for r in unfiltered['rows']] == [r['id'] for r in baseline]
            names.write_text(json.dumps(unfiltered['rows'], ensure_ascii=False) + '\n')
        # Independent matcher: original individual PCRE terms, not helper chunks.
        # A literal class-prefix absence is a necessary rejection, wherever it
        # occurs in the full runtime name, including dataset descriptions.
        oracle = workspace.work / 'oracle.php'
        oracle.write_text(r'''<?php
$rows=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$patterns=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
$terms=[];foreach($patterns as $i=>$p){if(preg_match('/\A([A-Za-z0-9]+)::/',$p,$m)!==1)throw new RuntimeException('Unknown native prefix');$terms[]=[$i,$m[1].'::','"'.$p.'"'];}
$selected=[];$unique=[];foreach($rows as $row){$matched=[];foreach($terms as [$i,$prefix,$regex]){if(!str_contains($row['runtimeName'],$prefix))continue;$r=preg_match($regex,$row['runtimeName']);if($r===false)throw new RuntimeException('Invalid original term');if($r===1)$matched[]=$i;}if($matched!==[])$selected[]=$row['id'];if(count($matched)===1)$unique[$matched[0]][]=$row['id'];}
echo json_encode(['selected'=>$selected,'unique'=>(object)$unique],JSON_THROW_ON_ERROR);
''')
        expected = json.loads(checked_run([php, str(oracle), str(names), str(patterns_file)], source, env, workspace.work / 'oracle.log'))
        filtered = listing('filtered', patterns)
        assert [r['id'] for r in filtered['rows']] == expected['selected'], 'Large native filter changed actual selection'
        assert filtered['marker'] is not None
        cases = [filtered] if unfiltered is None else [unfiltered, filtered]
        if not args.population_only:
            index = int(next(iter(expected['unique'])))
            omitted_patterns = patterns[:index] + patterns[index + 1:]
            omitted = listing('omitted-term', omitted_patterns)
            assert set(expected['selected']) - {r['id'] for r in omitted['rows']} == set(expected['unique'][str(index)])
            assert [r['id'] for r in omitted['rows']] != expected['selected'], 'Applied omitted-term fault did not discriminate'
            corrupt = listing('corrupt-cas', patterns, expect_failure=True)
            restored = listing('restored', patterns)
            assert [r['id'] for r in restored['rows']] == expected['selected']
            cases.extend([omitted, corrupt, restored])
        assert (source / RENDERER).read_bytes() == original_renderer and digest(record['file']) == record['original_sha256']
        result = {'passed': True, 'kind': 'native-large-filter-population-qualification', 'test_execution_credit': 0,
                  'declared_population': len(baseline), 'selected_population': len(expected['selected']), 'original_terms': len(patterns),
                  'argument_bytes': len(native_argument.encode()), 'argument_sha256': hashlib.sha256(native_argument.encode()).hexdigest(),
                  'xml_renderer_original_sha256': RENDERER_SHA, 'private_renderer_sha256': digest(private_renderer),
                  'runtime_names_sha256': digest(names), 'independent_per_original_term_oracle': True,
                  'omitted_term_actual_red': not args.population_only, 'corrupt_cas_actual_red': not args.population_only, 'restored_population_exact': not args.population_only,
                  'reused_qualified_listing': str(args.reuse_qualified_listing) if args.reuse_qualified_listing else None,
                  'source_identity': source_before,
                  'cases': [{k: v for k, v in case.items() if k != 'rows'} for case in cases]}
        assert signature(source_identity(source)) == source_before, 'Qualification source changed'
        (workspace.work / 'qualification.json').write_text(json.dumps(result, indent=2) + '\n')
        workspace.complete_external({k: v for k, v in result.items() if k != 'cases'}, source / 'composer.lock')
        print(json.dumps({k: v for k, v in result.items() if k != 'cases'}))
    finally:
        workspace.close()


if __name__ == '__main__':
    sys.dont_write_bytecode = True
    main()
