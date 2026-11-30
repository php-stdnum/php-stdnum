<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

// Postal-authority examples and synthetic boundaries for the corresponding identifier profiles.
dataset('national postal fields for the final first group', [
    'AF' => [Stdnum\AF\Postcode::class, Stdnum\AF\InvalidPostcodeException::class, '100208', '100208', ['100501', '106401', '265101', '385301', '100101', '439999', '105001', '105101'], ['10-02-08'], ['090101', '440101', '100001', '100100'], true, ['190123', '304585', '132422', '435643', '416335', '431264']],
    'PS' => [Stdnum\PS\Postcode::class, Stdnum\PS\InvalidPostcodeException::class, 'P6100154', 'P6100154', ['P100', 'P999', 'P126', 'P144', 'P8000000', 'P9999999'], ['P126xxxx', '6100154', 'P610 0154'], ['P099', 'P0000000'], true, ['P6102664', 'P6106011', 'P6100886', 'P6109827', 'P6109182', 'P6109999']],
    'CD' => [Stdnum\CD\CodePostal::class, Stdnum\CD\InvalidCodePostalException::class, '1003071', '1003071', ['1004131', '3202011', '7101011', '7101020', '0000000'], ['10 03 07 1'], [], false, ['1003271', '1003601', '1003091', '1003981', '1003911', '1003991']],
    'MW' => [Stdnum\MW\Postcode::class, Stdnum\MW\InvalidPostcodeException::class, '312225', '312225', ['101100', '101109', '206101', '102010', '300000', '199999', '200000', '399999'], ['101-109'], ['099999', '400000', '900000'], true, ['101102', '101106', '101100', '101109', '101109', '101109']],
    'MZ' => [Stdnum\MZ\Cep::class, Stdnum\MZ\InvalidCepException::class, '010207', '0102-07', ['010107', '010101', '0102-11', '110101', '019999'], ['010-207', '0102 07'], ['000207', '120207'], true, ['010203', '010207', '010201', '010211', '010211', '010211']],
    'SD' => [Stdnum\SD\Postcode::class, Stdnum\SD\InvalidPostcodeException::class, '11111', '11111', ['00000', '99999'], ['SD-11111', '111 11'], [], false, ['11126', '11160', '11108', '11198', '11191', '11199']],
]);

it('accepts official postal fields and preserves canonical text across public surfaces', function (string $type, string $exception, string $raw, string $shown, array $examples, array $format, array $components, bool $region): void {
    expect(class_exists($type))->toBeTrue();
    foreach ([$raw, strtolower($raw), $shown] as $input) {
        $code = $type::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($shown)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw);
    }
    foreach ($examples as $example) {
        expect($type::check($example))->toBeNull();
    }
    expect($type::corroboration())->toBe($region ? [Corroboration::RegionTable] : []);
})->with('national postal fields for the final first group');

it('rejects wrong postal alphabet, width, component and unbounded input with typed reasons', function (string $type, string $exception, string $raw, string $shown, array $examples, array $format, array $components): void {
    expect(class_exists($type))->toBeTrue();
    $defects = [
        [GenericInvalidReason::InvalidFormat, [...$format, '', ' '.$raw, $raw."\n", '１２３４５', substr($raw, 0, -1).'X']],
        [GenericInvalidReason::InvalidLength, [substr($raw, 0, -1), $raw.'0']],
        [GenericInvalidReason::InvalidComponent, $components],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($defects as [$reason, $samples]) {
        foreach ($samples as $input) {
            expect($type::check($input))->toBe($reason)
                ->and($type::tryParse($input))->toBeNull()
                ->and($type::isValid($input))->toBeFalse();
            expect(fn () => $type::parse($input))->toThrow($exception);
        }
    }
})->with('national postal fields for the final first group');

it('generates the first Afghan province and the first Nhlamankulu administrative post', function (): void {
    expect(Stdnum\AF\Postcode::fake(seed: 7)->compact())->toBe('100797')
        ->and(Stdnum\MZ\Cep::fake(seed: 7)->compact())->toBe('010201');
});

it('constructs the independently calculated seeded postal subsets', function (string $type, string $exception, string $raw, string $shown, array $examples, array $format, array $components, bool $region, array $anchors): void {
    expect(class_exists($type))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362, 27615, 45196], $anchors) as $seed => $expected) {
        expect($type::fake(seed: $seed)->compact())->toBe($expected)
            ->and($type::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
})->with('national postal fields for the final first group');
