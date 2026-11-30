# SPDX-License-Identifier: MIT
"""Drive one disposable local PHP-FPM worker; no system pool or web server is used."""
import json
import os
import selectors
from pathlib import Path
import signal
import subprocess
import time

from verification_storage import check_budget, digest


def bounded_response(argv, env):
    """Measure process start through exit and enforce the stream cap while reading."""
    start = time.monotonic_ns()
    deadline = time.monotonic() + 10
    with subprocess.Popen(argv, env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                          start_new_session=True) as child, selectors.DefaultSelector() as streams:
        streams.register(child.stdout, selectors.EVENT_READ)
        streams.register(child.stderr, selectors.EVENT_READ)
        data = bytearray()
        try:
            while streams.get_map():
                remaining = deadline - time.monotonic()
                if remaining <= 0:
                    raise RuntimeError('Request exceeded the 10-second deadline')
                for key, _ in streams.select(remaining):
                    block = os.read(key.fd, 4096)
                    if not block:
                        streams.unregister(key.fd)
                    elif key.fileobj is child.stderr or len(data) + len(block) > 16384:
                        raise RuntimeError('Request emitted stderr or exceeded the 16 KiB response limit')
                    else:
                        data.extend(block)
            if child.wait(timeout=max(0, deadline - time.monotonic())):
                raise RuntimeError('Request process failed')
            return bytes(data), time.monotonic_ns() - start
        finally:
            if child.poll() is None:
                os.killpg(child.pid, signal.SIGKILL)


def sample_cli(ws, binary, script):
    rows = {}
    for enabled in (False, True):
        for i in range(21):
            check_budget(ws.env, include_workspace=False)
            for mode in ['control', 'direct', 'registry', 'iban', 'native', 'provider']:
                env = ws.environment()
                env.update(STDNUM_BENCH_HOST=str(ws.work), STDNUM_BENCH_MODE=mode)
                argv = [binary, '-d', f'opcache.enable_cli={int(enabled)}', '-d', 'opcache.jit=disable',
                        '-d', 'opcache.file_update_protection=0', '-d', 'pcov.enabled=0', '-d', 'memory_limit=256M', script]
                response, elapsed = bounded_response(argv, env)
                r = json.loads(response)
                if r['sapi'] != 'cli' or not r['ok'] or r['opcache'] != enabled:
                    raise RuntimeError('CLI operation or settings changed')
                rows.setdefault(str(int(enabled)) + '/' + mode, []).append([elapsed, r['load_ns'], r['work_ns']])
    return rows


def sample_fpm(ws, binary, script):
    results = []
    socket = ws.work / 'f.sock'
    if len(os.fsencode(socket)) >= 108:
        raise ValueError('Choose a shorter managed workspace for the Unix socket')
    for enabled in (False, True):
        config = ws.work / 'fpm.conf'
        config.write_text(f"""[global]
daemonize = no
error_log = /dev/stderr
[bench]
listen = {socket}
listen.mode = 0600
pm = static
pm.max_children = 1
request_terminate_timeout = 10s
clear_env = yes
env[STDNUM_BENCH_HOST] = {ws.work}
env[TMPDIR] = {ws.work / 'tmp'}
env[TMP] = {ws.work / 'tmp'}
env[TEMP] = {ws.work / 'tmp'}
""")
        args = [binary, '-F', '-y', str(config), '-d', f'opcache.enable={int(enabled)}', '-d', 'opcache.jit=disable',
                '-d', 'opcache.file_update_protection=0', '-d', 'pcov.enabled=0', '-d', 'memory_limit=256M']
        server = subprocess.Popen(args, cwd=ws.work, env=ws.environment(), stdout=subprocess.DEVNULL,
                                  stderr=subprocess.PIPE, start_new_session=True)
        try:
            for _ in range(100):
                if server.poll() is not None:
                    raise RuntimeError(server.stderr.read(16384).decode())
                if socket.is_socket():
                    break
                time.sleep(.05)
            else:
                raise RuntimeError('Private FPM socket unavailable')
            rows, pids = {}, set()
            for i in range(32):
                check_budget(ws.env, include_workspace=False)
                for mode in ['control', 'direct', 'registry', 'iban', 'iban-alt', 'native', 'provider']:
                    env = ws.environment()
                    env.update(SCRIPT_FILENAME=str(script), REQUEST_METHOD='GET', STDNUM_BENCH_MODE=mode)
                    response, elapsed = bounded_response(['cgi-fcgi', '-bind', '-connect', str(socket)], env)
                    r = json.loads(response.split(b'\r\n\r\n', 1)[1])
                    if r['ok'] is not True or r['opcache'] != enabled or r['sapi'] != 'fpm-fcgi':
                        raise RuntimeError('Invalid FPM runtime or operation')
                    pids.add(r['pid'])
                    rows.setdefault(mode, []).append([elapsed, r['load_ns'], r['work_ns'], r['hits']])
            if len(pids) != 1 or (enabled and rows['provider'][-1][-1] <= rows['provider'][1][-1]):
                raise RuntimeError('FPM worker identity or bytecode-cache reuse changed')
            results.append({'php': r['version'], 'binary_sha256': digest(Path(binary)), 'pid': next(iter(pids)),
                            'opcache': enabled, 'samples': rows})
        finally:
            if server.poll() is None:
                os.killpg(server.pid, signal.SIGTERM)
                try:
                    server.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    os.killpg(server.pid, signal.SIGKILL)
                    server.wait()
            server.stderr.close()
    return results
