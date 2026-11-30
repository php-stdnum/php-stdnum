#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build bounded witnesses for the existing native fault controls.

Append the static integration specimens and source-control witnesses to the shared
base corpus. Neither validation nor generation determines membership.

Use the public fixture tree for both source vectors and control inputs.
"""
import argparse
import ast
import hashlib
import json
from pathlib import Path
import re
import subprocess

HERE = Path(__file__).resolve().parent


def canonical(value):
    encoded = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return ''.join(json.dumps(c)[1:-1] if ord(c) >= 128 else c for c in encoded).replace('/', '\\/').encode()


def digest(value):
    return hashlib.sha256(value).hexdigest()


def php(command, source, binary):
    result = subprocess.run([binary, '-r', command, *map(str, source)], capture_output=True)
    if result.returncode or result.stderr or len(result.stdout) > 16 * 1024 * 1024:
        raise RuntimeError('The bounded static input definition did not execute completely.')
    return result.stdout


def build(source, binary):
    head = source
    names = ['tests/Differential/CommonSet/bank-inputs.generated.json',
             'tests/Integration/Fixtures/IdentifierSamples.php',
             'tests/Differential/CommonSet/verify-observation-faults.py',
             'tests/Global/Gs1Keys/native.generated.json',
             'tests/Global/PaymentCardPan/native.generated.json',
             'tests/Global/RfCreditorReference/native.generated.json',
             'tests/US/Rtn/native.generated.json',
             'tests/Global/Doi/native.generated.json',
             'tests/Global/Isin/native.generated.json',
             'tests/Global/Gtin/native.generated.json']
    sources = {name: digest((source / name).read_bytes()) for name in names}
    builder = 'tests/Differential/CommonSet/build-native-fault-inputs.py'
    sources[builder] = digest((source / builder).read_bytes())
    historical = json.loads((source / 'tests/Differential/CommonSet/base-inputs.json').read_bytes())
    previous = json.loads((source / names[0]).read_bytes())
    if (not isinstance(historical, list) or historical != sorted(set(historical))
            or len(historical) != previous['historical_count']
            or digest(canonical(historical)) != previous['historical_sha256']):
        raise RuntimeError('The established historical input identity changed.')
    # The shared fixture is a static table; neither native validation nor generation runs.
    command = ("require $argv[1].'/tests/Integration/Fixtures/IdentifierSamples.php';"
               + '$class=Stdnum\\Tests\\Integration\\Fixtures\\IdentifierSamples::class;'
               + "if(realpath((new ReflectionClass($class))->getFileName())!==realpath($argv[1].'/tests/Integration/Fixtures/IdentifierSamples.php'))throw new RuntimeException('Foreign fixture source');"
               + '$out=[];foreach($class::all()as$row)foreach($row as$value)$out[]=$value;'
               + 'echo json_encode($out,JSON_THROW_ON_ERROR);')
    witnesses = set(json.loads(php(command, [head], binary)))
    # Read literal witnesses from the controls' embedded PHP programs, not a new
    # hand-transcribed list. This parses program constants, never prose or records.
    for node in ast.walk(ast.parse((source / names[2]).read_text())):
        if (isinstance(node, ast.Assign) and isinstance(node.value, ast.Constant)
                and isinstance(node.value.value, str)
                and any(isinstance(target, ast.Name) and target.id == 'query' for target in node.targets)):
            witnesses.update(re.findall(r"(?:->detect|::isValid|::check)\('([^']*)'", node.value.value))
    values = {name: json.loads((source / name).read_bytes()) for name in names[3:]}
    gs1, pan, rf, rtn, doi, isin, gtin = [values[name] for name in names[3:]]
    witnesses.update([gs1['official_gln'][0]['value'], gs1['official_sscc'][0]['value'],
                      pan['official_examples'][0], rf['official_examples'][0]['value'],
                      rtn['official_examples'][0]['value'], doi['rows'][0]['input'],
                      isin['synthetic_positives'][0]['value']])
    for width in [8, 13]:
        witnesses.add(next(row['value'] for row in gtin['official_examples'] if row['width'] == width))
    if any(not isinstance(value, str) for value in witnesses):
        raise RuntimeError('Every static control witness must remain textual.')
    inputs = sorted(witnesses - set(historical))
    merged = sorted(set(historical) | witnesses)
    return {'schema': 1, 'historical_count': previous['historical_count'],
            'historical_sha256': previous['historical_sha256'], 'sources': sources,
            'inputs': inputs, 'inputs_sha256': digest(canonical(inputs)),
            'merged_count': len(merged), 'merged_sha256': digest(canonical(merged))}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, default=HERE.parents[2])
    parser.add_argument('--php', default='php8.4')
    parser.add_argument('--output', type=Path, default=HERE / 'native-fault-inputs.generated.json')
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    document = build(args.source.resolve(), args.php)
    encoded = (json.dumps(document, indent=2) + '\n').encode()
    if args.check:
        if args.output.read_bytes() != encoded:
            raise RuntimeError('The bounded native control input artifact is stale.')
    else:
        args.output.write_bytes(encoded)
    print(json.dumps({'additional': len(document['inputs']), 'historical': document['historical_count'],
                      'merged': document['merged_count'], 'sha256': document['merged_sha256'],
                      'check': args.check}))


if __name__ == '__main__':
    main()
