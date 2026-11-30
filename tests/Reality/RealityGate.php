<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use RuntimeException;

/**
 * Runs a {@see RealityCorpus} against the validator it names and reports every
 * value where the library contradicts the issuing authority.
 *
 * The gate is deliberately blunt: it has no tolerance, no sampling and no
 * "expected divergence" list. If the authority publishes an identifier as
 * issued, the only acceptable number of rejections is zero. The moment a
 * threshold is introduced here, the gate starts ratifying the thing it was
 * built to catch.
 */
final class RealityGate
{
    /**
     * @return array{corpus: RealityCorpus, checked: int, violations: list<string>}
     */
    public static function run(RealityCorpus $corpus): array
    {
        $class = $corpus->identifier;
        if (! class_exists($class) || ! method_exists($class, 'isValid')) {
            throw new RuntimeException(sprintf('Reality corpus names an unusable validator: %s', $class));
        }

        /** @var callable(string): bool $isValid */
        $isValid = [$class, 'isValid'];

        $mustAccept = in_array($corpus->expectation, RealityCorpus::MUST_ACCEPT, true);

        $violations = [];
        foreach ($corpus->values as $value) {
            if ($isValid($value) !== $mustAccept) {
                $violations[] = $value;
            }
        }

        return ['corpus' => $corpus, 'checked' => count($corpus->values), 'violations' => $violations];
    }

    /**
     * Human-readable one-liner naming the failure direction explicitly — a
     * report that says only "3 mismatches" makes the reader guess whether real
     * holders are being rejected or impossible values accepted.
     *
     * @param  array{corpus: RealityCorpus, checked: int, violations: list<string>}  $result
     */
    public static function summarise(array $result): string
    {
        $corpus = $result['corpus'];
        $direction = match ($corpus->expectation) {
            RealityCorpus::EXPECT_ISSUED => 'FALSE NEGATIVE (we reject identifiers the authority issued)',
            RealityCorpus::EXPECT_WELL_FORMED => 'FALSE NEGATIVE (we reject identifiers the authority published as correctly formed)',
            default => 'FALSE POSITIVE (we accept identifiers the authority calls malformed)',
        };

        $count = count($result['violations']);

        return sprintf(
            '%-8s %-28s %6d checked  %s',
            $corpus->country ?? $corpus->scheme,
            self::shortName($corpus->identifier),
            $result['checked'],
            $count === 0
                ? 'OK'
                : sprintf('%d %s: %s', $count, $direction, implode(', ', array_slice($result['violations'], 0, 5))),
        );
    }

    private static function shortName(string $class): string
    {
        $parts = explode('\\', $class);

        return implode('\\', array_slice($parts, 1));
    }
}
