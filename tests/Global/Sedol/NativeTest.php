<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Internal\SedolChecksum;
use Stdnum\Global\InvalidSedolException;
use Stdnum\Global\Sedol;
use Stdnum\Global\SedolFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function sedolNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['identity'])->toBe('global.sedol');

    return $fixture;
}

beforeEach(function (): void {
    // The first absent-code RED is a genuine assertion failure.
    expect(class_exists(Sedol::class))->toBeTrue();
});

it('preserves exact immutable SEDOL text getters and canonical serialization', function (): void {
    $raw = 'B1F3M59';
    expect(Sedol::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(Sedol::class, SemanticExtractor::class))->toBeTrue()
        ->and(Sedol::check($raw))->toBeNull()->and(Sedol::isValid($raw))->toBeTrue();
    foreach ([new Sedol($raw), Sedol::parse($raw), Sedol::tryParse($raw)] as $number) {
        expect($number)->toBeInstanceOf(Sedol::class)->and($number->value)->toBe($raw)
            ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($number->getBody())->toBe('B1F3M5')->and($number->getCheckDigit())->toBe('9')
            ->and($number->format())->toBe($raw)->and($number->format(SedolFormat::Raw))->toBe($raw)
            ->and($number->format(SedolFormat::Masked))->toBe('*******');
    }
    $reflection = new ReflectionClass(Sedol::class);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, SedolFormat::cases()))->toBe(['Raw', 'Masked']);
});

it('uses the complete seven character checksum for LSEG published positive and negative examples', function (): void {
    $fixture = sedolNativeFixture();
    expect($fixture['official_positive'])->toBe(['B1F3M59', 'B1H54P7', 'B123456'])
        ->and($fixture['official_negative'])->toBe(['B1H54P6']);
    foreach ($fixture['official_positive'] as $raw) {
        expect(Sedol::parse($raw)->compact())->toBe($raw)->and(Sedol::check($raw))->toBeNull();
    }
    foreach ($fixture['official_negative'] as $raw) {
        expect(Sedol::check($raw))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('qualifies every official character value at every modern body position independently', function (): void {
    $fixture = sedolNativeFixture();
    expect($fixture['positions'])->toHaveCount(176)->and($fixture['edges'])->toHaveCount(4);
    foreach ($fixture['positions'] as $row) {
        expect($row['value'][$row['position']])->toBe($row['character'])
            ->and(Sedol::check($row['value']))->toBeNull()
            ->and(Sedol::parse($row['value'])->getBody())->toBe(substr($row['value'], 0, 6));
    }
    foreach ($fixture['edges'] as $raw) {
        expect(Sedol::parse($raw)->compact())->toBe($raw);
    }
});

it('preserves legacy numeric leading zeros and every historical leading digit', function (): void {
    $rows = sedolNativeFixture()['legacy'];
    expect($rows)->toHaveCount(13);
    foreach ($rows as $raw) {
        expect(Sedol::check($raw))->toBeNull()->and(Sedol::parse($raw)->compact())->toBe($raw)
            ->and(Sedol::parse($raw)->getBody())->toBe(substr($raw, 0, 6))
            ->and(Sedol::parse($raw)->getCheckDigit())->toBe($raw[6]);
    }
    expect(Sedol::parse('0000000')->getBody())->toBe('000000')
        ->and(Sedol::parse('0000000')->getCheckDigit())->toBe('0');
});

it('covers all ten SEDOL control digits and rejects every changed control', function (): void {
    $rows = sedolNativeFixture()['controls'];
    expect($rows)->toHaveCount(10);
    foreach ($rows as $digit => $raw) {
        expect($raw[6])->toBe((string) $digit)->and(Sedol::check($raw))->toBeNull();
        foreach (range(0, 9) as $control) {
            expect(Sedol::check(substr($raw, 0, 6).$control))->toBe($control === $digit ? null : GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('rejects vowels and numeric leading mixed bodies independently of their control', function (): void {
    foreach (range(0, 5) as $position) {
        foreach (str_split('AEIOU') as $vowel) {
            // Alphabet rejection must precede checksum; every possible control is tested.
            $body = substr_replace('B12345', $vowel, $position, 1);
            foreach (range(0, 9) as $control) {
                expect(Sedol::check($body.$control))->toBe(GenericInvalidReason::InvalidFormat);
            }
        }
    }
    foreach (str_split('0123456789') as $lead) {
        foreach (range(0, 9) as $control) {
            expect(Sedol::check($lead.'12B45'.$control))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('anchors SEDOL control construction independently and bounds the internal helper input', function (): void {
    foreach (array_merge(sedolNativeFixture()['controls'], sedolNativeFixture()['legacy'], ['B1F3M59', 'B1H54P7', 'B123456']) as $raw) {
        expect(SedolChecksum::checkDigit(substr($raw, 0, 6)))->toBe((int) $raw[6]);
    }
    foreach (['', 'B', 'B1234', 'B123456', 'A12345', 'B12E45', 'b12345', '112B45', "B12345\n", 'Ｂ12345', 'B1234*', 'B1234?', '00000B'] as $body) {
        expect(fn (): int => SedolChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
});

it('rejects non ASCII case presentation width and checksum errors with bounded original input', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([
        ['', $format], [' ', $format], ['B', $length], ['B1F3M5', $length], ['B1F3M599', $length],
        ['b1f3m59', $format], ['B1f3M59', $format], [' B1F3M59', $format], ['B1F3M59 ', $format],
        ["\tB1F3M59", $format], ["B1F3M59\n", $format], ['B-1H5-4P7', $format], ['B 123456', $format],
        ['B1F3M５9', $format], ['Ｂ1F3M59', $format], ['B1F3M٥9', $format], ["B1F3M59\0", $format],
        ["B1F3M59\u{00A0}", $format], ['B1F3M5X', $format], ['B1F3M5*', $format], ['B1F3M5?', $format],
        ['B1F3M50', GenericInvalidReason::InvalidChecksum], ['0000001', GenericInvalidReason::InvalidChecksum],
        [str_repeat('B', 128), $length], [str_repeat('B', 129), InputRejection::TooLarge], [str_repeat(' ', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(Sedol::check($input))->toBe($reason)->and(Sedol::isValid($input))->toBeFalse()->and(Sedol::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Sedol($input) : Sedol::parse($input);
                test()->fail('Invalid SEDOL must throw its typed exception.');
            } catch (InvalidSedolException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                    ->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('protects SEDOL native string and format parameters before PHP type errors', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-sedol-input-941823';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Sedol::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Sedol([$marker]) : Sedol::$method([$marker]);
                test()->fail('SEDOL input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Sedol::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Sedol::parse('B1F3M59')->format([$marker]);
            test()->fail('Wrong SEDOL format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Sedol::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
