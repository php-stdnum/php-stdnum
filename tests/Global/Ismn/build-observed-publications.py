#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Bounded offline extraction of two publisher-displayed ISMNs; no generated queries."""
import argparse,datetime,json,re
from html import unescape
from pathlib import Path

def build(source):
 source=Path(source);receipts=json.loads((source/'receipts.json').read_text());rows=[]
 for filename,title,printed,number in [
 ('henle-hn9800.html','Die Symphonien - 9 Bände im Schuber','979-0-2018-9800-1','HN 9800'),
 ('henle-hn971.html','Ah! perfido op. 65 für Sopran und Orchester','979-0-2018-0971-7','HN 971')]:
  receipt=next(r for r in receipts if r['file']==filename)
  stamp=datetime.datetime.fromisoformat(receipt['retrieved_utc']);assert stamp.utcoffset()==datetime.timedelta(0)
  text=unescape((source/filename).read_text())
  # Match only visible product metadata text, not JSON-LD recommendations.
  text=re.sub(r'<(?:script|style)\b[^>]*>.*?</(?:script|style)>','',text,flags=re.S)
  text=re.sub(r'<[^>]+>',' ',text);text=' '.join(text.split())
  if not all(x in text for x in [title,number,'ISMN '+printed]):raise ValueError('Missing precise publisher publication/ISMN observation')
  rows.append({'type':'global.ismn','ismn':printed.replace('-',''),'printed':printed,'title':title,'publisher':'G. Henle Verlag','publisher_product':number,'source_url':receipt['url'],'retrieved_utc':receipt['retrieved_utc'],'source_version':'Product page observed at retrieval; no publication date inferred','reuse':'Minimal attributed title/identifier/product facts only; no catalogue, score, image or prose reproduced; no MIT relicensing of the source.'})
 return {'schema_version':1,'observations':rows,'scope':'Two bounded first-party publisher observations, separate from official illustrations and generated specimens; no assignment census or current-availability proof.'}
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--sources',required=True);p.add_argument('--check',action='store_true');a=p.parse_args();target=Path(__file__).parent/'observed-publications.json';data=json.dumps(build(a.sources),indent=2,ensure_ascii=False)+'\n'
 if a.check:
  if not target.is_file() or target.read_text()!=data:raise SystemExit('ISMN publication observation drift')
 else:target.write_text(data)
 print('Two bounded first-party publisher observations verified from acquired bytes')
