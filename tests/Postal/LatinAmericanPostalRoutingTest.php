<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;

// Authority examples and synthetic component boundaries are documented in the country identifier references.
dataset('Latin American third-batch postal systems', [
    'Ecuadorian postal code' => [Stdnum\EC\CodigoPostal::class, '090306', '090306', ['010101', '240101', '092411', '091501', '180204', '900001', '900004', '241499', '900099', '019999'], ['000101', '250101', '890101', '910101', '900101', '900000', '010001', '010100'], ['010127', '010160', '010109', '010198']],
    'Uruguayan postal code' => [Stdnum\UY\CodigoPostal::class, '15600', '15600', ['11000', '15400', '91000'], [], ['11266', '11601', '11088', '11982']],
    'Costa Rican postal code' => [Stdnum\CR\CodigoPostal::class, '40501', '40501', ['40601', '10102', '70101', '10101', '79999'], ['09999', '80101', '90101'], ['10127', '10160', '10109', '10198']],
    'Venezuelan postal zone' => [Stdnum\VE\ZonaPostal::class, '1010', '1010', ['3028', '8011', '2201', '1020'], [], ['1026', '1060', '1008', '1098']],
]);

it('preserves the Latin American third-batch postal systems field across compact, printed and public representations', function (string $class, string $raw, string $display, array $other): void {
    expect(class_exists($class))->toBeTrue();
    $corroboration = in_array($class, [Stdnum\CR\CodigoPostal::class, Stdnum\EC\CodigoPostal::class], true) ? [Corroboration::RegionTable] : [];
    foreach ([$raw, $display] as $input) {
        expect($class::check($input))->toBeNull();
        $code = $class::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and($class::corroboration())->toBe($corroboration);
    }
    foreach ($other as $sample) {
        expect($class::check($sample))->toBeNull();
    }
})->with('Latin American third-batch postal systems');

it('rejects malformed Latin American third-batch postal systems fields with the corresponding typed reason', function (string $class, string $raw, string $display, array $other, array $components): void {
    expect(class_exists($class))->toBeTrue();
    foreach (['', '＋'.$raw, ' '.$raw, $raw."\n", str_repeat('２', strlen($raw)), 'XX-'.$raw, '0.00'] as $sample) {
        expect($class::check($sample))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach ([substr($raw, 1), '1'.$raw] as $sample) {
        expect($class::check($sample))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (range(0, strlen($raw)) as $index) {
        $sample = substr($raw, 0, $index).' '.substr($raw, $index);
        if ($sample !== $display) {
            expect($class::tryParse($sample))->toBeNull();
        }
    }
    foreach ($components as $sample) {
        expect($class::check($sample))->toBe(GenericInvalidReason::InvalidComponent);
    }
    expect($class::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
})->with('Latin American third-batch postal systems');

it('retains the Latin American third-batch postal systems seeded sequence, width and clock independence', function (string $class, string $raw, string $display, array $other, array $components, array $anchors): void {
    expect(class_exists($class))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362], $anchors) as $seed => $expected) {
        expect(fn () => $class::fake(seed: $seed))->not->toThrow(InvalidNumberException::class);
        expect($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and($class::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
})->with('Latin American third-batch postal systems');
