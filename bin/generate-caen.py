#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Gabriel Marinescu and php-stdnum contributors
# SPDX-License-Identifier: MIT
"""Reproduce the two Romanian national class catalogs and qualify their shared class keys."""
import argparse
from hashlib import sha256
from html import unescape
from pathlib import Path
import re
import subprocess
from xml.etree import ElementTree
from zipfile import ZipFile


ROOT = Path(__file__).resolve().parents[1]
SOURCES = {
    'caen-rev2-anaf.html': 'f9a4295cfbe288027260ecb9adcb2ce3e97e467a63d8ffb779195c6f807b7fa4',
    'caen-rev2-gazette.pdf': '180298e77c9180d80e27c3fa88175139ad73be049a47971d2dc22dd520866b1b',
    'caen-rev2-rectification.html': 'a8209fd3080e8731cb0b8c97896993ded3352e12d2a1991deb0c8c0529d89feb',
    'caen-rev2-portal.html': 'b0253e36d9437188e684f54987902ff10a2f9528cf10ffb1c5597662644c053e',
    'caen-rev3-gazette.pdf': 'f0f0108a62f4d90ff5f22249f80703f26019cf15cae85aed47b224d607f567c6',
    'caen-rev3-portal.html': '0478810b1b0b5a266c4cb69d5d192bde1f8bd56f6c9b2d4a990359d235ab3db5',
    'caen-ins-correspondence-202609.xlsx': '19a1f2e67e9314efa72f14a8f65af9f45c74d39dcd49661556a76ee219c4b68e',
}
ARTIFACTS = {
    'caen-rev2-labels.php': '53f865c2858dda73a697197a8af0d025c1ab60538fd8e739bb7a45a04548b47d',
    'caen-rev3-labels.php': 'a863915ee18baedf08bc0de0af6b1af1a35e982c1e70a6bceff4fb39d45a1a7a',
}

# Readbacks from the printed class cells in Gazette 293/2007 (page, ANAF text,
# printed text). Retain the published words, including typographical errors.
PRINTED = {
    '0510': (14, 'PCS =/> 23865', 'PCS=>23865'),
    '0520': (15, 'PCS < 23865', 'PCS<23865'),
    '2594': (23, 'filetate:', 'filetate;'),
    '2830': (25, 'maşinilor', 'masinilor'),
    '3092': (26, 'şi de vehicule', 'şi de de vehicule'),
    '4212': (30, 'subterane', 'subterane.'),
    '4651': (33, 'software-ului', 'software-lui'),
    '4741': (34, 'software-ului', 'software-lui'),
    '4759': (34, 'al articolelor de uz', 'al articole de uz'),
    '4799': (35, 'magazinelor standurilor', 'magazinelor, standurilor'),
    '6399': (39, 'n.c.a.', 'n.c.a'),
    '7490': (41, 'ştiinţifice', 'stiinţifice'),
    '8130': (43, 'întreţinere', 'înteţinere'),
    '8430': (44, 'proiecţie', 'protecţie'),
    '8552': (44, 'plastice etc.', 'plastice, etc.'),
    '8720': (45, 'psihică', 'pshică'),
    '9522': (47, 'casa şi', 'casă şi'),
}


def original(directory, name):
    path = directory / name
    if not path.is_file():
        path = directory / (SOURCES[name][:16] + '-' + name)
    if sha256(path.read_bytes()).hexdigest() != SOURCES[name]:
        raise ValueError(f'Unexpected original: {path}')
    return path


def words(s):
    return ' '.join(s.split())


def html_text(s):
    # The portal uses a literal less-than in the coal threshold. Strip tags only.
    return unescape(re.sub(r'<[A-Za-z!/][^>]*>', '', s))


def rev2_labels(anaf, correction):
    # The electronic table uses preformatted columns inside Word HTML paragraphs.
    # Keep the class/title column, including its continuation lines. The two
    # numeric columns on the right are old classifications, outside this field.
    headings = {}
    key = None
    for p in re.findall(r'<p\b[^>]*>(.*?)</p>', anaf.read_bytes().decode('cp1252'), re.I | re.S):
        line = html_text(p).replace('\xa0', ' ').replace('\r', '').replace('\n', ' ')
        match = re.fullmatch(r'\s*([0-9]{4})\s+([^\d\s].*?)(?:\s{2,}\d[\d* ]*)?\s*', line)
        if match:
            key = match[1]
            if key in headings:
                raise ValueError(f'Duplicate ANAF class {key}')
            headings[key] = words(match[2])
        elif key and line.startswith(' ' * 24):
            headings[key] = words(headings[key] + ' ' + line[24:62])
        else:
            key = None
    for code, (page, electronic, printed) in PRINTED.items():
        if headings[code].count(electronic) != 1:
            raise ValueError(f'ANAF and the Gazette readback disagree at {code}, p. {page}')
        headings[code] = headings[code].replace(electronic, printed)
    corrected = headings['3250']
    original_title = corrected.replace('medicale şi stomatologice', 'medicale stomatologice')
    notice = words(html_text(correction.read_text()))
    if original_title == corrected or f'clasa 3250, în loc de: "{original_title}" se va citi: "{corrected}"' not in notice:
        raise ValueError('ANAF 3250 does not implement the INS rectification published on 29 May 2008')
    return headings


def rev3_labels(gazette):
    text = subprocess.check_output(['pdftotext', '-raw', str(gazette), '-']).decode()
    table = text[text.index('Diviziune Grupă Clasă CAEN Rev.3'):text.index('„Monitorul Oficial” R.A., Str. Parcului')]
    headings = {}
    key = None
    for raw in table.splitlines():
        line = raw.strip()
        row = re.fullmatch(r'([0-9]{2,4})(?: (.*))?', line)
        if row:
            key = row[1] if len(row[1]) == 4 else None
            if key:
                if key in headings:
                    raise ValueError(f'Duplicate Rev. 3 Gazette class {key}')
                headings[key] = row[2] or ''
        elif not line or line.startswith(('MONITORUL OFICIAL', 'Diviziune Grupă Clasă', 'Secțiunea ')):
            key = None
        elif key:
            headings[key] = words(headings[key] + ' ' + line)
    return headings


def portal_classes(path):
    result = {}
    for row in re.findall(r'<tr\b[^>]*>(.*?)</tr>', path.read_text(), re.S):
        cells = [words(html_text(cell)) for cell in re.findall(r'<td\b[^>]*?(?:/>|>(.*?)</td>)', row, re.S)]
        if len(cells) >= 4 and re.fullmatch(r'[0-9]{4}', cells[2]):
            code = cells[2]
            if not cells[3] or code in result:
                raise ValueError(f'Missing title or duplicate in legal portal at {code}')
            result[code] = cells[3]
    return result


def correspondence_codes(path):
    # Independent September 2026 INS/ONRC class columns. Never expose this
    # workbook's cross-edition relationships as a public mapping.
    ns = {'m': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    with ZipFile(path) as workbook:
        strings = [''.join(si.itertext()) for si in ElementTree.fromstring(workbook.read('xl/sharedStrings.xml'))]
        rows = ElementTree.fromstring(workbook.read('xl/worksheets/sheet1.xml')).findall('.//m:row', ns)
    editions = {'A': set(), 'C': set()}
    for row in rows:
        for cell in row:
            column = re.sub(r'[0-9]+$', '', cell.get('r'))
            if column in editions:
                value = cell.findtext('m:v', default='', namespaces=ns)
                if cell.get('t') == 's':
                    value = strings[int(value)]
                match = re.fullmatch(r'([0-9]{4})\*?', value.strip())
                if match:
                    editions[column].add(match[1])
    return editions['A'], editions['C']


def nace_classes(revision):
    path = ROOT / 'resources/eu' / ('nace-rev2.php' if revision == 2 else 'nace-rev21.php')
    keys = re.findall(r"^    '([0-9]{2}\.[0-9]{2})' =>", path.read_text(), re.M)
    return [code.replace('.', '') for code in keys]


def render(headings):
    lines = ['<?php', '', 'declare(strict_types=1);', '',
             '// Generated by bin/generate-caen.py. See NOTICE.md for attribution.', 'return [']
    for code, title in headings.items():
        title = title.replace('\\', '\\\\').replace("'", "\\'")
        lines.append(f"    '{code}' => '{title}',")
    return ('\n'.join([*lines, '];', ''])).encode()


def rebuild(directory):
    files = {name: original(directory, name) for name in SOURCES}
    maps = [rev2_labels(files['caen-rev2-anaf.html'], files['caen-rev2-rectification.html']),
            rev3_labels(files['caen-rev3-gazette.pdf'])]
    independent = correspondence_codes(files['caen-ins-correspondence-202609.xlsx'])
    artifacts = {}
    for rev, labels, size, cross in zip((2, 3), maps, (615, 651), independent):
        portal = portal_classes(files[f'caen-rev{rev}-portal.html'])
        if len(labels) != size or labels.keys() != cross or labels.keys() != portal.keys():
            raise ValueError(f'National class memberships disagree for Rev. {rev}')
        if rev == 3 and labels != portal:
            raise ValueError('Gazette and Portal Legislativ Rev. 3 titles differ')
        keys = sorted(labels)
        if list(labels) != keys or nace_classes(rev) != keys:
            raise ValueError(f'Cannot reuse NACE ordered keys for CAEN Rev. {rev}')
        artifacts[f'caen-rev{rev}-labels.php'] = render(labels)
    return artifacts


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sources', type=Path, help='original files or private content-addressed library (docs/reference/ro.md#ro-caen-classification)')
    parser.add_argument('--write', action='store_true', help='regenerate both label resources from verified originals')
    parser.add_argument('--php', help='also verify the public four-digit validation and Faker populations on this PHP')
    args = parser.parse_args()
    if args.write and args.sources is None:
        parser.error('--write requires --sources')
    rebuilt = rebuild(args.sources) if args.sources else {}
    for rev, (name, pinned) in enumerate(ARTIFACTS.items(), 2):
        target = ROOT / 'resources/ro' / name
        data = rebuilt[name] if rebuilt else target.read_bytes()
        if sha256(data).hexdigest() != pinned:
            raise SystemExit(f'Immutable Romanian edition drift: {name}')
        if args.write:
            target.write_bytes(data)
        if target.read_bytes() != data:
            raise SystemExit(f'Packaged CAEN map differs from national source rebuild: {name}')
        ordered = re.findall(r"^    '([0-9]{4})' =>", data.decode(), re.M)
        if ordered != sorted(set(ordered)) or ordered != nace_classes(rev):
            raise SystemExit(f'Packaged CAEN and immutable NACE class order differ: {name}')
    if args.php:
        subprocess.run([args.php, str(ROOT / 'tests/Integration/caen-catalog.php')], check=True)
    print('CAEN Rev. 2 (615) and Rev. 3 (651) memberships and label maps verified')


if __name__ == '__main__':
    main()
