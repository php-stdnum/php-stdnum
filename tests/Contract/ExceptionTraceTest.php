<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Contract\InvalidInputs;

/*
 * Package frames redact identifier arguments when PHP renders an exception trace.
 *
 * With zend.exception_ignore_args=0 — the development setting of php.ini, and what
 * an error tracker that records arguments needs — PHP keeps every argument of every
 * frame of an exception's trace, and prints each in an uncaught exception's report.
 * The identifier parameter of every public entry point, and of every function on the
 * way from it to the exception, is marked #[\SensitiveParameter], so PHP keeps a
 * SensitiveParameterValue there instead.
 *
 * Both run in fresh processes, so the setting is the only difference from a
 * default one and this test's own frames are not in the traces it reads.
 */

/** Run a PHP file with exception arguments recorded and printed whole; returns [exit status, output]. */
function exceptionTraceRun(string $file, string ...$args): array
{
    $proc = proc_open(
        [
            PHP_BINARY,
            '-d', 'zend.exception_ignore_args=0',
            // Print string arguments whole: php.ini-production sets 0, which shows every
            // string argument as '...' and would hide a leak rather than prevent it.
            '-d', 'zend.exception_string_param_max_len=1000000',
            '-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'html_errors=0',
            $file, ...$args,
        ],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    if (! is_resource($proc)) {
        throw new RuntimeException('could not start a PHP process');
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($proc), $out.$err];
}

it('keeps the input out of every frame of every exception an entry point throws', function (): void {
    [$status, $out] = exceptionTraceRun(__DIR__.'/trace-probe.php', dirname(__DIR__, 2));
    // A probe that stops early prints its reason, not a report.
    expect($status)->toBe(0, $out);
    $report = json_decode($out, true, 512, JSON_THROW_ON_ERROR);

    expect($report['exception_ignore_args'])->toBe('0')
        // The control: an unmarked argument is in the trace and is found.
        ->and($report['control'])->toBe('7319482650137')
        ->and($report['thrown'])->toBeGreaterThanOrEqual(17_000)
        // Arguments were recorded, and redacted where the input was.
        ->and($report['redacted'])->toBeGreaterThanOrEqual($report['thrown'])
        ->and($report['leaks'])->toBe([]);
});

it('prints no part of the input when an entry point\'s exception goes uncaught', function (string $class): void {
    // The first representative input parse() rejects.
    $now = new DateTimeImmutable(InvalidInputs::NOW, new DateTimeZone('UTC'));
    $wantsNow = in_array('now', array_map(static fn (ReflectionParameter $p): string => $p->getName(), (new ReflectionMethod($class, 'parse'))->getParameters()), true);
    $input = null;
    foreach (InvalidInputs::for($class) as $candidate) {
        if (($wantsNow ? $class::check($candidate, now: $now) : $class::check($candidate)) !== null) {
            $input = $candidate;
            break;
        }
    }
    expect($input)->not->toBeNull();
    $root = dirname(__DIR__, 2);
    // PHP runs a file whatever its extension, so the temporary file itself holds the
    // script and nothing is left behind.
    $script = (string) tempnam(sys_get_temp_dir(), 'stdnum-uncaught-');
    file_put_contents($script, sprintf(
        "<?php\nrequire %s;\n%s::parse(%s, ...%s);\n",
        var_export($root.'/vendor/autoload.php', true),
        '\\'.$class,
        var_export($input, true),
        $wantsNow ? '[\'now\' => new DateTimeImmutable('.var_export(InvalidInputs::NOW, true).', new DateTimeZone(\'UTC\'))]' : '[]',
    ));
    try {
        [$status, $out] = exceptionTraceRun($script);
    } finally {
        @unlink($script);
    }
    // The report names files; the repository path is not the input's.
    $report = str_replace([$root, $script], ['', ''], $out);

    expect($status)->toBe(255)
        ->and($report)->toContain('Uncaught ')
        ->and($report)->toContain('Stack trace:')
        ->and($report)->toContain('Object(SensitiveParameterValue)')
        ->and(InvalidInputs::leak($report, $input))->toBeNull();
})->with(InvalidInputs::sampledClasses());
