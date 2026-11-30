<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\InvalidQrReferenceException;
use Stdnum\CH\QrReference;
use Stdnum\CH\QrReferenceFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function qrReferenceNativeFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('ch.qr_reference');

    return $data;
}

it('preserves SIX QR Reference examples zeroes grouping and typed components', function (): void {
    try {
        $rows = qrReferenceNativeFixture()['official_examples'];
        expect($rows)->toHaveCount(2)->and(QrReference::corroboration())->toBe([Corroboration::Checksum])
            ->and(is_subclass_of(QrReference::class, SemanticExtractor::class))->toBeTrue();
        foreach ($rows as $row) {
            foreach ([$row['value'], $row['separated'], " \t\r\n".$row['separated']."\v\f "] as $input) {
                foreach ([new QrReference($input), QrReference::parse($input), QrReference::tryParse($input)] as $number) {
                    expect($number)->toBeInstanceOf(QrReference::class)->and($number->value)->toBe($row['value'])
                        ->and($number->value())->toBe($row['value'])->and($number->compact())->toBe($row['value'])
                        ->and((string) $number)->toBe($row['value'])->and($number->jsonSerialize())->toBe($row['value'])
                        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($row['value'], JSON_THROW_ON_ERROR))
                        ->and($number->getReference())->toBe(substr($row['value'], 0, 26))->and($number->getCheckDigit())->toBe(substr($row['value'], -1))
                        ->and($number->format())->toBe($row['value'])->and($number->format(QrReferenceFormat::Raw))->toBe($row['value'])
                        ->and($number->format(QrReferenceFormat::Separated))->toBe($row['separated'])
                        ->and($number->format(QrReferenceFormat::Masked))->toBe(str_repeat('*', 27));
                }
                expect(QrReference::check($input))->toBeNull()->and(QrReference::isValid($input))->toBeTrue();
            }
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('exercises each of the one hundred SIX Annex B transitions through independently expected references', function (): void {
    try {
        $rows = qrReferenceNativeFixture()['matrix_transitions'];
        expect($rows)->toHaveCount(100);
        $seen = [];
        foreach ($rows as $row) {
            $seen[] = $row['carry'].':'.$row['digit'];
            expect(QrReference::parse($row['value'])->getCheckDigit())->toBe($row['value'][26])
                ->and(QrReference::check($row['value']))->toBeNull();
        }
        expect(array_unique($seen))->toHaveCount(100);
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('accepts all ten recursive controls and rejects each of their nine alternative digits', function (): void {
    try {
        $rows = qrReferenceNativeFixture()['controls'];
        expect($rows)->toHaveCount(10)->and(array_map(static fn (string $value): string => $value[26], $rows))->toBe(str_split('0123456789'));
        foreach ($rows as $raw) {
            foreach (str_split('0123456789') as $control) {
                $input = substr($raw, 0, 26).$control;
                $valid = $control === $raw[26];
                expect(QrReference::check($input))->toBe($valid ? null : GenericInvalidReason::InvalidChecksum)
                    ->and(QrReference::isValid($input))->toBe($valid);
            }
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('preserves every decimal body position and the nonzero domain endpoints without numeric coercion', function (): void {
    try {
        $fixture = qrReferenceNativeFixture();
        expect($fixture['positional'])->toHaveCount(234);
        foreach (array_merge($fixture['positional'], $fixture['endpoints']) as $raw) {
            $number = QrReference::parse($raw);
            $separated = substr($raw, 0, 2).' '.implode(' ', str_split(substr($raw, 2), 5));
            expect($number->compact())->toBe($raw)->and($number->getReference())->toBe(substr($raw, 0, 26))
                ->and($number->format(QrReferenceFormat::Separated))->toBe($separated)
                ->and(QrReference::parse($separated)->compact())->toBe($raw)
                ->and($number->format(QrReferenceFormat::Masked))->toBe(str_repeat('*', 27));
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('rejects allzero QR References shortened historical ESR and foreign references with safe typed errors', function (): void {
    try {
        $format = GenericInvalidReason::InvalidFormat;
        $length = GenericInvalidReason::InvalidLength;
        $checksum = GenericInvalidReason::InvalidChecksum;
        $component = GenericInvalidReason::InvalidComponent;
        foreach ([
            ['', $format], [' ', $format], ['1', $length], ['1878583', $length], [str_repeat('0', 26), $length], [str_repeat('1', 28), $length],
            ['18 78583', $format], ['RF18539007547034', $format], ['+++123/4567/89012+++', $format],
            ['21 00000 00003 13947 14300 0901', $format], ['2100000000031394714300090170', $length],
            ['21  00000 00003 13947 14300 09017', $format], ['210 00000 00003 13947 14300 9017', $format],
            ['21-00000-00003-13947-14300-09017', $format], ["21\t00000 00003 13947 14300 09017", $format],
            ["21\u{00A0}00000 00003 13947 14300 09017", $format], ["210000000003139471430009017\0", $format],
            ['２10000000003139471430009017', $format], ['21000000000313947143000901A', $format],
            ['210000000003139471430009016', $checksum], ['000000000000000000000000000', $component],
            ['00 00000 00000 00000 00000 00000', $component],
            [str_repeat(' ', 102).'210000000003139471430009017', InputRejection::TooLarge],
        ] as [$input, $reason]) {
            expect(QrReference::check($input))->toBe($reason)->and(QrReference::isValid($input))->toBeFalse()
                ->and(QrReference::tryParse($input))->toBeNull();
            foreach (['construct', 'parse'] as $entry) {
                $error = null;
                try {
                    $entry === 'construct' ? new QrReference($input) : QrReference::parse($input);
                } catch (Throwable $caught) {
                    $error = $caught;
                }
                expect($error)->toBeInstanceOf(InvalidQrReferenceException::class)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
            }
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('rejects every single decimal substitution in the published QR Reference', function (): void {
    try {
        $raw = '210000000003139471430009017';
        for ($position = 0; $position < 27; $position++) {
            foreach (str_split('0123456789') as $digit) {
                if ($digit !== $raw[$position]) {
                    expect(QrReference::check(substr_replace($raw, $digit, $position, 1)))->toBe(GenericInvalidReason::InvalidChecksum);
                }
            }
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('protects QR Reference string and format arguments in native TypeError traces', function (): void {
    try {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
        $marker = 'private-qr-reference-47218';
        try {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod(QrReference::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new QrReference([$marker]) : QrReference::$method([$marker]);
                    test()->fail('QR Reference input must remain a typed string.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === QrReference::class));
                    expect($frames)->not->toBeEmpty();
                    foreach ($frames as $frame) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
            try {
                QrReference::parse('210000000003139471430009017')->format([$marker]);
                test()->fail('Wrong QR Reference format type must throw.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === QrReference::class));
                expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $oldArgs);
            ini_set('zend.exception_string_param_max_len', $oldLength);
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});
