<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * The exception-surface observation producer, run INSIDE an arm (see run.php).
 *
 * Loaded by absolute path from the runner's tree while every `Stdnum\…` symbol
 * resolves through the arm's own autoloader, as the differential's Probe is. It
 * uses nothing from `Stdnum\Tests`: the arm maps only `Stdnum\` to its `src/`.
 *
 * One line per (entry point, input): the class, the method and the input, then
 * either `V` (accepted) or `E` with the exception's class, its reason, its `$value`
 * and its message; or `T` with the class of anything else it threw. Fields are
 * rawurlencoded, so a tab or a newline in an input cannot shift a column.
 */

/**
 * @param  array<string, list<string>>  $inputs  class => inputs
 * @param  list<array{0: string, 1: string}>  $entryPoints
 * @param  resource  $out
 */
function stdnum_exception_surface(array $inputs, array $entryPoints, string $now, $out): int
{
    $reference = new DateTimeImmutable($now, new DateTimeZone('UTC'));
    $n = 0;
    foreach ($entryPoints as [$class, $method]) {
        $wantsNow = false;
        foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $wantsNow = $wantsNow || $parameter->getName() === 'now';
        }
        foreach ($inputs[$class] ?? [] as $input) {
            $fields = [$class, $method, rawurlencode($input)];
            try {
                if ($method === '__construct') {
                    $wantsNow ? new $class($input, now: $reference) : new $class($input);
                } elseif ($method === 'parse') {
                    $wantsNow ? $class::parse($input, now: $reference) : $class::parse($input);
                } else {
                    $wantsNow ? $class::fromNationalNumber($input, now: $reference) : $class::fromNationalNumber($input);
                }
                $fields[] = 'V';
            } catch (\Stdnum\InvalidNumberException $e) {
                $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : $e->reason::class;
                array_push($fields, 'E', $e::class, $reason, rawurlencode($e->value), rawurlencode($e->getMessage()));
            } catch (Throwable $e) {
                array_push($fields, 'T', $e::class);
            }
            fwrite($out, implode("\t", $fields)."\n");
            $n++;
        }
    }

    return $n;
}
