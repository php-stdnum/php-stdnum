#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent reference for the bounded generation profiles authorized by Deterministic generation and time."""

import argparse
from dataclasses import dataclass
from datetime import date, timedelta
import hashlib
import json
from pathlib import Path
import runpy
from string import ascii_uppercase

HERE = Path(__file__).resolve().parent
RNG = runpy.run_path(str(HERE.parent / 'Arithmetic/build-expectations.py'))


@dataclass(frozen=True)
class Digits:
    width: int
    minimum: int = 0
    maximum: int | None = None

    def select(self, word):
        upper = 10**self.width - 1 if self.maximum is None else self.maximum
        return str(self.minimum + word * (1 + upper - self.minimum) // 2**32).zfill(self.width)


@dataclass(frozen=True)
class Alphabet:
    characters: str

    def select(self, word):
        return self.characters[word * len(self.characters) // 2**32]


@dataclass(frozen=True)
class FebruaryDay:
    year: int

    def select(self, word, reference):
        first = date(self.year, 2, 1)
        last = min(reference, date(self.year, 2, 29))
        if last < first:
            raise ValueError('Reference day precedes the generation profile')
        return Digits(2, 1, (last - first).days + 1).select(word)


REFERENCE_DAY = date(2026, 6, 15)
LETTER = Alphabet(ascii_uppercase)

# Literal fields come from the cited identifier's profile. Variable positions
# use the library's documented draw ranges, including any opaque control field.
PROFILES = {
    'ee.registrikood': (Digits(8),),
    'sk.ico': (Digits(8),),
    'de.w_idnr': ('DE', Digits(9), '00001'),
    'ma.ice': (Digits(9), Digits(4), Digits(2)),
    'md.idno': ('1012001', Digits(5), Digits(1)),
    'ua.edrpou': (Digits(8),),
    'sg.uen': (Digits(8), LETTER),
    'sn.ninea': (Digits(8), Digits(1)),
    'ba.jib': ('4200', Digits(4), Digits(1), '000', Digits(1)),
    'ad.nrt': ('A', Digits(6, 700000, 799999), LETTER),
    'al.nipt': ('K11301', Digits(3, 1, 9), LETTER),
    'ai.tin': ('2', Digits(9)),
    'am.tin': (Digits(7), Digits(1)),
    'ar.cuit': ('30', Digits(8), Digits(1)),
    'do.rnc': ('1', Digits(7), Digits(1)),
    'gt.nit': (Digits(7), Alphabet('0123456789K')),
    'uy.rut': ('22', Digits(6), '001', Digits(1)),
    've.rif': ('J', Digits(8), Digits(1)),
    'in.pan': (LETTER, LETTER, LETTER, 'CA', Digits(4, 1, 9999), LETTER),
    'in.tan': ('MUMN', Digits(5, 1, 99999), LETTER),
    'mk.edb': ('403', Digits(9), Digits(1)),
    'mz.nuit': ('4', Digits(7), Digits(1)),
    'ph.tin': ('0', Digits(7), Digits(1)),
    'sc.tin': (Digits(9),),
    'tn.mf': (Digits(7), LETTER),
    'tr.vkn': (Digits(3, 1, 999), Digits(6), Digits(1)),
    'eu.oss': ('EU040', Digits(5), Digits(1)),
    'af.passport': ('O', Digits(7)),
    'do.passport': ('SC', Digits(7)),
    'fj.passport': (Digits(6),),
    'jm.passport': ('A', Digits(7)),
    'py.passport': ('A0', Digits(5)),
    'be.eid': ('595', Digits(7), Digits(2)),
    'bd.nid': (Digits(9), Digits(1)),
    'np.nid': (Digits(3), Digits(3), Digits(3), Digits(1)),
    'in.epic': ('ABC', Digits(6), Digits(1)),
    'ba.jmbg': (FebruaryDay(2016), '02016', '11', Digits(3, 0, 499), Digits(1)),
    'cu.ni': ('0402', FebruaryDay(2004), '6', Digits(2), '0', Digits(1)),
    'ec.ci': ('30', Digits(7), Digits(1)),
    'gt.cui': (Digits(8), Digits(1), '0101'),
    'lk.nic': ('1985', Digits(8)),
    'mu.nid': ('A', FebruaryDay(1984), '0284', Digits(2), Digits(4), Alphabet('0123456789' + ascii_uppercase)),
    'sa.national_id': ('1', Digits(8), Digits(1)),
    'th.pin': ('11001', Digits(5), Digits(2), Digits(1)),
    'sv.nit': ('0614', FebruaryDay(2004), '0204', Digits(3), Digits(1)),
    'ae.emirates_id': ('7841945', Digits(7), Digits(1)),
    'ao.bi': (Digits(9), LETTER, LETTER, Digits(2), Digits(1)),
    'do.cedula': ('001', Digits(7), Digits(1)),
    'mz.bi': ('1101', Digits(8), LETTER),
    'es.nss': ('011', Digits(7), Digits(2)),
    'ua.rntrc': (Digits(5), Digits(4), Digits(1)),
    'uy.nie': ('9', Digits(7), Digits(1)),
    'es.cae': ('ES00002DP', Digits(3), LETTER),
    'eu.banknote': ('S0', Digits(9), Digits(1)),
}


def construct(profile, seed, reference=REFERENCE_DAY):
    stream = RNG['words'](seed)
    parts = []
    for field in profile:
        if isinstance(field, str):
            parts.append(field)
        elif isinstance(field, FebruaryDay):
            parts.append(field.select(next(stream), reference))
        else:
            parts.append(field.select(next(stream)))
    return ''.join(parts)


def reference(profile):
    seeds = [0, 1, 42, -42]
    # At each variable component, exercise the real seed for the exact lowest
    # or highest 32-bit word. Fixed literals never advance the stream.
    for index in range(sum(not isinstance(field, str) for field in profile)):
        for first, endpoint in zip(RNG['EXTREMES'], [0, 2**32 - 1], strict=True):
            seed = (first - index * RNG['STEP']) % 2**32
            stream = RNG['words'](seed)
            for _ in range(index):
                next(stream)
            assert next(stream) == endpoint
            seeds.append(seed)
    digest = hashlib.sha256()
    for seed in range(2000):
        digest.update((construct(profile, seed) + '\n').encode('ascii'))
    result = {'anchors': [[seed, construct(profile, seed)] for seed in seeds], 'sweep_sha256': digest.hexdigest()}
    for field in profile:
        if isinstance(field, FebruaryDay):
            first = date(field.year, 2, 1)
            result['refusal_day'] = (first - timedelta(days=1)).isoformat()
            result['clocks'] = []
            for offset in [0, 1, 14, 27, 28, 29, 365]:
                day = first + timedelta(days=offset)
                for seed in [42, *RNG['EXTREMES']]:
                    result['clocks'].append([day.isoformat(), seed, construct(profile, seed, day)])
    return result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    path = HERE / 'expected.generated.json'
    contents = json.dumps({selector: reference(profile) for selector, profile in PROFILES.items()}, indent=2) + '\n'
    if args.check:
        if not path.exists() or path.read_text() != contents:
            raise SystemExit('Extended generation reference fixture differs')
    else:
        path.write_text(contents)
