<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidUpiException;
use Stdnum\Global\Upi;
use Stdnum\Global\UpiFormat;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

beforeEach(function (): void {
    expect(class_exists(Upi::class))->toBeTrue();
});

it('reads the regulator and CME UPI examples and independent control boundaries', function (): void {
    // JR/T 0294.1–2024 Appendix E, CME Reference Data Notice 20240222. Remaining values are constructed.
    foreach (['QZNX2JD91QCG', 'QZK12RNSP6P6', 'QZ000000000M', 'QZLLLLLLLLL7',
        'QZ9999999990', 'QZZZZZZZZZZL', 'QZ00000000LG'] as $core) {
        $id = Outcome::of(fn () => Upi::parse($core));
        expect($id)->toBeInstanceOf(Upi::class);
        expect($id->value)->toBe($core)->and($id->value())->toBe($core)->and($id->compact())->toBe($core)
            ->and($id->format())->toBe($core)->and($id->format(UpiFormat::Raw))->toBe($core)
            ->and($id->format(UpiFormat::Masked))->toBe('************')->and((string) $id)->toBe($core)
            ->and(json_decode(json_encode($id, JSON_THROW_ON_ERROR)))->toBe($core)
            ->and(Upi::tryParse($core)?->compact())->toBe($core)->and(Upi::check($core))->toBeNull()
            ->and(Upi::isValid($core))->toBeTrue();
    }
    expect(Upi::corroboration())->toBe([Corroboration::Checksum]);
});

it('enforces the production QZ field, alphabet, significant zeros and tolerates no whitespace', function (): void {
    foreach (['', 'qznx2jd91qcg', 'QZNX2jD91QCG', "QZNX2JD91QCG\n", ' QZNX2JD91QCG',
        'QZ NX2JD91QCG', 'QZ-NX2JD91QCG', 'ＱZNX2JD91QCG', 'QZ00000000/0'] as $bad) {
        expect(Upi::check($bad))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (str_split('AEIOUY') as $excluded) {
        foreach ([2, 6, 10, 11] as $position) {
            $bad = substr_replace('QZ000000000M', $excluded, $position, 1);
            expect(Upi::check($bad))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
    foreach (['QZ00000000M', 'QZ0000000000M', str_repeat('0', 128)] as $bad) {
        expect(Upi::check($bad))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['ZZNX2JD91QCG', 'QXNX2JD91QCG', '00NX2JD91QCG'] as $bad) {
        expect(Upi::check($bad))->toBe(GenericInvalidReason::InvalidComponent);
    }
    expect(Upi::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
});

it('requires the single MOD 31,30 control for each UPI base code', function (): void {
    foreach (['QZNX2JD91QCG', 'QZ9999999990', 'QZ000000000M'] as $core) {
        foreach (str_split('0123456789BCDFGHJKLMNPQRSTVWXZ') as $symbol) {
            if ($symbol === $core[11]) {
                continue;
            }
            $bad = substr($core, 0, 11).$symbol;
            expect(Upi::check($bad))->toBe(GenericInvalidReason::InvalidChecksum)
                ->and(Upi::isValid($bad))->toBeFalse()->and(Upi::tryParse($bad))->toBeNull();
            expect(fn () => Upi::parse($bad))->toThrow(function (InvalidUpiException $e) use ($bad): void {
                expect($e->value)->toBe($bad)->and($e->getMessage())->not->toBe('')->not->toContain($bad);
            });
        }
    }
});

it('reproduces independently constructed UPI fixture sequences and verifies complete words', function (): void {
    foreach ([-42 => 'QZ276WCFQ4KF', -1 => 'QZV5PXTJNG40', 0 => 'QZ7064GJLMFN', 1 => 'QZL0HZZ8LPDG',
        7 => 'QZ01ZNHDF7JM', 35 => 'QZ0HPVC8CQTS', 42 => 'QZLFTN5H8LTD'] as $seed => $anchor) {
        expect(Outcome::of(fn () => Upi::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($anchor)
            ->and(Upi::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2099-12-31'))->compact())->toBe($anchor);
    }
    $digest = hash_init('sha256');
    for ($seed = -512; $seed < 512; $seed++) {
        $word = Upi::fake(seed: $seed)->compact();
        expect($word)->toMatch('/\AQZ[0-9B-DF-HJ-NP-TV-XZ]{10}\z/D');
        // Independent complete-word criterion. The final digit must give 2 after modular doubling.
        $remainder = 30;
        foreach (str_split($word) as $symbol) {
            $digit = strpos('0123456789BCDFGHJKLMNPQRSTVWXZ', $symbol);
            $remainder = (2 * (1 + ($remainder + $digit - 1) % 30)) % 31;
        }
        expect($remainder)->toBe(2);
        hash_update($digest, $word."\n");
    }
    expect(hash_final($digest))->toBe('7bf349dc6108082c3a12420cdbd62bbf3e95c40ec02ce38175f1e8a67560dcc5');
});

it('consumes global MT only for the implicit UPI fixture seed', function (): void {
    mt_srand(714);
    $seed = mt_rand(0, 0x7fffffff);
    $next = mt_rand();
    mt_srand(714);
    $explicit = Outcome::of(fn () => Upi::fake(seed: $seed)->compact());
    $implicit = Outcome::of(fn () => Upi::fake()->compact());
    expect($implicit)->toBeString()->toBe($explicit)->and(mt_rand())->toBe($next);
});
