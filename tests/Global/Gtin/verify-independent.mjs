// SPDX-License-Identifier: MIT
// Independent whole-fixture arithmetic/PRNG verification, no production PHP.
import fs from 'node:fs';
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import {fileURLToPath} from 'node:url';
const root = (process.argv[2] ?? fileURLToPath(new URL('../../../', import.meta.url))).replace(/\/?$/, '/');
const parse = name => JSON.parse(fs.readFileSync(root + 'tests/Global/Gtin/' + name));
const native = parse('native.generated.json'), faker = parse('faker.generated.json');
assert.equal(native.schema_version, 1);
assert.equal(faker.schema_version, 1);
assert.deepEqual(native.widths, [8, 12, 13, 14]);
assert.deepEqual(native.cases.map(row => row.width), native.widths);
assert.deepEqual(faker.cases.map(row => row.width), native.widths);
assert.equal(native.official_examples.length, 8);
assert.equal(native.padding_pairs.length, 3);
assert.equal(native.indicator_values.length, 10);
const requiredSeeds = Array.from({length:2000}, (_, i) => String(i)).concat([
  '-1', '-42', '2147483647', '4294967295', '4294967296', '4294967338',
  '-9223372036854775808', '9223372036854775807'
]);
let checks = 0, seeded = 0;
// Independent arithmetic: pair reversed body positions, three times first in
// each pair plus second, then complement. The final digit is never weighted.
function control(body) {
  const a = [...body].reverse().map(Number);
  let sum = 0;
  for (let i = 0; i < a.length; i += 2) sum += 3 * a[i] + (a[i + 1] ?? 0);
  return String((1000 - sum) % 10);
}
function valid(value) {
  assert.match(value, /^[0-9]+$/);
  assert.equal(value.at(-1), control(value.slice(0, -1)));
  checks++;
}
function stream(seedText) {
  let a = Number(BigInt(seedText) & 0xffffffffn);
  return () => {
    a |= 0;
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}
for (const row of native.official_examples) { assert.equal(row.value.length, row.width); valid(row.value); }
for (const row of native.padding_pairs) {
  assert.equal(row.value.padStart(14, '0'), row.padded); valid(row.value); valid(row.padded);
  assert.equal(row.padded.slice(14 - row.width), row.value); checks++;
}
for (const row of native.cases) {
  assert.equal(row.all_zero, '0'.repeat(row.width));
  assert.equal(row.leading_zero.length, row.width); assert.equal(row.leading_zero[0], '0');
  assert.equal(row.controls.length, 10); assert.equal(row.positional.length, (row.width - 1) * 4);
  valid(row.all_zero); valid(row.leading_zero);
  for (const key of ['controls', 'positional', 'prefix_values']) for (const v of row[key]) valid(v.value);
  assert.deepEqual(row.controls.map(x => x.digit).sort(), [0,1,2,3,4,5,6,7,8,9]); checks++;
}
for (const [index, value] of native.indicator_values.entries()) { assert.equal(value.length, 14); assert.equal(value[0], String(index)); valid(value); }
assert.equal(native.upce.text, '01234558'); valid(native.upce.text); valid(native.upce.gtin12);
// JS JSON numbers cannot preserve PHP_INT_MAX. Read the literal decimal seed
// tokens from the frozen bytes before JSON's Number coercion can round them.
const raw = fs.readFileSync(root + 'tests/Global/Gtin/faker.generated.json', 'utf8');
const seedTexts = [...raw.matchAll(/\[\s*(-?[0-9]+),\s*"([0-9]+)"\s*\]/g)].map(x => [x[1], x[2]]);
assert.equal(seedTexts.length, 4 * 2008);
let index = 0;
for (const row of faker.cases) {
  assert.equal(row.rows.length, 2008); assert.equal(row.local_draws, row.width - 1);
  assert.deepEqual(row.indicator_domain, row.width === 14 ? [1, 8] : null);
  for (let n = 0; n < row.rows.length; n++) {
    const [seed, expected] = seedTexts[index++];
    assert.equal(seed, requiredSeeds[n]); assert.equal(expected.length, row.width);
    const rng = stream(seed);
    let body = row.width === 14 ? String(1 + Math.floor(rng() * 8)) : '';
    while (body.length < row.width - 1) body += String(Math.floor(rng() * 10));
    assert.equal(body + control(body), expected, `${row.width}/${seed}`);
    valid(expected); seeded++;
  }
}
const observed = parse('observed-products.json'); assert.equal(observed.observations.length, 1);
valid(observed.observations[0].gtin14);
const fileNames = ['native.generated.json', 'faker.generated.json', 'observed-products.json'];
const result = {passed:true, independent_checks:checks, seeded_rows:seeded, widths:[8,12,13,14],
  checksums:'independent reversed digit-pair 3*a+b, complement',
  prng:'independent JavaScript Math.imul with exact BigInt seed token normalization',
  fixture_sha256:Object.fromEntries(fileNames.map(name => [name,crypto.createHash('sha256').update(fs.readFileSync(root+'tests/Global/Gtin/'+name)).digest('hex')]))};
console.log(JSON.stringify(result,null,2));
