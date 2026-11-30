<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Grid;
use Stdnum\Global\GridFormat;
use Stdnum\Global\InvalidGridException;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('verifies IFPI release identifiers against independent complete-word controls', function (): void {
    expect(class_exists(Grid::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-grid.json');
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Grid::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Grid::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Grid::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Grid::corroboration())->toBe([Corroboration::Checksum]);
});

it('keeps IFPI visual separators and namespace separate from canonical release identity', function (): void {
    expect(class_exists(Grid::class))->toBeTrue();
    $raw = 'A12425GABC1234002M';
    $printed = 'GRID:A1-2425G-ABC1234002-M';
    foreach ([new Grid($raw), Grid::parse(strtolower($printed)), Grid::tryParse('A1-2425g-Abc1234002-M')] as $number) {
        expect($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and($number->format())->toBe($raw)->and($number->format(GridFormat::Raw))->toBe($raw)
            ->and($number->format(GridFormat::Printed))->toBe($printed)
            ->and($number->format(GridFormat::Masked))->toBe(str_repeat('*', 18))
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), true))->toBe($raw);
    }
    foreach (['G_R' => GenericInvalidReason::InvalidFormat, 'A1' => GenericInvalidReason::InvalidLength,
        'A22425GABC1234002M' => GenericInvalidReason::InvalidComponent, 'A12425GABC1234002N' => GenericInvalidReason::InvalidChecksum,
        str_repeat('X', 129) => InputRejection::TooLarge] as $input => $reason) {
        expect(Grid::check($input))->toBe($reason)->and(Grid::tryParse($input))->toBeNull()
            ->and(Grid::isValid($input))->toBeFalse();
        try {
            Grid::parse($input);
            test()->fail('Invalid release identifier accepted.');
        } catch (InvalidGridException $e) {
            expect($e->reason)->toBe($reason)->and($e->getMessage())->not->toBe('')->not->toContain($input);
            if (strlen($input) <= 128) {
                expect($e->value)->toBe($input);
            }
        }
    }
});
