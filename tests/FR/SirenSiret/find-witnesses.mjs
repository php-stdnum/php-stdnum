// SPDX-License-Identifier: MIT
// Optional rerunnable search for boundary/excluded-body stream witnesses.
// This never calls a production implementation or an authority service.
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
function bits(state) {
    let value = Math.imul(state ^ state >>> 15, state | 1);
    value ^= value + Math.imul(value ^ value >>> 7, value | 61);
    return (value ^ value >>> 14) >>> 0;
}
const wanted = new Set([10000000, 99999999, 35600000]);
const found = [];
let zeroSequence = null, maximumSequence = null;
for (let seed = 0; seed < 4294967296 && (wanted.size || zeroSequence === null || maximumSequence === null); seed++) {
    const first = (seed + 0x6D2B79F5) >>> 0;
    const body = 10000000 + Math.floor(bits(first) / 4294967296 * 90000000);
    const sequence = Math.floor(bits((first + 0x6D2B79F5) >>> 0) / 4294967296 * 10000);
    if (wanted.has(body)) { found.push([seed, body]); wanted.delete(body); }
    if (sequence === 0 && zeroSequence === null) zeroSequence = seed;
    if (sequence === 9999 && maximumSequence === null) maximumSequence = seed;
}
if (wanted.size || zeroSequence === null || maximumSequence === null) throw new Error('Incomplete witness population');
const result = {bodyWitnesses: found, zeroSequence, maximumSequence};
const output = path.join(path.dirname(fileURLToPath(import.meta.url)), 'seed-witnesses.generated.json');
fs.writeFileSync(output, JSON.stringify(result, null, 2) + '\n');
console.log(JSON.stringify(result));
