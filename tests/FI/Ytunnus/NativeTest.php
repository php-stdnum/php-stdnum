<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\FI\InvalidYtunnusException;
use Stdnum\FI\Vat;
use Stdnum\FI\Ytunnus;
use Stdnum\FI\YtunnusFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Tests\FI\Ytunnus\TestVectors;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\Verification\ExistenceVerifiable;

beforeEach(function (): void {
    expect(class_exists(Ytunnus::class))->toBeTrue();
});

it('preserves the PRH Business ID illustration across every textual value surface', function (): void {
    try {
        foreach ([new Ytunnus('1234567-1'), Ytunnus::parse('12345671'), Ytunnus::tryParse('1234567-1')] as $number) {
            expect($number)->toBeInstanceOf(Ytunnus::class)->and($number->value)->toBe('12345671')
                ->and($number->value())->toBe('12345671')->and($number->compact())->toBe('12345671')
                ->and((string) $number)->toBe('12345671')->and($number->jsonSerialize())->toBe('12345671')
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"12345671"')
                ->and($number->format())->toBe('12345671')->and($number->format(YtunnusFormat::Raw))->toBe('12345671')
                ->and($number->format(YtunnusFormat::Separated))->toBe('1234567-1')
                ->and($number->format(YtunnusFormat::Masked))->toBe('********')
                ->and($number->getBody())->toBe('1234567')->and($number->getCheckDigit())->toBe('1');
        }
        $reflection = new ReflectionClass(Ytunnus::class);
        expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
            ->and(Ytunnus::check('1234567-1'))->toBeNull()->and(Ytunnus::isValid('12345671'))->toBeTrue()
            ->and(Ytunnus::corroboration())->toBe([Corroboration::Checksum])
            ->and(array_map(static fn (UnitEnum $case): string => $case->name, YtunnusFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Business ID exception: '.$error::class);
    }
});

it('independently qualifies all eleven Finnish remainders and every decimal control', function (): void {
    try {
        $seen = [];
        foreach (TestVectors::native() as $row) {
            $seen[$row['remainder']] = true;
            expect($row['controls'])->toHaveCount($row['remainder'] === 1 ? 0 : 1);
            foreach (range(0, 9) as $digit) {
                $raw = $row['body'].$digit;
                $valid = in_array((string) $digit, $row['controls'], true);
                expect(TestVectors::hasControl($raw))->toBe($valid)
                    ->and(Ytunnus::isValid($raw))->toBe($valid)
                    ->and(Ytunnus::check($raw))->toBe($valid ? null : GenericInvalidReason::InvalidChecksum);
                if ($valid) {
                    $number = Ytunnus::parse($raw);
                    expect($number->getBody())->toBe($row['body'])->and($number->getCheckDigit())->toBe((string) $digit)
                        ->and($number->getBody().$number->getCheckDigit())->toBe($raw)
                        ->and(Ytunnus::parse($number->format(YtunnusFormat::Separated))->compact())->toBe($raw);
                } else {
                    expect(Ytunnus::tryParse($raw))->toBeNull();
                }
            }
        }
        ksort($seen);
        expect(array_keys($seen))->toBe(range(0, 10));
        // In particular residue1 is not repaired to0 or reduced modulo10.
        foreach (range(0, 9) as $digit) {
            expect(Ytunnus::check('0000006'.$digit))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Business ID exception: '.$error::class);
    }
});

it('keeps every leading zero and makes no all-zero allocation assertion', function (): void {
    try {
        foreach (['00000000', '00000019', '01000002', '00100001'] as $raw) {
            $number = Ytunnus::parse($raw);
            expect($number->value())->toBe($raw)->and(strlen($number->getBody()))->toBe(7)
                ->and(strlen($number->getCheckDigit()))->toBe(1)
                ->and(Ytunnus::parse($number->format(YtunnusFormat::Separated))->compact())->toBe($raw)
                ->and($number->format(YtunnusFormat::Masked))->toBe('********');
        }
        // Historical shortened presentations are neither padded nor guessed.
        expect(Ytunnus::check('1000002'))->toBe(GenericInvalidReason::InvalidLength);
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Business ID exception: '.$error::class);
    }
});

it('supports only qualified compact and seven-hyphen-one printed Business ID forms', function (): void {
    try {
        foreach (['12345671', '1234567-1', " \t\r\n\v\f1234567-1\f\v\n\r\t ", "\t12345671\n"] as $raw) {
            expect(Ytunnus::parse($raw)->compact())->toBe('12345671')->and(Ytunnus::check($raw))->toBeNull();
        }
        foreach (['1234567 1', '1234567.1', '1234567/1', '1234567,1', '123456-71', '1234567--1', '-12345671', '12345671-', '1234567-', '1234567–1', '+12345671', 'FI12345671', 'Y:1234567-1', '１２３４５６７１', '١٢٣٤٥٦٧١', "1234567\t1", "1234567\n1", "\0 12345671", "12345671\0", "\u{00A0}12345671", "12345671\u{200B}"] as $raw) {
            expect(Ytunnus::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Ytunnus::tryParse($raw))->toBeNull()->and(Ytunnus::isValid($raw))->toBeFalse();
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Business ID exception: '.$error::class);
    }
});

it('refuses non-ASCII and embedded controls at every Finnish body and control position', function (): void {
    foreach (range(0, 7) as $position) {
        foreach (['A', 'X', 'é', '١', '１', '/', '.', ',', '-', "\0", "\x01", "\x7F", "\u{00A0}", "\u{200B}"] as $character) {
            $raw = substr_replace('12345671', $character, $position, 1);
            expect(Ytunnus::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Ytunnus::isValid($raw))->toBeFalse();
        }
    }
});

it('reports Finnish syntax before width and bounds the original input before normalization', function (): void {
    try {
        expect(Ytunnus::check(''))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Ytunnus::check(" \t\r\n\v\f"))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Ytunnus::check('1234567X1'))->toBe(GenericInvalidReason::InvalidFormat);
        foreach (range(1, 128) as $width) {
            if ($width !== 8) {
                expect(Ytunnus::check(str_repeat('0', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
        foreach ([str_repeat('0', 129), str_repeat(' ', 129), str_repeat(' ', 121).'12345671', str_repeat(' ', 120).'1234567-1'] as $raw) {
            expect(Ytunnus::check($raw))->toBe(InputRejection::TooLarge)
                ->and(Ytunnus::tryParse($raw))->toBeNull()->and(Ytunnus::isValid($raw))->toBeFalse();
        }
        expect(Ytunnus::parse(str_repeat(' ', 120).'12345671')->compact())->toBe('12345671')
            ->and(Ytunnus::parse(str_repeat(' ', 119).'1234567-1')->compact())->toBe('12345671');
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Business ID exception: '.$error::class);
    }
});

it('keeps Business ID checksum overlap separate from Finnish VAT registration and personal identity', function (): void {
    expect(Vat::isValid('FI12345671'))->toBeTrue()->and(Ytunnus::check('FI12345671'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Vat::isValid('12345671'))->toBeTrue()->and(Ytunnus::isValid('12345671'))->toBeTrue()
        ->and(is_subclass_of(Ytunnus::class, NationalVatNumber::class))->toBeFalse()
        ->and(is_subclass_of(Ytunnus::class, ExistenceVerifiable::class))->toBeFalse()
        ->and(Ytunnus::check('150600A905P'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Ytunnus::check('003712345671'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Ytunnus::check('12345671' . '001'))->toBe(GenericInvalidReason::InvalidLength);
});

it('uses the official control equation when the YTJ format illustration has a different control', function (): void {
    // PRH uses1234567-1; YTJ uses1234567-8 merely to illustrate character layout.
    expect(Ytunnus::isValid('1234567-1'))->toBeTrue()
        ->and(Ytunnus::check('1234567-8'))->toBe(GenericInvalidReason::InvalidChecksum);
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/fi-ytunnus.json');
    expect($rows)->toHaveCount(195);
    foreach ($rows as $row) {
        expect(Ytunnus::isValid($row['input']))->toBe($row['valid'])
            ->and(Ytunnus::check($row['input']))->toBe($row['reason'] === null ? null : GenericInvalidReason::from($row['reason']));
    }
});

it('retains the original Business ID input in typed bounded safe errors', function (): void {
    foreach ([[' 1234567-8 ', GenericInvalidReason::InvalidChecksum], ['FI12345671', GenericInvalidReason::InvalidFormat], ['1234567', GenericInvalidReason::InvalidLength], [str_repeat('x', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
        expect(Ytunnus::check($raw))->toBe($reason)->and(Ytunnus::tryParse($raw))->toBeNull()->and(Ytunnus::isValid($raw))->toBeFalse();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Ytunnus($raw) : Ytunnus::parse($raw);
                test()->fail('Invalid Business ID must throw its typed exception.');
            } catch (InvalidYtunnusException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                    ->and($error->getMessage())->not->toContain(trim($raw))->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('protects Business ID arguments and format choices in actual mistyped calls', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    $marker = 'private-ytunnus-918273';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Ytunnus::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Ytunnus([$marker]) : Ytunnus::$method([$marker]);
                test()->fail('Business ID arguments must be typed strings.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Ytunnus::class));
                expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        try {
            Ytunnus::parse('12345671')->format([$marker]);
            test()->fail('Business ID presentation choice must be typed.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});
