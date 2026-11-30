#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Compare all 107 existing Fakers in independent source trees, with a real fault."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import hashlib
import json
import subprocess
import os
import argparse
import shutil

SCRIPT = Path(__file__).resolve().parent
EXPECTED_CLASSES = 107
# The existing non-country cases are frozen independently of registry growth.
# EU country-option keys are derived from the selected 111 registry entries below.
EXPECTED_OBSERVATIONS = 245637
EXPECTED_NONCOUNTRY_CASES = 245169
NONCOUNTRY_KEYS_SHA256 = 'f1f5414a5810011b6cf10e95937d13bf8f417ace28e2cf9698a38cc58d175ec9'
EXPECTED_COUNTRY_KEYS = set()
p = argparse.ArgumentParser(description=__doc__)
p.add_argument('base', type=Path)
p.add_argument('head', type=Path)
p.add_argument('out', type=Path)
p.add_argument('--php', default='php8.4', help='PHP binary used by both independent arms.')
a = p.parse_args()
PHP = shutil.which(a.php)
if PHP is None:
    raise RuntimeError('Requested PHP binary is unavailable: ' + a.php)
BASE = a.base.resolve()
HEAD = a.head.resolve()
HERE = a.out.resolve()
HERE.mkdir(parents=True, exist_ok=True)
assert BASE != HEAD
POPULATION = HERE / 'faker-classes.json'
QUERY = r'''require 'vendor/autoload.php'; $out=[];
foreach (Stdnum\Registry\Registry::all() as $e) {
 if (is_a($e['class'],Stdnum\Contract\Fakeable::class,true)) $out[]=$e['class'];
} sort($out); echo json_encode($out,JSON_THROW_ON_ERROR);'''


def arm(label, tree):
    output = HERE / ('faker-' + label + '.jsonl')
    p = subprocess.run([PHP, str(SCRIPT / 'faker-arm.php'), str(tree),
                        str(POPULATION), str(output)], capture_output=True)
    (HERE / ('faker-' + label + '.stderr')).write_bytes(p.stderr)
    if p.returncode or p.stderr:
        raise RuntimeError(f'{label}: exit {p.returncode} or diagnostics; see stderr artifact')
    paths = json.loads(p.stdout)
    (HERE / ('faker-' + label + '-paths.json')).write_bytes(p.stdout)
    classes = json.loads(POPULATION.read_text())
    assert set(paths) == set(classes) and len(paths) == EXPECTED_CLASSES
    assert all(Path(v['path']).resolve().is_relative_to(tree / 'src') for v in paths.values())
    rows = output.read_bytes().splitlines()
    observations = [json.loads(row) for row in rows]
    keys = [tuple(row[:2]) for row in observations]
    assert len(keys) == len(set(keys)) and len(rows) == EXPECTED_OBSERVATIONS
    country_keys = {key for key in keys if key[1].startswith('country:')}
    noncountry_keys = [list(key) for key in keys if not key[1].startswith('country:')]
    assert country_keys == EXPECTED_COUNTRY_KEYS
    assert len(noncountry_keys) == EXPECTED_NONCOUNTRY_CASES
    encoded_keys = json.dumps(noncountry_keys, separators=(',', ':')).encode()
    assert hashlib.sha256(encoded_keys).hexdigest() == NONCOUNTRY_KEYS_SHA256
    assert all(sum(c == klass and case.startswith('seed:') for c, case in keys) == 2000 for klass in classes)
    assert all(isinstance(row[2][-1], dict) and type(row[2][-1].get('mt_rand_next')) is int
               and row[2][-1].get('reference_kind') in ['supplied', 'implicit-sampled', 'omitted']
               for row in observations)
    return paths, rows


def differences(left, right):
    assert len(left) == len(right) == EXPECTED_OBSERVATIONS
    assert [json.loads(r)[:2] for r in left] == [json.loads(r)[:2] for r in right]
    return [{'index': i, 'base': json.loads(a), 'head': json.loads(b)}
            for i, (a, b) in enumerate(zip(left, right)) if a != b]


def main():
    global EXPECTED_COUNTRY_KEYS
    population = json.loads((SCRIPT / 'original-population.json').read_bytes())
    common, classes = population['classes'], population['fakers']
    assert len(set(classes)) == EXPECTED_CLASSES and len(set(common)) == 111
    actual = []
    for tree in (BASE, HEAD):
        registered = json.loads(subprocess.check_output([PHP, '-r', QUERY], cwd=tree))
        assert [c for c in registered if c in classes] == classes
        actual.append(registered)
    assert [c for c in actual[1] if c in actual[0]] == actual[0]
    current = actual[1]
    new_fakers = sorted(set(current) - set(actual[0]))
    manifest_query = r"""require 'vendor/autoload.php';echo json_encode(Stdnum\Registry\Registry::all(),JSON_THROW_ON_ERROR);"""
    manifests = [json.loads(subprocess.check_output([PHP, '-r', manifest_query], cwd=tree)) for tree in (BASE, HEAD)]
    current_common = [row['class'] for row in manifests[1]]
    for manifest in manifests:
        assert [row['class'] for row in manifest if row['class'] in common] == common
    by_class = {entry['class']: entry for entry in manifests[0]}
    # Index aliases and global options even when their country values coincide.
    countries = [(by_class[klass]['iso'] or '') for klass in sorted(common) if klass not in [r'Stdnum\Global\Imo', r'Stdnum\Global\PaymentCardPan', r'Stdnum\Global\RfCreditorReference']] + ['EL', 'gr', 'de', '', 'XX', 'EU'] + [(by_class[klass]['iso'] or '') for klass in [r'Stdnum\Global\Imo', r'Stdnum\Global\PaymentCardPan', r'Stdnum\Global\RfCreditorReference']]
    maximum_seed = int(subprocess.check_output([PHP, '-r', 'echo PHP_INT_MAX;']))
    country_seeds = [0, 42, -1, maximum_seed]
    EXPECTED_COUNTRY_KEYS = {(r'Stdnum\EU\Vat', f'country:{index}:{country}:{seed}')
                             for index, country in enumerate(countries) for seed in country_seeds}
    assert len(EXPECTED_COUNTRY_KEYS) == 468
    assert EXPECTED_NONCOUNTRY_CASES + len(EXPECTED_COUNTRY_KEYS) == EXPECTED_OBSERVATIONS
    case_population = {'original_registry_classes': sorted(common), 'country_options': countries,
        'country_seeds': country_seeds, 'expected_country_keys': sorted(EXPECTED_COUNTRY_KEYS),
        'expected_noncountry_cases': EXPECTED_NONCOUNTRY_CASES,
        'noncountry_keys_sha256': NONCOUNTRY_KEYS_SHA256, 'expected_total': EXPECTED_OBSERVATIONS}
    (HERE / 'faker-case-population.json').write_text(json.dumps(case_population, indent=2) + '\n')
    common_file = HERE / 'common-classes.json'
    common_file.write_text(json.dumps(common)+'\n')
    os.environ['STDNUM_COMMON_CLASSES'] = str(common_file)
    POPULATION.write_text(json.dumps(classes, indent=2) + '\n')
    with ThreadPoolExecutor(2) as pool:
        before, after = list(pool.map(lambda item: arm(*item), [('base', BASE), ('head', HEAD)]))
    assert all(before[0][c]['path'] != after[0][c]['path'] for c in classes)

    # Prove that both runtime execution and comparison respond to an applied source fault.
    path = BASE / 'src/AT/Vat.php'
    original = path.read_bytes()
    old = b'$rng = Fake::rng($seed);'
    new = b'$rng = Fake::rng($seed === null ? null : $seed + 1);'
    assert original.count(old) == 1
    try:
        damaged = original.replace(old, new)
        path.write_bytes(damaged)
        assert path.read_bytes() == damaged
        applied_hash = hashlib.sha256(path.read_bytes()).hexdigest()
        assert applied_hash != hashlib.sha256(original).hexdigest()
        planted = arm('planted-base', BASE)
        assert planted[0]['Stdnum\\AT\\Vat']['sha256'] == applied_hash
        fault_changes = differences(before[1], planted[1])
        assert len(fault_changes) >= 2000
        (HERE / 'faker-planted-changes.json').write_text(json.dumps(fault_changes, indent=2) + '\n')
    finally:
        path.write_bytes(original)
    assert path.read_bytes() == original
    restored = arm('restored-base', BASE)
    assert restored[1] == before[1]
    changed = differences(before[1], after[1])
    (HERE / 'faker-changes.json').write_text(json.dumps(changed, indent=2) + '\n')
    if changed:
        raise RuntimeError(f'{len(changed)} Faker observations changed')
    kinds = [json.loads(r)[2][0] for r in before[1]]
    result = {'classes': classes, 'observations': len(before[1]),
              'values': kinds.count('value'), 'refusals': kinds.count('exception'),
              'changed': len(changed), 'unintended_changed': 0,
              'preserved_observations': EXPECTED_OBSERVATIONS - len(changed),
              'preserved_non_eu_classes': EXPECTED_CLASSES - 1, 'distinct_source_paths': True,
              'planted_source_changes': len(fault_changes), 'restored_byte_identically': True,
              'observation_schema': 2, 'country_case_keys': len(EXPECTED_COUNTRY_KEYS),
              'noncountry_case_keys': EXPECTED_NONCOUNTRY_CASES, 'case_population_independently_checked': True, 'rng_observation': 'exact post-fake mt_rand value',
              'clock_observation': 'supplied reference passed to clock-aware check; omitted clocks use a sampled UTC civil day',
              'php_binary': PHP, 'php_version': subprocess.check_output([PHP, '-r', 'echo PHP_VERSION;'], text=True),
              'base_tree': str(BASE), 'head_tree': str(HEAD), 'base_registry_types': len(manifests[0]), 'selected_registry_types': len(common),
              'head_registry_types': len(current_common), 'final_faker_population': len(current), 'new_fakers': new_fakers}
    (HERE / 'faker-result.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps({k: v for k, v in result.items() if k != 'classes'}, indent=2))


if __name__ == '__main__':
    main()
