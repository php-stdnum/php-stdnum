<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BR\Cnpj;
use Stdnum\BR\CnpjFormat;
use Stdnum\BR\InvalidCnpjException;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Tests\BR\Cnpj\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

function cnpjContract(Closure $checks): void
{
    try {
        $checks();
    } catch (\PHPUnit\Framework\AssertionFailedError $error) {
        throw $error;
    } catch (Throwable $error) {
        test()->fail('Unexpected CNPJ contract exception: '.$error::class);
    }
}

beforeEach(function (): void {
    expect(class_exists(Cnpj::class))->toBeTrue();
});

it('preserves the RFB manual construction and the first officially published alphanumeric CNPJ', function (): void {
    cnpjContract(function (): void {
        // The first two values are RFB/SERPRO illustrations and the third is the
        // minimal issued specimen expressly published by RFB on31July2026.
        foreach (['12ABC34501DE35' => '12.ABC.345/01DE-35', '12345678000195' => '12.345.678/0001-95', '00000000E08G12' => '00.000.000/E08G-12'] as $raw => $printed) {
            $raw = (string) $raw;
            expect(TestVectors::hasControls($raw))->toBeTrue()->and(Cnpj::check($raw))->toBeNull()->and(Cnpj::isValid($raw))->toBeTrue();
            foreach ([new Cnpj($raw), Cnpj::parse($printed), Cnpj::tryParse($raw)] as $number) {
                expect($number)->toBeInstanceOf(Cnpj::class)->and($number->value)->toBe($raw)
                    ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                    ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                    ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                    ->and($number->getBody())->toBe(substr($raw, 0, 12))->and($number->getRoot())->toBe(substr($raw, 0, 8))
                    ->and($number->getEstablishmentOrder())->toBe(substr($raw, 8, 4))->and($number->getCheckDigits())->toBe(substr($raw, 12))
                    ->and($number->format())->toBe($raw)->and($number->format(CnpjFormat::Raw))->toBe($raw)
                    ->and($number->format(CnpjFormat::Separated))->toBe($printed)
                    ->and($number->format(CnpjFormat::Masked))->toBe('**************');
            }
        }
        $class = new ReflectionClass(Cnpj::class);
        expect($class->isFinal())->toBeTrue()->and($class->isReadOnly())->toBeTrue()
            ->and(CnpjFormat::cases())->toBe([CnpjFormat::Raw, CnpjFormat::Masked, CnpjFormat::Separated])
            ->and(Cnpj::corroboration())->toBe([Corroboration::Checksum]);
    });
});

it('independently checks both CNPJ controls for all121 remainder pairs and each ASCII body position', function (): void {
    cnpjContract(function (): void {
        $rows = TestVectors::native();
        expect($rows)->toHaveCount(560);
        $pairs = [];
        foreach ($rows as $row) {
            $raw = $row['value'];
            $pairs[implode(':', $row['remainders'])] = true;
            expect(TestVectors::hasControls($raw))->toBeTrue()->and(Cnpj::parse($raw)->compact())->toBe($raw);
            foreach ([12, 13] as $position) {
                foreach (range(0, 9) as $control) {
                    $changed = substr_replace($raw, (string) $control, $position, 1);
                    expect(Cnpj::check($changed))->toBe((string) $control === $raw[$position] ? null : GenericInvalidReason::InvalidChecksum);
                }
            }
        }
        expect($pairs)->toHaveCount(121);
    });
});

it('checks CNPJ positional substitutions against independent equations including difference11 collisions', function (): void {
    cnpjContract(function (): void {
        foreach (['12ABC34501DE35', '00000000E08G12', '12345678000195'] as $raw) {
            for ($position = 0; $position < 14; $position++) {
                $alphabet = $position < 12 ? '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ' : '0123456789';
                foreach (str_split($alphabet) as $character) {
                    $changed = substr_replace($raw, $character, $position, 1);
                    $expected = TestVectors::hasControls($changed) ? null : GenericInvalidReason::InvalidChecksum;
                    expect(Cnpj::check($changed))->toBe($expected)->and(Cnpj::isValid($changed))->toBe($expected === null);
                }
            }
        }
        // ASCII-48 maps A/L/W to17/28/39, congruent modulo11. These
        // checksum collisions must not acquire invented allocation restrictions.
        foreach (['12ABC34501DE35', '12LBC34501DE35', '12WBC34501DE35'] as $raw) {
            expect(Cnpj::check($raw))->toBeNull();
        }
    });
});

it('retains zero roots zero establishment orders and repeated nonzero CNPJ bodies', function (): void {
    cnpjContract(function (): void {
        foreach (TestVectors::native() as $row) {
            expect(Cnpj::parse($row['value'])->getBody())->toBe($row['body']);
        }
        foreach (['00000000000191', '00000001000055', '11111111111180', '99999999999962'] as $raw) {
            expect(TestVectors::hasControls($raw))->toBeTrue()->and(Cnpj::check($raw))->toBeNull();
        }
        expect(Cnpj::check('00000000000000'))->toBe(GenericInvalidReason::InvalidComponent);
    });
});

it('allows only compact and exact printed CNPJ punctuation with boundary ASCII whitespace', function (): void {
    cnpjContract(function (): void {
        foreach (['12ABC34501DE35', '12.ABC.345/01DE-35'] as $input) {
            expect(Cnpj::parse(" \t\r\n\v\f".$input." \t\r\n\v\f")->compact())->toBe('12ABC34501DE35');
        }
        foreach (['12abc34501de35', '12.Abc.345/01DE-35', '12ABC34501De35', '12.ABC.345/01de-35',
            '1.2ABC34501DE35', '12ABC345/01DE35', '12ABC34501DE-35', '12.ABC.34501DE35', '12.ABC.345/01DE35',
            '12..ABC.345/01DE-35', '12/ABC/345/01DE/35', '12 ABC 345 01DE 35', "12.ABC.345/01DE-35\0", "12ABC\n34501DE35", "\u{00A0}12ABC34501DE35", "12ABC34501DE35\u{00A0}"] as $input) {
            expect(Cnpj::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        }
    });
});

it('rejects CNPJ non ASCII and decimal control violations independently of width', function (): void {
    cnpjContract(function (): void {
        foreach (['', ' ', '１２ABC34501DE35', '١2ABC34501DE35',
            '12ÁBC34501DE35', '12ΑBC34501DE35', '12АBC34501DE35', '12ABC34501DE３5', '12ABC34501DEA5', '12ABC34501DE3Z',
            '12ABC34501D_35', '12ABC34501D@35', '12ABC34501D[35', '12ABC34501D`35', "12ABC34501DE35\0", '+12ABC34501DE35'] as $input) {
            expect(Cnpj::check($input))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Cnpj::tryParse($input))->toBeNull()->and(Cnpj::isValid($input))->toBeFalse();
        }
        foreach (['BR12ABC34501DE35', 'CNPJ12ABC34501DE35'] as $input) {
            expect(Cnpj::check($input))->toBe(GenericInvalidReason::InvalidLength);
        }
        foreach (range(1, 128) as $width) {
            if ($width !== 14) {
                expect(Cnpj::check(str_repeat('1', $width)))->toBe(GenericInvalidReason::InvalidLength);
            }
        }
    });
});

it('bounds raw CNPJ input before canonicalization and redacts typed exception payloads', function (): void {
    cnpjContract(function (): void {
        expect(Cnpj::parse(str_repeat(' ', 114).'12ABC34501DE35')->compact())->toBe('12ABC34501DE35');
        foreach ([['12ABC34501DE34', GenericInvalidReason::InvalidChecksum], ['00000000000000', GenericInvalidReason::InvalidComponent],
            ['12abc34501de35', GenericInvalidReason::InvalidFormat], ['1234567', GenericInvalidReason::InvalidLength],
            [str_repeat(' ', 115).'12ABC34501DE35', InputRejection::TooLarge], [str_repeat('X', 129), InputRejection::TooLarge]] as [$input, $reason]) {
            expect(Cnpj::check($input))->toBe($reason)->and(Cnpj::tryParse($input))->toBeNull()->and(Cnpj::isValid($input))->toBeFalse();
            foreach (['construct', 'parse'] as $entry) {
                try {
                    $entry === 'construct' ? new Cnpj($input) : Cnpj::parse($input);
                    test()->fail('Invalid CNPJ must throw its typed exception.');
                } catch (InvalidCnpjException $error) {
                    expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                        ->and($error->getMessage())->not->toContain(trim($input))->and($error->getPrevious())->toBeNull();
                }
            }
        }
    });
});

it('keeps CNPJ structural company identity distinct from VAT and online registration status', function (): void {
    cnpjContract(function (): void {
        expect(is_subclass_of(Cnpj::class, SemanticExtractor::class))->toBeTrue()
            ->and(is_subclass_of(Cnpj::class, NationalVatNumber::class))->toBeFalse()
            ->and(is_subclass_of(Cnpj::class, ExistenceVerifiable::class))->toBeFalse();
        foreach (['getRegion', 'getHolder', 'getCompanyName', 'isActive', 'isHeadOffice', 'isBranch', 'getRegistrationStatus'] as $method) {
            expect(method_exists(Cnpj::class, $method))->toBeFalse();
        }
    });
});

it('protects native CNPJ arguments and format errors before PHP type checks', function (): void {
    cnpjContract(function (): void {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
        $marker = 'private-cnpj-input-271938';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Cnpj::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Cnpj([$marker]) : Cnpj::$method([$marker]);
                    test()->fail('CNPJ input must remain a typed string.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cnpj::class));
                    expect($frames)->not->toBeEmpty();
                    foreach ($frames as $frame) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
            try {
                Cnpj::parse('12ABC34501DE35')->format([$marker]);
                test()->fail('Wrong CNPJ format type must throw.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cnpj::class));
                expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
            ini_set('zend.exception_string_param_max_len', $oldLength);
        }
    });
});
