#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent DOI source vectors and local test-sampler expectations.

Imports no PHP/library/oracle code. DOI formation follows DOI Foundation,
DOI Handbook, September 2025, printed pp37–41 (body4.3 and4.7). Public
ISO26324:2025 preview §4.1.1 independently supplies Graphic/case semantics.
Seed words are a standalone integer mulberry32 calculation.
"""
import argparse
import json
from pathlib import Path
from urllib.parse import quote

HERE = Path(__file__).resolve().parent
HANDBOOK = 'https://www.doi.org/doi-handbook/DOIHandbook_2025.pdf'
SAFE = "-._~!$&'()*+;=:@"
LOWER = str.maketrans('ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')


def canonical(value):
    return value.translate(LOWER)


def uri(raw):
    prefix, suffix = raw.split('/', 1)
    return 'https://doi.org/' + quote(prefix, safe=SAFE) + '/' + quote(suffix, safe=SAFE)


def sample(seed):
    state = seed & 0xFFFFFFFF
    words = []
    for _ in range(16):
        state = (state + 0x6D2B79F5) & 0xFFFFFFFF
        word = ((state ^ (state >> 15)) * (state | 1)) & 0xFFFFFFFF
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & 0xFFFFFFFF)) & 0xFFFFFFFF
        word = (word ^ (word >> 14)) & 0xFFFFFFFF
        words.append(word)
    return '10.1000/stdnum.' + ''.join('0123456789abcdef'[word // 2**28] for word in words), words


def build():
    official = [
        ('10.5594/SMPTE.ST2067-21.2020', 'ISO26324:2025 §4.1.1 example1; Handbook p37'),
        ('10.26321/Á.GUTIÉRREZ.ZARZA.02.2018.03', 'ISO26324:2025 §4.1.1 example2; Handbook p39'),
        ('10.26321/á.gutiérrez.zarza.02.2018.03', 'ISO26324:2025 §4.1.1 example2; Handbook p39'),
        ('10.1000/123456', 'Handbook p38 body4.3.3 example1'),
        ('10.1038/issn.1476-4687', 'Handbook p38 body4.3.3 hypothetical example2'),
        ('10.1000/456#789', 'Handbook p41 body4.7 percent-encoding example'),
    ]
    synthetics = [
        '10.1/x', '10.0/x', '10.0000/x', '10.500.100/x', '10.1.2.3/x',
        '0/x', '1/x', '11/x', '0010/x', '12345678901234567890.0.00/x',
        '10.1//', '10.1/a/b/c', '10.1/a b', '10.1/a ', '10.1/ ',
        '10.1/é', '10.1/e\u0301', '10.1/Á', '10.1/A\u0301',
        '10.1/Å', '10.1/Å', '10.1/日本語', '10.1/🙂', '10.1/\U00020000',
        '10.1/\u0301', '10.1/\u00a0', '10.1/\u1680', '10.1/\u2000', '10.1/\u2007',
        '10.1/\u202f', '10.1/\u205f', '10.1/\u3000', '10.1/\ufe0f',
        '10.1/+!$&\'()*,:;=@[]<>?#{}/%\\', '10.1/%2F', '10.1/%00', '10.1/%',
        '10.1/.', '10.1/..', '10.1/./x', '10.1/a/../b', '10.1/a.', '10.1/(a)',
        '10.1/0', '10.1/1', '10.1/2', '10.1/9999999999999999999999',
    ]
    rows = []
    for value, basis in official + [(v, 'independent construction within sourced grammar; no allocation claim') for v in synthetics]:
        raw = canonical(value)
        rows.append({'input': value, 'canonical': raw, 'prefix': raw.split('/', 1)[0], 'suffix': raw.split('/', 1)[1],
                     'uri': uri(raw), 'basis': basis})
    assert uri('10.1/a/b%2F #,+?') == 'https://doi.org/10.1/a%2Fb%252F%20%23%2C+%3F'
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'local_draws': 16,
             'prefix': '10.1000/stdnum.', 'rows': [
                 {'seed': seed, 'doi': sample(seed)[0], 'draws_u32': sample(seed)[1]} for seed in seeds]}
    native = {'schema_version': 1, 'source': HANDBOOK, 'source_date': '2025-09', 'official_count': len(official), 'rows': rows}
    return {'native.generated.json': native, 'faker.generated.json': faker}


if __name__ == '__main__':
    p = argparse.ArgumentParser()
    p.add_argument('--check', action='store_true')
    args = p.parse_args()
    for name, data in build().items():
        expected = (json.dumps(data, indent=2, ensure_ascii=False) + '\n').encode()
        path = HERE / name
        if args.check:
            if not path.is_file() or path.read_bytes() != expected:
                raise SystemExit('DOI independent fixture drift: ' + name)
        else:
            path.write_bytes(expected)
    print('DOI:6 primary illustrations;47 synthetic grammar cases;2008 independent16-draw seed rows: ' + ('exact' if args.check else 'written'))
