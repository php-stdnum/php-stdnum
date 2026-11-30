#!/usr/bin/env node
// SPDX-License-Identifier: MIT
// Independent JS BigInt/Math.imul equations and fixture reader; no PHP imports.
import fs from 'node:fs';
import path from 'node:path';
import assert from 'node:assert/strict';
import {fileURLToPath} from 'node:url';
const directory = path.dirname(fileURLToPath(import.meta.url));
const native = JSON.parse(fs.readFileSync(path.join(directory, 'native.generated.json'), 'utf8'));
const faker = JSON.parse(fs.readFileSync(path.join(directory, 'faker.generated.json'), 'utf8').replace(/"seed": (-?\d+)/g, '"seed": "$1"'));
let checks = 0;
const check = condition => { assert(condition); checks++; };
const control = body => {
  // Position weights are independently derived as powers of two from the right.
  let sum = 0n;
  for (let i = 0; i < 15; i++) sum += BigInt(body[i]) * (2n ** BigInt(15 - i) % 11n);
  const candidate = (1n - sum % 11n + 11n) % 11n;
  return candidate === 10n ? 'X' : String(candidate);
};
const iterative = body => {
  let remainder = 0;
  for (const digit of body) remainder = (2 * (remainder + Number(digit))) % 11;
  const result = (12 - remainder) % 11;
  return result === 10 ? 'X' : String(result);
};
const sample = seed => {
  let state = Number(BigInt.asUintN(32, BigInt(seed)));
  let body = '';
  const draws = [];
  for (let i = 0; i < 15; i++) {
    state = (state + 0x6D2B79F5) | 0;
    let word = Math.imul(state ^ state >>> 15, state | 1);
    word ^= word + Math.imul(word ^ word >>> 7, word | 61);
    const draw = (word ^ word >>> 14) >>> 0;
    draws.push(draw);
    body += String(BigInt(draw) * 10n / 4294967296n);
  }
  return {value: body + control(body), draws};
};
check(native.schema_version === 1 && native.standard === 'ISO 27729:2024' && native.edition === 2);
check(native.body_width === 15 && native.canonical_width === 16 && native.check_weight === 1 && native.target_remainder === 1);
check(native.weights.join(',') === '10,5,8,4,2,1,6,3,7,9,10,5,8,4,2');
check(native.official_examples.length === 1 && native.controls.length === 11 && native.residuals.length === 11 && native.positional.length === 150 && native.boundaries.length === 16);
const official = native.official_examples[0];
check(official.value === '1422458635730476' && official.printed === 'ISNI 1422 4586 3573 0476' && official.status === 'structural_illustration');
check(official.body_sum === 314 && official.control === 6 && official.complete_sum === 320 && official.remainder === 1 && 320 % 11 === 1);
check(native.controls.map(r => r.control).join('') === '0123456789X');
check(native.residuals.map(r => r.body_remainder).join(',') === '0,1,2,3,4,5,6,7,8,9,10');
for (const value of [official.value, ...native.controls.map(r => r.value), ...native.positional, ...native.boundaries]) {
  check(/^[0-9]{15}[0-9X]$/.test(value));
  check(control(value.slice(0, 15)) === value[15]);
  check(iterative(value.slice(0, 15)) === value[15]);
}
for (let suffix = 0; suffix < 10000; suffix++) {
  const body = String(suffix).padStart(15, '0');
  check(control(body) === iterative(body));
}
check(control('000000000000000') === '1');
check(control('000000000000001') === 'X');
check(control('000000000000006') === '0');
check(faker.rows.length === 2008 && faker.algorithm === 'mulberry32' && faker.local_draws === 15 && faker.body_width === 15);
for (const [index, row] of faker.rows.entries()) {
  if (index < 2000) check(row.seed === String(index));
  const expected = sample(row.seed);
  check(row.draws_u32.length === 15 && row.draws_u32.every((draw, i) => draw === expected.draws[i]));
  check(row.isni === expected.value);
  check(iterative(row.isni.slice(0, 15)) === row.isni[15]);
}
console.log(JSON.stringify({status: 'PASS', checks, seeds: faker.rows.length, required_seeds: 2000, arithmetic_bodies: 10000}));
