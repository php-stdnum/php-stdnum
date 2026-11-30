<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Called by bin/generate-caen.py --php after checking the two national data
// digests. The public contracts take their membership from independent NACE maps.
use Stdnum\GenericInvalidReason;
use Stdnum\RO\CaenRev2;
use Stdnum\RO\CaenRev3;

require __DIR__.'/../../vendor/autoload.php';

foreach ([2 => CaenRev2::class, 3 => CaenRev3::class] as $revision => $class) {
    /** @var array<int|string, string> $national */
    $national = require __DIR__."/../../resources/ro/caen-rev{$revision}-labels.php";
    for ($i = 0; $i < 10_000; $i++) {
        $code = sprintf('%04d', $i);
        $member = isset($national[$code]);
        $expected = $member ? null : GenericInvalidReason::InvalidComponent;
        if ($class::check($code) !== $expected || $class::isValid($code) !== $member) {
            throw new RuntimeException("CAEN Rev. {$revision} membership disagrees at {$code}");
        }
        if ($member && $class::parse($code)->label() !== $national[$code]) {
            throw new RuntimeException("CAEN Rev. {$revision} label disagrees at {$code}");
        }
    }

    $remaining = $national;
    for ($seed = 0; $seed < 32_768 && $remaining !== []; $seed++) {
        $code = $class::fake(seed: $seed)->compact();
        if (! isset($national[$code]) || ! $class::isValid($code)) {
            throw new RuntimeException("CAEN Rev. {$revision} generated a nonmember at seed {$seed}");
        }
        unset($remaining[$code]);
    }
    if ($remaining !== []) {
        throw new RuntimeException("CAEN Rev. {$revision} seeds did not reach every national class");
    }
    printf("Rev. %d: 10,000 fixed-width decisions; all %d labels and members; seeds 0..%d reach every member.\n", $revision, count($national), $seed - 1);
}
