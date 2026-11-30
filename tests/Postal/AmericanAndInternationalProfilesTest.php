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

// The national sheets and operator specimens for these fields are identified
// in the corresponding identifier profiles. Additional boundaries are synthetic.
dataset('American and international routing fields', [
    'Mexico' => [Stdnum\MX\CodigoPostal::class, '02860', '77520', ['00001', '99999'], ['27376', '60509', '09774', '98294']],
    'Argentina' => [Stdnum\AR\Cpa::class, 'C1000WAE', 'Y5900FNF', ['a1000abc', 'Z9999IOZ'], ['G1002FDM', 'Q5034WRE', 'C3146FXK', 'Z6034LKB']],
    'Chile' => [Stdnum\CL\CodigoPostal::class, '8720019', '8340648', ['0000001', '9999999'], ['3397862', '6409933', '1797675', '9844969']],
    'Colombia' => [Stdnum\CO\CodigoPostal::class, '050001', '111711', ['578986', '059099', '233057'], ['112397', '115409', '110797', '118844']],
    'Peru' => [Stdnum\PE\Cpn::class, '01001', '15082', ['15074', '01000', '25899'], ['07000', '16403', '03214', '25503']],
    'Türkiye' => [Stdnum\TR\PostaKodu::class, '06101', '06850', ['00001', '99010'], ['06266', '06601', '06088', '06982']],
    'South Africa' => [Stdnum\ZA\Postcode::class, '0083', '0001', ['0000', '9999'], ['2664', '6011', '0886', '9827']],
    'Indonesia' => [Stdnum\ID\KodePos::class, '40198', '40115', ['00001', '99999'], ['33978', '64099', '17976', '98449']],
    'Philippines' => [Stdnum\PH\ZipCode::class, '1008', '1050', ['1011', '3811', '0400'], ['2664', '6011', '0886', '9827']],
]);

it('preserves the national routing text and its public presentations', function (string $class, string $raw, string $alternate, array $other): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([$raw, $alternate, ...$other] as $input) {
        expect($class::check($input))->toBeNull();
        $value = $class::parse($input);
        $canonical = strtoupper($input);
        expect($value->value)->toBe($canonical)
            ->and($value->value())->toBe($canonical)
            ->and($value->compact())->toBe($canonical)
            ->and((string) $value)->toBe($canonical)
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($value->format())->toBe($canonical)
            ->and($value->format(PostalFormat::Separated))->toBe($canonical)
            ->and($value->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and($class::isValid($input))->toBeTrue()
            ->and($class::tryParse($input)?->compact())->toBe($canonical);
    }
    $regions = in_array($class, [Stdnum\AR\Cpa::class, Stdnum\PE\Cpn::class], true);
    expect($class::corroboration())->toBe($regions ? [Corroboration::RegionTable] : []);
})->with('American and international routing fields');

it('checks the length, alphabet and bounded input of the routing field', function (string $class, string $raw): void {
    expect(class_exists($class))->toBeTrue();
    foreach (['', ' '.$raw, $raw.'-', $raw."\n", '０'.substr($raw, 1), "0\0".$raw] as $input) {
        expect($class::check($input))->toBe(GenericInvalidReason::InvalidFormat)
            ->and($class::tryParse($input))->toBeNull();
    }
    foreach ([substr($raw, 1), $raw.'0'] as $input) {
        expect($class::check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach ([' ', '-', '.', '/'] as $separator) {
        for ($position = 1; $position < strlen($raw); $position++) {
            expect($class::isValid(substr($raw, 0, $position).$separator.substr($raw, $position)))->toBeFalse();
        }
    }
    expect($class::check(str_repeat('!', 129)))->toBe(InputRejection::TooLarge);
    try {
        $class::parse('BAD!');
        test()->fail('The malformed field passed.');
    } catch (InvalidNumberException $exception) {
        $parts = explode('\\', $class);
        expect($exception::class)->toBe($parts[0].'\\'.$parts[1].'\\Invalid'.$parts[2].'Exception')
            ->and($exception->value)->toBe('BAD!')
            ->and($exception->getMessage())->not->toContain('BAD!');
    }
})->with('American and international routing fields');

it('matches independent postal generation anchors across seeds and clocks', function (string $class, string $raw, string $alternate, array $other, array $anchors): void {
    expect(class_exists($class))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362], $anchors) as $seed => $expected) {
        expect(fn () => $class::fake(seed: $seed))->not->toThrow(InvalidNumberException::class);
        expect($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and($class::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
})->with('American and international routing fields');

it('checks the Argentine province table independently from the locality and block fields', function (): void {
    expect(class_exists(Stdnum\AR\Cpa::class))->toBeTrue();
    foreach (str_split('ABCDEFGHJKLMNPQRSTUVWXYZ') as $province) {
        expect(Stdnum\AR\Cpa::isValid($province.'1234ABC'))->toBeTrue();
    }
    foreach (['I1234ABC', 'O1234ABC'] as $input) {
        expect(Stdnum\AR\Cpa::check($input))->toBe(GenericInvalidReason::InvalidComponent);
    }
    foreach (['11234ABC', 'A123AABC', 'A1234AB1', 'C1234AÑA'] as $input) {
        expect(Stdnum\AR\Cpa::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    expect(Stdnum\AR\Cpa::check('1000'))->toBe(GenericInvalidReason::InvalidLength);
});

it('checks the Peruvian department and routing zone independently', function (): void {
    expect(class_exists(Stdnum\PE\Cpn::class))->toBeTrue();
    foreach (['00000', '26000', '01900', '25999'] as $input) {
        expect(Stdnum\PE\Cpn::check($input))->toBe(GenericInvalidReason::InvalidComponent);
    }
});
