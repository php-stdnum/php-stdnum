#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Exercise the real file finder, partition and aggregate using disposable files."""
import copy
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest

from mutation_schedule import EXCLUDED, SHARDS, SPLIT, aggregate, definitions, flags, populations
from verification_storage import digest, signature, source_identity

ROOT = Path(__file__).resolve().parents[2]
PHP = shutil.which(os.environ.get('STDNUM_VERIFY_PHP', 'php'))
TOOLING = Path(os.environ.get('STDNUM_MUTATION_TOOLING', ROOT)).resolve()


class MutationScheduleTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        self.schedule = self.root / SHARDS
        self.schedule.parent.mkdir(parents=True)
        shutil.copyfile(ROOT / 'composer.json', self.root / 'composer.json')
        self.rows = definitions(ROOT)
        for row in self.rows:
            for name in row['paths']:
                path = self.root / name
                if path.suffix != '.php':
                    path /= 'One.php'
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_text('<?php\n')
        (self.root / EXCLUDED).parent.mkdir(parents=True, exist_ok=True)
        (self.root / EXCLUDED).write_text('<?php\n')
        self.schedule.write_text(json.dumps(self.rows))
        subprocess.run(['git', 'init', '-q'], cwd=self.root, check=True)
        subprocess.run(['git', 'add', '.'], cwd=self.root, check=True)
        subprocess.run(['git', '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
                        'commit', '-qm', 'Synthetic population'], cwd=self.root, check=True)

    def plan(self):
        return populations(self.root, PHP, TOOLING)

    def test_campaign_manifest_refuses_php_without_the_suite_database_driver(self):
        empty_ini = self.root / 'empty.ini'
        empty_ini.touch()
        env = dict(os.environ, PHPRC=str(empty_ini), PHP_INI_SCAN_DIR=str(self.root / 'no-ini'))
        probe = subprocess.check_output([PHP, '-r', 'echo (int) extension_loaded("pdo_sqlite");'], env=env)
        if probe != b'0':
            self.skipTest('This PHP has statically linked PDO SQLite')
        command = [sys.executable, str(ROOT / 'tests/Integration/mutation_schedule.py'),
                   '--source', str(self.root), '--php', PHP, 'check', '--manifest']
        result = subprocess.run(command, env=env, capture_output=True, text=True)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('The mutation suite requires PDO SQLite', result.stderr)
        self.assertEqual(result.stdout, '')

    def test_changed_selections_and_eligibility(self):
        original = self.schedule.read_bytes()
        good = self.plan()
        self.assertNotIn(EXCLUDED, good['eligible'])
        self.assertIn(SPLIT, good['eligible'])
        self.assertEqual(good['core'], good['shards'][7]['files'])
        for label, mutate, reason in [
            ('missing', lambda r: r[3]['paths'].pop(), 'Incomplete'),
            ('duplicate', lambda r: r[4]['paths'].append(r[3]['paths'][0]), 'duplicate'),
            ('repeated selector', lambda r: r[4]['paths'].append(r[4]['paths'][0]), 'Repeated selector'),
            ('nested selector', lambda r: r[7]['paths'].append('src/Support/One.php'), 'Nested selector'),
            ('stale', lambda r: r[4]['paths'].append('src/Gone'), 'Stale'),
            ('exclude', lambda r: r[4].update(ignore=['src/RO']), 'exclusions'),
            ('mutator overlap', lambda r: r[2].update(mutators='--mutator=SetRemoval'), 'Incomplete'),
            ('mutator omission', lambda r: r[2].update(mutators='--except=SetRemoval,LogicalTrueToFalse'), 'Incomplete'),
            ('duplicate ID', lambda r: r[2].update(shard=2), 'shard IDs'),
        ]:
            with self.subTest(label):
                rows = copy.deepcopy(self.rows)
                mutate(rows)
                self.schedule.write_text(json.dumps(rows))
                self.assertNotEqual(self.schedule.read_bytes(), original)
                try:
                    with self.assertRaisesRegex(ValueError, reason):
                        self.plan()
                finally:
                    self.schedule.write_bytes(original)
                self.assertEqual(self.schedule.read_bytes(), original)
                self.assertEqual(self.plan(), good)
        newly_added = self.root / 'src' / 'Unscheduled.php'
        newly_added.write_text('<?php\n')
        try:
            with self.assertRaisesRegex(ValueError, 'Unscheduled.php'):
                self.plan()
        finally:
            newly_added.unlink()
        self.assertFalse(newly_added.exists())
        self.assertEqual(self.plan(), good)
        manifest = self.root / 'composer.json'
        original = manifest.read_bytes()
        manifest.write_bytes(original.replace(EXCLUDED.encode(), b'src/Registry'))
        self.assertNotEqual(manifest.read_bytes(), original)
        try:
            with self.assertRaisesRegex(ValueError, 'exclusion'):
                self.plan()
        finally:
            manifest.write_bytes(original)
        self.assertEqual(self.plan(), good)

    def test_reports(self):
        head = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=self.root, text=True).strip()
        source_hash = signature(source_identity(self.root))
        plan = self.plan()
        partition_hash = signature(plan)
        observations = [{'shard': row['shard'], 'flags': flags(row), 'head': head,
                         'schedule': digest(self.schedule), 'source': source_hash,
                         'partition': partition_hash, 'lock': 'a'*64, 'runtime': 'b'*64,
                         'total': 100, 'killed': 88, 'counts': {'killed': 88, 'timeout': 12}}
                        for row in self.rows]
        sample={'original_sha256':'a'*64,'modified_sha256':'b'*64,'lines':[1,1],'diff_sha256':'c'*64,
                'process':{'state':'finished','result':'timeout','timeout':12},'streams':{}}
        for report, selection in zip(observations, plan['shards']):
            path,mutator = selection['files'][0],selection['mutators'][0]
            report['per_file'] = {file:{} for file in selection['files']}
            report['per_file'][path] = dict(report['counts'])
            report['population_sha256'] = f"{report['shard']:064x}"
            report['native_ids'] = {path:{mutator:[f"{report['shard']*100+n:016x}" for n in range(100)]}}
            report['non_kills'] = {f"{report['shard']*100+n:016x}":{'file':path,'mutator':mutator,'category':'timeout','receipt_sha256':f"{report['shard']*100+n:064x}",'observation':sample}
                                   for n in range(12)}
        descriptor = json.dumps({'schema':'stdnum-pest-occurrences-v1','lane':'2','source_sha256':source_hash,
                                 'basis_sha256':'c'*64,'order_sha256':'d'*64,'population':100,'aliases':{}})
        import hashlib
        observations[1]['occurrence_proof'] = {'authority_text':descriptor,'authority_sha256':hashlib.sha256(descriptor.encode()).hexdigest(),'occurrences':{}}
        # Persist, parse and restore the same wire representation CI exchanges.
        reports = self.root.parent / (self.root.name + '-reports.json')
        self.addCleanup(reports.unlink)
        original = json.dumps(observations).encode()
        reports.write_bytes(original)

        def score():
            return aggregate(self.root, json.loads(reports.read_bytes()), plan, 'a'*64, 'b'*64)

        self.assertTrue(observations[1].get('occurrence_proof'))
        without_proof = copy.deepcopy(observations)
        del without_proof[1]['occurrence_proof']
        reports.write_text(json.dumps(without_proof))
        with self.assertRaisesRegex(ValueError,'occurrence proof'):
            score()
        reports.write_bytes(original)
        good = score()
        self.assertEqual((good['measurement_complete'], good['passed'], good['killed'], good['total']), (True, False, 1144, 1300))
        self.assertEqual(good['qualification']['status'], 'REVIEW_REQUIRED')
        self.assertEqual(good['score_percent'],88)
        def lower_score(reports):
            shard=reports[0];path=next(iter(shard['per_file']))
            shard['total']+=1
            shard['counts']['timeout']+=1
            shard['per_file'][path]['timeout']+=1
            mutator = next(iter(shard['native_ids'][path]))
            shard['native_ids'][path][mutator].append('f'*16)
            shard['non_kills']['f'*16]={'file':path,'category':'timeout','mutator':mutator,'receipt_sha256':'f'*64,'observation':sample}
        lower=copy.deepcopy(observations)
        lower_score(lower)
        pending=aggregate(self.root,lower,plan,'a'*64,'b'*64)
        evidence=self.root.parent/(self.root.name+'-review.txt')
        evidence.write_text('Synthetic review of the timeout in each individually referenced control.')
        self.addCleanup(evidence.unlink)
        zeros={mid:{'category':row['category'],'receipt_sha256':row['receipt_sha256'],'disposition':'justified',
                    'analysis':'Control outcome with a traced bounded timeout','contract':'control operation','evidence':[evidence.name]}
               for shard in lower for mid,row in shard['non_kills'].items()}
        review={key:pending['qualification'][key] for key in ('binding_sha256','population_sha256')}
        review.update(schema=pending['policy'],non_kills=zeros,evidence={evidence.name:digest(evidence)})
        qualified=aggregate(self.root,lower,plan,'a'*64,'b'*64,review,evidence.parent)
        self.assertTrue(qualified['passed'])
        self.assertLess(qualified['score_percent'],88)
        self.assertEqual(qualified['score_percent'],pending['score_percent'])
        def omit_empty_file(reports):
            files=reports[3]['per_file']
            del files[next(p for p,v in files.items() if not v)]
        def duplicate_complementary_kill(reports):
            left=next(iter(reports[1]['native_ids'][SPLIT].values()))
            right=next(iter(reports[2]['native_ids'][SPLIT].values()))
            self.assertNotIn(left[-1],reports[1]['non_kills'])
            self.assertNotIn(right[-1],reports[2]['non_kills'])
            right[-1]=left[-1]
        def wrong_complementary_mutator(reports):
            left=next(iter(reports[1]['native_ids'][SPLIT]))
            groups=reports[2]['native_ids'][SPLIT]
            original=next(iter(groups))
            self.assertNotEqual(left,original)
            groups[left]=groups.pop(original)
        for label, mutate, error in [
            ('missing', lambda r: r.pop(), ValueError),
            ('duplicate', lambda r: r.append(r[0]), ValueError),
            ('diagnostic in place of a sealed shard', lambda r: r.__setitem__(4, {
                'kind': 'mutation-failure-diagnostic', 'shard': 5, 'head': head,
                'native_exit': 255, 'wrapper_exit': 1, 'measurement_complete': None,
            }), KeyError),
            ('missing count', lambda r: r[0].pop('total'), KeyError),
            ('string count', lambda r: r[0].update(killed='88'), ValueError),
            ('negative count', lambda r: r[0]['counts'].update(timeout=-1), ValueError),
            ('inflated kills', lambda r: r[0].update(killed=100), ValueError),
            ('runtime', lambda r: r[0].update(runtime='c'*64), ValueError),
            ('lock', lambda r: r[0].update(lock='c'*64), ValueError),
            ('source', lambda r: r[0].update(source='c'*64), ValueError),
            ('flags', lambda r: r[0]['flags'].append('--ignore=src/RO'), ValueError),
            ('foreign partition across all shards', lambda r: [s.update(partition='c'*64) for s in r], ValueError),
            ('foreign runtime across all shards', lambda r: [s.update(runtime='c'*64) for s in r], ValueError),
            ('foreign lock across all shards', lambda r: [s.update(lock='c'*64) for s in r], ValueError),
            ('partition', lambda r: r[0].update(partition='c'*64), ValueError),
            ('lower score fully measured', lower_score, None),
            ('missing zero receipt', lambda r:r[0]['non_kills'].pop(next(iter(r[0]['non_kills']))), ValueError),
            ('zero-yield eligible file omitted',omit_empty_file, ValueError),
            ('foreign complementary mutator',wrong_complementary_mutator, ValueError),
            ('duplicated kill in complementary shards',duplicate_complementary_kill, ValueError),
            ('incomplete observation',lambda r:r[0]['counts'].update(timeout=11,incomplete=1), ValueError),
        ]:
            with self.subTest(label):
                rows = copy.deepcopy(observations)
                mutate(rows)
                reports.write_text(json.dumps(rows))
                self.assertNotEqual(reports.read_bytes(), original)
                try:
                    if error:
                        with self.assertRaises(error):
                            score()
                    else:
                        self.assertTrue(score()['measurement_complete'])
                        self.assertEqual(score()['score_percent'],100*1144/1301)
                        self.assertFalse(score()['passed'])
                finally:
                    reports.write_bytes(original)
                self.assertEqual(reports.read_bytes(), original)
                self.assertEqual(score(), good)


if __name__ == '__main__':
    unittest.main()
