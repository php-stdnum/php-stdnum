<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\AU\Internal\TfnFaker;
use Stdnum\AU\InvalidTfnException;
use Stdnum\AU\Tfn;
use Stdnum\AU\TfnFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Redact;
use Stdnum\Tests\AU\Tfn\TestVectors;

beforeEach(function (): void {
    // An absent implementation produces an assertion failure before any invocation.
    expect(class_exists(Tfn::class))->toBeTrue();
});

it('declares readonly structural TFN with maximal possible-use facets and checksum-only evidence', function (): void {
    expect(class_exists(InvalidTfnException::class))->toBeTrue()->and(enum_exists(TfnFormat::class))->toBeTrue();
    $class = new ReflectionClass(Tfn::class);
    expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeTrue();
    }
    foreach ([NationalVatNumber::class, SemanticExtractor::class] as $contract) {
        expect($class->implementsInterface($contract))->toBeFalse();
    }
    $metadata = $class->getAttributes(NumberType::class)[0]->newInstance();
    $kinds = $metadata->kinds();
    usort($kinds, static fn (Kind $a, Kind $b): int => $a->value <=> $b->value);
    expect($metadata->id)->toBe('au.tfn')->and($metadata->iso)->toBe(Iso::AU)->and($metadata->kind)->toBe(Kind::Tax)
        ->and($kinds)->toBe([Kind::Company, Kind::Person, Kind::Tax]);
    expect(Tfn::corroboration())->toBe([Corroboration::Checksum]);
    expect(array_map(static fn (UnitEnum $format): string => $format->name, TfnFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
    foreach (['getStatus', 'getRegistrationStatus', 'getHolder', 'getNationality', 'getCitizenship', 'getResidence', 'getRegion', 'getBirthDate', 'getGender', 'getAge', 'getLegalForm', 'getExpiryDate', 'isTemporary', 'isExpired', 'isRegistered', 'verify'] as $method) {
        expect($class->hasMethod($method))->toBeFalse();
    }
});

it('accepts independently frozen nine-digit controls zero through nine in the direct MOD11 orientation', function (string $value, int $sum, int $control, int $full): void {
    $body = substr($value, 0, 8);
    expect(TestVectors::fullSum($body))->toBe($sum)->and(TestVectors::candidate($body))->toBe($control)
        ->and(TestVectors::decimalControls($body))->toBe([$control])->and(TestVectors::fullSum($value))->toBe($full)->and($full % 11)->toBe(0);
    expect(Tfn::check($value))->toBeNull()->and(Tfn::isValid($value))->toBeTrue()->and(Tfn::parse($value)->value())->toBe($value);
    foreach (range(0, 9) as $digit) {
        if ($digit !== $control) {
            expect(Tfn::check($body.$digit))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    }
})->with(TestVectors::CHECKSUM);

it('applies the first eight positional weights directly and preserves historical width', function (string $value, int $sum): void {
    expect(TestVectors::fullSum($value))->toBe($sum)->and($sum % 11)->toBe(0)
        ->and(Tfn::parse($value)->value())->toBe($value)->and(Tfn::parse($value)->compact())->toBe($value)
        ->and(strlen(Tfn::parse($value)->value()))->toBe(8);
})->with(TestVectors::HISTORICAL_WIDTH);

it('does not equate historical strings to zero-padded nine-digit identities or strip a legitimate leading zero', function (): void {
    expect(TestVectors::fullSum('12345679'))->toBe(242)->and(TestVectors::fullSum('012345679'))->toBe(280)
        ->and(Tfn::isValid('12345679'))->toBeTrue()->and(Tfn::check('012345679'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Tfn::parse('00000013')->value())->toBe('00000013')->and(Tfn::check('000000013'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Tfn::parse('000000019')->value())->toBe('000000019')->and(Tfn::check('00000019'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('refuses a mathematically required ten control instead of replacing it with zero', function (): void {
    expect(TestVectors::fullSum('10000001'))->toBe(10)->and(TestVectors::candidate('10000001'))->toBe(10)
        ->and(TestVectors::decimalControls('10000001'))->toBe([])->and(Tfn::check('100000010'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Tfn::parse('100000028')->value())->toBe('100000028');
});

it('returns frozen grammar width placeholder and checksum reasons with original exception input', function (string $input, InvalidReason $reason): void {
    expect(Tfn::check($input))->toBe($reason)->and(Tfn::isValid($input))->toBeFalse()->and(Tfn::tryParse($input))->toBeNull();
    foreach ([static fn () => new Tfn($input), static fn () => Tfn::parse($input)] as $call) {
        try {
            $call();
            test()->fail('A refused structural TFN must throw its typed exception.');
        } catch (InvalidTfnException $exception) {
            expect($exception->reason)->toBe($reason)->and($exception->value)->toBe($input)->and($exception->getPrevious())->toBeNull();
            if (strlen($input) > 4) {
                expect($exception->getMessage())->not->toContain($input);
            }
        }
    }
})->with(TestVectors::invalid());

it('rejects all single-position digit mutations of asymmetric eight- and nine-digit illustrations', function (): void {
    foreach (['12345679', '123456782'] as $value) {
        foreach (range(0, strlen($value) - 1) as $position) {
            foreach (range(0, 9) as $digit) {
                if ($value[$position] === (string) $digit) {
                    continue;
                }
                $mutated = substr_replace($value, (string) $digit, $position, 1);
                expect(TestVectors::fullSum($mutated) % 11)->not->toBe(0)->and(Tfn::check($mutated))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
});

it('distinguishes MOD11 congruence from administrative reporting-code and all-zero absence policy', function (): void {
    expect(TestVectors::fullSum('000000000'))->toBe(0)->and(TestVectors::fullSum('00000000'))->toBe(0)
        ->and(Tfn::parse('100000060')->value())->toBe('100000060');
    foreach (TestVectors::PLACEHOLDERS as $value) {
        expect(Tfn::check($value))->toBe(GenericInvalidReason::InvalidComponent);
    }
    // Reversed nine-position weights would accept this, while direct weights sum233.
    expect(Tfn::check('123456780'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('refuses original input above128 bytes before grammar width component and checksum decisions', function (): void {
    foreach (['12345679', '123456782'] as $value) {
        $boundary = str_repeat(' ', 128 - strlen($value)).$value;
        expect(strlen($boundary))->toBe(128)->and(Tfn::parse($boundary)->value())->toBe($value);
    }
    foreach ([str_repeat(' ', 120).'123456782', str_repeat('X', 129), str_repeat('0', 129), str_repeat(' ', 121).'00000000', str_repeat(' ', 118).'123 456 781'] as $input) {
        expect(strlen($input))->toBe(129)->and(Tfn::check($input))->toBe(InputRejection::TooLarge)
            ->and(Tfn::isValid($input))->toBeFalse()->and(Tfn::tryParse($input))->toBeNull();
        try {
            Tfn::parse($input);
            test()->fail('Oversized original TFN input must be refused.');
        } catch (InvalidTfnException $exception) {
            expect($exception->reason)->toBe(InputRejection::TooLarge)->and($exception->value)->toBe(Redact::label($input));
        }
    }
});

it('protects all native inputs and typed exception-factory parameters', function (): void {
    foreach (['__construct', 'parse', 'tryParse', 'check', 'isValid'] as $method) {
        $parameters = (new ReflectionMethod(Tfn::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value'])
            ->and($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    foreach (['invalidFormat', 'invalidLength', 'invalidComponent', 'invalidChecksum'] as $method) {
        expect((new ReflectionMethod(InvalidTfnException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        $exception = InvalidTfnException::$method(' 123 456 781 ');
        expect($exception->value)->toBe(' 123 456 781 ')
            ->and($exception->getMessage())->not->toContain('123456781')->not->toContain('123 456 781');
    }
});

it('protects captured exception and wrong-native-selector TypeError trace arguments', function (): void {
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        foreach ([
            static fn () => Tfn::parse(' 123 456 781 '),
            static fn () => Tfn::parse('123456782')->format('123456782'),
            static fn () => Tfn::fake(seed: '123456782'),
            static fn () => Tfn::fake(now: '123456782'),
        ] as $call) {
            try {
                $call();
                test()->fail('Invalid TFN input or selector must throw.');
            } catch (InvalidTfnException|TypeError $exception) {
                $frames = 0;
                foreach ($exception->getTrace() as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && ! str_starts_with($frame['class'], 'Stdnum\\Tests\\')) {
                        foreach ($frame['args'] ?? [] as $argument) {
                            $frames++;
                            expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                        }
                    }
                }
                expect($frames)->toBeGreaterThan(0)->and($exception->getMessage())->not->toContain('123456782')
                    ->not->toContain('123456781')->not->toContain('123 456 781')
                    ->and($exception->getPrevious())->toBeNull();
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});

it('protects the Faker helper RNG selector when called with a wrongly typed sensitive string', function (): void {
    expect(class_exists(TfnFaker::class))->toBeTrue();
    expect((new ReflectionMethod(TfnFaker::class, 'build'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        TfnFaker::build('123456782');
        test()->fail('A wrongly typed internal RNG selector must raise TypeError.');
    } catch (TypeError $exception) {
        $frames = 0;
        foreach ($exception->getTrace() as $frame) {
            if (($frame['class'] ?? '') === TfnFaker::class) {
                $frames++;
                expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        expect($frames)->toBeGreaterThan(0)->and($exception->getMessage())->not->toContain('123456782');
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});
