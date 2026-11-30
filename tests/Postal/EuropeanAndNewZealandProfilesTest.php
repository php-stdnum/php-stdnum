<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;

// The first values are authority examples. The last two lists are synthetic
// component boundaries and independently computed mulberry32 seed anchors.
dataset('European and New Zealand postal profiles', [
    'Danish postnummer' => [Stdnum\DK\Postnummer::class, '0800', '0800', ['0555', '0999', '8660'], [], ['2664', '6011', '0886', '9827']],
    'Finnish postinumero' => [Stdnum\FI\Postinumero::class, '00550', '00550', ['00101', '00380', '22100', '97999'], [], ['26640', '60110', '08860', '98270']],
    'Norwegian postnummer' => [Stdnum\NO\Postnummer::class, '0025', '0025', ['0107', '0161', '5637', '9672'], [], ['2664', '6011', '0886', '9827']],
    'New Zealand postcode' => [Stdnum\NZ\Postcode::class, '6011', '6011', ['1112', '8110', '6149', '5045', '7692', '0123'], [], ['2664', '6011', '0886', '9827']],
    'Hungarian irányítószám' => [Stdnum\HU\Iranyitoszam::class, '1037', '1037', ['2380', '1540', '1000', '9999'], ['0000', '0999'], ['3397', '6409', '1797', '9844']],
    'Slovak PSČ' => [Stdnum\SK\Psc::class, '05806', '058 06', ['010 01', '960 01', '917 01', '810 02', '00000', '99999'], ['10000', '20000', '30000', '40000', '50000', '60000', '79999'], ['02664', '06011', '00886', '09827']],
    'Greek postal code' => [Stdnum\GR\Tk::class, '15124', '151 24', ['151 10', '101 88'], [], ['15126', '15160', '15108', '15198']],
    'Bulgarian national postcode' => [Stdnum\BG\Postcode::class, '4000', '4000', ['1680', '1612', '3264', '1606', '1000', '9999'], ['0000', '0999'], ['3397', '6409', '1797', '9844']],
    'Croatian poštanski broj' => [Stdnum\HR\PostanskiBroj::class, '10000', '10000', ['10001', '52341', '21001', '51260'], [], ['10026', '10060', '10008', '10098']],
]);

it('preserves the national routing field across compact, printed and public representations', function (string $class, string $raw, string $display, array $other): void {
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
})->with('European and New Zealand postal profiles');

it('rejects malformed country fields with the corresponding typed reason', function (string $class, string $raw, string $display, array $other, array $components): void {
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
})->with('European and New Zealand postal profiles');

it('retains the numeric country-specific seeded sequence, width and clock independence', function (string $class, string $raw, string $display, array $other, array $components, array $anchors): void {
    expect(class_exists($class))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362], $anchors) as $seed => $expected) {
        expect(fn () => $class::fake(seed: $seed))->not->toThrow(InvalidNumberException::class);
        expect($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and($class::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
})->with('European and New Zealand postal profiles');
