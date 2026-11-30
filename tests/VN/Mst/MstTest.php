<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\VN\Mst;

beforeEach(function (): void {
    expect(class_exists(Mst::class))->toBeTrue();
});

it('distinguishes tax-issued codes from the twelve-digit personal substitute', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/vn-mst.json');
    expect($rows)->toHaveCount(28);
    foreach ($rows as $row) {
        expect(Mst::isValid($row['input']))->toBe($row['valid'])
            ->and(Mst::check($row['input'])?->value)->toBe($row['reason']);
        if ($row['valid']) {
            expect(Outcome::of(fn () => Mst::parse($row['input'])->compact()))->toBe(str_replace('-', '', $row['input']));
        }
    }
    expect(Mst::corroboration())->toBe([]);
});

it('conceals tax identifiers for all three Vietnamese lengths', function (): void {
    expect(Mst::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Mst::check(str_repeat('!', 129)))->toBe(InputRejection::TooLarge);
    foreach ([['0100047516', '01-0004751-6'], ['012345678901', '012345678901'], ['0100047516001', '0100047516-001']] as [$canonical, $spelling]) {
        Disclosure::verify(Mst::class, $canonical, $spelling, '0100047516-X01', GenericInvalidReason::InvalidFormat);
        expect(array_values((array) Mst::parse($spelling)))->toHaveCount(1)
            ->and(array_values((array) Mst::parse($spelling))[0])->toBeInstanceOf(SensitiveParameterValue::class);
    }
});

it('generates the 1998 independent-unit profile including the skipped zero residue', function (): void {
    // Independent mulberry32 draws and Circular 79/1998 Annex 1 arithmetic cover all eleven residues.
    $anchors = [
        0 => '0126642904', 1 => '0162707402', 2 => '0173425103', 4 => '0192363607',
        5 => '0168977500', 7 => '0101170505', 12 => '0128815101', 14 => '0144795808',
        19 => '0105854506', 22 => '0162186809', 41 => '0185101417', 42 => '0160110402',
        -1 => '0189642209',
    ];
    foreach ($anchors as $seed => $expected) {
        expect(Outcome::of(fn () => Mst::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Mst::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2000-01-01 UTC'))->value()))->toBe($expected);
    }
});
