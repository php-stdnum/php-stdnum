<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential;

use ReflectionMethod;
use SensitiveParameter;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\EU\Vat;

/** Compare a native-generation increment against the declared, closed selector population. */
final class IncrementFakers
{
    public static function contractsMatch(array $methods, array $interfaces, ?array $headMethods, ?array $headInterfaces, bool $added): bool
    {
        if ($added) {
            if (isset($methods['fake']) || in_array(Fakeable::class, $interfaces, true)) {
                return false;
            }
            $interfaces[] = Fakeable::class;
            $parameters = [];
            foreach (['seed' => '?int', 'now' => '?DateTimeImmutable'] as $name => $type) {
                $parameters[] = [$name, $type, null, true, false, false, [[SensitiveParameter::class, []]]];
            }
            $methods['fake'] = [ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC, 'static', false, $parameters];
            ksort($methods);
            sort($interfaces, SORT_STRING);
        }

        return $methods === $headMethods && $interfaces === $headInterfaces;
    }

    /** The generated before/after inventory must agree with the independently reflected classes. */
    public static function metadataMatch(
        array $before,
        array $after,
        array $entries,
        array $originalFakers,
        array $newIds,
        array $baselineInterfaces,
        array $euMembers,
        array $reviewedPolicies,
    ): bool {
        $old = $before['rows'];
        $new = $after['rows'];
        unset($before['rows'], $after['rows']);
        if ($before !== $after || array_column($old, 'id') !== array_column($entries, 'id')
            || array_column($new, 'id') !== array_column($old, 'id')
            || array_column($old, 'class') !== array_column($entries, 'class')) {
            return false;
        }
        $policies = array_column($reviewedPolicies, null, 'id');
        $addedProfiles = [];
        foreach ($entries as $index => $entry) {
            if (! in_array($entry['id'], $newIds, true)
                || ! in_array(NationalVatNumber::class, $baselineInterfaces[$entry['class']] ?? [], true)
                || ! in_array($entry['iso'], $euMembers, true)) {
                continue;
            }
            $policy = $policies[$entry['id']] ?? null;
            if ($policy === null || isset($addedProfiles[$entry['iso']])) {
                return false;
            }
            $profile = self::vatProfile($policy);
            foreach (['quality_levels', 'control_applicability', 'source_reference'] as $field) {
                if ($new[$index][$field] !== $profile[$field]) {
                    return false;
                }
            }
            $addedProfiles[$entry['iso']] = $profile;
        }

        foreach ($old as $index => $left) {
            $right = $new[$index];
            if ($left['fakeable'] !== in_array($left['class'], $originalFakers, true)) {
                return false;
            }
            if ($left['class'] === Vat::class && $addedProfiles !== []) {
                $previous = $left['delegate_profiles'];
                if (array_intersect_key($previous, $addedProfiles) !== []
                    || array_diff_key($right['delegate_profiles'], $addedProfiles) !== $previous) {
                    return false;
                }
                // Insert newly reachable countries in Registry order, retaining every old profile and its order.
                $profiles = $previous + $addedProfiles;
                $ordered = [];
                foreach ($entries as $entry) {
                    $country = $entry['iso'];
                    if ($country !== null && ($profiles[$country]['type'] ?? null) === $entry['id']) {
                        $ordered[$country] = $profiles[$country];
                    }
                }
                $left['delegate_profiles'] = $ordered;
            }
            if (! in_array($left['id'], $newIds, true)) {
                if ($left !== $right) {
                    return false;
                }

                continue;
            }
            if ($left['fakeable'] || ! $right['fakeable'] || ! is_string($left['missing_generation_reason'])
                || $right['missing_generation_reason'] !== null || $right['quality_levels'] === []) {
                return false;
            }
            foreach (['class', 'parser_acceptance', 'source_reference', 'assignment', 'delegate_profiles'] as $key) {
                if ($left[$key] !== $right[$key]) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Derive the fields from the reviewed national policy, independently of the two generated rows. */
    private static function vatProfile(array $policy): array
    {
        $levels = [];
        if (in_array('SOURCED', array_column($policy['formation_rules'], 'evidence_grade'), true)) {
            $levels[] = 'SOURCE_CONSTRAINED';
        }
        if ($policy['control_rules'] !== []) {
            $levels[] = 'CONTROL_CONSTRAINED';
        }

        return [
            'type' => $policy['id'],
            'quality_levels' => $levels === [] ? ['LEXICAL_ONLY'] : $levels,
            'control_applicability' => $policy['control_applicability'],
            'source_reference' => $policy['source_reference'],
        ];
    }
}
