<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\PK\Cnic;
use Stdnum\PK\CnicFormat;
use Stdnum\PK\InvalidCnicException;

beforeEach(function (): void {
    expect(class_exists(Cnic::class))->toBeTrue();
});

it('preserves NADRA and ministry illustrative CNIC numbers in both supported spellings', function (): void {
    // Pakistani Computerised National Identity Card number. NADRA renewal guide and the MOFA and Health Ministry form placeholders.
    foreach (['12345-1234567-0' => '1234512345670', '12345-1234567-1' => '1234512345671', '00000-0000000-0' => '0000000000000'] as $spelling => $canonical) {
        foreach ([$canonical, $spelling] as $value) {
            expect(Cnic::isValid($value))->toBeTrue()->and(Cnic::check($value))->toBeNull();
            foreach ([new Cnic($value), Cnic::parse($value), Cnic::tryParse($value)] as $number) {
                expect($number)->toBeInstanceOf(SensitiveIdentifier::class)
                    ->and($number->value())->toBe($canonical)->and($number->compact())->toBe($canonical)
                    ->and($number->format(CnicFormat::Raw))->toBe($canonical)
                    ->and($number->format())->toBe($number->compact())
                    ->and($number->format(CnicFormat::Masked))->toBe('*************')
                    ->and((string) $number)->toBe($number->compact())->and(json_encode($number))->toBe(json_encode($number->compact(), JSON_THROW_ON_ERROR))
                    ->and($number->__debugInfo())->toBe([])->and(print_r($number, true))->not->toContain($canonical)
                    ->and(unserialize(serialize($number))->compact())->toBe($number->compact())
                    ->and(fn () => $number->__unserialize([]))->toThrow(LogicException::class);
            }
        }
    }
    expect(Cnic::corroboration())->toBe([])->and(method_exists(Cnic::class, 'fake'))->toBeTrue();
});

it('rejects CNIC non-digits and separators outside the exact printed groups', function (): void {
    $valid = '1234512345670';
    $malformed = ['', ' 1234512345670', $valid."\n", '１２３４５１２３４５６７０', '12345–1234567–0',
        '12345 1234567 0', '12345-12345670', '123451234567-0', '12345--1234567-0', '-'.$valid,
        '12345-1234567-', '12345-123456-0', '123451-234567-0', '1234-51234567-0', '12345-12345670-'];
    for ($index = 0; $index < 13; $index++) {
        $malformed[] = substr_replace($valid, 'X', $index, 1);
    }
    foreach ($malformed as $value) {
        expect(Cnic::check($value))->toBe(GenericInvalidReason::InvalidFormat)->and(Cnic::tryParse($value))->toBeNull()
            ->and(Cnic::isValid($value))->toBeFalse();
        try {
            Cnic::parse($value);
            $this->fail('Expected a typed CNIC refusal');
        } catch (InvalidCnicException $error) {
            expect($error->reason)->toBe(GenericInvalidReason::InvalidFormat)->and($error->value)->toBe('[redacted]');
            if ($value !== '') {
                expect($error->getMessage())->not->toContain($value);
            }
        }
    }
    foreach ([substr($valid, 0, -1), $valid.'0', str_repeat('0', 128)] as $value) {
        expect(Cnic::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Cnic::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Cnic::check(str_repeat('?', 129)))->toBe(InputRejection::TooLarge);
});

it('protects CNIC arguments and native storage against incidental disclosure', function (): void {
    $class = new ReflectionClass(Cnic::class);
    expect($class->isReadOnly())->toBeTrue()->and($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty();
    foreach (['__construct', 'parse', 'tryParse', 'check', 'isValid', 'format', '__unserialize'] as $name) {
        foreach ($class->getMethod($name)->getParameters() as $parameter) {
            expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
    }
    $number = Cnic::parse('12345-1234567-0');
    $fields = (array) $number;
    expect($fields)->toHaveCount(1)->and(array_values($fields)[0])->toBeInstanceOf(SensitiveParameterValue::class);
    expect(unserialize(serialize($number)))->toEqual($number);
});
