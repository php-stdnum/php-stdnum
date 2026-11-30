#!/usr/bin/env node
// SPDX-License-Identifier: MIT
// Independent fixture reader only; production execution remains in native Pest tests.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import path from 'node:path';

const args = process.argv.slice(2);
assert.ok(args.length === 0 || (args.length === 1 && args[0] === '--self-test') || (args.length === 2 && args[0] === '--fixture-root'));
const root = args[0] === '--fixture-root' ? args[1] : path.dirname(fileURLToPath(import.meta.url));
const load = name => JSON.parse(readFileSync(path.join(root, name), 'utf8').replace(/"seed": (-?[0-9]+)/g, '"seed": "$1"'));
const native = load('native.generated.json');
const faker = load('faker.generated.json');
const remainder = body => {
  assert.match(body, /^[A-Z]{3}[UJZ][0-9]{6}$/);
  let residue = 0;
  for (const char of [...body].reverse()) {
    const ascii = char.charCodeAt(0);
    const rank = ascii - 55;
    const value = ascii >= 65 ? rank + Math.floor((rank - 1) / 10) : +char;
    residue = (residue * 2 + value) % 11;
  }
  return residue;
};
const verifyValue = value => {
  assert.match(value, /^[A-Z]{3}[UJZ][0-9]{7}$/);
  assert.equal(+value[10], remainder(value.slice(0, 10)) % 10);
};
const mulberry = seed => {
  let state = Number(BigInt(seed) & 0xffffffffn) >>> 0;
  return () => {
    state = (state + 0x6D2B79F5) >>> 0;
    let t = Math.imul(state ^ (state >>> 15), state | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return (t ^ (t >>> 14)) >>> 0;
  };
};
const verify = (n, f) => {
  assert.equal(n.schema_version, 1);
  assert.deepEqual(n.official, ['BICU1234565', 'ABZU0012343', 'ZEPU0037255']);
  for (const [name, count] of [['owners', 78], ['serials', 60], ['categories', 3], ['controls', 10], ['remainders', 11], ['boundaries', 5]]) assert.equal(n[name].length, count);
  assert.equal(n.controls.map(x => x[10]).join(''), '0123456789');
  assert.equal(n.categories.map(x => x[3]).join(''), 'UJZ');
  for (let position = 0; position < 3; position++) assert.equal(n.owners.slice(position * 26, (position + 1) * 26).map(x => x[position]).join(''), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
  for (const value of [...n.official, ...n.owners, ...n.serials, ...n.categories, ...n.controls, ...n.boundaries]) verifyValue(value);
  for (const [index, row] of n.remainders.entries()) {
    assert.equal(row.remainder, index);
    assert.equal(remainder(row.value.slice(0, 10)), index);
    verifyValue(row.value);
  }
  assert.equal(f.schema_version, 1);
  assert.equal(f.algorithm, 'mulberry32');
  assert.equal(f.local_draws, 10);
  assert.equal(f.rows.length, 2008);
  for (const [index, row] of f.rows.entries()) {
    if (index < 2000) assert.equal(row.seed, String(index));
    const random = mulberry(row.seed);
    const draws = Array.from({length: 10}, random);
    assert.deepEqual(row.draws_u32, draws);
    const owner = draws.slice(0, 3).map(x => String.fromCharCode(65 + Math.floor(x * 26 / 2**32))).join('');
    const category = 'UJZ'[Math.floor(draws[3] * 3 / 2**32)];
    const serial = draws.slice(4).map(x => Math.floor(x * 10 / 2**32)).join('');
    const body = owner + category + serial;
    assert.equal(row.value, body + remainder(body) % 10);
  }
};
verify(native, faker);
if (args[0] === '--self-test') {
  const faults = [
    ['checksum', (n, _f) => { n.controls[0] = n.controls[0].slice(0, 10) + '1'; }],
    ['draw', (_n, f) => { f.rows[42].draws_u32[0] ^= 1; }],
    ['seed', (_n, f) => { f.rows[42].seed = '43'; }],
  ];
  for (const [name, apply] of faults) {
    const changedNative = structuredClone(native);
    const changedFaker = structuredClone(faker);
    apply(changedNative, changedFaker);
    assert.notDeepEqual([changedNative, changedFaker], [native, faker], 'Fault must be applied: ' + name);
    assert.throws(() => verify(changedNative, changedFaker), undefined, 'Reader must reject: ' + name);
    verify(native, faker);
  }
  console.log('Fixture reader discrimination:3 applied corruptions RED and restored GREEN.');
}
console.log('Independent Node fixture verification:3 official anchors,78owner positions,60serial positions,3categories,10controls,11residues,2008seeds; no PHP source execution.');
