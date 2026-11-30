#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Check TFN observations with independent decimal arithmetic and mulberry32.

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
FROZEN = 'bff95f34039233811b9ad713f25fb6a90ccf6c3639c7898534a71ede8d88ea3c'
VERSIONS = {'8.3': '8.3.36', '8.4': '8.4.27', '8.5': '8.5.12'}
SEEDS = [*range(2000), -(1 << 63), -(1 << 32), -42, -1, 1 << 31, (1 << 32) - 1, 1 << 32, (1 << 63) - 1]


def draws(seed):
    state = seed & MASK
    while True:
        state = (state + 0x6D2B79F5) & MASK
        mixed = ((state ^ (state >> 15)) * (state | 1)) & MASK
        mixed = (mixed ^ (mixed + (((mixed ^ (mixed >> 7)) * (mixed | 61)) & MASK))) & MASK
        yield (mixed ^ (mixed >> 14)) & MASK


WEIGHTS = [1, 4, 3, 7, 5, 8, 6, 9, 10]


def body_sum(body):
    return sum(int(digit) * weight for digit, weight in zip(body, WEIGHTS, strict=False))


def full_sum(value):
    return sum(int(digit) * weight for digit, weight in zip(value, WEIGHTS, strict=False))


def expected(seed):
    # Independent integer PRNG interpretation and exhaustive decimal controls.
    raw = next(draws(seed)) * 90_000_000 // (1 << 32) + 10_000_000
    body = str(raw)
    for candidate in [body, body[:7] + str((int(body[7]) + 1) % 10)]:
        for control in range(10):
            value = candidate + str(control)
            if full_sum(value) % 11 == 0:
                return value
    raise AssertionError('Finite TFN construction exhausted two candidates')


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
    assert hashlib.sha256(frozen.read_bytes()).hexdigest() == FROZEN, 'pre-code TFN fixture bytes changed'

    def lane(version):
        command = ['php' + version, str(observer), str(root), str(frozen)]
        child = subprocess.run(command, capture_output=True, timeout=60)
        (out / ('php' + version + '.stdout')).write_bytes(child.stdout)
        (out / ('php' + version + '.stderr')).write_bytes(child.stderr)
        assert child.returncode == 0 and not child.stderr, 'independent TFN observer child failed'
        data = json.loads(child.stdout)
        checks = 0

        def check(condition, label):
            nonlocal checks
            checks += 1
            assert condition, label

        check(data['version'] == VERSIONS[version], 'exact PHP runtime')
        check(len(data['seeds']) == 2008 and [row['seed'] for row in data['seeds']] == SEEDS, 'complete exact TFN seed population')
        for row in data['seeds']:
            seed = row['seed']
            check('error' not in row, 'structural Faker refused an independently constructible seed ' + str(seed))
            value = row['value']
            check(value == expected(seed), 'independent one-draw finite body/control ' + str(seed))
            check(re.fullmatch(r'[1-9][0-9]{8}', value) is not None, 'nine ASCII digits within generator subset')
            check(full_sum(value) % 11 == 0, 'independent full-number MOD11 congruence')
            check(row['positional'] == row['normalized'] == row['other_clock'] == row['omitted_clock'] == value, 'seed argument and ignored-clock contracts')
            check(row['canonical'] == row['raw'] == value and row['reason'] is None, 'canonical parse closure')
            check(row['masked'] == value[0] + '*' * 7 + value[-1], 'seven-middle-digit native mask')
            check(row['separated'] == ' '.join((value[:3], value[3:6], value[6:])), 'exact 3-3-3 native presentation')
            check(row['before_rng'] == row['after_rng'], 'exact seeded global RNG state')
        row = data['unseeded']
        check('error' not in row and row['value'] == expected(row['seed']), 'unseeded shared seed draw')
        check(row['after_rng'] == row['before_rng'], 'unseeded exact next global RNG observations')
        check(len(data['vectors']) == 13 and len(data['historical']) == 3, 'complete frozen TFN checksum/width population')
        all_vectors = data['vectors'] | data['historical']
        for label, row in data['vectors'].items():
            value = row['input']
            check(body_sum(value[:8]) == row['sum'] and row['sum'] % 11 == row['control'] == int(value[-1]), 'independent frozen body/control ' + label)
            check(full_sum(value) == row['full'] and full_sum(value) % 11 == 0, 'independent frozen full congruence ' + label)
        for label, row in data['historical'].items():
            value = row['input']
            check(len(value) == 8 and full_sum(value) == row['sum'] and row['sum'] % 11 == 0, 'direct first-eight weights ' + label)
        for label, row in all_vectors.items():
            value = row['input']
            check(row['reason'] is None and row['canonical'] == value, 'frozen positive observation ' + label)
            check(row['masked'] == value[0] + '*' * (len(value) - 2) + value[-1], 'frozen complete mask ' + label)
            check(row['separated'] == ' '.join((value[:3], value[3:6], value[6:])), 'frozen separation ' + label)
        check(len(data['mutations']) == 1269, 'complete all-position digit mutation population')
        check(len({(r[0], r[1], r[2]) for r in data['mutations']}) == 1269, 'unique mutation keys')
        for label, position, digit, value, reason, canonical in data['mutations']:
            original = all_vectors[label]['input']
            check(value == original[:position] + str(digit) + original[position + 1:] and str(digit) != original[position], 'observed applied input mutation')
            check(full_sum(value) % 11 != 0 and reason == 'InvalidChecksum' and canonical is None, 'independent single-position refusal')
        check(len(data['presentations']) == 11, 'complete frozen presentation population')
        for label, row in data['presentations'].items():
            encoded, canonical, masked, separated, reason, actual, actual_mask, actual_separation = row
            supplied = base64.b64decode(encoded).strip(b' \t\n\r\v\f')
            check(re.fullmatch(rb'[0-9]{8,9}|[0-9]{3} [0-9]{3} [0-9]{2,3}', supplied) is not None, 'declared exact grouping ' + label)
            check(reason is None and actual == canonical and actual_mask == masked and actual_separation == separated, 'exact canonical/native forms ' + label)
        check(len(data['invalid']) == 80, 'complete frozen invalid population and original-input bound')
        for label, (encoded, expected_reason, reason, canonical) in data['invalid'].items():
            check(reason == expected_reason and canonical is None, 'exact frozen reason precedence ' + label)
            supplied = base64.b64decode(encoded)
            if expected_reason == 'InvalidChecksum':
                compact = supplied.replace(b' ', b'').decode('ascii')
                check(full_sum(compact) % 11 != 0, 'independent refused checksum ' + label)
        check(data['metadata']['id'] == 'au.tfn' and data['metadata']['iso'] == 'AU' and data['metadata']['kinds'] == ['tax', 'company', 'person'], 'registry identity/purpose without holder inference')
        check(len(data['paths']) == 9, 'complete own-source reflected population')
        for record in data['paths'].values():
            path = Path(record['path'])
            check(path.resolve().is_relative_to(root / 'src') and hashlib.sha256(path.read_bytes()).hexdigest() == record['sha256'], 'actual own source path and observed bytes')
        result = {'php': version, 'version': data['version'], 'source': str(root), 'seed_rows': len(data['seeds']), 'vectors': len(data['vectors']), 'historical': len(data['historical']), 'mutations': len(data['mutations']), 'invalid': len(data['invalid']), 'checks': checks, 'paths': data['paths'], 'command': command, 'observations_sha256': hashlib.sha256(child.stdout).hexdigest()}
        (out / ('php' + version + '.json')).write_text(json.dumps(result, indent=2) + '\n')
        print(version, checks, 'independent TFN checks GREEN', flush=True)
        return result

    versions = [args.php] if args.php else list(VERSIONS)
    with ThreadPoolExecutor(len(versions)) as pool:
        results = list(pool.map(lane, versions))
    (out / 'result.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == '__main__':
    main()
