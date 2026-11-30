#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent Febelfin AOS1v1.2 OGM/VCS expectations; no library/oracle imports.

2017-07-27,pp1-2: ten-digit reference modulo97; zero becomes control97.
Synthetic examples imply no assignment, uniqueness or payment status.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = 'https://febelfin.be/media/pages/publicaties/2023/febelfin-standaarden-voor-online-bankieren/9be9548257-1738925080/febelfin-aos-ogmvcs_0.pdf'


def reference(body):
    assert len(body) == 10 and set(body) <= set('0123456789')
    return body + str(int(body) % 97 or 97).zfill(2)


def grouped(raw):
    return '+++' + raw[:3] + '/' + raw[3:7] + '/' + raw[7:] + '+++'


def words(seed):
    state = seed % (1 << 32)
    output = []
    for _ in range(11):
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        output.append((value ^ (value >> 14)) % (1 << 32))
    return output


def build():
    official = {'value': '010806817183', 'separated': '+++010/8068/17183+++',
                'source': SOURCE, 'location': 'AOS1 v1.2, Final, 27 July 2017, pp1,3'}
    assert reference(official['value'][:10]) == official['value']
    assert grouped(official['value']) == official['separated']
    controls = [{'body': str(n).zfill(10), 'control': str(n or 97).zfill(2),
                 'value': reference(str(n).zfill(10))} for n in range(97)]
    assert {row['control'] for row in controls} == {str(n).zfill(2) for n in range(1, 98)}
    positional = [reference('0' * pos + str(digit) + '0' * (9 - pos))
                  for pos in range(10) for digit in range(10)]
    endpoints = [reference(body) for body in ['0000000000', '0000000097', '0000000098',
                    '0000000100', '9999999999', '1234567890', '1000000000', '0108068171', '0909337554']]
    layout = '123123412345'
    assert reference(layout[:10]) != layout
    native = {'schema_version': 1, 'identity': 'be.ogm_vcs', 'official_examples': [official],
              'controls': controls, 'positional': positional, 'endpoints': endpoints,
              'layout_only_illustration': {'value': layout, 'separated': grouped(layout),
                'correct_control': reference(layout[:10])[-2:],
                'source': 'https://febelfin.be/en/themes/digitalization-innovation/regulations/conditions-for-offering-credit-transfers'}}
    seeds = list(range(200)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                                4294967338, -9223372036854775808, 9223372036854775807]
    rows = []
    for seed in seeds:
        draws = words(seed)
        body = ''.join(str(word * 10 // (1 << 32)) for word in draws[:10])
        rows.append({'seed': seed, 'value': reference(body), 'draws_u32': draws[:10], 'next_u32': draws[10]})
    assert all({row['value'][pos] for row in rows} == set('0123456789') for pos in range(10))
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'draw_order': 'ten digits 0..9; no retries',
             'qualification': 'Synthetic local structure/control; no assignment, nonassignment, uniqueness or payment-status guarantee.', 'rows': rows}
    corpus = [{'input': raw, 'valid': True, 'note': 'Febelfin AOS1 v1.2 published example, pp1,3'}
              for raw in [official['value'], official['separated']]]
    corpus += [{'input': row['value'], 'valid': True} for row in controls]
    corpus += [{'input': value, 'valid': True} for value in endpoints]
    corpus += [{'input': value, 'valid': False, 'reason': 'invalid_format'}
               for value in ['', '010/8068/17183', '+++010/8068/17183', '010 8068 17183', '０10806817183']]
    corpus += [{'input': value, 'valid': False, 'reason': 'invalid_length'}
               for value in ['0', '01080681718', '0010806817183']]
    corpus += [{'input': value, 'valid': False, 'reason': 'invalid_checksum'}
               for value in [layout, '010806817182', '000000000000', '000000000198', '000000000199']]
    corpus += [{'input': ' ' * 117 + official['value'], 'valid': False, 'reason': 'input_too_large'}]
    return {'native.generated.json': native, 'faker.generated.json': faker,
            '../../Oracle/fixtures/be-ogmvcs.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        encoded = (json.dumps(data, indent=2) + '\n').encode()
        path = HERE / name
        if args.check:
            assert path.is_file() and path.read_bytes() == encoded, 'OGM/VCS fixture drift: ' + name
        else:
            path.write_bytes(encoded)
    print('OGM/VCS: 1 official positive; 97 controls; 100 positional; 208 independent seeds; ' + ('exact' if args.check else 'written'))


if __name__ == '__main__':
    main()
