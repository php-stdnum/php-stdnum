<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Registry\Registry;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

dataset('civil and business profile references', [
    'de.personalausweis', 'gh.organisational_tin', 'ke.pin', 'my.nric', 'th.moa', 'tt.bir', 'tw.tax_code',
    'cn.ric', 'ee.isikukood', 'id.nik', 'me.jmbg', 'mk.jmbg', 'rs.jmbg', 'za.idnr',
]);

it('matches the independent civil or business profile at endpoints and across the seed stream', function (string $id): void {
    $class = Registry::resolve($id)['class'];
    $fixture = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[$id];
    $now = new DateTimeImmutable('2026-06-15 00:01 +14:00');
    expect(is_a($class, Fakeable::class, true))->toBeTrue();
    foreach ($fixture['vectors'] as [$seed, $expected]) {
        expect(Outcome::of(fn () => $class::fake(seed: $seed, now: $now)->compact() === $expected))->toBeTrue();
    }

    if (isset($fixture['clocks'])) {
        foreach ($fixture['clocks'] as [$date, $seed, $expected]) {
            $clock = new DateTimeImmutable($date.' 00:01 +14:00');
            expect(Outcome::of(fn () => $class::fake(seed: $seed, now: $clock)->compact() === $expected))->toBeTrue();
        }
        expect(fn () => $class::fake(seed: 42, now: new DateTimeImmutable('1799-12-31 23:58 -11:00')))->toThrow(InvalidArgumentException::class);
    }

    $digest = hash_init('sha256');
    for ($seed = 0; $seed < 2000; $seed++) {
        $number = Outcome::of(fn () => $class::fake(seed: $seed, now: $now));
        expect($number)->toBeInstanceOf($class);
        hash_update($digest, $number->compact()."\n");
    }
    expect(hash_final($digest))->toBe($fixture['sweep_sha256']);
})->with('civil and business profile references');
