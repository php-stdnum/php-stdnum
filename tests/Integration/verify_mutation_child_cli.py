#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Actual selected-child controls using a freshly generated mutation observation.

Regenerate the observed session with mutation_observation.py, then select an ID
whose recorded source change causes an assertion failure. Read both source arms
and the actual captured argv/filters; do not reconstruct a filter by hand.
No full suite/mutation campaign or repository source modification occurs here.
"""
import argparse
import difflib
import hashlib
import json
import os
from pathlib import Path
import sys


def main():
    from verification_storage import Workspace,checked_run,digest
    from mutation_observation import prepare_observed_command,classify,ANSI
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source',type=Path,required=True)
    parser.add_argument('--observed-session',type=Path,required=True)
    parser.add_argument('--id',required=True)
    parser.add_argument('--out',type=Path,required=True)
    parser.add_argument('--php',default='/usr/bin/php8.4')
    parser.add_argument('--compact-from',type=Path,help='Reuse completed verbose controls and compare the three compact source arms')
    args=parser.parse_args()
    source=args.source.resolve()
    captured=args.observed_session.resolve()/'mutation-resources/observations'
    row=json.loads((captured/args.id/'record.json').read_text())
    assert row['id']==args.id and row['diff_nonempty'] and row['applied_readback']
    original=(captured/'sources'/(row['original_sha256']+'.php')).read_bytes()
    modified=(captured/'sources'/(row['modified_sha256']+'.php')).read_bytes()
    assert hashlib.sha256(original).hexdigest()==row['original_sha256']==digest(row['file'])
    assert hashlib.sha256(modified).hexdigest()==row['modified_sha256'] and original!=modified
    workspace=Workspace(source,args.out,max_output_bytes=1048576)
    try:
        _,environment=prepare_observed_command([args.php,str(source/'vendor/bin/pest'),'--mutate','--parallel','--processes=8','--everything','--covered-only','--path='+row['file'],'--min=88'],workspace.env,source,workspace.work)
        for name,data in [('original',original),('modified',modified),('equivalent',original+b'\n// Mutation observer control: an inert comment.\n')]:
            (workspace.work/(name+'.php')).write_bytes(data)
        # Run the same committed PHP argument repair used by the private Pest hook.
        code='require $argv[1]; echo json_encode(Stdnum\\Tests\\Integration\\MutationChildInvocation::arguments(PHP_BINARY,json_decode($argv[2],true,512,JSON_THROW_ON_ERROR)),JSON_THROW_ON_ERROR);'
        retained=row['argv'][row['argv'].index(str(source/'vendor/bin/pest')):]
        output=checked_run([args.php,'-r',code,str(source/'tests/Integration/mutation_child_invocation.php'),json.dumps(retained)],source,environment,workspace.work/'repaired-argv.log')
        argv=json.loads(output)
        assert argv[0]==args.php and argv[-1]==row['argv'][-1] and argv[-2]==row['argv'][-2]
        assert not any(arg.startswith('--processes') or arg.startswith('--min') for arg in argv)
        parent=json.loads((workspace.work/'mutation-resources/parent-runtime.json').read_text())
        prior=json.loads(args.compact_from.read_text()) if args.compact_from else None
        if prior is not None:
            assert prior['status']=='PASS' and prior['actual_source_readback']
        records=[]
        phases=([('original','original'),('known-mutant','modified'),('restored','original')] if prior is not None else
                [('original','original'),('known-mutant','modified'),('restored','original'),('equivalent','equivalent'),('broken-cli','original'),('no-tests','original')])
        for phase,body in phases:
            env=dict(environment)
            env.update({key:str(value) for key,value in row['mutation_environment'].items()})
            env['STDNUM_MUTATION_CHILD_ID']=args.id
            env['PEST_MUTATION_FILE']=str(workspace.work/(body+'.php'))
            proofs=workspace.work/(phase+'-child-proofs');proofs.mkdir(mode=0o700)
            env['STDNUM_MUTATION_CHILD_PROOFS']=str(proofs)
            command=list(argv)
            if prior is not None:
                command.insert(command.index(str(source/'vendor/bin/pest'))+1,'--compact')
            if phase=='broken-cli':
                index=command.index(str(source/'vendor/bin/pest'))
                command.insert(index+1,'--processes=8')
            if phase=='no-tests':
                command=[arg if not arg.startswith('--filter=') else '--filter=RF_OBSERVER_NO_SUCH_TEST_98371' for arg in command]
            log=workspace.work/(phase+'.log')
            error=workspace.work/(phase+'.stderr.log')
            try:checked_run(['timeout','--signal=TERM','--kill-after=1s',str(row['timeout']),*command],source,env,log,stderr_log=error)
            except RuntimeError:pass
            status=json.loads(log.with_suffix('.log.status.json').read_text())
            assert not status['truncated'] and status['resource_failure'] is None
            actual,stderr=log.read_text(),error.read_text()
            proof=json.loads((proofs/(args.id+'.json')).read_text())
            assert proof['finished'] and proof['php_binary']==parent['binary'] and proof['php_version']==parent['runtime'][0]
            assert proof['php_binary_sha256']==parent['binary_sha256'] and proof['ini_files_sha256']==parent['ini_files_sha256']
            assert proof['target_sha256_at_entry']==row['original_sha256']
            assert proof['override_sha256_at_entry']==digest(workspace.work/(body+'.php'))
            if phase not in ['broken-cli','no-tests']:
                assert proof['target_included'] and proof['effective_source_sha256_at_exit']==proof['override_sha256_at_entry']
            probe={**row,'argv':command,'state':'finished','exit_code':status['exit'],'signaled':False,
                   'result':'untested' if status['exit']==0 else 'tested','applied_readback':True,
                   'child_diagnostics_seen':bool(proof.get('diagnostics',{}).get('count'))}
            category=classify(probe, actual, stderr, proof.get('test_result'))
            expected={'original':'survived','known-mutant':'killed','restored':'survived','equivalent':'survived','broken-cli':'uncertain','no-tests':'uncertain'}[phase]
            assert category==expected, (phase,category,expected,ANSI.sub('',actual)[-1600:],stderr)
            if phase=='known-mutant':assert 'Failed asserting' in ANSI.sub('',actual)
            if phase=='broken-cli':assert 'Unknown option "--processes"' in ANSI.sub('',actual)
            if phase=='no-tests':assert 'No tests' in ANSI.sub('',actual)
            import re
            summary_line=re.search(r'^\s*Tests:\s*([^\n]+)',ANSI.sub('',actual),re.M)
            counts=dict((name,int(count)) for count,name in re.findall(r'(\d+)\s+(failed|passed|pending|assertions)',summary_line[1])) if summary_line else {}
            if prior is not None:
                previous=next(record for record in prior['records'] if record['phase']==phase)
                oldlog=args.compact_from.parent/(phase+'.log')
                previous_text=ANSI.sub('',oldlog.read_text())
                previous_line=re.search(r'^\s*Tests:\s*([^\n]+)',previous_text,re.M)
                previous_counts=dict((name,int(count)) for count,name in re.findall(r'(\d+)\s+(failed|passed|pending|assertions)',previous_line[1]))
                assert counts==previous_counts, ('Compact changed executed behavioral population',phase,counts,previous_counts)
                assert previous['child_proof']['target_sha256_at_entry']==row['original_sha256']
            records.append({'phase':phase,'counts':counts,'classification':category,'expected':expected,'process':status,'child_proof':proof,
                            'actual_argv':command,'selected_filters':row['selected_filters'],'source_sha256':proof['override_sha256_at_entry'],
                            'native_credit':False})
        assert digest(row['file'])==row['original_sha256']
        summary={'status':'PASS','controls':len(phases),'compact_population_matches_verbose':prior is not None,'native_credit':False,'actual_source_readback':True,'actual_runtime_proven':True,
                 'same_recorded_filter_for_three_source_arms':True,'original_mutated_restored':[0,1,0],
                 'equivalent_control':'actual different source bytes, same completed selected-test GREEN',
                 'broken_cli_and_no_tests_credit':0,'records':records}
        (workspace.work/'qualification.json').write_text(json.dumps(summary,indent=2)+'\n')
        workspace.complete_external({key:value for key,value in summary.items() if key!='records'},source/'composer.lock')
        print(json.dumps({key:value for key,value in summary.items() if key!='records'}))
    finally:workspace.close()


if __name__=='__main__':
    sys.dont_write_bytecode=True
    main()
