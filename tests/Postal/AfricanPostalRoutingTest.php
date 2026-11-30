<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;

// Authority examples and synthetic component boundaries are documented in the country identifier references.
dataset('African third-batch postal systems', [
    'Moroccan postal code' => [Stdnum\MA\CodePostal::class, '10000', '10000', ['52000', '20370', '25005', '10005'], [], ['10260', '10600', '10080', '10980']],
    'Egyptian geographic postcode' => [Stdnum\EG\Postcode::class, '3759914', '3759914', ['1062261'], [], ['3759927', '3759960', '3759909', '3759998']],
    'Nigerian conventional postcode' => [Stdnum\NG\Postcode::class, '900001', '900001', ['200212', '370104', '320005', '320105', '320215'], [], ['320226', '320260', '320208', '320298']],
    'Kenyan post office code' => [Stdnum\KE\Postcode::class, '00100', '00100', ['20100'], [], ['00126', '00160', '00108', '00198']],
    'Tunisian postal code' => [Stdnum\TN\CodePostal::class, '1002', '1002', ['8170', '8129', '3100', '2032', '2036'], [], ['1026', '1060', '1008', '1098']],
    'Algerian postal code' => [Stdnum\DZ\CodePostal::class, '16027', '16027', ['40304'], [], ['16026', '16060', '16008', '16098']],
]);

it('preserves the African third-batch postal systems field across compact, printed and public representations', function (string $class, string $raw, string $display, array $other): void {
    expect(class_exists($class))->toBeTrue();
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
            ->and($class::corroboration())->toBe([]);
    }
    foreach ($other as $sample) {
        expect($class::check($sample))->toBeNull();
    }
})->with('African third-batch postal systems');

it('rejects malformed African third-batch postal systems fields with the corresponding typed reason', function (string $class, string $raw, string $display, array $other, array $components): void {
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
})->with('African third-batch postal systems');

it('retains the African third-batch postal systems seeded sequence, width and clock independence', function (string $class, string $raw, string $display, array $other, array $components, array $anchors): void {
    expect(class_exists($class))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362], $anchors) as $seed => $expected) {
        expect(fn () => $class::fake(seed: $seed))->not->toThrow(InvalidNumberException::class);
        expect($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and($class::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
})->with('African third-batch postal systems');
