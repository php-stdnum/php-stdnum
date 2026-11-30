// SPDX-License-Identifier: MIT
// Separate JS Math.imul/BigInt reader; no native parser or PHP PRNG imports.
import fs from 'node:fs';
import path from 'node:path';
const dir=path.join(path.resolve(process.argv[2]??'.'),'tests/Global/Isrc');
const native=JSON.parse(fs.readFileSync(path.join(dir,'native.generated.json'),'utf8'));
const faker=JSON.parse(fs.readFileSync(path.join(dir,'faker.generated.json'),'utf8').replace(/("seed"\s*:\s*)(-?\d+)/g,'$1"$2"'));
let checks=0;
function verify(ok,message){checks++;if(!ok)throw new Error(message);}
function rng(seed){let s=Number(BigInt.asUintN(32,BigInt(seed)));return()=>{s=(s+0x6D2B79F5)>>>0;let n=Math.imul(s^(s>>>15),s|1);n^=n+Math.imul(n^(n>>>7),n|61);return(n^(n>>>14))>>>0;};}
verify(native.schema_version===1&&faker.schema_version===1,'schema');
verify(native.agency_list_version==='2026-10'&&native.source_rows===229,'current source version');
verify(native.agency_list_sha256==='a07ac8eb00ef159c0c845a72e553e428815b99d28623ccf4846f2292f500c322','source bytes');
const codes=native.agency_codes;
verify(codes.length===228&&new Set(codes).size===228&&JSON.stringify([...codes].sort())===JSON.stringify(codes),'complete unique sorted member set');
for(const code of codes)verify(/^[A-Z]{2}$/.test(code),'agency grammar');
for(const token of ['QT','QM','QZ','QN','VV','XK','CP','DG','ZZ','CS','YU','TC','IM','PR','QX','BC','BK','BP','BX','QR','CB','KS','ZB'])verify(codes.includes(token),'exceptional member '+token);
for(const token of ['AA','AC','AN','AQ','AX','BV','IO','SU','TP','ZR'])verify(!codes.includes(token),'nonmember '+token);
verify(native.tc_forbidden_minimum_year==='26','TC restriction');
verify(JSON.stringify(native.nonallocatable_prefixes)==='["USS1Z","JMK40"]','illustrative exclusions');
verify(native.illustrations.length===2&&native.illustrations[0].value==='AA6Q72000047'&&native.illustrations[1].value==='AA6QZ2000047','actual distinct official examples');
for(const row of native.illustrations){verify(/^[A-Z]{2}[A-Z0-9]{3}[0-9]{7}$/.test(row.value)&&row.syntax&&!row.agency_member,'syntax-only illustration');verify(row.printed===`ISRC ${row.value.slice(0,2)}-${row.value.slice(2,5)}-${row.value.slice(5,7)}-${row.value.slice(7)}`,'printed illustration');}
for(const value of native.constructed)verify(/^[A-Z]{2}[A-Z0-9]{3}[0-9]{7}$/.test(value)&&codes.includes(value.slice(0,2)),'constructed grammar with member agency');
verify(faker.rows.length===2010&&faker.local_draws===1&&faker.prefix==='USAAA'&&faker.reference_year==='20','bounded policy');
verify(new Set(faker.rows.map(x=>x.seed)).size===2010,'unique seeds');
const firsts=new Set(),lasts=new Set(),endpoints=new Set();
for(let i=0;i<faker.rows.length;i++){
 const row=faker.rows[i];if(i<2000)verify(row.seed===String(i),'full ordered seed0..1999 partition');
 const word=rng(row.seed)();
 const designation=String(Number((BigInt(word)*100000n)>>32n)).padStart(5,'0');
 verify(JSON.stringify(row.draws_u32)===JSON.stringify([word]),'single local word '+row.seed);
 verify(row.isrc==='USAAA20'+designation,'exact structural sample '+row.seed);
 firsts.add(designation[0]);lasts.add(designation[4]);endpoints.add(designation);
}
verify(firsts.size===10&&lasts.size===10,'designation component distribution');
verify(endpoints.has('00000')&&endpoints.has('99999'),'both designation endpoints');
console.log(JSON.stringify({passed:true,checks,seeds:faker.rows.length,agency_members:codes.length,official_illustrations:2,issued_record_claim:false,algorithms:['Math.imul/BigInt uint32','exact scaled integer designation;no checksum']}));
