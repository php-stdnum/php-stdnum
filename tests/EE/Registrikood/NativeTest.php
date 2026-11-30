<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\EE\InvalidRegistrikoodException;
use Stdnum\EE\Registrikood;
use Stdnum\EE\RegistrikoodFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Verification\ExistenceVerifiable;

beforeEach(function (): void {
    expect(class_exists(Registrikood::class))->toBeTrue();
});

it('preserves the RIK authority code across every textual registry code surface', function (): void {
    try {
        // Published on RIK's own contact/footer pages; no register lookup is made.
        $raw = '70000310';
        foreach ([new Registrikood($raw), Registrikood::parse($raw), Registrikood::tryParse($raw)] as $number) {
            expect($number)->toBeInstanceOf(Registrikood::class)->and($number->value)->toBe($raw)
                ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and($number->getCode())->toBe($raw)->and((string) $number)->toBe($raw)
                ->and($number->jsonSerialize())->toBe($raw)
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                ->and($number->format())->toBe($raw)->and($number->format(RegistrikoodFormat::Raw))->toBe($raw)
                ->and($number->format(RegistrikoodFormat::Masked))->toBe('********');
        }
        expect(Registrikood::check($raw))->toBeNull()->and(Registrikood::isValid($raw))->toBeTrue()
            ->and(Registrikood::corroboration())->toBe([]);
        $reflection = new ReflectionClass(Registrikood::class);
        expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
            ->and(array_map(static fn (UnitEnum $case): string => $case->name, RegistrikoodFormat::cases()))->toBe(['Raw', 'Masked']);
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('keeps eight significant digits including zeros without claiming allocation or legal form', function (): void {
    try {
        foreach (['00000000', '00000001', '00000010', '00000100', '00001000', '00010000', '00100000', '01000000', '10000000', '70000310', '80000000', '90000000', '99999999'] as $raw) {
            expect(Registrikood::parse($raw)->getCode())->toBe($raw)
                ->and(Registrikood::parse($raw)->compact())->toBe($raw)
                ->and(Registrikood::tryParse($raw)?->value())->toBe($raw)
                ->and(Registrikood::check($raw))->toBeNull();
        }
        expect(method_exists(Registrikood::class, 'getLegalForm'))->toBeFalse()
            ->and(method_exists(Registrikood::class, 'getIssuer'))->toBeFalse()
            ->and(method_exists(Registrikood::class, 'getCheckDigit'))->toBeFalse();
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('does not invent a checksum or complete historical leading digit whitelist', function (): void {
    try {
        // These are independent lexical probes, not asserted issued values. No
        // competent ordinary-code checksum or exhaustive allocation domain was
        // acquired; all eight numeric positions therefore remain structural only.
        foreach (range(0, 7) as $position) {
            foreach (range(0, 9) as $digit) {
                $raw = substr_replace('00000000', (string) $digit, $position, 1);
                expect(Registrikood::check($raw))->toBeNull()->and(Registrikood::isValid($raw))->toBeTrue()
                    ->and(Registrikood::parse($raw)->getCode())->toBe($raw);
            }
        }
        foreach (range(0, 9) as $last) {
            expect(Registrikood::check('7000031'.$last))->toBeNull();
        }
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('tolerates only the six outer ASCII whitespace characters around registry code text', function (): void {
    try {
        foreach ([" ", "\t", "\r", "\n", "\v", "\f", " \t\r\n\v\f"] as $outer) {
            expect(Registrikood::parse($outer.'00000001'.$outer)->compact())->toBe('00000001')
                ->and(Registrikood::check($outer.'00000001'.$outer))->toBeNull();
        }
        foreach (['70 000310', '7000031-0', '7000.0310', '7000/0310', '+70000310', '-70000310', 'EE70000310', 'Registrikood 70000310', "7000\t0310", "7000\n0310", "\u{00A0}70000310", "70000310\u{200B}", "\0 70000310", "70000310\0"] as $raw) {
            expect(Registrikood::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Registrikood::tryParse($raw))->toBeNull()->and(Registrikood::isValid($raw))->toBeFalse();
        }
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('rejects non ASCII characters at every registry code position', function (): void {
    try {
        foreach (range(0, 7) as $position) {
            foreach (['A', 'z', 'é', '١', '１', '/', '.', ',', '-', "\0", "\x01", "\x7F", "\u{00A0}", "\u{200B}"] as $character) {
                $raw = substr_replace('00000001', $character, $position, 1);
                expect(Registrikood::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                    ->and(Registrikood::tryParse($raw))->toBeNull()->and(Registrikood::isValid($raw))->toBeFalse();
            }
        }
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('reports syntax before width and bounds the original registry code input before trimming', function (): void {
    try {
        expect(Registrikood::check(''))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Registrikood::check(" \t\r\n\v\f"))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Registrikood::check('0000000X1'))->toBe(GenericInvalidReason::InvalidFormat);
        foreach (range(1, 128) as $width) {
            if ($width !== 8) {
                expect(Registrikood::check(str_repeat('0', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
        foreach ([str_repeat('0', 129), str_repeat(' ', 129), str_repeat(' ', 121).'00000001'] as $raw) {
            expect(Registrikood::check($raw))->toBe(InputRejection::TooLarge)
                ->and(Registrikood::tryParse($raw))->toBeNull()->and(Registrikood::isValid($raw))->toBeFalse();
        }
        expect(Registrikood::parse(str_repeat(' ', 120).'00000001')->compact())->toBe('00000001');
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('keeps registry code identity separate from VAT personal and tax register formation', function (): void {
    try {
        expect(is_subclass_of(Registrikood::class, NationalVatNumber::class))->toBeFalse()
            ->and(is_subclass_of(Registrikood::class, ExistenceVerifiable::class))->toBeFalse()
            ->and(is_subclass_of(Registrikood::class, Fakeable::class))->toBeTrue()
            ->and(method_exists(Registrikood::class, 'fake'))->toBeTrue()
            ->and(method_exists(Registrikood::class, 'getTaxRegisterCode'))->toBeFalse()
            ->and(method_exists(Registrikood::class, 'getBody'))->toBeFalse();
        foreach (['EE100523377', 'EE70000310', 'A0000000000'] as $raw) {
            expect(Registrikood::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
        }
        expect(Registrikood::check('00000000000'))->toBe(GenericInvalidReason::InvalidLength);
        // §59 tax-register 7-3-1 has a different issuing context. Numeric overlap
        // supplies no evidence of that context: this parser performs lexical checks
        // only, with no tax checksum, conversion or registration assertion.
        foreach (['60000008', '60000000', '60000009'] as $raw) {
            expect(Registrikood::parse($raw)->getCode())->toBe($raw)->and(Registrikood::corroboration())->toBe([]);
        }
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('returns bounded redacted typed errors for original registry code input', function (): void {
    try {
        foreach ([[' 7000031 ', GenericInvalidReason::InvalidLength], ['EE70000310', GenericInvalidReason::InvalidFormat], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
            expect(Registrikood::check($raw))->toBe($reason)->and(Registrikood::tryParse($raw))->toBeNull();
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Registrikood($raw) : Registrikood::parse($raw);
                    test()->fail('Invalid registry code must throw its typed exception.');
                } catch (InvalidRegistrikoodException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                        ->and($error->getMessage())->not->toContain(trim($raw))->and($error->getPrevious())->toBeNull();
                }
            }
        }
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});

it('protects registry code arguments and presentation choices in actual mistyped calls', function (): void {
    try {
        $old = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-registrikood-918273';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Registrikood::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Registrikood([$marker]) : Registrikood::$method([$marker]);
                    test()->fail('Registry code arguments must remain typed strings.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Registrikood::class));
                    expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
            try {
                Registrikood::parse('70000310')->format([$marker]);
                test()->fail('Registry code presentation choice must remain typed.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $old);
        }
    } catch (InvalidRegistrikoodException $error) {
        test()->fail('A required registry-code success was rejected: '.$error::class);
    }
});
