<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\ID\InvalidNikException;
use Stdnum\ID\Nik;
use Stdnum\ID\NikFormat;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

beforeEach(function (): void {
    expect(class_exists(Nik::class))->toBeTrue();
});

it('preserves the published hypothetical NIK examples and their serial zeros', function (): void {
    // Dispendukcapil Semarang, “NIK dari lahir dibawa sampai meninggal dunia”, worked examples, Indonesian Nomor Induk Kependudukan.
    foreach (['3276055708900001', '3276055708900002', '3276051708900001'] as $input) {
        expect(static fn () => Nik::parse($input)->value())->not->toThrow(LogicException::class);
        expect(Nik::isValid($input))->toBeTrue()->and(Nik::check($input))->toBeNull()
            ->and(Nik::tryParse($input)?->value())->toBe($input);
        $number = Nik::parse($input);
        expect($number)->toBeInstanceOf(SensitiveIdentifier::class)
            ->and($number->compact())->toBe($input)->and($number->format(NikFormat::Raw))->toBe($input)
            ->and($number->format())->toBe($number->compact())->and((string) $number)->toBe($number->compact())
            ->and($number->jsonSerialize())->toBe($number->compact())
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($number->compact(), JSON_THROW_ON_ERROR));
    }
    expect(Nik::corroboration())->toBe([])->and(is_a(Nik::class, Fakeable::class, true))->toBeTrue();
});

it('constructs the domestic NIK date and sex field across the 1985 calendar', function (): void {
    // Independent integer-PRNG and Gregorian reference in tests/Faker/NativeProfiles.
    foreach ([
        -1437421467 => '3276055807853563',
        -1831565813 => '3276050101850004',
        394144346 => '3276053112857746',
        -5494697439 => '3276057103850001',
    ] as $seed => $expected) {
        expect(Nik::check($expected))->toBeNull();
        $number = Outcome::of(fn () => Nik::fake(seed: $seed));
        expect($number)->toBeInstanceOf(Nik::class)
            ->and($number->compact())->toBe($expected);
    }
});

it('keeps the migrated-date and allocation limitations observable without a personal record', function (): void {
    // BPS REGSOSEK r403 publishes this explicit missing-NIK sentinel. It illustrates
    // a structural false positive and supplies no evidence of issuance. See Indonesian Nomor Induk Kependudukan.
    expect(Nik::check('9999999999999999'))->toBeNull();
});

it('distinguishes NIK digit, width, issuance-sequence and input boundaries', function (): void {
    $cases = [
        ['', Reason::InvalidFormat], ['327605570890001', Reason::InvalidLength], ['32760557089000010', Reason::InvalidLength],
        ['3276055708900000', Reason::InvalidComponent], ['32760557089000O1', Reason::InvalidFormat],
        ['３276055708900001', Reason::InvalidFormat], ['327605 570890 0001', Reason::InvalidFormat],
        ['327605-570890-0001', Reason::InvalidFormat], ["3276055708900001\n", Reason::InvalidFormat],
        [' 3276055708900001', Reason::InvalidFormat], [str_repeat('1', 128), Reason::InvalidLength],
        [str_repeat('1', 129), InputRejection::TooLarge],
    ];
    foreach ($cases as [$input, $reason]) {
        expect(Nik::check($input))->toBe($reason)->and(Nik::isValid($input))->toBeFalse()
            ->and(Nik::tryParse($input))->toBeNull();
        expect(static fn () => Nik::parse($input))->toThrow(
            function (InvalidNikException $error) use ($reason): void {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        );
    }
});

it('protects NIK private storage, errors, and native disclosure boundaries', function (): void {
    $input = '3276055708900001';
    $number = new Nik($input);
    expect($number->__debugInfo())->toBe([])->and(get_object_vars($number))->toBeEmpty()
        ->and(print_r($number, true))->not->toContain($input)
        ->and(var_export($number, true))->not->toContain($input);
    expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    expect(static fn () => $number->__unserialize(['value' => []]))->toThrow(InvalidArgumentException::class);
    foreach ([Nik::class, InvalidNikException::class] as $class) {
        foreach ((new ReflectionClass($class))->getMethods() as $method) {
            if ($method->getDeclaringClass()->name === $class) {
                foreach ($method->getParameters() as $param) {
                    expect($param->getAttributes(SensitiveParameter::class))->not->toBeEmpty();
                }
            }
        }
    }
    $bad = $input.'!';
    expect(static fn () => Nik::parse($bad))->toThrow(function (InvalidNikException $error) use ($bad): void {
        expect($error->getMessage())->not->toContain($bad)
            ->and(json_encode($error, JSON_THROW_ON_ERROR))->not->toContain($bad);
    });
});
