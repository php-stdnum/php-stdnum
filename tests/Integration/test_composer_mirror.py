# SPDX-License-Identifier: MIT
"""Focused dependency-transport controls; no network or package install."""
import copy
import unittest
import json
from urllib.request import Request, urlopen

from composer_mirror import ApprovedRedirects, RepositoryServer, approved_url, configure_repository, expanded, qualify_mirror, public_archive


class MirrorTests(unittest.TestCase):
    def pair(self):
        primary = {'name': 'example/library', 'version': 'v1.0.0', 'version_normalized': '1.0.0.0',
                   'source': {'type': 'git', 'url': 'https://github.com/example/library.git', 'reference': 'a'*40},
                   'dist': {'type': 'zip', 'url': 'https://api.github.com/repos/example/library/zipball/'+'a'*40, 'reference': 'a'*40},
                   'require': {'php': '^8.3'}, 'autoload': {'psr-4': {'Example\\': 'src/'}}}
        mirror = copy.deepcopy(primary)
        mirror['dist']['url'] = 'https://repo.huaweicloud.com/repository/php/example/library/v1.0.0/library.zip'
        return primary, mirror

    def test_exact_contract_and_reference_match(self):
        primary, mirror = self.pair()
        self.assertEqual(qualify_mirror(primary, mirror), mirror['dist']['url'])
        for key in ['name', 'version', 'source', 'require', 'autoload', 'conflict', 'replace', 'provide']:
            wrong = copy.deepcopy(mirror); wrong[key] = {'changed': 'value'}
            with self.subTest(key=key), self.assertRaises(ValueError): qualify_mirror(primary, wrong)
        wrong = copy.deepcopy(mirror); wrong['dist']['reference'] = 'b'*40
        with self.assertRaises(ValueError): qualify_mirror(primary, wrong)

    def test_missing_code_identity_and_nonzip_distributions_are_refused(self):
        primary, mirror = self.pair()
        for key in ['name', 'version']:
            one, two = copy.deepcopy(primary), copy.deepcopy(mirror)
            one.pop(key); two.pop(key)
            with self.subTest(key=key), self.assertRaises(ValueError): qualify_mirror(one, two)
        for key, value in [('reference', ''), ('type', 'tar')]:
            one, two = copy.deepcopy(primary), copy.deepcopy(mirror)
            one['dist'][key] = value; two['dist'][key] = value
            with self.subTest(key=key), self.assertRaises(ValueError): qualify_mirror(one, two)

    def test_redirect_destinations_are_refused_before_following(self):
        request = Request('https://repo.packagist.org/p2/example/library.json')
        handler = ApprovedRedirects()
        for url in ['https://github.com/example/library.zip', 'https://repo.huaweicloud.com.evil.invalid/file',
                    'http://repo.huaweicloud.com/file', 'https://user:password@repo.huaweicloud.com/file',
                    'https://repo.huaweicloud.com:8443/file']:
            with self.subTest(url=url), self.assertRaises(ValueError):
                handler.redirect_request(request, None, 302, 'Found', {}, url)
        self.assertEqual(approved_url('https://repo.huaweicloud.com/repository/php/file.zip'), 'https://repo.huaweicloud.com/repository/php/file.zip')

    def test_loopback_repository_pins_dist_and_disables_source_fallback(self):
        manifest = {'repositories': [], 'config': {}}
        configure_repository(manifest, 'http://127.0.0.1:12345')
        self.assertFalse(manifest['config']['source-fallback'])
        self.assertEqual(manifest['config']['preferred-install'], 'dist')
        self.assertEqual(manifest['repositories'][-1], {'packagist.org': False})
        for url in ['https://github.com', 'http://127.0.0.1@github.com', 'http://localhost:12345',
                    'http://127.0.0.1:12345/path', 'http://127.0.0.1:12345?target=github.com']:
            with self.subTest(url=url), self.assertRaises(ValueError): configure_repository({'repositories': []}, url)

    def test_composer_minified_fields_are_expanded_without_changing_package_contracts(self):
        document = {'minified': 'composer/2.0', 'packages': {'example/library': [
            {'name': 'example/library', 'version': '1.1.0', 'require': {'php': '^8.3'}, 'extra': {'one': 1}},
            {'version': '1.0.0', 'extra': '__unset'},
        ]}}
        rows = expanded(document, 'example/library')
        self.assertEqual(rows[1], {'name': 'example/library', 'version': '1.0.0', 'require': {'php': '^8.3'}})
        rows[1]['require']['php'] = '^9'
        self.assertEqual(rows[0]['require'], {'php': '^8.3'})

    def test_public_archive_authorization_allows_only_the_exact_primary_repository_and_reference(self):
        primary, _ = self.pair()
        url, identity = public_archive(primary)
        self.assertEqual(url, 'https://codeload.github.com/example/library/legacy.zip/'+'a'*40)
        self.assertEqual(approved_url(url, identity), url)
        for wrong in ['https://api.github.com/user', 'https://api.github.com/repos/example/library',
                      'https://codeload.github.com/example/library/legacy.zip/'+'b'*40,
                      'https://codeload.github.com/another/library/legacy.zip/'+'a'*40,
                      url+'?access_token=never']:
            with self.subTest(url=wrong), self.assertRaises(ValueError): approved_url(wrong, identity)
        with self.assertRaises(ValueError): approved_url(url)

    def test_metadata_transport_excludes_initial_source_downloads_and_keeps_metapackages(self):
        primary, _ = self.pair()
        class FakeCache:
            def document(self, *_args, **_kwargs):
                return {'packages': {'example/library': [primary,
                    {'name': 'example/library', 'version': 'source-only', 'source': primary['source']},
                    {'name': 'example/library', 'version': 'meta-only', 'type': 'metapackage'}]}}
        server = RepositoryServer(FakeCache())
        try:
            with urlopen(server.start()+'/p2/example/library.json', timeout=5) as response:
                rows = json.loads(response.read())['packages']['example/library']
            self.assertEqual([row['version'] for row in rows], ['v1.0.0', 'meta-only'])
            self.assertTrue(rows[0]['dist']['url'].startswith(server.url+'/archive/'))
            self.assertEqual(rows[0]['source'], primary['source'])
        finally: server.close()


if __name__ == '__main__': unittest.main()
