<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\IN\InvalidPanException;
use Stdnum\IN\Pan;
use Stdnum\IN\PanFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Verification\ExistenceVerifiable;

beforeEach(function (): void {
    expect(class_exists(Pan::class))->toBeTrue();
});

it('keeps PAN serial and opaque alphabetic control across textual surfaces', function (): void {
    try {
        // Synthetic lexical example authored from the Income Tax Department's
        // formation description, not an issued PAN or a calculated control.
        $raw = 'AAAPA0001A';
        foreach ([new Pan($raw), Pan::parse($raw), Pan::tryParse($raw)] as $number) {
            expect($number)->toBeInstanceOf(Pan::class)->and($number->value)->toBe($raw)
                ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                ->and($number->format())->toBe($raw)->and($number->format(PanFormat::Raw))->toBe($raw)
                ->and($number->format(PanFormat::Masked))->toBe('**********')
                ->and($number->getSeries())->toBe('AAA')->and($number->getHolderTypeCode())->toBe('P')
                ->and($number->getNameInitial())->toBe('A')->and($number->getSerial())->toBe('0001')
                ->and($number->getControlCharacter())->toBe('A');
        }
        expect(Pan::check($raw))->toBeNull()->and(Pan::isValid($raw))->toBeTrue()
            ->and(Pan::corroboration())->toBe([]);
        $reflection = new ReflectionClass(Pan::class);
        expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
            ->and(array_map(static fn (UnitEnum $case): string => $case->name, PanFormat::cases()))->toBe(['Raw', 'Masked']);
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});

it('uses the ten authority holder status letters and full nonzero serial domain', function (): void {
    try {
        // Primary PAN information booklet: AAA..ZZZ; status A B C F G H J L P T;
        // fifth letter names an initial, serial0001..9999, final alphabetic check.
        foreach (str_split('ABCFGHJLPT') as $holder) {
            foreach (['0001', '0009', '0010', '0100', '1000', '9999'] as $serial) {
                $raw = 'ZZZ'.$holder.'Z'.$serial.'Z';
                expect(Pan::parse($raw)->getHolderTypeCode())->toBe($holder)
                    ->and(Pan::parse($raw)->getSerial())->toBe($serial)
                    ->and(Pan::check($raw))->toBeNull();
            }
            expect(Pan::check('AAA'.$holder.'A0000A'))->toBe(GenericInvalidReason::InvalidComponent);
        }
        foreach (array_diff(range('A', 'Z'), str_split('ABCFGHJLPT')) as $holder) {
            expect(Pan::check('AAA'.$holder.'A0001A'))->toBe(GenericInvalidReason::InvalidComponent);
        }
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});

it('retains every letter at each opaque PAN alphabetic position without invented control arithmetic', function (): void {
    try {
        foreach ([0, 1, 2, 4, 9] as $position) {
            foreach (range('A', 'Z') as $letter) {
                $raw = substr_replace('AAAPA0001A', $letter, $position, 1);
                expect(Pan::check($raw))->toBeNull()->and(Pan::parse($raw)->value())->toBe($raw);
            }
        }
        foreach ([5, 6, 7, 8] as $position) {
            foreach (range(0, 9) as $digit) {
                $raw = substr_replace('AAAPA9999A', (string) $digit, $position, 1);
                expect(Pan::check($raw))->toBeNull()->and(Pan::parse($raw)->getSerial())->toBe(substr($raw, 5, 4));
            }
        }
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});

it('accepts ASCII case and outer whitespace only as declared PAN input tolerance', function (): void {
    try {
        expect(Pan::parse('aaapa0001a')->value())->toBe('AAAPA0001A');
        foreach ([" ", "\t", "\r", "\n", "\v", "\f", " \t\r\n\v\f"] as $outer) {
            expect(Pan::parse($outer.'AaApA0001a'.$outer)->compact())->toBe('AAAPA0001A');
        }
        foreach (['AAA PA0001A', 'AAAPA-0001-A', '+AAAPA0001A', "AAAPA0001A\0", "\0AAAPA0001A", "\u{00A0}AAAPA0001A", "AAAPA0001A\u{200B}"] as $raw) {
            expect(Pan::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
        }
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});

it('checks PAN grammar at every field before components and rejects foreign alphabets', function (): void {
    try {
        foreach (range(0, 9) as $position) {
            $wrongField = in_array($position, [5, 6, 7, 8], true) ? 'A' : '0';
            expect(Pan::check(substr_replace('AAAPA0001A', $wrongField, $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
            foreach (['é', 'Ñ', '١', '１', '-', '.', '/', "\0", "\x7f", "\u{200B}"] as $character) {
                expect(Pan::check(substr_replace('AAAPA0001A', $character, $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
            }
        }
        expect(Pan::check(''))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Pan::check(" \t\r\n\v\f"))->toBe(GenericInvalidReason::InvalidFormat);
        foreach (range(1, 128) as $width) {
            if ($width !== 10) {
                expect(Pan::check(str_repeat('A', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
        foreach ([str_repeat('A', 129), str_repeat(' ', 129), str_repeat(' ', 119).'AAAPA0001A'] as $raw) {
            expect(Pan::check($raw))->toBe(InputRejection::TooLarge)->and(Pan::tryParse($raw))->toBeNull()
                ->and(Pan::isValid($raw))->toBeFalse();
        }
        expect(Pan::parse(str_repeat(' ', 118).'AAAPA0001A')->value())->toBe('AAAPA0001A');
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});

it('keeps PAN separate from GST registration status and issuer-generated control formation', function (): void {
    try {
        expect(is_subclass_of(Pan::class, ExistenceVerifiable::class))->toBeFalse()
            ->and(is_subclass_of(Pan::class, Fakeable::class))->toBeTrue()
            ->and(method_exists(Pan::class, 'fake'))->toBeTrue()
            ->and(method_exists(Pan::class, 'getHolderName'))->toBeFalse()
            ->and(method_exists(Pan::class, 'getGstin'))->toBeFalse();
        expect(Pan::check('27AAAPA0001A1Z0'))->toBe(GenericInvalidReason::InvalidLength)
            ->and(Pan::check('INAAAPA0001A'))->toBe(GenericInvalidReason::InvalidLength)
            ->and(Pan::check('AAAA00001A'))->toBe(GenericInvalidReason::InvalidFormat);
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});

it('returns safe PAN errors for the original caller input', function (): void {
    try {
        foreach ([[' AAAPA0000A ', GenericInvalidReason::InvalidComponent], ['AAADA0001A', GenericInvalidReason::InvalidComponent], ['AAAPA0001', GenericInvalidReason::InvalidLength], ['AAAPA0001!', GenericInvalidReason::InvalidFormat], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
            expect(Pan::check($raw))->toBe($reason)->and(Pan::tryParse($raw))->toBeNull()->and(Pan::isValid($raw))->toBeFalse();
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Pan($raw) : Pan::parse($raw);
                    test()->fail('Invalid PAN must throw.');
                } catch (InvalidPanException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                        ->and($error->getMessage())->not->toContain(trim($raw))->and($error->getPrevious())->toBeNull();
                }
            }
        }
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});

it('redacts PAN arguments and presentation choices from actual TypeError traces', function (): void {
    try {
        $previous = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-pan-example-918273';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Pan::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Pan([$marker]) : Pan::$method([$marker]);
                    test()->fail('PAN arguments must remain typed strings.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Pan::class));
                    expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
            try {
                Pan::parse('AAAPA0001A')->format([$marker]);
                test()->fail('PAN presentation choices must remain typed.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    } catch (InvalidPanException $error) {
        test()->fail('Required Pan success was rejected: '.$error::class);
    }
});
