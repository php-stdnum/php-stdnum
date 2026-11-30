<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Internal\Iso6346Checksum;
use Stdnum\Global\InvalidIso6346Exception;
use Stdnum\Global\Iso6346;
use Stdnum\Global\Iso6346Format;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

require_once __DIR__.'/TestSupport.php';

beforeEach(function (): void {
    expect(class_exists(Iso6346::class))->toBeTrue();
});

it('accepts the published BIC container identification figure and preserves its fields', function (): void {
    foreach (array_merge(iso6346NativeFixture()['official'], iso6346NativeFixture()['boundaries']) as $value) {
        $number = new Iso6346($value);
        expect($number->value)->toBe($value)->and($number->value())->toBe($value)->and($number->compact())->toBe($value)
            ->and((string) $number)->toBe($value)->and($number->jsonSerialize())->toBe($value)
            ->and(json_encode($number))->toBe('"'.$value.'"')->and($number->format())->toBe($value)
            ->and($number->format(Iso6346Format::Raw))->toBe($value)->and($number->format(Iso6346Format::Masked))->toBe('***********')
            ->and($number->format(Iso6346Format::Separated))->toBe(substr($value, 0, 4).' '.substr($value, 4, 6).' '.$value[10])
            ->and($number->getOwnerCode())->toBe(substr($value, 0, 3))->and($number->getEquipmentCategory())->toBe($value[3])
            ->and($number->getSerialNumber())->toBe(substr($value, 4, 6))->and($number->getCheckDigit())->toBe($value[10])
            ->and(Iso6346::parse($value)->compact())->toBe($value)->and(Iso6346::tryParse($value)?->compact())->toBe($value)
            ->and(Iso6346::check($value))->toBeNull()->and(Iso6346::isValid($value))->toBeTrue();
        expect((new ReflectionClass($number))->isFinal())->toBeTrue()->and((new ReflectionClass($number))->isReadOnly())->toBeTrue();
    }
    expect(Iso6346::corroboration())->toBe([Corroboration::Checksum]);
});

it('uses corrected B through F and every letter at all three owner positions', function (): void {
    foreach (iso6346NativeFixture()['owners'] as $value) {
        $control = iso6346IndependentRemainder(substr($value, 0, 10)) % 10;
        expect($value[10])->toBe((string) $control)->and(Iso6346::check($value))->toBeNull()
            ->and(Iso6346Checksum::checkDigit(substr($value, 0, 10)))->toBe($control)
            ->and(Iso6346Checksum::isValid($value))->toBeTrue();
    }
});

it('accepts U J Z all ten check digits leading zeros and all serial positions', function (): void {
    $fixture = iso6346NativeFixture();
    expect(implode('', array_map(static fn (string $value): string => $value[3], $fixture['categories'])))->toBe('UJZ')
        ->and(implode('', array_map(static fn (string $value): string => $value[10], $fixture['controls'])))->toBe('0123456789');
    foreach (array_merge($fixture['serials'], $fixture['categories'], $fixture['controls']) as $value) {
        expect((int) $value[10])->toBe(iso6346IndependentRemainder(substr($value, 0, 10)) % 10)
            ->and(Iso6346::parse($value)->compact())->toBe($value);
    }
});

it('maps modulo eleven remainders zero and ten to zero without an allocation rejection', function (): void {
    foreach (iso6346NativeFixture()['remainders'] as $row) {
        expect(iso6346IndependentRemainder(substr($row['value'], 0, 10)))->toBe($row['remainder'])
            ->and(Iso6346::parse($row['value'])->getCheckDigit())->toBe((string) ($row['remainder'] % 10));
    }
});

it('rejects each incorrect check digit without promising universal substitution detection', function (): void {
    foreach (iso6346NativeFixture()['controls'] as $value) {
        foreach (range(0, 9) as $digit) {
            if ((string) $digit === $value[10]) {
                continue;
            }
            $mutant = substr($value, 0, 10).$digit;
            expect(Iso6346::check($mutant))->toBe(GenericInvalidReason::InvalidChecksum)
                ->and(Iso6346::tryParse($mutant))->toBeNull()->and(Iso6346::isValid($mutant))->toBeFalse()
                ->and(Iso6346Checksum::isValid($mutant))->toBeFalse();
        }
    }
});

it('accepts only the documented horizontal grouping in addition to canonical characters', function (): void {
    foreach (iso6346NativeFixture()['official'] as $value) {
        $separated = substr($value, 0, 4).' '.substr($value, 4, 6).' '.$value[10];
        expect(Iso6346::parse($separated)->compact())->toBe($value)->and(Iso6346::parse($separated)->value())->toBe($value)
            ->and(Iso6346::parse($value)->format(Iso6346Format::Separated))->toBe($separated);
        foreach ([2, 3, 16] as $gap) {
            expect(Iso6346::parse(substr($value, 0, 4).str_repeat(' ', $gap).substr($value, 4, 6).' '.$value[10])->compact())->toBe($value);
        }
        foreach ([127, 128] as $width) {
            $padded = substr($value, 0, 4).str_repeat(' ', $width - 12).substr($value, 4, 6).' '.$value[10];
            expect(strlen($padded))->toBe($width)->and(Iso6346::parse($padded)->compact())->toBe($value);
        }
        $tooWide = substr($value, 0, 4).str_repeat(' ', 117).substr($value, 4, 6).' '.$value[10];
        expect(strlen($tooWide))->toBe(129)->and(Iso6346::check($tooWide))->toBe(InputRejection::TooLarge);
    }
});

it('requires exactly eleven canonical ASCII positions and the U J Z categories', function (): void {
    foreach (['A', str_repeat('A', 10), 'BICU123456', 'BICU12345655', str_repeat('A', 12), str_repeat('A', 128)] as $value) {
        expect(Iso6346::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['', 'BICR1234565', 'BICX1234565', '123U1234565', 'B1CU1234565', 'BI1U1234565', 'BICU12345A5', 'BICU123456X',
        'bicu1234565', 'BicU1234565', 'BIC U 123456 5', 'BICU 123456  5', 'BICU 1234565', 'BICU123456 5',
        'BICU 12345 5', 'BICU 123456 55', 'BICU 123456 X', 'BICU-123456-5', '(BICU1234565)', 'ISO6346:BICU1234565', 'BICU１２３４５６5', 'BICU١٢٣٤٥٦5', "BICU1234565\0"] as $value) {
        expect(Iso6346::check($value))->toBe(GenericInvalidReason::InvalidFormat)->and(Iso6346::tryParse($value))->toBeNull();
    }
    foreach ([" ", "\t", "\n", "\r", "\v", "\f", "\0", "\x7F", "\u{00A0}", "\u{2003}", "\u{200B}", "\u{FEFF}"] as $padding) {
        expect(Iso6346::check($padding.'BICU1234565'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Iso6346::check('BICU1234565'.$padding))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Iso6346::check('BICU'.$padding.'1234565'))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('retains original bounded inputs typed reasons and value independent errors', function (): void {
    foreach (['BICU1234566' => GenericInvalidReason::InvalidChecksum, 'BICU 123456 6' => GenericInvalidReason::InvalidChecksum,
        'BICU123456' => GenericInvalidReason::InvalidLength,
        'private-container-6328461' => GenericInvalidReason::InvalidFormat] as $value => $reason) {
        try {
            Iso6346::parse($value);
            test()->fail('Invalid container identifier must throw.');
        } catch (InvalidIso6346Exception $error) {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe($value)->and($error->getMessage())->not->toContain($value);
        }
    }
    $value = str_repeat('A', 129);
    expect(Iso6346::check($value))->toBe(InputRejection::TooLarge);
    try {
        new Iso6346($value);
        test()->fail('Oversized container identifier must throw.');
    } catch (InvalidIso6346Exception $error) {
        expect($error->reason)->toBe(InputRejection::TooLarge)->and($error->value)->toBe(Redact::label($value))
            ->and($error->getMessage())->not->toContain(substr($value, 0, 40));
    }
});

it('bounds the internal container checksum helper to its exact formation domain', function (): void {
    foreach (['', 'A', 'BICU12345', 'BICU1234565', '123U123456', 'BICR123456', 'bicu123456', 'BICU12345A', 'BICU１２３４５６',
        ' BICU123456', "BICU123456\0"] as $body) {
        expect(fn () => Iso6346Checksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    foreach (['', 'BICU123456', 'BICU12345655', '123U1234565', 'BICR1234565', 'bicu1234565', 'BICU12345A5', 'BICU123456X', 'BICU１２３４５６5',
        ' BICU1234565', "BICU1234565\0"] as $value) {
        expect(Iso6346Checksum::isValid($value))->toBeFalse();
    }
});

it('protects container arithmetic arguments in actual wrongtype traces', function (string $method): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-container-6328461';
    try {
        try {
            Iso6346Checksum::$method([$marker]);
            test()->fail('Wrong checksum argument must throw.');
        } catch (TypeError $error) {
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Iso6346Checksum::class));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class)
                ->and((string) $error)->not->toContain($marker);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
})->with(['checkDigit', 'isValid']);
