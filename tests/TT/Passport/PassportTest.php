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
use Stdnum\TT\Passport;

it('recognises the documented Trinidad and Tobago booklet numbers and their lexical boundaries', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tt-passport.json');
    expect($rows)->toHaveCount(91);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Passport::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Passport::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Passport::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::corroboration())->toBe([]);
});

it('protects the Trinidad and Tobago passport across implicit disclosure and storage surfaces', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, 'TA000001', 'TA000001', 'TA00000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Passport::parse('TA000001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('constructs the TA lexical passport series with 6 local decimal draws', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    foreach ([0 => 'TA202145', 1 => 'TA605992', 42 => 'TA648615', -1 => 'TA817985', 987654321 => 'TA910963'] as $seed => $expected) {
        expect(Outcome::of(fn () => Passport::fake(seed: $seed)->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => Passport::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact()))->toBe($expected);
    }

    mt_srand(62031);
    $next = mt_rand();
    mt_srand(62031);
    Passport::fake(seed: 42);
    expect(mt_rand())->toBe($next);

    mt_srand(62031);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(62031);
    expect(Passport::fake()->compact())->toBe(Passport::fake(seed: $seed)->compact())
        ->and(mt_rand())->toBe($next);
});
