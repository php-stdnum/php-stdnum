#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent source-first IMO ship arithmetic and mulberry32 fixtures.

Revenue AIS V2 v3.09 (21 October 2026), BR7040 p34 provides the six
weights and 7654329 example. IMO A.1215(34), Annex paragraph5 p3 specifies
seven digits; its 8712345 illustration contradicts BR7040 (sum128).
The FAQ p2's ordinary 1000000..9999999 interval qualifies the Faker subset,
without creating a leading-zero rejection or an assignment claim.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
MASK = 2**32 - 1


def control(body):
    assert len(body) == 6 and body.isascii() and body.isdecimal()
    return sum(int(char) * weight for char, weight in zip(body, [7, 6, 5, 4, 3, 2])) % 10


def checked(body):
    return body + str(control(body))


def draws(seed):
    state = seed & MASK
    result = []
    for _ in range(6):
        state = (state + 0x6D2B79F5) & MASK
        word = ((state ^ (state >> 15)) * (state | 1)) & MASK
        word ^= (word + (((word ^ (word >> 7)) * (word | 61)) & MASK)) & MASK
        result.append((word ^ (word >> 14)) & MASK)
    return result


def build():
    assert checked('765432') == '7654329'
    assert checked('871234') == '8712348'
    positions = []
    for position in range(6):
        for digit in '0123456789':
            body = '000000'[:position] + digit + '000000'[position + 1:]
            positions.append(checked(body))
    controls = {}
    for number in range(100):
        value = checked(str(number).zfill(6))
        controls.setdefault(value[-1], value)
    assert set(controls) == set('0123456789')
    native = {'schema_version': 1, 'official': ['7654329'],
              'conflicting_illustration': '8712345', 'conflicting_sum': 128,
              'controls': [controls[str(n)] for n in range(10)],
              'positions': positions,
              'boundaries': [checked(x) for x in ['000000', '000001', '099999', '100000', '999999']]}
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                                4294967338, -9223372036854775808, 9223372036854775807]
    rows = []
    for seed in seeds:
        words = draws(seed)
        body = str(1 + words[0] * 9 // 2**32) + ''.join(str(w * 10 // 2**32) for w in words[1:])
        rows.append({'seed': seed, 'value': checked(body), 'draws_u32': words})
    corpus = []
    def add(value, valid, note, reason=None):
        row = {'input': value, 'valid': valid, 'note': note}
        if reason is not None:
            row['reason'] = reason
        corpus.append(row)
    for value in dict.fromkeys(native['official'] + native['positions'] + native['controls'] + native['boundaries']):
        add(value, True, 'Revenue BR7040 published example or independent arithmetic construction; no assignment claim.')
    for value in native['controls']:
        add(value[:6] + str((int(value[-1]) + 1) % 10), False, 'Independent changed control.', 'invalid_checksum')
    add('8712345', False, 'IMO current illustration conflicts with weighted arithmetic:128 mod10=8; no exception.', 'invalid_checksum')
    for value in ['IMO7654329', 'IMO 7654329', 'imo7654329', 'iMo   7654329', ' \tIMO 7654329\r\n', '\f7654329\v']:
        add(value, True, 'Source prefix and explicit API ASCII case/outer-whitespace tolerances.')
    for value in ['1', '765432', '76543299', '12345678', '07654329', 'IMO 12345678', '0' * 128]:
        add(value, False, 'Current ordinary ship number requires seven digits; no future activation.', 'invalid_length')
    for value in ['', ' ', 'IMO', 'IMO ', 'IMO-7654329', 'IMO:7654329', 'IMO\t7654329', 'IMO\n7654329', '7 654329', '765432 9',
                  'IMO Company 7654329', 'IMO Registered Owner 7654329', 'MMSI7654329', 'ENI07654329',
                  '７６５４３２９', '٧٦٥٤٣٢٩', '765432A', '+7654329', '7654329\0', '\u00a07654329', '7654329\u00a0']:
        add(value, False, 'Outside the deliberately limited ship parser; other identifier types remain distinct.', 'invalid_format')
    add('0' * 129, False, 'Original input exceeds128byte API budget before normalization.', 'input_too_large')
    return {HERE/'native.generated.json': native,
            HERE/'faker.generated.json': {'schema_version': 1, 'algorithm': 'mulberry32', 'local_draws': 6, 'rows': rows},
            HERE.parents[1]/'Oracle/fixtures/global-imo.json': corpus}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for path, value in build().items():
        output = json.dumps(value, indent=2) + '\n'
        if args.check:
            if not path.is_file() or path.read_text() != output:
                raise SystemExit('IMO expectation drift: ' + str(path))
        else:
            path.write_text(output)
    print('Independent IMO expectations: Revenue7654329; conflicting8712345=>128;60positions;10controls;5boundaries;2008seeds; '
          + ('exact' if args.check else 'written'))
