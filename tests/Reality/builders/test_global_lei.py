#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Structural evidence controls, never a test of source prose."""
import copy
import json
from pathlib import Path
import unittest
import global_lei


class GleifCaptureTest(unittest.TestCase):
    def setUp(self):
        self.capture = json.loads(Path(__file__).with_name('captures').joinpath('global-lei-gleif.json').read_bytes())

    def test_complete_minimal_three_organisation_projection(self):
        corpus = global_lei.build(self.capture)
        self.assertEqual(len(corpus['values']), 3)
        self.assertEqual(len(corpus['evidence']), 3)
        self.assertIsNone(corpus['country'])
        self.assertEqual(corpus['scheme'], 'global')
        self.assertEqual(corpus['values'], [row[0] for row in global_lei.APPROVED])

    def test_rejects_missing_duplicate_wrong_identity_status_and_unrelated_fields(self):
        for fault in ['missing', 'duplicate', 'wrong_lei', 'wrong_name', 'wrong_form', 'wrong_source',
                      'entity_status', 'registration_status', 'malformed_time', 'bad_chronology', 'address', 'wrong_version']:
            data = copy.deepcopy(self.capture)
            row = data['observations'][0]
            if fault == 'missing':
                data['observations'].pop()
            elif fault == 'duplicate':
                data['observations'][1] = copy.deepcopy(row)
            elif fault == 'wrong_lei':
                row['gleif']['lei'] = '506700GE1G29325QX364'
            elif fault == 'wrong_name':
                row['gleif']['legal_name'] = 'Unqualified business individual'
            elif fault == 'wrong_form':
                row['gleif']['legal_form'] = '8888'
            elif fault == 'wrong_source':
                row['source_url'] = 'https://not-gleif.invalid/record'
            elif fault == 'entity_status':
                row['gleif']['entity_status'] = 'ISSUED'
            elif fault == 'registration_status':
                row['gleif']['registration_status'] = 'ACTIVE'
            elif fault == 'malformed_time':
                row['retrieved'] = row['gleif']['observed_at'] = '2026-99-99T00:00:00Z'
            elif fault == 'bad_chronology':
                row['gleif']['initial_registration_date'] = '9999-01-01T00:00:00Z'
            elif fault == 'address':
                row['gleif']['legal_address'] = 'Not retained'
            elif fault == 'wrong_version':
                row['gleif']['source_version'] = 'Unqualified'
            with self.subTest(fault=fault), self.assertRaises((ValueError, TypeError)):
                global_lei.build(data)


if __name__ == '__main__':
    unittest.main()
