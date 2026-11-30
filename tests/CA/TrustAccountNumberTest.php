<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CA\InvalidTrustAccountNumberException;
use Stdnum\CA\TrustAccountNumber;
use Stdnum\CA\TrustAccountNumberFormat;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Tests\CA\TrustAccountNumber\TestVectors;

it('exposes the precise lexical trust capability', function (): void {
    expect(class_exists(TrustAccountNumber::class))->toBeTrue();
    expect(class_exists(InvalidTrustAccountNumberException::class))->toBeTrue();
    expect(enum_exists(TrustAccountNumberFormat::class))->toBeTrue();
    $class = new ReflectionClass(TrustAccountNumber::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->implementsInterface(Fakeable::class))->toBeTrue()
        ->and($class->hasMethod('fake'))->toBeTrue()
        ->and($class->implementsInterface(NationalVatNumber::class))->toBeFalse()
        ->and(TrustAccountNumber::corroboration())->toBe([]);
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('ca.trust_account_number')
        ->and($metadata->iso)->toBe(Iso::CA)
        ->and($metadata->kinds())->toBe([Kind::Tax]);
    expect(array_map(static fn (UnitEnum $format): string => $format->name, TrustAccountNumberFormat::cases()))
        ->toBe(['Raw', 'Masked', 'Separated']);
});

it('accepts only source-qualified trust lexical forms and preserves every numeric digit', function (string $input, string $canonical, string $separated, string $masked): void {
    expect(class_exists(TrustAccountNumber::class))->toBeTrue();
    expect(TrustAccountNumber::check($input))->toBeNull()
        ->and(TrustAccountNumber::isValid($input))->toBeTrue();
    $parsed = TrustAccountNumber::parse($input);
    $constructed = new TrustAccountNumber($input);
    $tried = TrustAccountNumber::tryParse($input);
    expect($tried)->toBeInstanceOf(TrustAccountNumber::class);
    foreach ([$parsed, $constructed, $tried] as $number) {
        expect($number->value)->toBe($canonical)
            ->and($number->value())->toBe($canonical)
            ->and($number->compact())->toBe($canonical)
            ->and((string) $number)->toBe($canonical)
            ->and($number->jsonSerialize())->toBe($canonical)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($number->format())->toBe($canonical)
            ->and($number->format(TrustAccountNumberFormat::Raw))->toBe($canonical)
            ->and($number->format(TrustAccountNumberFormat::Separated))->toBe($separated)
            ->and($number->format(TrustAccountNumberFormat::Masked))->toBe($masked)
            ->and(TrustAccountNumber::parse($separated)->value())->toBe($canonical);
    }
})->with(TestVectors::VALID);

it('reports exact trust reason precedence and preserves the original failed input', function (string $input, InvalidReason $reason): void {
    expect(class_exists(TrustAccountNumber::class))->toBeTrue();
    expect(TrustAccountNumber::check($input))->toBe($reason)
        ->and(TrustAccountNumber::isValid($input))->toBeFalse()
        ->and(TrustAccountNumber::tryParse($input))->toBeNull();
    foreach ([static fn () => new TrustAccountNumber($input), static fn () => TrustAccountNumber::parse($input)] as $call) {
        try {
            $call();
            test()->fail('An invalid trust lexical form must throw its typed exception.');
        } catch (InvalidTrustAccountNumberException $e) {
            expect($e->reason)->toBe($reason)->and($e->value)->toBe($input);
        }
    }
})->with(TestVectors::INVALID);

it('bounds original trust input before normalization and identifier judgement', function (string $input, InvalidReason $reason): void {
    expect(class_exists(TrustAccountNumber::class))->toBeTrue();
    expect(strlen($input))->toBe(129)
        ->and(TrustAccountNumber::check($input))->toBe($reason)
        ->and(TrustAccountNumber::tryParse($input))->toBeNull()
        ->and(TrustAccountNumber::isValid($input))->toBeFalse();
    expect(fn () => new TrustAccountNumber($input))->toThrow(InvalidTrustAccountNumberException::class);
})->with(TestVectors::oversized());

it('accepts the 128-byte trust boundary before trimming exactly the six ASCII whitespace bytes', function (): void {
    expect(class_exists(TrustAccountNumber::class))->toBeTrue();
    $input = str_repeat(' ', 119).'T12345678';
    expect(TrustAccountNumber::check($input))->toBeNull();
    expect(strlen($input))->toBe(128)->and(TrustAccountNumber::parse($input)->value())->toBe('T12345678');
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $character) {
        expect(TrustAccountNumber::check($character.'t01-2345-67'.$character))->toBeNull();
        expect(TrustAccountNumber::parse($character.'t01-2345-67'.$character)->value())->toBe('T01234567');
    }
    foreach (["\000", "\x1c", "\x7f", "\xc2\xa0"] as $character) {
        expect(TrustAccountNumber::check($character.'T12345678'.$character))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('accepts every final digit because the trust contract contains no checksum rule', function (): void {
    expect(class_exists(TrustAccountNumber::class))->toBeTrue();
    foreach (range(0, 9) as $digit) {
        $input = 'T1234567'.$digit;
        expect(TrustAccountNumber::check($input))->toBeNull()
            ->and(TrustAccountNumber::parse($input)->value())->toBe($input);
    }
});

it('has no temporal or implicit padding option on the trust native API', function (): void {
    expect(class_exists(TrustAccountNumber::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(TrustAccountNumber::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength'] as $method) {
        $parameter = (new ReflectionMethod(InvalidTrustAccountNumberException::class, $method))->getParameters()[0];
        expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['getBirthDate', 'getGender', 'getAge', 'verify', 'fromNationalNumber', 'invalidChecksum'] as $method) {
        expect(method_exists(TrustAccountNumber::class, $method))->toBeFalse();
    }
    expect(method_exists(InvalidTrustAccountNumberException::class, 'invalidChecksum'))->toBeFalse();
});
