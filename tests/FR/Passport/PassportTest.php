<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Contract\Validator;
use Stdnum\FR\InvalidPassportException;
use Stdnum\FR\Passport;
use Stdnum\FR\PassportFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

// Independent source-first expectations precede the production validator.
// French passport numbers defines the bounded representation; constructed values are lexical
// examples, never real-holder passports or an issuance/allocation assertion.

it('exposes an immutable sensitive French national number with format only corroboration', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, SensitiveIdentifier::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()->and(Passport::corroboration())->toBe([]);
    $type = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($type->id)->toBe('fr.passport')->and($type->iso)->toBe(Iso::FR)
        ->and($type->kinds())->toBe([Kind::Document, Kind::Person])
        ->and(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['verify', 'getCheckDigit', 'getDocumentClass', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice', 'getSeries', 'getBatchYear'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('completes every public French surface for independent grammar constructions', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $positive = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['valid']));
    expect($fixture['schema_version'])->toBe(1)->and($positive)->toHaveCount(122);
    foreach ($positive as $case) {
        $value = $case['input'];
        $unexpected = null;
        $observed = [];
        try {
            $observed[] = [Passport::check($value), Passport::isValid($value)];
            foreach ([new Passport($value), Passport::parse($value), Passport::tryParse($value)] as $number) {
                $observed[] = [$number?->value(), $number?->compact(), $number?->format(PassportFormat::Raw),
                    $number?->format(), $number?->format(PassportFormat::Masked), (string) $number,
                    $number?->jsonSerialize(), json_encode($number, JSON_THROW_ON_ERROR)];
            }
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        $expected = [$value, $value, $value, $value, '*********', $value, $value, json_encode($value, JSON_THROW_ON_ERROR)];
        expect($unexpected)->toBeNull()->and($observed)->toBe([[null, true], $expected, $expected, $expected]);
    }
});

it('returns bounded nonthrowing French reasons and redacted typed errors for independent malformed constructions', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $negative = array_values(array_filter($fixture['cases'], static fn (array $case): bool => ! $case['valid']));
    expect($negative)->toHaveCount(68);
    foreach ($negative as $case) {
        $value = $case['input'];
        $reason = $case['reason'] === 'input_too_large' ? InputRejection::TooLarge : GenericInvalidReason::from($case['reason']);
        $unexpected = null;
        $observed = null;
        try {
            $observed = [Passport::check($value), Passport::isValid($value), Passport::tryParse($value)];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$reason, false, null]);
        foreach ([static fn () => new Passport($value), static fn () => Passport::parse($value)] as $call) {
            try {
                $call();
                test()->fail('An unsupported French representation must throw a typed reason.');
            } catch (InvalidPassportException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('keeps every final French decimal independent of any ICAO control and refuses appended controls', function (): void {
    foreach (range(0, 9) as $digit) {
        $value = '00AA0000'.$digit;
        expect(Passport::parse($value)->value())->toBe($value)
            ->and(Passport::check($value.'0'))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('rejects oversized French payloads before lexical inspection without copying them', function (): void {
    expect(Passport::check(str_repeat('A', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
    $input = str_repeat('a 7-', 2_500_000);
    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    expect(Passport::check($input))->toBe(InputRejection::TooLarge)
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(1_048_576);
});
