#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Compare actual full regional/customs/global/banking detection populations in physical trees.

python3 tests/Differential/CommonSet/compare-scopes.py --base=BASE_TREE \
 --head=HEAD_TREE --inputs=COMMON_INPUTS --out=FRESH_EXTERNAL_DIRECTORY
Both streams retain complete opaque Candidate payloads and actual CandidateList
outcomes. Each runtime first detects applied physical faults in the scoped validators and
exact restoration. No network, source projection or authority lookup is used.
"""
import argparse
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
import gzip
import hashlib
import itertools
import json
from pathlib import Path
import shutil
import subprocess

SCRIPT = Path(__file__).resolve().with_suffix('.php')
FAULT_TYPES = {r'Stdnum\DE\Wkn', r'Stdnum\Global\Cusip', r'Stdnum\Global\Figi', r'Stdnum\EU\Eori', r'Stdnum\AR\Cvu', r'Stdnum\Global\Sedol', r'Stdnum\MX\Clabe', r'Stdnum\US\Rtn'}
SCOPES = ['country:EU', 'country:GB', 'country:RO', 'region:eu', 'region:eea',
          'region:schengen', 'kind:customs', 'of:customs:eu', 'global', 'kind:bank']


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def read(path):
    with gzip.open(path, 'rt') as stream:
        for line in stream:
            yield json.loads(line)


def compare(before, after, inputs, expected_by_scope, added):
    scopes = {scope: Counter() for scope in SCOPES}
    collisions = {}
    rows = changed = 0
    expected = iter((kind, scope, value) for scope in SCOPES for kind, value in
                    [('resolve', None)] + [('value', value) for value in inputs])
    for a, b, key in itertools.zip_longest(read(before), read(after), expected):
        if a is None or b is None or key is None:
            raise RuntimeError('A scoped capture is incomplete or contains extra observations.')
        kind, scope, value = key
        if a[:2] != [kind, scope] or b[:2] != [kind, scope]:
            raise RuntimeError('The scoped observations lost alignment or ordering.')
        rows += 1
        expected_added = expected_by_scope[scope]
        if kind == 'resolve':
            if a[2] is None or b[2] is None or [c for c in b[2] if c not in added] != a[2]:
                raise RuntimeError('An original resolved scope changed or was unavailable.')
            if set(b[2]) - set(a[2]) != expected_added:
                raise RuntimeError('A scope acquired an incorrect added identifier population.')
        else:
            if a[2] != value or b[2] != value or a[3] is None or b[3] is None:
                raise RuntimeError('A scoped input or existing scope changed or was omitted.')
            old, new = a[3]['candidates'], b[3]['candidates']
            if [c for c in new if c['id'] not in added] != old:
                raise RuntimeError('An original candidate payload or relative order changed.')
            if len({c['id'] for c in new}) != len(new):
                raise RuntimeError('A scoped candidate was duplicated.')
            if any(c['id'] in added and c['id'] not in expected_added for c in new) or (not expected_added and a != b):
                raise RuntimeError('An added identifier leaked into an unrelated scope.')
            stats = scopes[scope]
            stats['rows'] += 1
            inserted = [c['id'] for c in new if c['id'] in added]
            for klass in inserted:
                stats['added_' + klass] += 1
                collisions.setdefault(klass, Counter()).update(c['id'] for c in old)
            stats['added'] += len(inserted)
            stats['empty_became_matching'] += int(not old and bool(new))
            stats['best_changed'] += int(a[3]['best'] != b[3]['best'])
            stats['top_changed'] += int(a[3]['top'] != b[3]['top'])
            stats['ambiguous_became_true'] += int(not a[3]['ambiguous'] and b[3]['ambiguous'])
            stats['ambiguous_became_false'] += int(a[3]['ambiguous'] and not b[3]['ambiguous'])
            positions = {c['id']: i for i, c in enumerate(new)}
            for i, candidate in enumerate(old):
                delta = positions[candidate['id']] - i
                if delta < 0:
                    raise RuntimeError('An old candidate moved upward after an insertion.')
                stats['old_absolute_moves'] += int(delta != 0)
        if a != b:
            changed += 1
            scopes[scope]['changed'] += 1
    if rows != len(SCOPES) * (len(inputs) + 1):
        raise RuntimeError('The complete scoped denominator changed.')
    return {'observations_each': rows, 'changed': changed, 'scopes': scopes,
            'collision_occurrences': collisions, 'old_candidate_changes': 0}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--base', type=Path, required=True)
    parser.add_argument('--head', type=Path, required=True)
    parser.add_argument('--inputs', type=Path, required=True)
    parser.add_argument('--added', action='append', default=[], metavar='CLASS',
                        help='Expected additional class in the candidate registry; repeat per addition.')
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    base, head, out = args.base.resolve(), args.head.resolve(), args.out.resolve()
    inputs_path = args.inputs.resolve()
    inputs = json.loads(inputs_path.read_text())
    if out.exists() or base == head or any(root == out or root in out.parents for root in [base, head]):
        raise RuntimeError('Use distinct physical sources and a fresh external output.')
    if not isinstance(inputs, list) or not inputs or inputs != sorted(set(inputs)):
        raise RuntimeError('Use a complete sorted unique input corpus.')
    out.mkdir(parents=True)

    # Resolve expectations from the public manifests and membership tables.
    # Compare the declared additions independently of the detection output.
    specification = r"""require $argv[1].'/vendor/autoload.php';
$regions=[];
foreach(Stdnum\Region::cases() as $region) $regions[$region->value]=array_column($region->members(),'value');
echo json_encode([Stdnum\Registry\Registry::all(),$regions],JSON_THROW_ON_ERROR);"""
    baseline, _ = json.loads(subprocess.check_output(['php8.4', '-r', specification, str(base)]))
    manifest, regions = json.loads(subprocess.check_output(['php8.4', '-r', specification, str(head)]))
    classes = [row['class'] for row in baseline]
    current = [row['class'] for row in manifest]
    if len(set(current)) != len(current) or [c for c in current if c in classes] != classes:
        raise RuntimeError('A baseline class was removed, repeated or reordered.')
    declared = sorted(set(current) - set(classes))
    if sorted(args.added) != declared:
        raise RuntimeError('Candidate registry additions differ from --added.')
    regions['eu'].append('EU')
    added = set(declared)
    expected = {scope: set() for scope in SCOPES}
    for row in manifest:
        klass = row['class']
        if klass not in added:
            continue
        facets = row.get('kinds', [row['kind']])
        country = row['iso']
        for scope in SCOPES:
            match = (scope == 'country:' + str(country)
                     or (scope.startswith('region:') and country in regions[scope.split(':')[1]])
                     or (scope.startswith('kind:') and scope.split(':')[1] in facets)
                     or (scope == 'of:customs:eu' and 'customs' in facets and country in regions['eu'])
                     or (scope == 'global' and row.get('scheme') == 'global'))
            if match:
                expected[scope].add(klass)

    def execute(php, source, corpus, capture, role, label, directory):
        command = [php, str(SCRIPT), str(source), str(corpus), str(capture), role]
        child = subprocess.run(command, capture_output=True)
        (directory / (label + '.stdout')).write_bytes(child.stdout)
        (directory / (label + '.stderr')).write_bytes(child.stderr)
        (directory / (label + '-command.json')).write_text(json.dumps(command) + '\n')
        if child.returncode or child.stderr:
            raise RuntimeError('Scoped producer failed: ' + label)
        receipt = json.loads(child.stdout)
        if receipt['capture_sha256'] != digest(capture):
            raise RuntimeError('The actual scoped capture digest changed.')
        return receipt

    def lane(version):
        php = shutil.which('php' + version)
        if php is None:
            raise RuntimeError('A required PHP runtime is absent.')
        folder = out / ('php' + version)
        folder.mkdir()
        control = folder / 'control-source'
        control.mkdir()
        for component in ['src', 'resources', 'vendor']:
            if any(p.is_symlink() for p in (head / component).rglob('*')):
                raise RuntimeError('Scoped sources must be physical.')
            shutil.copytree(head / component, control / component)
        small = folder / 'control-inputs.json'
        small_values = ['000000000000000', '0000000000000000', 'DE135792460', 'BICU1234565', 'DEAU0000000', 'GB123456789000', 'XI123456789000']
        pan_vectors = json.loads((head / 'tests/Global/PaymentCardPan/native.generated.json').read_bytes())
        small_values.extend(pan_vectors['official_examples'])
        rtn_vectors = json.loads((head / 'tests/US/Rtn/native.generated.json').read_bytes())
        small_values.extend(row['value'] for row in rtn_vectors['official_examples'])
        cvu_vectors = json.loads((head / 'tests/AR/Cvu/native.generated.json').read_bytes())
        sedol_vectors = json.loads((head / 'tests/Global/Sedol/native.generated.json').read_bytes())
        small_values.extend(cvu_vectors['controls'][:2])
        small_values.extend(sedol_vectors['official_positive'])
        figi_vectors = json.loads((head / 'tests/Global/Figi/native.generated.json').read_bytes())
        clabe_vectors = json.loads((head / 'tests/MX/Clabe/native.generated.json').read_bytes())
        small_values.extend(figi_vectors['official'][:2])
        small_values.extend(clabe_vectors['controls'][:2])
        small_values.extend(['000000', '837649128'])
        small_values = list(dict.fromkeys(small_values))
        small.write_text(json.dumps(small_values))
        clean_capture = folder / 'control-clean.jsonl.gz'
        clean = execute(php, control, small, clean_capture, 'head', 'control-clean', folder)
        source_controls = []
        for source_class in sorted(FAULT_TYPES):
            fault_file = control / ('src/' + source_class.removeprefix('Stdnum\\').replace('\\', '/') + '.php')
            original = fault_file.read_bytes()
            old = b'try {\n            return new self($value);'
            new = b'try {\n            return null;'
            if original.count(old) != 1:
                raise RuntimeError('The exact scoped source fault anchor changed.')
            label = source_class.rsplit('\\', 1)[-1]
            try:
                damaged = original.replace(old, new)
                fault_file.write_bytes(damaged)
                if fault_file.read_bytes() != damaged:
                    raise RuntimeError('The scoped source fault did not apply.')
                fault_capture = folder / ('control-fault-' + label + '.jsonl.gz')
                fault = execute(php, control, small, fault_capture, 'head', 'control-fault-' + label, folder)
                if fault['native_source_paths'][source_class]['sha256'] != digest(fault_file):
                    raise RuntimeError('The scoped fault executed different source.')
                changed = sum(a != b for a, b in zip(read(clean_capture), read(fault_capture)))
                if changed < (6 if source_class == r'Stdnum\EU\Eori' else 2):
                    raise RuntimeError('The scoped instrument did not detect its applied source fault.')
            finally:
                fault_file.write_bytes(original)
            if fault_file.read_bytes() != original:
                raise RuntimeError('Scoped source restoration failed.')
            restored_capture = folder / ('control-restored-' + label + '.jsonl.gz')
            restored = execute(php, control, small, restored_capture, 'head', 'control-restored-' + label, folder)
            if list(read(clean_capture)) != list(read(restored_capture)):
                raise RuntimeError('The restored scoped capture changed.')
            source_controls.append({'class': source_class, 'changed': changed, 'applied_sha256': fault['native_source_paths'][source_class]['sha256'],
                                    'clean_sha256': clean['native_source_paths'][source_class]['sha256'], 'exact_restored_green': True})
        baseline_control = folder / 'control-base.jsonl.gz'
        execute(php, base, small, baseline_control, 'base', 'control-base', folder)
        compare(baseline_control, clean_capture, small_values, expected, added)
        clean_rows = list(read(clean_capture))
        reader_controls = []
        for name in ['old-payload', 'truncated', 'unregistered-candidate']:
            damaged_rows = json.loads(json.dumps(clean_rows))
            if name == 'truncated':
                damaged_rows.pop()
            else:
                selected = next(row for row in damaged_rows if row[0] == 'value' and row[3] is not None
                                and any(c['id'] not in added for c in row[3]['candidates']))
                candidate = next(c for c in selected[3]['candidates'] if c['id'] not in added)
                candidate['name' if name == 'old-payload' else 'id'] += '-physical-reader-fault'
            damaged_capture = folder / ('reader-' + name + '.jsonl.gz')
            with gzip.open(damaged_capture, 'wt') as stream:
                for row in damaged_rows:
                    stream.write(json.dumps(row) + '\n')
            try:
                compare(baseline_control, damaged_capture, small_values, expected, added)
            except RuntimeError as error:
                reader_controls.append({'name': name, 'rejected': str(error), 'capture_sha256': digest(damaged_capture)})
            else:
                raise RuntimeError('A physical scoped-reader fault was not rejected: ' + name)
        if len(reader_controls) != 3:
            raise RuntimeError('The complete scoped-reader control population changed.')
        captures = {}
        receipts = {}
        with ThreadPoolExecutor(2) as pool:
            def arm(role):
                source = base if role == 'base' else head
                capture = folder / (role + '.jsonl.gz')
                return role, capture, execute(php, source, inputs_path, capture, role, role, folder)
            for role, capture, receipt in pool.map(arm, ['base', 'head']):
                captures[role], receipts[role] = capture, receipt
        summary = compare(captures['base'], captures['head'], inputs, expected, added)
        summary.update({'php': subprocess.check_output([php, '-r', 'echo PHP_VERSION;'], text=True),
            'applied_source_controls': source_controls, 'exact_restored_green': True, 'reader_controls': reader_controls,
            'source_paths_distinct': all(receipts['base']['native_source_paths'][c]['path'] != receipts['head']['native_source_paths'][c]['path']
                                         for c in receipts['base']['native_source_paths']),
            'receipts': receipts})
        (folder / 'result.json').write_text(json.dumps(summary, indent=2) + '\n')
        print(version, summary['observations_each'], 'scoped observations; original candidates exact', flush=True)
        return summary

    with ThreadPoolExecutor(3) as pool:
        results = list(pool.map(lane, ['8.3', '8.4', '8.5']))
    (out / 'result.json').write_text(json.dumps({'passed': True, 'inputs': len(inputs),
        'inputs_sha256': digest(inputs_path), 'producer_sha256': digest(SCRIPT),
        'reader_sha256': digest(Path(__file__)), 'runtimes': results}, indent=2) + '\n')


if __name__ == '__main__':
    main()
