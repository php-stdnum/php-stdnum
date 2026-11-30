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
use Stdnum\GB\InvalidPassportException;
use Stdnum\GB\Passport;
use Stdnum\GB\PassportFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Tests\GB\Passport\TestVectors;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('exposes a sensitive immutable GB document number with no holder or document-status inference', function (): void {
    $class = new ReflectionClass(Passport::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, SensitiveIdentifier::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty()->and(Passport::corroboration())->toBe([]);
    $attribute = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($attribute->id)->toBe('gb.passport')->and($attribute->iso)->toBe(Iso::GB)
        ->and($attribute->kinds())->toBe([Kind::Document, Kind::Person]);
    expect(array_column(PassportFormat::cases(), 'name'))->toBe(['Raw', 'Masked']);
    foreach (['verify', 'getNationality', 'getBirthDate', 'getExpiryDate', 'isExpired', 'getIssuingOffice', 'getSeries', 'getCheckDigit'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('accepts only the independently authored common-format nine-digit structural envelope', function (): void {
    $fixture = TestVectors::expectations();
    expect($fixture['schema_version'])->toBe(1)->and($fixture['cases'])->not->toBeEmpty();
    $valid = 0;
    $invalid = 0;
    foreach ($fixture['cases'] as $row) {
        $input = $row['input'];
        if ($row['valid']) {
            $valid++;
            expect(Passport::check($input))->toBeNull()->and(Passport::isValid($input))->toBeTrue();
            $tried = Passport::tryParse($input);
            expect($tried)->toBeInstanceOf(Passport::class);
            foreach ([new Passport($input), Passport::parse($input), $tried] as $number) {
                expect($number->value())->toBe($input)->and($number->compact())->toBe($input)
                    ->and($number->format(PassportFormat::Raw))->toBe($input)
                    ->and($number->format())->toBe($number->compact())->and($number->format(PassportFormat::Masked))->toBe('*********');
            }
        } else {
            $invalid++;
            $reason = $row['reason'] === 'input_too_large' ? InputRejection::TooLarge : GenericInvalidReason::from($row['reason']);
            // These three boundaries must complete for every malformed case.
            try {
                $checked = Passport::check($input);
                $isValid = Passport::isValid($input);
                $tried = Passport::tryParse($input);
            } catch (Throwable $error) {
                test()->fail('A nonthrowing passport boundary raised '.$error::class);
            }
            expect($checked)->toBe($reason)->and($isValid)->toBeFalse()->and($tried)->toBeNull();
            foreach ([static fn () => new Passport($input), static fn () => Passport::parse($input)] as $call) {
                try {
                    $call();
                    test()->fail('Unsupported passport input must throw its typed reason.');
                } catch (InvalidPassportException $exception) {
                    expect($exception->reason)->toBe($reason)->and($exception->value)->toBe('[redacted]')
                        ->and($exception->getPrevious())->toBeNull();
                }
            }
        }
    }
    expect($valid)->toBeGreaterThan(80)->and($invalid)->toBeGreaterThan(40);
});

it('never repairs OCR lookalikes ASCII case separators or surrounding whitespace', function (): void {
    foreach (range(0, 8) as $position) {
        foreach (['O', 'o', 'I', 'l', '<', '-', '.', '/', ',', ' ', "\t", "\0", "\x7f"] as $character) {
            $input = substr_replace('012345678', $character, $position, 1);
            expect(Passport::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
    foreach ([" ", "\t", "\n", "\r", "\v", "\f", "\xc2\xa0", "\xe2\x80\x83", "\xe2\x80\x8b", "\0"] as $space) {
        expect(Passport::check($space.'012345678'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Passport::check('012345678'.$space))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('preserves leading zeros and makes no unsupported final-digit or allocation decision', function (): void {
    foreach (range(0, 9) as $digit) {
        $value = '01234567'.$digit;
        expect(Passport::parse($value)->compact())->toBe($value)
            ->and(Passport::parse((string) $digit.'12345678')->value())->toBe((string) $digit.'12345678');
    }
    expect(Passport::parse('000000000')->compact())->toBe('000000000')
        ->and(Passport::parse('000123456')->value())->toBe('000123456')
        ->and(method_exists(InvalidPassportException::class, 'invalidChecksum'))->toBeFalse();
});

it('refuses oversized original input before copying or inspecting its possible number', function (): void {
    expect(Passport::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Passport::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Passport::check(str_repeat('x', 129)))->toBe(InputRejection::TooLarge);
    Passport::check('012345678');
    $input = str_repeat('a 7-', 2_500_000);
    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    expect(Passport::check($input))->toBe(InputRejection::TooLarge);
    expect(memory_get_peak_usage() - $before)->toBeLessThan(1_048_576);
});
