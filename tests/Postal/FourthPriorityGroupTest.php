<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

// The national and UPU examples, synthetic bounds and Faker subsets are identified in the corresponding identifier profiles.
dataset('fourth priority group postal fields', [
    'Salvadoran postal code' => [Stdnum\SV\CodigoPostal::class, Stdnum\SV\InvalidCodigoPostalException::class, '1101', ['1120', '2201', '2101', '1116', '0000'], ['CP 1120'], [], ['1126', '1160', '1108', '1198', '1191', '1199']],
    'Nicaraguan postal code' => [Stdnum\NI\CodigoPostal::class, Stdnum\NI\InvalidCodigoPostalException::class, '12005', ['11147', '10000', '16700', '00000'], ['NI-12005'], [], ['12266', '12601', '12088', '12982', '12918', '12999']],
    'Kyrgyz postcode' => [Stdnum\KG\Postcode::class, Stdnum\KG\InvalidPostcodeException::class, '720001', ['722300', '720028', '720040', '000000'], ['C0040', 'KG-720001'], [], ['720026', '720060', '720008', '720098', '720091', '720099']],
    'Namibian postcode' => [Stdnum\NA\Postcode::class, Stdnum\NA\InvalidPostcodeException::class, '12004', ['10005', '13004', '23001', '00000', '99099'], ['NA-12004'], ['12104', '12904'], ['10009', '10021', '10003', '10034', '10032', '10034']],
    'Lao postcode' => [Stdnum\LA\Postcode::class, Stdnum\LA\InvalidPostcodeException::class, '01160', ['01000', '01006', '02000', '00000'], ['LA-01160'], [], ['01001', '01004', '01000', '01006', '01006', '01006']],
    'Barbadian postal code' => [Stdnum\BB\PostalCode::class, Stdnum\BB\InvalidPostalCodeException::class, 'BB26028', ['BB24000', 'BB11000', 'BB00000', 'BB23020'], ['26028', 'BB 26028', 'BB23020-24OK5'], [], ['BB26026', 'BB26060', 'BB26008', 'BB26098', 'BB26091', 'BB26099']],
    'Andorran postal code' => [Stdnum\AD\CodiPostal::class, Stdnum\AD\InvalidCodiPostalException::class, 'AD501', ['AD100', 'AD500', 'AD700', 'AD000'], ['501', 'AD 501', 'AD-501'], [], ['AD200', 'AD500', 'AD100', 'AD700', 'AD700', 'AD700']],
    'Senegalese postal code' => [Stdnum\SN\CodePostal::class, Stdnum\SN\InvalidCodePostalException::class, '12500', ['10000', '27000', '46024', '16556', '00000'], ['SN-12500'], [], ['12526', '12560', '12508', '12598', '12591', '12599']],
    'Ugandan postcode' => [Stdnum\UG\Postcode::class, Stdnum\UG\InvalidPostcodeException::class, '10001', ['10000', '22321', '12331', '80000', '89999'], ['UG-10001'], ['09999', '90000'], ['10009', '10021', '10003', '10034', '10032', '10034']],
]);

it('retains the documented postal field in public and storage representations', function (string $type, string $exception, string $raw, array $other): void {
    expect(class_exists($type))->toBeTrue();
    foreach ([$raw, strtolower($raw)] as $input) {
        $code = $type::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($raw)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw);
    }
    foreach ($other as $sample) {
        expect($type::check($sample))->toBeNull();
    }
    expect($type::corroboration())->toBe($type === Stdnum\UG\Postcode::class ? [Corroboration::RegionTable] : []);
})->with('fourth priority group postal fields');

it('distinguishes postal punctuation, width, component and oversized input failures', function (string $type, string $exception, string $raw, array $other, array $format, array $components): void {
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
})->with('fourth priority group postal fields');

it('reproduces independently calculated postal Faker draws and ignores the clock', function (string $type, string $exception, string $raw, array $other, array $format, array $components, array $anchors): void {
    expect(class_exists($type))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362, 27615, 45196], $anchors) as $seed => $expected) {
        expect($type::fake(seed: $seed)->compact())->toBe($expected)
            ->and($type::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
})->with('fourth priority group postal fields');
