<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Uetr;
use Stdnum\Global\UetrFormat;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('reads Swift’s documented payment field and retains its canonical wire spelling', function (): void {
    // Swift Universal Confirmations API specimen. Remaining values are constructed.
    foreach (['97ed4827-7b6f-4491-a06f-b548d5a7512d', '00000000-0000-4000-8000-000000000000',
        'ffffffff-ffff-4fff-bfff-ffffffffffff', '01234567-89ab-4cde-9f01-23456789abcd'] as $wire) {
        $number = Outcome::of(fn () => Uetr::parse($wire));
        expect($number)->toBeInstanceOf(Uetr::class);
        expect(Outcome::of(fn () => $number->value()))->toBe($wire)->and($number->compact())->toBe($wire)
            ->and(Uetr::tryParse($wire)?->format(UetrFormat::Raw))->toBe($wire)
            ->and(Uetr::check($wire))->toBeNull();
    }
    expect(Uetr::corroboration())->toBe([]);
});

it('checks the payment-specific version, variant, alphabet and separators', function (): void {
    $field = '01234567-89ab-4cde-9f01-23456789abcd';
    foreach (str_split('0123456789abcdef') as $digit) {
        expect(Uetr::isValid(substr_replace($field, $digit, 14, 1)))->toBe($digit === '4')
            ->and(Uetr::isValid(substr_replace($field, $digit, 19, 1)))->toBe(str_contains('89ab', $digit));
    }
    foreach (['', ' ', '@', '---', 'A', '{'.$field.'}', 'urn:uuid:'.$field, ' '.$field, $field."\n",
        '00000000-0000-0000-0000-000000000000', 'ffffffff-ffff-ffff-ffff-ffffffffffff',
        strtoupper($field), '012345678-9ab-4cde-9f01-23456789abcd', str_replace('-', ' ', $field),
        substr_replace($field, 'g', 2, 1), substr_replace($field, "\0", 5, 1), substr_replace($field, "\xff", 35, 1),
        substr_replace($field, "\n", 35, 1)] as $wrongFormat) {
        expect(Uetr::check($wrongFormat))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Uetr::tryParse($wrongFormat))->toBeNull();
    }
    foreach (['0', str_replace('-', '', $field), substr($field, 0, 35), str_repeat('a', 128)] as $wrongWidth) {
        expect(Uetr::check($wrongWidth))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Uetr::check(str_repeat('a', 129)))->toBe(InputRejection::TooLarge);
});

it('protects the payment reference from implicit disclosure and native persistence', function (): void {
    $wire = '01234567-89ab-4cde-9f01-23456789abcd';
    expect(Outcome::of(fn () => Disclosure::verify(Uetr::class, $wire, $wire, strtoupper($wire), GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(array_values((array) Uetr::parse($wire)))->toHaveCount(1)
        ->and(array_values((array) Uetr::parse($wire))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('builds stable UUIDv4 fixtures against an independent RFC bit-layout reference', function (): void {
    // Independent mulberry32 words, high byte of each of 16 draws, Python uuid.UUID(bytes=..., version=4).
    foreach ([0 => '44003925-778b-4da6-b494-3f19e768b8a8', 1 => 'a00087fb-f747-4cb8-adfe-747d23673f27',
        42 => '9972daab-2c86-459f-9d78-3fe1be4e3280', -1 => 'e530b7f1-d88a-4e79-a2fd-df3057bd79c1',
        -42 => '163d37e9-6375-4226-96eb-c3cb94851d1d'] as $seed => $fixture) {
        expect(Outcome::of(fn () => Uetr::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($fixture)
            ->and(Outcome::of(fn () => Uetr::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2099-12-31'))->compact()))->toBe($fixture);
    }
    $digest = hash_init('sha256');
    for ($seed = -1024; $seed < 1024; $seed++) {
        $wire = Outcome::of(fn () => Uetr::fake(seed: $seed)->compact());
        expect(Uetr::check($wire))->toBeNull();
        hash_update($digest, $wire."\n");
    }
    expect(hash_final($digest))->toBe('219cbae50659500170b1fe7ab4622e4120383cfc70709785e66c052812e824a7');
});

it('consumes exactly one global seed draw only for unseeded fixtures', function (): void {
    mt_srand(710);
    $seed = mt_rand(0, 0x7fffffff);
    $next = mt_rand();
    mt_srand(710);
    $explicit = Outcome::of(fn () => Uetr::fake(seed: $seed)->compact());
    $implicit = Outcome::of(fn () => Uetr::fake()->compact());
    expect($implicit)->toBe($explicit)->and(mt_rand())->toBe($next);
});
