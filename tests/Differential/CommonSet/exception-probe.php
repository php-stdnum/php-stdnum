<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential;

require_once __DIR__.'/Projection.php';
$classes = json_decode((string) file_get_contents((string) getenv('STDNUM_COMMON_CLASSES')), true, flags: JSON_THROW_ON_ERROR);
$selection = \Stdnum\Tests\Differential\CommonSet\Projection::select($classes, $armRoot);

/**
 * Constructor/parse/exception and explicit-clock observations, one row per input/type.
 * Retained exception labels are byte-bounded and can split UTF-8. Their base64
 * envelope compares every original byte without requiring Unicode or dropping it.
 */
final class Probe
{
    public static function verdictSurface(array $corpus, $out): int
    {
        $classes = json_decode((string) file_get_contents((string) getenv('STDNUM_COMMON_CLASSES')), true, flags: JSON_THROW_ON_ERROR);
        $entries = array_filter(array_column(\Stdnum\Registry\Registry::all(), null, 'class'), static fn (array $entry): bool => in_array($entry['class'], $classes, true));
        ksort($entries);
        $count = 0;
        foreach ($entries as $class => $entry) {
            foreach ($corpus as $input) {
                $observations = [];
                foreach (['1900-01-01', '2026-06-15', '2150-06-15'] as $reference) {
                    $now = new \DateTimeImmutable($reference, new \DateTimeZone('UTC'));
                    foreach (['check', '__construct', 'parse', 'fromNationalNumber'] as $method) {
                        if (! method_exists($class, $method)) {
                            continue;
                        }
                        $parameters = array_column((new \ReflectionMethod($class, $method))->getParameters(), null);
                        $wantsNow = false;
                        foreach ($parameters as $parameter) {
                            $wantsNow = $wantsNow || $parameter->getName() === 'now';
                        }
                        try {
                            $args = $wantsNow ? [$input, 'now' => $now] : [$input];
                            $value = $method === '__construct' ? new $class(...$args) : $class::$method(...$args);
                            if ($method === 'check') {
                                $observations[] = [$reference, $method, 'reason', $value === null ? null : [
                                    $value::class,
                                    $value instanceof \UnitEnum ? $value->name : null,
                                    $value instanceof \BackedEnum ? $value->value : null,
                                ]];
                            } else {
                                $observations[] = [$reference, $method, 'value', $value::class, $value->compact()];
                            }
                        } catch (\Throwable $error) {
                            $observations[] = [$reference, $method, 'exception', $error::class, $error->getMessage(),
                                property_exists($error, 'reason') ? [$error->reason::class, $error->reason instanceof \UnitEnum ? $error->reason->name : null, $error->reason instanceof \BackedEnum ? $error->reason->value : null] : null,
                                property_exists($error, 'value') ? ['bytes_base64' => base64_encode($error->value)] : null];
                        }
                    }
                }
                fwrite($out, $class."\t".rawurlencode($input)."\t".json_encode($observations, JSON_THROW_ON_ERROR)."\n");
                $count++;
            }
        }

        return $count;
    }
}
