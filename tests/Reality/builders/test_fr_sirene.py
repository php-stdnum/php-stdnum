#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Bounded issuer-capture builder tests, with no network or native validator."""
import copy
import importlib.util
import json
from pathlib import Path
import unittest

HERE = Path(__file__).resolve().parent

class FrenchSireneBuilderTest(unittest.TestCase):
    def setUp(self):
        path = HERE / 'fr_sirene.py'
        self.assertTrue(path.is_file(), 'French organisation corpus builder must exist')
        spec = importlib.util.spec_from_file_location('fr_sirene_builder', path)
        self.builder = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(self.builder)
        self.capture = json.loads((HERE / 'captures/fr-sirene-organisations.json').read_text())

    def test_separate_bounded_corpora_keep_identifier_identity_and_zeros(self):
        corpora = self.builder.build(self.capture)
        self.assertEqual(set(corpora), {'fr-siren-issued.json', 'fr-siret-issued.json'})
        self.assertEqual(corpora['fr-siren-issued.json']['identifier'], 'Stdnum\\FR\\Siren')
        self.assertEqual(corpora['fr-siren-issued.json']['values'], ['120027016', '552049447', '356000000'])
        self.assertEqual(corpora['fr-siret-issued.json']['identifier'], 'Stdnum\\FR\\Siret')
        self.assertEqual(corpora['fr-siret-issued.json']['values'], ['12002701600563', '55204944776279', '35600000000048', '35600000000051'])
        self.assertEqual(corpora['fr-siret-issued.json']['country'], 'FR')
        self.assertEqual(corpora['fr-siret-issued.json']['expectation'], 'issued')
        self.assertTrue(all(isinstance(v, str) for c in corpora.values() for v in c['values']))

    def test_unrelated_personal_mixed_and_malformed_facts_are_rejected(self):
        changes = [
            ('numeric SIREN', lambda c: c['observations'][0]['insee'].__setitem__('siren', 120027016)),
            ('wrong SIRET', lambda c: c['observations'][3]['insee'].__setitem__('siret', '35600000000052')),
            ('personal legal category', lambda c: c['observations'][0]['insee'].__setitem__('legal_form_code', '1000')),
            ('wrong name', lambda c: c['observations'][0]['insee'].__setitem__('name', 'Unqualified')),
            ('foreign URL', lambda c: c['observations'][0].__setitem__('source_url', 'https://example.invalid/')),
            ('extra personal field', lambda c: c['observations'][0]['insee'].__setitem__('officer', 'Unwanted')),
            ('mixed VIES', lambda c: c['observations'][0].__setitem__('vies', {'valid': True})),
            ('impossible UTC', lambda c: c['observations'][0].__setitem__('retrieved', '2026-02-30T00:00:00.000000Z')),
            ('missing source version', lambda c: c['observations'][0]['insee'].pop('source_version')),
            ('numeric source version', lambda c: c['observations'][0]['insee'].__setitem__('source_version', 7)),
            ('empty source version', lambda c: c['observations'][0]['insee'].__setitem__('source_version', '')),
        ]
        for name, change in changes:
            with self.subTest(name=name):
                capture = copy.deepcopy(self.capture)
                change(capture)
                with self.assertRaises(ValueError):
                    self.builder.build(capture)

    def test_omitted_reordered_stale_and_unknown_capture_fields_are_rejected(self):
        changes = [
            lambda c: c['observations'].pop(),
            lambda c: c['observations'].append(copy.deepcopy(c['observations'][0])),
            lambda c: c['observations'].reverse(),
            lambda c: c.__setitem__('unrelated', True),
            lambda c: c.__setitem__('schema_version', 2),
            lambda c: c['source'].__setitem__('retrieved', '2000-01-01T00:00:00.000000Z'),
            lambda c: c['source'].__setitem__('authority', 'Other authority'),
            lambda c: c['source'].__setitem__('licence', 7),
        ]
        for index, change in enumerate(changes):
            with self.subTest(index=index):
                capture = copy.deepcopy(self.capture)
                change(capture)
                with self.assertRaises(ValueError):
                    self.builder.build(capture)

if __name__ == '__main__':
    unittest.main()
