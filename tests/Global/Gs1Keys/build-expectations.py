#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent GS1 GLN/SSCC expectations; reads no production PHP.

Complete-code left-to-right weighted sums and a search for each control digit
are independent of the production body completion. Published illustrations are
kept separate from synthetic arithmetic samples. Faker words implement uint32
mulberry32 directly; no external implementation is copied or consulted.
"""
import argparse
import json
from pathlib import Path

GENERAL = 'https://ref.gs1.org/standards/genspecs/26.0.0/'
DENMARK = 'https://www.gs1.dk/en/gs1-standarder/sscc'


def weighted(value):
    return sum(int(c) * (3 if (len(value)-i) % 2 == 0 else 1) for i, c in enumerate(value))


def complete(body):
    candidates = [body + str(c) for c in range(10) if weighted(body + str(c)) % 10 == 0]
    assert len(candidates) == 1
    return candidates[0]


def words(seed):
    state = seed & 0xffffffff
    while True:
        state = (state + 0x6D2B79F5) & 0xffffffff
        word = ((state ^ (state >> 15)) * (state | 1)) & 0xffffffff
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & 0xffffffff)) & 0xffffffff
        yield (word ^ (word >> 14)) & 0xffffffff


def fake(width, seed):
    stream = words(seed)
    return complete(''.join(str(next(stream) * 10 // (1 << 32)) for _ in range(width - 1)))


def render():
    official_gln = [dict(value=value, source_url=GENERAL, source_section=section, purpose='published illustration')
                    for value, section in [('9521234500018', '1.4.2 p70'),
                                           ('5412345678908', '2.6.6 figure2-9 p170'),
                                           ('3898765432108', '5.11.2 figure5-54 p393')]]
    official_sscc = [dict(value=value, company_prefix_length=n, source_url=DENMARK,
                         source_section='SSCC based on ' + str(n) + ' digits', purpose='published illustration')
                     for n, value in [(7, '357123450000000015'), (8, '357123456000000017'),
                                      (9, '357123456700000010'), (10, '357123456780000016'),
                                      (11, '357123456789000017')]]
    for row in official_gln + official_sscc:
        assert weighted(row['value']) % 10 == 0
    native = {'schema_version': 1, 'official_gln': official_gln, 'official_sscc': official_sscc,
              'official_18_digit_control': {'value': '376104250021234569', 'body_sum': 101,
                                           'source_url': GENERAL, 'source_section': '7.9.1 table7-9 p545',
                                           'purpose': 'generic18digit control example; no SSCC assignment claim'},
              'cases': []}
    for width in [13, 18]:
        controls = {}
        for suffix in range(100):
            value = complete('0' * (width-3) + f'{suffix:02d}')
            controls.setdefault(int(value[-1]), value)
        assert sorted(controls) == list(range(10))
        positional = [dict(position=i, body_digit=d, value=complete('0'*i + str(d) + '0'*(width-i-2)))
                      for i in range(width-1) for d in [1, 2, 5, 9]]
        native['cases'].append({'width': width, 'leading_zero': complete('01234567890123456'[:width-1]),
                                'all_zero': '0'*width, 'all_nine_body': complete('9'*(width-1)),
                                'controls': [{'digit': d, 'value': controls[d]} for d in range(10)],
                                'positional': positional,
                                'extension_values': [complete(str(d)+'0123456789012345') for d in range(10)] if width == 18 else [],
                                'prefix_samples': [complete(prefix+'0'*(width-1-len(prefix)))
                                                   for prefix in ['0','00','0614141','200','952','999']]})
    seeds = list(range(2000)) + [-1, -42, (1 << 31)-1, (1 << 32)-1,
                                1 << 32, (1 << 32)+42, -(1 << 63), (1 << 63)-1]
    faker = {'schema_version': 1, 'algorithm': 'mulberry32',
             'cases': [{'width': width, 'local_draws': width-1,
                        'rows': [[seed, fake(width,seed)] for seed in seeds]} for width in [13,18]]}
    return {name: (json.dumps(data,indent=2)+'\n').encode() for name,data in
            [('native.generated.json',native),('faker.generated.json',faker)]}


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check',action='store_true')
    args=parser.parse_args()
    for name,data in render().items():
        path=Path(__file__).with_name(name)
        if args.check:
            if not path.is_file() or path.read_bytes()!=data:
                raise SystemExit('GS1 key independent fixture missing or stale: '+name)
        else:
            path.write_bytes(data)
    print('GLN/SSCC fixtures:8 named illustrations,1 generic control example,20 controls,116 position cases,2008 seeds/type')


if __name__=='__main__':
    main()
