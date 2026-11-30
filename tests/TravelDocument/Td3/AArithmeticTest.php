<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\TravelDocument\Td3;

it('computes the ICAO 731 arithmetic primitive independently of TD3 field validation', function (): void {
    // Part 3 §4.9: 1×7 + 2×3 = 13; A=10, so 10×7 + 9×3 = 97.
    // Two positions isolate the first and second weights without relying on
    // a later undefined offset to reject an incorrectly shortened weight set.
    $digit = new ReflectionMethod(Td3::class, 'digit');
    foreach (['12' => '3', 'A9' => '7'] as $field => $expected) {
        $failure = null;
        $actual = null;
        try {
            $actual = $digit->invoke(null, (string) $field);
        } catch (Throwable $caught) {
            $failure = $caught;
        }
        expect($failure)->toBeNull()->and($actual)->toBe($expected);
    }
});
