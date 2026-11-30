#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Gabriel Marinescu and php-stdnum contributors
# SPDX-License-Identifier: MIT
"""Compare every dictionary AI's field shape and separator to GS1 General Specifications 26.0.0."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess

ROOT = Path(__file__).resolve().parents[2]
SPEC = 'd32eae37039bdce4931714d6eae73fd682d060c692edecc23620233b0733efe6'
# §3.6 and §7.8.7 specify these maximum decimal-indicator digits.
# The 's' families enumerate a sequence, independently of decimal positions.
MEASURE_DIGITS = {'390': 9, '391': 9, '392': 9, '393': 9, '394': 3, '395': 5}


def expand(key):
    if key == '91 to 99':
        return [str(i) for i in range(91, 100)]
    if key.endswith(('s', 'n')):
        prefix = key[:-1]
        maximum = 9 if key.endswith('s') else MEASURE_DIGITS.get(prefix, 5)
        return [prefix + str(i) for i in range(maximum + 1)]
    return [key]


def shapes(components):
    """Represent field character classes at every permitted length, including optional suffixes."""
    complete = set()
    prefix = ''
    for alphabet, lower, upper, optional in components:
        if optional:
            complete.add(prefix)
        complete.update(prefix + alphabet * n for n in range(lower, upper))
        prefix += alphabet * upper
    return complete | {prefix}


def expected_shapes(ai, spec):
    ai_width, *parts = spec.split('+')
    if ai_width != 'N' + str(len(ai)):
        raise ValueError(f'Table identifier width disagrees with {ai}')
    # §3.7.16/.18 describe one to five complete three-digit country codes.
    # §3.9.8 supplies optional minutes and seconds as two-digit pairs.
    if ai in ('423', '425'):
        if parts != ['N3', 'N..12']:
            raise ValueError('Unrecognised country-code field layout')
        return {'N' * (3 * n) for n in range(1, 6)}
    if ai == '7258':
        # §3.8.33 specifies a slash in the one-character middle component.
        if parts != ['N1', 'X1', 'N1']:
            raise ValueError('Unrecognised birth-sequence component layout')
        return {'N/N'}
    if ai == '8008':
        if parts != ['N8', '[N..4]']:
            raise ValueError('Unrecognised production-time layout')
        return {'N' * n for n in (8, 10, 12)}
    components = []
    for item in parts:
        if item == '[-]':
            components.append(('-', 1, 1, True))
            continue
        match = re.fullmatch(r'(\[?)([NXYZ])(\.\.)?(\d+)(\]?)', item)
        if match is None or bool(match[1]) != bool(match[5]):
            raise ValueError(f'Unexpected field descriptor {item!r}')
        width = int(match[4])
        components.append((match[2], 1 if match[3] else width, width, bool(match[1])))
    return shapes(components)


def specification(path):
    if hashlib.sha256(path.read_bytes()).hexdigest() != SPEC:
        raise ValueError('Expected the full versioned General Specifications 26.0.0 PDF')
    table = subprocess.check_output(['pdftotext', '-layout', '-f', '198', '-l', '207', path, '-']).decode()
    table = table.split('   NOTES:')[0].replace('…', '..')
    # Stop at the first format column in each numbered table row. The illustrative
    # unassigned NHRN continuation follows 717 and has no AI of its own.
    rows = re.split(r'^\s{2,5}(\d{2,4}[sn]?(?: to \d{2})?)(?=\s|\()', table, flags=re.M)
    expected = {}
    for key, content in zip(rows[1::2], rows[2::2]):
        match = re.search(r'\b(N[234]\+\S+)[ \t]+(\(FNC1\))?', content)
        if match is None:
            raise ValueError(f'Unreadable format column for {key}')
        for ai in expand(key):
            if ai in expected:
                raise ValueError(f'Duplicate specification row for {ai}')
            expected[ai] = (expected_shapes(ai, match[1]), match[2] is None)
    return expected


# Synthetic witnesses. Ordinary numeric fields use ones, yielding a valid
# November date/time, non-zero measure or winding direction where applicable.
# All-zero full check strings satisfy both GS1 modulo 10 and the IMEI Luhn sum.
def qualified_sample(ai, generic):
    if ai in {'00', '01', '02', '03', '253', '255', '402', '8017', '8018', '8040', '8041'} or ai in {str(i) for i in range(410, 418)}:
        return '0' * len(generic)
    if ai in {'401', '7023', '8004', '8010'}:
        return '9520A'
    if ai == '8003':
        return '0' * 14
    if ai in {'8006', '8026'}:
        return '0' * 14 + '0102'
    if ai == '7040':
        return '0!%_'
    if ai == '7241':
        return '01'
    if ai in {'8013', '8014'}:
        # Section 7.9.5: four zero prefix digits and a one-character reference.
        return '0000AEE'
    if ai in {'4307', '4317'}:
        return 'AF'
    if ai in {'421', '422', '423', '424', '425', '426'}:
        return '004A' if ai == '421' else '004'
    if ai.startswith(('391', '393')):
        return '0081'
    if ai.startswith('703'):
        return '004A'
    return generic


def run_profiles(php, expected):
    # Explicitly record the independently scoped list from GS1 element strings. These
    # probes present structurally sound values and expect typed refusals.
    unsupported = {'7041', '8007', '8110', '8112'}
    samples = []
    letters = str.maketrans('NXYZ', '1a#_')
    for ai, (layouts, predefined) in expected.items():
        widths = {len(v) for v in layouts}
        longest = max(layouts, key=len).translate(letters)
        for layout in sorted(layouts):
            samples.append(('structural', ai, layout.translate(letters), predefined, 'accept'))
        # Exercise every too-short/gapped width plus exactly one over maximum,
        # and a genuine invalid alphabet character at a permitted overall width.
        for width in sorted(set(range(max(widths) + 2)) - widths):
            samples.append(('structural', ai, (longest + '1')[:width], predefined, 'reject'))
        samples.append(('structural', ai, longest[:-1] + ' ', predefined, 'reject'))
        value = qualified_sample(ai, min(layouts, key=len).translate(letters))
        samples.append(('qualified', ai, value, predefined,
                        'unsupported_identifier_class' if ai in unsupported else 'accept'))
    result = subprocess.check_output([php, ROOT / 'tests/Gs1/runtime-probe.php'],
                                     input=json.dumps(samples).encode(), timeout=90)
    report = json.loads(result)
    if report.get('qualified_accept') != 537 or report.get('qualified_unsupported_identifier_class') != 4:
        raise ValueError('Unexpected semantic population')
    print(php, report)


def main():
    args = argparse.ArgumentParser(description=__doc__)
    args.add_argument('pdf', type=Path)
    args.add_argument('--php', default='php')
    args.add_argument('--dictionary', type=Path, default=ROOT / 'resources/gs1/dictionary.php')
    options = args.parse_args()
    expected = specification(options.pdf)
    dictionary = json.loads(subprocess.check_output(
        [options.php, '-r', 'echo json_encode(require $argv[1], JSON_THROW_ON_ERROR);', options.dictionary]))
    if set(expected) != set(dictionary) or len(dictionary) != 541:
        raise ValueError('AI coverage differs from General Specifications 26.0.0')
    for ai, row in dictionary.items():
        fields = [('-' if linters == ['hyphen'] else alphabet, low, high, optional)
                  for alphabet, low, high, optional, linters in row['components']]
        dictionary_shapes = shapes(fields)
        # The dictionary expresses tighter birth-sequence positions via its
        # component linter. This comparison includes that specified constraint.
        if row['components'] == [['X', 3, 3, False, ['posinseqslash']]]:
            dictionary_shapes = {'N/N'}
        if expected[ai] != (dictionary_shapes, row['predefined']):
            raise ValueError(f'Field width, repertoire class or separator disagrees with the specification at AI {ai}')
    run_profiles(options.php, expected)
    print(f'All {len(dictionary)} AI keys, field shapes and separator flags agree with GS1 General Specifications 26.0.0')


if __name__ == '__main__':
    main()
