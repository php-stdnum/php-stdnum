// SPDX-License-Identifier: MIT
// Independent JS BigInt/Math.imul arithmetic and optional actual PHP observations.
import fs from 'node:fs';
import path from 'node:path';
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import {fileURLToPath} from 'node:url';
import {spawnSync} from 'node:child_process';
const here = path.dirname(fileURLToPath(import.meta.url));
const args = process.argv.slice(2);
const php = args.includes('--php') ? args[args.indexOf('--php') + 1] : null;
const root = path.resolve(args.includes('--package') ? args[args.indexOf('--package') + 1] : path.join(here, '../../..'));
const folder = path.join(root, 'tests/Global/Gs1Keys');
const read = name => fs.readFileSync(path.join(folder, name), 'utf8');
const native = JSON.parse(read('native.generated.json'));
const fakerRaw = read('faker.generated.json');
const faker = JSON.parse(fakerRaw);
let checks = 0;
function eq(actual, expected, context) { assert.deepEqual(actual, expected, context); checks++; }
function checkDigit(body) {
  let first = 0, second = 0;
  [...body].reverse().forEach((c, n) => n % 2 === 0 ? first += Number(c) : second += Number(c));
  return String((1000 - (3 * first + second)) % 10);
}
function complete(body) { return body + checkDigit(body); }
function valid(value) { eq(checkDigit(value.slice(0, -1)), value.at(-1)); }
function words(seed) {
  let a = Number(BigInt(seed) & 0xffffffffn);
  return () => {
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return (t ^ (t >>> 14)) >>> 0;
  };
}
eq(native.schema_version, 1); eq(faker.schema_version, 1);
eq(native.cases.map(c => c.width), [13,18]); eq(faker.cases.map(c => c.width), [13,18]);
eq(native.official_gln.length, 3); eq(native.official_sscc.length, 5);
for (const row of [...native.official_gln, ...native.official_sscc]) valid(row.value);
valid(native.official_18_digit_control.value);
for (const c of native.cases) {
  eq(c.controls.map(r => r.digit), Array.from({length:10}, (_, i) => i));
  eq(c.positional.length, (c.width - 1) * 4); eq(c.all_zero, '0'.repeat(c.width));
  for (const row of [...c.controls, ...c.positional]) valid(row.value);
  for (const value of [c.leading_zero, c.all_zero, c.all_nine_body, ...c.prefix_samples, ...c.extension_values]) valid(value);
}
// Preserve the literal64-bit seed text before JavaScript Number can round it.
const tokens = [...fakerRaw.matchAll(/\[\s*(-?[0-9]+),\s*"([0-9]+)"\s*\]/g)].map(m => [m[1],m[2]]);
eq(tokens.length, 4016);
const seeds = Array.from({length:2000}, (_,i) => String(i)).concat(['-1','-42','2147483647','4294967295','4294967296','4294967338','-9223372036854775808','9223372036854775807']);
const request = {native:[],faker:[]};
const expectedNative = [];
function probe(id, value, compact, reason = null) { request.native.push({id,value}); expectedNative.push({compact,reason}); }
let token = 0;
for (const c of faker.cases) {
  eq(c.rows.length, 2008); eq(c.local_draws, c.width - 1);
  const id = c.width === 13 ? 'gln' : 'sscc';
  for (let i = 0; i < 2008; i++) {
    const [seed, expected] = tokens[token++]; eq(seed, seeds[i]);
    const rng = words(seed);
    let body = '';
    while (body.length < c.width - 1) body += String(Math.floor(rng() * 10 / 4294967296));
    eq(complete(body), expected, `${id}/${seed}`); valid(expected);
    request.faker.push({id,seed});
  }
}
for (const c of native.cases) {
  const id = c.width === 13 ? 'gln' : 'sscc';
  for (const row of [...c.controls, ...c.positional]) probe(id, row.value, row.value);
  for (const value of [c.leading_zero,c.all_zero,c.all_nine_body,...c.prefix_samples,...c.extension_values]) probe(id,value,value);
  const raw = '0'.repeat(c.width);
  probe(id,' \t\r\n\v\f'+raw+'\f\v\n\r\t ',raw);
  for (const value of ['',raw+'x','0 '+raw.slice(1),'0-'+raw.slice(1),'\u00a0'+raw,raw.slice(1)+'０',`(${c.width===13?'414':'00'})${raw}`,`https://id.gs1.org/${c.width===13?'414':'00'}/${raw}`]) probe(id,value,null,'invalid_format');
  for (const value of [raw.slice(1),raw+'0',(c.width===13?'414':'00')+raw]) probe(id,value,null,'invalid_length');
  const rng = words(736192 + c.width);
  // Actual PHP comparisons use20000 independently assembled arithmetic bodies.
  for (let n = 0; n < 10000; n++) {
    let body = '';
    while (body.length < c.width - 1) body += String(Math.floor(rng()*10/4294967296));
    const value=complete(body); probe(id,value,value);
    const wrong=body+String((Number(value.at(-1))+1)%10); probe(id,wrong,null,'invalid_checksum');
  }
}
let runtime = null;
if (php) {
  const child = spawnSync(php,[path.join(folder,'runtime-probe.php')],{input:JSON.stringify(request),encoding:'utf8',maxBuffer:64*1024*1024});
  eq(child.status,0,child.stderr); const observed=JSON.parse(child.stdout);
  eq(observed.native.length,expectedNative.length); eq(observed.faker.length,request.faker.length);
  for (let i=0;i<expectedNative.length;i++) eq(observed.native[i],expectedNative[i],`native/${i}`);
  for (let i=0;i<request.faker.length;i++) {
    const expected=tokens[i][1]; eq(observed.faker[i],{compact:expected,closure:expected},`faker/${i}`);
  }
  for (const [id,source] of Object.entries(observed.sources)) {
    const expectedPath=path.join(root,'src/Global',id==='gln'?'Gln.php':'Sscc.php');
    eq(source.path,fs.realpathSync(expectedPath));
    eq(source.sha256,crypto.createHash('sha256').update(fs.readFileSync(expectedPath)).digest('hex'));
  }
  runtime={php:observed.php,native_observations:expectedNative.length,faker_observations:request.faker.length,sources:observed.sources};
}
console.log(JSON.stringify({passed:true,independent_checks:checks,seeded_rows:tokens.length,arithmetic_bodies:20000,arithmetic:'separate reversed odd/evenbody accumulators,3*odd+even complement',rng:'independent JS Math.imul/exactBigIntseedtokens',runtime},null,2));
