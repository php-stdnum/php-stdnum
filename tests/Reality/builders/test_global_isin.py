#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Independent schema/control tests of the bounded ISIN observation builder."""
import copy
import json
from pathlib import Path
import unittest

import global_isin as builder


class PublicIsinBuilderTest(unittest.TestCase):
    def setUp(self):
        self.capture = json.loads(builder.CAPTURE.read_bytes())

    def test_builds_exact_four_independent_instruments(self):
        actual = builder.build(self.capture)
        self.assertEqual(actual['values'], ['US0378331005', 'DE000BAY0017', 'DE000BASF111', 'FR0000121014'])
        self.assertEqual(list(actual['evidence']), actual['values'])
        self.assertEqual(actual['identifier'], 'Stdnum\\Global\\Isin')
        self.assertEqual(actual['scheme'], 'global')
        self.assertIsNone(actual['country'])
        self.assertEqual(actual['source']['retrieved'], max(row['retrieved'] for row in self.capture['observations']))

    def test_refuses_missing_changed_or_additional_record_facts(self):
        changes = {
            'wrong ISIN': lambda c: c['observations'][0]['instrument'].__setitem__('isin', 'DE0001234565'),
            'wrong instrument name': lambda c: c['observations'][0]['instrument'].__setitem__('name', 'Unqualified'),
            'wrong instrument type': lambda c: c['observations'][0]['instrument'].__setitem__('type', 'Bond'),
            'wrong publisher': lambda c: c['observations'][0].__setitem__('publisher', 'Unqualified'),
            'wrong URL': lambda c: c['observations'][0].__setitem__('source_url', 'https://example.invalid/'),
            'wrong authority': lambda c: c['observations'][0].__setitem__('authority', 'gleif'),
            'missing instrument key': lambda c: c['observations'][0]['instrument'].pop('name'),
            'missing observation key': lambda c: c['observations'][0].pop('publisher'),
            'additional instrument key': lambda c: c['observations'][0]['instrument'].__setitem__('owner', 'Unrelated'),
            'additional observation key': lambda c: c['observations'][0].__setitem__('vies', {'valid': True}),
            'empty version': lambda c: c['observations'][0]['instrument'].__setitem__('source_version', ''),
            'nonstring version': lambda c: c['observations'][0]['instrument'].__setitem__('source_version', 1),
            'invalid calendar': lambda c: c['observations'][0].__setitem__('retrieved', '2026-02-30T00:00:00.000000Z'),
            'wrong timestamp shape': lambda c: c['observations'][0].__setitem__('retrieved', '2026-11-09T00:00:00Z'),
            'wrong source timestamp': lambda c: c['source'].__setitem__('retrieved', '2000-01-01T00:00:00.000000Z'),
            'missing row': lambda c: c['observations'].pop(),
            'duplicate row': lambda c: c['observations'].__setitem__(1, copy.deepcopy(c['observations'][0])),
            'wrong record order': lambda c: c['observations'].reverse(),
        }
        for label, change in changes.items():
            with self.subTest(fault=label):
                changed = copy.deepcopy(self.capture)
                change(changed)
                with self.assertRaises((ValueError, KeyError, TypeError)):
                    builder.build(changed)

    def test_refuses_unrelated_top_level_and_source_fields(self):
        changes = {
            'extra top-level field': lambda c: c.__setitem__('ownership', {'customer': 'Unrelated'}),
            'extra source field': lambda c: c['source'].__setitem__('ownership', {'customer': 'Unrelated'}),
            'missing source field': lambda c: c['source'].pop('licence'),
            'nonstring source field': lambda c: c['source'].__setitem__('licence', {'text': 'Unrelated'}),
            'wrong schema version': lambda c: c.__setitem__('schema_version', 2),
        }
        for label, change in changes.items():
            with self.subTest(fault=label):
                changed = copy.deepcopy(self.capture)
                change(changed)
                with self.assertRaises((ValueError, KeyError, TypeError)):
                    builder.build(changed)


if __name__ == '__main__':
    unittest.main()
