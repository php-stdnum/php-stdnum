#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Source-first ABA expectations; no PHP, validator, Faker or third-party imports.

ABA policy IV supplies the prefix domain; FRB circular 2629 (1977-10-19)
supplies modulus10/371; First Citizens Rev02/2024 p14 supplies exact orientation.
The nine-character API deliberately excludes fractional and pre-1978 forms.
Synthetic strings prove arithmetic and shape only, never assignment or safety.
"""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ABA = 'https://www.aba.com/news-research/analysis-guides/routing-number-policy-procedures'
POLICY = 'https://risk.lexisnexis.com/-/media/files/financial%20services/articles/routing%20number%20policy_2026.pdf'
FED = 'https://www.federalreserve.gov/frrs/regulations/appendix-a-routing-number-guide-to-next-day-availability-checks-and-local-checks.htm'
KEY = 'https://www.frbservices.org/resources/service-fees/check-key-check-routing-numbers/'
FCB = 'https://www.firstcitizens.com/content/dam/firstcitizens/pdfs/commercial/commercial-advantage/nacha-file-specs.pdf'


def weighted_total(raw):
    """Grouped positional equation, independent from a production weighted loop."""
    digits = [int(char) for char in raw]
    assert len(digits) == 9
    return (3 * (digits[0] + digits[3] + digits[6])
            + 7 * (digits[1] + digits[4] + digits[7])
            + digits[2] + digits[5] + digits[8])


def complete(body):
    assert len(body) == 8 and body.isascii() and body.isdigit()
    candidates = [body + str(digit) for digit in range(10)
                  if weighted_total(body + str(digit)) % 10 == 0]
    assert len(candidates) == 1
    return candidates[0]


def series(prefix):
    number = int(prefix)
    if number == 0:
        return 'Government'
    if 1 <= number <= 12:
        return 'Regular'
    if 21 <= number <= 32:
        return 'Thrift'
    if 61 <= number <= 72:
        return 'ElectronicTransaction'
    return 'TravelersCheck' if number == 80 else None


def words(seed):
    """Independent arbitrary-integer mulberry32, fixed at two draws."""
    state = seed % (1 << 32)
    output = []
    for _ in range(2):
        state = (state + 0x6D2B79F5) % (1 << 32)
        value = ((state ^ (state >> 15)) * (state | 1)) % (1 << 32)
        value ^= (value + ((value ^ (value >> 7)) * (value | 61)) % (1 << 32)) % (1 << 32)
        output.append((value ^ (value >> 14)) % (1 << 32))
    return output


def build():
    official = [
        {'value': '076401251', 'source': FCB, 'location': 'Rev02/2024,printed p14,worked example'},
        *[{'value': value, 'source': FED, 'location': 'AppendixA,published government/FederalReserve examples'}
          for value in ['000000505', '000000518', '000001193', '000008002', '011000015', '125000011']],
        *[{'value': value, 'source': KEY, 'location': 'published80-series CheckServices key'}
          for value in ['800000080', '800000035', '800000019', '800000051']],
    ]
    for row in official:
        assert weighted_total(row['value']) % 10 == 0
        assert complete(row['value'][:8]) == row['value']
    prefixes = [{'value': complete(str(prefix).zfill(2) + tail),
                 'prefix': str(prefix).zfill(2), 'series': series(str(prefix).zfill(2)),
                 'valid': series(str(prefix).zfill(2)) is not None}
                for prefix in range(100) for tail in ['000000', '123456', '999999']]
    controls = [complete('0100000' + str(digit)) for digit in range(10)]
    assert {raw[-1] for raw in controls} == set('0123456789')
    positional = [complete('01' + '0' * position + str(digit) + '0' * (5-position))
                  for position in range(6) for digit in range(10)]
    native = {'schema_version': 1, 'identity': 'us.rtn', 'policy': POLICY, 'policy_revision': '09/25',
              'official_examples': official, 'prefixes': prefixes,
              'controls': controls, 'positional': positional,
              'leading_zero': ['000000000', '000000505', '000000518', '010000003', '011000015']}
    assert all(weighted_total(raw) % 10 == 0 for raw in native['leading_zero'])
    seeds = list(range(2000)) + [-1, -42, 2147483648, 4294967295, 4294967296,
                                4294967338, -9223372036854775808, 9223372036854775807]
    faker_rows = []
    for seed in seeds:
        draws = words(seed)
        prefix = 1 + draws[0] * 12 // (1 << 32)
        tail = draws[1] * 1000000 // (1 << 32)
        faker_rows.append({'seed': seed, 'value': complete(str(prefix).zfill(2) + str(tail).zfill(6)),
                           'draws_u32': draws})
    assert {row['value'][:2] for row in faker_rows} == {str(prefix).zfill(2) for prefix in range(1, 13)}
    assert {row['value'][-1] for row in faker_rows} == set('0123456789')
    faker = {'schema_version': 1, 'algorithm': 'mulberry32', 'prefix_range': [1, 12],
             'draw_order': 'prefix1..12 then serial0..999999; exactly2 draws,no retries',
             'qualification': 'Synthetic shape/checksum; no assignment,nonassignment,uniqueness,bank or transaction guarantee.',
             'rows': faker_rows}
    corpus = [{'input': row['value'], 'valid': True,
               'note': 'Published specimen: ' + row['source']} for row in official]
    for row in prefixes:
        result = {'input': row['value'], 'valid': row['valid']}
        if not row['valid']:
            result['reason'] = 'invalid_component'
        corpus.append(result)
    corpus += [{'input': raw, 'valid': True} for raw in controls + native['leading_zero']]
    corpus += [{'input': raw[:-1] + str((int(raw[-1])+1) % 10), 'valid': False,
                'reason': 'invalid_checksum'} for raw in controls]
    corpus += [{'input': raw, 'valid': False, 'reason': 'invalid_format'}
               for raw in ['', ' ', ' 076401251', '076401251 ', '0764-0125-1', '0764 0125 1',
                           '０76401251', '٠76401251', '0764A1251', '076401251\n', 'US076401251']]
    corpus += [{'input': raw, 'valid': False, 'reason': 'invalid_length'}
               for raw in ['0', '07640125', '0076401251']]
    corpus.append({'input': '0'*129, 'valid': False, 'reason': 'input_too_large'})
    return {'native.generated.json': native, 'faker.generated.json': faker,
            '../../Oracle/fixtures/us-rtn.json': corpus}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for name, data in build().items():
        target = HERE/name
        encoded = (json.dumps(data, indent=2) + '\n').encode()
        if args.check:
            assert target.is_file() and target.read_bytes() == encoded, 'Independent ABA fixture drift: '+name
        else:
            target.write_bytes(encoded)
    print('ABA:11 published positives;300 prefix/tail cases;10controls;60positions;2008independent seeds; '
          + ('exact' if args.check else 'written'))


if __name__ == '__main__':
    main()
