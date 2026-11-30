#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Extract three fixed ISBN/title observations from two actual issuer/publisher PDFs.
Read only bibliographic pages. Protected publication text/range tables stay external.
No generated identifier is sent anywhere; this is an offline fact-only collector.
"""
import argparse,datetime,json,re,subprocess
from pathlib import Path
CANADA='https://publications.gc.ca/collections/collection_2024/bac-lac/SN3-207-1984-eng.pdf'
OPENSTAX='https://assets.openstax.org/oscms-prodcms/media/documents/Principles-of-Data-Science-WEB.pdf'

def read_pdf(path,last):
    path=Path(path)
    if not path.is_file() or not path.read_bytes().startswith(b'%PDF-'):raise ValueError('A genuine acquired PDF is required')
    result=subprocess.run(['pdftotext','-f','1','-l',str(last),'-layout',str(path),'-'],capture_output=True,text=True,check=True)
    if len(result.stdout)<100:raise ValueError('Incomplete PDF bibliographic extraction')
    return result.stdout

def build(canada,openstax,retrieved):
    stamp=datetime.datetime.fromisoformat(retrieved.replace('Z','+00:00'))
    if stamp.tzinfo is None or stamp.utcoffset()!=datetime.timedelta(0):raise ValueError('An explicit zero-offset UTC retrieval context is required')
    a=read_pdf(canada,2);b=read_pdf(openstax,4)
    # Read both sides from acquired bytes: all names/values must actually occur.
    if not all(x in a for x in ["Users' Manual",'National Library','1984','0-662-53331-3']):raise ValueError('Wrong historical ISBN manual or stale bibliographic capture')
    if not all(x in b for x in ['Principles of Data Science','Rice University','2025','CC BY-NC-SA 4.0']):raise ValueError('Wrong OpenStax publication/version/license capture')
    records=[('global.isbn10','0662533313',"ISBN users’ manual",'National Library of Canada','1984',CANADA,'cover and imprint',a,'ISBN   0-662-53331-3'),
             ('global.isbn13','9781961584600','Principles of Data Science (digital)','OpenStax, Rice University','2025',OPENSTAX,'copyright page, DIGITAL VERSION ISBN-13',b,'978-1-961584-60-0'),
             ('global.isbn13','9798385161850','Principles of Data Science (color paperback)','OpenStax, Rice University','2025',OPENSTAX,'copyright page, COLOR PAPERBACK BOOK ISBN-13',b,'979-8-3851-6185-0')]
    rows=[]
    for kind,value,title,publisher,publication,url,location,text,printed in records:
        if re.sub(r'[^0-9X]','',printed)!=value or printed not in text:raise ValueError('Observed ISBN not present verbatim in acquired publisher bytes')
        rows.append({'type':kind,'isbn':value,'title':title,'publisher':publisher,'publication_year':publication,'source_url':url,'source_location':location,'retrieved_utc':retrieved,'reuse':'Minimal attributed ISBN/title/edition facts only; no publication text, images or range tables reproduced; no MIT relicensing of source work.'})
    return {'schema_version':1,'observations':rows,'scope':'Three fixed publication observations, not an issuance census or current-availability oracle.'}

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--canada',required=True);p.add_argument('--openstax',required=True);p.add_argument('--retrieved-at',required=True);p.add_argument('--check',action='store_true');a=p.parse_args()
    content=(json.dumps(build(a.canada,a.openstax,a.retrieved_at),ensure_ascii=False,indent=2)+'\n').encode();target=Path(__file__).parent/'observed-books.json'
    if a.check:
        if not target.is_file() or target.read_bytes()!=content:raise SystemExit('ISBN observation drift')
    else:target.write_bytes(content)
    print('Three minimum attributed ISBN observations from two actual publications; no live query')
