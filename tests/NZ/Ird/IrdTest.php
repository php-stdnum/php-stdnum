<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\NZ\Ird;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the New Zealand IRD number against independent authority examples and synthetic boundaries', function (): void {
    expect(class_exists(Ird::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/nz-ird.json');
    expect($rows)->toHaveCount(174);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Ird::check($row['input']))->toBe($reason)
            ->and(Ird::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Ird::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves the New Zealand IRD number canonical digits and protects every disclosure surface', function (): void {
    expect(class_exists(Ird::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ird::class, '049091850', '49-091-850', '49-091850', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $value = Ird::parse('49-091-850');
    expect(array_values((array) $value))->toHaveCount(1)
        ->and(array_values((array) $value)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('samples the first four fictional IRD cases in the developer casebook with one local draw', function (): void {
    expect(class_exists(Ird::class))->toBeTrue();
    foreach ([7 => '048125360', 0 => '048125379', 42 => '048125387', 4 => '048125395'] as $seed => $sample) {
        expect(Outcome::of(fn () => Ird::fake(seed: $seed)->compact()))->toBe($sample)
            ->and(Outcome::of(fn () => Ird::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2000-01-01'))->compact()))->toBe($sample);
    }
});
