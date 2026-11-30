#!/usr/bin/env node
// SPDX-License-Identifier: MIT
// Independent JS/BigInt/Math.imul reader. Never imports PHP production code.
import fs from 'node:fs';
import assert from 'node:assert/strict';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const directory = path.dirname(fileURLToPath(import.meta.url));
const native = JSON.parse(fs.readFileSync(path.join(directory, 'native.generated.json'), 'utf8'));
const fakerText = fs.readFileSync(path.join(directory, 'faker.generated.json'), 'utf8');
// JSON numeric seeds outside safe JS integers are preserved as decimal strings.
const faker = JSON.parse(fakerText.replace(/"seed": (-?\d+)/g, '"seed": "$1"'));
let checks = 0;
const check = (condition) => { assert(condition); checks++; };
const control = body => {
  let sum = 1n;
  for (let i = 0; i < 9; i++) sum += BigInt(body[i]) * BigInt(i + 1);
  return String((10n - sum % 10n) % 10n);
};
const firstWord = seed => {
  let a = Number(BigInt.asUintN(32, BigInt(seed)));
  a = (a + 0x6D2B79F5) | 0;
  let t = Math.imul(a ^ a >>> 15, 1 | a);
  t ^= t + Math.imul(t ^ t >>> 7, 61 | t);
  return (t ^ t >>> 14) >>> 0;
};
check(native.schema_version === 1);
check(native.identity === 'International Standard Musical Work Code');
check(native.weights.join(',') === '1,2,3,4,5,6,7,8,9');
check(native.work_range.join(',') === '000000001,999999999');
check(native.official_examples.length === 1);
check(native.controls.length === 10);
check(native.positional.length === 36);
check(native.boundaries.length === 16);
check(native.official_examples[0].value === 'T0345246801');
check(native.official_examples[0].body_sum === 178);
check(native.official_examples[0].prefix_sum === 179);
check(native.usage_discrepancy.value === 'T3452468001');
check(native.usage_discrepancy.prefix_sum === 147);
check(native.usage_discrepancy.expected_control === '3');
for (const value of [native.official_examples[0].value, ...native.controls.map(r => r.value), ...native.positional, ...native.boundaries]) {
  check(/^T[0-9]{10}$/.test(value));
  check(BigInt(value.slice(1, 10)) >= 1n);
  check(control(value.slice(1, 10)) === value[10]);
}
check(native.controls.map(r => r.control).sort().join('') === '0123456789');
check(control('000000000') === '9');
check(control('000000001') === '0');
check(control('999999999') === '4');
check(faker.rows.length === 2010);
for (const [index, row] of faker.rows.entries()) {
  if (index < 2000) check(row.seed === String(index));
  const draw = firstWord(row.seed);
  const body = String(1n + BigInt(draw) * 999999999n / 4294967296n).padStart(9, '0');
  check(row.draws_u32.length === 1 && row.draws_u32[0] === draw);
  check(row.iswc === 'T' + body + control(body));
  check(body.length === 9 && BigInt(body) >= 1n && BigInt(body) <= 999999999n);
}
console.log(JSON.stringify({checks, seeds: faker.rows.length, result: 'PASS'}));
