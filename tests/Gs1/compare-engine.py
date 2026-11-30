#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Gabriel Marinescu and php-stdnum contributors
# SPDX-License-Identifier: MIT
"""Compare element-string behavior against the January 2026 GS1 C engine and official syntax tests.

Supply the official 1.3.0 Linux demo executable and the tag's C source archive.
Place the pinned dictionary beside the demo. Only test inputs and expected verdicts
are read from the archive; no external code is linked to the PHP application.
"""
import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import re
import string
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[2]
ENGINE = 'affa5a051594e74a6d11926fc8e2bf5bb5bdfa01599d0046a8d5944cdd00418f'
VECTORS = '1dc28d7766d8a149cf6040527adc78a3b62e66cb96873181381425a5d2a70e22'
DICTIONARY = '6461ece7c03420fb27a3f18163ef9a08694aa4bb2491dea25f63bcdf22451a99'

# Wrap official component vectors only at the width of the corresponding AI field.
# This preserves their expected verdict: e.g. a valid 2-digit pieceoftotal
# component is inapplicable to the GS1 ITIP field where it occupies four digits.
COMPONENTS = {
    'yesno': ('(4321)', 1, 1, ''), 'yymmd0': ('(17)', 6, 6, ''),
    'yymmdd': ('(7006)', 6, 6, ''), 'yyyymmdd': ('(7250)', 8, 8, ''),
    'hh': ('(8008)260101', 2, 2, ''), 'hhmi': ('(7003)260101', 4, 4, ''),
    'mi': ('(8008)26010101', 2, 2, ''), 'ss': ('(8008)2601010101', 2, 2, ''),
    'winding': ('(8001)000100001001', 1, 1, '1'), 'iso5218': ('(7252)', 1, 1, ''),
    'hyphen': ('(4330)000001', 1, 1, ''), 'posinseqslash': ('(7258)', 3, 3, ''),
    'pieceoftotal': ('(8006)00000095200002', 4, 4, ''),
    'nonzero': ('(8001)', 4, 4, '0000100111'), 'zero': ('(8003)', 1, 1, '0000000000000'),
    'nozeroprefix': ('(8011)', 1, 12, ''), 'pcenc': ('(4300)', 1, 35, ''),
    'latitude': ('(4309)', 10, 10, '0000000000'), 'longitude': ('(4309)0000000000', 10, 10, ''),
    'importeridx': ('(7040)0!%', 1, 1, ''), 'mediatype': ('(7241)', 2, 2, ''),
    'csumalpha': ('(8013)', 7, 25, ''),
}

PHP = r"""
require $argv[1].'/vendor/autoload.php';
use Stdnum\Gs1\{ElementString, Representation, Validation, InvalidElementStringException};
$observations = [];
foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as $text) {
    try {
        $message = ElementString::parse($text, Representation::Parenthesized, Validation::Qualified);
        $body = $message->encode(Representation::ElementString);
        $scanner = $message->encode(Representation::Gs1128Scanner);
        $again = ElementString::parse($scanner, Representation::Gs1128Scanner, Validation::Qualified);
        $observations[] = [$again->encode(Representation::Parenthesized), $body, $scanner];
    } catch (InvalidElementStringException $error) {
        $observations[] = $error->reason->value;
    }
}
echo json_encode($observations, JSON_THROW_ON_ERROR);
"""


def verify(path, expected):
    if hashlib.sha256(path.read_bytes()).hexdigest() != expected:
        raise ValueError(f'Unexpected reference source bytes: {path.name}')


def inputs(archive):
    cases = {}
    with tarfile.open(archive) as source:
        for linter, (start, low, high, end) in COMPONENTS.items():
            member = source.getmember(f'gs1-syntax-engine-1.3.0/src/c-lib/syntax/lint_{linter}.c')
            program = source.extractfile(member).read().decode()
            tests = re.findall(r'UNIT_TEST_(PASS|FAIL)\(gs1_lint_' + linter + r',\s*"([^"\\]*)"', program)
            qualified = [(status, value) for status, value in tests if low <= len(value) <= high]
            if not qualified:
                raise ValueError(f'No independently specified component vectors for {linter}')
            for status, value in qualified:
                cases[start + value + end] = status == 'PASS'
    return cases


def reference(engine, mode, value):
    # Requisites can be supplied by a second carrier marking the item (§4.13).
    command = f'6\n0\n{mode}\n{value}\n0\n'
    output = subprocess.check_output([engine], cwd=engine.parent, input=command.encode(), timeout=4).decode()
    if '!!! Warning' in output or not re.search(r"6\) Set 'validate AI mandatory associations' flag\. +Current value = OFF", output):
        raise ValueError('External engine used a fallback or failed to initialise')
    if 'ERROR message:' in output:
        return None
    ai = re.findall(r'^    AI element string:      (.+)$', output, re.M)
    body = re.findall(r'^    Barcode message:        \^(.+)$', output, re.M)
    if len(ai) != 1 or len(body) != 1:
        raise ValueError('Reference result absent or ambiguous')
    return ai[0], body[0].replace('^', '\x1d')


def compare_catalogs(engine, php):
    """Enumerate every code in each representation. Keep field values out of diagnostics."""
    triples = [f'{number:03d}' for number in range(1000)]
    pairs = [first + second for first in string.ascii_uppercase for second in string.ascii_uppercase]
    fields = {
        'iso4217': ['(3910)' + code + '1' for code in triples],
        'iso3166': ['(422)' + code for code in triples],
        'iso3166999': ['(7030)' + code + '0000000000017' for code in triples],
        'iso3166alpha2': ['(4307)' + code for code in pairs],
        'conditional_gln': ['(7030)999X', '(7035)999000000000017', '(7039)9990000000000018'],
    }
    # The stock C linter includes historic BGN and checks no GLN after 999.
    differences = {'(3910)9751': 'invalid_component', '(7030)999X': 'invalid_format',
                   '(7035)999000000000017': 'invalid_length', '(7039)9990000000000018': 'invalid_checksum'}
    expected_totals = {'iso4217': (179, 178), 'iso3166': (249, 249), 'iso3166999': (250, 250),
                       'iso3166alpha2': (249, 249), 'conditional_gln': (3, 0)}
    report = {}
    for name, values in fields.items():
        observed = json.loads(subprocess.check_output([php, '-r', PHP, str(ROOT)],
                                                     input=json.dumps(values).encode(), timeout=30))
        c_count = php_count = 0
        for n, (value, actual) in enumerate(zip(values, observed, strict=True)):
            external = reference(engine, 2, value)
            c_count += external is not None
            php_count += isinstance(actual, list)
            if value in differences:
                agrees = external is not None and actual == differences[value]
            elif external is None:
                agrees = actual == 'invalid_component'
            else:
                hri, body = external
                agrees = actual == [hri, body, ']C1' + body]
            if not agrees:
                raise ValueError(f'Unexpected {name} verdict or encoding at case {n}')
        if (c_count, php_count) != expected_totals[name]:
            raise ValueError(f'Unexpected aggregate membership for {name}')
        report[name] = dict(cases=len(values), engine_accepts=c_count, php_accepts=php_count)
    print(json.dumps(report, sort_keys=True))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('engine', type=Path)
    parser.add_argument('source_archive', type=Path)
    parser.add_argument('--php', default='php')
    parser.add_argument('--catalogs-only', action='store_true', help='Compare the complete ISO code populations and conditional GLN.')
    options = parser.parse_args()
    engine = options.engine.resolve()
    verify(engine, ENGINE)
    verify(engine.parent / 'gs1-syntax-dictionary.txt', DICTIONARY)
    verify(options.source_archive, VECTORS)
    if options.catalogs_only:
        compare_catalogs(engine, options.php)
        return
    cases = inputs(options.source_archive)
    report = Counter(official_vectors=len(cases), component_linters=len(COMPONENTS))
    cases.update(dict.fromkeys([
        '(01)00000095200002(17)261200(10)A0(21)007',
        '(90)A(90)A', '(3105)001200(90)A', '(8002)B(8002)B',
        '(90)ABC(91)123(92)0001', '(01)00000095200002(3102)000001',
        '(8010)1234A#/Z', '(8030)Az09_-', '(4330)000000-(90)TEMP',
    ], True))
    cases.update(dict.fromkeys([
        '(3106)001200', '(8002)A(8002)B', '(01)00000095200002(02)00000095200002',
        '(3105)001200(3100)001200', '(90)A[B]', '(17)261300', '(90)',
    ], False))
    cases.update({'(8013)00000DE': True, '(8014)0000AEE': True, '(8030)a=b': False})
    # Each entry gives the independently qualified PHP result and the pinned C result.
    divergent = {
        '(8030)a==': ('invalid_format', True), '(8030)AA=': ('invalid_format', True),
        '(8030)YQ==': ('accept', False), '(8030)Zm8=': ('accept', False),
        '(8013)12349Z': ('invalid_length', True), '(8014)12349Z': ('invalid_length', True),
        '(8014)12345678901234567890123NT': ('invalid_component', True),
        '(8040)260531793113838': ('invalid_checksum', True),
    }
    cases.update({value: expected for value, (_, expected) in divergent.items()})
    observations = json.loads(subprocess.check_output([options.php, '-r', PHP, str(ROOT)],
                                                       input=json.dumps(list(cases)).encode(), timeout=30))
    for index, ((value, valid), actual) in enumerate(zip(cases.items(), observations, strict=True)):
        external = reference(engine, 2, value)
        if (external is not None) != valid:
            raise ValueError(f'Unexpected official engine verdict at vector {index}')
        if value in divergent:
            expected_php, _ = divergent[value]
            if expected_php == 'accept':
                ai, field = value[1:].split(')', 1)
                expected_php = [value, ai + field, ']C1' + ai + field]
            if actual != expected_php:
                raise ValueError(f'Unqualified divergence at vector {index}')
            report['explicit_exceptions'] += 1
        elif valid:
            hri, body = external
            if actual != [hri, body, ']C1' + body] or reference(engine, 3, actual[2]) != external:
                raise ValueError(f'Encoded data differs between implementations at vector {index}')
            report['accepted_hri_and_scan'] += 1
        elif isinstance(actual, str):
            report['both_rejected'] += 1
        else:
            raise ValueError(f'PHP accepted invalid input at vector {index}')
    print(json.dumps(dict(report), sort_keys=True))


if __name__ == '__main__':
    main()
