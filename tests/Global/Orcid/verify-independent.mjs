#!/usr/bin/env node
// SPDX-License-Identifier: MIT
// Independent BigInt weights, unreduced ORCID recurrence and Math.imul PRNG.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const selected = process.argv.find(value => value.startsWith('--fixtures='));
const folder = selected ? selected.slice('--fixtures='.length) : here;
const native = JSON.parse(readFileSync(join(folder, 'native.generated.json'), 'utf8'));
const faker = JSON.parse(readFileSync(join(folder, 'faker.generated.json'), 'utf8'));
let checks = 0;
function same(actual, expected) { assert.deepEqual(actual, expected); checks++; }
function weighted(body) {
  assert.match(body, /^[0-9]{15}$/);
  const sum = [...body].reduce((total, digit, index) => total + BigInt(digit) * ((2n ** BigInt(15 - index)) % 11n), 0n);
  const candidates = Array.from({length: 11}, (_, value) => value).filter(value => (sum + BigInt(value)) % 11n === 1n);
  assert.equal(candidates.length, 1);
  return {sum: Number(sum), control: candidates[0] === 10 ? 'X' : String(candidates[0])};
}
function iterative(body) {
  const total = [...body].reduce((sum, digit) => (sum + Number(digit)) * 2, 0);
  const control = (12 - total % 11) % 11;
  return control === 10 ? 'X' : String(control);
}
function complete(body) { return body + weighted(body).control; }
function check(raw) {
  assert.match(raw, /^[0-9]{15}[0-9X]$/);
  same(complete(raw.slice(0, 15)), raw);
  same(iterative(raw.slice(0, 15)), raw[15]);
}
same(native.schema_version, 1);
same(native.identity, 'Open Researcher and Contributor ID');
same(native.registry_id, 'global.orcid');
same(native.control_standard, 'ISO/IEC 7064:2003 MOD 11-2');
same(native.comparison_standard, 'ISO 27729:2024 Annex A');
same(native.source_observed_date, '2026-11-10');
same(native.weights, Array.from({length: 15}, (_, index) => Number((2n ** BigInt(15 - index)) % 11n)));
same([native.body_width, native.canonical_width, native.check_weight, native.target_remainder], [15, 16, 1, 1]);
same(['official_examples','controls','residuals','positional','boundaries'].map(key => native[key].length), [3,11,11,150,17]);
same(native.official_examples.map(row => row.value), ['0000000218250097','0000000151093700','000000021694233X']);
same(native.official_examples.map(row => row.status), Array(3).fill('official_structural_illustration'));
same(native.official_examples.map(row => row.body_sum), [148,144,211]);
same(native.official_examples.map(row => row.control_value), [7,0,10]);
for (const row of native.official_examples) {
  check(row.value);
  same(weighted(row.value.slice(0,15)).sum, row.body_sum);
  same(row.complete_sum, row.body_sum + row.control_value);
  same(row.grouped, row.value.match(/.{4}/g).join('-'));
  same(row.uri, 'https://orcid.org/' + row.grouped);
}
same(native.controls.map(row => row.control), [...'0123456789X']);
same(native.residuals.map(row => row.body_remainder), Array.from({length:11}, (_, index) => index));
for (const row of [...native.controls,...native.residuals]) {
  check(row.value);
  same(row.body, row.value.slice(0,15));
  same(row.control, row.value[15]);
  same(row.control_value, row.control === 'X' ? 10 : Number(row.control));
  same(weighted(row.body).sum, row.body_sum);
  same(row.body_sum % 11, row.body_remainder);
}
for (const raw of [...native.positional,...native.boundaries]) check(raw);
same(native.typical_ranges, [['0000-0001-5000-0007','0000-0003-5000-0001'],['0009-0000-0000-0000','0009-0010-0000-0000']]);
same([native.sampling_prefix,native.sampling_body_min,native.sampling_body_max],['00000002','000000020000000','000000029999999']);
assert(BigInt(native.sampling_body_min) > 15000000n && BigInt(native.sampling_body_max) < 35000000n); checks++;
same(complete('000000012345678'), '0000000123456789');
same([faker.schema_version,faker.algorithm,faker.local_draws,faker.body_width,faker.prefix,faker.digit_range],[1,'mulberry32',7,15,'00000002',[0,9]]);
const seeds = [...Array(2000).keys(), -1,-42,2147483648,4294967295,4294967296,4294967338,'-9223372036854775808','9223372036854775807'];
same(faker.rows.length,seeds.length);
// JSON.parse loses precision at signed64 extremes: parse their literal seed tokens
// separately as BigInt, then match every position and use the exact integer token.
const encoded = readFileSync(join(folder,'faker.generated.json'),'utf8');
const exactSeeds = [...encoded.matchAll(/"seed": (-?[0-9]+)/g)].map(match => BigInt(match[1]));
same(exactSeeds,seeds.map(BigInt));
const controls = new Set();
for (let index=0;index<faker.rows.length;index++) {
  const row=faker.rows[index];
  let state=Number(BigInt.asUintN(32,exactSeeds[index]));
  let body='00000002';
  const words=[];
  for (let draw=0;draw<7;draw++) {
    state=(state+0x6D2B79F5)>>>0;
    let word=Math.imul(state ^ state>>>15,state|1);
    word^=word+Math.imul(word^word>>>7,word|61);
    word=(word^word>>>14)>>>0;
    words.push(word);
    body+=String(Math.floor(word/4294967296*10));
  }
  same(row.draws_u32,words);
  same(row.orcid,complete(body));
  check(row.orcid);
  if(index<2000) controls.add(row.orcid[15]);
}
same([...controls].sort().join(''),'0123456789X');
// Independent dense bodies, without consulting either production parser.
for(let index=0;index<10000;index++) {
  const body=BigInt(index*7919+1234567).toString().padStart(15,'0');
  same(weighted(body).control,iterative(body));
}
process.stdout.write(JSON.stringify({status:'PASS',checks,seeds:faker.rows.length,local_draws:7,official_examples:3,dense_arithmetic_bodies:10000})+'\n');
