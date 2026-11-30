<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CA\BusinessNumber;
use Stdnum\CA\BusinessNumberFormat;
use Stdnum\CA\InvalidBusinessNumberException;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Tests\CA\BusinessNumber\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('declares the exact format-only Canadian Business Number capability', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(class_exists(InvalidBusinessNumberException::class))->toBeTrue()
        ->and(enum_exists(BusinessNumberFormat::class))->toBeTrue();
    $type = new ReflectionClass(BusinessNumber::class);
    expect($type->isFinal())->toBeTrue()->and($type->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $interface) {
        expect($type->implementsInterface($interface))->toBeTrue();
    }
    foreach ([SemanticExtractor::class, NationalVatNumber::class, ExistenceVerifiable::class] as $interface) {
        expect($type->implementsInterface($interface))->toBeFalse();
    }
    foreach (['verify', 'getStatus', 'getHolder', 'getGender', 'getBirthDate', 'getTaxRegistration', 'getGstHstNumber', 'fromNationalNumber'] as $method) {
        expect($type->hasMethod($method))->toBeFalse();
    }
    expect(BusinessNumber::corroboration())->toBe([])
        ->and(is_subclass_of(InvalidBusinessNumberException::class, InvalidNumberException::class))->toBeTrue();
    foreach (['invalidChecksum', 'invalidComponent', 'invalidAllocation', 'invalidStatus'] as $method) {
        expect(method_exists(InvalidBusinessNumberException::class, $method))->toBeFalse();
    }
    $metadata = $type->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('ca.business_number')->and($metadata->iso)->toBe(Iso::CA)
        ->and($metadata->kind)->toBe(Kind::Tax)->and($metadata->kinds())->toBe([Kind::Tax]);
    expect(array_map(static fn (UnitEnum $case): string => $case->name, BusinessNumberFormat::cases()))->toBe(['Raw', 'Masked']);
});

it('preserves the independent BN lexical examples through every Tier-0 surface', function (string $input, string $canonical, string $masked): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(BusinessNumber::check($input))->toBeNull()->and(BusinessNumber::isValid($input))->toBeTrue();
    $tried = BusinessNumber::tryParse($input);
    expect($tried)->toBeInstanceOf(BusinessNumber::class);
    foreach ([new BusinessNumber($input), BusinessNumber::parse($input), $tried] as $value) {
        expect($value->value)->toBe($canonical)->and($value->value())->toBe($canonical)
            ->and($value->compact())->toBe($canonical)->and((string) $value)->toBe($canonical)
            ->and($value->jsonSerialize())->toBe($canonical)
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($value->format())->toBe($canonical)
            ->and($value->format(BusinessNumberFormat::Raw))->toBe($canonical)
            ->and($value->format(BusinessNumberFormat::Masked))->toBe($masked);
    }
})->with(TestVectors::VALID);

it('reports independent BN character-before-width reasons and the original input', function (string $input, InvalidReason $reason): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(BusinessNumber::check($input))->toBe($reason)->and(BusinessNumber::isValid($input))->toBeFalse()
        ->and(BusinessNumber::tryParse($input))->toBeNull();
    foreach ([static fn () => new BusinessNumber($input), static fn () => BusinessNumber::parse($input)] as $call) {
        try {
            $call();
            test()->fail('A malformed BN format must throw its exact typed exception.');
        } catch (InvalidNumberException $error) {
            expect($error::class)->toBe(InvalidBusinessNumberException::class)
                ->and($error->reason)->toBe($reason)->and($error->value)->toBe($input);
        }
    }
})->with(TestVectors::INVALID);

it('keeps every digit position lexical including all first digits and final changes', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    foreach (range(0, 8) as $position) {
        foreach (range(0, 9) as $digit) {
            $input = substr_replace('012345678', (string) $digit, $position, 1);
            expect(BusinessNumber::check($input))->toBeNull()
                ->and(BusinessNumber::parse($input)->compact())->toBe($input);
        }
    }
});

it('enforces the original BN byte bound before trimming or judging its characters', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    $validBoundary = str_repeat(' ', 119).'012345678';
    expect(strlen($validBoundary))->toBe(128)
        ->and(BusinessNumber::parse($validBoundary)->compact())->toBe('012345678')
        ->and(BusinessNumber::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(BusinessNumber::check(str_repeat('X', 128)))->toBe(GenericInvalidReason::InvalidFormat);
    foreach ([str_repeat(' ', 120).'012345678', str_repeat('0', 129), str_repeat('X', 129), str_repeat("\000", 129)] as $input) {
        expect(strlen($input))->toBe(129)->and(BusinessNumber::check($input))->toBe(InputRejection::TooLarge)
            ->and(BusinessNumber::isValid($input))->toBeFalse()->and(BusinessNumber::tryParse($input))->toBeNull();
        try {
            BusinessNumber::parse($input);
            test()->fail('Original BN inputs above 128 bytes must be refused.');
        } catch (InvalidNumberException $error) {
            expect($error::class)->toBe(InvalidBusinessNumberException::class)
                ->and($error->reason)->toBe(InputRejection::TooLarge)
                ->and($error->value)->toBe(substr($input, 0, 8).'…'.substr($input, -8).' (len 129)');
        }
    }
});

it('retains original BN presentation in short exceptions after normalization', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    foreach ([" \t12345678\r\n" => GenericInvalidReason::InvalidLength, " \t123-456-789\r\n" => GenericInvalidReason::InvalidFormat] as $input => $reason) {
        foreach ([static fn () => BusinessNumber::parse($input), static fn () => new BusinessNumber($input)] as $call) {
            try {
                $call();
                test()->fail('Malformed BN presentation must retain its original argument.');
            } catch (InvalidNumberException $error) {
                expect($error::class)->toBe(InvalidBusinessNumberException::class)
                    ->and($error->reason)->toBe($reason)->and($error->value)->toBe($input);
            }
        }
    }
});

it('trims only the six documented outer ASCII whitespace bytes for BN', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $byte) {
        expect(BusinessNumber::parse($byte.'012345678'.$byte)->compact())->toBe('012345678')
            ->and(BusinessNumber::check('012'.$byte.'345678'))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('marks every BN input method selector and factory as sensitive without temporal options', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(BusinessNumber::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect((string) $parameters[0]->getType())->toBe('string')
            ->and($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    expect((new ReflectionMethod(BusinessNumber::class, 'format'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    foreach (['__construct', 'invalidFormat', 'invalidLength', 'inputTooLarge', 'forInput'] as $method) {
        expect((new ReflectionMethod(InvalidBusinessNumberException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
});

it('refuses numeric BN arguments without coercion or zero padding in strict callers', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    foreach (['parse', 'tryParse', 'check', 'isValid'] as $method) {
        expect(static fn () => BusinessNumber::$method(12345678))->toThrow(TypeError::class);
    }
    expect(static fn () => new BusinessNumber(12345678))->toThrow(TypeError::class);
});

it('protects actual BN exception and TypeError arguments with argument capture enabled', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $needle = '012345678-private';
    $assertSafe = static function (Throwable $error) use ($needle): void {
        expect($error->getMessage())->not->toContain($needle);
        foreach ($error->getTrace() as $frame) {
            if (! isset($frame['class']) || ! str_starts_with($frame['class'], 'Stdnum\\')) {
                continue;
            }
            $walk = static function (mixed $argument) use (&$walk, $needle): void {
                if ($argument instanceof SensitiveParameterValue) {
                    return;
                }
                if (is_array($argument)) {
                    foreach ($argument as $part) {
                        $walk($part);
                    }
                } elseif (is_string($argument)) {
                    expect($argument)->not->toContain($needle);
                }
            };
            foreach ($frame['args'] ?? [] as $argument) {
                $walk($argument);
            }
        }
    };
    try {
        foreach ([static fn () => BusinessNumber::parse(" \t".$needle."\r\n"), static fn () => new BusinessNumber($needle)] as $call) {
            try {
                $call();
                test()->fail('Invalid BN input must reach a safe typed exception.');
            } catch (InvalidNumberException $error) {
                expect($error::class)->toBe(InvalidBusinessNumberException::class)
                    ->and($error->reason)->toBe(GenericInvalidReason::InvalidFormat);
                $assertSafe($error);
            }
        }
        foreach ([
            static fn () => new BusinessNumber([$needle]),
            static fn () => BusinessNumber::parse([$needle]),
            static fn () => BusinessNumber::tryParse([$needle]),
            static fn () => BusinessNumber::check([$needle]),
            static fn () => BusinessNumber::isValid([$needle]),
            static fn () => BusinessNumber::parse('012345678')->format([$needle]),
            static fn () => InvalidBusinessNumberException::invalidFormat([$needle]),
            static fn () => InvalidBusinessNumberException::invalidLength([$needle]),
        ] as $call) {
            try {
                $call();
                test()->fail('Wrongly typed BN arguments must fail before coercion.');
            } catch (TypeError $error) {
                $assertSafe($error);
            }
        }
        foreach (['invalidFormat', 'invalidLength'] as $method) {
            $first = InvalidBusinessNumberException::$method($needle);
            $other = InvalidBusinessNumberException::$method('different-argument');
            expect($first->getMessage())->toBe($other->getMessage())->and($first->value)->toBe($needle);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
