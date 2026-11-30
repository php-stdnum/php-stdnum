#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Build seed-stream digests from the six arithmetic specifications, independently of PHP."""
import argparse
import hashlib
import json
from pathlib import Path

BASE36 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
GSA = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'
STEP = 0x6D2B79F5
MASK = 2**32 - 1
# These first draws independently give exactly 0 and 2**32 - 1.
EXTREMES = (-STEP, 394144346)
SEEDS = [*range(2000), -1, -42, 2**31 - 1, 2**32 - 1, 2**32, 2**32 + 42,
         -2**63, 2**63 - 1, *(s - pos * STEP for pos in range(3) for s in EXTREMES)]


def words(seed):
    state = seed & MASK
    while True:
        state = (state + STEP) & MASK
        value = ((state ^ state >> 15) * (state | 1)) & MASK
        value ^= (value + ((value ^ value >> 7) * (value | 61))) & MASK
        yield (value ^ value >> 14) & MASK


def draw(stream, size):
    return next(stream) * size // 2**32


def cz_field(body):
    # ČNB Decree 169/2011 Annex: the whole component is a polynomial at 2.
    def admissible(prefix):
        return [prefix + str(i) for i in range(10)
                if sum(int(ch) * 2**j for j, ch in enumerate(reversed(prefix + str(i)))) % 11 == 0]

    values = admissible(body)
    if not values:
        previous = int(body[-1])
        values = admissible(body[:-1] + str(previous - 1 if previous else 1))
    [field] = values
    return field


def account(stream):
    prefix = cz_field(f'{draw(stream, 100000):05d}')
    main = cz_field(f'{1 + draw(stream, 999999999):09d}')
    assert sum(d != '0' for d in main) >= 2
    return prefix + main + f'{draw(stream, 10000):04d}'


def ccc_control(field):
    # Cuaderno 34-11 §1.2: units weight 6, then 3, 7, ..., to the left.
    total = sum(int(ch) * pow(2, 9 - pos, 11) for pos, ch in enumerate(reversed(field)))
    return str([0, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1][total % 11])


def ccc(stream):
    field = ''.join(str(draw(stream, 10)) for _ in range(18))
    return field[:8] + ccc_control(field[:8]) + ccc_control(field[8:]) + field[8:]


def hybrid_valid(word, radix):
    # ISO 7064 MOD x+1,x; verify each complete word, including its candidate control.
    residue = radix // 2
    for digit in word:
        residue = (2 * (residue or radix) % (radix + 1) + BASE36.index(digit)) % radix
    return residue == 1


def hybrid(body, radix):
    [control] = [ch for ch in BASE36[:radix] if hybrid_valid(body + ch, radix)]
    return body + control


def grid(stream):
    release = ''.join(BASE36[draw(stream, 36)] for _ in range(10))
    return hybrid('A12425G' + release, 36)


def aic_checked(body):
    # Italian bollino §3: add decimal product digits, take the residue as written.
    contributions = [str(int(c) * (1 + i % 2)) for i, c in enumerate(body)]
    return body + str(sum(int(c) for c in ''.join(contributions)) % 10)


def aic(stream):
    return aic_checked('0' + f'{draw(stream, 10000000):07d}')


def pib(stream):
    return hybrid(str(10000001 + draw(stream, 89999999)), 10)


def uei_checked(body):
    # GSA-TTS: first pass takes code points, later passes consume decimal digits.
    digits = list(map(ord, body))
    while len(digits) > 1:
        total = sum((j * d) % 10 for j, d in enumerate(digits, 1))
        digits = list(map(int, str(total)))
    return body + str(digits[0])


def uei(stream):
    alphabets = [GSA[1:], GSA, GSA, GSA, GSA[10:], *([GSA] * 6)]
    return uei_checked(''.join(chars[draw(stream, len(chars))] for chars in alphabets))


def build():
    assert [next(words(s)) for s in EXTREMES] == [0, MASK]
    assert cz_field('00001') == '000019' and cz_field('000012345') == '0000123457'
    assert (ccc_control('00120345'), ccc_control('0000067890')) == ('0', '3')
    assert hybrid('A12425GABC1234002', 36).endswith('M')
    assert aic_checked('05143601') == '051436018'
    assert hybrid('10000001', 10).endswith('6') and hybrid('99999999', 10).endswith('5')
    assert uei_checked('N9JAWEY8SJD').endswith('5') and uei_checked('P' * 11).endswith('0')
    domains = {'cz.bank_account': account, 'es.ccc': ccc, 'global.grid': grid,
               'it.aic': aic, 'rs.pib': pib, 'us.uei': uei}
    result = {}
    for name, construct in domains.items():
        rows = [construct(words(seed)) for seed in SEEDS]
        # The last six seeds force the first, second and third draw to both
        # machine endpoints. Check coverage before publishing any digest.
        low, high, low2, high2, low3, high3 = rows[-6:]
        if name == 'cz.bank_account':
            assert low[:6] == '000000' and high[:6] == cz_field('99999')
            assert low2[6:16] == '0000000019' and high2[6:16] == cz_field('999999999')
            assert low3[-4:] == '0000' and high3[-4:] == '9999'
        elif name == 'es.ccc':
            assert all({r[i] for r in rows} == set(BASE36[:10]) for i in range(20))
        elif name == 'global.grid':
            assert all({r[i] for r in rows} == set(BASE36) for i in range(7, 18))
        elif name == 'it.aic':
            assert low == '000000000' and high == aic_checked('09999999')
            assert {r[-1] for r in rows} == set(BASE36[:10])
        elif name == 'rs.pib':
            assert low == '100000016' and high == '999999995'
        elif name == 'us.uei':
            assert {r[0] for r in rows} == set(GSA[1:]) and {r[4] for r in rows} == set(GSA[10:])
            assert all({r[i] for r in rows} == set(GSA) for i in (1, 2, 3, 5, 6, 7, 8, 9, 10))
            # Zero requires every first-pass contribution to be zero; the
            # independent P-only boundary above exercises that case.
            assert {r[-1] for r in rows} == set('123456789')
        result[name] = hashlib.sha256(''.join(value + '\n' for value in rows).encode()).hexdigest()
    return json.dumps({'seed_count': len(SEEDS), 'sha256': result}, indent=4) + '\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    expected = build()
    target = Path(__file__).with_name('expected.generated.json')
    if args.check:
        if target.read_text() != expected:
            raise SystemExit('Independent arithmetic Faker digest drift')
    else:
        target.write_text(expected)
    print(f'{len(SEEDS)} independently calculated cases for each of six arithmetic contracts')
