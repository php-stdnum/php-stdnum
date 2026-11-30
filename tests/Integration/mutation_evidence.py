# SPDX-License-Identifier: MIT
"""Verify native mutation source, child selection, outcome and observed process evidence."""
import gzip
import hashlib
import json
from pathlib import Path
import re
import struct

POSITIVE = 'killed'

ZERO = ('survived','active_error','warning_or_diagnostic','uncertain','timeout','uncovered')

HEX = re.compile('[0-9a-f]{64}\\Z')


def check(condition, reason):
    if not condition:
        raise ValueError(reason)


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def canonical(value):
    return json.dumps(value, sort_keys=True, ensure_ascii=False, separators=(',', ':'), allow_nan=False).encode('utf8')


def unique(items):
    result = {}
    for key, value in items:
        check(key not in result, f'Duplicate JSON key {key}')
        result[key] = value
    return result


def read(path, limit=256*1024**2):
    check(path == path.resolve() and path.is_file() and not path.is_symlink(), 'Indirect or missing file ' + str(path))
    op = gzip.open if path.name.endswith('.gz') else open
    with op(path,'rb') as stream:
        raw = stream.read(limit+1)
    check(len(raw)<=limit, 'Evidence exceeds bounded readback')
    return json.loads(raw,object_pairs_hook=unique)


def digest(path):
    check(path.is_file() and path==path.resolve(), 'Missing physical file '+str(path))
    with path.open('rb') as stream:
        return hashlib.file_digest(stream,'sha256').hexdigest()


def filters(values):
    check(isinstance(values,list) and all(isinstance(s,str) and s for s in values), 'Malformed native selected filters')
    terms=sorted(s.encode('utf8') for s in values)
    check(len(terms)==len(set(terms)), 'Duplicate native selected filter')
    h=hashlib.sha256()
    for term in terms:
        h.update(struct.pack('>I',len(term)));h.update(term)
    return [len(terms),h.hexdigest()]


def filter_pair(pair):
    return isinstance(pair,list) and len(pair)==2 and type(pair[0]) is int and pair[0]>=0 and isinstance(pair[1],str) and HEX.fullmatch(pair[1])


def closed(category,record_sha,composite,pair,child,classification):
    return {'category':category,'receipt_sha256':record_sha,'composite_sha256':composite,'filters_sha256':pair[1],'filter_count':pair[0],
            'child_sha256':child,'classification':classification}


def verify_closed_row(row):
    cat=row['category']
    check(cat in (POSITIVE,*ZERO) and HEX.fullmatch(row['receipt_sha256']) and HEX.fullmatch(row['composite_sha256']) and
          (row['child_sha256'] is None or HEX.fullmatch(row['child_sha256'])) and filter_pair([row['filter_count'],row['filters_sha256']]),'Unverified completed receipt')
    if cat==POSITIVE:
        ev=row['classification']
        check(row['filter_count']>0 and row['child_sha256'] and ev['completed_proof'] is True and type(ev['assertion_failures']) is int and
              ev['assertion_failures']>0 and ev['errors']==0 and ev['issues'] is False,'No completed assertion event')


def pretest_zero(work,rec,proof,runtime,identity):
    """Confirm intended filters even when fixture discovery died before the matcher ran."""
    from accept_mutation_observations import proof_valid
    from mutation_observation import argv_fingerprint,verify_child_printer
    if (not proof_valid(proof,rec,rec['modified_sha256'],runtime) or not verify_child_printer(rec,proof,identity)
            or proof.get('test_result') is not None or rec['exit_code'] not in (1,2) or rec['signaled']):
        return False
    t=proof.get('filter_transport') or {};key=t.get('payload_sha256');terms=rec['selected_filters']
    if not isinstance(key,str) or not HEX.fullmatch(key) or proof.get('filter_predicate',{}).get(key)!={'calls':0,'matched':0}:return False
    path=work/'mutation-resources/filters'/(key+'.json')
    original='--filter="'+'|'.join(terms)+'"';marker='--filter="STDNUM_MUTATION_FILTER_'+key+'"'
    argv=rec['argv'];pest=[i for i,val in enumerate(argv) if val.endswith('/vendor/bin/pest')]
    if len(pest)!=1 or argv.count(marker)!=1:return False
    first=pest[0];wire=argv[first:];logical=wire.copy()
    if marker not in wire:return False
    pos=wire.index(marker);logical[pos]=original;payload=read(path,8*1024**2)
    return (digest(path)==key and payload.get('kind')=='native-pest-or-v1' and payload.get('patterns')==terms and payload.get('argument')==original
            and t.get('payload_file')==str(path) and t.get('argument_index')==pos and t.get('argument_bytes')==len(original.encode())
            and t.get('argument_sha256')==sha(original.encode()) and t.get('wire_argv_sha256')==argv_fingerprint(wire)
            and t.get('logical_argv_sha256')==argv_fingerprint(logical) and t.get('term_sha256')==[sha(x.encode()) for x in terms]
            and all(proof.get(k,{})=={'path':str(work/'mutation-resources'/name),'sha256':digest(work/'mutation-resources'/name)}
                    for k,name in [('filter_matcher','NameFilterIterator.php'),('filter_bootstrapper','BootOverrides.php')]))


def redeclaration_zero(source,work,rec,proof,runtime,identity):
    """Verify the autoloaded helper's fatal second declaration. This path supplies zero assertion credit."""
    from accept_mutation_observations import proof_valid
    from mutation_observation import ANSI, verify_child_printer, verify_filter_transport

    relative='src/Support/functions.php'
    target=source/relative
    if (rec.get('file')!=str(target) or rec.get('state')!='finished' or rec.get('result')!='tested'
            or rec.get('exit_code')!=1 or rec.get('signaled') is not False or rec.get('term_signal') is not None
            or proof.get('finished') is not True or not proof_valid(proof,rec,rec['modified_sha256'],runtime)
            or not verify_child_printer(rec,proof,identity) or not verify_filter_transport(rec,proof,work)
            or 'test_result' not in proof or proof['test_result'] is not None
            or 'result_cache' not in proof or proof['result_cache'] is not None
            or identity.get('child_result_cache')!='disabled' or rec.get('result_cache_disabled_required') is not True
            or proof.get('diagnostics')!={'count':0,'first':[]}):
        return False
    argv=rec['argv']
    terms=rec['selected_filters']
    expected_filter='--filter="'+'|'.join(terms)+'"'
    if (not terms or proof.get('filter_transport') is not None
            or [a for a in argv if a.startswith('--filter')]!=[expected_filter]
            or [a for a in argv if a in ('--cache-result','--do-not-cache-result')]!=['--cache-result','--do-not-cache-result']):
        return False
    error=proof.get('last_error')
    if (not isinstance(error,dict) or set(error)!={'type','file','line'} or type(error['type']) is not int
            or error['type']!=1 or error['file']!=str(target) or type(error['line']) is not int or error['line']<=0):
        return False

    folder=work/'mutation-resources/observations'/rec['id']
    cap=identity.get('output_limit_per_child_stream')
    if type(cap) is not int or not 0<cap<=1048576 or rec.get('capture',{}).get('failed') is not False:
        return False
    for stream in ('stdout','stderr'):
        p=folder/(stream+'.log')
        n=rec.get(stream+'_bytes')
        if (type(n) is not int or not 0<=n<=cap or (stream=='stderr' and n!=0)
                or rec['capture'].get(stream,{}).get('bytes')!=n or p.is_symlink() or (p.stat().st_size if p.exists() else 0)!=n):
            return False
    if rec['stdout_bytes']==0:
        return False

    # The wrapped Pest native child can abort before PHPUnit emits its result/cache events.
    # Verify the exact PHP fatal, both declaration sites and the complete Collision excerpt.
    # The only preceding compact output allowed is successful progress.
    output=ANSI.sub('',(folder/'stdout.log').read_text())
    match=re.fullmatch(r'\s*[.\s]*Pest\\Exceptions\\FatalException\s+Cannot redeclare function Stdnum\\Support\\modDecimalString\(\) '
                       r'\(previously declared in '+re.escape(str(target))+r':([1-9][0-9]*)\)\s+at '+re.escape(relative)
                       +r':([1-9][0-9]*)[ \t]*\n(.*)',output,flags=re.S)
    if not match or int(match[2])!=error['line']:
        return False
    original=target.read_text().splitlines()
    modified=(folder.parent/'sources'/(rec['modified_sha256']+'.php')).read_text().splitlines()
    previous,current=int(match[1]),int(match[2])
    if (not 0<previous<=len(original) or not 0<current<=len(modified)
            or not original[previous-1].lstrip().startswith('function modDecimalString(')
            or not modified[current-1].lstrip().startswith('function modDecimalString(')):
        return False
    lines=match[3].rstrip('\n').splitlines()
    frame=range(max(1,current-4),min(len(modified),current+4)+1)
    if len(lines)!=len(frame):
        return False
    for line,number in zip(lines,frame):
        parsed=re.fullmatch(r'[ \t]*(➜)?[ \t]*([0-9]+)▕ (.*)',line)
        if (not parsed or bool(parsed[1])!=(number==current) or int(parsed[2])!=number
                or parsed[3]!=modified[number-1]):
            return False
    return True


def inline_provider_zero(source,work,rec,proof,runtime,identity):
    """Prove the observed empty VAT data provider on the ordinary native argv. This supplies zero credit."""
    from accept_mutation_observations import proof_valid
    from mutation_observation import verify_child_printer, verify_filter_transport

    # These actual native bodies produce the empty data-provider population before the selected test can run.
    # A matching console error alone supplies no source, execution or assertion evidence.
    if (rec.get('file')!=str(source/'src/Support/VatSeparators.php')
            or rec.get('mutator')!=r'Pest\Mutate\Mutators\Return\AlwaysReturnEmptyArray'
            or rec.get('original_sha256')!='12d0d8e5273ab79ceb13d74d227142c0b811c83be28f76d460e7a0aca841c24f'
            or rec.get('modified_sha256')!='5502afe459cdf12dcd737775d08146094524614ebee63f5f270ae3400b803a46'
            or rec.get('state')!='finished' or rec.get('result')!='tested' or rec.get('exit_code')!=1
            or rec.get('signaled') is not False or rec.get('term_signal') is not None
            or not proof_valid(proof,rec,rec['modified_sha256'],runtime) or not verify_child_printer(rec,proof,identity)
            or not verify_filter_transport(rec,proof,work) or proof.get('filter_transport') is not None
            or proof.get('filter_predicate')!=[] or proof.get('diagnostics')!={'count':0,'first':[]}
            or any(k not in proof or proof[k] is not None for k in ('test_result','result_cache','last_error'))
            or identity.get('child_result_cache')!='disabled' or rec.get('result_cache_disabled_required') is not True):
        return False
    argv=rec['argv'];terms=rec['selected_filters'];inline='--filter="'+'|'.join(terms)+'"'
    transport=identity['large_filter_transport']
    if (not terms or [a for a in argv if a.startswith('--filter')]!=[inline]
            or [a for a in argv if a in ('--cache-result','--do-not-cache-result')]!=['--cache-result','--do-not-cache-result']
            or len(inline.encode())>transport['threshold_bytes']):
        return False
    for witness,relative,field in [('filter_matcher','overrides/Runner/Filter/NameFilterIterator.php','original_phpunit_filter_sha256'),
                                    ('filter_bootstrapper','src/Bootstrappers/BootOverrides.php','original_pest_boot_sha256')]:
        path=source/'vendor/pestphp/pest'/relative
        if proof.get(witness)!={'path':str(path),'sha256':transport[field]} or digest(path)!=transport[field]:
            return False
    output=b'  Typed static property P\\Tests\\EU\\VatSeparatorInvarianceTest::$__latestDescription must not be accessed before initialization\n\n'
    capture=rec.get('capture',{});folder=work/'mutation-resources/observations'/rec['id']
    for name,expected in [('stdout',output),('stderr',b'')]:
        path=folder/(name+'.log');n=len(expected)
        if (rec.get(name+'_bytes')!=n or capture.get(name,{}).get('bytes')!=n or capture.get('failed') is not False
                or not 0<=n<=identity['output_limit_per_child_stream']<=1048576 or path.is_symlink()
                or (path.stat().st_size if path.exists() else 0)!=n or (path.read_bytes() if path.exists() else b'')!=expected):
            return False
    return True


def verified_observation(source,work,mid,g,record,runtime,timeout):
    r=work/'mutation-resources'
    if 'render_spool' in read(r/'identity.json'):
        from mutation_render_spool import reopen
        with reopen(source,r,g,record) as physical:
            return _verified_physical_observation(source,work,mid,g,record,runtime,timeout,physical)
    return _verified_physical_observation(source,work,mid,g,record,runtime,timeout,None)


def _verified_physical_observation(source,work,mid,g,record,runtime,timeout,spool_physical):
    from accept_mutation_observations import native,clean
    from mutation_observation import ANSI
    folder=work/'mutation-resources/observations'/mid
    rsha=digest(folder/'record.json')
    check([record['id'],record['file'],record['mutator'],record['original_sha256'],record['modified_sha256'],record['start_line'],record['end_line']]
          ==[mid,str(source/g[1]),*g[2:]],'Raw mutation differs from complete generation '+mid)
    check(record.get('applied_readback') is True and type(record.get('diff')) is str and record.get('diff_nonempty') is bool(record['diff']),
          'Missing applied mutation byte or diff readback '+mid)
    for h in g[3:5]:
        check(digest(folder.parent/'sources'/(h+'.php'))==h,'Changed original/rendered observer source')
    modified=Path(record['modified_source_path']).resolve()
    directory_ok=(modified==spool_physical) if spool_physical is not None else (modified.parent==source/'vendor/pestphp/pest-plugin-mutate/.temp/mutations')
    check(directory_ok and digest(modified)==g[4],'Wrong actual native render')
    pair=filters(record.get('selected_filters',[]))
    child=work/'mutation-resources/child-proofs'/(mid+'.json')
    if record['result']=='uncovered':
        check(record['state'] in ('uncovered','finished') and pair==filters([]) and not child.exists() and
              not record.get('stdout_bytes') and not record.get('stderr_bytes') and not record.get('argv'),'An uncovered ID was actually dispatched')
        return closed('uncovered',rsha,rsha,pair,None,{'no_selected_tests':True})
    check(record['state']=='finished' and pair[0]>0 and type(record['timeout']) in (int,float) and record['timeout']==timeout,'Incomplete worker or changed timeout')
    check(record['mutation_environment']['PEST_MUTATION_TESTING']==str(source/g[1]) and
          Path(record['mutation_environment']['PEST_MUTATION_FILE']).resolve()==modified,'Wrong dispatched mutation environment')
    proof=read(child)
    check(proof.get('id')==mid and proof.get('php_binary')==runtime['binary'] and proof.get('php_binary_sha256')==runtime['binary_sha256'] and
          proof.get('php_version')==runtime['runtime'][0] and proof.get('extensions')==runtime['runtime'][2] and proof.get('ini_files_sha256')==runtime['ini_files_sha256']
          and proof.get('target')==str(source/g[1]) and proof.get('target_sha256_at_entry')==g[3] and proof.get('override_sha256_at_entry')==g[4],
          'Substituted worker runtime or mutation source')
    result=native(source,work,mid)
    category=result['category'];ev=proof.get('test_result') or {}
    if category=='timeout':
        check(record['result']=='timeout' and type(record['duration']) in (int,float) and record['duration']>=timeout,'Missing actual native per-mutant timeout')
    elif not result['proof_verified']:
        identity=read(work/'mutation-resources/identity.json')
        check(category=='uncertain' and (pretest_zero(work,record,proof,runtime,identity)
              or redeclaration_zero(source,work,record,proof,runtime,identity)
              or inline_provider_zero(source,work,record,proof,runtime,identity)),
              'Missing completed child source, filter or printer proof')
    if category=='uncertain' and not clean(proof):category='warning_or_diagnostic'
    classification={'completed_proof':bool(result['proof_verified']),'assertion_failures':ev.get('assertion_failures'),
                    'errors':ev.get('errors'),'issues':ev.get('issues'),'native_result':record['result']}
    item=closed(category,rsha,result['receipt_sha256'],pair,digest(child),classification)
    stdout=folder/'stdout.log'
    rendered_text=ANSI.sub('',stdout.read_text(errors='replace')) if stdout.is_file() else ''
    site=re.search(r'^\s*at ((?:src|tests)/[^\n]+?\.php:[0-9]+)\s*$',rendered_text,re.M)
    item['first_reported_site']=site[1] if site else None
    item['original_filter_order_sha256']=sha(json.dumps(record['selected_filters'],separators=(',',':')).encode())
    item['portable_sha256']=sha(canonical([g[1],g[2],g[3],g[4],sha(record['diff'].encode()),g[5],g[6]]))
    verify_closed_row(item)
    return item
