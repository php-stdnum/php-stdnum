<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\PY\Passport;
use Stdnum\PY\PassportFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the qualified Paraguayan passport spelling and reason boundaries', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/py-passport.json');
    expect($cases)->toHaveCount(50)->and(Passport::corroboration())->toBe([])
        ->and(method_exists(Passport::class, 'fake'))->toBeTrue();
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

it('protects the Paraguayan passport across disclosure surfaces and both exception guards', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $value = 'A014682';
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, $value, $value, 'SENSITIVE!FORMAT', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, $value, $value, 'SENSITIVE00000042', GenericInvalidReason::InvalidLength)))->toBeNull();
    $properties = array_values((array) Passport::parse($value));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class)
        ->and(Passport::parse($value)->format(PassportFormat::Masked))->toBe('*******');
});
