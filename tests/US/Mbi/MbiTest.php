<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\US\Mbi;
use Stdnum\US\MbiFormat;

it('reads the CMS sample card and fictional slide in machine and printed forms', function (): void {
    foreach (['1EG4TE5MK72', '1EG4TE5MK73'] as $raw) {
        $printed = '1EG4-TE5-'.substr($raw, 7);
        foreach ([$raw, $printed, strtolower($raw), strtolower($printed), ucfirst(strtolower($printed))] as $spelling) {
            $number = Outcome::of(fn () => Mbi::parse($spelling));
            expect($number)->toBeInstanceOf(Mbi::class);
            expect(Outcome::of(fn () => $number->value()))->toBe($raw)->and($number->compact())->toBe($raw)
                ->and($number->format(MbiFormat::Raw))->toBe($raw)->and($number->format(MbiFormat::Separated))->toBe($printed);
        }
    }
    expect(Mbi::corroboration())->toBe([]);
});

it('tests every CMS production position independently, including lowercase and numeric zero', function (): void {
    $specimen = '1EG4TE5MK73';
    $roles = ['first', 'letter', 'either', 'digit', 'letter', 'either', 'digit', 'letter', 'letter', 'digit', 'digit'];
    foreach ($roles as $position => $role) {
        foreach (str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz-_') as $symbol) {
            $letter = ctype_alpha($symbol) && ! str_contains('SLOIBZ', strtoupper($symbol));
            $digit = ctype_digit($symbol);
            $allowed = match ($role) {
                'first' => $digit && $symbol !== '0',
                'letter' => $letter,
                'either' => $letter || $digit,
                'digit' => $digit,
            };
            $probe = substr_replace($specimen, $symbol, $position, 1);
            expect(Mbi::check($probe))->toBe($allowed ? null : GenericInvalidReason::InvalidFormat);
        }
    }
});

it('declines HICNs, Blue Button test identifiers and malformed printing', function (): void {
    foreach (['', ' ', '@', '--', 'B', '1EG4TE5MK73'."\n", '1EG4-TE5-MK730', '123456789A1', '5BT2EA6WD29', '5bt2ea6wd29', '1EG4/TE5/MK73', '1EG-4TE5-MK73',
        '1EG4-TE-5MK73', '1EG4 TE5 MK73', '1EG4-TE5-MK7S', '1EG4-TE5-MK7'."\0",
        '1EG4TE5MK7'."\xff", '1EG4TE5MK7'."\n", '1EG4-TE5-MK-3'] as $bad) {
        expect(Mbi::check($bad))->toBe(GenericInvalidReason::InvalidFormat)->and(Mbi::tryParse($bad))->toBeNull();
    }
    foreach (['0', '1EG4TE5MK7', '1EG4TE5MK730', str_repeat('3', 13), str_repeat('A', 128)] as $bad) {
        expect(Mbi::check($bad))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Mbi::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge);
});

it('protects the beneficiary reference on all implicit output and diagnostic paths', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Mbi::class, '1EG4TE5MK73', '1eg4-Te5-mK73', '1BG4TE5MK73', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(array_values((array) Mbi::parse('1EG4TE5MK72')))->toHaveCount(1)
        ->and(array_values((array) Mbi::parse('1EG4TE5MK72'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('selects only the two production-conforming published specimens', function (): void {
    foreach ([0 => '1EG4TE5MK72', 1 => '1EG4TE5MK73', 42 => '1EG4TE5MK73', -42 => '1EG4TE5MK72'] as $seed => $value) {
        expect(Outcome::of(fn () => Mbi::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($value)
            ->and(Outcome::of(fn () => Mbi::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2099-12-31'))->compact()))->toBe($value);
    }
    $digest = hash_init('sha256');
    for ($seed = -1024; $seed < 1024; $seed++) {
        $value = Outcome::of(fn () => Mbi::fake(seed: $seed)->compact());
        expect($value)->toBeIn(['1EG4TE5MK72', '1EG4TE5MK73']);
        hash_update($digest, $value."\n");
    }
    // Independent mulberry32 first-word top bit indexes the two specimens in final-digit order.
    expect(hash_final($digest))->toBe('0fb95f3e1b13f06f3e94b15d19d2308b9d2bc2c982a1478277d576550884c2e2');
});

it('preserves the established explicit and null seed draw counts', function (): void {
    mt_srand(713);
    $seed = mt_rand(0, 0x7fffffff);
    $next = mt_rand();
    mt_srand(713);
    $explicit = Outcome::of(fn () => Mbi::fake(seed: $seed)->compact());
    $implicit = Outcome::of(fn () => Mbi::fake()->compact());
    expect($implicit)->toBe($explicit)->and(mt_rand())->toBe($next);
});
