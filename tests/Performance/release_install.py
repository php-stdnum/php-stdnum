# SPDX-License-Identifier: MIT
"""Install and identify the published distribution used by the release benchmarks."""
import hashlib
import io
import json
import urllib.request
import zipfile
from pathlib import Path

from verification_storage import checked_run, digest

NAME = 'php-stdnum/php-stdnum'
VERSION = 'v0.1.0'
REFERENCE = '0b32dfba27c383e96fd97a0f2f85e5b8bfddee9f'
TAG_OBJECT = '215279dc3a58bb76fe9f433afaffd8b0d22ed4e3'
REQUIREMENTS = {'php': '^8.3', 'php-64bit': '*', 'ext-ctype': '*', 'ext-json': '*'}
CLASSES = [r'Stdnum\Global\Isbn13', r'Stdnum\DE\Vat', r'Stdnum\Global\Iban', r'Stdnum\RO\Cnp\Cnp']

PROBE = r"""
$loader = require $argv[1];
$classes = [];
foreach (array_slice($argv, 3) as $class) {
    $classes[$class] = realpath((new ReflectionClass($class))->getFileName());
}
echo json_encode([
    'version' => Composer\InstalledVersions::getPrettyVersion($argv[2]),
    'reference' => Composer\InstalledVersions::getReference($argv[2]),
    'install_path' => realpath(Composer\InstalledVersions::getInstallPath($argv[2])),
    'loader_file' => realpath((new ReflectionClass($loader))->getFileName()),
    'psr4' => array_map('realpath', $loader->getPrefixesPsr4()['Stdnum\\']),
    'authoritative' => $loader->isClassMapAuthoritative(),
    'mapped' => array_values(array_filter(array_keys($loader->getClassMap()), fn ($c) => str_starts_with($c, 'Stdnum\\'))),
    'classes' => $classes,
], JSON_THROW_ON_ERROR);
"""


def fetch(url, limit):
    request = urllib.request.Request(url, headers={'User-Agent': 'php-stdnum-release-benchmark'})
    with urllib.request.urlopen(request, timeout=30) as response:
        data = response.read(limit + 1)
    if len(data) > limit:
        raise ValueError(f'Benchmark download exceeded its size limit: {url}')
    return data


def packagist_release():
    index = json.loads(fetch(f'https://repo.packagist.org/p2/{NAME}.json', 8 * 1024**2))
    release = {}
    for row in index['packages'][NAME]:
        if index.get('minified') != 'composer/2.0':
            release = {}
        for key, value in row.items():
            if value == '__unset':
                release.pop(key, None)
            else:
                release[key] = value
        if release['version'] == VERSION:
            return release
    raise ValueError(f'Packagist does not list {NAME} {VERSION}')


def verify_metadata(row):
    if (row['name'], row['version'], row['require']) != (NAME, VERSION, REQUIREMENTS):
        raise ValueError('Unexpected release version, package or mandatory dependency graph')
    if row['source'] != {'type': 'git', 'url': f'https://github.com/{NAME}.git', 'reference': REFERENCE}:
        raise ValueError('Unexpected published source identity')
    dist = row['dist']
    if (dist['type'], dist['url'], dist['reference']) != (
            'zip', f'https://api.github.com/repos/{NAME}/zipball/{REFERENCE}', REFERENCE):
        raise ValueError('Unexpected published distribution identity')


def tree_files(root):
    files = {}
    for path in root.rglob('*'):
        if path.is_symlink():
            raise ValueError(f'Unexpected symlink in the clean distribution install: {path}')
        if path.is_file():
            files[path.relative_to(root).as_posix()] = path
    return files


def footprint(files):
    return {'files': len(files), 'bytes': sum(p.stat().st_size for p in files.values())}


def verify_archive(url, files):
    payload = fetch(url, 16 * 1024**2)
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        members = [member for member in archive.infolist() if not member.is_dir()]
        entries = {member.filename.split('/', 1)[1]: member for member in members}
        if len(entries) != len(members) or files.keys() != entries.keys():
            raise ValueError('Installed package file names differ from the published ZIP')
        for name, path in files.items():
            member = entries[name]
            if member.file_size != path.stat().st_size or archive.read(member) != path.read_bytes():
                raise ValueError(f'Installed bytes differ from the published ZIP: {name}')
    return {'url': url, 'sha256': hashlib.sha256(payload).hexdigest(), 'bytes': len(payload)}


def prepare_release(ws, php, composer):
    work = ws.work
    env = ws.environment()
    # Respect the managed download cache, while isolating the consumer from personal Composer settings.
    env = {k: v for k, v in env.items() if not k.startswith('COMPOSER') or k == 'COMPOSER_CACHE_DIR'}
    env.update(COMPOSER_HOME=str(work / 'composer-home'), COMPOSER_MEMORY_LIMIT='256M')
    consumer = work / 'consumer'
    consumer.mkdir()
    manifest = {'name': 'benchmark/release-consumer', 'version': '1.0.0', 'require': {NAME: VERSION[1:]}}
    (consumer / 'composer.json').write_text(json.dumps(manifest, indent=4) + '\n')
    checkout = Path(__file__).resolve().parents[2]
    refs = checked_run(['git', 'rev-parse', f'refs/tags/{VERSION}', f'refs/tags/{VERSION}^{{commit}}'],
                       checkout, env, work / 'tag.log').splitlines()
    if refs != [TAG_OBJECT, REFERENCE]:
        raise ValueError('The benchmark requires the published annotated tag and commit in the tooling checkout')
    release = packagist_release()
    verify_metadata(release)
    composer_version = checked_run([php, composer, '--version', '--no-ansi'], consumer, env,
                                   work / 'composer-version.log').splitlines()[0]
    checked_run([php, composer, 'install', '--prefer-dist', '--no-dev', '--no-plugins',
                 '--no-scripts', '--no-progress', '--no-interaction'], consumer, env, work / 'install.log')
    lock_path = consumer / 'composer.lock'
    lock = json.loads(lock_path.read_text())
    vendor = consumer / 'vendor'
    package = vendor / NAME
    installed = json.loads((vendor / 'composer/installed.json').read_text())
    if len(lock['packages']) != 1 or lock['packages-dev'] or len(installed['packages']) != 1 or installed['dev']:
        raise ValueError('Expected only the published package in the production installation')
    for row in [lock['packages'][0], installed['packages'][0]]:
        verify_metadata(row)
        if row['dist'] != release['dist']:
            raise ValueError('Installed or locked distribution differs from Packagist')
    if installed['packages'][0]['installation-source'] != 'dist':
        raise ValueError('Composer did not install the distribution')
    files = tree_files(package)
    archive = verify_archive(release['dist']['url'], files)
    loader = vendor / 'autoload.php'
    probe = json.loads(checked_run([php, '-r', PROBE, loader, NAME, *CLASSES], consumer, env,
                                   work / 'loader.json', stderr_log=work / 'loader.err', reject_stderr=True))
    expected = {cls: package / 'src' / (cls.removeprefix('Stdnum\\').replace('\\', '/') + '.php') for cls in CLASSES}
    if (probe['version'], probe['reference'], probe['install_path']) != (VERSION, REFERENCE, str(package)):
        raise ValueError('The consumer autoloader reports a different package')
    loader_file = vendor / 'composer/ClassLoader.php'
    if (probe['loader_file'] != str(loader_file) or probe['psr4'] != [str(package / 'src')]
            or probe['authoritative'] or probe['mapped'] or probe['classes'] != {k: str(v) for k, v in expected.items()}):
        raise ValueError('Expected the clean consumer PSR-4 autoloader and its four installed class files')
    return {
        'name': NAME, 'version': VERSION, 'reference': REFERENCE, 'tag_object': TAG_OBJECT,
        'requirements': REQUIREMENTS, 'runtime_dependencies': [], 'lock_sha256': digest(lock_path),
        'composer_version': composer_version, 'archive': archive, 'package': footprint(files),
        'vendor': footprint(tree_files(vendor)), 'autoload': {
            'loader_file': str(loader_file.relative_to(consumer)), 'psr4': str((package / 'src').relative_to(consumer)),
            'classes': {k: str(v.relative_to(consumer)) for k, v in expected.items()},
        },
    }
