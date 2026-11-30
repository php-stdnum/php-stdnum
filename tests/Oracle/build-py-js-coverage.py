#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Inventory pinned public distributions without installing dependencies.

Only anonymous HTTPS downloads are used, on explicit --download. Archives stay
in the caller's external cache, never this repository. Imported modules cannot
open sockets. No validator, network verifier, registry lookup or Faker is called.
Source signals are discovery aids, never normative rules or semantic equivalence.
"""
from __future__ import annotations
import argparse
import ast
import collections
import hashlib
import importlib
import io
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tarfile
import tempfile
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
HERE = Path(__file__).resolve().parent
PINS = {
    'python': {'version': '2.2', 'commit': '52d316200c347b4f3d2b61a77ce746f3d28a3815',
               'url': 'https://files.pythonhosted.org/packages/15/7f/96c2b9de6024353177dc6139c33730d5ac25877bc33215515d6b95b84555/python_stdnum-2.2.tar.gz',
               'sha256': 'e95fcfa858a703d4a40130cb3eaac133c60d8808a7f3c98efeedac968c2479b9',
               'bytes': 1311813, 'license': 'LGPL-2.1-or-later', 'expected_modules': 338, 'expected_validators': 244},
    'javascript': {'version': '1.16.0', 'commit': 'c9b0b954ba054297733b887f875b4fefd9f8b38b',
                   'url': 'https://registry.npmjs.org/stdnum/-/stdnum-1.16.0.tgz',
                   'sha256': '46e3d9674de46058f19e260b0bb90ec7605857c4937d6a43fa1a1f88831c664c',
                   'bytes': 399749, 'license': 'MIT', 'expected_modules': 520, 'expected_validators': 360},
    'js-source': {'version': '1.16.0', 'commit': 'c9b0b954ba054297733b887f875b4fefd9f8b38b',
                  'url': 'https://codeload.github.com/koblas/stdnum-js/tar.gz/c9b0b954ba054297733b887f875b4fefd9f8b38b',
                  'sha256': '6ec98c26fbb33aa8d8e82a5bca2453f74df62e9484bb474a929857c51766e1c2', 'bytes': 280172, 'license': 'MIT'},
    'python-source': {'version': '2.2', 'commit': '52d316200c347b4f3d2b61a77ce746f3d28a3815',
                      'url': 'https://codeload.github.com/arthurdejong/python-stdnum/tar.gz/52d316200c347b4f3d2b61a77ce746f3d28a3815',
                      'sha256': 'f0a708f4229ad408ddec75d7150cf7778f994dbd9eb423c35cd072af12ccabfc',
                      'bytes': 1298190, 'license': 'LGPL-2.1-or-later'},
}

def digest(data):
    return hashlib.sha256(data).hexdigest()


def json_bytes(data):
    return (json.dumps(data, ensure_ascii=False, indent=2) + '\n').encode()


def require(condition, message):
    if not condition:
        raise ValueError(message)


def archive(cache, key, download):
    pin = PINS[key]
    path = cache / (key + '.tar.gz')
    if not path.exists() and download:
        cache.mkdir(parents=True, exist_ok=True)
        req = urllib.request.Request(pin['url'], headers={'User-Agent': 'php-stdnum-public-inventory/1'})
        with urllib.request.urlopen(req, timeout=90) as response:
            data = response.read(8_000_000)
        require(digest(data) == pin['sha256'] and len(data) == pin['bytes'], 'Downloaded archive digest/size mismatch: ' + key)
        path.write_bytes(data)
    data = path.read_bytes()
    require(digest(data) == pin['sha256'] and len(data) == pin['bytes'], 'Cached archive digest/size mismatch: ' + key)
    files = {}
    with tarfile.open(fileobj=io.BytesIO(data)) as tar:
        for member in tar.getmembers():
            require(not member.issym() and not member.islnk(), 'Unexpected archive link')
            if member.isfile():
                parts = Path(member.name).parts
                require(not Path(member.name).is_absolute() and '..' not in parts, 'Unsafe archive member')
                name = '/'.join(parts[1:])
                require(name not in files, 'Duplicate archive member')
                files[name] = tar.extractfile(member).read()
    return files


def scan_python(base):
    # Executed in a separate interpreter; sockets are denied during imports.
    sys.path.insert(0, str(base))
    def audit(event, args):
        if event in ('socket.connect', 'socket.bind'):
            raise RuntimeError('Network forbidden during inventory import')
    sys.addaudithook(audit)
    result = []
    for file in sorted((base / 'stdnum').rglob('*.py')):
        module = '.'.join(file.relative_to(base).with_suffix('').parts)
        obj = importlib.import_module(module)
        functions = sorted(k for k in dir(obj) if not k.startswith('_') and callable(getattr(obj, k)))
        result.append({'module': module[7:], 'validator': callable(getattr(obj, 'validate', None)) or callable(getattr(obj, 'is_valid', None)),
                       'functions': functions, 'validate_origin': getattr(getattr(obj, 'validate', None), '__module__', None)})
    print(json.dumps(result))


NODE_SCANNER = r"""
const fs = require('fs'), path = require('path'), net = require('net');
net.Socket.prototype.connect = function () { throw Error('Network forbidden during inventory import'); };
const base = path.resolve(process.argv[1]);
const root = require(path.join(base, 'index.js'));
const rootRows = [];
for (const [country, group] of Object.entries(root.stdnum)) {
  for (const [name, value] of Object.entries(group)) {
    if (value && typeof value.validate === 'function') rootRows.push(country.toLowerCase() + '.' + name);
  }
}
const rows = [];
function walk(dir) {
  for (const ent of fs.readdirSync(dir, {withFileTypes: true}).sort((a,b) => a.name.localeCompare(b.name, 'en'))) {
    const file = path.join(dir, ent.name);
    if (ent.isDirectory()) walk(file);
    else if (file.endsWith('.js')) {
      const obj = require(file), rel = path.relative(base, file).replaceAll(path.sep, '/').slice(0,-3);
      rows.push({module: rel.replaceAll('/', '.'), validator: typeof obj.validate === 'function' || typeof obj.isValid === 'function',
                 functions: Object.keys(obj).filter(k => typeof obj[k] === 'function').sort()});
    }
  }
}
walk(base);
console.log(JSON.stringify({modules: rows, root_catalogue: rootRows.sort(),
  package_exports: require(path.join(base, '../../package.json')).exports,
  root_functions: Object.keys(root).filter(k => typeof root[k] === 'function').sort()}));
"""


def execute_scans(python_files, js_files):
    with tempfile.TemporaryDirectory(prefix='stdnum-public-inventory-') as temp:
        base = Path(temp)
        for key, files in [('python', python_files), ('javascript', js_files)]:
            for name, data in files.items():
                if (key == 'python' and name.startswith('stdnum/')) or (key == 'javascript' and (name.startswith('lib/cjs/') or name == 'package.json')):
                    target = base / key / name
                    target.parent.mkdir(exist_ok=True, parents=True)
                    target.write_bytes(data)
        py = subprocess.run([sys.executable, str(Path(__file__).resolve()), '--scan-python', str(base / 'python')], capture_output=True, text=True, check=True)
        js = subprocess.run(['node', '-e', NODE_SCANNER, str(base / 'javascript/lib/cjs')], capture_output=True, text=True, check=True)
        return json.loads(py.stdout), json.loads(js.stdout)


def php_registry(php):
    code = r'''require 'vendor/autoload.php'; $rows = Stdnum\Registry\Registry::all(); foreach ($rows as &$row) { $class=$row['class']; $row['fakeable']=is_a($class, Stdnum\Contract\Fakeable::class, true); $row['existence_verifiable']=is_a($class, Stdnum\Verification\ExistenceVerifiable::class, true); } unset($row); echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);'''
    proc = subprocess.run([php, '-r', code], cwd=ROOT, capture_output=True, text=True, check=True)
    return json.loads(proc.stdout)


def features(source, project, functions):
    text = source.decode('utf-8')
    if project == 'python':
        tree = ast.parse(text)
        names = {n.id for n in ast.walk(tree) if isinstance(n, ast.Name)}
        attrs = {n.attr for n in ast.walk(tree) if isinstance(n, ast.Attribute)}
        calls = sorted(names | attrs)
    else:
        calls = sorted(set(re.findall(r'\b([A-Za-z_][A-Za-z_0-9]*)\s*(?=\()', text)))
    rule_signals = sorted(x for x in calls if re.search(r'check.?digit|checksum|luhn|verhoeff|damm|mod_\d|birth|today|utcnow|check_vies|check_online|check_nit|check_number', x, re.I))
    urls = sorted(set(re.findall(r'https?://[^\s<>\)\]\"\']+', text)))
    return {'public_functions': functions,
            'source_signals': rule_signals,
            'format_function': 'format' in functions, 'compact_function': 'compact' in functions,
            'source_urls_unverified_leads': urls,
            'online_capabilities': [x for x in functions if x.startswith(('check_', 'lookup', 'search')) and not ('digit' in x or 'checksum' in x)],
            'exported_generators': [x for x in functions if x.startswith(('fake', 'generate', 'random'))]}


BANK = set('ar.cbu be.iban be.ogm_vcs ch.esr cz.bankaccount es.ccc es.iban iban iso9362 bic iso11649 me.iban no.iban no.kontonr nz.bankaccount nz.bank us.rtn mx.clabe'.split())
SECURITY = set('cfi cusip figi gb.sedol de.wkn isin lei'.split())
TELECOM = set('imei imsi meid mac'.split())
EU_ADMIN = set('eu.at_02 eu.banknote eu.ecnumber eu.eic eu.excise eu.nace eu.oss fr.accise de.leitweg'.split())
PUB = set('isan isbn ismn isni isrc issn iswc orcid doi isil grid'.split())
HELPERS = set('damm luhn verhoeff iso7064.mod_11_10 iso7064.mod_11_2 iso7064.mod_37_2 iso7064.mod_37_36 iso7064.mod_97_10'.split())


def category(module):
    m = module.removeprefix('gen.')
    if m in HELPERS: return 'checksum_helper'
    if m in BANK: return 'financial_bank'
    if m in SECURITY: return 'financial_security'
    if m in TELECOM: return 'telecom_device'
    if m in EU_ADMIN: return 'eu_administrative'
    if m in PUB: return 'publication_research'
    if m in ('ean', 'gs1_128'): return 'gs1_product'
    if m in ('imo', 'iso6346'): return 'logistics_transport'
    if m.endswith('.passport'): return 'national_passport'
    if '.' in m: return 'national_other'
    if m == 'vatin': return 'cross_country_dispatcher'
    return 'other_global'


def normalize_module(module):
    # Python escapes reserved words; these are explicit namespace spellings,
    # not additional issuing countries or identifiers.
    name = module.removeprefix('gen.')
    for old, new in [('in_.', 'in.'), ('is_.', 'is.')]:
        if name.startswith(old):
            name = new + name[len(old):]
    return 'jp.in' if name == 'jp.in_' else name


def validate_populations(py, js):
    require(len(py) == PINS['python']['expected_modules'], 'Python module population mismatch')
    require(sum(r['validator'] for r in py) == PINS['python']['expected_validators'], 'Python validator population mismatch')
    require(len(js['modules']) == PINS['javascript']['expected_modules'], 'JavaScript module population mismatch')
    require(sum(r['validator'] for r in js['modules']) == PINS['javascript']['expected_validators'], 'JavaScript validator population mismatch')
    for rows in [py, js['modules']]:
        require(len({r['module'] for r in rows}) == len(rows), 'Duplicate module identity')
    require(next(r for r in py if r['module'] == 'iso9362')['validate_origin'] == 'stdnum.bic', 'Lost Python alias')
    require(next(r for r in py if r['module'] == 'sk.rc')['validate_origin'] == 'stdnum.cz.rc', 'Lost cross-jurisdiction implementation alias')


def coverage_gaps(validation_rows, mappings, php_ids):
    groups = collections.defaultdict(list)
    for row in validation_rows:
        module = normalize_module(row['module'])
        if module in php_ids and row['coverage'] == 'ABSENT':
            require(module in mappings['identities'], 'Unreviewed exact Registry/module match: ' + module)
        if row['coverage'] == 'ABSENT':
            groups[row['identity']].append(row)
    dispositions = mappings['gap_dispositions']
    require(dispositions.keys() <= groups.keys(), 'Gap disposition points outside current absent inventory')
    gaps = []
    for identity, rows in sorted(groups.items()):
        disposition = dispositions.get(identity, {})
        state = disposition.get('status', 'MISSING')
        require(state in ('MISSING', 'SOURCE_BLOCKED', 'AWAITING_IDENTITY_DECISION', 'APPROVED_DEFERRED', 'APPROVED_NON_REGISTRY', 'IMPLEMENTED_NON_REGISTRY'), 'Unknown gap disposition')
        for row in rows:
            if disposition:
                row['source_readiness'] = state
                row['evidence_needed'] = disposition['next_action']
        gaps.append({'identity': identity, 'category': rows[0]['category'],
                     'external_modules': [r['project'] + ':' + r['module'] for r in rows],
                     'status': state, 'evidence_needed': rows[0].get('evidence_needed'),
                     'source_readiness': rows[0]['source_readiness']})
    return gaps


def build(cache, download, php):
    sources = {key: archive(cache, key, download) for key in PINS}
    # Compare both actual archives; do not assume a release label means byte identity.
    py_members = [name for name in sources['python'] if name.startswith('stdnum/')]
    require(all(sources['python-source'].get(name) == sources['python'][name] for name in py_members),
            'Python sdist/commit implementation mismatch')
    py, js = execute_scans(sources['python'], sources['javascript'])
    validate_populations(py, js)
    registry = php_registry(php)
    php_by_id = {r['id']: r for r in registry}
    require(len(php_by_id) == len(registry), 'Duplicate PHP stable ID')
    mappings = json.loads((HERE / 'py-js-mappings.json').read_text())
    records = []
    for project, all_rows in [('python', py), ('javascript', js['modules'])]:
        for item in all_rows:
            module = item['module']
            source_path = ('stdnum/' + module.replace('.', '/') + '.py') if project == 'python' else ('lib/cjs/' + module.replace('.', '/') + '.js')
            raw = sources[project][source_path]
            source_url = ('https://github.com/arthurdejong/python-stdnum/blob/' + PINS[project]['commit'] + '/' + source_path) if project == 'python' else ('https://unpkg.com/stdnum@1.16.0/' + source_path)
            if not item['validator']:
                records.append({'project': project, 'module': module, 'role': 'support_or_package_module', 'coverage': 'OUT_OF_SCOPE',
                                'php_ids': [], 'source_path': source_path, 'source_sha256': digest(raw), 'source_url': source_url,
                                'functions': item['functions']})
                continue
            normalized = normalize_module(module)
            match = mappings['identities'].get(normalized)
            ids = (match or {}).get('php_ids', [])
            require(all(k in php_by_id for k in ids), 'Mapping points outside actual PHP registry: ' + normalized)
            role = 'checksum_helper' if normalized in HELPERS else (match or {}).get('role', 'standalone')
            coverage = 'OUT_OF_SCOPE' if role == 'checksum_helper' else ('PARTIAL' if ids else 'ABSENT')
            identity = (match or {}).get('identity', normalized)
            f = features(raw, project, item['functions'])
            if project == 'javascript':
                companion = 'src/' + module.replace('.', '/') + '.ts'
                require(companion in sources['js-source'], 'Missing pinned TypeScript companion')
                f['typescript_source'] = {'path': companion, 'sha256': digest(sources['js-source'][companion]),
                                          'url': 'https://github.com/koblas/stdnum-js/blob/' + PINS[project]['commit'] + '/' + companion}
            f['php_fakeable_ids'] = [i for i in ids if php_by_id[i]['fakeable']]
            f['php_existence_verifiable_ids'] = [i for i in ids if php_by_id[i]['existence_verifiable']]
            note = (match or {}).get('note', 'No corresponding PHP identity is registered. External code is not normative authority; accepted variants and source competence need independent review.')
            records.append({'project': project, 'version': PINS[project]['version'], 'commit': PINS[project]['commit'],
                            'module': module, 'identity': identity, 'role': role, 'category': category(module), 'php_ids': ids,
                            'related_php_ids': mappings['related'].get(normalized, []), 'coverage': coverage,
                            'source_path': source_path, 'source_sha256': digest(raw), 'source_url': source_url,
                            'implementation_origin': item.get('validate_origin'), 'semantics': f, 'qualification': note,
                            'source_readiness': 'EXISTING_PHP_REFERENCE; semantic parity unverified' if ids else 'UNREVIEWED_PRIMARY_AUTHORITY'})
    validation_rows = [r for r in records if r['role'] != 'support_or_package_module']
    gaps = coverage_gaps(validation_rows, mappings, php_by_id)
    counts = {}
    for project in ('python', 'javascript'):
        own = [r for r in records if r['project'] == project]
        vals = [r for r in own if r['role'] != 'support_or_package_module']
        counts[project] = {'all_modules': len(own), 'validator_modules': len(vals),
                           'support_modules': len(own) - len(vals),
                           'coverage_validator_modules': dict(sorted(collections.Counter(r['coverage'] for r in vals).items())),
                           'categories': {k: dict(sorted(collections.Counter(r['coverage'] for r in vals if r['category'] == k).items())) for k in sorted({r['category'] for r in vals})}}
    matched = sorted({i for r in validation_rows for i in r['php_ids']})
    result = {'schema_version': 1, 'scope': 'Complete pinned-release module enumeration; semantic parity NOT established. No claim about unpinned development HEADs.',
              'pins': PINS, 'php': {'registry_population': len(registry), 'faker_population': sum(r['fakeable'] for r in registry),
                                   'registry_snapshot_sha256': digest(json_bytes(registry)), 'registry': registry,
                                   'matched_ids': matched, 'unmatched_ids': sorted(set(php_by_id) - set(matched))},
              'counts': counts, 'deduplicated_absent_identities': len(gaps),
              'namespace_aliases': {'in_': 'in', 'is_': 'is', 'jp.in_': 'jp.in', 'gen.ean': 'ean'},
              'python_sdist_commit_exact_members': len(py_members),
              'js_root_catalogue': js['root_catalogue'], 'js_root_functions': js['root_functions'],
              'gaps': gaps, 'modules': records}
    return result, py, js


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--cache', type=Path)
    parser.add_argument('--download', action='store_true')
    parser.add_argument('--check', action='store_true')
    parser.add_argument('--self-test', action='store_true')
    parser.add_argument('--php', default='php')
    parser.add_argument('--scan-python', type=Path, help=argparse.SUPPRESS)
    args = parser.parse_args()
    if args.scan_python:
        scan_python(args.scan_python)
        return
    require(args.cache is not None, '--cache outside the repository is required')
    cache = args.cache.resolve()
    require(ROOT not in cache.parents and cache != ROOT, 'Keep third-party source cache outside repository')
    result, py, js = build(cache, args.download, args.php)
    if args.self_test:
        # These in-memory numeric controls test inventory assembly, never prose.
        controls = [([r for r in py if r['module'] != 'iso9362'], js),
                    (py, dict(js, modules=[r for r in js['modules'] if r['module'] != 'gen.ean']))]
        for p, j in controls:
            rejected = False
            try: validate_populations(p, j)
            except ValueError: rejected = True
            require(rejected, 'Inventory omission control did not fail')
        require(len({r['identity'] for r in result['gaps']}) == result['deduplicated_absent_identities'], 'Gap count mismatch')
        print('PASS: removed Python alias and JavaScript wildcard validator are rejected; exact populations restored.')
    target = HERE / 'py-js-coverage.generated.json'
    encoded = json_bytes(result)
    if args.check:
        require(target.read_bytes() == encoded, 'Inventory drift; regenerate against the intended Registry')
    else:
        target.write_bytes(encoded)
    print(json.dumps({'counts': result['counts'], 'php': {k: result['php'][k] for k in ['registry_population', 'faker_population']},
                      'deduplicated_absent_identities': result['deduplicated_absent_identities'], 'sha256': digest(encoded)}, indent=2))


if __name__ == '__main__':
    main()
