<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\IN\Gstin;
use Stdnum\IN\GstinFormat;
use Stdnum\IN\InvalidGstinException;
use Stdnum\IN\Pan;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Tests\IN\Gstin\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

beforeEach(function (): void {
    expect(class_exists(Gstin::class))->toBeTrue();
});

it('constructs every base-36 terminal of the ordinary GSTIN receiver profile', function (): void {
    // The independent LinkedFields reference enumerates the terminal that makes the residue zero.
    $seeds = [
        9, 8, 28, 4, 55, 42, 81, 15, 1, 91, 30, 6,
        49, 17, 72, 112, 36, 64, 61, 101, 35, 165, 23, 7,
        0, 16, 34, 5, 18, 3, 31, 10, 11, 14, 45, 2,
    ];
    $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $fixtures = [];
    foreach ($seeds as $index => $seed) {
        $fixtures[$seed] = '22'.Pan::fake(seed: $seed)->compact().'1Z'.$alphabet[$index];
    }
    expect(hash('sha256', implode("\n", $fixtures)."\n"))->toBe('4fc69d5f775b3f0f08515bbc156bd258cfa6f9f0e166aa1187606a4629b518d9');
    foreach ($fixtures as $seed => $expected) {
        expect(Gstin::check($expected))->toBeNull();
        try {
            $number = Gstin::fake(seed: $seed);
        } catch (InvalidGstinException $rejection) {
            if (! in_array($rejection->reason, [GenericInvalidReason::InvalidLength, GenericInvalidReason::InvalidFormat], true)) {
                throw $rejection;
            }
            $number = $rejection->reason;
        }
        expect($number)->toBeInstanceOf(Gstin::class);
        expect($number->compact() === $expected)->toBeTrue()
            ->and($number->getCheckCharacter())->toBe($expected[-1]);
    }
});

it('preserves the authority GSTIN field illustration on every textual surface', function (): void {
    try {
        $raw = '22AAAAA0000A1Z5';
        foreach ([new Gstin($raw), Gstin::parse($raw), Gstin::tryParse($raw)] as $number) {
            expect($number)->toBeInstanceOf(Gstin::class)->and($number->value)->toBe($raw)
                ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                ->and($number->format())->toBe($raw)->and($number->format(GstinFormat::Raw))->toBe($raw)
                ->and($number->format(GstinFormat::Masked))->toBe('***************')
                ->and($number->getStateCode())->toBe('22')->and($number->getNationalIdentifier())->toBe('AAAAA0000A')
                ->and($number->getEntityCode())->toBe('1Z')->and($number->getCheckCharacter())->toBe('5');
        }
        expect(Gstin::check($raw))->toBeNull()->and(Gstin::isValid($raw))->toBeTrue()
            ->and(Gstin::corroboration())->toBe([]);
        $reflection = new ReflectionClass(Gstin::class);
        expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
            ->and(array_map(static fn (UnitEnum $case): string => $case->name, GstinFormat::cases()))->toBe(['Raw', 'Masked']);
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('does not force normal PAN Z formation on TAN and special GST registration envelopes', function (): void {
    try {
        foreach (TestVectors::ACCEPTED as $raw) {
            expect(Gstin::parse($raw)->value())->toBe($raw)->and(Gstin::check($raw))->toBeNull()
                ->and(Gstin::tryParse($raw)?->getNationalIdentifier())->toBe(substr($raw, 2, 10));
        }
        expect(Pan::isValid('AAAPA0001A'))->toBeTrue()
            ->and(Gstin::isValid('AAAPA0001A'))->toBeFalse()
            ->and(Pan::isValid('27AAAPA0001A1Z0'))->toBeFalse()
            ->and(Pan::isValid(Gstin::parse('22AAAAA0000A1Z5')->getNationalIdentifier()))->toBeFalse()
            ->and(Pan::isValid(Gstin::parse('27AAAA00001A1D0')->getNationalIdentifier()))->toBeFalse();
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('keeps state entity category and check domains opaque until competent rules are qualified', function (): void {
    try {
        // This is the declared broad structural contract, not an assertion that
        // these codes are allocated or controls correct. No state-map or arithmetic
        // strictness is borrowed from invoice location codes or comparison oracles.
        foreach (range(0, 99) as $state) {
            $code = str_pad((string) $state, 2, '0', STR_PAD_LEFT);
            expect(Gstin::parse($code.'AAAPA0001A1Z0')->getStateCode())->toBe($code);
        }
        foreach (str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $character) {
            foreach (range(2, 14) as $position) {
                $raw = substr_replace('27AAAPA0001A1Z0', $character, $position, 1);
                expect(Gstin::check($raw))->toBeNull()->and(Gstin::parse($raw)->value())->toBe($raw);
            }
        }
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('routes the separately documented UIN and ONP forms without calling them malformed GSTINs', function (): void {
    try {
        foreach (TestVectors::UNSUPPORTED as $raw) {
            expect(Gstin::check($raw))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
                ->and(Gstin::tryParse($raw))->toBeNull()->and(Gstin::isValid($raw))->toBeFalse();
            try {
                Gstin::parse($raw);
                test()->fail('A distinct UIN context must not parse as a GSTIN.');
            } catch (InvalidGstinException $error) {
                expect($error->reason)->toBe(GenericInvalidReason::UnsupportedIdentifierClass);
            }
        }
        foreach (['2217AAA00001UIN0', '2217AAA0000!UIN'] as $raw) {
            expect(Gstin::check($raw))->not->toBe(GenericInvalidReason::UnsupportedIdentifierClass);
        }
        // The recognized separate identity has its documented year/country/serial
        // shape. Merely ending in these letters is not enough to identify a UIN.
        foreach (['22AAAAAAAAAAUIN', '22AAAAAAAAAAONP', '22A7AAA00001UIN', '2217A1A00001UIN', '2217AAA000A1UIN'] as $raw) {
            expect(Gstin::check($raw))->toBeNull();
        }
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('normalizes ASCII case and outer whitespace without modifying GSTIN internal characters', function (): void {
    try {
        expect(Gstin::parse('27aaapa0001a1z0')->value())->toBe('27AAAPA0001A1Z0');
        foreach ([" ", "\t", "\r", "\n", "\v", "\f", " \t\r\n\v\f"] as $outer) {
            expect(Gstin::parse($outer.'27AaApA0001a1Z0'.$outer)->compact())->toBe('27AAAPA0001A1Z0');
        }
        foreach (['27 AAAPA0001A1Z0', '27-AAAPA0001A-1Z0', '+27AAAPA0001A1Z0', "27AAAPA0001A1Z0\0", "\0 27AAAPA0001A1Z0", "\u{00A0}27AAAPA0001A1Z0", "27AAAPA0001A1Z0\u{200B}"] as $raw) {
            expect(Gstin::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
        }
        expect(Gstin::check('IN27AAAPA0001A1Z0'))->toBe(GenericInvalidReason::InvalidLength);
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('checks ASCII alphabet then width then numeric state prefix and original input budget', function (): void {
    try {
        foreach (range(0, 14) as $position) {
            foreach (['é', 'Ñ', '١', '１', '-', '.', '/', "\0", "\x7f", "\u{200B}"] as $character) {
                $raw = substr_replace('27AAAPA0001A1Z0', $character, $position, 1);
                expect(Gstin::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                    ->and(Gstin::tryParse($raw))->toBeNull()->and(Gstin::isValid($raw))->toBeFalse();
            }
        }
        foreach (['A7AAAPA0001A1Z0', '2AAAAPA0001A1Z0'] as $raw) {
            expect(Gstin::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
        }
        expect(Gstin::check(''))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Gstin::check(" \t\r\n\v\f"))->toBe(GenericInvalidReason::InvalidFormat);
        foreach (range(1, 128) as $width) {
            if ($width !== 15) {
                expect(Gstin::check(str_repeat('0', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
        foreach ([str_repeat('0', 129), str_repeat(' ', 129), str_repeat(' ', 114).'27AAAPA0001A1Z0'] as $raw) {
            expect(Gstin::check($raw))->toBe(InputRejection::TooLarge)->and(Gstin::tryParse($raw))->toBeNull()
                ->and(Gstin::isValid($raw))->toBeFalse();
        }
        expect(Gstin::parse(str_repeat(' ', 113).'27AAAPA0001A1Z0')->value())->toBe('27AAAPA0001A1Z0');
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('exposes the bounded GSTIN generator without PAN identity or registration inference', function (): void {
    try {
        expect(is_subclass_of(Gstin::class, Fakeable::class))->toBeTrue()
            ->and(is_subclass_of(Gstin::class, ExistenceVerifiable::class))->toBeFalse()
            ->and(method_exists(Gstin::class, 'fake'))->toBeTrue()
            ->and(method_exists(Gstin::class, 'getPan'))->toBeFalse()
            ->and(method_exists(Gstin::class, 'getTaxpayerName'))->toBeFalse()
            ->and(method_exists(Gstin::class, 'isRegistered'))->toBeFalse();
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('keeps GSTIN errors typed bounded and redacted on the original caller input', function (): void {
    try {
        foreach ([[' 27AAAPA0001A1Z ', GenericInvalidReason::InvalidLength], ['27AAAPA0001A1Z!', GenericInvalidReason::InvalidFormat], ['2217AAA00001UIN', GenericInvalidReason::UnsupportedIdentifierClass], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
            expect(Gstin::check($raw))->toBe($reason)->and(Gstin::tryParse($raw))->toBeNull()->and(Gstin::isValid($raw))->toBeFalse();
            foreach (['constructor', 'parse'] as $entry) {
                try {
                    $entry === 'constructor' ? new Gstin($raw) : Gstin::parse($raw);
                    test()->fail('Invalid GSTIN must throw its typed exception.');
                } catch (InvalidGstinException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                        ->and($error->getMessage())->not->toContain(trim($raw))->and($error->getPrevious())->toBeNull();
                }
            }
        }
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});

it('redacts GSTIN arguments and presentation choices in actual mistyped calls', function (): void {
    try {
        $previous = ini_set('zend.exception_ignore_args', '0');
        $marker = 'private-gstin-example-918273';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Gstin::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Gstin([$marker]) : Gstin::$method([$marker]);
                    test()->fail('GSTIN arguments must remain typed strings.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Gstin::class));
                    expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
            try {
                Gstin::parse('27AAAPA0001A1Z0')->format([$marker]);
                test()->fail('GSTIN presentation choices must remain typed.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    } catch (InvalidGstinException $error) {
        test()->fail('Required Gstin success was rejected: '.$error::class);
    }
});
