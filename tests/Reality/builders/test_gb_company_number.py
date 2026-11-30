#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Offline qualification of the bounded Companies House acquisition/replay tool."""
import copy
import json
from pathlib import Path
import unittest

import gb_company_number as company


class CompanyNumberBuilderTest(unittest.TestCase):
    def setUp(self):
        self.capture = json.loads((Path(__file__).parent / 'captures/gb-company-number-ch.json').read_bytes())

    def rendered(self):
        number, name, form = company.APPROVED[0]
        return ('<h1>' + name + '</h1><p id="company-number">Company number<strong>' + number
                + '</strong></p><span id="company-type-value">' + form + '</span>')

    def test_reproduces_complete_corpus_bytes(self):
        corpus = company.build(self.capture)
        expected = (Path(__file__).parent.parent / 'corpora/gb-company-number-issued.json').read_bytes()
        self.assertEqual(company.encoded(corpus), expected)
        self.assertEqual(len(corpus['values']), 12)
        self.assertEqual(len(corpus['observations']), 12)
        self.assertEqual(corpus['identifier'], 'Stdnum\\GB\\CompanyNumber')
        self.assertEqual(corpus['country'], 'GB')

    def test_reads_exact_labelled_registration_fields(self):
        row = company.project_html(self.rendered(), company.APPROVED[0])
        self.assertEqual(row, {'company_number': '00445790', 'name': 'TESCO PLC', 'company_type': 'Public limited Company'})

    def test_refuses_changed_returned_number_name_or_category(self):
        for old, new in [('00445790', '00445791'), ('TESCO PLC', 'Other corporation'), ('Public limited Company', 'Individual')]:
            with self.subTest(old=old), self.assertRaises(ValueError):
                company.project_html(self.rendered().replace(old, new), company.APPROVED[0])

    def test_refuses_each_missing_label(self):
        for old, new in [('company-number', 'other-number'), ('company-type-value', 'other-type'), ('<h1>', '<h2>')]:
            with self.subTest(label=old), self.assertRaises(ValueError):
                company.project_html(self.rendered().replace(old, new), company.APPROVED[0])

    def test_refuses_duplicate_labelled_fields(self):
        for duplicate in ['<h1>TESCO PLC</h1>', '<p id="company-number">Company number<strong>00445790</strong></p>', '<span id="company-type-value">Public limited Company</span>']:
            with self.subTest(field=duplicate), self.assertRaises(ValueError):
                company.project_html(self.rendered() + duplicate, company.APPROVED[0])

    def test_refuses_missing_duplicate_or_reordered_records(self):
        for records in [[], self.capture['records'][:-1], self.capture['records'] + [self.capture['records'][0]], list(reversed(self.capture['records']))]:
            capture = copy.deepcopy(self.capture)
            capture['records'] = records
            with self.subTest(count=len(records)), self.assertRaises(ValueError):
                company.build(capture)

    def test_refuses_each_missing_captured_field(self):
        for key in company.ROW_KEYS:
            capture = copy.deepcopy(self.capture)
            del capture['records'][0][key]
            with self.subTest(field=key), self.assertRaises(ValueError):
                company.build(capture)

    def test_refuses_added_personal_or_raw_fields(self):
        for key in ['officers', 'address', 'date_of_birth', 'raw_html']:
            capture = copy.deepcopy(self.capture)
            capture['records'][0][key] = 'must not be retained'
            with self.subTest(field=key), self.assertRaises(ValueError):
                company.build(capture)

    def test_refuses_changed_fixed_identity_and_category(self):
        for key, value in [('company_number', '445790'), ('name', 'Other corporation'), ('company_type', 'Individual')]:
            capture = copy.deepcopy(self.capture)
            capture['records'][0][key] = value
            with self.subTest(field=key), self.assertRaises(ValueError):
                company.build(capture)

    def test_refuses_wrong_issuer_and_expanded_capture(self):
        for key, value in [('authority', 'Foreign register'), ('raw_html', 'must not be retained')]:
            capture = copy.deepcopy(self.capture)
            capture[key] = value
            with self.subTest(field=key), self.assertRaises(ValueError):
                company.build(capture)

    def test_refuses_unapproved_queries_and_replaced_sources(self):
        with self.assertRaises(ValueError):
            company.source_url('00007312')
        for url in ['https://example.invalid/company/00445790', company.source_url(company.APPROVED[1][0]), company.source_url(company.APPROVED[0][0]) + '/officers']:
            capture = copy.deepcopy(self.capture)
            capture['records'][0]['source_url'] = url
            with self.subTest(url=url), self.assertRaises(ValueError):
                company.build(capture)

    def test_refuses_bad_observation_timestamp_or_digest(self):
        for key, value in [('observed_at', '2026-11-08'), ('observed_at', '2026-02-30T00:00:00Z'), ('observed_at', '2026-11-08T12:00:00+01:00'), ('response_sha256', ''), ('response_sha256', 'x' * 64)]:
            capture = copy.deepcopy(self.capture)
            capture['records'][0][key] = value
            with self.subTest(field=key, value=value), self.assertRaises(ValueError):
                company.build(capture)


if __name__ == '__main__':
    unittest.main()
