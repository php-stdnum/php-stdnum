<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MT\Passport;
use Stdnum\MT\PassportFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the qualified Maltese passport spelling and reason boundaries', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/mt-passport.json');
    expect($cases)->toHaveCount(51)->and(Passport::corroboration())->toBe([]);
    foreach ($cases as $case) {
        $value = $case['input'];
        $reason = match ($case['reason']) {
            null => null,
            'input_too_large' => InputRejection::TooLarge,
            default => GenericInvalidReason::from($case['reason']),
        };
        $canonical = $case['valid'] ? $value : null;
        expect(Outcome::of(fn () => Passport::check($value)))->toBe($reason)
            ->and(Outcome::of(fn () => Passport::isValid($value)))->toBe($case['valid'])
            ->and(Outcome::of(fn () => Passport::tryParse($value)?->value()))->toBe($canonical);
    }
});

it('protects the Maltese passport across disclosure surfaces and both exception guards', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $value = '0000042';
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, $value, $value, 'SENSITIVE!FORMAT', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, $value, $value, 'SENSITIVE00000042', GenericInvalidReason::InvalidLength)))->toBeNull();
    $properties = array_values((array) Passport::parse($value));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class)
        ->and(Passport::parse($value)->format(PassportFormat::Masked))->toBe('*******');
});

it('preserves the seeded lexical Maltese passport series and RNG contract', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    // Independently computed mulberry32 anchors, including a leading-zero serial.
    foreach ([0 => '2021456', 42 => '6486152', -42 => '0229347', -1 => '8179856', 4294967296 => '2021456'] as $seed => $expected) {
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

    mt_srand(20261126);
    expect(Passport::fake(seed: null)->value())->toBe(Passport::fake(seed: $seed)->value())
        ->and(mt_rand())->toBe($expectedNext);
});
