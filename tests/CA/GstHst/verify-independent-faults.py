#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate the independent lexical observer using physical source faults.

No Composer vendor or production tests are available in the disposable copy.
Every fault must reach the observer's positive assertion, then restore exact bytes.
"""
import argparse
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
import subprocess


def require(condition, message):
    if not condition:
        raise AssertionError(message)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--php', default='php8.5')
    args = parser.parse_args()
    repo = Path(__file__).resolve().parents[3]
    out = args.output.resolve()
    require(out != repo and repo not in out.parents, 'Output must be outside the repository')
    out.mkdir(parents=True, exist_ok=False)
    tree = out / 'physical'
    shutil.copytree(repo / 'src', tree / 'src')
    observer = 'tests/CA/GstHst/verify-independent.php'
    (tree / observer).parent.mkdir(parents=True)
    shutil.copyfile(repo / observer, tree / observer)
    require(not (tree / 'vendor').exists(), 'Independent observer must not have Composer vendor')
    module_path = repo / 'tests/CA/GstHst/verify-independent.py'
    spec = importlib.util.spec_from_file_location('gst_hst_independent', module_path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    rows = module.cases()
    raw = (json.dumps(rows, ensure_ascii=False, indent=2) + '\n').encode()
    (out / 'expected.json').write_bytes(raw)
    native = tree / 'src/CA/GstHst.php'
    original = native.read_bytes()
    php = str(Path(shutil.which(args.php) or args.php).resolve())

    def run(label, red=False):
        child = subprocess.run([php, observer], cwd=tree, input=raw, capture_output=True, timeout=60)
        (out / (label + '.stdout')).write_bytes(child.stdout)
        (out / (label + '.stderr')).write_bytes(child.stderr)
        if red:
            require(child.returncode != 0 and not child.stdout
                    and b'Independent GST/HST assertion failed: ' in child.stderr
                    and b'Uncaught RuntimeException:' in child.stderr,
                    label + ': bootstrap or non-assertion failures do not discriminate')
            result = dict(exit=child.returncode, positive_assertion_failures=1, stderr_bytes=len(child.stderr))
        else:
            require(child.returncode == 0 and not child.stderr, label + ': observer failed')
            result = json.loads(child.stdout)
            require(result['rows'] == len(rows) and result['checks'] == 30762,
                    label + ': complete independent population not observed')
            require(result['own_sources']['Stdnum\\CA\\GstHst']['path'] == str(native),
                    label + ': observer is not executing physical fault source')
        return result

    control = run('control')
    assign = b"            $this->value = $parts[1].'RT'.$parts[2];"
    faults = [
        ('wrong-RT-context', br'(?:[rR][tT]| [rR][tT] )', br'(?:[rR][tTpP]| [rR][tTpP] )'),
        ('rejected-RT9999', assign,
         b"            if ($parts[2] === '9999') { throw InvalidGstHstException::invalidFormat($normalized); }\n" + assign),
        ('lost-reference-zeros', assign, b"            $this->value = $parts[1].'RT'.((string) (int) $parts[2]);"),
        ('raw-mask', b'Mask::window(Mask::window($this->value, 1, 8), 11, 3)', b'$this->value'),
        ('accidental-BN-checksum', assign,
         b'            if (! \\Stdnum\\Algorithm\\Luhn::isValid($parts[1])) { throw InvalidGstHstException::invalidFormat($normalized); }\n' + assign),
    ]
    results = []
    for label, before, after in faults:
        require(original.count(before) == 1, label + ': unique physical fault anchor is missing')
        changed = original.replace(before, after, 1)
        require(changed != original, label + ': physical fault is empty')
        try:
            native.write_bytes(changed)
            require(native.read_bytes() == changed, label + ': applied bytes not read back')
            require(subprocess.run([php, '-l', str(native)], capture_output=True).returncode == 0,
                    label + ': syntax errors cannot qualify')
            red = run(label + '-red', red=True)
        finally:
            native.write_bytes(original)
        require(native.read_bytes() == original, label + ': restoration is not byte-exact')
        green = run(label + '-restored')
        results.append(dict(fault=label, original_sha256=hashlib.sha256(original).hexdigest(),
                            applied_sha256=hashlib.sha256(changed).hexdigest(), applied_readback=True,
                            restored_exactly=True, red=red, restored=green))
        print(label, 'independent positive assertion RED; exact-restored GREEN', flush=True)
    (out / 'results.json').write_text(json.dumps(dict(php=php, control=control,
                                                   expected_sha256=hashlib.sha256(raw).hexdigest(),
                                                   faults=results), indent=2) + '\n')


if __name__ == '__main__':
    main()
