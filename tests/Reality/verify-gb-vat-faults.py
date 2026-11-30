#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove the committed public HMRC VAT evidence tests discriminate physical builder faults.

Run: python3 tests/Reality/verify-gb-vat-faults.py --out /outside/repo/evidence
Each fault is applied/read back in a disposable physical tree, must produce real
unittest assertion failures and zero errors, then restores exact source bytes and
passes the unchanged behavioral tests. No network or production tree mutation.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

FAULTS = {'captured-vat-identity': ("require(row['vat_number'] == number and row['registered_name'] == name, 'Fixed HMRC VAT/holder identity required')", 'pass  # deliberate VAT identity fault'), 'corporate-identity-form': ("require(row['company_number'] == company and row['company_name'] == company_name and row['company_type'] == form, 'Fixed Companies House identity/form required')", 'pass  # deliberate corporate identity fault'), 'strict-positive-status': ("require(row['result_url'] == RESULT and row['result_heading'] == 'Valid UK VAT number' and type(row['http_status']) is int and row['http_status'] == 200, 'Strict public HMRC positive observation required')", 'pass  # deliberate positive status fault'), 'personal-field-retention': ('set(row) == ROW_KEYS', 'ROW_KEYS <= set(row)'), 'omitted-corporate-observation': ('len(rows) == len(APPROVED)', 'len(rows) <= len(APPROVED) + 1'), 'official-source-correspondence': ("require(row['publisher_url'] == publisher and row['company_url'] == company_url(company), 'Corporate source correspondence required')", 'pass  # deliberate source correspondence fault'), 'missing-reuse-attribution': ("require(all(capture.get(key) == value for key, value in source().items()), 'Qualified source identity, reuse and attribution required')", 'pass  # deliberate reuse attribution fault'), 'bad-digest': ("require(isinstance(row[key], str) and re.fullmatch('[0-9a-f]{64}', row[key]), 'Actual response digest required')", 'pass  # deliberate digest fault'), 'missing-utc': ("        timestamp(row['company_retrieved'])", '        pass  # deliberate UTC fault'), 'wrong-returned-positive-heading': ("require(row['result_heading'] == 'Valid UK VAT number', 'Strict public positive result required')", 'pass  # deliberate returned status fault'), 'wrong-returned-vat-holder': ("require(row['vat_number'] == number and row['registered_name'] == name, 'Exact returned VAT/holder correspondence required')", 'pass  # deliberate returned identity fault'), 'duplicate-source-field': ("require(len(matches) == 1, 'Exactly one identified source field required')", "require(len(matches) >= 1, 'Fault allows duplicated fields')")}


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def run(tree, log):
    result = subprocess.run(['python3', str(tree / 'builders/test_gb_vat.py')], capture_output=True, text=True)
    output = result.stdout + result.stderr
    log.write_text(output)
    require(re.search(r'Ran 11 tests\b', output) is not None, 'Actual complete positive test population required')
    return result.returncode, output


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', type=Path, required=True)
    args = parser.parse_args()
    args.out.mkdir(parents=True, exist_ok=False)
    source = Path(__file__).resolve().parent
    receipts = []
    with tempfile.TemporaryDirectory(prefix='gb-vat-evidence-faults-') as temporary:
        tree = Path(temporary) / 'Reality'
        (tree / 'builders/captures').mkdir(parents=True)
        (tree / 'corpora').mkdir()
        paths = ['builders/gb_vat.py', 'builders/test_gb_vat.py', 'builders/captures/gb-vat-hmrc.json', 'corpora/gb-vat-issued.json']
        for path in paths:
            shutil.copy2(source / path, tree / path)
        builder = tree / 'builders/gb_vat.py'
        original = builder.read_bytes()
        before = {path: hashlib.sha256((tree / path).read_bytes()).hexdigest() for path in paths}
        status, output = run(tree, args.out / 'control-before.log')
        require(status == 0 and '\nOK\n' in output, 'Initial GREEN required')
        for label, (old, new) in FAULTS.items():
            text = original.decode()
            require(text.count(old) == 1 and old != new, 'Unique meaningful physical fault target required')
            modified = text.replace(old, new).encode()
            builder.write_bytes(modified)
            require(builder.read_bytes() == modified and modified != original, 'Fault bytes must be applied/read back')
            # Timestamp-based Python bytecode reuse must not hide an applied fault.
            cache = builder.parent / '__pycache__'
            if cache.exists():
                shutil.rmtree(cache)
            try:
                status, output = run(tree, args.out / (label + '-red.log'))
                failed = re.search(r'FAILED \(failures=([0-9]+)\)', output)
                require(status == 1 and failed is not None and int(failed[1]) > 0,
                        'Positive assertion failure, zero errors and exit1 required for ' + label)
                receipts.append({'fault': label, 'applied_sha256': hashlib.sha256(modified).hexdigest(),
                                 'tests': 11, 'failures': int(failed[1]), 'errors': 0, 'red_exit': status})
            finally:
                builder.write_bytes(original)
                if cache.exists():
                    shutil.rmtree(cache)
                require(builder.read_bytes() == original, 'Restore exact bytes')
            status, output = run(tree, args.out / (label + '-restored-green.log'))
            require(status == 0 and '\nOK\n' in output, 'Restored GREEN required')
            receipts[-1]['restored_green'] = True
        after = {path: hashlib.sha256((tree / path).read_bytes()).hexdigest() for path in paths}
        require(before == after, 'All copied inputs restored exactly')
    result = {'faults': receipts, 'source_sha256': before, 'originals_equal_restored': True, 'network_calls': 0}
    (args.out / 'summary.json').write_text(json.dumps(result, indent=2) + '\n')
    print(str(len(receipts)) + ' physical public HMRC VAT evidence faults: positive assertion RED, zero errors, exact-restored GREEN')


if __name__ == '__main__':
    main()
