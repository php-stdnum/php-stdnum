#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build synthetic ordinary passport boundaries from the cited national profiles."""

import argparse
import json
from pathlib import Path
from string import ascii_uppercase, digits

# Each position describes a sourced visual field: # is decimal, @ is a letter.
# Literal characters mark a restricted issuing series. No comparator supplies expectations.
PROFILES = {
    # Egyptian ordinary passport numbering. One uppercase Latin letter and eight digits in the receiving specification.
    'eg': ('docs/reference/eg.md#eg-passport-qualification', ['@########'], ['A00000042', 'A00000000', 'Z99999999']),
    # Saudi ordinary passport numbering. Riyadh-issued historical ordinary G and H serials.
    'sa': ('docs/reference/sa.md#sa-passport-qualification', ['G######', 'H######'], ['G000042', 'H000042']),
    # Maltese ordinary passport number. Seven decimal positions on the Maltese ordinary 2008 model.
    'mt': ('docs/reference/mt.md#mt-passport-provenance', ['#######'], ['0000042']),
    # Ugandan ordinary passport number. Ordinary Ugandan 2018 electronic A series.
    'ug': ('docs/reference/ug.md#ug-passport-qualification', ['A########'], ['A00000042']),
    # Kosovo ordinary passport numbers. Ordinary Kosovo biometric P series in the 2011 and 2013 models.
    'xk': ('docs/reference/xk.md#xk-passport-qualification', ['P########'], ['P00000042']),
    # Algerian ordinary passport number. Seven, eight or nine contiguous ASCII digits.
    'dz': ('docs/reference/dz.md#dz-passport-provenance', ['#######', '########', '#########'], ['0000042']),
    # Sri Lankan ordinary passport number, M and N series. Uppercase M or N followed by seven ASCII digits.
    'lk': ('docs/reference/lk.md#lk-passport-provenance', ['M#######', 'N#######'], ['N1234567', 'N0000042']),
    # Afghan ordinary passport number, O series. Uppercase O followed by seven ASCII digits in the ordinary O series.
    'af': ('docs/reference/af.md#af-passport-provenance', ['O#######'], ['O0120186', 'O0000042']),
    # Senegalese ordinary passport, six-digit historical series. Six contiguous ASCII digits in the 1993 sequential ordinary series.
    'sn': ('docs/reference/sn.md#sn-passport-provenance', ['######'], ['000042']),
    # Tunisian ordinary passport, one letter and six digits. One uppercase ASCII letter followed by six ASCII digits.
    'tn': ('docs/reference/tn.md#tn-passport-provenance', ['@######'], ['Y777777', 'Y000042']),
    # Zambian ordinary passport number. Two uppercase ASCII letters followed by six ASCII digits.
    'zm': ('docs/reference/zm.md#zm-passport-provenance', ['@@######'], ['ZN000000', 'ZN000042']),
    # Dominican Republic ordinary passport number, historical SC series. Fixed uppercase SC followed by seven ASCII digits.
    'do': ('docs/reference/do.md#do-passport-provenance', ['SC#######'], ['SC0000420']),
    # Haitian ordinary passport number. Two uppercase ASCII letters and seven ASCII digits.
    'ht': ('docs/reference/ht.md#ht-passport-provenance', ['@@#######'], ['PP0000042']),
    # Cuban ordinary passport number. One uppercase ASCII letter and six ASCII digits.
    'cu': ('docs/reference/cu.md#cu-passport-provenance', ['@######'], ['B000042']),
    # Ivorian ordinary passport number. Two digits, two uppercase letters, and five digits in the 2008 ordinary book.
    'ci': ('docs/reference/ci.md#ci-passport-provenance', ['##@@#####'], ['58CI00042']),
    # Bahamian ordinary passport number, electronic ER series. Uppercase ER and seven ASCII digits.
    'bs': ('docs/reference/bs.md#bs-passport-provenance', ['ER#######'], ['ER0000042']),
    # Paraguayan ordinary passport number, electronic A series. Uppercase A followed by six ASCII digits.
    'py': ('docs/reference/py.md#py-passport-provenance', ['A######'], ['A014682']),
    # Ecuadorian ordinary passport number. Ten ASCII digits for the historical ordinary book.
    'ec': ('docs/reference/ec.md#ec-passport-provenance', ['##########', 'A#######', 'B#######'], ['B1463001', 'B1463002', 'B2463001', 'B2463002', 'A0000042', '0000000042']),
    # Lao ordinary passport, historical P series. P and seven digits in the historical machine-readable family.
    'la': ('docs/reference/la.md#la-passport-provenance', ['P#######'], ['P0000042']),
    # Venezuelan ordinary passport number, nine-digit family. Nine ASCII decimal digits.
    've': ('docs/reference/ve.md#ve-passport-provenance', ['#########'], ['000000042']),
    # Guatemalan ordinary passport number. Nine ASCII digits, or the joined six-plus-nine printed form. The final nine digits are canonical.
    'gt': ('docs/reference/gt.md#gt-passport-provenance', ['#########', '###############'], ['000000042', '123456000000042', '123456123456789', '123456789']),
    # Antigua and Barbuda ordinary passport number, A series. Uppercase A and six ASCII decimal digits.
    'ag': ('docs/reference/ag.md#ag-passport-provenance', ['A######'], ['A000042']),
    # Lebanese ordinary passport number. Uppercase RL or LR and seven ASCII decimal digits. One visual space after RL is optional.
    'lb': ('docs/reference/lb.md#lb-passport-provenance', ['RL#######', 'LR#######'], ['RL0000042', 'LR0000042', 'RL 0000042']),
    # Historical Omani ordinary passport number. Eight ASCII decimal digits.
    'om': ('docs/reference/om.md#om-passport-provenance', ['########'], ['00000042']),
    # Samoan ordinary passport number, historical 2003 series. Uppercase T and a six-digit serial from 158501 through 171000 inclusive.
    'ws': ('docs/reference/ws.md#ws-passport-provenance', ['T######'], ['T161042', 'T158501', 'T161000', 'T161001', 'T171000']),
    # Guyanese ordinary passport number, machine-readable R series. Uppercase R and seven ASCII decimal digits.
    'gy': ('docs/reference/gy.md#gy-passport-provenance', ['R#######'], ['R0000042']),
    # Commonwealth of Dominica ordinary passport number, machine-readable R series. Uppercase R and seven ASCII decimal digits.
    'dm': ('docs/reference/dm.md#dm-passport-provenance', ['R#######'], ['R0000042']),
    # Cambodian ordinary passport, two N-series widths. Uppercase N followed by seven or eight ASCII digits.
    'kh': ('docs/reference/kh.md#kh-passport-provenance', ['N#######', 'N########'], ['N0000042', 'N00000042']),
    # Costa Rican traditional ordinary passport number. Nine ASCII digits, compact or printed in groups of one, four and four separated by single ASCII spaces.
    'cr': ('docs/reference/cr.md#cr-passport-provenance', ['#########'], ['102340056', '1 0234 0056', '000000042']),
    # Salvadoran ordinary passport number, A series. Uppercase A followed by eight ASCII digits.
    'sv': ('docs/reference/sv.md#sv-passport-provenance', ['A########'], ['A00000042', 'A00004444']),
    # Tajik ordinary foreign passport, nine-digit numeric profile. Nine ASCII decimal digits.
    'tj': ('docs/reference/tj.md#tj-passport-provenance', ['#########'], ['000000042', '987654321']),
    # Belizean ordinary machine-readable passport number, P series. Uppercase P followed by seven ASCII digits.
    'bz': ('docs/reference/bz.md#bz-passport-provenance', ['P#######'], ['P0000042', 'P0000051', 'P0000075']),
    # Grenadian ordinary passport number, historical G series. Uppercase G followed by seven ASCII digits.
    'gd': ('docs/reference/gd.md#gd-passport-provenance', ['G#######'], ['G0000047']),
    # Yemeni ordinary passport, eight-digit historical number. Eight ASCII decimal positions in the Yemeni ordinary PR book.
    'ye': ('docs/reference/ye.md#ye-passport-provenance', ['########'], ['00000042']),
}


# Synthetic out-of-profile spellings from the field and edition distinctions in the identifier references.
OUTSIDE_PROFILE = {
    'sa': [('A000042', 'invalid_format'), ('GG000042', 'invalid_length'), ('G000042<<1', 'invalid_format')],
    'mt': [('000042', 'invalid_length'), ('TM000042', 'invalid_length'), ('0000042<<0', 'invalid_format')],
    'ug': [('B0000042', 'invalid_length'), ('DA000042', 'invalid_length'), ('A000000420', 'invalid_length')],
    'xk': [('K00000042', 'invalid_format'), ('P000000420', 'invalid_length'), ('P00000042<', 'invalid_format')],
    'ht': [('PP000042', 'invalid_length'), ('P00000042', 'invalid_format'), ('PPP000042', 'invalid_format')],
    'cu': [('B000042<<4', 'invalid_format'), ('B0000042', 'invalid_length')],
    'ci': [('58CI000427', 'invalid_length'), ('CI5800042', 'invalid_format')],
    'bs': [('E00000042', 'invalid_format'), ('ER00000427', 'invalid_length')],
    'py': [('A014682<<3', 'invalid_format'), ('B014682', 'invalid_format')],
    'ec': [('C0000042', 'invalid_format'), ('001000042', 'invalid_length'), ('A00000427', 'invalid_length')],
    'la': [('PA0000042', 'invalid_length'), ('P0000042<5', 'invalid_format')],
    've': [('00000042', 'invalid_length'), ('0000000420', 'invalid_length'), ('V00000042', 'invalid_format')],
    'gt': [('123456', 'invalid_length'), ('0000000420000', 'invalid_length'), ('0000000420', 'invalid_length'), ('123456 123456789', 'invalid_format'), ('12345A000000042', 'invalid_format'), ('1234560000000420', 'invalid_length')],
    'ag': [('B000042', 'invalid_format'), ('A0000042', 'invalid_length'), ('A000042<<0', 'invalid_format')],
    'lb': [('RL  0000042', 'invalid_format'), ('LR 0000042', 'invalid_format'), ('RL0 000042', 'invalid_format'), ('RL\t0000042', 'invalid_format'), ('000042', 'invalid_length'), ('PR0000042', 'invalid_format')],
    'om': [('J0000042', 'invalid_format'), ('JL0000042', 'invalid_length'), ('000000420', 'invalid_length')],
    'ws': [('T158500', 'invalid_format'), ('T171001', 'invalid_format'), ('T000042', 'invalid_format'), ('S161042', 'invalid_format'), ('T1610420', 'invalid_length'), ('T16A042', 'invalid_format')],
    'gy': [('A0000042', 'invalid_format'), ('R00000420', 'invalid_length'), ('R0000042<', 'invalid_format')],
    'dm': [('A0000042', 'invalid_format'), ('R00000420', 'invalid_length'), ('R0000042<', 'invalid_format')],
    'kh': [('N000042', 'invalid_length'), ('A0000042', 'invalid_format'), ('N000000420', 'invalid_length'), ('N0000042<', 'invalid_format')],
    'cr': [('E000042', 'invalid_length'), ('1-0234-0056', 'invalid_format'), ('1  0234 0056', 'invalid_format'), ('10 234 0056', 'invalid_format'), ('1 0234 00560', 'invalid_format'), ('1023400560', 'invalid_length'), ('A02340056', 'invalid_format')],
    'sv': [('D9999999', 'invalid_length'), ('D00000042', 'invalid_format'), ('A000044448', 'invalid_length'), ('A000042', 'invalid_length'), ('A00000042<', 'invalid_format')],
    'tj': [('A00000042', 'invalid_format'), ('00000042', 'invalid_length'), ('0000000420', 'invalid_length'), ('000000042<', 'invalid_format')],
    'bz': [('P000042', 'invalid_length'), ('PP000042', 'invalid_format'), ('P00000420', 'invalid_length'), ('P0000042<', 'invalid_format')],
    'gd': [('G000047', 'invalid_length'), ('G00000470', 'invalid_length'), ('A0000047', 'invalid_format'), ('G0000O47', 'invalid_format'), ('G0000047<', 'invalid_format')],
    'ye': [('0000042', 'invalid_length'), ('000000420', 'invalid_length'), ('PR00000042', 'invalid_length'), ('00000042<', 'invalid_format'), ('٠٠٠٠٠٠٤٢', 'invalid_format')],
}


def fields(spelling):
    return [digits if c == '#' else ascii_uppercase if c == '@' else c for c in spelling]


def boundaries(profiles, specimens, *, lao_spacing=False):
    families = [fields(p) for p in profiles]
    sizes = {len(f) for f in families}
    for specimen in specimens:
        yield specimen, None
    if lao_spacing:
        # Lao ordinary passport, historical P series. The historical P is separated from its seven digits in print.
        yield 'P 0000042', None
        for malformed in ('P  0000042', 'P0 000042', 'P\t0000042', ' P0000042', 'P0000042 '):
            yield malformed, 'invalid_format'
    for family in families:
        base = ''.join(chars[0] for chars in family)
        yield base, None
        for i, chars in enumerate(family):
            # Vary a single position, preserving alternate qualified families at the same width.
            for ch in dict.fromkeys([chars[0], chars[-1], '0', '9', 'A', 'X', 'Z']):
                value = base[:i] + ch + base[i + 1:]
                acceptable = any(len(other) == len(value) and all(v in a for v, a in zip(value, other))
                                 for other in families)
                yield value, None if acceptable else 'invalid_format'
        for bad in (' ' + base, base + ' ', base + '\n', base + '\x00', base[:-1] + '<',
                    base[:1] + '-' + base[1:], 'a' + base[1:], '０' + base[1:],
                    base[:1] + '/' + base[1:], base[:1] + '.' + base[1:]):
            yield bad, 'invalid_format'
    yield '', 'invalid_format'
    nearby_sizes = {n + delta for n in sizes for delta in (-1, 1)}
    for width in sorted(({1, 127, 128} | nearby_sizes) - sizes):
        yield '0' * width, 'invalid_length'
    yield '0' * 129, 'input_too_large'
    yield '?' * 129, 'input_too_large'


def egyptian_boundaries(specimens):
    # Preserve the independently adjudicated Egyptian corpus and its oracle measurements.
    for value in specimens:
        yield value, None
    for letter in ascii_uppercase:
        yield letter + '49000005', None
    for value in ('', '123456789', 'A0000000A', 'AA0000000', 'a00000042', 'Ａ00000042',
                  'A0000004٢', 'A000000４2', 'A0000004<', ' A00000042', 'A00000042\n'):
        yield value, 'invalid_format'
    for separator in ('.', '-', '/', ',', ' ', '\0'):
        yield 'A0000' + separator + '0042', 'invalid_format'
    for pos in range(8):
        yield 'A' + '0' * pos + 'Z' + '0' * (7 - pos), 'invalid_format'
    for value in ('1', 'A', 'A0000004', 'A000000042', '1' * 14, 'A' + '0' * 127):
        yield value, 'invalid_length'
    for value in ('A' + '0' * 128, '!' * 129):
        yield value, 'input_too_large'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    for country, (source_reference, profiles, specimens) in PROFILES.items():
        path = Path(__file__).with_name('fixtures') / (country + '-passport.json')
        previous = json.loads(path.read_text()) if path.exists() else []
        observations = {r['input']: r['oracles'] for r in previous if 'oracles' in r}
        rows = {}
        cases = (egyptian_boundaries(specimens) if country == 'eg'
                 else boundaries(profiles, specimens, lao_spacing=country == 'la'))
        for value, reason in (*cases, *OUTSIDE_PROFILE.get(country, [])):
            if country == 'ws' and reason is None and not 158501 <= int(value[1:]) <= 171000:
                reason = 'invalid_format'
            row = dict(input=value, valid=reason is None, reason=reason, source_reference=source_reference)
            if value in observations:
                row['oracles'] = observations[value]
            if rows.setdefault(value, row) != row:
                raise ValueError('Conflicting independent expectations for ' + country)
        content = json.dumps(list(rows.values()), ensure_ascii=False, indent=4) + '\n'
        if args.check:
            if path.read_text() != content:
                raise SystemExit('Fixture drift: ' + path.name)
        else:
            path.write_text(content)
        print(path.name, len(rows))


if __name__ == '__main__':
    main()
