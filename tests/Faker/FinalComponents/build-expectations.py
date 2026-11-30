#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent reference for the five bounded national component profiles."""
import argparse
import hashlib
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
WORDS = runpy.run_path(str(HERE.parent / 'CaLexical/build-expectations.py'))['words']
IDS = ['mx.curp', 'mx.rfc', 'pt.citizen_card', 'tr.mersis', 'tz.nin']
SEEDS = [-0x6D2B79F5, 394144346, -42, 42, 0, -1]


def historical_rfc(day):
    # SAT 2006, moral-person name rule and annexes I–III. No authority inputs.
    name = 'LUNA COBRE SUR'
    codes = {' ': 0}
    for base, letters in [(11, 'ABCDEFGHI'), (21, 'JKLMNOPQR'), (32, 'STUVWXYZ')]:
        codes.update({char: base + i for i, char in enumerate(letters)})
    digits = '0' + ''.join(f'{codes[c]:02d}' for c in name)
    total = sum(int(digits[i:i+2]) * int(digits[i+1]) for i in range(len(digits)-1))
    alphabet = '123456789ABCDEFGHIJKLMNPQRSTUVWXYZ'
    high, low = divmod(total % 1000, 34)
    prefix = ''.join(word[0] for word in name.split()) + f'0510{day:02d}' + alphabet[high] + alphabet[low]
    positions = '0123456789ABCDEFGHIJKLMN&OPQRSTUVWXYZ Ñ'
    residue = sum(w * positions.index(c) for w, c in zip(range(13, 1, -1), ' ' + prefix)) % 11
    assert residue not in (1, 10)
    return prefix + str(-residue % 11)


def portuguese_card(half):
    prefix = half + half[::-1]
    civil = next(i for i in range(10) if (sum(w*int(d) for w,d in zip(range(9,1,-1), prefix)) + i) % 11 == 0)
    body = prefix + str(civil) + 'ZZ'
    def valid(end):
        total = 0
        for i, c in enumerate(reversed(body + str(end))):
            n = int(c, 36) * (2 if i % 2 else 1)
            total += n-9 if i % 2 and n >= 10 else n
        return total % 10 == 0
    return body + str(next(i for i in range(10) if valid(i)))


def value(selector, seed, last_day=29):
    stream = WORDS(seed)
    def draw(lo, hi):
        return lo + next(stream) * (hi-lo+1) // (1 << 32)
    if selector == 'mx.curp':
        return f'VERL8402{draw(1,last_day):02d}MDFLCN0{draw(0,9)}'
    if selector == 'mx.rfc':
        return historical_rfc(draw(15,19))
    if selector == 'pt.citizen_card':
        return portuguese_card(f'{draw(1,9999):04d}')
    if selector == 'tr.mersis':
        vkn = f'{draw(1,999):03d}{draw(0,999999):06d}{draw(0,9)}'
        return '0'+vkn+'00001'
    assert selector == 'tz.nin'
    return f'198402{draw(1,last_day):02d}14111{draw(1,99999):05d}{draw(0,99):02d}'


def render():
    def sha(text):
        return hashlib.sha256(text.encode('ascii')).hexdigest()
    out = {}
    for selector in IDS:
        out[selector] = {
            'anchors': [[s,sha(value(selector,s))] for s in SEEDS],
            'sweep_sha256': sha(''.join(value(selector,s)+'\n' for s in range(2000))),
        }
        if selector in ('mx.curp','tz.nin'):
            out[selector]['clock'] = [[d,sha(value(selector,394144346,d))] for d in (1,17,29)]
    return json.dumps(out, indent=2) + '\n'


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--check', action='store_true')
    target = HERE / 'expected.generated.json'
    if p.parse_args().check:
        if target.read_text() != render():
            raise SystemExit('Component expectations differ')
    else:
        target.write_text(render())
