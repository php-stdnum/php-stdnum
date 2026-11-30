#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent ISBN vectors. No PHP validator/generator imports.
ISBN10: US ISBN Agency general FAQ (historical X question), LoC MARC020.
ISBN13: International ISBN Agency Users' Manual 7, Appendix A1.1 (2018).
All generated numbers below are arithmetic constructions, not allocated books.
"""
from pathlib import Path
import argparse,json
ROOT=Path(__file__).resolve().parent
MASK=(1<<32)-1

def ten(body):
    assert len(body)==9 and body.isascii() and body.isdecimal()
    # Independent forward-body formulation: c = sum(i*d_i) mod11.
    n=sum((i+1)*int(d) for i,d in enumerate(body))%11
    return body+('X' if n==10 else str(n))

def thirteen(body):
    assert len(body)==12 and body.isascii() and body.isdecimal()
    total=sum(int(d) for d in body[::2])+3*sum(int(d) for d in body[1::2])
    return body+str((-total)%10)

def digits(seed):
    state=seed&MASK; result=''
    for _ in range(8):
        state=(state+0x6D2B79F5)&MASK
        t=((state^(state>>15))*(state|1))&MASK
        t=(t^((t+(((t^(t>>7))*(t|61))&MASK))&MASK))&MASK
        n=(t^(t>>14))&MASK
        result+=str((n*10)//(1<<32))
    return result

def build():
    controls10={};controls13={}
    for n in range(100):
        for mapping,value in [(controls10,ten(str(n).zfill(9))),(controls13,thirteen('9780'+str(n).zfill(8)))]:
            mapping.setdefault(value[-1],value)
    assert len(controls10)==11 and len(controls13)==10
    positional10=[];positional13=[]
    for i in range(9):
        for d in [1,3,7,9]:
            body=list('000000000');body[i]=str(d); positional10.append(ten(''.join(body)))
    for i in range(3,12):
        for d in [1,3,7,9]:
            body=list('978000000000');body[i]=str(d);positional13.append(thirteen(''.join(body)))
    seeds=list(range(2000))+[-1,-42,2147483648,4294967295,4294967296,4294967338,-9223372036854775808,9223372036854775807]
    conversions=[{'isbn10':value,'isbn13':thirteen('978'+value[:9])} for value in sorted(controls10.values())+['0491001304','0395363411']]
    native={'schema_version':1,'sources_retrieved':'2026-11-09','official_examples':[
        {'width':10,'value':'0491001304','source':'https://www.loc.gov/marc/bibliographic/bd020.html','context':'MARC21 bibliographic020,September2013,$a example;illustration,not book-observation'},
        {'width':10,'value':'0395363411','source':'https://www.rfc-editor.org/rfc/rfc3187.html','context':'ISBNAgency/HelsinkiUniversityLibrary RFC3187,October2001,ISBN-URN illustration'},
        {'width':13,'value':'9789295055124','source':'https://www.isbn-international.org/content/isbn-users-manual/29?lang=en','context':'UsersManual7,2018,AppendixA1.1 worked ISBN control126+4'}],
        'controls10':[{'digit':d,'value':controls10[str(d) if d<10 else 'X']} for d in range(11)],
        'controls13':[{'digit':d,'value':controls13[str(d)]} for d in range(10)],
        'positional10':positional10,'positional13':positional13,'conversions':conversions,
        'prefixes':[{'prefix':p,'value':thirteen(p+'123456789'),'isbn':p in ['978','979']} for p in ['000','123','400','977','978','979','980','999']],
        '979_groups':[{'group':d,'value':thirteen('979'+str(d)+'12345678'),'isbn':d!=0} for d in range(10)],
        'ismn':{'value':'9790260000438','source':'https://loc.gov/ismn/structure.html','context':'USISMNAgency worked control72+8;ISMN,not ISBN'},
        'unallocated_policy':[thirteen('979112345678'),thirteen('979912345678')],
        'zero10':ten('000000000'),'zero13':thirteen('978000000000')}
    for row in native['official_examples']:
        assert (ten(row['value'][:9]) if row['width']==10 else thirteen(row['value'][:12]))==row['value']
    faker={'schema_version':1,'algorithm':'mulberry32','local_draws':8,'domain':'group0-shaped:0+eight decimal draws;ISBN13 prepends978;no publisher allocation',
           'rows':[{'seed':seed,'isbn10':ten('0'+digits(seed)),'isbn13':thirteen('9780'+digits(seed))} for seed in seeds]}
    return {'native.generated.json':native,'faker.generated.json':faker}

if __name__=='__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--check',action='store_true');args=parser.parse_args()
    for name,data in build().items():
        out=json.dumps(data,indent=2,ensure_ascii=False)+'\n';path=ROOT/name
        if args.check:
            if not path.is_file() or path.read_text()!=out: raise SystemExit('ISBN expectation drift: '+name)
        else:path.write_text(out)
    print('ISBN expectations: 2008 seeds x2,11+10 controls,72 positional cases;'+(' exact' if args.check else ' written'))
