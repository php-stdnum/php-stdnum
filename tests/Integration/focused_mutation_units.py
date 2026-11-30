#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Qualify actual generated mutants with reviewed existing unit expectations.

This is a separate supplemental observation, never a rewrite of native outcomes.
The manifest retains each native category and session; no timeout, warning,
bootstrap, provider, incomplete, no-test or resource outcome earns native credit.
Run only after the native campaign, under the shared Pest cache lock. Eight
independent mutant cases execute concurrently; each has original/modified/
restored executions with the actual native per-child timeout. Only a clean,
completed assertion failure with matched positive restoration earns extra credit.
"""
import argparse
import concurrent.futures
import difflib
import hashlib
import json
import os
from pathlib import Path
import re
import sys
import xml.etree.ElementTree as ET

sys.dont_write_bytecode = True

# These existing files were read before cohort execution. Their literal vectors,
# arithmetic expectations and injected civil dates are independent of the mutant.
# Pattern strings are always read from each actual native record, never authored.
REVIEWED = {
    # The fixed 72-seed public return contract asserts both independently
    # computed controls and typed non-refusal before broader tests can bail.
    'src/AR/Cbu.php': [('tests/AR/Cbu/FakerTest.php', 'it.matches.independent.CBU.numeric')],
    'src/AR/Internal/CbuChecksum.php': [('tests/AR/Cbu/FakerTest.php', 'it.matches.independent.CBU.numeric')],
    'src/MX/Clabe.php': [('tests/MX/Clabe/NativeTest.php', None), ('tests/MX/Clabe/FakerTest.php', None)],
    'src/MX/Internal/ClabeChecksum.php': [('tests/MX/Clabe/NativeTest.php', None), ('tests/MX/Clabe/ChecksumTest.php', None)],
    'src/US/Rtn.php': [('tests/US/Rtn/NativeTest.php', None)],
    'src/US/Internal/RtnChecksum.php': [('tests/US/Rtn/NativeTest.php', None)],
    'src/Algorithm/Weighted.php': [('tests/Unit/Algorithm/WeightedTest.php', None)],
    'src/Algorithm/Luhn.php': [('tests/Unit/Algorithm/LuhnTest.php', None)],
    'src/Algorithm/Verhoeff.php': [('tests/Unit/Algorithm/VerhoeffTest.php', None)],
    'src/Algorithm/Iso7064Mod11_10.php': [('tests/Unit/Algorithm/Iso7064Mod11_10Test.php', None)],
    'src/Algorithm/Iso7064Mod97_10.php': [('tests/Unit/Algorithm/Iso7064Mod97_10Test.php', None)],
    'src/Support/Random.php': [('tests/Unit/RandomTest.php', None), ('tests/RO/Cnp/FakerTest.php', 'mulberry32')],
    'src/Support/DecimalString.php': [('tests/Unit/Support/ModDecimalStringTest.php', None)],
    'src/Support/Mod97Complement.php': [('tests/Unit/Support/Mod97ComplementTest.php', None)],
    'src/Support/BelgianNationalNumber.php': [('tests/Unit/Support/BelgianNationalNumberTest.php', None)],
    'src/Support/CzechoslovakBirthNumber.php': [('tests/Unit/Support/CzechoslovakBirthNumberTest.php', None)],
    'src/Support/SwedishIdentityNumber.php': [('tests/Unit/Support/SwedishIdentityNumberTest.php', None)],
    'src/Support/BirthDate.php': [('tests/Unit/Support/BirthDateTest.php', None)],
    'src/Support/Fake.php': [('tests/Unit/Support/FakeTest.php', None)],
    'src/Support/BundledData.php': [('tests/Unit/Support/BundledDataTest.php', None)],
    'src/Support/Clock.php': [('tests/Unit/Support/SingleInstantConstructionTest.php', None)],
    'src/Support/InputBound.php': [('tests/Unit/InputBoundSweepTest.php', 'bound')],
    'src/Support/Mask.php': [('tests/Unit/MaskSweepTest.php', 'redacts.entirely')],
    'src/Support/IrishReferenceCheck.php': [('tests/IE/Pps/PpsTest.php', None), ('tests/IE/Vat/VatTest.php', None)],
    'src/Support/BulgarianEgn.php': [('tests/BG/Egn/EgnTest.php', None)],
    'src/Support/EstonianLithuanianCode.php': [('tests/EE/Isikukood/ChecksumTest.php', None)],
    'src/Support/LatvianPersonalCode.php': [('tests/LV/PersonasKods/PersonasKodsTest.php', None)],
}
# Coupled round trips, subprocess source copies and dynamic searches are excluded.
EXCLUDED = re.compile(r'round.trips?|its.own|congruent.alternative|same.as|subprocess|without.resources|out.of.process|registry|is.registered|is.found.under|scope|live.|memor|sweep|full.grid', re.I)
DIAGNOSTIC_TYPES = [2, 8, 32, 128, 512, 1024, 2048, 8192, 16384]


def sha(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def read_json(path):
    return json.loads(Path(path).read_bytes())


def write_json(path, value):
    Path(path).write_text(json.dumps(value, indent=2) + '\n')


def result_for_exit(exit_code):
    return 'timeout' if exit_code == 124 else 'untested' if exit_code == 0 else 'tested'


def junit(path):
    if Path(path).stat().st_size == 0:
        return None
    try:
        root = ET.parse(path).getroot()
    except ET.ParseError:
        return None
    cases = root.findall('.//testcase')
    assert cases, 'A completed positive test population is required'
    keys = [(c.get('class'), c.get('name'), c.get('file')) for c in cases]
    # Some existing data rows intentionally share printable JUnit names.
    # Preserve their complete ordered multiplicity instead of deduplicating.
    return {
        'cases': keys,
        'assertions': sum(int(c.get('assertions', '0')) for c in cases),
        'failures': [(c.get('class'), c.get('name'), f.get('type')) for c in cases for f in c.findall('failure')],
        'errors': [(c.get('class'), c.get('name'), f.get('type')) for c in cases for f in c.findall('error')],
        'skipped': sum(len(c.findall('skipped')) for c in cases),
        'warning': sum(len(c.findall('warning')) for c in cases),
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--manifest', type=Path, required=True)
    parser.add_argument('--baseline-junit', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--execute', action='store_true')
    parser.add_argument('--ids', help='Optional exact comma-separated actual mutant IDs')
    args = parser.parse_args()
    source = args.source.resolve()
    sys.path.insert(0, str(source / 'tests/Integration'))
    from verification_storage import Workspace, checked_run, digest, source_identity, signature
    from mutation_observation import prepare_observed_command, classify, ANSI
    from mutation_resources import validate_runtime, check_mutation_resources
    manifest = read_json(args.manifest)
    rows = manifest['mutants'] if isinstance(manifest, dict) else manifest
    selected_ids = set(args.ids.split(',')) if args.ids else None
    baseline = junit(args.baseline_junit)
    assert baseline is not None, 'A completed nonempty baseline JUnit is required'
    baseline_by_file = {}
    for cls, name, filename in baseline['cases']:
        relative = filename.split('::', 1)[0]
        if relative.startswith('tests/') and (source / relative).is_file():
            baseline_by_file.setdefault(relative, set()).add(cls.split('\\')[-1])
    plan = []
    seen = set()
    for row in rows:
        identifier = row['id']
        assert identifier not in seen, 'One unique denominator entry per mutant'
        seen.add(identifier)
        if selected_ids is not None and identifier not in selected_ids:
            continue
        if row.get('category', row.get('native_category')) == 'killed':
            continue
        native = Path(row.get('session', row.get('observed_session', ''))).resolve(strict=True)
        captured = native / 'mutation-resources/observations'
        record = read_json(captured / identifier / 'record.json')
        assert record['id'] == identifier and record.get('applied_readback') and record.get('diff_nonempty')
        relative = str(Path(record['file']).relative_to(source))
        # Composer autoload.files run before Pest's wrapper; never qualify them.
        if relative not in REVIEWED or relative == 'src/Support/functions.php':
            continue
        files = []
        patterns = []
        review = []
        for file, include in REVIEWED[relative]:
            assert file in baseline_by_file
            allowed = []
            for term in record['selected_filters']:
                prefix = term.split('::', 1)[0]
                if prefix not in baseline_by_file[file] or EXCLUDED.search(term.split('::',1)[-1]):
                    continue
                if include is not None and include not in term:
                    continue
                # Explicitly omit the dynamic same-helper seam search and coupled
                # canonical round trip from the otherwise literal MOD97 unit.
                if relative.endswith('Iso7064Mod97_10.php') and any(t in term for t in ['its.own.canonical', 'congruent.alternative']):
                    continue
                if relative.endswith('DecimalString.php') and ('autoload' in term or 'delegat' in term or 'it.answers.false' in term):
                    continue
                if relative.endswith('BundledData.php') and any(t in term for t in ['missing.directory', 'without', 'broken', 'an.installation']):
                    continue
                if relative.endswith('Fake.php') and 'keeps.the.old.single.draw.and.its.one.PRNG.step' in term:
                    continue
                allowed.append(term)
            if allowed:
                files.append(file)
                patterns.extend(allowed)
                review.append({'file': file, 'sha256': sha(source/file), 'exact_native_patterns': allowed})
        patterns = list(dict.fromkeys(patterns))
        if not patterns:
            continue
        original = captured/'sources'/(record['original_sha256']+'.php')
        modified = captured/'sources'/(record['modified_sha256']+'.php')
        assert sha(original) == record['original_sha256'] == sha(record['file'])
        assert sha(modified) == record['modified_sha256'] != record['original_sha256']
        plan.append({'id': identifier, 'native_session': str(native), 'native_category': row.get('category', row.get('native_category')),
                     'record': record, 'subject': relative, 'files': files, 'patterns': patterns, 'review': review,
                     'original': str(original), 'modified': str(modified)})
    workspace = Workspace(source, args.out, max_output_bytes=1048576)
    try:
        before = source_identity(source)
        write_json(workspace.work/'source-before.json', before)
        source_signature = signature(before)
        lock = digest(source/'composer.lock')
        installed = digest(source/'vendor/composer/installed.json')
        write_json(workspace.work/'plan.json', plan)
        if not args.execute:
            workspace.complete_external({'kind':'focused-existing-unit-plan', 'cases':len(plan), 'execution_credit':0}, source/'composer.lock')
            print(json.dumps({'planned':len(plan),'execution_credit':0}))
            return
        assert plan, 'No reviewed actual selected unit tests are available'
        php = plan[0]['record']['argv'][0]
        assert all(p['record']['argv'][0] == php for p in plan)
        _, environment = prepare_observed_command([php, str(source/'vendor/bin/pest'), '--mutate', '--parallel', '--processes=8', '--everything', '--covered-only', '--path=src/Algorithm,src/Support', '--min=78'], workspace.environment(), source, workspace.work)
        parent = read_json(workspace.work/'mutation-resources/parent-runtime.json')
        def replay(case):
            folder = workspace.work/case['id']
            folder.mkdir(mode=0o700)
            r = case['record']
            assert r['timeout'] > 0 and isinstance(r['timeout'], (int,float))
            actual_pest = str(source/'vendor/bin/pest')
            position = r['argv'].index(actual_pest)
            # Preserve the captured PHP/prepend/diagnostics and ordinary flags;
            # only the explicit independent file scope, exact native term subset
            # and JUnit observation path distinguish this supplemental cohort.
            common = r['argv'][:position+1] + [str(source/f) for f in case['files']]
            common += [a for a in r['argv'][position+1:] if not a.startswith('--filter=') and not a.startswith('--log-junit=')]
            common += ['--filter="'+'|'.join(case['patterns'])+'"']
            write_json(folder/'selection.json', {k:case[k] for k in ['id','native_category','native_session','subject','files','patterns','review']})
            diff = ''.join(difflib.unified_diff(Path(case['original']).read_text().splitlines(True),Path(case['modified']).read_text().splitlines(True),fromfile='original',tofile='modified'))
            assert diff
            (folder/'actual-source.diff').write_text(diff)
            phases=[]
            for phase, path in [('original',Path(case['original'])),('modified',Path(case['modified'])),('restored',Path(case['original']))]:
                env=dict(environment)
                env.update({k:str(v) for k,v in r['mutation_environment'].items()})
                proofs=folder/(phase+'-proofs');proofs.mkdir(mode=0o700)
                tmp=folder/(phase+'-tmp');tmp.mkdir(mode=0o700)
                env.update(PEST_MUTATION_FILE=str(path), STDNUM_MUTATION_CHILD_ID=case['id'],
                           STDNUM_MUTATION_CHILD_PROOFS=str(proofs),TMPDIR=str(tmp),TMP=str(tmp),TEMP=str(tmp),
                           STDNUM_VERIFY_MAX_OUTPUT_BYTES='1048576')
                log=folder/(phase+'.log');err=folder/(phase+'.stderr.log');xml=folder/(phase+'.xml')
                command=[*common,'--log-junit='+str(xml)]
                try:
                    checked_run(['timeout','--signal=TERM','--kill-after=1s',str(r['timeout']),*command],source,env,log,stderr_log=err)
                except RuntimeError:
                    pass
                status=read_json(log.with_suffix('.log.status.json'))
                stdout=log.read_bytes();stderr=err.read_bytes()
                complete=(not status['resource_failure'] and not status['truncated'] and len(stdout)+len(stderr)==status['retained_bytes']==status['output_bytes_seen'] and len(stderr)==status['stderr_bytes_retained']==0 and max(len(stdout),len(stderr))<=1048576)
                proofpath=proofs/(case['id']+'.json')
                proof=read_json(proofpath) if proofpath.exists() else {}
                expected=sha(path)
                clean=not proof.get('diagnostics',{}).get('count') and (proof.get('last_error') or {}).get('type') not in DIAGNOSTIC_TYPES
                proven=bool(proof.get('finished') and proof.get('target_included')
                    and proof.get('id')==case['id'] and proof.get('target')==str(Path(r['file']).resolve())
                    and proof.get('php_binary')==parent['binary'] and proof.get('php_binary_sha256')==parent['binary_sha256']
                    and proof.get('php_version')==parent['runtime'][0] and proof.get('ini_files_sha256')==parent['ini_files_sha256']
                    and proof.get('target_sha256_at_entry')==r['original_sha256'] and proof.get('override')==str(path.resolve())
                    and proof.get('override_sha256_at_entry')==expected and proof.get('effective_source_sha256_at_exit')==expected
                    and proof.get('wrapper_target')==str(Path(r['file']).resolve()) and proof.get('wrapper_override')==str(path.resolve())
                    and proof.get('filter_transport') is None)
                probe={**r,'argv':command,'state':'finished','result':result_for_exit(status['exit']),'exit_code':status['exit'], 'signaled':False,
                       'selected_filters':case['patterns'],'applied_readback':proven,'child_diagnostics_seen':not clean}
                category=classify(probe, stdout.decode(errors='replace'), stderr.decode(errors='replace'), proof.get('test_result')) if complete else 'uncertain'
                population=junit(xml) if complete and status['exit']!=124 and xml.exists() and xml.stat().st_size<=1048576 else None
                if population is not None:
                    summary_lines=re.findall(r'^\s*Tests:\s*([^\n]+)',ANSI.sub('',stdout.decode(errors='replace')),re.M)
                    totals={name:int(n) for n,name in re.findall(r'(\d+)\s+(failed|passed|pending|assertions)',summary_lines[0])} if len(summary_lines)==1 else {}
                    if (population['skipped'] or population['warning'] or totals.get('passed',0)+totals.get('failed',0)!=len(population['cases']) or totals.get('assertions')!=population['assertions']):category='uncertain'
                trace_has_subject=(case['subject'] in ANSI.sub('',stdout.decode(errors='replace')))
                phases.append({'phase':phase,'category':category,'subject_in_actual_error_trace':trace_has_subject,'complete':complete,'source_proven':proven,'diagnostics_clean':clean,'process':status,'population':population,'override_sha256':expected})
            o,m,z=phases
            populations_match=bool(o['population'] and z['population'] and o['population']==z['population'])
            clean_assertions=bool(m['population'] and m['population']['failures'] and not m['population']['errors'] and all('AssertionFailed' in str(t) or 'ExpectationFailed' in str(t) for _,_,t in m['population']['failures']))
            qualified=(o['category']=='survived' and m['category']=='killed' and z['category']=='survived' and populations_match and clean_assertions and all(p['complete'] and p['source_proven'] and p['diagnostics_clean'] for p in phases))
            active_review=(o['category']=='survived' and m['category']=='active_error' and z['category']=='survived' and populations_match
                           and bool(m['population'] and m['population']['errors']) and m['subject_in_actual_error_trace']
                           and all(p['complete'] and p['source_proven'] and p['diagnostics_clean'] for p in phases))
            summary={'id':case['id'],'qualified':qualified,'active_source_error_review_candidate':active_review,'active_source_error_credit':0,'native_category_unchanged':case['native_category'],'native_credit':0,'additional_completed_assertion_proof':qualified,
                     'original_modified_restored':[p['process']['exit'] for p in phases],'original_restored_population_matches':populations_match,'clean_modified_assertion_failure':clean_assertions,
                     'files':case['files'],'actual_captured_patterns':case['patterns'],'native_timeout':r['timeout'],'original_sha256':r['original_sha256'],'modified_sha256':r['modified_sha256'],'phases':phases}
            write_json(folder/'result.json',summary)
            return summary
        with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
            observations=list(pool.map(replay,plan))
        check_mutation_resources(workspace.work)
        validate_runtime(source)
        after=source_identity(source)
        write_json(workspace.work/'source-after.json',after)
        assert signature(after)==source_signature and digest(source/'composer.lock')==lock and digest(source/'vendor/composer/installed.json')==installed
        results={'kind':'focused-existing-unit-independent-assertions','cases':len(observations),'qualified':sum(r['qualified'] for r in observations),'active_source_error_review_candidates':sum(r['active_source_error_review_candidate'] for r in observations),'active_source_error_credit':0,
                 'workers':8,'native_timeout_preserved':True,'native_categories_unchanged':True,'native_timeout_warning_bootstrap_credit':0,
                 'source_identity':source_signature,'composer_lock_sha256':lock,'installed_metadata_sha256':installed,'observations':observations}
        write_json(workspace.work/'result.json',results)
        workspace.complete_external({k:v for k,v in results.items() if k!='observations'},source/'composer.lock')
        print(json.dumps({k:v for k,v in results.items() if k!='observations'}))
    finally:
        workspace.close()

if __name__=='__main__':
    main()
