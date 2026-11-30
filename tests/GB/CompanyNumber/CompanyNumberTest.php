<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\Validator;
use Stdnum\GB\CompanyNumber;
use Stdnum\GB\CompanyNumberFormat;
use Stdnum\GB\InvalidCompanyNumberException;
use Stdnum\GB\Nino;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Redact;
use Stdnum\Tests\GB\CompanyNumber\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('exposes the immutable Companies House representation contract without status or checksum evidence', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    expect(class_exists(InvalidCompanyNumberException::class))->toBeTrue()->and(enum_exists(CompanyNumberFormat::class))->toBeTrue();
    $class = new ReflectionClass(CompanyNumber::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    expect($class->implementsInterface(ExistenceVerifiable::class))->toBeFalse()->and(CompanyNumber::corroboration())->toBe([]);
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('gb.company_number')->and($metadata->iso)->toBe(Iso::GB)->and($metadata->kinds())->toBe([Kind::Company]);
    expect(array_map(static fn (UnitEnum $format): string => $format->name, CompanyNumberFormat::cases()))->toBe(['Raw', 'Masked']);
    foreach (['getLegalForm', 'getRegistrationStatus', 'getVatStatus', 'getIncorporationDate', 'verify'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('preserves source-qualified company representations and applies only numeric short padding', function (string $input, string $canonical, string $masked): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    expect(CompanyNumber::check($input))->toBeNull()->and(CompanyNumber::isValid($input))->toBeTrue();
    $tried = CompanyNumber::tryParse($input);
    expect($tried)->toBeInstanceOf(CompanyNumber::class);
    foreach ([new CompanyNumber($input), CompanyNumber::parse($input), $tried] as $number) {
        expect($number->value)->toBe($canonical)->and($number->value())->toBe($canonical)
            ->and($number->compact())->toBe($canonical)->and((string) $number)->toBe($canonical)
            ->and($number->jsonSerialize())->toBe($canonical)->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($number->format())->toBe($canonical)->and($number->format(CompanyNumberFormat::Raw))->toBe($canonical)
            ->and($number->format(CompanyNumberFormat::Masked))->toBe($masked)
            ->and(CompanyNumber::parse($canonical)->value())->toBe($canonical)->and(CompanyNumber::isValid($masked))->toBeFalse();
    }
})->with(TestVectors::VALID);

it('pins company-number format length and component precedence without an invented checksum path', function (string $input, InvalidReason $reason): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    expect(CompanyNumber::check($input))->toBe($reason)->and(CompanyNumber::isValid($input))->toBeFalse()->and(CompanyNumber::tryParse($input))->toBeNull();
    foreach ([static fn () => new CompanyNumber($input), static fn () => CompanyNumber::parse($input)] as $call) {
        try {
            $call();
            test()->fail('Unsupported Companies House representation must throw its typed failure.');
        } catch (InvalidCompanyNumberException $exception) {
            expect($exception->reason)->toBe($reason)->and($exception->value)->toBe($input)->and($exception->getPrevious())->toBeNull();
            if (strlen($input) > 4) {
                expect($exception->getMessage())->not->toContain($input);
            }
        }
    }
})->with(TestVectors::invalid());

it('folds only ASCII case and tolerates only outer ASCII whitespace', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
        expect(CompanyNumber::parse($space.'sc073124'.$space)->value())->toBe('SC073124');
        expect(CompanyNumber::check('SC073'.$space.'124'))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (["\0", "\x1c", "\x7f", "\xc2\xa0", "\xc2\x85", "\xe2\x80\x83", "\xe2\x80\x8b"] as $byte) {
        expect(CompanyNumber::check($byte.'SC073124'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(CompanyNumber::check('SC073124'.$byte))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('refuses oversized original company input before normalization and retains safe oversized labels', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    $boundary = str_repeat(' ', 120).'00007312';
    expect(strlen($boundary))->toBe(128)->and(CompanyNumber::parse($boundary)->value())->toBe('00007312');
    foreach ([str_repeat(' ', 121).'00007312', str_repeat('X', 129), str_repeat(' ', 128).'7'] as $input) {
        expect(strlen($input))->toBe(129)->and(CompanyNumber::check($input))->toBe(InputRejection::TooLarge)
            ->and(CompanyNumber::isValid($input))->toBeFalse()->and(CompanyNumber::tryParse($input))->toBeNull();
        try {
            CompanyNumber::parse($input);
            test()->fail('Oversized original company-number input must be refused.');
        } catch (InvalidCompanyNumberException $exception) {
            expect($exception->reason)->toBe(InputRejection::TooLarge)->and($exception->value)->toBe(Redact::label($input));
        }
    }
});

it('retains every legitimate alphabetic suffix and never interprets a final digit as a checksum', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    foreach (range('A', 'Z') as $suffix) {
        expect(CompanyNumber::parse('RS07312'.$suffix)->value())->toBe('RS07312'.$suffix);
    }
    foreach (range(0, 9) as $digit) {
        expect(CompanyNumber::check('0731246'.$digit))->toBeNull();
    }
});

it('marks company input paths and typed exception factories sensitive', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(CompanyNumber::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'invalidComponent'] as $method) {
        expect((new ReflectionMethod(InvalidCompanyNumberException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        $exception = InvalidCompanyNumberException::$method(' 7ABCDEFG ');
        expect($exception->value)->toBe(' 7ABCDEFG ')->and($exception->getMessage())->not->toContain('7ABCDEFG');
    }
    expect(method_exists(InvalidCompanyNumberException::class, 'invalidChecksum'))->toBeFalse();
});

it('keeps company input out of captured library trace arguments', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        CompanyNumber::parse(' 7ABCDEFG ');
        test()->fail('An unsupported registration grammar must throw.');
    } catch (InvalidCompanyNumberException $exception) {
        $frames = 0;
        foreach ($exception->getTrace() as $frame) {
            if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && isset($frame['args'][0])) {
                $frames++;
                expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        expect($frames)->toBeGreaterThan(0);
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});

it('rejects NINO and company-number selected-object substitution without coercion', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    $company = CompanyNumber::parse('00007312');
    $nino = Nino::parse('AA123456A');
    foreach ([static fn () => (new IdentifierCodec('gb.company_number'))->parse($nino), static fn () => (new IdentifierCodec('gb.nino'))->parse($company)] as $call) {
        try {
            $call();
            test()->fail('An object of a different registered type must be refused.');
        } catch (InputTypeException $exception) {
            expect($exception->reason)->toBe('wrong_identifier_type')->and($exception->getPrevious())->toBeNull();
        }
    }
});
