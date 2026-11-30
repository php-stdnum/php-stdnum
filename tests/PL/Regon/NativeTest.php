<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\PL\InvalidRegonException;
use Stdnum\PL\Regon;
use Stdnum\PL\RegonFormat;
use Stdnum\Support\Redact;

require_once __DIR__.'/Assertions.php';

it('retains GUS REGON identity and all canonical value surfaces', function (): void {
    regonSuccess(function (): void {
        expect(Regon::corroboration())->toBe([Corroboration::Checksum])
            ->and(is_subclass_of(Regon::class, SemanticExtractor::class))->toBeTrue();
        foreach (array_merge(array_column(regonFixture()['synthetic_examples'], 'value'), ['12345678512347']) as $raw) {
            foreach ([$raw, " \t\r\n".$raw."\v\f "] as $input) {
                foreach ([new Regon($input), Regon::parse($input), Regon::tryParse($input)] as $number) {
                    expect($number)->toBeInstanceOf(Regon::class)->and($number->value)->toBe($raw)
                        ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                        ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($raw, JSON_THROW_ON_ERROR))
                        ->and($number->format())->toBe($raw)->and($number->format(RegonFormat::Raw))->toBe($raw)
                        ->and($number->format(RegonFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
                        ->and($number->getParentRegon())->toBe(substr($raw, 0, 9))
                        ->and($number->getLocalUnit())->toBe(strlen($raw) === 14 ? substr($raw, 9, 4) : null)
                        ->and($number->getCheckDigit())->toBe(substr($raw, -1));
                }
                expect(Regon::check($input))->toBeNull()->and(Regon::isValid($input))->toBeTrue();
            }
        }
    });
});

it('independently distinguishes all REGON9 MOD11 remainders including ten mapped to zero', function (): void {
    regonSuccess(function (): void {
        $rows = regonFixture()['controls9'];
        expect($rows)->toHaveCount(11)->and(array_column($rows, 'remainder'))->toBe(range(0, 10));
        foreach ($rows as $row) {
            foreach (str_split('0123456789') as $control) {
                $raw = $row['body'].$control;
                $valid = $control === $row['control'];
                expect(Regon::check($raw))->toBe($valid ? null : GenericInvalidReason::InvalidChecksum)
                    ->and(Regon::isValid($raw))->toBe($valid);
            }
            expect(Regon::parse($row['body'].$row['control'])->getCheckDigit())->toBe($row['control']);
        }
        expect($rows[0]['control'])->toBe('0')->and($rows[10]['control'])->toBe('0');
    });
});

it('independently distinguishes all REGON14 MOD11 remainders and decimal controls', function (): void {
    regonSuccess(function (): void {
        $rows = regonFixture()['controls14'];
        expect($rows)->toHaveCount(11)->and(array_column($rows, 'remainder'))->toBe(range(0, 10));
        foreach ($rows as $row) {
            foreach (str_split('0123456789') as $control) {
                $raw = $row['body'].$control;
                $valid = $control === $row['control'];
                expect(Regon::check($raw))->toBe($valid ? null : GenericInvalidReason::InvalidChecksum)
                    ->and(Regon::isValid($raw))->toBe($valid);
            }
            $number = Regon::parse($row['body'].$row['control']);
            expect($number->getParentRegon())->toBe('123456785')->and($number->getCheckDigit())->toBe($row['control']);
        }
        expect($rows[0]['control'])->toBe('0')->and($rows[10]['control'])->toBe('0');
    });
});

it('requires the embedded REGON parent independently of a correct local control', function (): void {
    regonSuccess(function (): void {
        $rows = regonFixture()['invalid_parent_valid_local_control'];
        expect($rows)->toHaveCount(9);
        foreach ($rows as $raw) {
            expect(Regon::check($raw))->toBe(GenericInvalidReason::InvalidChecksum)
                ->and(Regon::isValid($raw))->toBeFalse()->and(Regon::tryParse($raw))->toBeNull();
        }
        expect(Regon::parse('12345678512347')->getParentRegon())->toBe('123456785')
            ->and(Regon::parse('12345678512347')->getLocalUnit())->toBe('1234')
            ->and(Regon::check('12345678512348'))->toBe(GenericInvalidReason::InvalidChecksum);
    });
});

it('preserves every REGON body position zeros and opaque local serials', function (): void {
    regonSuccess(function (): void {
        $data = regonFixture();
        expect($data['positional9'])->toHaveCount(80)->and($data['positional14'])->toHaveCount(120)
            ->and($data['endpoints'])->toHaveCount(6);
        foreach (array_merge($data['positional9'], $data['positional14'], $data['endpoints']) as $raw) {
            $number = Regon::parse($raw);
            expect($number->compact())->toBe($raw)->and($number->getParentRegon())->toBe(substr($raw, 0, 9))
                ->and($number->getLocalUnit())->toBe(strlen($raw) === 14 ? substr($raw, 9, 4) : null)
                ->and($number->getCheckDigit())->toBe(substr($raw, -1))
                ->and($number->format(RegonFormat::Masked))->toBe(str_repeat('*', strlen($raw)));
        }
        expect(Regon::parse('000000000')->compact())->toBe('000000000')
            ->and(Regon::parse('00000000000000')->getLocalUnit())->toBe('0000');
    });
});

it('returns typed REGON format length checksum and input-bound failures safely', function (): void {
    regonSuccess(function (): void {
        $format = GenericInvalidReason::InvalidFormat;
        $length = GenericInvalidReason::InvalidLength;
        $checksum = GenericInvalidReason::InvalidChecksum;
        foreach ([
            ['', $format], [' ', $format], ['0', $length], ['12345678', $length], ['1234567850', $length],
            ['1234567851234', $length], ['123456785123470', $length], ['123456784', $checksum], ['12345678512348', $checksum],
            ['123 456 785', $format], ['123-456-785', $format], ['REGON 123456785', $format], ['PL123456785', $format],
            ["1234\t56785", $format], ["123456785\n1", $format], ["\u{00A0}123456785", $format], ["123456785\0", $format],
            ['１２３４５６７８５', $format], ['١٢٣٤٥٦٧٨٥', $format], ['12345678A', $format], ['+123456785', $format],
            ['12345678.5', $format], ['123456785/12347', $format], ['5261040828', $length],
            [str_repeat(' ', 120).'123456785', InputRejection::TooLarge],
        ] as [$input, $reason]) {
            expect(Regon::check($input))->toBe($reason)->and(Regon::isValid($input))->toBeFalse()->and(Regon::tryParse($input))->toBeNull();
            foreach (['construct', 'parse'] as $entry) {
                $error = null;
                try {
                    $entry === 'construct' ? new Regon($input) : Regon::parse($input);
                } catch (Throwable $caught) {
                    $error = $caught;
                }
                expect($error)->toBeInstanceOf(InvalidRegonException::class)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull()
                    ->and($error->getMessage())->not->toContain('12345678');
            }
        }
        expect(Regon::parse(str_repeat(' ', 119).'123456785')->compact())->toBe('123456785');
    });
});

it('keeps REGON string and format parameters sensitive on native TypeError traces', function (): void {
    regonSuccess(function (): void {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
        $marker = 'private-regon-749183';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(Regon::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new Regon([$marker]) : Regon::$method([$marker]);
                    test()->fail('REGON input must remain a typed string.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Regon::class));
                    expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
            try {
                Regon::parse('123456785')->format([$marker]);
                test()->fail('A mistyped REGON format must throw.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Regon::class));
                expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
            ini_set('zend.exception_string_param_max_len', $oldLength);
        }
    });
});
