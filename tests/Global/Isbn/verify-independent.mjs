// SPDX-License-Identifier: MIT
// Independent fixture reader: node tests/Global/Isbn/verify-independent.mjs [PACKAGE_ROOT]
import fs from 'node:fs';
import path from 'node:path';
const root=path.resolve(process.argv[2]??'.');const dir=path.join(root,'tests/Global/Isbn');
const native=JSON.parse(fs.readFileSync(path.join(dir,'native.generated.json'))), faker=JSON.parse(fs.readFileSync(path.join(dir,'faker.generated.json'),'utf8').replace(/(\"seed\"\s*:\s*)(-?\d+)/g,'$1\"$2\"'));
let count=0;function requireTrue(ok,context){count++;if(!ok)throw new Error('Independent ISBN assertion: '+context);}
function oldControl(v){if(!/^[0-9]{9}[0-9X]$/.test(v))return false;return [...v].reduce((n,c,i)=>n+(i+1)*(c==='X'?10:Number(c)),0)%11===0;}
function bookControl(v){if(!/^[0-9]{13}$/.test(v))return false;let sum=Number(v[12]);for(let i=0;i<12;i+=2)sum+=Number(v[i])+3*Number(v[i+1]);return sum%10===0;}
function isbn13(v){return bookControl(v)&&/^97[89]/.test(v)&&!/^9790/.test(v);}
function isbn10(body){for(const c of '0123456789X')if(oldControl(body+c))return body+c;throw new Error('MOD11 absent control');}
function converted(body){const b='978'+body;for(const c of '0123456789')if(bookControl(b+c))return b+c;throw new Error('MOD10 absent control');}
function mulberry(seed){let state=Number(BigInt.asUintN(32,BigInt(seed)));return()=>{state=(state+0x6D2B79F5)>>>0;let t=state;t=Math.imul(t^(t>>>15),t|1);t^=t+Math.imul(t^(t>>>7),t|61);return((t^(t>>>14))>>>0)/4294967296;};}
requireTrue(native.schema_version===1&&faker.schema_version===1,'schemas');requireTrue(faker.local_draws===8&&faker.rows.length===2008,'frozen sweep domain');
requireTrue(new Set(faker.rows.map(r=>String(r.seed))).size===2008,'unique exact seed populations');
for(let i=0;i<2000;i++)requireTrue(faker.rows[i].seed===String(i),'seed partition'+i);
for(const row of faker.rows){const rng=mulberry(row.seed);let body='0';for(let i=0;i<8;i++)body+=Math.floor(rng()*10);requireTrue(isbn10(body)===row.isbn10,'seed ISBN10 '+row.seed);requireTrue(converted(body)===row.isbn13,'seed ISBN13 '+row.seed);}
for(const r of native.official_examples)requireTrue(r.width===10?oldControl(r.value):isbn13(r.value),'source illustration');
requireTrue(native.controls10.length===11&&new Set(native.controls10.map(r=>r.digit)).size===11,'all11 controls');
requireTrue(native.controls13.length===10&&new Set(native.controls13.map(r=>r.digit)).size===10,'all10 controls');
for(const r of native.controls10)requireTrue(oldControl(r.value)&&r.value.at(-1)===(r.digit===10?'X':String(r.digit)),'MOD11 control');
for(const r of native.controls13)requireTrue(isbn13(r.value)&&r.value.at(-1)===String(r.digit),'MOD10 control');
for(const v of native.positional10)requireTrue(oldControl(v),'old position');for(const v of native.positional13)requireTrue(isbn13(v),'new position');
for(const r of native.conversions)requireTrue(oldControl(r.isbn10)&&converted(r.isbn10.slice(0,9))===r.isbn13,'conversion');
for(const r of [...native.prefixes,...native['979_groups']])requireTrue(bookControl(r.value)&&isbn13(r.value)===r.isbn,'ISBN/GTIN namespace');
requireTrue(bookControl(native.ismn.value)&&!isbn13(native.ismn.value),'ISMN control');for(const v of native.unallocated_policy)requireTrue(isbn13(v),'structural allocation acceptance');
requireTrue(oldControl(native.zero10)&&isbn13(native.zero13),'zeros');
console.log(JSON.stringify({passed:true,checks:count,seeded_rows:faker.rows.length,algorithms:{isbn10:'full ascending1..10 divisibility and enumerate finalcontrol',isbn13:'paired left1/3 full13 sum and enumerate finalcontrol',seed:'independent JavaScript Math.imul, BigInt.asUintN(32)'},original_positive_populations:'all11 MOD11/all10MOD10 controls, all2000seeds plus8extremes, positional and namespace fixtures'}));
