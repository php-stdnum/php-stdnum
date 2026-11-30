#!/usr/bin/env node
// SPDX-License-Identifier: MIT
// Independent fixture reader; no PHP execution or IMO assignment query.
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
const control = body => {
  assert.match(body, /^[0-9]{6}$/);
  let running = 0;
  let sum = 0;
  for (const char of body) {
    running += +char;
    sum += running;
  }
  return (sum + running) % 10;
};
const verifyValue = value => {
  assert.match(value, /^[0-9]{7}$/);
  assert.equal(+value[6], control(value.slice(0, 6)));
};
const random = seed => {
  let state = Number(BigInt(seed) & 0xffffffffn) >>> 0;
  return () => {
    state = (state + 0x6D2B79F5) >>> 0;
    let word = Math.imul(state ^ (state >>> 15), state | 1);
    word ^= word + Math.imul(word ^ (word >>> 7), word | 61);
    return (word ^ (word >>> 14)) >>> 0;
  };
};
const verify = (n, f) => {
  assert.equal(n.schema_version, 1);
  assert.deepEqual(n.official, ['7654329']);
  assert.equal(control('765432'), 9);
  assert.equal(control('871234'), 8);
  assert.equal(n.conflicting_illustration, '8712345');
  assert.equal(n.conflicting_sum, 128);
  assert.equal(n.controls.length, 10);
  assert.equal(n.positions.length, 60);
  assert.equal(n.boundaries.length, 5);
  assert.equal(n.controls.map(value => value[6]).join(''), '0123456789');
  for (let position = 0; position < 6; position++) assert.equal(n.positions.slice(position * 10, (position + 1) * 10).map(value => value[position]).join(''), '0123456789');
  for (const value of [...n.official, ...n.positions, ...n.controls, ...n.boundaries]) verifyValue(value);
  assert.equal(f.schema_version, 1);
  assert.equal(f.algorithm, 'mulberry32');
  assert.equal(f.local_draws, 6);
  assert.equal(f.rows.length, 2008);
  for (const [index, row] of f.rows.entries()) {
    if (index < 2000) assert.equal(row.seed, String(index));
    const draw = random(row.seed);
    const words = Array.from({length: 6}, draw);
    assert.deepEqual(row.draws_u32, words);
    const body = String(1 + Math.floor(words[0] * 9 / 2**32)) + words.slice(1).map(word => Math.floor(word * 10 / 2**32)).join('');
    assert.equal(row.value, body + control(body));
    assert.match(row.value, /^[1-9][0-9]{6}$/);
  }
};
verify(native, faker);
if (args[0] === '--self-test') {
  const faults = [
    ['control', n => { n.controls[0] = n.controls[0].slice(0, 6) + '1'; }],
    ['draw', (_n, f) => { f.rows[42].draws_u32[0] ^= 1; }],
    ['seed', (_n, f) => { f.rows[42].seed = '43'; }],
  ];
  for (const [name, apply] of faults) {
    const changedNative = structuredClone(native);
    const changedFaker = structuredClone(faker);
    apply(changedNative, changedFaker);
    assert.notDeepEqual([changedNative, changedFaker], [native, faker], 'Applied fault required: ' + name);
    assert.throws(() => verify(changedNative, changedFaker), undefined, 'Reader must reject ' + name);
    verify(native, faker);
  }
  console.log('Fixture reader discrimination:3 applied corruptions RED and restored GREEN.');
}
console.log('Independent Node IMO fixtures:7654329,conflicting8712345,60positions,10controls,5boundaries,2008seeds; no PHP execution.');
