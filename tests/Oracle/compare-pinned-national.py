#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Check or refresh external observations on fixed national identifier fixtures.

Run from the repository with --cache PATH_TO_PUBLIC_ORACLES --out FRESH_WORKSPACE.
The source-adjudicated input/valid pairs in each JSON stay independent of both
foreign validators. Only --update rewrites the measured external verdicts.
"""

import argparse
import importlib.util
import json
from pathlib import Path
import sys

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'tests/Integration'))
from verification_storage import Workspace, checked_run

# Pinned module names identify the issuing contract independently of PHP spelling.
MODULES = {
    'eg-passport': (None, 'eg.passport'),
    'sa-passport': (None, None),
    'mt-passport': (None, 'mt.passport'),
    'ug-passport': (None, 'ug.passport'),
    'xk-passport': (None, None),
    'ye-passport': (None, 'ye.passport'),
    'gd-passport': (None, 'gd.passport'),
    'bz-passport': (None, 'bz.passport'),
    'tj-passport': (None, 'tj.passport'),
    'sv-passport': (None, 'sv.passport'),
    'cr-passport': (None, 'cr.passport'),
    'kh-passport': (None, 'kh.passport'),
    'ht-passport': (None, 'ht.passport'),
    'cu-passport': (None, 'cu.passport'),
    'ci-passport': (None, 'ci.passport'),
    'bs-passport': (None, 'bs.passport'),
    've-passport': (None, 've.passport'),
    'gt-passport': (None, 'gt.passport'),
    'ag-passport': (None, 'ag.passport'),
    'lb-passport': (None, 'lb.passport'),
    'om-passport': (None, 'om.passport'),
    'ws-passport': (None, 'ws.passport'),
    'gy-passport': (None, 'gy.passport'),
    'dm-passport': (None, 'dm.passport'),
    'py-passport': (None, 'py.passport'),
    'ec-passport': (None, 'ec.passport'),
    'la-passport': (None, 'la.passport'),
    'jm-passport': (None, 'jm.passport'),
    'dz-passport': (None, 'dz.passport'),
    'lk-passport': (None, 'lk.passport'),
    'af-passport': (None, 'af.passport'),
    'sn-passport': (None, 'sn.passport'),
    'tn-passport': (None, 'tn.passport'),
    'zm-passport': (None, 'zm.passport'),
    'do-passport': (None, 'do.passport'),
    'fj-passport': (None, 'fj.passport'),
    'uy-passport': (None, 'uy.passport'),
    'tt-passport': (None, 'tt.passport'),
    'ao-passport': (None, 'ao.passport'),
    'tz-passport': (None, 'tz.passport'),
    'gh-passport': (None, 'gh.passport'),
    'ck-rmd': (None, 'ck.tin'),
    'mk-jmbg': (None, 'mk.jmbg'),
    'me-jmbg': (None, 'me.jmbg'),
    'ng-jtb-tin': (None, 'ng.tin'),
    'fj-tin': (None, 'fj.tin'),
    'bb-tin': (None, 'bb.tin'),
    'cw-crib': (None, 'cw.tin'),
    'aw-persoonsnummer': (None, 'aw.tin'),
    'ai-tin': (None, 'ai.tin'),
    'bz-tin': (None, 'bz.tin'),
    'gd-tin': (None, 'gd.tin'),
    'af-tin': (None, 'af.tin'),
    'am-tin': (None, 'am.tin'),
    'jm-trn': (None, 'jm.tin'),
    'sc-tin': (None, 'sc.tin'),
    'tt-bir': (None, 'tt.nid'),
    'az-fin': (None, 'az.pin'),
    'de-personalausweis': (None, 'de.pwnr'),
    'ao-bi': (None, 'ao.bi'),
    'mz-bi': (None, 'mz.bi'),
    'tw-tax-code': (None, 'tw.tax_code'),
    'ao-nif': (None, 'ao.nif'),
    'ba-vat': (None, 'ba.vat'),
    'bh-vat': (None, 'bh.vat'),
    'bo-ci': (None, 'bo.ci'),
    'gt-cui': (None, 'gt.cui'),
    'pe-ce': (None, 'pe.ce'),
    'py-cedula': (None, 'py.cedula'),
    'rs-jmbg': (None, 'rs.jmbg'),
    'tz-nin': (None, 'tz.nid'),
    'uy-nie': (None, 'uy.nie'),
    'ba-jib': (None, 'ba.jib'),
    'ba-jmbg': (None, 'ba.jmbg'),
    'ca-bc-pst': (None, 'ca.pst'),
    'ca-qst': (None, 'ca.qst'),
    'eu-banknote': ('eu.banknote', None),
    'fi-associationid': ('fi.associationid', None),
    'ge-nid': (None, 'ge.nid'),
    'global-bitcoin': ('bitcoin', None),
    'np-nid': (None, 'np.nid'),
    'za-vat': (None, 'za.vat'),
    'ca-bc-phn': ('ca.bc_phn', 'ca.bc_bhn'),
    'eu-oss': ('eu.oss', None),
    'eu-ecnumber': ('eu.ecnumber', None),
    'global-grid': ('grid', None),
    'fi-veronumero': ('fi.veronumero', None),
    'be-eid': ('be.eid', None),
    'es-cae': ('es.cae', None),
    'sn-ninea': ('sn.ninea', None),
    'nl-brin': ('nl.brin', None),
    'gn-nifp': ('gn.nifp', 'gn.nifp'),
    'tn-mf': ('tn.mf', 'tn.mf'),
    'cr-dimex': ('cr.cr', 'cr.cr'),
    'li-peid': ('li.peid', 'li.peid'),
    'cu-ni': ('cu.ni', 'cu.ni'),
    'sm-coe': ('sm.coe', 'sm.coe'),
    'gb-upn': ('gb.upn', None),
    'global-meid': ('meid', None),
    'global-isil': ('isil', None),
    'az-voen': ('az.voen', 'az.tin'),
    'th-moa': ('th.moa', 'th.moa'),
    'pe-cui': ('pe.cui', 'pe.cui'),
    'nl-onderwijsnummer': ('nl.onderwijsnummer', 'nl.onderwijsnummer'),
    'sv-nit': ('sv.nit', 'sv.nit'),
    'mk-edb': ('mk.edb', 'mk.edb'),
    'mz-nuit': ('mz.nuit', 'mz.nuit'),
    'ad-nrt': ('ad.nrt', 'ad.nrt'),
    'mu-nid': ('mu.nid', 'mu.nid'),
    'fo-vn': ('fo.vn', 'fo.vn'),
    'at-businessid': ('at.businessid', 'at.businessid'),
    'il-hp': ('il.hp', 'il.hp'),
    'eg-tn': ('eg.tn', 'eg.tn'),
    'it-aic': ('it.aic', 'it.aic'),
    'ec-ci': ('ec.ci', 'ec.ci'),
    'cr-cpf': ('cr.cpf', 'cr.cpf'),
    'bg-pnf': ('bg.pnf', 'bg.pnf'),
    'is-vsk': ('is_.vsk', 'is.vsk'),
    'me-pib': ('me.pib', 'me.pib'),
    'dz-nif': ('dz.nif', 'dz.nif'),
    'py-ruc': ('py.ruc', 'py.ruc'),
    'by-unp': ('by.unp', 'by.unp'),
    'al-nipt': ('al.nipt', 'al.nipt'),
    'do-cedula': ('do.cedula', 'do.cedula'),
    'cr-cpj': ('cr.cpj', 'cr.cpj'),
    've-rif': ('ve.rif', 've.rif'),
    'fr-nif': ('fr.nif', 'fr.nif'),
    'at-tin': ('at.tin', 'at.tin'),
    'do-ncf': ('do.ncf', 'do.ncf'),
    'gt-nit': ('gt.nit', 'gt.nit'),
    'ro-onrc': ('ro.onrc', 'ro.onrc'),
    'tr-tckimlik': ('tr.tckimlik', 'tr.tckimlik'),
    'ru-inn': ('ru.inn', 'ru.inn'),
    'ua-edrpou': ('ua.edrpou', 'ua.edrpou'),
    'ua-rntrc': ('ua.rntrc', 'ua.rntrc'),
    'ar-dni': ('ar.dni', 'ar.dni'),
    'cl-rut': ('cl.rut', 'cl.rut'),
    'md-idno': ('md.idno', 'md.idno'),
    'rs-pib': ('rs.pib', 'rs.pib'),
    'do-rnc': ('do.rnc', 'do.rnc'),

    'pl-krs': (None, None),
    'de-widnr': (None, None),
    'nl-rsin': (None, None),
    'tr-mersis': (None, None),
    'ie-cro-company-number': (None, None),
    'us-cage': (None, None),
    'ng-rc': (None, None),
    'za-enterprise-registration-number': (None, None),
    'global-sepa-creditor-identifier': ('eu.at_02', None),
    'global-eid': (None, None),
    'us-uei': (None, None),
    'in-udyam': (None, None),
    'in-llpin': (None, None),
    'ma-ice': ('ma.ice', 'ma.ice'),
    'ec-ruc': ('ec.ruc', 'ec.ruc'),
    'uy-rut': ('uy.rut', 'uy.rut'),
    'gh-organisational-tin': ('gh.tin', 'gh.tin'),
    'cz-bank-account': ('cz.bankaccount', None),
    'es-ccc': ('es.ccc', None),
    'au-bsb': (None, None),
    'us-npi': (None, None),
    'pt-citizen-card': ('pt.cc', 'pt.cc'),
    'es-cups': ('es.cups', None),
    'nz-bank-account': ('nz.bankaccount', 'nz.bank'),
    'no-kontonummer': ('no.kontonr', 'no.kontonr'),
    'global-imsi': ('imsi', None),
    'in-din': (None, None),
    'us-ptin': ('us.ptin', None),
    'es-referencia-catastral': ('es.referenciacatastral', None),
    'global-eui48': ('mac', None),
    'in-aadhaar': ('in_.aadhaar', 'in.aadhaar'),
    'id-nik': ('id.nik', 'id.nik'),
    'mx-curp': ('mx.curp', 'mx.curp'),
    'pk-cnic': ('pk.cnic', 'pk.cnic'),
    'cn-uscc': ('cn.uscc', 'cn.uscc'),
    'sg-uen': ('sg.uen', 'sg.uen'),
    'kr-brn': ('kr.brn', 'kr.brn'),
    'tr-vkn': ('tr.vkn', 'tr.vkn'),
    'kr-rrn': ('kr.rrn', 'kr.rrn'),
    'za-idnr': ('za.idnr', 'za.idnr'),
    'my-nric': ('my.nric', 'my.nric'),
    'hk-hkid': (None, 'hk.hkid'),
    'id-npwp': ('id.npwp', 'id.npwp'),
    'ru-ogrn': ('ru.ogrn', None),
    'il-idnr': ('il.idnr', 'il.idnr'),
    'lk-nic': (None, 'lk.nic'),
    'tw-natid': (None, 'tw.natid'),
    'uy-cedula': (None, 'uy.cedula'),
    'is-kennitala': ('is_.kennitala', 'is.kennitala'),
    'ke-pin': ('ke.pin', 'ke.pin'),
    'nz-ird': ('nz.ird', 'nz.ird'),
    'ph-tin': (None, 'ph.tin'),
    'za-tin': ('za.tin', 'za.tin'),
    'ng-taxid': (None, None),
    'cn-ric': ('cn.ric', 'cn.ric'),
    'gb-nhs': ('gb.nhs', None),
    'tw-ui': (None, 'tw.ui'),
    'de-svnr': (None, 'de.svnr'),
    'es-nss': (None, 'es.nss'),
    'jp-corporate-number': ('jp.cn', 'jp.cn'),
    'de-steuernummer': ('de.stnr', 'de.stnr'),
    'global-eic': ('eu.eic', None),
    'eu-excise': ('eu.excise', None),
    'ae-emirates-id': (None, None),
    'sa-national-id': (None, None),
    'eg-national-id': (None, None),
    'sg-nric': (None, None),
    'sg-fin': (None, None),
    'br-nis': (None, None),
    'in-tan': (None, None),
    'global-vin': (None, None),
    'global-iccid': (None, None),
    'global-cas-rn': ('casrn', None),
    'in-epic': ('in_.epic', 'in.epic'),
    'ph-pcn': (None, None),
    'co-nuip': (None, None),
    'et-fin': (None, 'et.nid'),
    'in-cin': (None, None),
    'hk-brn': (None, None),
    'nl-kvk': (None, None),
    'ae-trn': (None, None),
    'de-leitweg-id': ('de.leitweg', None),
    'jp-individual-number': ('jp.in_', None),
    'ng-nin': (None, 'ng.nid'),
    'bd-nid': (None, 'bd.nid'),
    'th-pin': ('th.pin', 'th.idnr'),
    'vn-mst': ('vn.mst', 'vn.mst'),
    'pe-ruc': ('pe.ruc', 'pe.ruc'),
    'pk-ntn': (None, 'pk.ntn'),
    'co-nit': ('co.nit', 'co.nit'),
    'ar-cuit': ('ar.cuit', 'ar.cuit'),
    'tw-ubn': ('tw.ubn', 'tw.ubn'),
}

# The legacy Korean comparators reject all adjudicated rows in this corpus.
# Sweep the ten terminal digits on a synthetic, zero-series leap-day body.
# These probes qualify the oracle instrument; they do not adjudicate PHP fixtures.
CALIBRATION = {
    'cr-passport': ['AB000042'],
    # These positive controls exercise the comparator's different width or positions.
    'ci-passport': ['AB000042'],
    'ec-passport': ['A00000042'],
    # Both comparators require nine positions. Exercise their positive path
    # independently of the shorter, source-qualified historical PHP families.
    'af-passport': ['O00000042'],
    'sn-passport': ['000000042'],
    # The pinned AZ implementation checks ten digits. German JS checks the
    # serial with the extra MRZ check digit. Neither describes a bare FIN/serial.
    'az-fin': ['0000000000'],
    'de-personalausweis': ['0000000000'],
    # Exercise both comparator verdicts on a synthetic NIC body without
    # making their terminal equation part of the issuer-qualified contract.
    'mu-nid': ['Q290200000000' + terminal for terminal in '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'],
    'kr-rrn': ['000229400000' + digit for digit in '0123456789'],
    # The fixed MNS examples and lexical boundary cases all fail the pinned control.
    'by-unp': ['10000000' + digit for digit in '0123456789'],
    # A January 1 date-shaped payload discriminates the JS date parser.
    'al-nipt': ['J00101000A'],
}

PYTHON = """
import importlib, json, pathlib, sys
def offline(event, args):
    if event in ('socket.connect', 'socket.bind'):
        raise RuntimeError('Network forbidden in oracle')
sys.addaudithook(offline)
base = pathlib.Path(sys.argv[1])
sys.path.insert(0, str(base))
observed = {}
for name, inputs in json.loads(pathlib.Path(sys.argv[2]).read_text()).items():
    module = importlib.import_module('stdnum.' + name)
    if pathlib.Path(module.__file__).resolve() != base / 'stdnum' / (name.replace('.', '/') + '.py'):
        raise RuntimeError('Unexpected Python source')
    observed[name] = []
    for item in inputs:
        try:
            outcome = module.is_valid(item)
        except ValueError as error:
            # The pinned pt.cc grammar admits a Unicode decimal digit which its
            # checksum alphabet cannot index. The Ghana module passes some letters to int().
            # Preserve these observed errors separately from boolean disagreement.
            portuguese_alphabet_error = name == 'pt.cc' and str(error) == 'substring not found'
            ghana_decimal_error = name == 'gh.tin' and str(error).startswith('invalid literal for int() with base 10:')
            # The pinned Guatemalan parser can reach int() on a newline.
            guatemala_newline_error = name == 'gt.nit' and '\\n' in item and str(error).startswith('invalid literal for int() with base 10:')
            if not (portuguese_alphabet_error or ghana_decimal_error or guatemala_newline_error):
                raise
            outcome = 'ValueError'
        observed[name].append([item, outcome])
print(json.dumps(observed))
"""

JAVASCRIPT = """
const fs = require('fs'), path = require('path'), net = require('net');
net.Socket.prototype.connect = () => { throw Error('Network forbidden in oracle'); };
const base = process.argv[1], inputs = JSON.parse(fs.readFileSync(process.argv[2])), results = {};
for (const [name, values] of Object.entries(inputs)) {
    const file = path.join(base, 'lib/cjs', name.replaceAll('.', '/') + '.js');
    if (require.resolve(file) !== file) throw Error('Unexpected Javascript source');
    const module = require(file);
    results[name] = values.map(input => [input, module.validate(input).isValid]);
}
console.log(JSON.stringify(results));
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--cache', type=Path, required=True)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--update', action='store_true')
    parser.add_argument('--only', nargs='+', choices=MODULES, metavar='FIXTURE',
                        help='Measure only these fixture stems; defaults to all national fixtures')
    args = parser.parse_args()
    spec = importlib.util.spec_from_file_location('inventory', ROOT / 'tests/Oracle/build-py-js-coverage.py')
    inventory = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(inventory)
    workspace = Workspace(ROOT, args.out, max_work_bytes=64 * 1024**2, max_output_bytes=2 * 1024**2)
    try:
        paths = {stem: ROOT / 'tests/Oracle/fixtures' / (stem + '.json') for stem in (args.only or MODULES)}
        fixtures = {stem: json.loads(path.read_text()) for stem, path in paths.items()}
        changes = []
        for index, (oracle, command) in enumerate([('python', [sys.executable, '-I', '-B', '-c', PYTHON]),
                                                  ('javascript', ['node', '-e', JAVASCRIPT])]):
            files = inventory.archive(args.cache.resolve(), oracle, False)
            base = workspace.work / oracle
            prefix = 'stdnum/' if oracle == 'python' else 'lib/cjs/'
            for member, data in files.items():
                if member.startswith(prefix):
                    target = base / member
                    target.parent.mkdir(parents=True, exist_ok=True)
                    target.write_bytes(data)
            slots = [(stem, oracle, MODULES[stem][index]) for stem in fixtures]
            if oracle == 'javascript' and 'tw-ubn' in fixtures:
                # These two JS implementations describe one identity but do different arithmetic.
                slots.append(('tw-ubn', 'javascript_ban', 'tw.ban'))
            if oracle == 'javascript' and 'cl-rut' in fixtures:
                slots.append(('cl-rut', 'javascript_run', 'cl.run'))
            inputs = {module: list(dict.fromkeys([row['input'] for row in fixtures[stem]] + CALIBRATION.get(stem, [])))
                      for stem, _, module in slots if module is not None}
            if any(len({row['input'] for row in rows}) != len(rows) for rows in fixtures.values()):
                raise RuntimeError('Duplicate input in frozen fixture corpus')
            request = workspace.work / (oracle + '-inputs.json')
            request.write_text(json.dumps(inputs))
            response = json.loads(checked_run(command + [str(base), str(request)], ROOT,
                                              workspace.environment(), workspace.work / (oracle + '.log')))
            if response.keys() != inputs.keys():
                raise RuntimeError('Incomplete oracle module population')
            for stem, key, module in slots:
                if module is None:
                    # Reconcile the missing counterpart against the pinned archive itself.
                    extension = '.py' if oracle == 'python' else '.js'
                    if prefix + stem.replace('-', '/') + extension in files:
                        raise RuntimeError('Unexpected counterpart for ' + stem)
                    for row in fixtures[stem]:
                        record = {'version': inventory.PINS[oracle]['version'], 'available': False}
                        existing = row.setdefault('oracles', {})
                        if existing.get(key) != record:
                            changes.append((stem, key))
                            existing[key] = record
                    continue
                observed = response[module]
                if ([r[0] for r in observed] != inputs[module] or len(set(inputs[module])) != len(observed)
                        or any(type(r[1]) is not bool and (oracle, module, r[1]) not in {
                            ('python', 'pt.cc', 'ValueError'), ('python', 'gh.tin', 'ValueError'),
                            ('python', 'gt.nit', 'ValueError')}
                               for r in observed)):
                    raise RuntimeError('Missing, duplicate, reordered or unexpected oracle result for ' + module)
                if {r[1] for r in observed if type(r[1]) is bool} != {True, False}:
                    raise RuntimeError('Oracle did not discriminate both verdicts for ' + module)
                for row, (_, verdict) in zip(fixtures[stem], observed[:len(fixtures[stem])], strict=True):
                    record = {'version': inventory.PINS[oracle]['version'], 'module': module,
                              'available': True}
                    record['valid' if type(verdict) is bool else 'error'] = verdict
                    existing = row.setdefault('oracles', {})
                    if existing.get(key) != record:
                        changes.append((stem, key))
                        existing[key] = record
        if changes and not args.update:
            raise RuntimeError('Committed oracle measurements differ for ' + str(sorted(set(changes))))
        for stem, rows in fixtures.items():
            if args.update and any(changed_stem == stem for changed_stem, _ in changes):
                first_item = paths[stem].read_text().splitlines()[1]
                indent = len(first_item) - len(first_item.lstrip())
                paths[stem].write_text(json.dumps(rows, ensure_ascii=False, indent=indent) + '\n')
            differences = {name: sum(r['valid'] != r['oracles'][name]['valid'] for r in rows
                                     if 'valid' in r['oracles'][name])
                           for name, observation in rows[0]['oracles'].items() if observation['available']}
            errors = sum('error' in result for row in rows for result in row['oracles'].values())
            print(stem, len(rows), 'rows;', differences, 'differences;', errors, 'oracle errors')
        workspace.complete_external({'status': 'PASS', 'rows': sum(map(len, fixtures.values()))}, ROOT / 'composer.lock')
    finally:
        workspace.close()


if __name__ == '__main__':
    main()
