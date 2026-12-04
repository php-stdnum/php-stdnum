# SPDX-License-Identifier: MIT
"""Measure a fresh production installation of the published 0.1.0 release."""
import argparse
import json
import math
import os
from pathlib import Path
import platform
import shutil
import statistics
import time

from fpm import bounded_response
from release_install import prepare_release
from verification_storage import MIB, Workspace, check_budget, checked_run, digest

HERE = Path(__file__).resolve().parent
SOURCE = HERE.parents[1]
COLD = ('empty', 'autoload', 'direct', 'registry')
SETTINGS = """
$status = opcache_get_status(false);
echo json_encode([
    'version' => PHP_VERSION, 'sapi' => PHP_SAPI, 'int_bytes' => PHP_INT_SIZE,
    'extensions' => get_loaded_extensions(), 'memory_limit' => ini_get('memory_limit'),
    'timezone' => date_default_timezone_get(), 'opcache' => $status['opcache_enabled'] ?? false,
    'jit_active' => $status['jit']['on'] ?? false,
    'directives' => opcache_get_configuration()['directives'],
], JSON_THROW_ON_ERROR);
"""


def php_command(php, enabled, env):
    probe = 'echo json_encode([extension_loaded("Zend OPcache"), extension_loaded("ctype")]);'
    builtin_opcache, builtin_ctype = json.loads(bounded_response([php, '-n', '-r', probe], env)[0])
    cmd = [php, '-n']
    if not builtin_opcache:
        cmd += ['-d', 'zend_extension=opcache']
    if not builtin_ctype:
        cmd += ['-d', 'extension=ctype']
    for setting in ('opcache.enable=1', f'opcache.enable_cli={int(enabled)}', 'opcache.jit=disable',
                    'opcache.jit_buffer_size=0', 'opcache.file_cache=', 'opcache.file_update_protection=0',
                    'memory_limit=96M', 'date.timezone=UTC', 'display_errors=stderr', 'log_errors=0', 'error_reporting=-1'):
        cmd += ['-d', setting]
    observed = json.loads(bounded_response([*cmd, '-r', SETTINGS], env)[0])
    if (observed['opcache'] != enabled or observed['jit_active'] or observed['sapi'] != 'cli'
            or observed['int_bytes'] != 8 or observed['memory_limit'] != '96M'
            or not {'ctype', 'json'} <= set(observed['extensions'])):
        raise RuntimeError('Effective PHP configuration differs from the requested measurement')
    return cmd, observed


def distribution(values):
    ordered = sorted(values)
    if not ordered or any(not math.isfinite(v) or v <= 0 for v in ordered):
        raise ValueError('Missing or invalid timing observation')
    median = statistics.median(ordered)
    summary = {'n': len(values), 'median_ns': median,
               'mad_ns': statistics.median(abs(v - median) for v in ordered)}
    if len(ordered) >= 20:
        summary['p95_ns'] = ordered[math.ceil(0.95 * len(ordered)) - 1]
    return summary


def summarize(rows):
    warm = {}
    first = rows[0]['warm']
    if not first or any(row['warm'].keys() != first.keys() for row in rows):
        raise ValueError('Workloads differ between repetitions')
    for name in sorted(first):
        samples = [row['warm'][name] for row in rows]
        iterations, warmup = samples[0]['iterations'], samples[0]['warmup']
        if min(iterations, warmup) < 1 or any((s['iterations'], s['warmup']) != (iterations, warmup) for s in samples):
            raise ValueError(f'Iteration count changed for {name}')
        warm[name] = dict(iterations=iterations, warmup=warmup, **distribution([s['mean_ns'] for s in samples]))
    cold = {mode: distribution([row['cold_ns'][mode] for row in rows]) for mode in COLD}
    return {'cold': cold, 'warm': warm}


def measure(ws, php, rounds, smoke):
    env = ws.environment()
    autoload = ws.work / 'consumer/vendor/autoload.php'
    setups = {}
    raw = {'off': [], 'on': []}
    summary = {}
    for cache in raw:
        cmd, runtime = php_command(php, cache == 'on', env)
        setups[cache] = cmd
        # A separate PHP process records new files/classes; retaining their names would affect heap and RSS.
        census = [*cmd, HERE / 'release-probe.php', autoload, 'loads']
        loads = json.loads(checked_run(census, ws.work, env, ws.work / f'loads-{cache}.json',
                                       stderr_log=ws.work / f'loads-{cache}.err', reject_stderr=True))
        memory = []
        for i in range(1 if smoke else 3):
            data, _ = bounded_response([*cmd, HERE / 'release-probe.php', autoload, 'memory'], env)
            sample = json.loads(data)
            for metrics in sample.values():
                metrics['peak_used_above_start'] = metrics['peak_used'] - metrics['before_used']
                metrics['peak_reserved_above_start'] = metrics['peak_reserved'] - metrics['before_reserved']
            memory.append(sample)
        summary[cache] = {
            'runtime': runtime, 'memory_repetitions': len(memory),
            'memory_bytes': {stage: {key: statistics.median(r[stage][key] for r in memory)
                                     for key in metrics} for stage, metrics in memory[0].items()},
            'loads_file': f'loads-{cache}.json',
            'added': {stage: {key: len(names) for key, names in census.items()} for stage, census in loads.items()},
        }
        (ws.work / f'memory-{cache}.json').write_text(json.dumps(memory) + '\n')

    for i in range(rounds):
        for cache in (('off', 'on') if i % 2 == 0 else ('on', 'off')):
            check_budget(env, include_workspace=False)
            cmd = setups[cache]
            cold = {}
            for mode in COLD[i % len(COLD):] + COLD[:i % len(COLD)]:
                if mode == 'empty':
                    output, elapsed = bounded_response([*cmd, '-r', ''], env)
                    if output:
                        raise ValueError('Unexpected empty CLI response')
                    cold[mode] = elapsed
                else:
                    output, _ = bounded_response([*cmd, HERE / 'release-probe.php', autoload, mode], env)
                    cold[mode] = json.loads(output)['ns']
            output, _ = bounded_response([*cmd, HERE / 'release-workloads.php', autoload, str(i), str(int(smoke))], env)
            raw[cache].append({'cold_ns': cold, 'warm': json.loads(output)})
    for cache, rows in raw.items():
        summary[cache].update(summarize(rows))
    (ws.work / 'samples.json').write_text(json.dumps(raw) + '\n')
    return summary


def run_release(argv):
    parser = argparse.ArgumentParser(prog='run.py release', description=__doc__)
    parser.add_argument('workspace', type=Path, help='A new directory outside the tooling checkout')
    parser.add_argument('--php', default='php8.4', help='64-bit PHP CLI executable')
    parser.add_argument('--composer', default='composer', help='Composer 2 PHP script or PHAR')
    parser.add_argument('--cpu', type=int, help='Logical Linux CPU (default: first allowed CPU)')
    parser.add_argument('--smoke', action='store_true', help='Exercise every workload twice with reduced iteration counts')
    args = parser.parse_args(argv)
    php, composer = shutil.which(args.php), shutil.which(args.composer)
    if not php or not composer:
        parser.error('A PHP CLI binary and a Composer executable are required')
    if not hasattr(os, 'sched_getaffinity') or not Path('/proc/self/status').exists():
        parser.error('This benchmark uses Linux CPU affinity and /proc memory counters')
    allowed = os.sched_getaffinity(0)
    cpu = min(allowed) if args.cpu is None else args.cpu
    if cpu not in allowed:
        parser.error(f'CPU {cpu} unavailable. Allowed CPUs: {sorted(allowed)}')
    available_kib = next(int(line.split()[1]) for line in Path('/proc/meminfo').read_text().splitlines()
                         if line.startswith('MemAvailable:'))
    if available_kib < 1024**2:
        parser.error('At least 1 GiB of available memory is required')
    os.sched_setaffinity(0, {cpu})
    ws = Workspace(SOURCE, args.workspace, root=os.getenv('STDNUM_VERIFY_ROOT', args.workspace),
                   max_work_bytes=256*MIB, max_output_bytes=2*MIB)
    try:
        subject = prepare_release(ws, php, composer)
        rounds = 2 if args.smoke else 20
        print(f"Verified {subject['name']} {subject['version']} at {subject['reference']}. "
              f"Measuring {rounds} repetitions per cache setting on CPU {cpu}.", flush=True)
        started = time.time()
        load = os.getloadavg()
        measured = measure(ws, php, rounds, args.smoke)
        cpuinfo = Path('/proc/cpuinfo').read_text().splitlines()
        cpu_model = next((line.partition(':')[2].strip() for line in cpuinfo if line.startswith('model name')), None)
        summary = {'subject': subject, 'smoke': args.smoke, 'cpu': cpu, 'cpu_model': cpu_model,
                   'os': platform.freedesktop_os_release().get('PRETTY_NAME'), 'kernel': platform.release(),
                   'arch': platform.machine(), 'php_binary_sha256': digest(php), 'started_unix': started,
                   'load_start': load, 'load_end': os.getloadavg(), 'cache': measured}
        target = ws.work / 'summary.json'
        target.write_text(json.dumps(summary, indent=2) + '\n')
        ws.complete_external({'summary_sha256': digest(target)}, ws.work / 'consumer/composer.lock')
        print(f"Wrote {len(measured['on']['warm'])} warm workloads, first-use times, memory and footprint to {target}")
        if not args.smoke:
            print('Warm medians (µs per call, CLI OPcache enabled)')
            for name in ('isbn13.isValid.compact', 'de-vat.isValid.prefixed', 'iban-ro.isValid.compact',
                         'ro-cnp.isValid.compact', 'detect.de.country', 'detect.de.everything'):
                print(f"{name:28} {measured['on']['warm'][name]['median_ns'] / 1000:8.2f}")
    finally:
        ws.close()
