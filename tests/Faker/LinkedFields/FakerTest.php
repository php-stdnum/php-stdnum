<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BA\Jib;
use Stdnum\Contract\Fakeable;
use Stdnum\GT\Cui;
use Stdnum\IN\Pan;
use Stdnum\Registry\Registry;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

dataset('bounded linked fields', [
    'ba.vat' => ['ba.vat', '/\A200[0-9]{5}000[0-9]\z/D'],
    'eg.national_id' => ['eg.national_id', '/\A30402(?:0[1-9]|1[0-9]|2[0-9])01[0-9]{3}1[0-9]\z/D'],
    'es.referencia_catastral' => ['es.referencia_catastral', '/\A13077A018(?!00000)[0-9]{5}0000--\z/D'],
    'gt.passport' => ['gt.passport', '/\A[0-9]{9}\z/D'],
    'id.npwp' => ['id.npwp', '/\A12[0-9]{7}072000\z/D'],
    'in.gstin' => ['in.gstin', '/\A22[A-Z]{3}CA(?!0000)[0-9]{4}[A-Z]1Z[0-9A-Z]\z/D'],
]);

it('constructs the bounded native profile from the independent component stream', function (string $id, string $pattern): void {
    $class = Registry::resolve($id)['class'];
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $expected = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[$id];
    $clock = new DateTimeImmutable('2026-06-15 00:01 +14:00');
    foreach ($expected['anchors'] as [$seed, $hash]) {
        $raw = Outcome::of(fn () => $class::fake(seed: $seed, now: $clock)->compact());
        expect(is_string($raw) && hash('sha256', $raw) === $hash)->toBeTrue();
        if ($id === 'ba.vat') {
            expect('4'.$raw === Jib::fake(seed: $seed)->compact())->toBeTrue();
        } elseif ($id === 'gt.passport') {
            expect($raw.'0101' === Cui::fake(seed: $seed)->compact())->toBeTrue();
        } elseif ($id === 'in.gstin') {
            expect(substr($raw, 2, 10) === Pan::fake(seed: $seed)->compact())->toBeTrue();
        }
    }
    $digest = hash_init('sha256');
    for ($seed = 0; $seed < 2000; $seed++) {
        $raw = Outcome::of(fn () => $class::fake(seed: $seed, now: $clock)->compact());
        expect(is_string($raw) && preg_match($pattern, $raw) === 1 && $class::check($raw) === null)->toBeTrue();
        hash_update($digest, $raw."\n");
    }
    expect(hash_final($digest))->toBe($expected['sweep_sha256']);

    foreach ($expected['clocks'] ?? [] as [$day, $seed, $hash]) {
        foreach ([' 00:01 +14:00', ' 23:59 -11:00'] as $offset) {
            $result = Outcome::of(fn () => $class::fake(seed: $seed, now: new DateTimeImmutable($day.$offset))->compact());
            expect(is_string($result) && hash('sha256', $result) === $hash)->toBeTrue();
        }
    }
})->with('bounded linked fields');

it('preserves randomness, clock and disclosure for the bounded field profile', function (string $id): void {
    $class = Registry::resolve($id)['class'];
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $clock = new DateTimeImmutable('2026-06-15 UTC');
    $other = new DateTimeImmutable($id === 'eg.national_id' ? '2004-02-29 UTC' : '1700-01-01 UTC');
    foreach ([-42, 0, 42, 4294967338, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(5083);
        $untouched = [mt_rand(), mt_rand()];
        mt_srand(5083);
        $first = $class::fake(seed: $seed, now: $clock);
        $wrapped = $class::fake(seed: $seed & 0xFFFFFFFF, now: $other);
        expect($first->compact() === $wrapped->compact())->toBeTrue()->and([mt_rand(), mt_rand()])->toBe($untouched);
    }
    foreach ([[], ['seed' => null]] as $options) {
        mt_srand(5083);
        $selected = mt_rand(0, 0x7FFFFFFF);
        $following = [mt_rand(), mt_rand()];
        mt_srand(5083);
        $number = $class::fake(...$options);
        expect([mt_rand(), mt_rand()])->toBe($following)
            ->and($number->compact() === $class::fake(seed: $selected)->compact())->toBeTrue();
        $display = $number->compact();
        expect($number->format() === $display)->toBeTrue()
            ->and((string) $number === $display)->toBeTrue()
            ->and(json_encode($number, JSON_THROW_ON_ERROR) === json_encode($display, JSON_THROW_ON_ERROR))->toBeTrue();
        if ($id !== 'in.gstin') {
            expect($number->__debugInfo())->toBe([])->and(unserialize(serialize($number))->compact())->toBe($number->compact());
        }
    }
    if ($id === 'eg.national_id') {
        foreach ([[], ['seed' => null], ['seed' => 42]] as $options) {
            mt_srand(5083);
            $untouched = mt_rand();
            mt_srand(5083);
            expect(fn () => $class::fake(...[...$options, 'now' => new DateTimeImmutable('2004-01-31 23:59 -11:00')]))
                ->toThrow(InvalidArgumentException::class)->and(mt_rand())->toBe($untouched);
        }
    }
})->with('bounded linked fields');
