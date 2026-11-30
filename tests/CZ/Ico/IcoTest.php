<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\CZ\Ico;
use Stdnum\CZ\IcoFormat;
use Stdnum\CZ\InvalidIcoException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Tests\CZ\Ico\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

beforeEach(function (): void {
    expect(class_exists(Ico::class))->toBeTrue();
});

it('preserves the official IČO worked example in every textual value surface', function (): void {
    try {
        foreach ([new Ico('47117061'), Ico::parse(" \t\n47117061\r\v\f"), Ico::tryParse('47117061')] as $number) {
            expect($number)->toBeInstanceOf(Ico::class)->and($number->value)->toBe('47117061')
                ->and($number->value())->toBe('47117061')->and($number->compact())->toBe('47117061')
                ->and((string) $number)->toBe('47117061')->and($number->jsonSerialize())->toBe('47117061')
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"47117061"')
                ->and($number->format())->toBe('47117061')->and($number->format(IcoFormat::Raw))->toBe('47117061')
                ->and($number->format(IcoFormat::Masked))->toBe('********')
                ->and($number->getBody())->toBe('4711706')->and($number->getCheckDigit())->toBe('1')
                ->and($number->hasValidChecksum())->toBeTrue();
        }
        $class = new ReflectionClass(Ico::class);
        expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue()
            ->and(Ico::check('47117061'))->toBeNull()->and(Ico::isValid('47117061'))->toBeTrue()
            ->and(Ico::corroboration())->toBe([])
            ->and(IcoFormat::cases())->toBe([IcoFormat::Raw, IcoFormat::Masked]);
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('diagnoses all ordinary IČO remainders without rejecting unclassified historical shapes', function (): void {
    try {
        $remainders = [];
        foreach (TestVectors::native() as $row) {
            $remainders[$row['remainder']] = true;
            foreach (range(0, 9) as $control) {
                $raw = $row['body'].$control;
                $number = Ico::parse($raw);
                expect($number->compact())->toBe($raw)->and($number->getBody())->toBe($row['body'])
                    ->and($number->getCheckDigit())->toBe((string) $control)
                    ->and($number->hasValidChecksum())->toBe((string) $control === $row['control'])
                    ->and($number->hasValidChecksum())->toBe(TestVectors::hasControl($raw))
                    ->and(Ico::check($raw))->toBeNull()->and(Ico::isValid($raw))->toBeTrue();
            }
        }
        ksort($remainders);
        expect(array_keys($remainders))->toBe(range(0, 10));
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('handles ADDO zero and ten remainders and its difference-ten substitution independently', function (): void {
    try {
        // r0 -> difference11 ->1; r10 ->difference1 ->1; r1 ->difference10 ->0.
        foreach ([['00000001', true], ['00000000', false], ['00000051', true], ['00000050', false], ['00000060', true], ['00000061', false]] as [$raw, $ordinary]) {
            $number = Ico::parse($raw);
            expect($number->compact())->toBe($raw)->and($number->hasValidChecksum())->toBe($ordinary)
                ->and(Ico::isValid($raw))->toBeTrue();
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('keeps significant zeros and accepts possible historic controls without inventing allocation', function (): void {
    try {
        // Synthetic shape examples, not claimed to have been issued historically.
        foreach (['00000000', '00000001', '00000009', '99999999', '47117060'] as $raw) {
            expect(Ico::parse($raw)->value())->toBe($raw)->and(Ico::check($raw))->toBeNull();
        }
        expect(Ico::parse('00000000')->hasValidChecksum())->toBeFalse()
            ->and(Ico::parse('00000001')->hasValidChecksum())->toBeTrue()
            ->and(Ico::parse('47117060')->hasValidChecksum())->toBeFalse();
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('accepts the issuing-statistics-authority identifier printed on the ROS document cover', function (): void {
    try {
        // ČSÚ official ROS publication p1 names its own institutional IČ00025593.
        $number = Ico::parse('00025593');
        expect($number->compact())->toBe('00025593')->and($number->getBody())->toBe('0002559')
            ->and($number->getCheckDigit())->toBe('3')->and($number->hasValidChecksum())->toBeTrue();
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('rejects IČO character and separator errors before numeric width', function (): void {
    try {
        foreach (['', " \t\r\n\v\f", 'CZ47117061', '4711706X', '4711-7061', '4711 7061', '4711706.1', '47\0'.'17061', '４７１１７０６１', '٤٧١١٧٠٦١', "\u{00a0}47117061", "47117061\u{00a0}", "4711\n7061"] as $raw) {
            expect(Ico::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Ico::tryParse($raw))->toBeNull()->and(Ico::isValid($raw))->toBeFalse();
        }
        foreach (range(1, 128) as $width) {
            if ($width !== 8) {
                expect(Ico::check(str_repeat('0', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('bounds the raw IČO input before trimming at exactly128bytes', function (): void {
    try {
        expect(Ico::parse(str_repeat(' ', 120).'47117061')->compact())->toBe('47117061');
        foreach ([str_repeat(' ', 121).'47117061', str_repeat('0', 129), str_repeat(' ', 129), str_repeat('X', 129)] as $raw) {
            expect(Ico::check($raw))->toBe(InputRejection::TooLarge)->and(Ico::tryParse($raw))->toBeNull()
                ->and(Ico::isValid($raw))->toBeFalse();
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('keeps IČO distinct from DIČ VAT personal numbers and ten-digit premises identifiers', function (): void {
    try {
        expect(is_subclass_of(Ico::class, NationalVatNumber::class))->toBeFalse()
            ->and(is_subclass_of(Ico::class, ExistenceVerifiable::class))->toBeFalse()
            ->and(Ico::check('CZ47117061'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Ico::check('4711706100'))->toBe(GenericInvalidReason::InvalidLength)
            ->and(Ico::check('0000000000'))->toBe(GenericInvalidReason::InvalidLength)
            ->and(Ico::check('850101/0001'))->toBe(GenericInvalidReason::InvalidFormat);
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('retains only bounded redacted IČO input in typed safe errors', function (): void {
    try {
        foreach ([[' CZ47117061 ', GenericInvalidReason::InvalidFormat], ['4711706', GenericInvalidReason::InvalidLength], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Ico($raw) : Ico::parse($raw);
                    test()->fail('Invalid IČO must throw its typed exception.');
                } catch (InvalidIcoException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                        ->and($error->getMessage())->not->toContain(trim($raw))->and($error->getPrevious())->toBeNull();
                }
            }
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});

it('protects typed IČO inputs and format choices in actual error traces', function (): void {
    try {
        $old = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-ico-729184';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Ico::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Ico([$marker]) : Ico::$method([$marker]);
                    test()->fail('IČO arguments must be typed strings.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $f): bool => ($f['class'] ?? '') === Ico::class));
                    expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
            try {
                Ico::parse('47117061')->format([$marker]);
                test()->fail('IČO presentation choice must be typed.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $old);
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected IČO exception: '.$error::class);
    }
});
