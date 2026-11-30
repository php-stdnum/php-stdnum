<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Run by ExceptionTraceTest in a fresh process with zend.exception_ignore_args=0:
 * every throwing entry point of every registered type, fed the representative
 * invalid inputs, with the exception caught here at the top level — where no frame
 * of this script's own holds the input as an argument — and every argument of
 * every frame of its trace read for a part of the input. Prints one JSON report.
 *
 * usage: php -d zend.exception_ignore_args=0 tests/Contract/trace-probe.php <repo-root>
 */

require $argv[1].'/vendor/autoload.php';

use Stdnum\InvalidNumberException;
use Stdnum\Tests\Contract\InvalidInputs;

$now = new DateTimeImmutable(InvalidInputs::NOW, new DateTimeZone('UTC'));
$report = [
    'exception_ignore_args' => ini_get('zend.exception_ignore_args'),
    'thrown' => 0,
    'frames' => 0,
    'redacted' => 0,
    'leaks' => [],
    'control' => null,
];

/** Every string reachable from a trace argument (arrays are walked, objects are not opened). */
$strings = static function (mixed $arg) use (&$strings): array {
    if (is_string($arg)) {
        return [$arg];
    }
    if (is_array($arg)) {
        $out = [];
        foreach ($arg as $item) {
            $out = [...$out, ...$strings($item)];
        }

        return $out;
    }

    return [];
};

foreach (InvalidInputs::throwingEntryPoints() as [$class, $method]) {
    $wantsNow = false;
    foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
        $wantsNow = $wantsNow || $parameter->getName() === 'now';
    }
    foreach (InvalidInputs::for($class) as $input) {
        try {
            if ($method === '__construct') {
                $wantsNow ? new $class($input, now: $now) : new $class($input);
            } elseif ($method === 'parse') {
                $wantsNow ? $class::parse($input, now: $now) : $class::parse($input);
            } else {
                $wantsNow ? $class::fromNationalNumber($input, now: $now) : $class::fromNationalNumber($input);
            }
        } catch (InvalidNumberException $e) {
            $report['thrown']++;
            foreach ($e->getTrace() as $frame) {
                $report['frames']++;
                foreach ($frame['args'] ?? [] as $arg) {
                    if ($arg instanceof SensitiveParameterValue) {
                        $report['redacted']++;
                    }
                    foreach ($strings($arg) as $string) {
                        $part = InvalidInputs::leak($string, $input);
                        if ($part !== null) {
                            $report['leaks'][] = sprintf(
                                '%s::%s(%s): frame %s%s%s() holds %s',
                                $class,
                                $method,
                                json_encode($input),
                                $frame['class'] ?? '',
                                $frame['type'] ?? '',
                                $frame['function'],
                                json_encode($part),
                            );
                        }
                    }
                }
            }
        }
    }
}

// The control: an argument that is NOT marked sensitive is in the trace, and the
// detector finds it — so a zero above is a measurement, not a blind spot.
function stdnum_trace_probe_control(string $value): never
{
    throw new RuntimeException('control');
}
try {
    stdnum_trace_probe_control('7319482650137');
} catch (RuntimeException $e) {
    foreach ($e->getTrace() as $frame) {
        foreach ($frame['args'] ?? [] as $arg) {
            if (is_string($arg)) {
                $report['control'] ??= InvalidInputs::leak($arg, '7319482650137');
            }
        }
    }
}

$report['leaks'] = array_values(array_unique($report['leaks']));
echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
