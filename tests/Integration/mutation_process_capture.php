<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use Closure;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Process\Process;
use WeakMap;

/** Bound cumulative Symfony mutation-child spools; retain counters, never payloads. */
final class MutationOutputCapture
{
    public const int LIMIT = 1048576;

    private static ?WeakMap $states = null;

    public static function callback(Process $process): Closure
    {
        self::$states ??= new WeakMap();
        if (isset(self::$states[$process])) {
            throw new RuntimeException('Mutation process capture was initialized twice.');
        }
        $empty = ['bytes' => 0, 'peak_buffer_bytes' => 0];
        self::$states[$process] = ['stdout' => $empty, 'stderr' => $empty, 'failed' => false];

        return static function (string $type, string $chunk) use ($process): void {
            $name = match ($type) {
                Process::OUT => 'stdout',
                Process::ERR => 'stderr',
                default => throw new RuntimeException('Unknown mutation output channel.'),
            };
            $state = self::$states[$process];
            $state[$name]['bytes'] += strlen($chunk);
            $stream = (new ReflectionProperty($process, $name))->getValue($process);
            if (! is_resource($stream)) {
                throw new RuntimeException('Mutation output spool is unavailable.');
            }
            // Symfony appends a delivered batch before calling us. Clear it now;
            // arbitrary transient batch size is not claimed to have a hard cap.
            $state[$name]['peak_buffer_bytes'] = max($state[$name]['peak_buffer_bytes'], fstat($stream)['size']);
            $name === 'stdout' ? $process->clearOutput() : $process->clearErrorOutput();
            if (fstat($stream)['size'] !== 0) {
                throw new RuntimeException('Mutation output spool did not clear.');
            }
            $firstFailure = ! $state['failed'] && $state[$name]['bytes'] > self::LIMIT;
            $state['failed'] = $state['failed'] || $firstFailure;
            self::$states[$process] = $state;
            if ($firstFailure) {
                $marker = getenv('STDNUM_MUTATION_RESOURCE_FAILURE');
                $body = json_encode(['reason' => 'mutation_child_output_limit', 'channel' => $name, 'bytes' => $state[$name]['bytes'], 'limit' => self::LIMIT], JSON_THROW_ON_ERROR)."\n";
                if ($marker === false || file_put_contents($marker, $body) !== strlen($body)) {
                    throw new RuntimeException('Cannot record mutation resource failure; this run is unqualified.');
                }
                throw new RuntimeException('Mutation child output budget exceeded; this entire run is unqualified.');
            }
        };
    }

    /** Diagnostic counters only; no source, arguments or child output is retained. */
    public static function statistics(Process $process): array
    {
        if (! isset(self::$states[$process])) {
            throw new RuntimeException('Mutation output capture was not installed.');
        }

        return self::$states[$process];
    }
}
