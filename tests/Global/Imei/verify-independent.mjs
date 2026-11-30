#!/usr/bin/env node
// SPDX-License-Identifier: MIT
// Fixture verification only: PHP source execution belongs to NativeTest/FakerTest.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import path from 'node:path';
const arguments_ = process.argv.slice(2);
assert.ok(arguments_.length === 0 || (arguments_.length === 2 && arguments_[0] === '--fixture-root'));
const root = arguments_.length ? arguments_[1] : path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const load = (type, name) => JSON.parse(readFileSync(path.join(root, type, name), 'utf8'));
const checksum = body => {
  assert.match(body, /^[0-9]{14}$/);
  const double = [0, 2, 4, 6, 8, 1, 3, 5, 7, 9];
  let residue = 0;
  for (let i = 0; i < 14; i++) residue = (residue + (i % 2 ? double[+body[i]] : +body[i])) % 10;
  return body + (residue ? 10 - residue : 0);
};
const mulberry = seed => {
  let a = Number(BigInt(seed) & 0xffffffffn) >>> 0;
  return () => {
    a = (a + 0x6D2B79F5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return (t ^ (t >>> 14)) >>> 0;
  };
};
// JSON int64 tokens are read separately as BigInt so signed extreme seeds cannot round through Number.
const fixture = type => {
  const source = readFileSync(path.join(root, type, 'faker.generated.json'), 'utf8').replace(/"seed": (-?[0-9]+)/g, '"seed": "$1"');
  return JSON.parse(source);
};
const n = load('Imei', 'native.generated.json');
assert.equal(n.schema_version, 1);
assert.equal(n.official_examples.length, 1);
assert.equal(n.official_examples[0].body, '26053179311383');
assert.equal(n.official_examples[0].sum, 53);
assert.equal(n.official_examples[0].imei, '260531793113837');
assert.equal(n.controls.length, 10);
assert.equal(n.positional.length, 126);
assert.equal(n.boundaries.length, 10);
assert.equal(n.controls.map(row => row.control).join(''), '0123456789');
for (const raw of [n.official_examples[0].imei, ...n.controls.map(row => row.imei), ...n.positional.map(row => row.imei), ...n.boundaries]) {
  assert.equal(checksum(raw.slice(0, 14)), raw);
}
assert.equal(checksum(n.rfc.network.slice(0, 14)), n.rfc.checked);
assert.notEqual(n.rfc.network, n.rfc.checked);
const sv = load('Imeisv', 'native.generated.json');
assert.equal(sv.schema_version, 1);
assert.equal(sv.official_examples.length, 1);
assert.equal(sv.official_examples[0].imeisv, '9042015602576342');
assert.equal(sv.official_examples[0].source_urn, 'urn:gsma:imei:90420156-025763-0;svn=42');
assert.equal(sv.boundaries.length, 600);
assert.equal(sv.positional.length, 144);
for (const row of sv.boundaries) {
  assert.match(row.imeisv, /^[0-9]{16}$/);
  assert.equal(row.imeisv, row.tac + row.snr + row.svn);
  assert.equal(row.tac.length, 8);
  assert.equal(row.snr.length, 6);
  assert.equal(row.svn.length, 2);
  assert.equal(row.reserved, row.svn === '99');
  assert.equal(row.imei, checksum(row.tac + row.snr));
}
for (const raw of sv.positional) assert.match(raw, /^[0-9]{16}$/);
for (const type of ['Imei', 'Imeisv']) {
  const f = fixture(type);
  assert.equal(f.schema_version, 1);
  assert.equal(f.algorithm, 'mulberry32');
  assert.equal(f.local_draws, type === 'Imei' ? 14 : 15);
  assert.equal(f.rows.length, 2008);
  for (const [index, row] of f.rows.entries()) {
    if (index < 2000) assert.equal(row.seed, String(index));
    const random = mulberry(row.seed);
    const draws = Array.from({length: f.local_draws}, random);
    assert.deepEqual(row.draws_u32, draws);
    const body = draws.slice(0, 14).map(x => Math.floor(x * 10 / 2**32)).join('');
    const expected = type === 'Imei' ? checksum(body) : body + String(Math.floor(draws[14] * 99 / 2**32)).padStart(2, '0');
    assert.equal(row[type.toLowerCase()], expected);
    if (type === 'Imeisv') assert.ok(+expected.slice(14) <= 98);
  }
}
console.log('Independent Node fixture verification: AnnexB/RFC anchors,10 controls,126+144 positions,600 SVN boundaries,4016 exact seeds; no PHP source execution.');
