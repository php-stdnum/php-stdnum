#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independently evaluate Norwegian equations and arbitrary-precision mulberry32.

The PHP producer uses a source-only autoloader and emits every observation before
this program checks it. No production checksum or PRNG is used to derive expected
values. No identifier is sent to an authority or other network service.
"""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import calendar
import hashlib
import json
import subprocess
import time

MASK = (1 << 32) - 1
W1 = (3, 7, 6, 1, 8, 9, 4, 5, 2)
W2 = (5, 4, 3, 2, 7, 6, 5, 4, 3, 2)


def draws(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        value = ((state ^ (state >> 15)) * (state | 1)) & MASK
        value = (value ^ (value + (((value ^ (value >> 7)) * (value | 61)) & MASK))) & MASK
        yield (value ^ (value >> 14)) & MASK


def weighted(text, weights):
    return sum(int(d) * w for d, w in zip(text, weights))


def expected(seed, d_number):
    stream = draws(seed)
    year = next(stream) * 100 // (1 << 32)
    month = next(stream) * 12 // (1 << 32) + 1
    day = next(stream) * calendar.monthrange(2000 + year, month)[1] // (1 << 32) + 1
    start = next(stream) * 1000 // (1 << 32)
    for offset in range(1000):
        body = f'{day + (40 if d_number else 0):02}{month:02}{year:02}{(start + offset) % 1000:03}'
        first = -weighted(body, W1) % 11
        if first == 10:
            continue
        second = -weighted(body + str(first), W2) % 11
        if second != 10:
            return body + str(first) + str(second)
    raise AssertionError('independent finite candidate domain exhausted')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', choices=['8.3', '8.4', '8.5'])
    args = parser.parse_args()
    root = args.source.resolve()
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)
    script = Path(__file__).resolve().with_suffix('.php')
    vector_path = Path(__file__).with_name('vectors.json').resolve()
    vectors = json.loads(vector_path.read_bytes())['rows']
    assert len(vectors) == 2365

    def lane(version):
        started = time.monotonic()
        command = ['php' + version, str(script), str(root), str(vector_path)]
        child = subprocess.run(command, capture_output=True)
        (out / ('php' + version + '.stdout')).write_bytes(child.stdout)
        (out / ('php' + version + '.stderr')).write_bytes(child.stderr)
        assert child.returncode == 0 and not child.stderr, 'independent producer child failed'
        data = json.loads(child.stdout)
        checks = 0
        def check(condition, label):
            nonlocal checks
            checks += 1
            assert condition, label
        check(len(data['rows']) == 4014, 'complete two-type seed population')
        check({(row[0], row[1]) for row in data['rows']} == {(d, s) for d in (False, True) for s in [*range(2000), -(1 << 63), -(1 << 32), -1, 1 << 31, (1 << 32) - 1, 1 << 32, (1 << 63) - 1]}, 'exact seed/type population')
        for d_number, seed, value, positional, clock, omitted, reason, legacy_reason, canonical, raw, masked, after, before in data['rows']:
            check(value == expected(seed, d_number), 'independent mulberry32/formation ' + str(seed))
            check(value == positional == clock == omitted, 'seed arguments/ignored clocks ' + str(seed))
            check(len(value) == 11 and value.isascii() and value.isdigit(), 'eleven ASCII digits')
            check(reason is None and legacy_reason is None and canonical == raw == value, 'legacy/default canonical closure')
            check(masked == value[0] + '*' * 9 + value[-1], 'native mask')
            check(after == before, 'seeded exact global RNG state')
            check((weighted(value[:9], W1) + int(value[9])) % 11 == 0, 'independent first control')
            check((weighted(value[:10], W2) + int(value[10])) % 11 == 0, 'independent definite second control')
        check(len(data['unseeded']) == 2, 'both unseeded types')
        for d_number, seed, value, after, before in data['unseeded']:
            check(value == expected(seed, d_number), 'unseeded shared seed draw')
            check(after == before, 'unseeded postdraw exact RNG')
        check(set(data['verdicts']) == set(vectors), 'complete frozen equation observations')
        for label, row in vectors.items():
            value, structural, legacy, canonical = data['verdicts'][label]
            def reason(valid):
                return None if valid else ('InvalidChecksum' if row['component'] else 'InvalidComponent')
            check(value == row['value'], 'exact frozen input ' + label)
            check(structural == reason(row['structural']), 'source structural verdict ' + label)
            check(legacy == reason(row['legacy']), 'source legacy verdict ' + label)
            check(canonical == (value if row['structural'] else None), 'source canonical verdict ' + label)
        check(len(data['exceptions']) == 4, 'both native exception populations')
        for original, retained, reason, message, cause in data['exceptions']:
            check(reason == ('TooLarge' if len(original) > 128 else 'InvalidFormat'), 'exact native reason')
            check(retained == original if len(original) <= 128 else retained != original and len(retained) <= 128, 'bounded original input retention')
            check(cause is None and original not in message, 'fixed safe diagnostic/cause')
        check([entry['id'] for entry in data['metadata']] == ['no.fodselsnummer', 'no.d_nummer'], 'distinct registry identity')
        check(all(entry['iso'] == 'NO' and entry.get('kinds') == ['person', 'tax'] for entry in data['metadata']), 'purpose metadata without demographic inference')
        check(len(data['paths']) == 9 and all(Path(row['path']).is_relative_to(root / 'src') for row in data['paths'].values()), 'own physical source identities')
        check(time.monotonic() - started < 60, 'bounded independent execution')
        result = {'php': version, 'version': data['version'], 'source': str(root), 'seeds_per_type': 2007, 'seed_rows': 4014, 'vector_rows': len(vectors), 'checks': checks, 'source_paths': data['paths'], 'elapsed_seconds': time.monotonic() - started, 'observations_sha256': hashlib.sha256(child.stdout).hexdigest(), 'command': command}
        (out / ('php' + version + '.json')).write_text(json.dumps(result, indent=2) + '\n')
        print(version, checks, 'independent Norwegian checks GREEN', flush=True)
        return result

    versions = [args.php] if args.php else ['8.3', '8.4', '8.5']
    with ThreadPoolExecutor(len(versions)) as pool:
        results = list(pool.map(lane, versions))
    (out / 'result.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == '__main__':
    main()
