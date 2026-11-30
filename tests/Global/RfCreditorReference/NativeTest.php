<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidRfCreditorReferenceException;
use Stdnum\Global\RfCreditorReference;
use Stdnum\Global\RfCreditorReferenceFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function rfNativeFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('global.rf_creditor_reference');

    return $data;
}

it('preserves published RF specimens with typed reference and textual controls', function (): void {
    $rows = rfNativeFixture()['official_examples'];
    expect($rows)->toHaveCount(5)->and(RfCreditorReference::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(RfCreditorReference::class, SemanticExtractor::class))->toBeTrue();
    foreach ($rows as $row) {
        foreach ([$row['value'], $row['separated'], " \t\r\n".$row['separated']."\v\f "] as $input) {
            foreach ([new RfCreditorReference($input), RfCreditorReference::parse($input), RfCreditorReference::tryParse($input)] as $number) {
                expect($number)->toBeInstanceOf(RfCreditorReference::class)->and($number->value)->toBe($row['value'])
                    ->and($number->value())->toBe($row['value'])->and($number->compact())->toBe($row['value'])
                    ->and((string) $number)->toBe($row['value'])->and($number->jsonSerialize())->toBe($row['value'])
                    ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($row['value'], JSON_THROW_ON_ERROR))
                    ->and($number->getReference())->toBe(substr($row['value'], 4))->and($number->getCheckDigits())->toBe(substr($row['value'], 2, 2))
                    ->and($number->format())->toBe($row['value'])->and($number->format(RfCreditorReferenceFormat::Raw))->toBe($row['value'])
                    ->and($number->format(RfCreditorReferenceFormat::Separated))->toBe($row['separated'])
                    ->and($number->format(RfCreditorReferenceFormat::Masked))->toBe(str_repeat('*', strlen($row['value'])));
            }
            expect(RfCreditorReference::check($input))->toBeNull()->and(RfCreditorReference::isValid($input))->toBeTrue();
        }
    }
});

it('exhausts all one hundred verifying control pairs across ninety seven independent remainder classes', function (): void {
    $rows = rfNativeFixture()['controls'];
    expect($rows)->toHaveCount(97)->and(array_column($rows, 'control'))->toBe(array_map(static fn (int $n): string => sprintf('%02d', $n), range(2, 98)));
    $aliases = [];
    foreach ($rows as $row) {
        foreach (range(0, 99) as $control) {
            $digits = sprintf('%02d', $control);
            $raw = 'RF'.$digits.$row['body'];
            $valid = in_array($digits, $row['valid_controls'], true);
            expect(RfCreditorReference::check($raw))->toBe($valid ? null : GenericInvalidReason::InvalidChecksum)
                ->and(RfCreditorReference::isValid($raw))->toBe($valid);
            if ($valid) {
                expect(RfCreditorReference::parse($raw)->getCheckDigits())->toBe($digits);
                if ($digits !== $row['control']) {
                    $aliases[] = $digits;
                }
            }
        }
    }
    sort($aliases);
    expect($aliases)->toBe(['00', '01', '99']);
});

it('preserves every case-sensitive reference character every width and significant leading zeros', function (): void {
    $fixture = rfNativeFixture();
    expect($fixture['positional'])->toHaveCount(1302)->and($fixture['lengths'])->toHaveCount(21);
    foreach (array_merge($fixture['positional'], $fixture['lengths'], $fixture['endpoints']) as $raw) {
        $number = RfCreditorReference::parse($raw);
        $separated = implode(' ', str_split($raw, 4));
        expect($number->compact())->toBe($raw)->and($number->getReference())->toBe(substr($raw, 4))
            ->and($number->getCheckDigits())->toBe(substr($raw, 2, 2))
            ->and($number->format(RfCreditorReferenceFormat::Separated))->toBe($separated)
            ->and(RfCreditorReference::parse($separated)->compact())->toBe($raw)
            ->and($number->format(RfCreditorReferenceFormat::Masked))->toBe(str_repeat('*', strlen($raw)));
    }
    expect(array_map(static fn (string $raw): int => strlen($raw), $fixture['lengths']))->toBe(range(5, 25));
});

it('rejects the literal defective public facsimile illustration while accepting the independently checked EPC value', function (): void {
    $row = rfNativeFixture()['source_discrepancies'][0];
    expect($row['printed'])->toBe('RF68539007547034')->and($row['remainder'])->toBe(51)
        ->and(RfCreditorReference::check($row['printed']))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(RfCreditorReference::check($row['canonical']))->toBeNull();
});

it('rejects malformed RF syntax lengths national references and grouping with safe typed errors', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    $checksum = GenericInvalidReason::InvalidChecksum;
    foreach ([
        ['', $format], [' ', $format], ['0', $format], ['123', $format], ['RF18', $length], ['RF1', $length], ['RF18'.str_repeat('0', 22), $length],
        ['rf712348231', $format], ['Rf712348231', $format], ['FR712348231', $format], ['RF7A2348231', $format],
        ['RF71 234 8231', $format], ['RF71 2348  231', $format], ['RF 712348231', $format], ['RF71-2348-231', $format],
        ["RF71\t2348231", $format], ["RF71\n2348231", $format], ["RF71\u{00A0}2348231", $format],
        ['RF７12348231', $format], ['RF71é2348231', $format], ['RF71A_B', $format], ['RF71A/B', $format], ['RF71A.B', $format],
        ["RF712348231\0", $format], ['+++123/4567/89012+++', $format], ['SI0519-1235-84503', $format],
        ['RF702348231', $checksum], ['RF18539007547035', $checksum],
        [str_repeat(' ', 125).'RF040', InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(RfCreditorReference::check($input))->toBe($reason)->and(RfCreditorReference::isValid($input))->toBeFalse()
            ->and(RfCreditorReference::tryParse($input))->toBeNull();
        foreach (['construct', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'construct' ? new RfCreditorReference($input) : RfCreditorReference::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidRfCreditorReferenceException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
        }
    }
});

it('rejects every same-class body substitution but makes no false mixed-class checksum guarantee', function (): void {
    foreach (['RF18539007547034' => '0123456789', 'RF98REF1234' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'] as $raw => $alphabet) {
        for ($position = 4; $position < strlen($raw); $position++) {
            if (! str_contains($alphabet, $raw[$position])) {
                continue;
            }
            foreach (str_split($alphabet) as $digit) {
                if ($digit !== $raw[$position]) {
                    expect(RfCreditorReference::check(substr_replace($raw, $digit, $position, 1)))->toBe(GenericInvalidReason::InvalidChecksum);
                }
            }
        }
    }
    foreach (rfNativeFixture()['mixed_class_collision'] as $raw) {
        expect(RfCreditorReference::check($raw))->toBeNull();
    }
});

it('protects actual RF string and presentation arguments even on TypeError traces', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-rf-reference-749183';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(RfCreditorReference::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new RfCreditorReference([$marker]) : RfCreditorReference::$method([$marker]);
                test()->fail('RF input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === RfCreditorReference::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            RfCreditorReference::parse('RF712348231')->format([$marker]);
            test()->fail('Wrong RF format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === RfCreditorReference::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
