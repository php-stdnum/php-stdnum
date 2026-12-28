<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\RealityHttp;

/*
 * Two properties of the transport that the harness reports as evidence, so both
 * have to be true rather than approximately true.
 *
 *   1. `freshness()` is printed by `bin/reality-check` as the proof that a
 *      `--live` run was live. The fetch counter was incremented BEFORE the retry
 *      loop, so a URL that exhausted its budget and returned null — no body, no
 *      answer — still reported as fetched. A run against a register that was
 *      down for all of it read "27 fetched, 0 served from cache".
 *
 *   2. `useCache: false` gated only the cache READ; the write was unconditional.
 *      VmiRegister passes `useCache: false` because the Lithuanian taxpayer
 *      register it reads carries twelve-digit codes that may belong to natural
 *      persons — and `bin/reality-check` warns, in those words, that they must
 *      not be committed. The body was written to disk anyway.
 *
 * Offline: the only server contacted is a PHP built-in one bound to loopback,
 * and the unreachable case is a closed loopback port.
 */

/** @return array{0: resource, 1: int, 2: string}|null */
function startLoopbackServer(string $body): ?array
{
    $probe = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($probe === false) {
        return null;
    }

    $name = (string) stream_socket_get_name($probe, false);
    $port = (int) substr($name, (int) strrpos($name, ':') + 1);
    fclose($probe);

    $root = sys_get_temp_dir().'/stdnum-reality-http-'.bin2hex(random_bytes(6));
    mkdir($root, 0o775, true);
    file_put_contents($root.'/body.txt', $body);

    $process = @proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root],
        [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes,
    );

    if (! is_resource($process)) {
        return null;
    }

    for ($attempt = 0; $attempt < 100; $attempt++) {
        // The server is not up yet on the first turns of this loop; a refused
        // connection here is expected, not a warning worth surfacing.
        set_error_handler(static fn (): bool => true);
        $socket = fsockopen('127.0.0.1', $port, $errno, $error, 0.2);
        restore_error_handler();

        if (is_resource($socket)) {
            fclose($socket);

            return [$process, $port, $root];
        }

        usleep(50_000);
    }

    proc_terminate($process);
    proc_close($process);

    return null;
}

it('counts a request as fetched only when the authority actually answered', function (): void {
    $cacheDir = sys_get_temp_dir().'/stdnum-reality-cache-'.bin2hex(random_bytes(6));
    $http = new RealityHttp($cacheDir, minIntervalSeconds: 0.0, timeoutSeconds: 2, attempts: 1);

    // Port 1 on loopback: refused immediately, no DNS, no egress. Whether the
    // sandbox refuses or blocks it, the answer is the same — nothing came back.
    expect($http->get('http://127.0.0.1:1/never'))->toBeNull();

    expect($http->freshness())->toBe('0 fetched, 0 served from cache, 1 unreachable');

    array_map(unlink(...), glob($cacheDir.'/*') ?: []);
    @rmdir($cacheDir);
});

it('leaves no cache folder behind when no answer was stored', function (): void {
    $cacheDir = sys_get_temp_dir().'/stdnum-reality-cache-'.bin2hex(random_bytes(6));
    $http = new RealityHttp($cacheDir, minIntervalSeconds: 0.0, timeoutSeconds: 2, attempts: 1);

    expect($http->get('http://127.0.0.1:1/never'))->toBeNull()
        ->and($cacheDir)->not->toBeDirectory();
});

it('does not write a body to disk when the caller opted out of the cache', function (): void {
    $server = startLoopbackServer('AUTHORITY-BODY');
    if ($server === null) {
        test()->markTestSkipped('GATE DID NOT RUN: could not start a loopback HTTP server.');
    }

    [$process, $port, $root] = $server;
    $cacheDir = sys_get_temp_dir().'/stdnum-reality-cache-'.bin2hex(random_bytes(6));

    try {
        $http = new RealityHttp($cacheDir, minIntervalSeconds: 0.0, timeoutSeconds: 5, attempts: 1);
        $url = sprintf('http://127.0.0.1:%d/body.txt', $port);

        expect($http->get($url, useCache: false))->toBe('AUTHORITY-BODY');
        expect($http->freshness())->toBe('1 fetched, 0 served from cache, 0 unreachable');
        expect(glob($cacheDir.'/*.body') ?: [])->toBe([]);

        expect(fn () => $http->get('http://127.0.0.1:'.$port.'/missing'))->toThrow(UnexpectedValueException::class, 'HTTP 404');
        file_put_contents($root.'/unavailable.php', '<?php http_response_code(503);');
        expect($http->get('http://127.0.0.1:'.$port.'/unavailable.php'))->toBeNull();

        // …and the ordinary caching path still caches, so the opt-out is doing
        // the work rather than the cache being broken outright.
        expect($http->get($url))->toBe('AUTHORITY-BODY');
        expect(glob($cacheDir.'/*.body') ?: [])->toHaveCount(1);
        expect($http->freshness())->toBe('2 fetched, 0 served from cache, 1 unreachable');

        expect($http->get($url))->toBe('AUTHORITY-BODY');
        expect($http->freshness())->toBe('2 fetched, 1 served from cache, 1 unreachable');
    } finally {
        proc_terminate($process);
        proc_close($process);
        array_map(unlink(...), glob($cacheDir.'/*') ?: []);
        @rmdir($cacheDir);
        array_map(unlink(...), glob($root.'/*') ?: []);
        @rmdir($root);
    }
});
