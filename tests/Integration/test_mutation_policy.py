#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate full measurement, substantive closure, and immutable evidence."""
import copy
import hashlib
from pathlib import Path
import tempfile
import unittest

from mutation_policy import POLICY, compact_observation, file_measurement, identity, measurement, review_scope


class PolicyTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        self.reasons = ['survived', 'active_error', 'warning_or_diagnostic', 'timeout', 'uncertain', 'uncovered']
        outcomes = {f'{i:016x}':{'category':cat,'receipt_sha256':f'{i:064x}'} for i,cat in enumerate(self.reasons)}
        self.plan = {'binding':{'source_sha256':'a'*64}, 'population':[[mid] for mid in outcomes], 'completed':outcomes}
        self.evidence = {'analysis.txt':b'Control: measured behavior and contract analysis for each observed input.',
                         'verification.txt':b'Control: independently verified the candidate correction on both arms.'}
        for name,content in self.evidence.items():
            (self.root/name).write_bytes(content)
        self.review = {'schema':POLICY,'binding_sha256':identity(self.plan['binding']),'population_sha256':identity(self.plan['population']),
                       'evidence':{name:hashlib.sha256(data).hexdigest() for name,data in self.evidence.items()},'non_kills':{}}
        for mid,outcome in outcomes.items():
            row=outcome|{'contract':'fixture operation','analysis':outcome['category']+' under the verified fixture bounds',
                         'disposition':'justified','evidence':['analysis.txt']}
            self.review['non_kills'][mid]=row
        self.first=next(iter(outcomes))
        self.review['non_kills'][self.first].update(disposition='repaired_verified',
            verification={'source_sha256':'a'*64,'check':'independent fixture regression','evidence':['verification.txt']})

    def test_zero_score_can_close_only_with_all_actual_dispositions(self):
        counts={cat:1 for cat in self.reasons}
        self.assertEqual(measurement(counts),{'total':6,'killed':0,'score_percent':0,'measurement_complete':True})
        out=review_scope(self.plan,self.review,self.root)
        self.assertEqual((out['status'],out['reviewed'],out['outstanding']),('QUALIFIED',6,[]))
        self.assertEqual(review_scope(self.plan)['status'],'REVIEW_REQUIRED')

    def test_open_or_unexplained_observations_stay_open_at_any_percentage(self):
        for i in range(6,606):
            mid=f'{i:016x}';self.plan['population'].append([mid]);self.plan['completed'][mid]={'category':'killed','receipt_sha256':f'{i:064x}'}
        self.review['population_sha256']=identity(self.plan['population'])
        for status in ('relevant_open','unexplained',None):
            review=copy.deepcopy(self.review);mid=list(review['non_kills'])[1]
            if status:review['non_kills'][mid]['disposition']=status
            else:del review['non_kills'][mid]
            out=review_scope(self.plan,review,self.root)
            self.assertEqual((out['status'],out['outstanding']),('REVIEW_REQUIRED',[mid]))

    def test_empty_file_and_empty_inventory_are_distinct(self):
        self.assertEqual(file_measurement({}), {'total':0,'killed':0,'measurement_complete':True,'score_percent':None,'status':'NO_ELIGIBLE_MUTANTS'})
        self.assertFalse(measurement({})['measurement_complete'])

    def test_compact_evidence_carries_actual_source_change_and_typed_diagnostic(self):
        old='a'*5000+'rejected';new='a'*5000+'accepted'
        text=b'... incidental progress ...\nPHP Warning: Invalid fixture input at tests/Control.php:19\n'
        (self.root/'stderr.log').write_bytes(text)
        item={'id':self.first,'original_sha256':'a'*64,'modified_sha256':'b'*64,'start_line':7,'end_line':7,
              'diff':'  <fg=red>-'+old+'</>\n  <fg=green>+'+new+'</>','stderr_bytes':len(text),
              'duration':3,'timeout':4,'exit_code':2,'term_signal':None,'selected_filters':['observed test']}
        context=compact_observation(item,self.root,{'diagnostics':{'count':1,'first':['fixture warning']}})
        self.assertEqual(context['first_changed_offset'],5000)
        self.assertIn('rejected',context['removed_excerpt']);self.assertIn('accepted',context['added_excerpt'])
        self.assertEqual(context['process']['timeout'],4);self.assertEqual(context['diagnostic_count'],1)
        self.assertIn('tests/Control.php:19',context['streams']['stderr']['selected_lines'][0])
        self.assertLess(len(str(context)),2300)
        with self.assertRaises(ValueError):compact_observation(item|{'stderr_bytes':1},self.root,{})

    def test_all_killed_measurement_and_empty_review_are_distinct(self):
        plan=copy.deepcopy(self.plan)
        for item in plan['completed'].values():
            item['category']='killed'
        self.assertEqual(review_scope(plan)['status'],'MEASURED')
        review=self.review|{'non_kills':{},'evidence':{}}
        self.assertEqual(review_scope(plan,review,self.root)['status'],'QUALIFIED')

    def test_incomplete_or_substituted_evidence_cannot_close(self):
        for key,value in [('category','killed'),('receipt_sha256','0'*63+'f'),('analysis',''),
                          ('disposition','waived'),('evidence',[])]:
            review=copy.deepcopy(self.review);review['non_kills'][self.first][key]=value
            with self.subTest(key=key),self.assertRaises(ValueError):review_scope(self.plan,review,self.root)
        review=copy.deepcopy(self.review);review['non_kills'][self.first]['verification']['source_sha256']='b'*64
        with self.assertRaises(ValueError):review_scope(self.plan,review,self.root)
        for category in ('incomplete','invalidated'):
            self.assertIsNone(measurement({'killed':99,category:1})['score_percent'])
            plan=copy.deepcopy(self.plan);plan['completed'][self.first]['category']=category
            with self.assertRaises(ValueError):review_scope(plan)
        for key in ('binding_sha256','population_sha256'):
            with self.assertRaises(ValueError):review_scope(self.plan,self.review|{key:'f'*64},self.root)
        (self.root/'analysis.txt').write_text('Substituted content')
        with self.assertRaises(ValueError):review_scope(self.plan,self.review,self.root)


if __name__=='__main__':
    unittest.main()
