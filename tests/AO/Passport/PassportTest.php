<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AO\Passport;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('recognises the documented Angolan booklet numbers and their lexical boundaries', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ao-passport.json');
    expect($rows)->toHaveCount(62);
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

it('protects the Angolan passport across implicit disclosure and storage surfaces', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, 'N0000001', 'N0000001', 'N000000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Passport::parse('N0000001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('constructs the N lexical passport series with 7 local decimal draws', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    foreach ([0 => 'N2021456', 1 => 'N6059926', 42 => 'N6486152', -1 => 'N8179856', 987654321 => 'N9109634'] as $seed => $expected) {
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
