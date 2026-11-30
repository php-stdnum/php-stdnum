<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Bsb;
use Stdnum\CA\BcPst;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\IE\CroCompanyNumber;
use Stdnum\IN\Llpin;
use Stdnum\IN\Udyam;
use Stdnum\NG\Rc;
use Stdnum\PL\Krs;
use Stdnum\US\Cage;
use Stdnum\ZA\EnterpriseRegistrationNumber;

dataset('commercial lexical domains', [
    'au.bsb' => ['au.bsb', Bsb::class, '/\A[0-9]{6}\z/'],
    'ca.bc_pst' => ['ca.bc_pst', BcPst::class, '/\APST[0-9]{8}\z/'],
    'ie.cro_company_number' => ['ie.cro_company_number', CroCompanyNumber::class, '/\A[1-9][0-9]{3,5}\z/'],
    'in.llpin' => ['in.llpin', Llpin::class, '/\A[A-Z]{3}[0-9]{4}\z/'],
    'in.udyam' => ['in.udyam', Udyam::class, '/\AUDYAM[A-Z]{2}[0-9]{9}\z/'],
    'ng.rc' => ['ng.rc', Rc::class, '/\A[0-9]{7}\z/'],
    'pl.krs' => ['pl.krs', Krs::class, '/\A[0-9]{10}\z/'],
    'us.cage' => ['us.cage', Cage::class, '/\A[0-9][0-9A-HJ-NP-Z]{3}[0-9]\z/'],
    'za.enterprise_registration_number' => ['za.enterprise_registration_number', EnterpriseRegistrationNumber::class, '/\A2005[0-9]{6}06\z/'],
]);

it('constructs the independent commercial lexical endpoints and complete seed sweep', function (string $id, string $class, string $grammar): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $expectations = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[$id];
    foreach ($expectations['endpoints'] as [$seed, $expected]) {
        expect($class::check($expected))->toBeNull();
        expect($class::fake(seed: $seed)->compact() === $expected)->toBeTrue();
    }

    $digest = hash_init('sha256');
    for ($seed = 0; $seed < 2000; $seed++) {
        $number = $class::fake(seed: $seed);
        $value = $number->compact();
        expect($number::class)->toBe($class)
            ->and(preg_match($grammar, $value))->toBe(1)
            ->and($class::check($value))->toBeNull();
        hash_update($digest, $value."\n");
    }
    expect(hash_final($digest))->toBe($expectations['sweep_sha256']);
})->with('commercial lexical domains');

it('preserves commercial fixture clocks, seed wrapping, global draws and disclosure', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $past = new DateTimeImmutable('1700-01-01');
    $future = new DateTimeImmutable('2300-12-31');
    foreach ([[-42, 4294967254], [42, 4294967338], [PHP_INT_MIN, 0], [PHP_INT_MAX, 4294967295]] as [$first, $wrapped]) {
        mt_srand(8701);
        $untouched = mt_rand();
        mt_srand(8701);
        $left = $class::fake(seed: $first, now: $past);
        $right = $class::fake($wrapped, $future);
        expect($left->compact() === $right->compact())->toBeTrue()
            ->and(mt_rand())->toBe($untouched);
    }
    foreach ([[], ['seed' => null]] as $options) {
        mt_srand(8701);
        $selected = mt_rand(0, 0x7FFFFFFF);
        $after = mt_rand();
        mt_srand(8701);
        $number = $class::fake(...$options);
        expect(mt_rand())->toBe($after)
            ->and($number->compact() === $class::fake(seed: $selected)->compact())->toBeTrue();

        $display = $number->compact();
        if ($number instanceof SensitiveIdentifier) {
            expect(unserialize(serialize($number))->compact())->toBe($number->compact());
        }
        expect($number->format() === $display)->toBeTrue()
            ->and((string) $number === $display)->toBeTrue()
            ->and($number->jsonSerialize() === $display)->toBeTrue();
    }
})->with('commercial lexical domains');
