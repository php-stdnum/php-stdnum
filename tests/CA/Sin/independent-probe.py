#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Check SIN observations with independent decimal arithmetic and mulberry32.

The PHP observer uses only the selected physical src tree. It emits complete
observations, including generated-value refusals, before any result is trusted.
No production checksum or PRNG derives an expectation; no network is used.
"""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import base64
import hashlib
import json
import re
import subprocess

MASK = (1 << 32) - 1
FROZEN = '988c6d4fa0d2702741f0682b8118436f303c8a2315688d11d95c1c3c1b628c80'
VERSIONS = {'8.3': '8.3.36', '8.4': '8.4.27', '8.5': '8.5.12'}
SEEDS = [*range(2000), -(1 << 63), -(1 << 32), -42, -1, 1 << 31, (1 << 32) - 1, 1 << 32, (1 << 63) - 1]


def draws(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        mixed = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed = (mixed ^ (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & MASK))) & MASK
        yield (mixed ^ (mixed >> 14)) & MASK


def body_sum(body):
    return sum(sum(map(int, str(int(digit) * (1 if index % 2 == 0 else 2)))) for index, digit in enumerate(body))


def full_sum(value):
    return sum((product // 10) + (product % 10) for offset, digit in enumerate(reversed(value)) for product in [int(digit) * (1 if offset % 2 == 0 else 2)])


def expected(seed):
    stream = draws(seed)
    prefix = next(stream) * 7 // (1 << 32) + 1
    tail = next(stream) * 10_000_000 // (1 << 32)
    body = f'{prefix}{tail:07}'
    return body + str(-body_sum(body) % 10)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', choices=VERSIONS)
    args = parser.parse_args()
    root = args.source.resolve()
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)
    observer = Path(__file__).with_suffix('.php').resolve()
    frozen = Path(__file__).with_name('TestVectors.php').resolve()
    assert hashlib.sha256(frozen.read_bytes()).hexdigest() == FROZEN, 'pre-code SIN fixture bytes changed'

    def lane(version):
        command = ['php' + version, str(observer), str(root), str(frozen)]
        child = subprocess.run(command, capture_output=True, timeout=60)
        (out / ('php' + version + '.stdout')).write_bytes(child.stdout)
        (out / ('php' + version + '.stderr')).write_bytes(child.stderr)
        assert child.returncode == 0 and not child.stderr, 'independent SIN observer child failed'
        data = json.loads(child.stdout)
        checks = 0

        def check(condition, label):
            nonlocal checks
            checks += 1
            assert condition, label

        check(data['version'] == VERSIONS[version], 'exact PHP runtime')
        check(len(data['seeds']) == 2008 and [row['seed'] for row in data['seeds']] == SEEDS, 'complete exact SIN seed population')
        for row in data['seeds']:
            seed = row['seed']
            check('error' not in row, 'structural Faker refused an independently constructible seed ' + str(seed))
            value = row['value']
            check(value == expected(seed), 'independent two-draw seed/body/control ' + str(seed))
            check(re.fullmatch(r'[1-7][0-9]{8}', value) is not None, 'nine ASCII digits within generator subset')
            check(full_sum(value) % 10 == 0, 'independent full-number Luhn congruence')
            check(row['positional'] == row['normalized'] == row['other_clock'] == row['omitted_clock'] == value, 'seed argument and ignored-clock contracts')
            check(row['canonical'] == row['raw'] == value and row['reason'] is None, 'canonical parse closure')
            check(row['masked'] == value[0] + '*' * 7 + value[-1], 'seven-middle-digit native mask')
            check(row['separated'] == '-'.join((value[:3], value[3:6], value[6:])), 'exact 3-3-3 native presentation')
            check(row['before_rng'] == row['after_rng'], 'exact seeded global RNG state')
        row = data['unseeded']
        check('error' not in row and row['value'] == expected(row['seed']), 'unseeded shared seed draw')
        check(row['after_rng'] == row['before_rng'], 'unseeded exact next global RNG observations')
        check(len(data['vectors']) == 17, 'complete frozen SIN controls and policy branches')
        for label, row in data['vectors'].items():
            value = row['input']
            check(body_sum(value[:8]) == row['sum'] and str(-row['sum'] % 10) == row['control'] == value[-1], 'independent frozen body sum ' + label)
            check(full_sum(value) % 10 == 0, 'independent frozen full congruence ' + label)
            check(row['reason'] is None and row['canonical'] == value, 'frozen positive observation ' + label)
            check(row['masked'] == value[0] + '*' * 7 + value[-1], 'frozen mask ' + label)
            check(row['separated'] == '-'.join((value[:3], value[3:6], value[6:])), 'frozen separation ' + label)
        check(len(data['mutations']) == 17 * 9 * 9, 'complete all-position single-digit mutation population')
        check(len({(r[0], r[1], r[2]) for r in data['mutations']}) == 17 * 9 * 9, 'unique mutation keys')
        for label, position, digit, value, reason, canonical in data['mutations']:
            original = data['vectors'][label]['input']
            check(value == original[:position] + str(digit) + original[position + 1:] and str(digit) != original[position], 'observed applied input mutation')
            check(full_sum(value) % 10 != 0 and reason == 'InvalidChecksum' and canonical is None, 'independent single-position refusal')
        check(len(data['presentations']) == 10, 'complete frozen presentation population')
        for label, row in data['presentations'].items():
            encoded, canonical, masked, separated, reason, actual, actual_mask, actual_separation = row
            supplied = base64.b64decode(encoded).strip(b' \t\n\r\v\f')
            check(re.fullmatch(rb'[0-9]{9}|[0-9]{3}([ -])[0-9]{3}\1[0-9]{3}', supplied) is not None, 'source-qualified grouping ' + label)
            check(reason is None and actual == canonical and actual_mask == masked and actual_separation == separated, 'exact canonical/native forms ' + label)
        check(len(data['invalid']) == 75, 'complete frozen invalid population and original-input bound')
        for label, (encoded, expected_reason, reason, canonical) in data['invalid'].items():
            check(reason == expected_reason and canonical is None, 'exact frozen reason precedence ' + label)
            supplied = base64.b64decode(encoded)
            if expected_reason == 'InvalidChecksum':
                compact = supplied.replace(b'-', b'').replace(b' ', b'').decode('ascii')
                check(full_sum(compact) % 10 != 0, 'independent refused checksum ' + label)
        check(data['metadata']['id'] == 'ca.sin' and data['metadata']['iso'] == 'CA' and data['metadata']['kinds'] == ['person', 'tax'], 'registry identity/purpose without holder inference')
        check(len(data['paths']) == 8, 'complete own-source reflected population')
        for record in data['paths'].values():
            path = Path(record['path'])
            check(path.resolve().is_relative_to(root / 'src') and hashlib.sha256(path.read_bytes()).hexdigest() == record['sha256'], 'actual own source path and observed bytes')
        result = {'php': version, 'version': data['version'], 'source': str(root), 'seed_rows': len(data['seeds']), 'vectors': len(data['vectors']), 'mutations': len(data['mutations']), 'invalid': len(data['invalid']), 'checks': checks, 'paths': data['paths'], 'command': command, 'observations_sha256': hashlib.sha256(child.stdout).hexdigest()}
        (out / ('php' + version + '.json')).write_text(json.dumps(result, indent=2) + '\n')
        print(version, checks, 'independent SIN checks GREEN', flush=True)
        return result

    versions = [args.php] if args.php else list(VERSIONS)
    with ThreadPoolExecutor(len(versions)) as pool:
        results = list(pool.map(lane, versions))
    (out / 'result.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == '__main__':
    main()
