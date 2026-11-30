#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Offline tests of a fixed public HMRC corporate evidence projection."""
import copy
import html
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

HERE = Path(__file__).parent


class HmrcVatBuilderTest(unittest.TestCase):
    def setUp(self):
        path = HERE / 'gb_vat.py'
        self.assertTrue(path.is_file(), 'The qualified offline builder must exist')
        spec = importlib.util.spec_from_file_location('gb_vat', path)
        self.builder = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(self.builder)
        self.capture = json.loads((HERE / 'captures/gb-vat-hmrc.json').read_text())

    def rendered(self):
        row = self.capture['observations'][0]
        return ('<h1>Valid UK VAT number</h1><b class="bold">' + row['vat_number']
                + '</b><h3 class="govuk-heading-s">Registered business name</h3><p>'
                + html.escape(row['registered_name']) + '</p><h3>Registered business address</h3>'
                + '<p>discarded address</p><p>' + row['checked_at_display'] + '</p>')

    def test_rebuilds_three_dated_corporate_values_and_evidence(self):
        result = self.builder.build(self.capture)
        self.assertEqual(result['values'], ['GB220430231', 'GB232457280', 'GB243170002'])
        self.assertEqual(list(result['evidence']), result['values'])
        self.assertEqual(result['evidence']['GB243170002']['hmrc']['registered_name'], 'ROYAL MAIL GROUP LTD')
        self.assertEqual(result['evidence']['GB243170002']['hmrc']['company_name'], 'ROYAL MAIL GROUP LIMITED')
        self.assertTrue(all(r['hmrc']['valid'] is True for r in result['evidence'].values()))

    def test_public_result_projects_only_needed_fields(self):
        row = self.builder.project_hmrc_html(self.rendered(), self.builder.APPROVED[0])
        self.assertEqual(row['vat_number'], '220430231')
        self.assertEqual(row['registered_name'], 'TESCO PLC')
        self.assertEqual(row['result_heading'], 'Valid UK VAT number')
        self.assertNotIn('address', json.dumps(row))

    def test_refuses_missing_duplicate_wrong_heading_or_number_fields(self):
        for old, new in [('Valid UK VAT number', 'No UK VAT number found'), ('220430231', '232457280'),
                         ('Registered business name', 'Unrelated heading'), ('TESCO PLC', 'Synthetic Person')]:
            with self.subTest(old=old), self.assertRaises(ValueError):
                self.builder.project_hmrc_html(self.rendered().replace(old, new), self.builder.APPROVED[0])
        with self.assertRaises(ValueError):
            self.builder.project_hmrc_html(self.rendered() + '<h1>Valid UK VAT number</h1>', self.builder.APPROVED[0])

    def test_refuses_changed_returned_identity_status_or_form(self):
        for key, value in [('vat_number', '232457280'), ('registered_name', 'Other PLC'),
                           ('result_heading', 'Unknown'), ('http_status', 500), ('company_type', 'Sole trader'),
                           ('company_name', 'Other PLC'), ('company_number', '00233462')]:
            changed = copy.deepcopy(self.capture)
            changed['observations'][0][key] = value
            with self.subTest(key=key), self.assertRaises(ValueError):
                self.builder.build(changed)

    def test_refuses_missing_unneeded_or_mixed_fields(self):
        for key in self.builder.ROW_KEYS:
            changed = copy.deepcopy(self.capture)
            del changed['observations'][0][key]
            with self.subTest(key=key), self.assertRaises(ValueError):
                self.builder.build(changed)
        for key in ['address', 'vies', 'api_token']:
            changed = copy.deepcopy(self.capture)
            changed['observations'][0][key] = 'must not be retained'
            with self.subTest(extra=key), self.assertRaises(ValueError):
                self.builder.build(changed)

    def test_refuses_empty_truncated_duplicate_reordered_or_extra_corporate_set(self):
        records = self.capture['observations']
        for value in [[], records[:2], records[::-1], [records[0]] * 3, records + [records[0]]]:
            changed = copy.deepcopy(self.capture)
            changed['observations'] = value
            with self.subTest(size=len(value)), self.assertRaises(ValueError):
                self.builder.build(changed)

    def test_refuses_unqualified_source_attribution_or_reuse(self):
        for key in self.builder.SOURCE_KEYS:
            changed = copy.deepcopy(self.capture)
            del changed[key]
            with self.subTest(missing=key), self.assertRaises(ValueError):
                self.builder.build(changed)
            changed = copy.deepcopy(self.capture)
            changed[key] = 'Unqualified'
            with self.subTest(changed=key), self.assertRaises(ValueError):
                self.builder.build(changed)
        changed = copy.deepcopy(self.capture)
        changed['licence'] = 'MIT'
        with self.assertRaises(ValueError):
            self.builder.build(changed)

    def test_refuses_bad_or_missing_actual_utc_times_and_digests(self):
        for key, value in [('retrieved', ''), ('retrieved', '2026-02-30T00:00:00Z'),
                           ('retrieved', '2026-11-08T15:01:34+02:00'), ('company_retrieved', 'not UTC'),
                           ('response_sha256', ''), ('company_response_sha256', 'x' * 64),
                           ('checked_at_display', ''), ('checked_at_display', 'Search completed on 30 February 2026 at 2:58pm (GMT).')]:
            changed = copy.deepcopy(self.capture)
            changed['observations'][0][key] = value
            with self.subTest(key=key, value=value), self.assertRaises(ValueError):
                self.builder.build(changed)

    def test_refuses_nonofficial_result_company_url_or_unapproved_discovery(self):
        for key, value in [('result_url', 'https://example.invalid/known'),
                           ('company_url', self.capture['observations'][1]['company_url']),
                           ('publisher_url', 'https://example.invalid')]:
            changed = copy.deepcopy(self.capture)
            changed['observations'][0][key] = value
            with self.subTest(key=key), self.assertRaises(ValueError):
                self.builder.build(changed)

    def test_failed_builder_does_not_replace_existing_output(self):
        with tempfile.TemporaryDirectory() as directory:
            capture, output = Path(directory) / 'capture.json', Path(directory) / 'corpus.json'
            damaged = copy.deepcopy(self.capture)
            damaged['observations'][0]['result_heading'] = 'Unknown'
            capture.write_text(json.dumps(damaged))
            output.write_bytes(b'preserve previous dated evidence')
            child = subprocess.run([sys.executable, str(HERE / 'gb_vat.py'), '--capture', str(capture), '--output', str(output)], capture_output=True)
            self.assertNotEqual(child.returncode, 0)
            self.assertIn(b'ValueError', child.stderr)
            self.assertEqual(output.read_bytes(), b'preserve previous dated evidence')

    def test_acquisition_refuses_existing_paths_before_network(self):
        with tempfile.TemporaryDirectory() as directory:
            capture, output = Path(directory) / 'capture.json', Path(directory) / 'corpus.json'
            capture.write_bytes(b'preserve existing evidence')
            child = subprocess.run([sys.executable, str(HERE / 'gb_vat.py'), '--acquire', '--capture', str(capture), '--output', str(output)], capture_output=True)
            self.assertNotEqual(child.returncode, 0)
            self.assertIn(b'Preserve existing dated observations', child.stderr)
            self.assertEqual(capture.read_bytes(), b'preserve existing evidence')
            self.assertFalse(output.exists())


if __name__ == '__main__':
    unittest.main()
