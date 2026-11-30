# SPDX-License-Identifier: MIT
"""Account conservative measurements and substantively reviewed terminal observations."""
from collections import Counter
import hashlib
import json
import os
import re
from pathlib import Path

POLICY = 'complete-evidence-review-v1'
ZERO = {'survived', 'active_error', 'warning_or_diagnostic', 'timeout', 'uncertain', 'uncovered'}
CATEGORIES = ZERO | {'killed', 'incomplete', 'invalidated'}


def require(value, message):
    if not value:
        raise ValueError(message)


def identity(value):
    data = json.dumps(value, sort_keys=True, ensure_ascii=False, separators=(',', ':'), allow_nan=False).encode()
    return hashlib.sha256(data).hexdigest()


def measurement(counts):
    require(set(counts) <= CATEGORIES and all(type(n) is int and n >= 0 for n in counts.values()),
            'Invalid mutation observation categories or counts')
    total = sum(counts.values())
    killed = counts.get('killed', 0)
    complete = total > 0 and not (counts.get('incomplete') or counts.get('invalidated'))
    return {'total': total, 'killed': killed, 'measurement_complete': complete,
            'score_percent': 100 * killed / total if complete else None}


def file_measurement(counts):
    report = measurement(counts)
    if report['total'] == 0:
        report.update(measurement_complete=True, status='NO_ELIGIBLE_MUTANTS')
    return report


def compact_observation(record, folder, child):
    """Preserve useful failure and render evidence before disposable raw streams are retired."""
    diff = record.get('diff') or ''
    minus, plus = [], []
    for line in diff.splitlines():
        line = re.sub(r'^\s*<fg=(?:red|green)>|</>$', '', line)
        if line.startswith('-'): minus.append(line[1:])
        if line.startswith('+'): plus.append(line[1:])
    old, new = '\n'.join(minus), '\n'.join(plus)
    at = len(os.path.commonprefix((old, new)))
    start = max(0, at - 120)
    outcomes = {}
    for name in ('stdout','stderr'):
        path = folder/(name+'.log')
        raw = path.read_bytes() if path.is_file() else b''
        if len(raw) != record.get(name+'_bytes',0):
            raise ValueError('Incomplete retained '+name+' for '+record['id'])
        clean = re.sub(r'\x1b\[[0-9;]*[A-Za-z]', '', raw.decode('utf-8','replace'))
        matches = [line.strip()[:320] for line in clean.splitlines()
                   if re.search(r'\b(?:FAIL(?:ED)?|Fatal error|Warning|Notice|Deprecated|TypeError|\w+Exception|asserting|timed out)\b|^\s*(?:at (?:src|tests|vendor)/|Tests:|Duration:)',line,re.I)]
        if name=='stderr' and not matches:
            matches = [line.strip()[:320] for line in clean.splitlines() if line.strip()][:3]
        outcomes[name] = {'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest(),'selected_lines':matches[:5]}
    diag = (child or {}).get('diagnostics') or {}
    return {'original_sha256':record['original_sha256'],'modified_sha256':record['modified_sha256'],
            'lines':[record['start_line'],record['end_line']],
            'diff_sha256':hashlib.sha256(diff.encode()).hexdigest(),'diff_chars':len(diff),
            'first_changed_offset':at,'removed_excerpt':old[start:at+240],'added_excerpt':new[start:at+240],
            'selected_filter_count':len(record.get('selected_filters',[])),
            'selected_filter_sha256':identity(record.get('selected_filters',[])),
            'process':{key:record.get(key) for key in ('state','result','exit_code','signaled','term_signal','duration','timeout')},
            'phpunit':(child or {}).get('test_result'),'diagnostic_count':diag.get('count'),
            'diagnostic_excerpt':json.dumps({'first':diag.get('first'),'last_error':(child or {}).get('last_error')},
                                            ensure_ascii=False,separators=(',',':'))[:960],
            'streams':outcomes}


def population_index(coordinates):
    """Group every native ID by its actual generated file and mutator, including assertion kills."""
    groups = {}
    for mid, path, mutator, *_ in sorted(coordinates):
        groups.setdefault(path, {}).setdefault(mutator, []).append(mid)
    return groups


def project_measurement(source, rows, selected_files=()):
    """Retain compact, addressable per-file measurements and original non-kill receipt identities."""
    counts = {p:Counter() for p in selected_files}
    non_kills = {}
    coordinates = []
    seen = set()
    for row in rows:
        mid, category = row['id'], row['category']
        require(mid not in seen and category in ZERO | {'killed'}, 'Duplicate or incomplete measurement')
        seen.add(mid)
        path = str(Path(row['file']).relative_to(source))
        counts.setdefault(path, Counter())[category] += 1
        coordinates.append([mid, path, row['mutator'], row['original_sha256'], row['modified_sha256'], row['start_line'], row['end_line']])
        if category != 'killed':
            non_kills[mid] = {'file': path, 'mutator': row['mutator'], 'category': category, 'receipt_sha256': row['receipt_sha256'],
                              'observation':row['measurement_evidence']}
    require(bool(seen), 'Empty native mutation inventory')
    return {'per_file': counts, 'non_kills': non_kills, 'population_sha256': identity(sorted(coordinates)),
            'native_ids': population_index(coordinates)}


def review_scope(plan, review=None, evidence_root=None):
    """Apply an explicit human analysis to a verified, closed native certificate chain."""
    population = {row[0]: row for row in plan['population']}
    completed = plan['completed']
    require(len(population) == len(plan['population']) > 0 and set(population) == set(completed),
            'All eligible mutants require distinct completed observations')
    require(all(r['category'] in ZERO | {'killed'} for r in completed.values()), 'Incomplete observation in review')
    failures = {mid: r for mid, r in completed.items() if r['category'] != 'killed'}
    source = identity(plan['binding'])
    pool = identity(plan['population'])
    return review_non_kills(failures,source,pool,plan['binding']['source_sha256'],review,evidence_root)


def review_non_kills(failures, source, pool, production, review=None, evidence_root=None):
    """Evaluate human dispositions only after the caller verifies a complete measurement."""
    rows = {}
    if review is not None:
        require(review['schema'] == POLICY and review['binding_sha256'] == source and review['population_sha256'] == pool,
                'Review belongs to a different source, population or runtime')
        rows = review['non_kills']
        require(isinstance(rows, dict) and rows.keys() <= failures.keys(), 'Review includes a foreign observation')
        evidence = review['evidence']
        require(isinstance(evidence, dict), 'Missing review evidence index')
        used = set()
        for mid, row in rows.items():
            terminal = failures[mid]
            require(row['category'] == terminal['category'] and row['receipt_sha256'] == terminal['receipt_sha256']
                    and row['disposition'] in {'justified', 'repaired_verified', 'relevant_open', 'unexplained'}
                    and all(isinstance(row.get(k), str) and row[k].strip() for k in ('contract', 'analysis')),
                    'Unbound observation, missing contract or missing causal explanation: ' + mid)
            refs = row['evidence']
            require(isinstance(refs, list) and refs and all(isinstance(k,str) and k in evidence for k in refs),
                    'Each reviewed observation needs traceable evidence: ' + mid)
            used.update(refs)
            if row['disposition'] == 'repaired_verified':
                verification = row['verification']
                require(verification['source_sha256'] == production
                        and isinstance(verification['check'],str) and verification['check'].strip()
                        and isinstance(verification['evidence'],list) and verification['evidence']
                        and all(isinstance(k,str) and k in evidence for k in verification['evidence']),
                        'Missing verification of the repair against the measured candidate: ' + mid)
                used.update(verification['evidence'])
        require(used == set(evidence),'Unused or omitted review evidence')
        root = Path(evidence_root).resolve(strict=True)
        for name in used:
            path = root / name
            require(not Path(name).is_absolute() and path.is_relative_to(root) and path == path.resolve(strict=True)
                    and path.is_file(), 'Foreign or indirect review evidence: ' + name)
            with path.open('rb') as f:
                require(hashlib.file_digest(f,'sha256').hexdigest() == evidence[name], 'Changed review evidence: ' + name)
    outstanding = sorted(mid for mid in failures if mid not in rows or rows[mid]['disposition'] in {'relevant_open','unexplained'})
    status = 'REVIEW_REQUIRED' if outstanding else 'MEASURED' if review is None else 'QUALIFIED'
    return {'policy': POLICY, 'policy_sha256':hashlib.sha256(Path(__file__).read_bytes()).hexdigest(),
            'binding_sha256': source, 'population_sha256': pool, 'status': status,
            'review_sha256': identity(review) if review is not None else None,
            'non_kills': len(failures), 'reviewed': len(rows), 'outstanding': outstanding,
            'dispositions': dict(Counter(r['disposition'] for r in rows.values()))}
