<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MX\Clabe;
use Stdnum\MX\ClabeFormat;
use Stdnum\MX\InvalidClabeException;
use Stdnum\Support\Redact;

function clabeNativeFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('mx.clabe');

    return $data;
}

beforeEach(function (): void {
    expect(class_exists(Clabe::class))->toBeTrue();
});

it('preserves the official Banxico CLABE specimen and exact textual fields', function (): void {
    $rows = clabeNativeFixture()['official_examples'];
    expect($rows)->toHaveCount(1)->and(Clabe::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(Clabe::class, SemanticExtractor::class))->toBeTrue();
    $raw = '002180032240946700';
    expect($rows[0]['value'])->toBe($raw)->and(Clabe::check($raw))->toBeNull()->and(Clabe::isValid($raw))->toBeTrue();
    foreach ([new Clabe($raw), Clabe::parse($raw), Clabe::tryParse($raw)] as $number) {
        expect($number)->toBeInstanceOf(Clabe::class)->and($number->value)->toBe($raw)
            ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"002180032240946700"')
            ->and($number->getBody())->toBe('00218003224094670')
            ->and($number->getInstitutionCode())->toBe('002')->and($number->getPlazaOrProductCode())->toBe('180')
            ->and($number->getAccountReference())->toBe('03224094670')->and($number->getCheckDigit())->toBe('0')
            ->and($number->format())->toBe($raw)->and($number->format(ClabeFormat::Raw))->toBe($raw)
            ->and($number->format(ClabeFormat::Masked))->toBe('******************');
    }
});

it('accepts independent field shapes without treating codes as allocated banks or cities', function (): void {
    $rows = clabeNativeFixture()['fields'];
    expect($rows)->toHaveCount(2000);
    foreach ($rows as $index => $raw) {
        expect(Clabe::check($raw))->toBeNull();
        $number = Clabe::parse($raw);
        expect($number->getInstitutionCode())->toBe($index < 1000 ? sprintf('%03d', $index) : '000')
            ->and($number->getPlazaOrProductCode())->toBe($index < 1000 ? '000' : sprintf('%03d', $index - 1000))
            ->and($number->getAccountReference())->toBe('00000000000');
    }
});

it('checks all ten controls against independent full code positional congruences', function (): void {
    $fixture = clabeNativeFixture();
    expect($fixture['controls'])->toHaveCount(10)->and($fixture['positional'])->toHaveCount(170)
        ->and($fixture['leading_zero'])->toHaveCount(4);
    $controls = [];
    foreach (array_merge($fixture['controls'], $fixture['positional'], $fixture['leading_zero']) as $raw) {
        expect(Clabe::parse($raw)->compact())->toBe($raw);
        foreach (range(0, 9) as $check) {
            expect(Clabe::check(substr($raw, 0, 17).$check))
                ->toBe((string) $check === $raw[17] ? null : GenericInvalidReason::InvalidChecksum);
        }
        $controls[$raw[17]] = true;
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9));
});

it('rejects every single digit mutation of the official and synthetic CLABE anchors', function (): void {
    foreach (['002180032240946700', '000000000000000000', '999999999999999995'] as $raw) {
        expect(Clabe::isValid($raw))->toBeTrue();
        for ($position = 0; $position < 18; $position++) {
            foreach (range(0, 9) as $digit) {
                if ((string) $digit === $raw[$position]) {
                    continue;
                }
                $mutated = substr_replace($raw, (string) $digit, $position, 1);
                expect(Clabe::check($mutated))->toBe(GenericInvalidReason::InvalidChecksum)
                    ->and(Clabe::tryParse($mutated))->toBeNull()->and(Clabe::isValid($mutated))->toBeFalse();
            }
        }
    }
});

it('rejects non ASCII non canonical and wrong length CLABE text with redacted typed errors', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([
        ['', $format], [' ', $format], ['0', $length], ['00218003224094670', $length], ['0002180032240946700', $length],
        [' 002180032240946700', $format], ['002180032240946700 ', $format], ["\t002180032240946700", $format],
        ["002180032240946700\n", $format], ['002 180 03224094670 0', $format], ['002-180-03224094670-0', $format],
        ['MX002180032240946700', $format], ['０02180032240946700', $format], ['٠02180032240946700', $format],
        ['00218003224094670A', $format], ['+002180032240946700', $format], ["00218003224094670\0", $format],
        ["00218003224094670\u{00A0}", $format], ['0021800322409467000', $length], ['002180032240946701', GenericInvalidReason::InvalidChecksum],
        [str_repeat('0', 128), $length], [str_repeat('0', 129), InputRejection::TooLarge], [str_repeat(' ', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(Clabe::check($input))->toBe($reason)->and(Clabe::isValid($input))->toBeFalse()->and(Clabe::tryParse($input))->toBeNull();
        foreach (['construct', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'construct' ? new Clabe($input) : Clabe::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidClabeException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
        }
    }
});

it('marks CLABE string and format boundaries as sensitive before native type checks', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-clabe-input-184937';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Clabe::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Clabe([$marker]) : Clabe::$method([$marker]);
                test()->fail('CLABE text must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Clabe::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Clabe::parse('002180032240946700')->format([$marker]);
            test()->fail('Wrong CLABE format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Clabe::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
