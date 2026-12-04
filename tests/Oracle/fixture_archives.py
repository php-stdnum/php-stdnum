# SPDX-License-Identifier: MIT
"""Verified distributions used by the committed differential fixtures."""
import argparse
import hashlib
import io
from pathlib import Path
import tarfile
import urllib.request

PINS = {
    'python': {'version': '2.2', 'commit': '52d316200c347b4f3d2b61a77ce746f3d28a3815',
               'url': 'https://files.pythonhosted.org/packages/15/7f/96c2b9de6024353177dc6139c33730d5ac25877bc33215515d6b95b84555/python_stdnum-2.2.tar.gz',
               'sha256': 'e95fcfa858a703d4a40130cb3eaac133c60d8808a7f3c98efeedac968c2479b9',
               'bytes': 1311813, 'license': 'LGPL-2.1-or-later', 'expected_modules': 338, 'expected_validators': 244},
    'javascript': {'version': '1.16.0', 'commit': 'c9b0b954ba054297733b887f875b4fefd9f8b38b',
                   'url': 'https://registry.npmjs.org/stdnum/-/stdnum-1.16.0.tgz',
                   'sha256': '46e3d9674de46058f19e260b0bb90ec7605857c4937d6a43fa1a1f88831c664c',
                   'bytes': 399749, 'license': 'MIT', 'expected_modules': 520, 'expected_validators': 360},
}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def require(condition, message):
    if not condition:
        raise ValueError(message)


def read_archive(path, pin, download):
    if not path.exists() and download:
        path.parent.mkdir(parents=True, exist_ok=True)
        req = urllib.request.Request(pin['url'], headers={'User-Agent': 'php-stdnum-public-inventory/1'})
        with urllib.request.urlopen(req, timeout=90) as response:
            data = response.read(8_000_000)
        require(digest(data) == pin['sha256'] and len(data) == pin['bytes'], 'Downloaded archive digest/size mismatch: ' + path.name)
        path.write_bytes(data)
    data = path.read_bytes()
    require(digest(data) == pin['sha256'] and len(data) == pin['bytes'], 'Cached archive digest/size mismatch: ' + path.name)
    files = {}
    with tarfile.open(fileobj=io.BytesIO(data)) as tar:
        for member in tar.getmembers():
            require(not member.issym() and not member.islnk(), 'Unexpected archive link')
            if member.isfile():
                parts = Path(member.name).parts
                require(not Path(member.name).is_absolute() and '..' not in parts, 'Unsafe archive member')
                name = '/'.join(parts[1:])
                require(name not in files, 'Duplicate archive member')
                files[name] = tar.extractfile(member).read()
    return files


def archive(cache, key, download):
    return read_archive(cache / (key + '.tar.gz'), PINS[key], download)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--cache', type=Path, required=True, help='External directory for the fixture archives')
    parser.add_argument('--download', action='store_true', help='Fetch missing archives before checking them')
    args = parser.parse_args()
    cache = args.cache.resolve()
    require(not cache.is_relative_to(Path(__file__).resolve().parents[2]), 'Keep the cache outside the repository')
    for key, pin in PINS.items():
        archive(cache, key, args.download)
        print(f"Verified {key} {pin['version']}")
