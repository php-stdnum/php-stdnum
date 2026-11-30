<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;

// First pair per country comes from its postal operator or UPU country sheet,
// with additional published examples and synthetic structural boundaries in
// the corresponding identifier profiles. These are stand-alone routing codes, without holder data.
dataset('national numeric postal profiles', [
    'Italian CAP' => [Stdnum\IT\Cap::class, '00122', '00122', ['00120', '47890', '47891', '26844', '00144', '47521'], ['00222', '00322', '00422', '00622', '00722']],
    'Polish PNA' => [Stdnum\PL\Pna::class, '00950', '00-950', ['00-940', '05-470', '10-900'], []],
    'Belgian postcode' => [Stdnum\BE\Postcode::class, '0612', '0612', ['2610', '1005', '1049'], []],
    'Swiss PLZ' => [Stdnum\CH\Plz::class, '2544', '2544', ['1000', '3436', '9489', '9999'], ['0999', '0000']],
    'Australian postcode' => [Stdnum\AU\Postcode::class, '0800', '0800', ['0801', '2060', '2899'], []],
    'Japanese postcode' => [Stdnum\JP\Postcode::class, '1120001', '112-0001', ['154-0023', '350-1106', '0000001'], []],
    'Indian PIN' => [Stdnum\IN\Pin::class, '110003', '110 003', ['110 201', '400 001', '110034', '908700', '100000', '999999'], ['099999', '000000']],
    'Brazilian CEP' => [Stdnum\BR\Cep::class, '85070200', '85070-200', ['70002-900', '01311-000', '01001000'], []],
    'Portuguese código postal' => [Stdnum\PT\CodigoPostal::class, '2725079', '2725-079', ['6160-152', '2500-663', '9000-001'], ['0000-001', '0999999']],
    'Czech PSČ' => [Stdnum\CZ\Psc::class, '10000', '100 00', ['251 66', '378 07', '79862', '79999'], ['09999', '80000', '99999']],
]);

it('parses the postal authority vectors and preserves the public string surfaces', function (string $class, string $raw, string $display, array $other, array $badComponent): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([$raw, $display] as $input) {
        $value = $class::parse($input);
        expect($value->value)->toBe($raw)
            ->and($value->value())->toBe($raw)
            ->and($value->compact())->toBe($raw)
            ->and((string) $value)->toBe($raw)
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($value->format())->toBe($raw)
            ->and($value->format(PostalFormat::Raw))->toBe($raw)
            ->and($value->format(PostalFormat::Separated))->toBe($display)
            ->and($value->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and($class::tryParse($input)?->compact())->toBe($raw)
            ->and($class::check($input))->toBeNull()
            ->and($class::corroboration())->toBe([]);
    }
    foreach ($other as $input) {
        expect($class::isValid($input))->toBeTrue();
    }
    foreach ($badComponent as $input) {
        expect($class::check($input))->toBe(GenericInvalidReason::InvalidComponent);
    }
})->with('national numeric postal profiles');

it('rejects changes to numeric postal widths, alphabets and presentation boundaries', function (string $class, string $raw, string $display): void {
    expect(class_exists($class))->toBeTrue();
    foreach (['', ' '.$raw, $raw.' ', $raw."\n", '+'.$raw, '〒'.$raw, '１'.substr($raw, 1), "0\0".$raw] as $invalid) {
        expect($class::check($invalid))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['-', ' ', '.', '/', " ", '–'] as $separator) {
        for ($position = 0; $position <= strlen($raw); $position++) {
            $invalid = substr($raw, 0, $position).$separator.substr($raw, $position);
            if ($invalid !== $display) {
                expect($class::tryParse($invalid))->toBeNull();
            }
        }
    }
    foreach ([substr($raw, 1), '0'.$raw] as $invalid) {
        expect($class::check($invalid))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect($class::check(str_repeat('!', 129)))->toBe(InputRejection::TooLarge);
    try {
        $class::parse('BAD!');
        test()->fail('A foreign alphabet was accepted.');
    } catch (InvalidNumberException $exception) {
        $parts = explode('\\', $class);
        expect($exception::class)->toBe($parts[0].'\\'.$parts[1].'\\Invalid'.$parts[2].'Exception')
            ->and($exception->value)->toBe('BAD!')
            ->and($exception->getMessage())->not->toContain('BAD!');
    }
})->with('national numeric postal profiles');

it('reproduces the signed-seed numeric postal Faker anchors independently of the clock', function (string $class, array $expected): void {
    expect(class_exists($class))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362], $expected) as $seed => $digits) {
        expect($class::fake(seed: $seed)->compact())->toBe($digits)
            ->and($class::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($digits)
            ->and($class::fake(seed: $seed + 4294967296)->compact())->toBe($digits)
            ->and($class::isValid($digits))->toBeTrue();
    }
})->with([
    [Stdnum\IT\Cap::class, ['26022', '60585', '08121', '98542']],
    [Stdnum\PL\Pna::class, ['26642', '60110', '08863', '98277']],
    [Stdnum\BE\Postcode::class, ['2664', '6011', '0886', '9827']],
    [Stdnum\CH\Plz::class, ['3397', '6409', '1797', '9844']],
    [Stdnum\AU\Postcode::class, ['2664', '6011', '0886', '9827']],
    [Stdnum\JP\Postcode::class, ['2664292', '6011037', '0886306', '9827743']],
    [Stdnum\IN\Pin::class, ['339786', '640993', '179767', '984496']],
    [Stdnum\BR\Cep::class, ['27376491', '60509271', '09774430', '98294665']],
    [Stdnum\PT\CodigoPostal::class, ['3397862', '6409933', '1797675', '9844969']],
    [Stdnum\CZ\Psc::class, ['28650', '52077', '16204', '78794']],
]);
