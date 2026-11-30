#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove focused IČO tests discriminate applied defects in an isolated copy.

Uses the existing bounded Workspace and checked_run instruments. No shared
runtime is mutated. Each applied byte sequence is read back; errors, warnings,
skips, timeouts and incomplete outputs earn no fault credit. Results are raw
ephemeral execution data removed after acceptance and the local commit.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import xml.etree.ElementTree as ET

sys.dont_write_bytecode = True
REPO = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(REPO / 'tests/Integration'))
from verification_storage import Workspace, checked_run, digest, runtime_identity


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default=shutil.which('php8.4') or 'php')
    args = parser.parse_args()
    work = Workspace(REPO, args.out, max_output_bytes=1024 * 1024,
                     max_work_bytes=1024 * 1024 * 1024)
    try:
        work.snapshot()
        tree = work.work / 'package'
        # The development lock is ignored by this library repository and is
        # therefore outside the committed/untracked source snapshot selector.
        shutil.copy2(REPO / 'composer.lock', tree / 'composer.lock')
        # Compatible installed dependencies are reused read-only; package files
        # and autoload metadata are copied, not pointed back to HEAD sources.
        shutil.copytree(REPO / 'vendor', tree / 'vendor', symlinks=False,
                        ignore=shutil.ignore_patterns('.temp', '.pest', '.phpunit.cache'),
                        copy_function=os.link)
        environment = work.environment()
        code = 'require "vendor/autoload.php"; echo (new ReflectionClass(Stdnum\\CZ\\Ico::class))->getFileName();'
        own = checked_run([args.php, '-r', code], tree, environment, work.work / 'autoload.log').strip()
        assert Path(own).resolve() == tree / 'src/CZ/Ico.php', own
        assert digest(tree / 'composer.lock') == digest(REPO / 'composer.lock')
        assert digest(tree / 'vendor/composer/installed.json') == digest(REPO / 'vendor/composer/installed.json')
        sources = {str(p.relative_to(tree)): digest(p)
                   for root in [tree / 'tests/CZ/Ico', tree / 'src/CZ']
                   for p in root.rglob('*') if p.is_file()}

        def run(label, red):
            log = work.work / (label + '.log')
            junit = work.work / (label + '.xml')
            command = [args.php, 'vendor/bin/pest', 'tests/CZ/Ico', '--parallel',
                       '--processes=28', '--log-junit=' + str(junit), '--compact']
            try:
                checked_run(command, tree, environment, log)
            except RuntimeError:
                if not red:
                    raise
            status = json.loads(log.with_suffix(log.suffix + '.status.json').read_text())
            assert not status['resource_failure'] and not status['truncated']
            assert status['output_bytes_seen'] == status['retained_bytes'] == log.stat().st_size
            root = ET.parse(junit).getroot()
            cases = root.findall('.//testcase')
            result = {'tests': len(cases), 'assertions': sum(int(c.get('assertions', 0)) for c in cases),
                      'failures': sum(len(c.findall('failure')) for c in cases),
                      'errors': sum(len(c.findall('error')) for c in cases),
                      'skipped': sum(len(c.findall('skipped')) for c in cases),
                      'warnings': sum(len(c.findall('warning')) for c in cases),
                      'exit': status['exit'], 'output_bytes': status['retained_bytes']}
            assert result['tests'] == 14 and result['assertions'] > 0, result
            assert result['errors'] == result['skipped'] == result['warnings'] == 0, result
            assert (result['exit'] > 0 and result['failures'] > 0) if red else (result['exit'] == result['failures'] == 0), result
            return result

        baseline = run('baseline', False)
        faults = [
            ('weight', 'src/CZ/Internal/IcoChecksum.php', b'[8, 7, 6, 5, 4, 3, 2]', b'[9, 7, 6, 5, 4, 3, 2]'),
            ('addo-substitution', 'src/CZ/Internal/IcoChecksum.php', b'((11 - $remainder) % 10)', b'((11 - $remainder) % 11)'),
            ('universal-historical-rejection', 'src/CZ/Ico.php', b'$this->value = $normalized;',
             b'if (IcoChecksum::digit(substr($normalized, 0, 7)) !== substr($normalized, 7)) { throw InvalidIcoException::invalidFormat($normalized); }\n            $this->value = $normalized;'),
            ('short-padding', 'src/CZ/Ico.php', b'if (strlen($normalized) !== 8)', b'$normalized = str_pad($normalized, 8, "0", STR_PAD_LEFT);\n            if (strlen($normalized) !== 8)'),
            ('leading-zero-loss', 'src/CZ/Ico.php', b'$this->value = $normalized;', b'$this->value = ltrim($normalized, "0");'),
            ('raw-mask', 'src/CZ/Ico.php', b'IcoFormat::Masked => Mask::window($this->value)', b'IcoFormat::Masked => $this->value'),
            ('control-getter', 'src/CZ/Ico.php', b'return substr($this->value, 7);', b'return substr($this->value, 6);'),
            ('faker-zero-domain', 'src/CZ/Internal/IcoFaker.php', b'$rng->nextInt(0, 9)', b'$rng->nextInt(1, 9)'),
            ('faker-extra-global-draw', 'src/CZ/Internal/IcoFaker.php', b"$body = '';", b"mt_rand();\n        $body = '';"),
            ('faker-clock-inspection', 'src/CZ/Ico.php', b'return new static(IcoFaker::build(Fake::rng($seed)));',
             b'if ($now !== null) { $now->format("Y"); }\n        return new static(IcoFaker::build(Fake::rng($seed)));'),
        ]
        results = []
        for label, relative, before, after in faults:
            path = tree / relative
            original = path.read_bytes()
            assert original.count(before) == 1, label
            modified = original.replace(before, after, 1)
            assert modified != original
            try:
                path.write_bytes(modified)
                assert path.read_bytes() == modified
                failed = run(label + '-fault', True)
            finally:
                path.write_bytes(original)
            assert path.read_bytes() == original
            restored = run(label + '-restored', False)
            results.append({'fault': label, 'file': relative,
                            'applied_sha256': hashlib.sha256(modified).hexdigest(),
                            'restored_sha256': hashlib.sha256(original).hexdigest(),
                            'read_back': True, 'exact_restoration': True,
                            'failed': failed, 'restored': restored})
        for relative, expected in sources.items():
            assert digest(tree / relative) == expected, relative
        payload = {'kind': 'cz-ico-focused-applied-faults', 'baseline': baseline,
                   'faults': results, 'source_inputs': sources,
                   'runtime': runtime_identity(args.php, environment),
                   'lock_sha256': digest(tree / 'composer.lock'),
                   'installed_metadata_sha256': digest(tree / 'vendor/composer/installed.json'),
                   'executed_own_source': own, 'passed': True}
        (work.work / 'result.json').write_text(json.dumps(payload, indent=2) + '\n')
        work.complete_external({'kind': payload['kind'], 'faults': len(results),
                                'baseline': baseline, 'passed': True}, tree / 'composer.lock')
        print(json.dumps({'faults': len(results), 'baseline': baseline, 'passed': True}))
    finally:
        work.close()


if __name__ == '__main__':
    main()
