<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\CY\Vat as CyVat;
use Stdnum\MT\Vat as MtVat;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\TR\TcKimlik;

dataset('finite parser completions', [
    'cy.vat' => ['cy.vat', CyVat::class],
    'mt.vat' => ['mt.vat', MtVat::class],
    'tr.tckimlik' => ['tr.tckimlik', TcKimlik::class],
]);

it('constructs the independent body endpoints, terminal boundaries and seed sweep', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $expected = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[$id];

    foreach ($expected['anchors'] as [$seed, $hash]) {
        expect(Outcome::of(fn () => hash('sha256', $class::fake(seed: $seed)->compact())))->toBe($hash);
    }
    $digest = hash_init('sha256');
    for ($seed = 0; $seed < 2000; $seed++) {
        $value = Outcome::of(fn () => $class::fake(seed: $seed)->compact());
        expect(is_string($value) && $class::isValid($value))->toBeTrue();
        if ($id === 'tr.tckimlik') {
            expect($value[0])->toBe('3');
        }
        hash_update($digest, $value."\n");
    }
    expect(hash_final($digest))->toBe($expected['sweep_sha256']);
})->with('finite parser completions');

it('keeps native seed, clock and disclosure contracts for completed values', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $past = new DateTimeImmutable('1700-01-01');
    $future = new DateTimeImmutable('2300-12-31');
    foreach ([[-42, 4294967254], [42, 4294967338], [PHP_INT_MIN, 0], [PHP_INT_MAX, 4294967295]] as [$seed, $wrapped]) {
        mt_srand(5083);
        $untouched = mt_rand();
        mt_srand(5083);
        $first = $class::fake(seed: $seed, now: $past);
        $second = $class::fake(seed: $wrapped, now: $future);
        expect($first->compact() === $second->compact())->toBeTrue()->and(mt_rand())->toBe($untouched);
    }
    foreach ([[], ['seed' => null]] as $options) {
        mt_srand(5083);
        $selected = mt_rand(0, 0x7FFFFFFF);
        $after = mt_rand();
        mt_srand(5083);
        $number = $class::fake(...$options);
        expect(mt_rand())->toBe($after)
            ->and($number->compact() === $class::fake(seed: $selected)->compact())->toBeTrue();
        $display = $number->compact();
        expect($number->format() === $display)->toBeTrue()
            ->and((string) $number === $display)->toBeTrue()
            ->and(json_encode($number, JSON_THROW_ON_ERROR) === json_encode($display, JSON_THROW_ON_ERROR))->toBeTrue();
        if ($id === 'tr.tckimlik') {
            expect($number->__debugInfo())->toBe([])
                ->and(unserialize(serialize($number))->compact())->toBe($number->compact());
        }
    }
})->with('finite parser completions');

it('admits one letter per Cypriot body and admits only congruent pairs for the Maltese body', function (): void {
    foreach (['00000000', '12000000', '60000000', '99999999'] as $body) {
        $matches = array_filter(range('A', 'Z'), static fn (string $letter): bool => CyVat::isValid($body.$letter));
        expect($matches)->toHaveCount(1);
    }
    foreach (['000000', '000001', '100000', '999999'] as $body) {
        $matches = [];
        foreach (range(0, 99) as $pair) {
            if (MtVat::isValid($body.sprintf('%02d', $pair))) {
                $matches[] = $pair;
            }
        }
        $weighted = array_sum(array_map(static fn (int $w, string $d): int => $w * (int) $d, [3, 4, 6, 7, 8, 9], str_split($body)));
        $least = (37 - ($weighted % 37)) % 37;
        expect($matches === range($least, 99, 37))->toBeTrue();
    }
});

it('admits exactly the five predicted endings for Turkish endpoint bodies of either parity', function (): void {
    foreach (['300000000', '300000001', '399999998', '399999999'] as $body) {
        $sum = array_sum(str_split($body));
        $matches = [];
        foreach (range(0, 99) as $pair) {
            if (TcKimlik::isValid($body.sprintf('%02d', $pair))) {
                $matches[] = $pair;
            }
        }
        $expected = [];
        foreach (range($sum % 2, 9, 2) as $tenth) {
            $expected[] = 10 * $tenth + ($sum + $tenth) % 10;
        }
        expect($matches === $expected)->toBeTrue();
    }
});
