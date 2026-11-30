<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Contract\Validator;
use Stdnum\GB\CompanyNumber;
use Stdnum\GB\InvalidUtrException;
use Stdnum\GB\Utr;
use Stdnum\GB\UtrFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Redact;
use Stdnum\Tests\GB\Utr\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('declares the immutable structural UTR Tax contract and checksum evidence only', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    expect(class_exists(InvalidUtrException::class))->toBeTrue()->and(enum_exists(UtrFormat::class))->toBeTrue();
    $class = new ReflectionClass(Utr::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    foreach ([NationalVatNumber::class, ExistenceVerifiable::class, SemanticExtractor::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeFalse();
    }
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('gb.utr')->and($metadata->iso)->toBe(Iso::GB)->and($metadata->kinds())->toBe([Kind::Tax]);
    expect(Utr::corroboration())->toBe([Corroboration::Checksum]);
    expect(array_map(static fn (UnitEnum $format): string => $format->name, UtrFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
    foreach (['getStatus', 'getRegistrationStatus', 'getHolder', 'getLegalForm', 'getDistrict', 'getBirthDate', 'getSelfAssessment', 'isSelfAssessment', 'isCorporationTax', 'verify'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('validates the issuer lookup in all eleven independently constructed remainder classes', function (string $core, int $sum, int $remainder, string $control): void {
    expect(class_exists(Utr::class))->toBeTrue();
    expect(TestVectors::sum(substr($core, 1)))->toBe($sum)->and($sum % 11)->toBe($remainder)->and($core[0])->toBe($control);
    expect(Utr::check($core))->toBeNull()->and(Utr::isValid($core))->toBeTrue()->and(Utr::parse($core)->value())->toBe($core);
    foreach (range(0, 9) as $digit) {
        if ((string) $digit !== $control) {
            expect(Utr::check((string) $digit.substr($core, 1)))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    }
})->with(TestVectors::CHECKSUM);

it('preserves canonical UTR text across source-qualified K and visual-space presentation', function (string $input, string $canonical, string $masked, string $separated): void {
    expect(class_exists(Utr::class))->toBeTrue();
    expect(Utr::check($input))->toBeNull()->and(Utr::isValid($input))->toBeTrue();
    $tried = Utr::tryParse($input);
    expect($tried)->toBeInstanceOf(Utr::class);
    foreach ([new Utr($input), Utr::parse($input), $tried] as $number) {
        expect($number->value)->toBe($canonical)->and($number->value())->toBe($canonical)->and($number->compact())->toBe($canonical)
            ->and((string) $number)->toBe($canonical)->and($number->jsonSerialize())->toBe($canonical)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')->and($number->format())->toBe($canonical)
            ->and($number->format(UtrFormat::Raw))->toBe($canonical)->and($number->format(UtrFormat::Masked))->toBe($masked)
            ->and($number->format(UtrFormat::Separated))->toBe($separated)->and(Utr::parse($separated)->value())->toBe($canonical)
            ->and(Utr::check($masked))->not->toBeNull();
    }
})->with(TestVectors::PRESENTATION);

it('reports exact UTR bound grammar width unsupported-presentation and checksum precedence', function (string $input, InvalidReason $reason): void {
    expect(class_exists(Utr::class))->toBeTrue();
    expect(Utr::check($input))->toBe($reason)->and(Utr::isValid($input))->toBeFalse()->and(Utr::tryParse($input))->toBeNull();
    foreach ([static fn () => new Utr($input), static fn () => Utr::parse($input)] as $call) {
        try {
            $call();
            test()->fail('A refused UTR presentation must throw its typed exception.');
        } catch (InvalidUtrException $exception) {
            expect($exception->reason)->toBe($reason)->and($exception->value)->toBe($input)->and($exception->getPrevious())->toBeNull();
            if (strlen($input) > 4) {
                expect($exception->getMessage())->not->toContain($input);
            }
        }
    }
})->with(TestVectors::invalid());

it('accepts only the six outer ASCII whitespace bytes and only internal SP', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $space) {
        expect(Utr::parse($space.'k2234567890'.$space)->value())->toBe('2234567890');
        if ($space !== ' ') {
            expect(Utr::check('22345'.$space.'67890'))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Utr::check('K'.$space.'2234567890'))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
    foreach (["\0", "\x1c", "\x7f", "\xc2\xa0", "\xc2\x85", "\xe2\x80\x83", "\xe2\x80\x8b"] as $byte) {
        expect(Utr::check($byte.'2234567890'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Utr::check('2234567890'.$byte))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('refuses an oversized original UTR input before K spacing width and checksum normalization', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    $boundary = str_repeat(' ', 118).'2234567890';
    expect(strlen($boundary))->toBe(128)->and(Utr::parse($boundary)->value())->toBe('2234567890');
    foreach ([str_repeat(' ', 119).'2234567890', str_repeat('X', 129), str_repeat(' ', 115).'K1232234567890', str_repeat(' ', 118).'1234567890K'] as $input) {
        expect(strlen($input))->toBe(129)->and(Utr::check($input))->toBe(InputRejection::TooLarge)
            ->and(Utr::isValid($input))->toBeFalse()->and(Utr::tryParse($input))->toBeNull();
        try {
            Utr::parse($input);
            test()->fail('Oversized original UTR input must be refused.');
        } catch (InvalidUtrException $exception) {
            expect($exception->reason)->toBe(InputRejection::TooLarge)->and($exception->value)->toBe(Redact::label($input));
        }
    }
});

it('does not fabricate a ten-digit core by truncating either end of a thirteen-digit input', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    expect(Utr::isValid('2234567890'))->toBeTrue();
    foreach (['0002234567890', '9992234567890', '2234567890000', '2234567890999'] as $long) {
        expect(Utr::check($long))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)->and(Utr::tryParse($long))->toBeNull();
    }
});

it('protects UTR entry points and fixed typed exception messages', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'check', 'isValid'] as $method) {
        $parameters = (new ReflectionMethod(Utr::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'invalidChecksum', 'unsupportedPresentation'] as $method) {
        expect((new ReflectionMethod(InvalidUtrException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        $exception = InvalidUtrException::$method(' K1234567890 ');
        expect($exception->value)->toBe(' K1234567890 ')->and($exception->getMessage())->not->toContain('1234567890');
    }
});

it('keeps UTR input out of captured library trace arguments', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        Utr::parse(' K1234567890 ');
        test()->fail('An incorrect leading control must throw.');
    } catch (InvalidUtrException $exception) {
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

it('enforces exact selected UTR object identity and supports explicitly masked presentation', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    $utr = Utr::parse('1000000006');
    expect((new IdentifierCodec('gb.utr'))->parse($utr)->compact())->toBe('1000000006')
        ->and((new IdentifierPresenter())->present($utr, 'masked'))->toBe('1********6');
    $company = CompanyNumber::parse('00007312');
    foreach ([static fn () => (new IdentifierCodec('gb.utr'))->parse($company), static fn () => (new IdentifierCodec('gb.company_number'))->parse($utr)] as $call) {
        try {
            $call();
            test()->fail('Another registered type must not be substituted for UTR.');
        } catch (InputTypeException $exception) {
            expect($exception->reason)->toBe('wrong_identifier_type')->and($exception->getPrevious())->toBeNull();
        }
    }
});
