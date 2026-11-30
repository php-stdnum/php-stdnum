#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Synthetic witnesses for the four issuing fields in Guinean permanent fiscal identification number / Tunisian matricule fiscal / San Marino Codice Operatore Economico / Azerbaijani taxpayer identification number."""
import argparse
import json
from pathlib import Path

FORMAT, LENGTH, CHECK, COMPONENT = ('invalid_' + r for r in ('format', 'length', 'checksum', 'component'))
FIXTURES = Path(__file__).with_name('fixtures')


def luhn(body):
    # Direct expansion of each doubled digit, independently of the PHP helper.
    digits = [int(c) for c in body]
    total = sum(digits[::2]) + sum(sum(map(int, str(2 * d))) for d in digits[1::2])
    return body + str(-total % 10)


def nifp():
    for body in ['00000000', '00000042', '99999999', '42424242', '00000009', '90000000']:
        raw = luhn(body)
        yield raw, None
        yield '-'.join([raw[:3], raw[3:6], raw[6:]]), None
        for replacement in '0123456789':
            if replacement != raw[-1]:
                yield body + replacement, CHECK
    for size in (1, 8, 10, 13, 14, 128):
        yield '0' * size, LENGTH
    for text in ('00000000X', '00-000-0000', '000-0000-00', '000-000000',
                 '000 000 000', '000–000–000', '000-000-000-0042', 'CNT210615'):
        yield text, FORMAT
    yield from contaminants(luhn('00000042'))


def mf():
    for key in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        yield '0000042' + key, None
    for body in ('0', '42', '0042', '0000042', '9999999'):
        yield body + 'l', None
        yield body + 'jAe000', None
        yield body + '/j/A/e/042', None
        yield body + 'J/A/E/042', None
        yield body + ' /J/A/E/042', FORMAT
        yield body + '/JAE/042', None
        yield body + ' J A E 042', None
    for letter in 'ABCDEFGHIJKLMNOPQRSTUVWXYZ':
        yield '0000042L' + letter + 'C000', None
        yield '0000042LA' + letter + '999', None
    for text in ('0000042', '0000042LA', '0000042LM000', '0000042L/A//M/000',
                 '0000042/LAM//000', '0000042/L/A/M00', '0000042//L/A/M/000',
                 '0000042/1/A/M/000', '0000042/L/0/M/000', '0000042/L/A/9/000',
                 '0000042/L/A/M/00X', '0000042/L/A/M/00', '0000042/L/A/M/0000',
                 '0000042  L A M 000', '0000042-L-A-M-000', '00000042L',
                 '00000042LAM000', '0000042/Ł/A/M/000', '123/ /A/M/000', 'L', '7' * 128):
        yield text, FORMAT
    yield from contaminants('0000042LAM000')


def coe():
    for digits in ('0', '1', '42', '042', '0042', '00042', '01234', '99999', '00000'):
        yield digits, None
        yield 'SM' + digits, None
    for text in ('SM', 'sm00042', 'SM 42', 'SM-00042', 'SMM00042', '42SM',
                 '000X2', 'SM0000X', '+42', '-1', '4.2'):
        yield text, FORMAT
    # HUB-SM accepts longer left-zero padding in the separate invoice code field.
    for width in (6, 9, 11, 27, 28):
        yield '123'.zfill(width), None
        yield '0' * width, None
    for text in ('100000', '0100000', '0' * 29, '7' * 128, '42'.zfill(29)):
        yield text, LENGTH
    for size in (6, 7, 9, 126):
        yield 'SM' + '0' * size, LENGTH
    yield from contaminants('SM00042')


def voen():
    # Older nine-place VÖEN and modern ten-place VÖEN have separate field layouts.
    for tail in '0123456789':
        yield '00000000' + tail, None
        for last in '12':
            yield '00000000' + tail + last, None
        if tail not in '12':
            yield '000000000' + tail, COMPONENT
    for size in (1, 7, 8, 11, 17, 128):
        yield '0' * size, LENGTH
    for text in ('1AZ0000001', '00000 0001', '0000000-01', 'AZ0000000001',
                 '0000000001-0000000', '000000000１'):
        yield text, FORMAT
    yield from contaminants('0000000421')


def contaminants(base):
    for text in ('', ' ' + base, base + ' ', base + '\n', base + '\x00', '\t' + base,
                 '０' * len(base), '٠' * len(base)):
        yield text, FORMAT


def freeze(name, source_reference, entries, check):
    path = FIXTURES / (name + '.json')
    old = json.loads(path.read_text()) if path.exists() else []
    rows = [dict(input=value, valid=why is None, reason=why, source_reference=source_reference)
            for value, why in dict(entries).items()]
    if check:
        if [{k: v for k, v in r.items() if k != 'oracles'} for r in old] != rows:
            raise SystemExit('Independent fixture drift in ' + name)
    else:
        observations = {r['input']: r['oracles'] for r in old if 'oracles' in r}
        for row in rows:
            if row['input'] in observations:
                row['oracles'] = observations[row['input']]
        path.write_text(json.dumps(rows, indent=4, ensure_ascii=False) + '\n')
    print(name, len(rows))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    check = parser.parse_args().check
    for name, source_reference, cases in [('gn-nifp', 'docs/reference/gn.md#gn-nifp-provenance', nifp), ('tn-mf', 'docs/reference/tn.md#tn-mf-provenance', mf),
                             ('sm-coe', 'docs/reference/sm.md#sm-coe-provenance', coe), ('az-voen', 'docs/reference/az.md#az-voen-provenance', voen)]:
        freeze(name, source_reference, cases(), check)
