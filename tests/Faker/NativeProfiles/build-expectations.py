#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent specification builders for the civil, historical and registration profiles."""
import argparse
from datetime import date, timedelta
import hashlib
import json
from pathlib import Path
import runpy

HERE = Path(__file__).resolve().parent
PRNG = runpy.run_path(str(HERE.parent / 'Arithmetic/build-expectations.py'))
EPOCH = date(1800, 1, 1)
LAST = date(2099, 12, 31)
REFERENCE = date(2026, 6, 15)
CARD_ALPHABET = '123456789CFGHJKLMNPRTVWXYZ'
TEMPORAL = {'cn.ric', 'ee.isikukood', 'za.idnr'}


def jmbg(body, contemporary):
    # Federal Gazette 36/77 and Montenegro regulation 15/08. Use the
    # first applicable serial, starting at a multiple of ten: an advance
    # from zero units adds exactly two to the sum without a decimal carry.
    for serial in [int(body[-3:]), int(body[-3:]) + 1]:
        candidate = body[:-3] + f'{serial:03}'
        pairs = [int(a) + int(b) for a, b in zip(candidate[:6], candidate[6:])]
        residue = sum(v * w for v, w in zip(pairs, range(7, 1, -1))) % 11
        if residue == 1 or (contemporary and residue == 0):
            continue
        return candidate + str((-residue) % 11)
    raise AssertionError('The direct single-step bound was violated')


def expected(selector, seed, now=REFERENCE):
    stream = PRNG['words'](seed)

    def draw(low, high):
        return low + next(stream) * (high - low + 1) // 2**32

    if selector in TEMPORAL:
        if now < EPOCH:
            raise ValueError('Before synthetic calendar')
        born = EPOCH + timedelta(days=draw(0, (min(now, LAST) - EPOCH).days))
        if selector == 'cn.ric':
            body = '110105' + born.strftime('%Y%m%d') + f'{draw(1, 999):03}'
            # GB 11643 Annex B / MOD 11-2. The complete weighted residue is 1.
            residue = sum(int(ch) * 2**pos for pos, ch in enumerate(reversed(body), 1))
            return body + '0123456789X'[(1 - residue) % 11]
        if selector == 'ee.isikukood':
            leading = (1, 3, 5)[(born.year - 1800) // 100] + draw(0, 1)
            body = str(leading) + born.strftime('%y%m%d') + f'{draw(1, 710):03}'
            for shift in (0, 2):
                check = sum(int(c) * (1 + (pos + shift) % 9) for pos, c in enumerate(body)) % 11
                if check != 10:
                    return body + str(check)
            return body + '0'
        body = born.strftime('%y%m%d') + f'{draw(0, 9999):04}' + '08'
        even_number = int(body[1::2]) * 2
        return body + str((-sum(map(int, body[::2] + str(even_number)))) % 10)
    if selector in {'id.nik', 'my.nric', 'tw.tax_code'}:
        born = date(1985, 1, 1) + timedelta(days=draw(0, 364))
        if selector == 'id.nik':
            day = born.day + 40 * draw(0, 1)
            return '327605' + f'{day:02}' + born.strftime('%m%y') + f'{draw(1, 9999):04}'
        if selector == 'my.nric':
            return born.strftime('%y%m%d') + '01' + f'{draw(0, 9999):04}'
        return '9' + born.strftime('%y%m%d')
    if selector in {'me.jmbg', 'mk.jmbg', 'rs.jmbg'}:
        # Montenegro: January 2009, single-municipality area 24. Macedonia
        # and Serbia: January 1985, areas 41 and 71 under federal instruction.
        middle = {'me.jmbg': '0100924', 'mk.jmbg': '0198541', 'rs.jmbg': '0198571'}[selector]
        body = f'{draw(1, 31):02}' + middle + f'{10 * draw(0, 49):03}'
        return jmbg(body, selector == 'me.jmbg')
    if selector == 'de.personalausweis':
        return 'LZ63' + ''.join(CARD_ALPHABET[draw(0, len(CARD_ALPHABET)-1)] for _ in range(5))
    if selector == 'gh.organisational_tin':
        return 'C00' + f'{draw(0, 99999999):08}'
    if selector == 'ke.pin':
        return 'P' + f'{draw(0, 999999999):09}' + chr(ord('A') + draw(0, 25))
    if selector == 'th.moa':
        return '01083447' + f'{draw(1, 9999):04}' + '0'
    if selector == 'tt.bir':
        return f'{draw(1000000, 9999999):010}'
    raise KeyError(selector)


def render():
    selectors = ['cn.ric', 'de.personalausweis', 'ee.isikukood', 'gh.organisational_tin',
                 'id.nik', 'ke.pin', 'me.jmbg', 'mk.jmbg', 'my.nric', 'rs.jmbg',
                 'th.moa', 'tt.bir', 'tw.tax_code', 'za.idnr']
    # Pin both exact endpoint words for every used draw, plus interior values.
    extremes = [s - position * PRNG['STEP'] for position in range(5) for s in PRNG['EXTREMES']]
    seeds = [42, -42, *extremes]
    rows = {}
    for selector in selectors:
        vectors = [[s, expected(selector, s)] for s in seeds]
        digest = hashlib.sha256()
        for s in range(2000):
            digest.update((expected(selector, s) + '\n').encode('ascii'))
        rows[selector] = {'vectors': vectors, 'sweep_sha256': digest.hexdigest()}
        if selector in TEMPORAL:
            dates = ('1800-01-01', '1850-06-15', '1900-01-01', '2000-02-29', '2024-02-29', '2099-12-31', '2150-06-15')
            rows[selector]['clocks'] = [[iso, s, expected(selector, s, date.fromisoformat(iso))]
                                       for iso in dates for s in [42, -42, *PRNG['EXTREMES']]]
    return json.dumps(rows, indent=2) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    target = HERE / 'expected.generated.json'
    contents = render()
    if args.check:
        if not target.is_file() or target.read_text() != contents:
            raise SystemExit('Native profile expectations are missing or stale')
    else:
        target.write_text(contents)
