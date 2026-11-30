<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CA\BusinessNumber;
use Stdnum\CA\GstHst;
use Stdnum\CA\GstHstFormat;
use Stdnum\CA\InvalidGstHstException;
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
use Stdnum\Tests\CA\GstHst\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('declares the exact complete Canadian GST HST format-only capability', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    expect(class_exists(InvalidGstHstException::class))->toBeTrue()
        ->and(enum_exists(GstHstFormat::class))->toBeTrue();
    $type = new ReflectionClass(GstHst::class);
    expect($type->isFinal())->toBeTrue()->and($type->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $interface) {
        expect($type->implementsInterface($interface))->toBeTrue();
    }
    foreach ([SemanticExtractor::class, NationalVatNumber::class, ExistenceVerifiable::class] as $interface) {
        expect($type->implementsInterface($interface))->toBeFalse();
    }
    foreach (['verify', 'getStatus', 'isRegistered', 'isIssued', 'getHolder', 'isCompany', 'getLegalForm', 'isSimplified', 'isOrdinary', 'getRegistrationClass', 'getTaxRegistration', 'fromNationalNumber'] as $method) {
        expect($type->hasMethod($method))->toBeFalse();
    }
    expect(GstHst::corroboration())->toBe([])
        ->and(is_subclass_of(InvalidGstHstException::class, InvalidNumberException::class))->toBeTrue();
    foreach (['invalidChecksum', 'invalidComponent', 'invalidAllocation', 'invalidStatus'] as $method) {
        expect(method_exists(InvalidGstHstException::class, $method))->toBeFalse();
    }
    $metadata = $type->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe('ca.gst_hst')->and($metadata->iso)->toBe(Iso::CA)
        ->and($metadata->kind)->toBe(Kind::Vat)->and($metadata->kinds())->toBe([Kind::Vat, Kind::Tax]);
    expect(array_map(static fn (UnitEnum $case): string => $case->name, GstHstFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
});

it('preserves independent complete GST HST lexical examples and native formats', function (string $input, string $canonical, string $separated, string $masked): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    expect(GstHst::check($input))->toBeNull()->and(GstHst::isValid($input))->toBeTrue();
    $tried = GstHst::tryParse($input);
    expect($tried)->toBeInstanceOf(GstHst::class);
    foreach ([new GstHst($input), GstHst::parse($input), $tried] as $value) {
        expect($value->value)->toBe($canonical)->and($value->value())->toBe($canonical)
            ->and($value->compact())->toBe($canonical)->and(strlen($value->compact()))->toBe(15)
            ->and((string) $value)->toBe($canonical)->and($value->jsonSerialize())->toBe($canonical)
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($value->format())->toBe($canonical)->and($value->format(GstHstFormat::Raw))->toBe($canonical)
            ->and($value->format(GstHstFormat::Separated))->toBe($separated)
            ->and($value->format(GstHstFormat::Masked))->toBe($masked)
            ->and(GstHst::parse($value->format(GstHstFormat::Separated))->compact())->toBe($canonical);
    }
})->with(TestVectors::VALID);

it('reports independent GST HST envelope-before-width reasons and original input', function (string $input, InvalidReason $reason): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    expect(GstHst::check($input))->toBe($reason)->and(GstHst::isValid($input))->toBeFalse()
        ->and(GstHst::tryParse($input))->toBeNull();
    foreach ([static fn () => new GstHst($input), static fn () => GstHst::parse($input)] as $call) {
        try {
            $call();
            test()->fail('A malformed GST/HST format must throw its exact typed exception.');
        } catch (InvalidNumberException $error) {
            expect($error::class)->toBe(InvalidGstHstException::class)
                ->and($error->reason)->toBe($reason)->and($error->value)->toBe($input);
        }
    }
})->with(TestVectors::INVALID);

it('keeps every GST HST numeric position lexical without checksum or allocation restrictions', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    foreach (array_merge(range(0, 8), range(11, 14)) as $position) {
        foreach (range(0, 9) as $digit) {
            $input = substr_replace('012345678RT0001', (string) $digit, $position, 1);
            expect(GstHst::check($input))->toBeNull()
                ->and(GstHst::parse($input)->compact())->toBe($input);
        }
    }
    foreach (['0000', '0001', '0002', '0042', '9998', '9999'] as $reference) {
        expect(GstHst::check('000000000RT'.$reference))->toBeNull();
    }
});

it('enforces the original GST HST byte bound before trimming or judging the envelope', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    $compactBoundary = str_repeat(' ', 113).'012345678RT0001';
    $printedBoundary = str_repeat(' ', 111).'012345678 RT 0001';
    foreach ([$compactBoundary, $printedBoundary] as $input) {
        expect(strlen($input))->toBe(128)->and(GstHst::parse($input)->compact())->toBe('012345678RT0001');
    }
    expect(GstHst::check(str_repeat('0', 122).'RT0001'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(GstHst::check(str_repeat('X', 128)))->toBe(GenericInvalidReason::InvalidFormat);
    foreach ([str_repeat(' ', 114).'012345678RT0001', str_repeat(' ', 112).'012345678 RT 0001', str_repeat('0', 129), str_repeat('X', 129), str_repeat("\000", 129)] as $input) {
        expect(strlen($input))->toBe(129)->and(GstHst::check($input))->toBe(InputRejection::TooLarge)
            ->and(GstHst::isValid($input))->toBeFalse()->and(GstHst::tryParse($input))->toBeNull();
        try {
            GstHst::parse($input);
            test()->fail('Original GST/HST inputs above 128 bytes must be refused.');
        } catch (InvalidNumberException $error) {
            expect($error::class)->toBe(InvalidGstHstException::class)
                ->and($error->reason)->toBe(InputRejection::TooLarge)
                ->and($error->value)->toBe(substr($input, 0, 8).'…'.substr($input, -8).' (len 129)');
        }
    }
});

it('retains original malformed GST HST presentation after case folding and trimming', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    foreach ([
        [" \t12345678 rt 0001\r\n", GenericInvalidReason::InvalidLength],
        [" \t123456789 rP 0001\r\n", GenericInvalidReason::InvalidFormat],
        [" \t123456789 rT 00A1\r\n", GenericInvalidReason::InvalidFormat],
    ] as [$input, $reason]) {
        foreach ([static fn () => GstHst::parse($input), static fn () => new GstHst($input)] as $call) {
            try {
                $call();
                test()->fail('Malformed GST/HST presentation must retain its original argument.');
            } catch (InvalidNumberException $error) {
                expect($error::class)->toBe(InvalidGstHstException::class)
                    ->and($error->reason)->toBe($reason)->and($error->value)->toBe($input);
            }
        }
    }
});

it('allows the six outer ASCII whitespace bytes without stripping any internal byte', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $byte) {
        expect(GstHst::parse($byte.'012345678RT0001'.$byte)->compact())->toBe('012345678RT0001')
            ->and(GstHst::parse($byte.'012345678 RT 0001'.$byte)->compact())->toBe('012345678RT0001')
            ->and(GstHst::check('012'.$byte.'345678RT0001'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(GstHst::check('012345678RT00'.$byte.'01'))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('keeps the nine-digit BN and full GST HST lexical products distinct', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    foreach (['123456789', '012345678', '000000000'] as $bn) {
        expect(BusinessNumber::check($bn))->toBeNull()
            ->and(GstHst::check($bn))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(GstHst::parse($bn.'RT0001')->compact())->toBe($bn.'RT0001')
            ->and(BusinessNumber::check($bn.'RT0001'))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('marks every GST HST input selector and factory sensitive without temporal options', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $parameters = (new ReflectionMethod(GstHst::class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect((string) $parameters[0]->getType())->toBe('string')
            ->and($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    expect((new ReflectionMethod(GstHst::class, 'format'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    foreach (['__construct', 'invalidFormat', 'invalidLength', 'inputTooLarge', 'forInput'] as $method) {
        expect((new ReflectionMethod(InvalidGstHstException::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
});

it('refuses numeric GST HST arguments instead of coercing or fabricating a program account', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    foreach (['parse', 'tryParse', 'check', 'isValid'] as $method) {
        expect(static fn () => GstHst::$method(1234567890001))->toThrow(TypeError::class);
    }
    expect(static fn () => new GstHst(1234567890001))->toThrow(TypeError::class);
});

it('protects actual GST HST exceptions and TypeError traces with raw argument capture', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $needle = '012345678RT0001-private';
    $assertSafe = static function (Throwable $error) use ($needle): void {
        expect($error->getMessage())->not->toContain($needle);
        $libraryFrames = 0;
        foreach ($error->getTrace() as $frame) {
            if (! isset($frame['class']) || ! str_starts_with($frame['class'], 'Stdnum\\')) {
                continue;
            }
            $libraryFrames++;
            expect($frame['args'] ?? null)->toBeArray();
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
                } elseif (is_object($argument)) {
                    foreach (get_object_vars($argument) as $part) {
                        $walk($part);
                    }
                }
            };
            foreach ($frame['args'] as $argument) {
                $walk($argument);
            }
        }
        expect($libraryFrames)->toBeGreaterThan(0);
    };
    try {
        foreach ([static fn () => GstHst::parse(" \t".$needle."\r\n"), static fn () => new GstHst($needle)] as $call) {
            try {
                $call();
                test()->fail('Malformed GST/HST input must reach a safe typed exception.');
            } catch (InvalidNumberException $error) {
                expect($error::class)->toBe(InvalidGstHstException::class)
                    ->and($error->reason)->toBe(GenericInvalidReason::InvalidFormat);
                $assertSafe($error);
            }
        }
        foreach ([
            static fn () => new GstHst([$needle]),
            static fn () => GstHst::parse([$needle]),
            static fn () => GstHst::tryParse([$needle]),
            static fn () => GstHst::check([$needle]),
            static fn () => GstHst::isValid([$needle]),
            static fn () => GstHst::parse('012345678RT0001')->format([$needle]),
            static fn () => InvalidGstHstException::invalidFormat([$needle]),
            static fn () => InvalidGstHstException::invalidLength([$needle]),
            static fn () => InvalidGstHstException::inputTooLarge([$needle]),
            static fn () => InvalidGstHstException::invalidFormat('bad')->forInput([$needle]),
        ] as $call) {
            try {
                $call();
                test()->fail('Wrongly typed GST/HST arguments must fail before coercion.');
            } catch (TypeError $error) {
                $assertSafe($error);
            }
        }
        foreach (['invalidFormat', 'invalidLength'] as $method) {
            $first = InvalidGstHstException::$method($needle);
            $other = InvalidGstHstException::$method('different-argument');
            expect($first->getMessage())->toBe($other->getMessage())->and($first->value)->toBe($needle);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
