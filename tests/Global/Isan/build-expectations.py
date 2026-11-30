#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first ISAN/V-ISAN control and PRNG expectations, no PHP imports.

The ISAN-IA calculation v2.0 (2007-02-23), pp4-7, gives the recurrence.
Independent completion enumerates all 36 controls through transition tables;
the complete ISO MOD37,36 stream must end in state2. Part2:2023 4.3 excludes
check1 from the 24-digit second check. Public/private ranges are 4.4-4.6.
All non-official values are local synthetic arithmetic, never registration.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
HEX = ALPHABET[:16]
MASK = 2**32 - 1
AGENCY = 'https://isan.org/docs/isan_check_digit_calculation_v2.0.pdf'
GUIDE = 'https://www.isan.org/docs/isan_user_guide.pdf'
PART1 = 'https://cdn.standards.iteh.ai/samples/83123/b36657c3c93c49f78bc4f4092bbe4591/ISO-15706-1-2023.pdf'
PART2 = 'https://cdn.standards.iteh.ai/samples/83124/272e013e46454d6ea497aedb2456770d/ISO-15706-2-2023.pdf'


def recurrence(body):
    product = 36
    for digit in body:
        intermediate = product + HEX.index(digit)
        if intermediate >= 36:
            intermediate -= 36
        if intermediate == 0:
            intermediate = 36
        product = 2 * intermediate
        if product >= 37:
            product -= 37
    return ALPHABET[0 if product == 1 else 37 - product], product


# A separate full-state transition table and exhaustive final-character search.
TRANSITION = {state: {digit: 2 * (((state + digit - 1) % 36) + 1) % 37
                      for digit in range(36)} for state in range(1, 37)}


def completion(body):
    state = 36
    for digit in body:
        state = TRANSITION[state][ALPHABET.index(digit)]
    matches = [ALPHABET[digit] for digit in range(36) if TRANSITION[state][digit] == 2]
    assert len(matches) == 1
    assert matches[0] == recurrence(body)[0]
    return matches[0]


def code(body):
    assert len(body) in [16, 24] and all(digit in HEX for digit in body)
    first = completion(body[:16])
    return body[:16] + first + (body[16:] + completion(body) if len(body) == 24 else '')


def grouped(raw):
    result = '-'.join(raw[index:index + 4] for index in range(0, 16, 4)) + '-' + raw[16]
    if len(raw) == 26:
        result += '-' + raw[17:21] + '-' + raw[21:25] + '-' + raw[25]
    return result


def draw_words(seed):
    state = seed & MASK
    words = []
    for _ in range(24):
        state = (state + 0x6D2B79F5) & MASK
        word = ((state ^ (state >> 15)) * (state | 1)) & MASK
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK
        words.append((word ^ (word >> 14)) & MASK)
    return words


def build():
    official = [
        {'type': 'isan', 'value': 'B159D8FA01240000K', 'source': AGENCY, 'location': 'v2.0, pp4/7'},
        {'type': 'isan', 'value': '2B1AFF173E200000S', 'source': PART1, 'location': '2023,4.2,p2'},
        {'type': 'isan', 'value': '0123123032102310J', 'source': PART1, 'location': '2023,4.3,p2'},
        {'type': 'isan', 'value': '188166C734206541Y', 'source': PART1, 'location': '2023,6.4,p3,first illustration'},
        {'type': 'visan', 'value': '000000003A8D0000Z000000006', 'source': GUIDE, 'location': 'v2.4,2.2,p9'},
    ]
    for row in official:
        raw = row['value']
        assert code(raw[:16] + (raw[17:25] if len(raw) == 26 else '')) == raw
        row['separated'] = grouped(raw)
        row['printed'] = 'ISAN ' + row['separated']
    # Literal defective illustrations are never silently repaired into official examples.
    discrepancies = [
        {'type': 'isan', 'printed': '01231230321023101', 'computed': '0123123032102310J',
         'source': 'https://datatracker.ietf.org/doc/rfc4246/', 'location': '2006,section2,p2'},
        {'type': 'visan', 'printed': '188166C73420654199F3A0245U', 'computed': '188166C734206541Y9F3A0245O',
         'source': 'https://datatracker.ietf.org/doc/rfc4246/', 'location': '2006,section2,p2'},
        {'type': 'isan', 'printed': '118166C734206541Y', 'computed': '118166C734206541N',
         'source': PART1, 'location': '2023,6.4,p3,second illustration'},
        {'type': 'visan', 'printed': '188166C734206541X9F3A0245Y', 'computed': '188166C734206541Y9F3A0245O',
         'source': GUIDE, 'location': 'v2.4,2.4,p10,XML illustration2'},
    ]
    for row in discrepancies:
        raw = row['printed']
        assert code(raw[:16] + (raw[17:25] if len(raw) == 26 else '')) == row['computed'] != raw
    controls = {}
    for identifier, width in [('isan', 16), ('visan', 24)]:
        found = {}
        for suffix in range(4096):
            body = format(suffix, '0' + str(width) + 'X')
            control, product = recurrence(body)
            found.setdefault(control, {'body': body, 'value': code(body), 'control': control, 'product': product})
            if len(found) == 36:
                break
        assert set(found) == set(ALPHABET)
        controls[identifier] = [found[control] for control in ALPHABET]
    positional = {identifier: [code('0' * position + digit + '0' * (width - position - 1))
                              for position in range(width) for digit in HEX]
                  for identifier, width in [('isan', 16), ('visan', 24)]}
    versions = ['00000000', '00000001', 'EFFFFFFE', 'EFFFFFFF', 'F0000000', 'F0000001', 'FFFFFFFF']
    boundaries = [{'version': version, 'value': code('000000003A8D0000' + version),
                   'kind': 'None' if version == '00000000' else ('Private' if version[0] == 'F' else 'Public')}
                  for version in versions]
    native = {'schema_version': 1, 'identities': ['global.isan', 'global.visan'],
              'control_standard': 'ISO 7064 MOD 37,36', 'body_widths': [16, 24], 'canonical_widths': [17, 26],
              'official_examples': official, 'source_discrepancies': discrepancies, 'controls': controls,
              'positional': positional, 'version_boundaries': boundaries,
              'body_endpoints': {key: [code('0' * width), code('F' * width)] for key, width in [('isan',16),('visan',24)]}}
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    rows = []
    for seed in seeds:
        words = draw_words(seed)
        body = ''.join(HEX[word * 16 // 2**32] for word in words)
        rows.append({'seed': seed, 'isan': code(body[:16]), 'visan': code(body), 'draws_u32': words})
    assert {row['isan'][16] for row in rows[:2000]} == set(ALPHABET)
    assert {row['visan'][25] for row in rows[:2000]} == set(ALPHABET)
    faker = {'schema_version':1,'algorithm':'mulberry32','local_draws':{'isan':16,'visan':24},
             'digit_range':[0,15],'policy':'Synthetic local structure and arithmetic only; no issuance, registration, reservation or uniqueness guarantee.',
             'rows':rows}
    return {'native.generated.json':native,'faker.generated.json':faker}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        encoded = (json.dumps(data, indent=2) + '\n').encode()
        target = HERE / name
        if args.check:
            if not target.is_file() or target.read_bytes() != encoded:
                raise SystemExit('ISAN independent fixture drift: ' + name)
        else:
            target.write_bytes(encoded)
    print('ISAN/V-ISAN:5 checked official examples;4 defective literal illustrations;36+36 controls;256+384 positional;7 version boundaries;2008 seeds; ' + ('exact' if args.check else 'written'))
