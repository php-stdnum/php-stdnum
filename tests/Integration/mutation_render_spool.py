# SPDX-License-Identifier: MIT
"""Bounded render storage for a single full Pest source. Independent physical reopen for the stock observer."""
import ctypes
import ctypes.util
import hashlib
import json
import os
import re
import stat
from contextlib import contextmanager
from pathlib import Path

HERE=Path(__file__).resolve().parent
REL='src/Registry/Provenance.php'
STOCK='1645f2e360f719762c98236b9daf5ca098d8fcb9ac6a5d856fef42454cc63306'
NATIVE='vendor/pestphp/pest-plugin-mutate/src/Mutation.php'
CAP=4194304
lib=ctypes.CDLL(ctypes.util.find_library('xxhash') or 'libxxhash.so.0')
xx=lib.XXH3_64bits;xx.restype=ctypes.c_uint64;xx.argtypes=[ctypes.c_char_p,ctypes.c_size_t]
def xxh(body):return f'{xx(body,len(body)):016x}'
def sha(body):return hashlib.sha256(body).hexdigest()
def need(condition,reason):
    if not condition:raise ValueError(reason)
def regular(path,limit=CAP):
    info=path.lstat()
    need(stat.S_ISREG(info.st_mode) and path.resolve()==path and info.st_nlink==1 and info.st_uid==os.getuid()
         and info.st_size<=limit, 'Unsafe or over-budget render evidence '+str(path))
    return path.read_bytes()
def replace(text,old,new,count=1):
    need(text.count(old)==count,'Unexpected native storage seam '+old)
    return text.replace(old,new)
def scientific(source):
    need((source/REL).resolve(strict=True)==source/REL and sha((source/NATIVE).read_bytes())==STOCK,'Unknown native single-source render')
    mutation,observer=derived_sources(source)
    return {'private_mutation_sha256':sha(mutation.encode()),'private_observation_sha256':sha(observer.encode()),
            'policy':'exact-native-one-span-v1','source':REL,'original_sha256':sha((source/REL).read_bytes()),'stock_sha256':STOCK,
            'helper_sha256':sha((HERE/'mutation_render_spool.php').read_bytes()),'reopen_sha256':sha(Path(__file__).read_bytes())}

def derived_sources(source):
    original=(source/NATIVE).read_text()
    # Store the native diff byte-for-byte compressed in the native parent; it remains available to every consumer.
    before='        public readonly string $diff,'
    original=replace(original,before,'        string $diff,')
    original=replace(original,'    ) {}','''    ) { $this->compressedDiff = gzcompress($diff, 1); }

    private string $compressedDiff;
    public string $diff { get => gzuncompress($this->compressedDiff); }''')
    original=replace(original,"$this->diff = $data['diff'];","$this->compressedDiff = gzcompress($data['diff'], 1);")
    a=original.index('        $modifiedSourcePath =');b=original.index('        $parser',a)
    original=original[:a]+original[b:]
    original=replace(original,'        return new self(',r'''        $nativeDiff = self::diff($newlyRenderedOriginalSource, $modifiedSource);
        $modifiedSourcePath = \Stdnum\Tests\Integration\MutationRenderSpool::capture(
            $file->getRealPath(), $id, $mutator, $originalNode->getStartLine(), $endLine,
            $newlyRenderedOriginalSource, $modifiedSource, $nativeDiff
        );
        return new self(''')
    original=replace(original,'            self::diff($newlyRenderedOriginalSource, $modifiedSource),','            $nativeDiff,')
    # Completed stock records stay byte-for-byte on disk. The observer uses only their keys at shutdown.
    import mutation_observation
    stock_observer=Path(mutation_observation.__file__).with_suffix('.php')
    observer=stock_observer.read_text()
    for anchor in ['    public static function callback(', '    public static function suiteFinished(']:
        end='        self::write($id);\n    }\n\n'+anchor
        observer=replace(observer,end,'        self::write($id);\n        self::$records[$id] = [];\n    }\n\n'+anchor)
    return original,observer

def stage(source,r,test):
    identity=scientific(source)
    store=r/'render-spool'
    for p in [store,store/'rows',store/'released',store/'active']:p.mkdir(mode=0o700)
    original,observer=derived_sources(source)
    native=r/'SpoolMutation.php';native.write_text(original)
    prefix=r'\Stdnum\Tests\Integration\Mutation'
    register=prefix+'Observation::register($this);'
    test=replace(test,register,prefix+'RenderSpool::acquire($this->mutation, true);\n        '+register)
    for call,n in [('uncovered($this);',1),('finished($this, $this->process);',3)]:
        token=prefix+'Observation::'+call
        test=replace(test,token,token+'\n        '+prefix+'RenderSpool::release($this->mutation, true);',n)
    parent=r/'SpoolObservation.php';parent.write_text(observer)
    literal=lambda p:"'"+str(p).replace('\\','\\\\').replace("'","\\'")+"'"
    boot=r/'bootstrap.php'
    import mutation_observation
    stock_observer=Path(mutation_observation.__file__).with_suffix('.php')
    src=replace(boot.read_text(),'require '+literal(stock_observer.resolve())+';', "if(hash_file('sha256',"+literal(parent)+")!=='"+identity['private_observation_sha256']+"') throw new RuntimeException('Changed spool observer');\nrequire "+literal(parent)+';')
    newfiles=[HERE/'mutation_render_spool.php',native,parent]
    guards=''.join("if(hash_file('sha256',"+literal(p)+")!== '"+sha(p.read_bytes())+"') throw new RuntimeException('Changed native spool helper');\n" for p in newfiles)
    # Register before Pest invokes the generator. Only the current private parent includes this storage layer.
    boot.write_text(src+"\nif(getenv('PEST_MUTATION_TESTING') === false){\n"+guards+'require '+literal(newfiles[0])+";\n"+
        r'\Stdnum\Tests\Integration\MutationRenderSpool::configure('+literal(store)+','+literal(source/REL)+",'"+identity['original_sha256']+"');\n"+
        "if(class_exists('Pest\\Mutate\\Mutation',false)) throw new RuntimeException('Native render class already loaded');\n"+
        'require '+literal(native)+";\n}\n")
    need(sha(native.read_bytes())==identity['private_mutation_sha256'] and sha(parent.read_bytes())==identity['private_observation_sha256'], 'Staged render transport differs')
    return test

def read_row(source,r,g,base=None):
    mid,relative,mut,original,render,start,end=g
    need(re.fullmatch('[0-9a-f]{16}',mid) and relative==REL and original==sha((source/REL).read_bytes()) and type(start)is int and type(end)is int,
         'Out-of-scope spool geometry')
    store=r/'render-spool';base=regular(store/'base') if base is None else base
    raw=regular(store/'rows'/mid,CAP+4096);header,edit=raw.split(b'\n',1)
    meta=json.loads(header)
    need(type(meta)is list and len(meta)==13 and meta[:7]==[mid,str(source/relative),mut,original,render,start,end]
         and meta[8]==sha(base) and re.fullmatch('[0-9a-f]{64}',meta[9]),'Substituted native spool metadata')
    left,removed,added=meta[10:]
    need(all(type(x)is int and x>=0 for x in (left,removed,added)) and left+removed<=len(base) and len(edit)==added
         and len(base)-removed+added<=CAP,'Malformed native spool delta')
    body=base[:left]+edit+base[left+removed:]
    need(sha(body)==render and xxh(body)==meta[7] and xxh(os.fsencode(source/relative)+mut.encode()+body)==mid,
         'Native body/coordinate did not reopen')
    return body,meta,sha(raw)

def population(source,r,rows,receipt):
    identity=scientific(source)
    if (r/'identity.json').exists():
        actual=json.loads(regular(r/'identity.json'))
        need(actual.get('render_spool')==identity and sha(regular(r/'SpoolMutation.php'))==identity['private_mutation_sha256']
             and sha(regular(r/'SpoolObservation.php'))==identity['private_observation_sha256'],'Substituted physical storage observer')
    root=r/'render-spool'; files={p.name for p in (root/'rows').iterdir()}
    need(len(files)==len(rows) and files=={g[0] for g in rows} and all(row[3]==identity['original_sha256'] for row in rows),'Incomplete spool population')
    base=regular(root/'base');catalog={};keys=set()
    for g in rows:
        _,meta,catalog[g[0]]=read_row(source,r,g,base)
        need(meta[7] not in keys,'Aliased native rendered coordinate');keys.add(meta[7])
    need(catalog==receipt['spool_rows_sha256'],'Native parent and independent recipe catalog differ')
    return catalog

@contextmanager
def reopen(source,r,g,record):
    lease=r.parent/'.verification-host.lock'
    info=lease.lstat()
    need(stat.S_ISREG(info.st_mode) and lease.resolve()==lease and info.st_uid==os.getuid() and info.st_nlink==1,
         'Foreign raw witness lease')
    key=f'{os.major(info.st_dev):02x}:{os.minor(info.st_dev):02x}:{info.st_ino}'
    need(any(line.split()[1:]==['FLOCK','ADVISORY','WRITE',str(os.getpid()),key,'0','EOF']
             for line in Path('/proc/locks').read_text().splitlines()),'Physical reopen needs the owned exclusive raw workspace lease')
    body,meta,rowsha=read_row(source,r,g)
    mid=g[0]; store=r/'render-spool';active=store/'active'/meta[7]
    mirror=r/'observations/sources'/(g[4]+'.php');completed=regular(store/'released'/mid,16384)
    rel=json.loads(completed);actual=regular(r/'observations'/mid/'record.json',16*1024**2)
    need(json.loads(actual)==record and record['id']==mid and record['modified_source_path']==str(active)
         and rel['record']==sha(actual) and rel['row']==rowsha and sha(record['diff'].encode())==meta[9]
         and set(rel['files'])==set(map(str,(active,mirror))) and all(type(x)is list and len(x)==3 and
         all(type(v)is int for v in x[:2]) and x[2]==g[4] for x in rel['files'].values()),'Substituted physically released observation')
    owned={}
    try:
        for path in (active,mirror):
            need(path.parent.resolve()==path.parent,'Substituted independent reopen destination')
            with path.open('xb') as handle:
                owned[path]=os.fstat(handle.fileno())
                need(handle.write(body)==len(body),'Incomplete independent physical reopen')
            need(regular(path)==body,'Independent physical readback differs')
        yield active
    finally:
        for path,initial in owned.items():
            last=path.lstat()
            need(os.path.samestat(initial,last) and regular(path)==body,'Independent raw lease changed')
            path.unlink()

def terminal(source,r,records,complete):
    """Retain exact released-receipt custody and distinguish physically retained interrupted workers."""
    store=r/'render-spool'
    all_releases={p.name:sha(regular(p,16384)) for p in (store/'released').iterdir()}
    completed={mid for mid,rec in records.items() if rec['state']=='finished'}
    need(set(all_releases)<=completed,'Foreign or premature native release')
    if complete:need(set(all_releases)==completed,'Completed native release receipts missing')
    active={p.name:sha(regular(p)) for p in (store/'active').iterdir()}
    snapshots={p.name:sha(regular(p)) for p in (r/'observations/sources').iterdir()}
    need(all(k==h+'.php' for k,h in snapshots.items()),'Substituted native physical snapshot')
    if complete:
        need(not active and set(snapshots)==({sha((source/REL).read_bytes())+'.php'} if records else set()),'Completed native render leases or extra mirrors remain')
    return {'schema':'native-render-spool-closure-v1','pretty_base_sha256':sha(regular(store/'base')),
            'released_records':len(all_releases),'released_sha256':sha(json.dumps(all_releases,sort_keys=True,separators=(',',':')).encode()),
            'expanded_at_close':active,'mirror_count_at_close':len(snapshots)}
