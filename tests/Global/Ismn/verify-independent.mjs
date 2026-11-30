// SPDX-License-Identifier: MIT
// Independent control enumeration, full-code sums and Math.imul/BigInt PRNG.
import fs from 'node:fs';
import path from 'node:path';
const dir = path.join(path.resolve(process.argv[2] ?? '.'), 'tests/Global/Ismn');
const native = JSON.parse(fs.readFileSync(path.join(dir, 'native.generated.json'), 'utf8'));
const faker = JSON.parse(fs.readFileSync(path.join(dir, 'faker.generated.json'), 'utf8').replace(/("seed"\s*:\s*)(-?\d+)/g, '$1"$2"'));
let checks=0;
function verify(ok, message){checks++;if(!ok)throw new Error(message);}
function sum(value){let result=0;[...value].reverse().forEach((c,i)=>{result+=(c==='M'?3:Number(c))*(i%2?3:1);});return result;}
function complete(body){const matches=[...'0123456789'].filter(c=>sum('9790'+body+c)%10===0);verify(matches.length===1,'unique control');return '9790'+body+matches[0];}
function mulberry(seed){let state=Number(BigInt.asUintN(32,BigInt(seed)));return()=>{state=(state+0x6D2B79F5)>>>0;let t=Math.imul(state^(state>>>15),state|1);t^=t+Math.imul(t^(t>>>7),t|61);return(t^(t>>>14))>>>0;};}
verify(native.schema_version===1&&faker.schema_version===1,'schemas');
verify(native.official_examples.length===5&&native.controls.length===10&&native.boundaries.length===20&&native.positional.length===32&&native.zero_boundaries.length===9,'populations');
verify(native.official_examples.map(x=>x.value).join(',')==='9790230671187,9790345246805,9790260000438,9790692006282,9790299102349','source specimens');
for(const value of [...native.official_examples.map(x=>x.value),...native.controls.map(x=>x.value),...native.boundaries.map(x=>x.value),...native.positional,...native.zero_boundaries]){
 verify(/^9790\d{9}$/.test(value)&&sum(value)%10===0,'modern arithmetic');
 verify(sum('M'+value.slice(4))%10===0&&sum(value)-sum('M'+value.slice(4))===30,'legacy M=3 weight3 same control');
 verify(complete(value.slice(4,12))===value,'control enumeration');
}
verify(new Set(native.controls.map(x=>x.control)).size===10,'all controls');
for(const row of native.boundaries){const lead=Number(row.value[4]);const size=lead===0?3:lead<4?4:lead<7?5:lead<9?6:7;verify(row.separated===`979-0-${row.value.slice(4,4+size)}-${row.value.slice(4+size,12)}-${row.value[12]}`,'range boundary');verify(row.legacy==='M'+row.value.slice(4),'legacy presentation');}
verify(sum('M345246805')===70&&sum('9790345246805')===100,'documentary discrepancy arithmetic');
verify(faker.rows.length===2008&&faker.local_draws===7&&new Set(faker.rows.map(x=>x.seed)).size===2008,'seed population');
const controls=new Set();
for(let i=0;i<faker.rows.length;i++){const row=faker.rows[i];if(i<2000)verify(row.seed===String(i),'ordered seed partition');let body='3',draws=[];const rng=mulberry(row.seed);for(let d=0;d<7;d++){const n=rng();draws.push(n);body+=Math.floor(n*10/4294967296);}verify(JSON.stringify(row.draws_u32)===JSON.stringify(draws),'draws '+row.seed);verify(row.ismn===complete(body),'output '+row.seed);controls.add(row.ismn[12]);}
verify(controls.size===10,'seed sweep all controls');
console.log(JSON.stringify({passed:true,checks,seeds:faker.rows.length,official_specimens:5,algorithms:['whole-code right-to-left1/3','enumerated control','Math.imul/BigInt uint32']}));
