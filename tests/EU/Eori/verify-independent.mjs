// SPDX-License-Identifier: MIT
// Independent JS Math.imul/BigInt fixture reader; imports no PHP implementation.
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const dir = path.dirname(fileURLToPath(import.meta.url));
const read = name => JSON.parse(fs.readFileSync(path.join(dir, name), 'utf8').replace(/("seed"\s*:\s*)(-?\d+)/g, '$1"$2"'));
const native = read('native.generated.json');
const faker = read('faker.generated.json');
const sources = read('source-vectors.json');
let checks = 0;
function verify(condition, message) { checks++; if (!condition) throw new Error(message); }
function words(seed) {
  let state = Number(BigInt.asUintN(32, BigInt(seed)));
  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let n = Math.imul(state ^ (state >>> 15), state | 1);
    n ^= n + Math.imul(n ^ (n >>> 7), n | 61);
    return (n ^ (n >>> 14)) >>> 0;
  };
}
const eu = new Set('AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE'.split(' '));
function envelope(input) {
  if (Buffer.byteLength(input, 'utf8') > 128) return 'input_too_large';
  const raw = input.replace(/^[ \t\n\r\v\f]+|[ \t\n\r\v\f]+$/g, '');
  if (!/^[A-Za-z]{2}[\x21-\x7E]*$/.test(raw)) return 'invalid_format';
  const prefix = raw.slice(0, 2).toUpperCase();
  if (!eu.has(prefix) && prefix !== 'GB' && prefix !== 'XI') return 'invalid_component';
  const length = raw.length - 2;
  if ((prefix === 'GB' || prefix === 'XI') ? length < 12 || length > 15 : length < 1 || length > 15) return 'invalid_length';
  if ((prefix === 'GB' || prefix === 'XI') && !/^[0-9]+$/.test(raw.slice(2))) return 'invalid_format';
  return null;
}
verify(native.rows.length === 8942, 'native row population');
verify(faker.rows.length === 2009, 'seed row population');
verify(new Set(faker.rows.map(x => x.seed)).size === 2009, 'distinct seed population');
verify(sources.eu_prefixes.length === 27 && sources.eu_prefixes.every(x => eu.has(x)), 'EU source prefix population');
for (const row of native.rows) {
  const reason = envelope(row.input);
  verify(reason === row.reason, 'native envelope differs');
  const raw = row.input.replace(/^[ \t\n\r\v\f]+|[ \t\n\r\v\f]+$/g, '');
  const canonical = reason === null ? raw.slice(0, 2).toUpperCase() + raw.slice(2) : null;
  verify(canonical === row.compact, 'native canonical differs');
}
for (const row of [...sources.official, ...sources.constructed]) verify(envelope(row.value) === null, 'source vector envelope differs');
for (const row of faker.rows) {
  const next = words(row.seed);
  let body = '';
  for (let i = 0; i < 12; i++) body += String(Math.floor(next() * 10 / 4294967296));
  verify(body === row.body, 'independent seed differs');
  verify(/^[0-9]{12}$/.test(body), 'ordinary source-qualified numeric subset');
}
console.log(JSON.stringify({passed: true, checks, native_rows: native.rows.length, seed_rows: faker.rows.length}));
