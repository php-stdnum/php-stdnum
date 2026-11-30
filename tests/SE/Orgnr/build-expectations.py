#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build Orgnr expectations independently of PHP, stdnum modules and Fakers.

Skatteverket's currently linked OCR calculator v1.0.6, named routine
_checkPersOrgControlDigit, explicitly checks both personal and organisation
identities after a two-digit presentation prefix. Double alternate body digits,
add decimal product digits, then complete to a multiple of ten. This independent
builder instead uses a digit contribution table and enumerates all ten controls.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = 'https://www.skatteverket.se/download/18.70685bee19c85dd5dd012f7/1772627452666/ocr-berakning.1.0.6.min.js'
DOUBLE = (0, 2, 4, 6, 8, 1, 3, 5, 7, 9)


def total(raw):
    assert len(raw) == 10 and raw.isascii() and raw.isdecimal()
    return sum(DOUBLE[int(d)] for d in raw[0::2]) + sum(map(int, raw[1::2]))


def complete(body):
    answers = [body + str(d) for d in range(10) if total(body + str(d)) % 10 == 0]
    assert len(answers) == 1
    return answers[0]


def words(seed):
    state = seed % (1 << 32)
    while True:
        state = (state + 0x6D2B79F5) % (1 << 32)
        word = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        word ^= (word + ((word ^ (word >> 7)) * (word | 61)) % (1 << 32)) % (1 << 32)
        yield (word ^ (word >> 14)) % (1 << 32)


def fake(seed):
    stream = words(seed)
    body = ''.join(str((2 if i == 2 else 0) + next(stream) * (8 if i == 2 else 10) // (1 << 32)) for i in range(9))
    return complete(body)


def build():
    examples = [complete('123456789'), complete('112000000'), complete('222222222')]
    assert examples == ['1234567897', '1120000003', '2222222222']
    assert all(total(value) % 10 == 0 and value[2] >= '2' for value in examples)
    assert complete('002000000') == '0020000006'
    controls = sorted([complete('00200000' + str(d)) for d in range(10)], key=lambda value: value[-1])
    assert [value[-1] for value in controls] == list('0123456789')
    thirds = [complete('00' + str(d) + '000000') for d in range(10)]
    leading = [complete(str(d) + '02000000') for d in range(10)]
    seeds = list(range(64)) + [-1, -42, 2147483647, 2147483648, 4294967295, 4294967296,
                               4294967338, -9223372036854775808, 9223372036854775807]
    fakers = [{'seed': seed, 'value': fake(seed)} for seed in seeds]
    assert set(row['value'][2] for row in fakers) == set('23456789')
    assert set(row['value'][-1] for row in fakers) == set('0123456789')
    assert any(row['value'].startswith('0') for row in fakers)
    native = {'schema_version': 1, 'identity': 'se.orgnr', 'source': SOURCE, 'examples': examples,
              'controls': controls, 'thirds': thirds, 'leading': leading,
              'edges': [complete('002000000'), complete('999999999'), complete('009999999'), complete('112000000')]}
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draws': 9, 'rows': fakers}
    corpus = [{'input': value, 'valid': True, 'note': 'Independent synthetic structure from issuer arithmetic; no issued-entity claim.'} for value in examples]
    corpus += [{'input': value, 'valid': True, 'note': 'Independently constructed structural value; no assignment claim.'} for value in native['edges']]
    corpus += [{'input': value, 'valid': False, 'reason': reason} for value, reason in [
        ('0020000000', 'invalid_checksum'), ('0000000000', 'invalid_component'),
        (thirds[1], 'invalid_component'), ('123456789', 'invalid_length'), ('12345678970', 'invalid_length'),
        ('191234567897', 'invalid_format'), ('SE123456789701', 'invalid_format'), ('123456789701', 'invalid_format'),
        ('12 3456-7897', 'invalid_format'), ('123456+7897', 'invalid_format'), ('１２３４５６７８９７', 'invalid_format'),
    ]]
    return {HERE/'native.generated.json': native, HERE/'faker.generated.json': faker,
            HERE.parent.parent/'Oracle/fixtures/se-orgnr.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    result = build()
    for path, data in result.items():
        content = (json.dumps(data, indent=2, ensure_ascii=False) + '\n').encode()
        if args.check:
            if not path.is_file() or path.read_bytes() != content:
                raise SystemExit('Orgnr expectation fixture missing or stale: ' + str(path))
        else:
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(content)
    print('Orgnr expectations: 3 synthetic; 10 controls; 10 third digits; 10 first digits; 4 edges; 73 seeds; 18 corpus rows')


if __name__ == '__main__':
    main()
