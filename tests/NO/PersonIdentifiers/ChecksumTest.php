<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NO\Internal\PersonalNumberChecksum;
use Stdnum\NO\PersonalChecksumPolicy;
use Stdnum\Tests\NO\PersonIdentifiers\TestVectors;

it('enumerates decimal first controls including zero while excluding ten in every source remainder', function (): void {
    expect(class_exists(PersonalNumberChecksum::class))->toBeTrue();
    $seen = [];
    foreach (TestVectors::rows() as $row) {
        $body = substr($row['value'], 0, 9);
        $remainder = $row['sum1'] % 11;
        if (isset($seen[$remainder])) {
            continue;
        }
        $seen[$remainder] = true;
        $expanded = [];
        foreach (range(0, 3) as $branch) {
            $candidate = (11 + $branch - $remainder) % 11;
            if ($candidate !== 10) {
                $expanded[] = $candidate;
            }
        }
        expect(PersonalNumberChecksum::firstControls($body))->toBe($expanded)
            ->and(PersonalNumberChecksum::firstControls($body, PersonalChecksumPolicy::Structural))->toBe($expanded)
            ->and(PersonalNumberChecksum::firstControls($body, PersonalChecksumPolicy::Legacy))->toBe((11 - $remainder) % 11 === 10 ? [] : [(11 - $remainder) % 11]);
    }
    ksort($seen);
    expect(array_keys($seen))->toBe(range(0, 10));
});

it('calculates the definite second control from the actual first control and distinguishes zero from unrepresentable ten', function (): void {
    expect(class_exists(PersonalNumberChecksum::class))->toBeTrue();
    $seen = [];
    foreach (TestVectors::rows() as $row) {
        $firstTen = substr($row['value'], 0, 10);
        $remainder = $row['sum2'] % 11;
        if (isset($seen[$remainder])) {
            continue;
        }
        $seen[$remainder] = true;
        $expected = (11 - $remainder) % 11;
        expect(PersonalNumberChecksum::secondControl($firstTen))->toBe($expected === 10 ? null : $expected);
    }
    ksort($seen);
    expect(array_keys($seen))->toBe(range(0, 10));
    expect(PersonalNumberChecksum::secondControl('3010829992'))->toBe(0)
        ->and(PersonalNumberChecksum::secondControl('3010829993'))->toBe(9);
});
