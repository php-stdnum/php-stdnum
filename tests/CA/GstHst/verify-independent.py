#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build independent complete-account lexical cases and execute an own-source PHP observer.

No native validator, frozen PHP vector or external service supplies expectations.
Only synthetic lexical constructions and the CRA illustration are used.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess


def expected(value):
    if len(value.encode('utf-8')) > 128:
        return {'input': value, 'reason': 'input_too_large'}
    trimmed = value.strip(' \t\n\r\v\f')
    match = re.fullmatch(r'([0-9]+)(?:[Rr][Tt]| [Rr][Tt] )([0-9]+)', trimmed)
    if match is None:
        return {'input': value, 'reason': 'invalid_format'}
    bn, reference = match.groups()
    if len(bn) != 9 or len(reference) != 4:
        return {'input': value, 'reason': 'invalid_length'}
    return {'input': value, 'reason': None, 'canonical': bn + 'RT' + reference,
            'separated': bn + ' RT ' + reference,
            'masked': bn[0] + '********RT***' + reference[-1]}


def cases():
    result = []
    for bn in ['000000000', '000000001', '012345678', '123456789', '999999999']:
        for reference in ['0000', '0001', '0002', '0042', '0099', '0100', '9998', '9999']:
            for token in ['RT', 'rt', 'Rt', 'rT']:
                for separator in ['', ' ']:
                    for outer in ['', ' ', '\t', '\n', '\r', '\v', '\f', ' \t\n\r\v\f']:
                        result.append(outer + bn + separator + token + separator + reference + outer)
    for bn_width in range(0, 13):
        for ref_width in range(0, 8):
            for separator in ['', ' ']:
                result.append('0' * bn_width + separator + 'RT' + separator + '0' * ref_width)
    for wrong in ['RP', 'RC', 'RR', 'RZ', 'RM', 'PT', 'TT', 'R', 'T', '', 'ＲＴ']:
        result.append('012345678' + wrong + '0001')
    for byte in [' ', '\t', '\n', '\r', '\v', '\f', '\0', '\u00a0', '\u2003', '\u200b', '/', '-', '.']:
        for offset in range(1, 15):
            result.append('012345678RT0001'[:offset] + byte + '012345678RT0001'[offset:])
    for token in ['', 'CA', '+', '-', 'GST/HST', '012345678RT0001-private']:
        result.extend([token + '012345678RT0001', '012345678RT0001' + token])
    for pad in [111, 112, 113, 114, 115, 129]:
        result.extend([' ' * pad + '012345678RT0001', ' ' * pad + '012345678 RT 0001'])
    result.extend(['１２３４５６７８９RT0001', '١٢٣٤٥٦٧٨٩RT0001', '012345678RT０００１',
                   '\0' * 129, 'X' * 128, 'X' * 129, '0' * 122 + 'RT0001', '0' * 123 + 'RT0001'])
    return [expected(value) for value in dict.fromkeys(result)]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--php', default='php8.5')
    args = parser.parse_args()
    repo = Path(__file__).resolve().parents[3]
    out = args.output.resolve()
    if out == repo or repo in out.parents:
        raise AssertionError('Output must be outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    rows = cases()
    raw = (json.dumps(rows, ensure_ascii=False, indent=2) + '\n').encode()
    (out / 'expected.json').write_bytes(raw)
    child = subprocess.run([str(Path(shutil.which(args.php) or args.php).resolve()),
                            'tests/CA/GstHst/verify-independent.php'], cwd=repo, input=raw,
                           capture_output=True, timeout=60)
    (out / 'observer.stdout').write_bytes(child.stdout)
    (out / 'observer.stderr').write_bytes(child.stderr)
    if child.returncode != 0 or child.stderr:
        raise AssertionError('Independent own-source observer failed')
    result = json.loads(child.stdout)
    if result['rows'] != len(rows) or result['checks'] <= len(rows) or result['valid'] + result['invalid'] != len(rows):
        raise AssertionError('Independent observer population is incomplete')
    result.update(expected_sha256=hashlib.sha256(raw).hexdigest(), external_oracle_executed=False,
                  builder_sha256=hashlib.sha256(Path(__file__).read_bytes()).hexdigest(),
                  observer_sha256=hashlib.sha256((repo / 'tests/CA/GstHst/verify-independent.php').read_bytes()).hexdigest())
    (out / 'results.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(result, indent=2))


if __name__ == '__main__':
    main()
