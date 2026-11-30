<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\LA\Passport;
use Stdnum\LA\PassportFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the qualified Lao passport spelling and reason boundaries', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/la-passport.json');
    expect($cases)->toHaveCount(61)->and(Passport::corroboration())->toBe([]);
    foreach ($cases as $case) {
        $value = $case['input'];
        $reason = match ($case['reason']) {
            null => null,
            'input_too_large' => InputRejection::TooLarge,
            default => GenericInvalidReason::from($case['reason']),
        };
        $canonical = $case['valid'] ? str_replace(' ', '', $value) : null;
        expect(Outcome::of(fn () => Passport::check($value)))->toBe($reason)
            ->and(Outcome::of(fn () => Passport::isValid($value)))->toBe($case['valid'])
            ->and(Outcome::of(fn () => Passport::tryParse($value)?->value()))->toBe($canonical);
    }
});

it('protects the Lao passport across disclosure surfaces and both exception guards', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $value = 'P0000042';
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, $value, 'P 0000042', 'SENSITIVE!FORMAT', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, $value, 'P 0000042', 'SENSITIVE00000042', GenericInvalidReason::InvalidLength)))->toBeNull();
    $properties = array_values((array) Passport::parse($value));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class)
        ->and(Passport::parse($value)->format(PassportFormat::Masked))->toBe('********');
});

it('preserves the seeded lexical Lao passport series and RNG contract', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    // Independently computed mulberry32 anchors, including a leading-zero serial.
    foreach ([0 => 'P2021456', 42 => 'P6486152', -42 => 'P0229347', -1 => 'P8179856', 4294967296 => 'P2021456'] as $seed => $expected) {
        expect(Outcome::of(fn () => Passport::fake(seed: $seed)->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => Passport::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact()))->toBe($expected);
    }
    mt_srand(20261126);
    $expectedNext = mt_rand();
    mt_srand(20261126);
    Passport::fake(seed: 42);
    expect(mt_rand())->toBe($expectedNext);

    mt_srand(20261126);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(20261126);
    expect(Passport::fake()->value())->toBe(Passport::fake(seed: $seed)->value())
        ->and(mt_rand())->toBe($expectedNext);
});
