#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Conservative observation of existing native Pest mutation gates.

Keep parent selection, default mutators, worker counts and timeouts.
The child bootstrap removes parent-only options and pins the interpreter.
Every generated mutant remains in the denominator. Timeouts, bootstrap/provider
failures, missing tests, warnings, resource failures and incomplete/uncertain
observations receive no kill credit. Raw observations are ephemeral.
"""
import argparse
import concurrent.futures
from collections import Counter
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import sys

EXTRA_IDENTITIES={
    'vendor/pestphp/pest-plugin-mutate/src/Mutation.php':'1645f2e360f719762c98236b9daf5ca098d8fcb9ac6a5d856fef42454cc63306',
    'vendor/pestphp/pest-plugin-mutate/src/Support/StreamWrapper.php':'77e292895bc71e1edb3e538bd4a650bb1a9d2c3f78c0ac25695aaa922235d484',
    'vendor/pestphp/pest-plugin-mutate/src/Tester/MutationTestRunner.php':'337af74d1afc84ea25190e53d85bb55747a11f6b2807917675a9ac0e92d53cdf',
    'vendor/pestphp/pest-plugin-mutate/src/Support/MutationTestResult.php':'1dbc94e43c870089973ac4f9e4643ee356412803a1614f22c0f4f5ea588ec58b',
    'vendor/phpunit/phpunit/src/TextUI/Application.php':'92e103ce6c04fa534c6ba42ee767bd369ccb57f216341337a763baaaea59d873',
    'vendor/phpunit/phpunit/src/TextUI/TestRunner.php':'91204a181e556057bdc4580d124bfaa3a991d8ae234b1c3cdcd16b59d7862884',
    'vendor/phpunit/phpunit/src/Framework/TestCase.php':'eddaef201865951c10aa44f015c93b51c6d08e052cfff50f55f1c375f4baf48f',
    'vendor/phpunit/phpunit/src/Runner/TestResult/Facade.php':'c58edd84be66988e795c82ce33b2b9d50f99f876e0b2ab2fb40ede755cea7f24',
    'vendor/phpunit/phpunit/src/Runner/TestResult/Collector.php':'963e01c6fc32585830f27400a5880a118623e74e331a24943e5f5d618d7a2fa6',
    'vendor/phpunit/phpunit/src/Runner/TestResult/TestResult.php':'d123a16bb9d9673bb8472bd27252537baefe47fe6fd999ec511e4b3d66f6027e',
    'vendor/pestphp/pest/overrides/Event/Value/ThrowableBuilder.php':'8352ac242b7658cae4c7ffad0b624d941550bd4c3d7f6c030177436179bdd3d3',
    'vendor/nunomaduro/collision/src/Adapters/Phpunit/Support/ResultReflection.php':'2f565d66cb12164f7fdfac4d887aebfb4832f70e8b8742a296792587456ed060',
    'vendor/nunomaduro/collision/src/Adapters/Phpunit/Subscribers/EnsurePrinterIsRegisteredSubscriber.php':'b6043a98311f39778ed6ccb29c24a3dc0f8c2a5a1f0d824e5ddceeb99c0b7044',
    'vendor/pestphp/pest/bin/pest':'930105e70f5950d8af7c4fa52d7cdda2c31b217c559df52e69fac64c06dc3996',
}
ACTIVE_ERROR=re.compile(r'^\s*(?:[A-Za-z_][A-Za-z0-9_\\]*(?:Error|Exception)|Error|Exception)\s*$|^\s*FAILED\s+.*\s{2,}(?:[A-Za-z_][A-Za-z0-9_\\]*(?:Error|Exception)|Error|Exception)\s*$',re.M)
ANSI=re.compile(r'\x1b\[[0-?]*[ -/]*[@-~]')
INVALID_OUTPUT=re.compile(r'(?:No tests (?:executed|found)|An error occurred inside PHPUnit|The data provider specified|Invalid data provider|PHP (?:Warning|Fatal error|Parse error|Deprecated|Notice):|\bWARN\b|There (?:was|were) \d+ (?:PHPUnit|PHP) (?:warning|error))',re.I)


def argv_fingerprint(arguments):
    return hashlib.sha256(b''.join(str(len(value.encode())).encode()+b':'+value.encode() for value in arguments)).hexdigest()


def verify_child_printer(record, proof, identity):
    from mutation_resources import COMPACT_PRINTER
    expected = identity.get('child_printer')
    if expected is None:
        return not record.get('compact_printer_required', False)
    return (record.get('compact_printer_required') is True and expected == COMPACT_PRINTER
            and '--compact' in record.get('argv', []) and proof.get('printer') == expected
            and proof['printer'].get('compact') is True)


def verify_child_result_cache(record, proof, identity):
    required = record.get('result_cache_disabled_required', False)
    if 'child_result_cache' not in identity:
        return not required
    flags = [arg for arg in record.get('argv', []) if arg in ('--cache-result', '--do-not-cache-result')]
    cache = proof.get('result_cache') or {}
    return (required is True and identity['child_result_cache'] == 'disabled'
            and flags == ['--cache-result', '--do-not-cache-result']
            and cache.get('enabled') is False and cache.get('order_uses_cache') is False)


def verify_child_order(record, proof, identity):
    configured = identity.get('child_order')
    observed = proof.get('priority_order')
    if configured is None:
        return observed is None
    if not isinstance(configured, dict) or not isinstance(observed, dict):
        return False
    classes = configured.get('classes')
    counts = observed.get('class_counts')
    reports = [arg for arg in record.get('argv', []) if arg.startswith('--coverage-php=')]
    result = proof.get('test_result') or {}
    return (isinstance(classes, list) and bool(classes) and observed.get('classes') == classes
            and isinstance(counts, list) and len(counts) == len(classes) + 1
            and all(type(n) is int and n >= 0 for n in counts)
            and sum(counts) > 0 and sum(counts) == observed.get('selected') == result.get('tests')
            and observed.get('coverage_active') is True
            and configured.get('automatic_child_coverage_output') == observed.get('coverage_php') == '/dev/null'
            and reports == ['--coverage-php=/dev/null']
            and all(isinstance(observed.get(k), str) and re.fullmatch('[0-9a-f]{64}', observed[k])
                    for k in ('runner_sha256', 'helper_sha256', 'original_order_sha256', 'execution_order_sha256'))
            and all(configured.get(k) == observed[k] for k in ('runner_sha256', 'helper_sha256')))


def verify_filter_transport(record,proof,session):
    """Read the actual private payload and exact native terms before credit."""
    markers=[]
    for index,argument in enumerate(record.get('argv',[])):
        match=re.fullmatch(r'--filter="STDNUM_MUTATION_FILTER_([0-9a-f]{64})"',argument)
        if match:markers.append((index,match[1]))
    if not markers:
        return proof.get('filter_transport') is None
    if len(markers)!=1:
        return False
    index,identifier=markers[0]
    path=Path(session)/'mutation-resources/filters'/(identifier+'.json')
    if path.is_symlink() or not path.is_file() or path.stat().st_size>8388608:
        return False
    raw=path.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=identifier:
        return False
    payload=json.loads(raw)
    terms=record.get('selected_filters',[])
    original='--filter="'+'|'.join(terms)+'"'
    if payload.get('kind')!='native-pest-or-v1' or payload.get('patterns')!=terms or payload.get('argument')!=original:
        return False
    transport=proof.get('filter_transport') or {}
    logical=list(record['argv']);logical[index]=original
    positions=[i for i,value in enumerate(logical) if not value.startswith('--') and value.endswith('/vendor/bin/pest')]
    if len(positions)!=1:
        return False
    start=positions[0]
    wire=record['argv'][start:];logical=logical[start:]
    chunks=[];current=b''
    for term in terms:
        term=term.encode()
        if current and len(current)+len(term)+1>4096:
            chunks.append(b'"'+current+b'"');current=b''
        current+=(b'|' if current else b'')+term
    if current:chunks.append(b'"'+current+b'"')
    stats=proof.get('filter_predicate',{}).get(identifier,{})
    matcher=Path(session)/'mutation-resources/NameFilterIterator.php'
    actual_matcher=proof.get('filter_matcher') or {}
    boot=Path(session)/'mutation-resources/BootOverrides.php'
    actual_boot=proof.get('filter_bootstrapper') or {}
    return bool(transport.get('payload_sha256')==identifier
        and actual_boot.get('path')==str(boot.resolve())
        and boot.is_file() and actual_boot.get('sha256')==hashlib.sha256(boot.read_bytes()).hexdigest()
        and actual_matcher.get('path')==str(matcher.resolve())
        and matcher.is_file() and actual_matcher.get('sha256')==hashlib.sha256(matcher.read_bytes()).hexdigest()
        and transport.get('payload_file')==str(path.resolve())
        and transport.get('argument_index')==index-start
        and transport.get('argument_bytes')==len(original.encode())
        and transport.get('argument_sha256')==hashlib.sha256(original.encode()).hexdigest()
        and transport.get('term_sha256')==[hashlib.sha256(term.encode()).hexdigest()for term in terms]
        and transport.get('wire_argv_sha256')==argv_fingerprint(wire)
        and transport.get('logical_argv_sha256')==argv_fingerprint(logical)
        and transport.get('chunks')==[{'bytes':len(chunk),'sha256':hashlib.sha256(chunk).hexdigest()}for chunk in chunks]
        and stats.get('calls',0)>0 and stats.get('matched',0)>0)


def classify(record, stdout, stderr, test_result=None):
    """Corroborate the worker's completed PHPUnit result with its process and Pest recap."""
    if record.get('state')!='finished':
        return 'incomplete'
    result=record.get('result')
    if result=='timeout':
        return 'timeout'
    if result=='uncovered':
        return 'uncovered'
    if (not record.get('applied_readback') or not record.get('diff_nonempty')
            or not record.get('selected_filters') or record.get('signaled') or stderr.strip()
            or record.get('child_diagnostics_seen')):
        return 'uncertain'
    text=ANSI.sub('',stdout)
    if INVALID_OUTPUT.search(text):
        return 'uncertain'
    summaries = re.findall(r'^\s*Tests:[ \t]*([^\n]+)', text, re.M)
    durations = re.findall(r'^\s*Duration:[ \t]*[0-9]+(?:\.[0-9]+)?s[ \t]*$', text, re.M)
    if len(summaries) != 1 or len(durations) != 1 or not isinstance(test_result, dict):
        return 'uncertain'
    recap = re.fullmatch(r'([0-9]+ (?:passed|failed|pending)(?:, [0-9]+ (?:passed|failed|pending))*) '
                         r'\(([0-9]+) assertions?\)[ \t]*', summaries[0])
    if recap is None:
        return 'uncertain'
    counts = {}
    for term in recap[1].split(', '):
        count, status = term.split()
        if status in counts:
            return 'uncertain'
        counts[status] = int(count)

    fields = ('tests', 'run', 'assertions', 'failures', 'assertion_failures', 'errors', 'phpunit_exit')
    if any(type(test_result.get(field)) is not int or test_result[field] < 0 for field in fields):
        return 'uncertain'
    failed = counts.get('failed', 0)
    pending = counts.get('pending', 0)
    ran = counts.get('passed', 0) + failed
    exit_code = record.get('exit_code')
    if (test_result.get('issues') is not False or not ran
            or test_result['tests'] != ran + pending or test_result['run'] != ran
            or test_result['assertions'] != int(recap[2]) or test_result['phpunit_exit'] != exit_code
            or test_result['failures'] + test_result['errors'] != failed
            or test_result['assertion_failures'] > test_result['failures']
            or (pending and '--bail' not in record.get('argv', []))):
        return 'uncertain'
    failed_header = re.search(r'^\s*FAILED\s+\S', text, re.M) is not None
    if failed and failed_header and result == 'tested':
        if test_result['errors'] and exit_code == 2:
            return 'active_error'
        if exit_code == 1 and failed == test_result['assertion_failures']:
            # A contradictory rendered error vetoes an otherwise qualifying result.
            assertion_names = {'AssertionFailedError', 'ExpectationFailedException'}
            if any(match.group(0).split()[-1].split('\\')[-1] not in assertion_names
                   for match in ACTIVE_ERROR.finditer(text)):
                return 'uncertain'
            return 'killed'
    if result == 'untested' and exit_code == 0 and not (failed or failed_header or pending):
        return 'survived'
    return 'uncertain'


def conservative_score(results,minimum=None):
    from mutation_policy import measurement
    counts=Counter(results)
    stats=measurement(counts)
    all_killed=stats['measurement_complete'] and stats['killed']==stats['total']
    return {**stats, 'counts':dict(sorted(counts.items())), 'non_kill_credit':0,
            'qualification_status':'MEASUREMENT_INCOMPLETE' if not stats['measurement_complete'] else
                                  'MEASURED' if all_killed else 'REVIEW_REQUIRED',
            'score':stats['score_percent'],'informational_reference_percent':minimum or None}


def prepare_observed_command(command,environment,source,session):
    from mutation_resources import prepare_mutation_command,MutationResourceError
    source=Path(source).resolve()
    for relative,expected in EXTRA_IDENTITIES.items():
        if hashlib.sha256((source/relative).read_bytes()).hexdigest()!=expected:
            raise MutationResourceError('Unqualified mutation observation dependency: '+relative)
    argv,env=prepare_mutation_command(command,environment,source,session)
    work=Path(session)/'mutation-resources'
    path=work/'MutationTest.php'
    original=path.read_text()
    replacements={
        '        $filters = [];':'        \\Stdnum\\Tests\\Integration\\MutationObservation::register($this);\n        $filters = [];',
        '            $this->updateResult(MutationTestResult::Uncovered);':'            $this->updateResult(MutationTestResult::Uncovered);\n            \\Stdnum\\Tests\\Integration\\MutationObservation::uncovered($this);',
        '        $process->start(\\Stdnum\\Tests\\Integration\\MutationOutputCapture::callback($process));':'        $process->start(\\Stdnum\\Tests\\Integration\\MutationObservation::callback($this, $process, $filters));',
        '            $this->finish = microtime(true);':'            $this->finish = microtime(true);\n            \\Stdnum\\Tests\\Integration\\MutationObservation::finished($this, $this->process);',
        '        $this->finish = microtime(true);\n\n        return true;':'        $this->finish = microtime(true);\n        \\Stdnum\\Tests\\Integration\\MutationObservation::finished($this, $this->process);\n\n        return true;',
    }
    patched=original
    for needle,replacement in replacements.items():
        expected=2 if needle=='            $this->finish = microtime(true);' else 1
        if patched.count(needle)!=expected:
            raise MutationResourceError('Qualified observation hook count differs: '+needle)
        patched=patched.replace(needle,replacement)
    path.write_text(patched)
    assert path.read_text()==patched
    observations=work/'observations'
    observations.mkdir(mode=0o700)
    (observations/'sources').mkdir(mode=0o700)
    helper=Path(__file__).with_suffix('.php').resolve()
    literal=lambda value:"'"+str(value).replace('\\','\\\\').replace("'","\\'")+"'"
    bootstrap=work/'bootstrap.php'
    bootstrap.write_text(bootstrap.read_text()+ "\nif (getenv('PEST_MUTATION_TESTING') === false) {\nrequire "+literal(helper)+";\nregister_shutdown_function([\\Stdnum\\Tests\\Integration\\MutationObservation::class, 'suiteFinished']);\n}\n")
    env['STDNUM_MUTATION_OBSERVATIONS']=str(observations)
    identity_path=work/'identity.json'
    identity=json.loads(identity_path.read_text())
    identity.update(observer_dependency_sha256=EXTRA_IDENTITIES,observer_sha256=hashlib.sha256(helper.read_bytes()).hexdigest(),
                    bounded_private_base_sha256=hashlib.sha256(original.encode()).hexdigest(),
                    observed_private_sha256=hashlib.sha256(patched.encode()).hexdigest(),
                    parent_selectors_workers_timeouts_thresholds_unchanged=True,
                    child_cli_repairs=["--processes", "--min", "explicit_parent_php"])
    identity_path.write_text(json.dumps(identity,indent=2)+'\n')
    return argv,env


def summarize_observations(session,minimum,paired=None):
    observation=Path(session)/'mutation-resources/observations'
    identity_path = observation.parent/'identity.json'
    identity = json.loads(identity_path.read_bytes()) if identity_path.is_file() else {}
    inventory=json.loads((observation/'inventory.json').read_text())['inventory']
    parent=json.loads((Path(session)/'mutation-resources/parent-runtime.json').read_text())
    if not isinstance(inventory,dict):
        raise RuntimeError('Mutation inventory is incomplete')
    spool = 'render_spool' in identity
    states = {}
    occurrence_proof = None
    if identity.get('occurrence_capture'):
        from mutation_occurrence_evidence import read_proof, check_record
        resource = observation.parent
        source = Path(json.loads((Path(session)/'.verification-host.json').read_bytes())['source_root'])
        selection = json.loads((resource/'generation-selection.json').read_bytes())
        occurrence_proof = read_proof(selection,identity,Path(session),selection['binding'],source)
        generated_rows = {row[0]:row for row in selection['population']}
        if set(inventory) != set(generated_rows):
            raise RuntimeError('Observed native occurrences differ from generated population')
    if spool:
        from mutation_render_spool import population, reopen, terminal
        from mutation_generation import verify_generation_cache
        resource = observation.parent
        verify_generation_cache(resource)
        selection = json.loads((resource/'generation-selection.json').read_bytes())
        source = Path(json.loads((Path(session)/'.verification-host.json').read_bytes())['source_root'])
        population(source, resource, selection['population'], selection)
        spool_geometry = {row[0]:row for row in selection['population']}
        if set(spool_geometry) != set(inventory):
            raise RuntimeError('Stock suite inventory differs from generated native population')
    rows=[]
    unverified=[]
    for identifier,generated in sorted(inventory.items()):
        folder=observation/identifier
        path=folder/'record.json'
        if not path.is_file():
            rows.append({'id':identifier,'category':'incomplete',**generated})
            continue
        record=json.loads(path.read_text())
        if record['id']!=identifier or record['file']!=generated['file'] or record.get('result')!=generated['result']:
            raise RuntimeError('Mutation process identity/result differs from complete suite inventory')
        if occurrence_proof is not None:
            if generated_rows[identifier] != [identifier,str(Path(record['file']).relative_to(source)),
                    record['mutator'],record['original_sha256'],record['modified_sha256'],record['start_line'],record['end_line']]:
                raise RuntimeError('Observed source material differs from native occurrence generation')
            if record.get('result') != 'uncovered' and record.get('mutation_environment',{}).get('STDNUM_MUTATION_CHILD_ID') != identifier:
                raise RuntimeError('Worker did not receive its distinct observer identity')
            check_record(record,identifier,occurrence_proof['occurrences'],occurrence_proof)
        streams={}
        for stream in ['stdout','stderr']:
            file=folder/(stream+'.log')
            raw=file.read_bytes() if file.exists() else b''
            if len(raw)!=record[stream+'_bytes'] or len(raw)>1048576:
                raise RuntimeError('Mutation output is missing, truncated or over budget')
            streams[stream]=raw.decode('utf-8',errors='replace')
        if spool:
            states[identifier] = {'state':record['state']}
            with reopen(source, resource, spool_geometry[identifier], record):
                pass  # Physical readback verifies both released render and observer mirror.
        for kind in (['original'] if spool else ['original','modified']):
            digest=record[kind+'_sha256']
            file=observation/'sources'/(digest+'.php')
            if not file.is_file() or hashlib.sha256(file.read_bytes()).hexdigest()!=digest:
                raise RuntimeError('Actual mutation source snapshot is missing or changed')
        proof = {}
        if record.get('result')!='uncovered':
            selected=record.get('mutation_environment',{})
            record['applied_readback']=(record.get('applied_readback') is True
                and record['original_sha256']!=record['modified_sha256']
                and selected.get('PEST_MUTATION_TESTING')==record['file']
                and selected.get('PEST_MUTATION_FILE')==record['modified_source_path'])
            proof_path=Path(session)/'mutation-resources/child-proofs'/(identifier+'.json')
            proof=json.loads(proof_path.read_text()) if proof_path.is_file() else {}
            proof_verified=bool(proof.get('id') == identifier and proof.get('finished') and proof.get('target_included')
                and proof.get('php_binary')==parent['binary']
                and proof.get('php_binary_sha256')==parent['binary_sha256']
                and proof.get('php_version')==parent['runtime'][0]
                and proof.get('ini_files_sha256')==parent['ini_files_sha256']
                and proof.get('target')==str(Path(record['file']).resolve())
                and proof.get('target_sha256_at_entry')==record['original_sha256']
                and proof.get('override_sha256_at_entry')==record['modified_sha256']
                and proof.get('effective_source_sha256_at_exit')==record['modified_sha256']
                and proof.get('wrapper_target')==str(Path(record['file']).resolve())
                and proof.get('wrapper_override')==str(Path(record['modified_source_path']).resolve()))
            proof_verified=proof_verified and verify_filter_transport(record,proof,session) and verify_child_printer(record,proof,identity)
            proof_verified=proof_verified and verify_child_result_cache(record,proof,identity)
            proof_verified=proof_verified and verify_child_order(record,proof,identity)
            record['applied_readback']=record['applied_readback'] and proof_verified
            record['child_proof_verified']=proof_verified
            record['child_diagnostics_seen']=bool(proof.get('diagnostics',{}).get('count')
                or (proof.get('last_error') or {}).get('type') in [2,8,32,128,512,1024,2048,8192,16384])
            capture=record.get('capture',{})
            if capture.get('failed') or any(capture.get(stream,{}).get('bytes')!=record[stream+'_bytes'] for stream in ['stdout','stderr']):
                raise RuntimeError('Mutation callback counters are incomplete or over budget')
        category=classify(record, streams['stdout'], streams['stderr'], proof.get('test_result'))
        row={**generated,'id':identifier,'category':category,'start_line':record['start_line'],'end_line':record['end_line'],
                     'original_sha256':record['original_sha256'],'modified_sha256':record['modified_sha256'],
                     'receipt_sha256':hashlib.sha256(path.read_bytes()).hexdigest(),
                     'exit_code':record.get('exit_code'),'child_proof_verified':record.get('child_proof_verified',False),'selected_filters':record.get('selected_filters',[])}
        # A terminal classification may have zero credit while its source/worker evidence is still missing.
        # Use the existing independent receiver for the exceptional early-exit/timeout/uncovered forms.
        if category!='incomplete' and (not row['child_proof_verified'] or category=='timeout'):
            if category=='killed':
                raise RuntimeError('An assertion kill lacks its completed child proof')
            from mutation_evidence import verified_observation
            try:
                source=Path(json.loads((Path(session)/'.verification-host.json').read_bytes())['source_root'])
                geometry=[identifier,str(Path(record['file']).relative_to(source)),record['mutator'],
                          record['original_sha256'],record['modified_sha256'],record['start_line'],record['end_line']]
                terminal=verified_observation(source,Path(session),identifier,geometry,json.loads(path.read_bytes()),parent,record.get('timeout'))
                if terminal['category'] not in (category,'warning_or_diagnostic'):
                    raise ValueError('Independent zero outcome differs')
            except (OSError,KeyError,TypeError,ValueError,RuntimeError) as exc:
                unverified.append(identifier)
                row['measurement_issue']=str(exc)
        if category!='killed':
            from mutation_policy import compact_observation
            row['measurement_evidence']=compact_observation(record,folder,proof)
        if category=='active_error' and paired is not None and identifier in paired:
            row['active_error_reproduced']=paired[identifier]['qualified']
        rows.append(row)
    if spool:
        terminal(source, resource, states, len(states)==len(inventory))
    registered={path.name for path in observation.iterdir() if path.is_dir() and path.name!='sources'}
    if registered-set(inventory):
        raise RuntimeError('Observed mutant is missing from the generated suite inventory')
    result=conservative_score([row['category'] for row in rows],minimum)
    if occurrence_proof is not None:
        result['occurrence_proof']=occurrence_proof
    result['unverified_measurements']=unverified
    if unverified:
        result.update(measurement_complete=False,qualification_status='MEASUREMENT_INCOMPLETE',score=None,score_percent=None)
    result['mutants']=rows
    result['uncertain_or_incomplete_credit']=0
    (Path(session)/'conservative-result.json').write_text(json.dumps(result,indent=2)+'\n')
    return result



def pair_active_errors(session,source,environment,result,checked_run):
    """Replay only existing active-error selections, never a new full campaign.

    No native timeout/provider/bootstrap/warning/no-test/incomplete case enters
    this cohort. Read both actual source snapshots; retain all three executions.
    Original and restored must be complete GREEN; modified must reproduce the
    completed selected-test error with the mutated subject in its actual trace.
    """
    session=Path(session)
    observation=session/'mutation-resources/observations'
    output=session/'active-error-cohort'
    output.mkdir(mode=0o700,exist_ok=False)
    selected=[row for row in result['mutants'] if row['category']=='active_error']

    def replay(row):
        identifier=row['id']
        record=json.loads((observation/identifier/'record.json').read_text())
        folder=output/identifier
        folder.mkdir(mode=0o700)
        argv=record.get('argv')
        assert isinstance(argv,list) and argv and all(isinstance(part,str) for part in argv), 'Actual child argv is unavailable'
        original=observation/'sources'/(record['original_sha256']+'.php')
        modified=observation/'sources'/(record['modified_sha256']+'.php')
        assert original.read_bytes()!=modified.read_bytes()
        assert hashlib.sha256(original.read_bytes()).hexdigest()==record['original_sha256']
        assert hashlib.sha256(modified.read_bytes()).hexdigest()==record['modified_sha256']
        observations=[]
        for name,path in [('original',original),('modified',modified),('restored',original)]:
            env=dict(environment)
            env.update({key:str(value) for key,value in record['mutation_environment'].items()})
            env['PEST_MUTATION_FILE']=str(path)
            proofs=folder/(name+'-child-proofs');proofs.mkdir(mode=0o700)
            env['STDNUM_MUTATION_CHILD_PROOFS']=str(proofs)
            env['STDNUM_VERIFY_MAX_OUTPUT_BYTES']=str(1048576)
            log=folder/(name+'.log')
            try:
                timeout=record.get('timeout')
                assert isinstance(timeout,(int,float)) and timeout>0, 'Actual native timeout is unavailable'
                checked_run(['timeout','--signal=TERM','--kill-after=1s',str(timeout),*argv],source,env,log,stderr_log=folder/(name+'.stderr.log'))
            except RuntimeError:
                # Expected RED still needs a complete bounded process report.
                pass
            status=json.loads(log.with_suffix(log.suffix+'.status.json').read_text())
            if status['resource_failure'] or status['truncated']:
                raise RuntimeError('Paired mutation output is resource-aborted or truncated')
            text=log.read_text()
            probe={**record,'exit_code':status['exit'],'result':'untested' if status['exit']==0 else 'tested'}
            stderr=(folder/(name+'.stderr.log')).read_text()
            proof=json.loads((proofs/(identifier+'.json')).read_text())
            probe['child_diagnostics_seen']=bool(proof.get('diagnostics',{}).get('count')
                or (proof.get('last_error') or {}).get('type') in [2,8,32,128,512,1024,2048,8192,16384])
            category=classify(probe, text, stderr, proof.get('test_result'))
            parent=json.loads((session/'mutation-resources/parent-runtime.json').read_text())
            proof_verified=bool(proof.get('id') == identifier and proof.get('finished') and proof.get('target_included')
                and proof.get('php_binary')==parent['binary']
                and proof.get('php_binary_sha256')==parent['binary_sha256']
                and proof.get('php_version')==parent['runtime'][0]
                and proof.get('ini_files_sha256')==parent['ini_files_sha256']
                and proof.get('target_sha256_at_entry')==record['original_sha256']
                and proof.get('override_sha256_at_entry')==hashlib.sha256(path.read_bytes()).hexdigest()
                and proof.get('effective_source_sha256_at_exit')==proof.get('override_sha256_at_entry')
                and proof.get('wrapper_target')==str(Path(record['file']).resolve())
                and proof.get('wrapper_override')==str(path.resolve()))
            if not proof_verified: category='uncertain'
            actual_subject=str(Path(record['file']).relative_to(source))
            trace_subject=actual_subject in ANSI.sub('',text)
            observations.append({'phase':name,'process':status,'category':category,'mutated_subject_in_trace':trace_subject,
                                 'override_sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'actual_child_proof_verified':proof_verified,'native_timeout_preserved':record['timeout']})
        qualified=(observations[0]['category']=='survived' and observations[1]['category']=='active_error'
                   and observations[1]['mutated_subject_in_trace'] and observations[2]['category']=='survived')
        summary={'id':identifier,'qualified':qualified,'argv':argv,'selected_filters':record['selected_filters'],
                 'original_sha256':record['original_sha256'],'modified_sha256':record['modified_sha256'],
                 'actual_source_readback':True,'executions':observations}
        (folder/'result.json').write_text(json.dumps(summary,indent=2)+'\n')
        return identifier,summary

    with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
        paired=dict(pool.map(replay,selected))
    (output/'result.json').write_text(json.dumps(paired,indent=2)+'\n')
    return paired


def main():
    from mutation_diagnostic import bind_attempt, record_failure, write_incomplete_summary
    from verification_storage import Workspace,checked_run,digest,signature,source_identity
    from mutation_resources import check_mutation_resources,validate_runtime
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php',default='php8.4')
    parser.add_argument('--source',type=Path,default=Path(__file__).resolve().parents[2])
    parser.add_argument('--work-dir',type=Path,required=True)
    parser.add_argument('--scheduled-shard',type=int,choices=[1, 2])
    parser.add_argument('--minimum',type=int,help='Historical comparison percentage for the report')
    parser.add_argument('--pair-active-errors',action='store_true',help='Diagnose selected-test errors with original/mutated/restored replay when individually investigating their cause')
    parser.add_argument('pest_arguments',nargs=argparse.REMAINDER)
    args=parser.parse_args()
    source=args.source.resolve()
    flags=args.pest_arguments[1:] if args.pest_arguments[:1]==['--'] else args.pest_arguments
    php=shutil.which(args.php)
    if php is None or '--mutate' not in flags:
        parser.error('Use an available PHP binary and pass the existing --mutate arguments after --')
    workspace=Workspace(source,args.work_dir)
    try:
        before=signature(source_identity(source));lock=digest(source/'composer.lock')
        bind_attempt(workspace, before, lock)
        command=[str(Path(php).resolve()),str(source/'vendor/bin/pest'),*flags]
        argv,env=prepare_observed_command(command,workspace.environment(),source,workspace.work)
        if args.scheduled_shard is not None:
            from mutation_generation import attach_scheduled_measurement
            attach_scheduled_measurement(command,env,source,workspace.work,args.scheduled_shard)
        try:
            checked_run(argv,source,env,workspace.work/'mutation.log')
        finally:
            check_mutation_resources(workspace.work)
        validate_runtime(source)
        if signature(source_identity(source))!=before or digest(source/'composer.lock')!=lock:
            raise RuntimeError('Source or dependency lock changed during mutation observation')
        result=summarize_observations(workspace.work,args.minimum)
        if args.pair_active_errors and result['counts'].get('active_error'):
            paired=pair_active_errors(workspace.work,source,env,result,checked_run)
            result=summarize_observations(workspace.work,args.minimum,paired)
        summary={key:value for key,value in result.items() if key!='mutants'}
        summary.update(kind='conservative-native-mutation',source_identity=before,lock_sha256=lock,
                       command=command,vendor_modified=False,raw_ephemeral=True)
        if not result['measurement_complete']:
            write_incomplete_summary(workspace.work, result)
            raise RuntimeError('Incomplete native mutation measurement: '+json.dumps(summary))
        workspace.state.pop('head', None)
        workspace.complete_external(summary,source/'composer.lock')
        print(json.dumps(summary))
    except Exception as error:
        record_failure(workspace, error)
        print('Mutation observation unqualified: '+str(error),file=sys.stderr)
        return 1
    finally:
        workspace.close()
    return 0


if __name__=='__main__':
    raise SystemExit(main())
