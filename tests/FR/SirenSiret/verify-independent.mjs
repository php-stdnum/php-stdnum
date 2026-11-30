// SPDX-License-Identifier: MIT
// Second reader: BigInt seed conversion, Math.imul stream, right-anchored
// lookup-table Luhn and direct complementary control. No PHP/library execution.
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const here = path.dirname(fileURLToPath(import.meta.url));
const twice = [0, 2, 4, 6, 8, 1, 3, 5, 7, 9];
function fullLuhn(value) {
    let sum = 0, double = false;
    for (let i = value.length - 1; i >= 0; i--) {
        const digit = Number(value[i]);
        sum += double ? twice[digit] : digit;
        double = !double;
    }
    return sum;
}
function finish(body) {
    let sum = 0, double = true;
    for (let i = body.length - 1; i >= 0; i--) {
        const digit = Number(body[i]);
        sum += double ? twice[digit] : digit;
        double = !double;
    }
    return body + String((10 - sum % 10) % 10);
}
function stream(seed) {
    let state = Number(BigInt.asUintN(32, BigInt(seed)));
    return (low, high) => {
        state = (state + 0x6D2B79F5) >>> 0;
        let temporary = Math.imul(state ^ state >>> 15, state | 1);
        temporary ^= temporary + Math.imul(temporary ^ temporary >>> 7, temporary | 61);
        return low + Math.floor(((temporary ^ temporary >>> 14) >>> 0) / 4294967296 * (high - low + 1));
    };
}
function assert(condition, message) { if (!condition) throw new Error(message); }
let comparisons = 0;
for (const id of ['siren', 'siret']) {
    const raw = fs.readFileSync(path.join(here, id + '-faker.generated.json'), 'utf8');
    // Preserve all signed 64-bit seed digits before JavaScript Number conversion.
    const rows = [...raw.matchAll(/\[\s*(-?\d+),\s*"([0-9]+)"\s*\]/g)];
    assert(rows.length === 2008, 'Complete independent seed population');
    for (const [, seed, expected] of rows) {
        const random = stream(seed);
        let body = random(10000000, 99999999);
        if (id === 'siret' && body === 35600000) body++;
        const siren = finish(String(body));
        const actual = id === 'siret' ? finish(siren + String(random(0, 9999)).padStart(4, '0')) : siren;
        assert(actual === expected, id + ' exact seed ' + seed);
        assert(fullLuhn(actual) % 10 === 0 && fullLuhn(siren) % 10 === 0, 'Independent full-code controls');
        comparisons++;
    }
}
const native = JSON.parse(fs.readFileSync(path.join(here, 'native.generated.json'), 'utf8'));
for (const key of ['siren_positives', 'siret_ordinary_positives', 'siren_controls', 'siret_controls']) {
    for (const value of native[key]) {
        assert(fullLuhn(value) % 10 === 0 && finish(value.slice(0, -1)) === value, key + ' ' + value);
        comparisons++;
    }
}
for (const value of native.invalid_embedded_siren) {
    assert(fullLuhn(value) % 10 === 0 && fullLuhn(value.slice(0, 9)) % 10 !== 0, 'Independent embedded SIREN fault');
    comparisons++;
}
for (const row of native.la_poste_constructed_cases) {
    const sum = [...row.value].reduce((total, digit) => total + Number(digit), 0);
    assert(row.luhn_sum === fullLuhn(row.value) && row.digit_sum === sum
        && row.valid === (fullLuhn(row.value) % 10 === 0 || sum % 5 === 0), 'Scoped La Poste control');
    comparisons++;
}
for (const value of native.modulo5_outside_la_poste) {
    assert(!value.startsWith('356000000') && [...value].reduce((total, digit) => total + Number(digit), 0) % 5 === 0
        && fullLuhn(value) % 10 !== 0, 'No general modulo-five escape hatch');
    comparisons++;
}
assert(fullLuhn(native.independent_nic_counterexample.slice(-5)) % 10 !== 0, 'NIC is not independently Luhn');
console.log(JSON.stringify({passed: true, comparisons, independentSeedRows: 4016, nativeNicCounterexample: native.independent_nic_counterexample}));
