#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent ISO 6166 expectations, without PHP or production source reads.

Control formation follows Deutsche Boerse's published MOD10 Double-Add-Double
example: expand letters A10..Z35, double the rightmost body digit and alternate
leftwards, sum product digits and take the complement to a multiple of ten.
The complete-code cross-check instead scans decimal text from the left.
The separately selected local test domain is DE + 000 + six numeric WKN-shaped
characters, sampled by one mulberry32 draw. This is no allocation claim.
"""
import argparse
import json
from pathlib import Path

ALNUM = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
NATIONAL = '''AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI
BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV
CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF
GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR
IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY
MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG
NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW
SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK
TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM
ZW'''.split()
HISTORICAL = ['AN', 'CS', 'NQ', 'YU', 'ZR']
SPECIAL = ['EU', 'EZ', 'XA', 'XB', 'XC', 'XD', 'XK', 'XS', 'XT']
CONTROL_SOURCE = 'https://cashmarket.deutsche-boerse.com/cash-de/Get-Listed/List-Products/Aktien/regulierter-market/prime-standard/Listingprozess-Regulierter-Markt-Prime-Standard-4345296?frag=4345154'


def expanded(value):
    return ''.join(str(ALNUM.index(c)) if c in ALNUM[10:] else c for c in value)


def control(body):
    # Double every other decimal digit beginning with the rightmost BODY digit.
    terms = [int(c) * (2 if i % 2 == 0 else 1) for i, c in enumerate(expanded(body)[::-1])]
    return (-sum(sum(map(int, str(term))) for term in terms)) % 10


def whole_sum(value):
    digits = expanded(value)
    # A full ISIN leaves its rightmost decimal check digit undoubled.
    products = [int(c) * (2 if i % 2 == len(digits) % 2 else 1) for i, c in enumerate(digits)]
    return sum(product - 9 if product > 9 else product for product in products)


def number(body):
    assert len(body) == 11 and all(c in ALNUM for c in body)
    value = body + str(control(body))
    assert whole_sum(value) % 10 == 0
    return value


def word(seed):
    mask = (1 << 32) - 1
    state = ((seed & mask) + 0x6D2B79F5) & mask
    value = ((state ^ (state >> 15)) * (state | 1)) & mask
    value ^= (value + (((value ^ (value >> 7)) * (value | 61)) & mask)) & mask
    return (value ^ (value >> 14)) & mask


def fake(seed):
    drawn = word(seed) * 1000000 // (1 << 32)
    return number('DE000' + f'{drawn:06d}')


def render():
    assert len(NATIONAL) == len(set(NATIONAL)) == 249
    accepted = sorted(NATIONAL + HISTORICAL + SPECIAL)
    assert len(accepted) == len(set(accepted)) == 263
    # Published illustration is distinct from every independently chosen body.
    examples = [{'value': 'DE000BAY0017', 'body': 'DE000BAY001', 'expanded_body': '1314000111034001',
                 'weighted_body_sum': 33, 'source_url': CONTROL_SOURCE},
                {'value': 'DE000ENAG999', 'body': 'DE000ENAG99', 'expanded_body': '13140001423101699',
                 'weighted_body_sum': 51, 'source_url': CONTROL_SOURCE}]
    for row in examples:
        assert number(row['body']) == row['value'] and expanded(row['body']) == row['expanded_body']
        assert whole_sum(row['value']) == row['weighted_body_sum'] + int(row['value'][-1])
    bodies = [('each expanded ' + c, 'DE' + c * 9) for c in ALNUM]
    bodies += [('leading zero numeric national part', 'DE000123456'),
               ('alternating letters and digits', 'FR0A1B2C3D4'),
               ('full alphabetic NSIN', 'USABCDEFGHI'),
               ('no universal CUSIP control', 'US000000001'),
               ('no universal SEDOL control', 'GB000000001'),
               ('no universal German padding restriction', 'DE987654321')]
    positives = [{'label': label, 'body': body, 'expanded_body': expanded(body), 'value': number(body)}
                 for label, body in bodies]
    residues = {}
    for tail in range(100):
        body = 'DE000' + f'{tail:06d}'
        residues.setdefault(control(body), {'control': control(body), 'value': number(body)})
    assert sorted(residues) == list(range(10))
    complement = sorted(set(a + b for a in ALNUM[10:] for b in ALNUM[10:]) - set(accepted))
    native = {'schema_version': 1, 'id': 'global.isin',
              'prefix_policy': {'version': 'ANNA January 2024 + Guidelines26 June2026 + Members12June2026',
                                'national': NATIONAL, 'historical': HISTORICAL, 'special': SPECIAL},
              'published_control_examples': examples, 'synthetic_positives': positives,
              'controls': [residues[i] for i in range(10)],
              'approved_prefixes': [{'prefix': prefix, 'value': number(prefix + '0A1B2C3D4')} for prefix in accepted],
              'unqualified_prefixes': [{'prefix': prefix, 'value': number(prefix + '0A1B2C3D4')} for prefix in complement]}
    seeds = list(range(2000)) + [-1, -42, (1 << 31) - 1, (1 << 32) - 1,
                                 1 << 32, (1 << 32) + 42, -(1 << 63), (1 << 63) - 1]
    faker = {'schema_version': 1, 'id': 'global.isin', 'country': 'DE', 'fixed_body_prefix': 'DE000',
             'numeric_min': 0, 'numeric_max': 999999, 'local_draws': 1,
             'rows': [[seed, fake(seed)] for seed in seeds],
             'endpoints': [[seed, fake(seed)] for seed in [879806, 1600082]]}
    assert faker['endpoints'][0][1][5:11] == '000000'
    assert faker['endpoints'][1][1][5:11] == '999999'
    return {name: (json.dumps(value, indent=2) + '\n').encode()
            for name, value in [('native.generated.json', native), ('faker.generated.json', faker)]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for filename, content in render().items():
        target = Path(__file__).with_name(filename)
        if args.check:
            if not target.is_file() or target.read_bytes() != content:
                raise SystemExit('ISIN independent expectation fixture missing or stale: ' + filename)
        else:
            target.write_bytes(content)
    print('ISIN independent expectations: 42 synthetic bodies, 10 controls, 263 prefixes/413 complement, 2008 seeds/2 endpoints')


if __name__ == '__main__':
    main()
