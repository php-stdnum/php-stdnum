#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Canonical Packagist metadata with qualified Huawei archives over loopback HTTP.

Only dependency transport changes. Package metadata is read from Packagist; an
archive is used only after the mirror agrees on its exact package/code contract.
The shared cache contains selected archives and receipts, never installed vendors.
"""
from pathlib import Path
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit, quote
from urllib.request import Request, HTTPRedirectHandler, build_opener
import argparse
import copy
import fcntl
import hashlib
import json
import os
import re
import resource
import shutil
import threading
import urllib.error
import zipfile

from verification_storage import MIB, check_budget, digest, open_lease, storage_environment

ALLOWED_HOSTS = {'repo.packagist.org', 'repo.huaweicloud.com'}
PACKAGE = re.compile(r'[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*\Z')
CONTRACT_KEYS = ('name', 'version', 'version_normalized', 'source', 'type', 'require', 'require-dev',
                 'conflict', 'replace', 'provide', 'autoload', 'autoload-dev', 'extra', 'bin',
                 'target-dir', 'include-path', 'license')


def approved_url(url, archive_identity=None):
    value = urlsplit(url)
    if value.scheme != 'https' or value.port not in [None, 443] or value.username or value.password or value.fragment:
        raise ValueError('Dependency transport refuses a non-approved HTTPS destination')
    if value.hostname in ALLOWED_HOSTS: return url
    if archive_identity and not value.query:
        owner, repository, reference = archive_identity
        paths = {'api.github.com': ['/repos/'+owner+'/'+repository+'/zipball/'+quote(reference, safe='')],
                 'codeload.github.com': ['/'+owner+'/'+repository+'/'+form+'/'+quote(reference, safe='') for form in ['zip', 'legacy.zip']]}
        if value.hostname in paths and value.path in paths[value.hostname]: return url
    raise ValueError('Dependency transport refuses a non-approved HTTPS destination')


def public_archive(primary):
    distribution = primary.get('dist', {})
    reference = distribution.get('reference', '')
    url = urlsplit(distribution.get('url', ''))
    match = re.fullmatch(r'/repos/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+)/zipball/([^/]+)', url.path)
    if distribution.get('type') != 'zip' or url.scheme != 'https' or url.hostname != 'api.github.com' or url.port not in [None, 443] or url.username or url.password or url.query or url.fragment or not match or match[3] != quote(reference, safe='') or not re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]{0,127}', reference):
        raise ValueError('Only the exact canonical public Composer ZIP endpoint is authorized')
    owner, repository = match[1], match[2]
    if owner in ['.', '..'] or repository in ['.', '..']: raise ValueError('Invalid public archive repository')
    identity = (owner, repository, reference)
    result = 'https://codeload.github.com/'+owner+'/'+repository+'/legacy.zip/'+quote(reference, safe='')
    approved_url(result, identity)
    return result, identity


class ApprovedRedirects(HTTPRedirectHandler):
    def __init__(self, archive_identity=None):
        self.archive_identity = archive_identity

    def redirect_request(self, request, fp, code, message, headers, newurl):
        approved_url(newurl, self.archive_identity)  # Validate before urllib follows a redirect.
        return super().redirect_request(request, fp, code, message, headers, newurl)


def expanded(document, package):
    rows = document.get('packages', {}).get(package, [])
    if document.get('minified') not in [None, 'composer/2.0']:
        raise ValueError('Unsupported Composer metadata encoding')
    previous, result, total = {}, [], 0
    for row in rows:
        if document.get('minified') == 'composer/2.0':
            for key, value in row.items():
                if value == '__unset': previous.pop(key, None)
                else: previous[key] = value
            result.append(copy.deepcopy(previous))
        else:
            result.append(copy.deepcopy(row))
        total += len(json.dumps(result[-1], separators=(',', ':')))
        if total > 64*MIB: raise RuntimeError('Expanded dependency metadata exceeds its memory/byte budget')
    if len({row['version'] for row in result}) != len(result):
        raise ValueError('Duplicate package versions in metadata')
    return result


def qualify_mirror(primary, mirror):
    if not primary.get('name') or not primary.get('version') or not primary.get('dist', {}).get('reference'):
        raise ValueError('Canonical package identity/reference is incomplete')
    if primary.get('source') and not primary['source'].get('reference'):
        raise ValueError('Canonical source reference is incomplete')
    if any(primary.get(key) != mirror.get(key) for key in CONTRACT_KEYS):
        raise ValueError('Mirror package metadata differs from the canonical package/code contract')
    for key in ['type', 'reference']:
        if primary.get('dist', {}).get(key) != mirror.get('dist', {}).get(key):
            raise ValueError('Mirror distribution identity differs from canonical Packagist')
    if primary.get('dist', {}).get('type') != 'zip':
        raise ValueError('Only exact ZIP distributions are supported; source fallback is disabled')
    return approved_url(mirror['dist']['url'])


def configure_repository(manifest, url):
    parsed = urlsplit(url)
    if parsed.scheme != 'http' or parsed.hostname != '127.0.0.1' or not parsed.port or parsed.path not in ['', '/'] or parsed.query or parsed.fragment or parsed.username or parsed.password:
        raise ValueError('The dependency repository must be an explicit loopback HTTP proxy')
    manifest['repositories'].extend([{'type': 'composer', 'url': url}, {'packagist.org': False}])
    manifest.setdefault('config', {}).update({'secure-http': False, 'source-fallback': False,
                                             'preferred-install': 'dist', 'notify-on-install': False})


class TransportCache:
    def __init__(self, directory, allow_public_github_archives=False):
        if Path(directory).is_symlink(): raise ValueError('A dependency cache cannot be a symlink')
        self.root = Path(directory).resolve()
        self.env = storage_environment(self.root, max_work_bytes=16384*MIB, max_output_bytes=16*MIB, reserve_bytes=4096*MIB)
        for name in ['metadata', 'archives', 'locks', 'receipts']:
            (self.root/name).mkdir(exist_ok=True)
        self.allow_public_github_archives = allow_public_github_archives
        self.event_lock = threading.Lock()

    def event(self, entry):
        data = (json.dumps(entry, sort_keys=True)+'\n').encode()
        target = self.root/'transport.jsonl'
        with self.event_lock:
            if (target.stat().st_size if target.exists() else 0)+len(data) > 4*MIB:
                raise RuntimeError('Dependency transport event budget exhausted')
            with target.open('ab') as stream: stream.write(data)

    def fetch(self, url, target, limit, archive_identity=None):
        approved_url(url, archive_identity)
        temporary = target.with_name(target.name+'.part-'+str(os.getpid())+'-'+str(threading.get_ident()))
        try:
            request = Request(url, headers={'User-Agent': 'Composer/2.9 stdnum-local-verification', 'Accept-Encoding': 'identity'})
            with build_opener(ApprovedRedirects(archive_identity)).open(request, timeout=30) as response, temporary.open('xb') as output:
                approved_url(response.url, archive_identity)
                if int(response.headers.get('Content-Length', '0')) > limit: raise RuntimeError('Dependency response exceeds its byte budget')
                seen = 0
                while block := response.read(65536):
                    seen += len(block)
                    if seen > limit: raise RuntimeError('Dependency response exceeded its byte budget; no truncated input is accepted')
                    output.write(block)
                    if seen % MIB < 65536: check_budget(self.env)
            if not seen: raise RuntimeError('Empty dependency response')
            temporary.replace(target)
            self.event({'action': 'download', 'url': url, 'bytes': seen, 'sha256': digest(target), 'truncated': False})
        finally:
            if temporary.exists(): temporary.unlink()

    def document(self, package, mirror=False, development=False):
        if not PACKAGE.fullmatch(package): raise ValueError('Invalid dependency package name')
        host = 'repo.huaweicloud.com/repository/php' if mirror else 'repo.packagist.org'
        url = 'https://'+host+'/p2/'+package+('~dev' if development else '')+'.json'
        key = hashlib.sha256(url.encode()).hexdigest()
        target = self.root/'metadata'/(key+'.json')
        receipt = target.with_suffix('.receipt.json')
        with open_lease(self.root/'locks'/(key+'.lock')) as lease:
            fcntl.flock(lease, fcntl.LOCK_EX)
            if not target.exists():
                self.fetch(url, target, 16*MIB)
                receipt.write_text(json.dumps({'url': url, 'sha256': digest(target), 'bytes': target.stat().st_size})+'\n')
            if target.is_symlink() or target.stat().st_size > 16*MIB: raise RuntimeError('Invalid metadata cache input')
            if not receipt.is_file() or json.loads(receipt.read_bytes())['sha256'] != digest(target):
                raise RuntimeError('Previously qualified dependency metadata changed')
            return json.loads(target.read_bytes())

    def archive(self, package, primary, development=False):
        key = hashlib.sha256(json.dumps(primary, sort_keys=True, separators=(',', ':')).encode()).hexdigest()
        target, receipt = self.root/'archives'/(key+'.zip'), self.root/'receipts'/(key+'.json')
        with open_lease(self.root/'locks'/(key+'.lock')) as lease:
            fcntl.flock(lease, fcntl.LOCK_EX)
            if target.exists():
                if target.is_symlink() or not receipt.is_file() or json.loads(receipt.read_bytes())['sha256'] != digest(target) or json.loads(receipt.read_bytes())['canonical'] != primary:
                    raise RuntimeError('Previously qualified dependency archive changed')
            else:
                mirror, url = None, None
                try:
                    mirror_rows = expanded(self.document(package, True, development), package)
                    candidates = [row for row in mirror_rows if row['version'] == primary['version']]
                    if len(candidates) == 1:
                        mirror = candidates[0]; url = qualify_mirror(primary, mirror)
                        self.fetch(url, target, 256*MIB)
                except urllib.error.HTTPError as error:
                    if not self.allow_public_github_archives: raise
                    self.event({'action': 'mirror_unavailable', 'status': error.code, 'package': package, 'version': primary['version']})
                    mirror = None
                if not target.exists():
                    if not self.allow_public_github_archives: raise ValueError('Mirror lacks the exact selected package archive')
                    url, identity = public_archive(primary)
                    self.fetch(url, target, 256*MIB, identity)
                try:
                    for distribution in [primary['dist'], *([mirror['dist']] if mirror else [])]:
                        if distribution.get('shasum') and distribution['shasum'] != hashlib.sha1(target.read_bytes()).hexdigest():
                            raise RuntimeError('Dependency distribution checksum disagrees with metadata')
                    with zipfile.ZipFile(target) as archive:
                        if sum(info.file_size for info in archive.infolist()) > 512*MIB or archive.testzip() is not None:
                            raise RuntimeError('Invalid or oversized dependency ZIP payload')
                    entry = {'package': package, 'version': primary['version'], 'canonical': primary,
                             'archive_url': url, 'sha256': digest(target), 'bytes': target.stat().st_size,
                             'contract_keys': list(CONTRACT_KEYS), 'source_fallback': False}
                    receipt.write_text(json.dumps(entry, indent=2)+'\n')
                except BaseException:
                    target.unlink()
                    raise
            check_budget(self.env)
            return target


class RepositoryServer:
    def __init__(self, cache, port=0):
        self.cache, self.records, self.slots = cache, {}, threading.Semaphore(8)
        owner = self
        class Handler(BaseHTTPRequestHandler):
            def log_message(self, *_args): pass
            def do_GET(self):
                with owner.slots:
                    try:
                        if self.path == '/packages.json':
                            payload = {'packages': {}, 'metadata-url': owner.url+'/p2/%package%.json',
                                       'available-package-patterns': ['*'],
                                       'security-advisories': {'metadata': True, 'api-url': 'https://packagist.org/api/security-advisories/'}}
                            return self.send_json(payload)
                        match = re.fullmatch(r'/p2/([a-z0-9_.-]+/[a-z0-9_.-]+)(~dev)?\.json', self.path)
                        if match:
                            package, development = match[1], bool(match[2])
                            document = owner.cache.document(package, development=development)
                            rows = expanded(document, package)
                            supported = []
                            for row in rows:
                                if row.get('type') != 'metapackage' and (row.get('dist', {}).get('type') != 'zip' or not row.get('dist', {}).get('reference')):
                                    continue  # Source-only code versions are unavailable through this ZIP-only transport.
                                supported.append(row)
                                if not row.get('dist'): continue
                                primary = copy.copy(row); row['dist'] = dict(row['dist'])
                                key = hashlib.sha256(json.dumps(primary, sort_keys=True, separators=(',', ':')).encode()).hexdigest()
                                owner.records[key] = (package, primary, development)
                                row['dist']['url'] = owner.url+'/archive/'+key+'.zip'
                            payload = dict(document); payload.pop('minified', None); payload['packages'] = {package: supported}
                            return self.send_json(payload)
                        match = re.fullmatch(r'/archive/([0-9a-f]{64})\.zip', self.path)
                        if match and match[1] in owner.records:
                            target = owner.cache.archive(*owner.records[match[1]])
                            self.send_response(200); self.send_header('Content-Length', str(target.stat().st_size)); self.end_headers()
                            with target.open('rb') as stream: shutil.copyfileobj(stream, self.wfile, 65536)
                            return
                        self.send_error(404)
                    except urllib.error.HTTPError as error:
                        owner.cache.event({'action': 'http_error', 'status': error.code, 'url': error.url})
                        self.send_error(404 if error.code == 404 else 502)
                    except (BrokenPipeError, ConnectionResetError): pass
                    except BaseException as error:
                        owner.cache.event({'action': 'refused', 'error': str(error)[:2000]})
                        self.send_error(502, 'Dependency transport qualification refused')
            def send_json(self, payload):
                body = json.dumps(payload, separators=(',', ':')).encode()
                self.send_response(200); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(body))); self.end_headers(); self.wfile.write(body)
        self.server = ThreadingHTTPServer(('127.0.0.1', port), Handler)
        self.url = 'http://127.0.0.1:'+str(self.server.server_port)
        self.thread = None

    def start(self):
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True); self.thread.start()
        return self.url

    def close(self):
        self.server.shutdown(); self.server.server_close()
        if self.thread: self.thread.join()


def main():
    resource.setrlimit(resource.RLIMIT_AS, (2048*MIB, 2048*MIB))
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--cache-dir', type=Path, required=True)
    parser.add_argument('--ready-file', type=Path)
    parser.add_argument('--port', type=int, default=0)
    parser.add_argument('--qualify', nargs=2, metavar=('PACKAGE', 'VERSION'))
    parser.add_argument('--allow-public-github-archives', action='store_true', help='Allow only exact anonymous Composer ZIP endpoints from canonical Packagist, after mirror unavailability')
    args = parser.parse_args(); cache = TransportCache(args.cache_dir, args.allow_public_github_archives)
    if args.qualify:
        package, version = args.qualify
        rows = [row for row in expanded(cache.document(package), package) if row['version'] == version]
        if len(rows) != 1: raise ValueError('Canonical Packagist lacks the exact selected version')
        target = cache.archive(package, rows[0])
        print(json.dumps({'package': package, 'version': version, 'sha256': digest(target), 'bytes': target.stat().st_size, 'passed': True})); return
    server = RepositoryServer(cache, args.port)
    if args.ready_file: args.ready_file.write_text(json.dumps({'url': server.url, 'pid': os.getpid()})+'\n')
    print(json.dumps({'url': server.url, 'pid': os.getpid()}), flush=True)
    try: server.server.serve_forever()
    except KeyboardInterrupt: pass
    finally: server.server.server_close()


if __name__ == '__main__': main()
