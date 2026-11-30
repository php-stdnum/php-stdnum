// SPDX-License-Identifier: MIT
// Independent full-code sums, control enumeration and JavaScript PRNG reader.
// node tests/Global/Issn/verify-independent.mjs PACKAGE_ROOT
import fs from 'node:fs';
import path from 'node:path';
const root = path.resolve(process.argv[2] ?? '.');
const dir = path.join(root, 'tests/Global/Issn');
const native = JSON.parse(fs.readFileSync(path.join(dir, 'native.generated.json'), 'utf8'));
const faker = JSON.parse(fs.readFileSync(path.join(dir, 'faker.generated.json'), 'utf8').replace(/("seed"\s*:\s*)(-?\d+)/g, '$1"$2"'));
let checks = 0;
function verify(ok, name) { checks++; if (!ok) throw new Error('Independent ISSN assertion: ' + name); }
function serialSum(value) {
  if (!/^[0-9]{7}[0-9X]$/.test(value)) return NaN;
  let sum = 0;
  for (let i = 0; i < 8; i++) sum += (value[i] === 'X' ? 10 : Number(value[i])) * (8 - i);
  return sum;
}
function serial(body) {
  for (const control of '0123456789X') if (serialSum(body + control) % 11 === 0) return body + control;
  throw new Error('Missing independent ISSN control');
}
function gs1Sum(value) {
  let sum = 0;
  for (let i = 0; i < value.length; i++) sum += Number(value[i]) * (i % 2 === 0 ? 1 : 3);
  return sum;
}
function commercial(body) {
  for (const control of '0123456789') if (gs1Sum(body + control) % 10 === 0) return body + control;
  throw new Error('Missing independent GS1 control');
}
function mulberry(seed) {
  let state = Number(BigInt.asUintN(32, BigInt(seed)));
  return () => {
    state = (state + 0x6D2B79F5) >>> 0;
    let t = Math.imul(state ^ (state >>> 15), state | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return (t ^ (t >>> 14)) >>> 0;
  };
}
verify(native.schema_version === 1 && faker.schema_version === 1, 'schemas');
verify(native.official_examples.length === 5 && native.controls.length === 11, 'source and control populations');
verify(native.positional.length === 28 && native.zero_boundaries.length === 8 && native.leading9.length === 2, 'boundary populations');
verify(native.conversions.length === 80, 'conversion population');
verify(native.official_examples.map(row => row.value).join(',') === '03178471,1050124X,1092003X,21623546,15487180', 'exact source specimens');
for (const row of native.official_examples) {
  verify(serialSum(row.value) % 11 === 0, 'official control');
  verify(row.printed === row.value.slice(0, 4) + '-' + row.value.slice(4), 'official human form');
}
verify(new Set(native.controls.map(row => row.control)).size === 11, 'every control including X and zero');
for (const row of native.controls) verify(serialSum(row.value) % 11 === 0 && row.value.at(-1) === row.control, 'control endpoint');
for (const value of [...native.positional, ...native.zero_boundaries, ...native.leading9]) verify(serialSum(value) % 11 === 0, 'structural boundary');
for (const row of native.conversions) {
  verify(serialSum(row.issn) % 11 === 0 && /^[0-9]{2}$/.test(row.variant), 'conversion input');
  verify(row.gtin13 === commercial('977' + row.issn.slice(0, 7) + row.variant), '977 placement and new control');
  verify(serial(row.gtin13.slice(3, 10)) === row.issn && row.gtin13.slice(10, 12) === row.variant, 'reverse arithmetic retains separate variant');
}
const discrepancy = native.gs1_discrepancy;
verify(discrepancy.source_issn === '0174736X' && serialSum(discrepancy.source_issn) % 11 !== 0, 'malformed source input');
verify(discrepancy.body_sum === serialSum('01747360') && discrepancy.body_sum === 118, 'ISSN weighted body sum118');
verify(discrepancy.constructed_correction === serial('0174736') && discrepancy.constructed_correction === '01747363', 'constructed correction without assignment');
verify(discrepancy.gtin13 === commercial('977017473600'), 'source commercial control5');
verify(discrepancy.gs1_body_sum === gs1Sum(discrepancy.gtin13.slice(0, 12)), 'GS1 body sum read from both actual sides');
verify(faker.local_draws === 7 && faker.algorithm === 'mulberry32' && faker.rows.length === 2008, 'Faker population and draw contract');
verify(new Set(faker.rows.map(row => row.seed)).size === 2008, 'exact unique seeds');
const controls = new Set();
for (let index = 0; index < faker.rows.length; index++) {
  const row = faker.rows[index];
  if (index < 2000) verify(row.seed === String(index), 'ordered seed partition');
  const random = mulberry(row.seed), draws = []; let body = '';
  for (let position = 0; position < 7; position++) {
    const draw = random(); draws.push(draw);
    body += Math.floor(draw * (position === 0 ? 9 : 10) / 4294967296);
  }
  verify(JSON.stringify(draws) === JSON.stringify(row.draws_u32), 'exact seven local draws for ' + row.seed);
  verify(row.issn === serial(body), 'independent control and PRNG output for ' + row.seed);
  controls.add(row.issn.at(-1));
}
verify(controls.size === 11, 'seed sweep includes every check character');
console.log(JSON.stringify({passed: true, checks, seeds: faker.rows.length, official_specimens: native.official_examples.length,
  algorithms: {issn: 'complete eight-character weighted sum and enumerate control', gtin: 'whole thirteen-digit paired1/3 sum and enumerate control', seed: 'JavaScript Math.imul and BigInt uint32'},
  gs1_body_sum: gs1Sum(discrepancy.gtin13.slice(0, 12))}));
