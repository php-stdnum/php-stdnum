<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\SemanticExtractor;
use Stdnum\PL\Pesel\Enum\Sex;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Tests\PL\Pesel\TestVectors;

// [pesel, ISO date, sex] over the published anchors + one per century band.
$vectors = array_merge(
    TestVectors::ANCHORS,
    array_map(static fn (array $r): array => [$r[0], $r[1], $r[2]], TestVectors::VALID_BY_BAND),
);

function farFutureNow(): DateTimeImmutable
{
    return new DateTimeImmutable(TestVectors::NOW_FAR_FUTURE_ISO, new DateTimeZone('UTC'));
}

it('advertises the SemanticExtractor capability', function (): void {
    expect(new Pesel('55030148659'))->toBeInstanceOf(SemanticExtractor::class);
});

it('extracts the birth date and sex across all century bands', function (string $pesel, string $isoDate, string $sex): void {
    $p = new Pesel($pesel, farFutureNow());

    expect($p->getBirthDate()->format('Y-m-d'))->toBe($isoDate)
        ->and($p->getCentury())->toBe((int) substr($isoDate, 0, 2) + 1)
        ->and($p->getSex())->toBe($sex === 'M' ? Sex::Male : Sex::Female);
})->with($vectors);

it('re-encodes the extracted date and sex back to the original PESEL fields', function (string $pesel, string $isoDate, string $sex): void {
    $p = new Pesel($pesel, farFutureNow());
    $bd = $p->getBirthDate();

    $year = (int) $bd->format('Y');
    $month = (int) $bd->format('n');
    $day = (int) $bd->format('j');

    // Fold the century back into the month offset and re-encode YYMMDD.
    $offset = match (intdiv($year, 100)) {
        18 => 80, 19 => 0, 20 => 20, 21 => 40, 22 => 60,
        default => -1,
    };
    expect(sprintf('%02d%02d%02d', $year % 100, $month + $offset, $day))->toBe(substr($pesel, 0, 6));

    // The sex-digit parity round-trips.
    $sexDigit = (int) $pesel[9];
    $parityIsMale = $sexDigit % 2 === 1;
    expect($p->getSex() === Sex::Male)->toBe($parityIsMale);
})->with($vectors);
