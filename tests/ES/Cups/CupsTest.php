<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\ES\Cups;
use Stdnum\ES\CupsProfile;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks es-cups against the authority examples and independent boundary fixtures', function (): void {
    expect(class_exists(Cups::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/es-cups.json');
    expect($rows)->toHaveCount(30);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Cups::check($row['input']))->toBe($reason)
            ->and(Cups::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Cups::corroboration())->toBe([]);
});

it('preserves canonical es-cups digits and protects disclosure surfaces', function (): void {
    expect(class_exists(Cups::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cups::class, 'ES0987543210987654ZF', 'ES 0987 5432 1098 7654 ZF', 'XX0987543210987654ZF', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $storage = array_values((array) Cups::parse('ES 0987 5432 1098 7654 ZF'));
    expect($storage)->toHaveCount(1)->and($storage[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('applies the electric operating procedure only when its profile is selected', function (): void {
    expect(class_exists(Cups::class))->toBeTrue();
    $profile = CupsProfile::Electricity;
    $table = str_split('TRWAGMYFPDXBNJZSQVHLCKE');
    foreach ($table as $quotient => $first) {
        foreach ($table as $remainder => $second) {
            $body = str_pad((string) (529 + 23 * $quotient + $remainder), 16, '0', STR_PAD_LEFT);
            $input = 'ES'.$body.$first.$second;
            expect(Cups::check($input, profile: $profile))->toBeNull()
                ->and(Cups::check(substr($input, 0, -1).$table[($remainder + 1) % 23], profile: $profile))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    }
    foreach (['', '0F', '1P', '2R', '3C', '4X', '5Y', '9Z'] as $extension) {
        $input = 'ES1234123456789012JY'.$extension;
        expect(Cups::parse(strtolower($input), profile: $profile)->compact())->toBe($input)
            ->and(Cups::tryParse($input, profile: $profile)?->compact())->toBe($input)
            ->and(Cups::isValid($input, profile: $profile))->toBeTrue();
    }
    foreach (['0A', 'AZ', 'X0'] as $extension) {
        expect(Cups::check('ES1234123456789012JY'.$extension, profile: $profile))->toBe(GenericInvalidReason::InvalidComponent);
    }
    $changed = 'ES0987543210987654AA';
    expect(Cups::isValid($changed))->toBeTrue()
        ->and(Cups::tryParse($changed, profile: $profile))->toBeNull()
        ->and(Cups::isValid($changed, profile: $profile))->toBeFalse()
        ->and(fn () => Cups::parse($changed, profile: $profile))->toThrow(Stdnum\ES\InvalidCupsException::class);
});
