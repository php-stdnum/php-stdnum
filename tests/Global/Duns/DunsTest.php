<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Duns;
use Stdnum\Global\DunsFormat;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('reads the D&B sandbox specimen and both documented D-U-N-S spellings', function (): void {
    // The first pair is D&B's hypothetical Gorman Manufacturing example (D&B D-U-N-S Number).
    // Remaining values are constructed probes, including former-checksum mismatches.
    foreach ([
        ['804735132', '80-473-5132'],
        ['001234569', '00-123-4569'],
        ['000000000', '00-000-0000'],
        ['999999999', '99-999-9999'],
    ] as [$raw, $display]) {
        foreach ([$raw, $display] as $input) {
            $number = Outcome::of(fn () => Duns::parse($input));
            expect($number)->toBeInstanceOf(Duns::class);
            expect(Outcome::of(fn () => $number->compact()))->toBe($raw)
                ->and($number->value())->toBe($raw)
                ->and($number->format(DunsFormat::Raw))->toBe($raw)
                ->and($number->format(DunsFormat::Separated))->toBe($display);
        }
    }
    foreach (range(0, 9) as $last) {
        expect(Duns::check('01357924'.$last))->toBeNull();
    }
    expect(Duns::corroboration())->toBe([]);
});

it('declines other spellings, suffixes and unsafe lengths with typed reasons', function (): void {
    foreach (['', '00 123 4569', '0-0123-4569', '00-12-34569', '001-23-4569', '00--1234569',
        '00-123-456', '00-123-45690', '00-1234569', '00123-4569', '00123456X', ' 001234569',
        '００１２３４５６９', '00–123–4569', "001234569\n", "\00012345678", "00123456\xff"] as $bad) {
        expect(Duns::check($bad))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Duns::tryParse($bad))->toBeNull();
    }
    foreach (['00123456', '0001234569', '0012345690000', str_repeat('0', 128)] as $wrongWidth) {
        expect(Duns::check($wrongWidth))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Duns::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
});

it('protects sole proprietorship locations on default disclosure surfaces', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Duns::class, '001234569', '00-123-4569', '00123A569', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $number = Duns::parse('00-123-4569');
    expect(array_values((array) $number))->toHaveCount(1)
        ->and(array_values((array) $number)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('generates the documented lexical subset from one portable local draw', function (): void {
    // Independent JS mulberry32 and floor(u * 999000000) + 1000000, padded to nine digits.
    foreach ([0 => '267162779', 1 => '627446866', 7 => '012693048', 35 => '008446291',
        42 => '601502648', -1 => '896526191', -42 => '089541977'] as $seed => $fixture) {
        expect(Outcome::of(fn () => Duns::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($fixture)
            ->and(Outcome::of(fn () => Duns::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2099-12-31'))->compact()))->toBe($fixture);
    }
    $digest = hash_init('sha256');
    for ($seed = -512; $seed < 512; $seed++) {
        $value = Outcome::of(fn () => Duns::fake(seed: $seed)->compact());
        expect($value)->toMatch('/\A[0-9]{9}\z/D')->not->toStartWith('000')
            ->and(Duns::check($value))->toBeNull();
        hash_update($digest, $value."\n");
    }
    expect(hash_final($digest))->toBe('5a3f167fd5632c4be0f2ca739bebc044eb2ad1dd90fc5d357b863c9959c6439d');
});

it('uses one global seed draw only when called without an explicit seed', function (): void {
    mt_srand(701);
    $seed = mt_rand(0, 0x7fffffff);
    $next = mt_rand();
    mt_srand(701);
    $explicit = Outcome::of(fn () => Duns::fake(seed: $seed)->compact());
    $implicit = Outcome::of(fn () => Duns::fake()->compact());
    expect($implicit)->toBe($explicit)->and(mt_rand())->toBe($next);
});
