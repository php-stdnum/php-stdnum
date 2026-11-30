#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic equation vectors independently of all production PHP code.

Equations: Skatteetaten, nytt-fodselsnummer-fra-2032; date projection:
issuer-linked foedselsEllerDNummerValidator.js, retrieved 2026-11-08.
No generated value is submitted to an authority. --check refuses byte drift.
"""
import argparse
import datetime
import json
from pathlib import Path

W1 = (3, 7, 6, 1, 8, 9, 4, 5, 2)
W2 = (5, 4, 3, 2, 7, 6, 5, 4, 3, 2)


def weighted(text, weights):
    assert len(text) == len(weights)
    return sum(int(digit) * weight for digit, weight in zip(text, weights))


def controls(body, branch):
    k1 = 11 + branch - weighted(body, W1) % 11
    if k1 > 10:
        k1 -= 11
    if k1 == 10:
        return None
    k2 = (-weighted(body + str(k1), W2)) % 11
    return None if k2 == 10 else str(k1) + str(k2)


def date_component(value, d_number):
    day = int(value[:2]) - (40 if d_number else 0)
    try:
        datetime.date(2000 + int(value[4:6]), int(value[2:4]), day)
        return True
    except ValueError:
        return False


def describe(value, d_number):
    assert len(value) == 11 and value.isascii() and value.isdigit()
    component = date_component(value, d_number)
    s1 = weighted(value[:9], W1)
    s2 = weighted(value[:10], W2)
    r1 = (s1 + int(value[9])) % 11
    r2 = (s2 + int(value[10])) % 11
    structural = component and r1 in (0, 1, 2, 3) and r2 == 0
    legacy = component and r1 == 0 and r2 == 0
    return {'value': value, 'd_number': d_number, 'sum1': s1, 'sum2': s2,
            'residue1': r1, 'residue2': r2, 'component': component,
            'structural': structural, 'legacy': legacy}


def construct(prefix, start, branch=0):
    for candidate in range(start, 1000):
        body = prefix + f'{candidate:03}'
        pair = controls(body, branch)
        if pair is not None:
            return body + pair
    raise AssertionError('Finite candidate domain exhausted')


def build():
    rows = {}
    def add(label, value, d_number, source='independently-constructed'):
        assert label not in rows
        rows[label] = {**describe(value, d_number), 'provenance': source}

    # Complete eleven-digit worked/next-allocation examples in the official page.
    add('FNR-integration-zero-prefix', '01010000110', False)
    add('D-integration-zero-individual', '41010000023', True)
    for value in ('02013299997', '02013299903', '02013299806',
                  '30108299920', '30108299939'):
        add('official-2032-' + value, value, False, 'official-2032-illustration')
    add('official-java-illustration', '20036914700', False,
        'official-java-technical-illustration')

    # Deliberately cover each residue of the first nine-digit weighted sum and
    # every allowed expanded branch. One failed branch does not void the others.
    for d_number, prefix in ((False, '010100'), (True, '410100')):
        tag = 'D' if d_number else 'FNR'
        for remainder in range(11):
            body = next(prefix + f'{i:03}' for i in range(1000)
                        if weighted(prefix + f'{i:03}', W1) % 11 == remainder)
            for branch in range(4):
                pair = controls(body, branch)
                if pair is not None:
                    add(f'{tag}-sum1-r{remainder}-branch{branch}', body + pair, d_number)
            # Complete decimal controls test both unusable controls and k2's
            # dependence on the actual chosen k1 without constructing digit10.
            for k1 in range(10):
                for k2 in range(10):
                    add(f'{tag}-all-controls-r{remainder}-{k1}{k2}', body + str(k1) + str(k2), d_number)

    # Independent strict calendar and administrative-date projections. YY00
    # deliberately admits Feb29 without claiming a particular birth century.
    for d_number in (False, True):
        tag = 'D' if d_number else 'FNR'
        for day, month, yy in ((0, 1, 0), (32, 1, 0), (1, 0, 0), (1, 13, 0),
                              (31, 4, 0), (30, 2, 0), (29, 2, 1), (29, 2, 0),
                              (29, 2, 4), (31, 12, 99), (1, 1, 32), (1, 1, 82)):
            prefix = f'{day + (40 if d_number else 0):02}{month:02}{yy:02}'
            add(f'{tag}-calendar-{day:02}-{month:02}-{yy:02}', construct(prefix, 0), d_number)

    # D-series expansion: the ordinary month constructions below are new
    # arithmetic specimens. They are NOT the issuer's +80 test records decoded
    # without recomputing controls, and are NOT claims of production issuance.
    for yy in (0, 39, 40, 99):
        for individual in (0, 199, 200, 499, 500, 599, 600, 610, 656, 756, 999):
            body = f'4101{yy:02}{individual:03}'
            pairs = [(branch, controls(body, branch)) for branch in range(4)]
            branch, pair = next((b, p) for b, p in pairs if p is not None)
            add(f'D-extended-YY{yy:02}-individual{individual:03}-branch{branch}', body + pair, True)

    # The six official extended-series examples have +80 test months and are
    # refused by the ordinary native types even when their equations pass.
    for value in ('41814061033', '41814065640', '41814075603',
                  '41810021827', '41810025091', '41810034422'):
        add('official-test-month-' + value, value, True, 'official-2021-synthetic-test-example')

    # Numerically valid controls do not erase the native FNR/D marker distinction.
    for prefix in ('000100', '400100', '720100', '800100', '990100'):
        value = construct(prefix, 0)
        add('FNR-wrong-marker-' + prefix, value, False)
        add('D-wrong-marker-' + prefix, value, True)

    assert len(rows) > 2200
    assert {row['residue1'] for row in rows.values() if row['structural']} == {0, 1, 2, 3}
    assert any(row['legacy'] and row['value'][9] == '0' for row in rows.values())
    assert any(row['legacy'] and row['value'][10] == '0' for row in rows.values())
    assert any(row['component'] and row['residue1'] == 0 and row['residue2'] != 0 for row in rows.values())
    assert describe('02013299997', False)['sum1'] == 156
    assert describe('02013299997', False)['sum2'] == 169
    assert describe('30108299920', False)['sum1'] == 196
    assert describe('30108299939', False)['sum2'] == 200
    return {'schema': 1, 'source': 'Skatteetaten current and 2032 equations; independent constructions', 'rows': rows}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = Path(__file__).with_name('vectors.json')
    expected = (json.dumps(build(), ensure_ascii=False, indent=2) + '\n').encode()
    if args.check:
        assert target.read_bytes() == expected, 'Norwegian equation vector drift'
    else:
        target.write_bytes(expected)
    print(f'{len(build()["rows"])} source-derived Norwegian equation vectors; ' + ('identical' if args.check else 'written'))
