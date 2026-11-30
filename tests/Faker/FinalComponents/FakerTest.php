<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\MX\Curp;
use Stdnum\MX\Rfc;
use Stdnum\PT\CitizenCard;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\TR\Mersis;
use Stdnum\TZ\Nin;

dataset('final component domains', [
    'mx.curp' => ['mx.curp', Curp::class],
    'mx.rfc' => ['mx.rfc', Rfc::class],
    'pt.citizen_card' => ['pt.citizen_card', CitizenCard::class],
    'tr.mersis' => ['tr.mersis', Mersis::class],
    'tz.nin' => ['tz.nin', Nin::class],
]);

it('matches independent component constructions, endpoints and seed sweeps', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $expected = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[$id];
    $now = new DateTimeImmutable('2026-06-15');
    foreach ($expected['anchors'] as [$seed, $hash]) {
        expect(Outcome::of(fn () => hash('sha256', $class::fake(seed: $seed, now: $now)->compact())))->toBe($hash);
    }
    $digest = hash_init('sha256');
    for ($seed = 0; $seed < 2000; $seed++) {
        $value = Outcome::of(fn () => $class::fake(seed: $seed, now: $now)->compact());
        expect(is_string($value) && $class::isValid($value))->toBeTrue();
        hash_update($digest, $value."\n");
    }
    expect(hash_final($digest))->toBe($expected['sweep_sha256']);
    foreach ($expected['clock'] ?? [] as [$day, $hash]) {
        $clock = new DateTimeImmutable(sprintf('1984-02-%02d 00:01 +14:00', $day));
        expect(Outcome::of(fn () => hash('sha256', $class::fake(seed: 394144346, now: $clock)->compact())))->toBe($hash);
    }
    if (isset($expected['clock'])) {
        mt_srand(918);
        $untouched = mt_rand();
        mt_srand(918);
        expect(fn () => $class::fake(now: new DateTimeImmutable('1984-01-31')))->toThrow(InvalidArgumentException::class)
            ->and(mt_rand())->toBe($untouched);
    }
})->with('final component domains');

it('preserves local and global RNG and default disclosure for generated components', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    foreach ([[-42, 4294967254], [PHP_INT_MIN, 0], [PHP_INT_MAX, 4294967295]] as [$signed, $wrapped]) {
        mt_srand(1489);
        $untouched = mt_rand();
        mt_srand(1489);
        expect($class::fake(seed: $signed)->compact() === $class::fake(seed: $wrapped)->compact())->toBeTrue()
            ->and(mt_rand())->toBe($untouched);
    }
    foreach ([[], ['seed' => null]] as $options) {
        mt_srand(5342);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $next = mt_rand();
        mt_srand(5342);
        $number = $class::fake(...$options);
        expect(mt_rand())->toBe($next)->and($number->compact() === $class::fake(seed: $seed)->compact())->toBeTrue();
        $display = $number->compact();
        expect($number->format() === $display)->toBeTrue()->and((string) $number === $display)->toBeTrue()
            ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR)) === $display)->toBeTrue();
        if ($id !== 'mx.rfc') {
            expect($number->__debugInfo())->toBe([])->and(unserialize(serialize($number))->compact())->toBe($number->compact());
        }
    }
})->with('final component domains');
