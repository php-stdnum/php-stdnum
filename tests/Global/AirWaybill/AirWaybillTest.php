<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\AirWaybill;
use Stdnum\Global\AirWaybillFormat;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

beforeEach(function (): void {
    expect(class_exists(AirWaybill::class))->toBeTrue();
});

it('reads the Resolution 600a field and its printed groupings', function (): void {
    // IATA Resolution 606 bar-code examples (the piece-number suffix is a separate field).
    foreach (['77712345675', '77776543213', '77732176546',
        // Synthetic vectors isolate prefix independence, retained zeros, and the upper boundary.
        '12012345675', '00100000011', '00000000000', '99999999992'] as $canonical) {
        $prefix = substr($canonical, 0, 3);
        $serial = substr($canonical, 3);
        foreach (['', '-'] as $boundary) {
            foreach (['', ' '] as $space) {
                $input = $prefix.$boundary.substr($serial, 0, 4).$space.substr($serial, 4);
                $number = Outcome::of(fn () => AirWaybill::parse($input));
                expect($number)->toBeInstanceOf(AirWaybill::class);
                expect(Outcome::of(fn () => $number->value()))->toBe($canonical)
                    ->and($number->format(AirWaybillFormat::Separated))->toBe($prefix.'-'.$serial);
            }
        }
        $data = substr($canonical, 0, 10);
        foreach (range(0, 9) as $digit) {
            $expected = (string) $digit === $canonical[10] ? null : GenericInvalidReason::InvalidChecksum;
            expect(AirWaybill::check($data.$digit))->toBe($expected);
        }
    }
    expect(AirWaybill::corroboration())->toBe([Corroboration::Checksum]);
});

it('distinguishes length, alphabet and malformed separators from an invalid check digit', function (): void {
    foreach (['', '777 12345675', '777--12345675', '77-712345675', '777-12345 675',
        '777-1234  5675', '777–12345675', '777-1234567', 'ABC-12345675', '777-12345675-M',
        '777-１２３４５６７５', "777-1234\t5675", "77712345675\n", "\0007712345675", "7771234567\xff"] as $bad) {
        expect(AirWaybill::check($bad))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['7771234567', '777123456750', '7771234567500003', str_repeat('7', 128)] as $bad) {
        expect(AirWaybill::check($bad))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(AirWaybill::check(str_repeat('7', 129)))->toBe(InputRejection::TooLarge);
});

it('masks shipment tracking and protects canonical and malformed inputs', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(
        AirWaybill::class,
        '12012345675',
        '120-1234 5675',
        '120-1234 5671',
        GenericInvalidReason::InvalidChecksum
    )))->toBeNull();
    expect(array_values((array) AirWaybill::parse('12012345675'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('limits fixtures to the mock prefix and verifies every serial using long division', function (): void {
    // Independent JavaScript mulberry32 first draw, floor(u * 10000000), and n - 7*floor(n/7).
    foreach ([0 => '00026642921', 7 => '00001170470', 35 => '00000745371', 42 => '00060110374',
        -1 => '00089642265', -42 => '00008863061'] as $seed => $fixture) {
        expect(Outcome::of(fn () => AirWaybill::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($fixture)
            ->and(Outcome::of(fn () => AirWaybill::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2099-12-31'))->value()))->toBe($fixture);
    }
    $digest = hash_init('sha256');
    for ($seed = -1024; $seed < 1024; $seed++) {
        $value = Outcome::of(fn () => AirWaybill::fake(seed: $seed)->compact());
        expect($value)->toMatch('/\A000[0-9]{7}[0-6]\z/D');
        $remainder = 0;
        foreach (str_split(substr($value, 3, 7)) as $digit) {
            $partial = 10 * $remainder + (int) $digit;
            $remainder = $partial - 7 * intdiv($partial, 7);
        }
        expect($value[10])->toBe((string) $remainder);
        hash_update($digest, $value."\n");
    }
    expect(hash_final($digest))->toBe('cd6bb1cdde549c802ca5d28e5571d613febb53c4e499cc12c71718b631023862');
});

it('keeps explicit seeds local and consumes one global seed when omitted', function (): void {
    mt_srand(711);
    $seed = mt_rand(0, 0x7fffffff);
    $next = mt_rand();
    mt_srand(711);
    $explicit = Outcome::of(fn () => AirWaybill::fake(seed: $seed)->compact());
    $implicit = Outcome::of(fn () => AirWaybill::fake()->compact());
    expect($implicit)->toBe($explicit)->and(mt_rand())->toBe($next);
});
