<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Builds lu-matricule-date-cases.json: the LU matricule's date cases, so that a
 * change of `LU\Matricule`'s date rule (docs/reference/lu.md#lu-matricule-provenance) is measured by bin/differential
 * rather than asserted. bin/build-differential-corpus reads every probe corpus in
 * this directory into the differential corpus.
 *
 * The dates are written relative to the differential's reference instant
 * (Probe::NOW, 2026-06-15): today and tomorrow, later in the current year, the last
 * day of the current year and the first of the next, month and day 00 in each of
 * those places, 29 February in leap and non-leap years, dates no calendar has, and
 * year 0000. Each date gets two serials and its two check digits (Luhn, then
 * Verhoeff, over the first eleven digits), so the value reaches the date check. All
 * are constructed: no value is a real matricule.
 *
 * usage: php tests/Differential/corpora/lu-matricule-date-cases.php > tests/Differential/corpora/lu-matricule-date-cases.json
 */

require dirname(__DIR__, 3).'/vendor/autoload.php';

use Stdnum\Algorithm\Luhn;
use Stdnum\Algorithm\Verhoeff;

$dates = [
    // the current year, around the reference date 2026-06-15
    [2026, 6, 15], [2026, 6, 16], [2026, 9, 20], [2026, 12, 31],
    [2026, 0, 0], [2026, 0, 15], [2026, 0, 16], [2026, 0, 31], [2026, 6, 0], [2026, 7, 0], [2026, 12, 0],
    // the next year
    [2027, 1, 1], [2027, 0, 0], [2027, 1, 0], [2027, 0, 1], [2027, 6, 15],
    // 29 February, leap and non-leap, past, current and future
    [2024, 2, 29], [2000, 2, 29], [2025, 2, 29], [2026, 2, 29], [2023, 2, 29], [1900, 2, 29], [1985, 2, 29], [2028, 2, 29],
    // dates no calendar has, and fields out of range
    [2025, 2, 30], [2025, 4, 31], [2025, 6, 31], [2025, 13, 1], [2025, 1, 32], [2025, 0, 32], [2026, 2, 30],
    // year 0000
    [0, 1, 1], [0, 0, 0], [0, 2, 29],
    // ordinary past dates
    [1985, 7, 15], [1985, 0, 15], [1985, 7, 0],
];

$values = [];
foreach ($dates as [$y, $m, $d]) {
    foreach ([317, 905] as $serial) {
        $base = sprintf('%04d%02d%02d%03d', $y, $m, $d, $serial);
        $values[] = $base.Luhn::checkDigit($base).Verhoeff::checkDigit($base);
    }
}

echo json_encode([
    'identifier' => 'Stdnum\\LU\\Matricule',
    'reference' => '2026-06-15 12:00:00',
    'note' => 'Constructed LU matricules covering the Luxembourg calendar rules: built by lu-matricule-date-cases.php; no value is a real matricule.',
    'values' => $values,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
