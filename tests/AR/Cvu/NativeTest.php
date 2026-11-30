<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Cvu;
use Stdnum\AR\CvuFormat;
use Stdnum\AR\InvalidCvuException;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function cvuNativeFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('ar.cvu');

    return $data;
}

beforeEach(function (): void {
    expect(class_exists(Cvu::class))->toBeTrue();
});

it('preserves independently constructed CVU text and its exact fixed width fields', function (): void {
    $raw = cvuNativeFixture()['edges'][4];
    expect(Cvu::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(Cvu::class, SemanticExtractor::class))->toBeTrue()
        ->and(Cvu::check($raw))->toBeNull()->and(Cvu::isValid($raw))->toBeTrue();
    foreach ([new Cvu($raw), Cvu::parse($raw), Cvu::tryParse($raw)] as $number) {
        expect($number)->toBeInstanceOf(Cvu::class)->and($number->value)->toBe($raw)
            ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($number->getPspCode())->toBe('0123')
            ->and($number->getCustomerReference())->toBe('012345678901')
            ->and($number->getFirstCheckDigit())->toBe($raw[7])->and($number->getSecondCheckDigit())->toBe($raw[21])
            ->and($number->format())->toBe($raw)->and($number->format(CvuFormat::Raw))->toBe($raw)
            ->and($number->format(CvuFormat::Masked))->toBe(str_repeat('*', 22));
    }
});

it('checks both independent full block congruences and all ten controls per block', function (): void {
    $fixture = cvuNativeFixture();
    expect($fixture['controls'])->toHaveCount(20)->and($fixture['positions'])->toHaveCount(16)->and($fixture['edges'])->toHaveCount(5);
    $seen = [[], []];
    foreach (array_merge($fixture['controls'], $fixture['positions'], $fixture['edges']) as $raw) {
        $number = Cvu::parse($raw);
        expect($number->compact())->toBe($raw)
            ->and($number->getPspCode())->toBe(substr($raw, 3, 4))
            ->and($number->getCustomerReference())->toBe(substr($raw, 9, 12))
            ->and($number->getFirstCheckDigit())->toBe($raw[7])->and($number->getSecondCheckDigit())->toBe($raw[21]);
        foreach ([7, 21] as $block => $position) {
            $seen[$block][$raw[$position]] = true;
            foreach (range(0, 9) as $control) {
                expect(Cvu::check(substr_replace($raw, (string) $control, $position, 1)))
                    ->toBe((string) $control === $raw[$position] ? null : GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    foreach ($seen as $controls) {
        ksort($controls);
        expect(array_keys($controls))->toBe(range(0, 9));
    }
});

it('rejects positional substitutions and swapped controls without mixing the blocks', function (): void {
    $raw = cvuNativeFixture()['edges'][4];
    for ($position = 0; $position < 22; $position++) {
        foreach (range(0, 9) as $digit) {
            if ((string) $digit === $raw[$position]) {
                continue;
            }
            $changed = substr_replace($raw, (string) $digit, $position, 1);
            expect(Cvu::check($changed))->toBe(in_array($position, [0, 1, 2, 8], true) ? GenericInvalidReason::InvalidComponent : GenericInvalidReason::InvalidChecksum)
                ->and(Cvu::tryParse($changed))->toBeNull()->and(Cvu::isValid($changed))->toBeFalse();
        }
    }
    $swapped = substr_replace(substr_replace($raw, $raw[21], 7, 1), $raw[7], 21, 1);
    expect(Cvu::check($swapped))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('requires the literal CVU marker and reserved position without inventing PSP or customer allocation', function (): void {
    $fixture = cvuNativeFixture();
    expect($fixture['wrong_marker'])->toHaveCount(27)->and($fixture['wrong_reserved'])->toHaveCount(9);
    // Controls are independently recalculated: a checksum failure cannot hide a missing component rule.
    foreach (array_merge($fixture['wrong_marker'], $fixture['wrong_reserved'], ['0110138202011100377664']) as $raw) {
        expect(Cvu::check($raw))->toBe(GenericInvalidReason::InvalidComponent)
            ->and(Cvu::isValid($raw))->toBeFalse()->and(Cvu::tryParse($raw))->toBeNull();
    }
    foreach ($fixture['edges'] as $raw) {
        expect(Cvu::check($raw))->toBeNull();
    }
    $zero = Cvu::parse(str_repeat('0', 22));
    expect($zero->getPspCode())->toBe('0000')->and($zero->getCustomerReference())->toBe('000000000000')
        ->and($zero->getFirstCheckDigit())->toBe('0')->and($zero->getSecondCheckDigit())->toBe('0');
});

it('rejects non ASCII non canonical and wrong width CVU text with safe typed errors', function (): void {
    $raw = cvuNativeFixture()['edges'][4];
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([
        ['', $format], [' ', $format], ['0', $length], [substr($raw, 1), $length], ['0'.$raw, $length],
        [' '.$raw, $format], [$raw.' ', $format], ["\t".$raw, $format], [$raw."\n", $format],
        ['01101382 02011100377664', $format], ["01101382\n02011100377664", $format],
        ['011-0138-2-0201110037766-4', $format], ['AR'.$raw, $format],
        ['０'.substr($raw, 1), $format], ['٠'.substr($raw, 1), $format],
        [substr($raw, 0, 21).'A', $format], ['+'.$raw, $format], [$raw."\0", $format], [$raw."\u{00A0}", $format],
        [str_repeat('0', 128), $length], [str_repeat('0', 129), InputRejection::TooLarge], [str_repeat(' ', 129), InputRejection::TooLarge],
        [substr_replace($raw, (string) (((int) $raw[21] + 1) % 10), 21, 1), GenericInvalidReason::InvalidChecksum],
        [substr_replace($raw, (string) (((int) $raw[7] + 1) % 10), 7, 1), GenericInvalidReason::InvalidChecksum],
        ['0110138202011100377664', GenericInvalidReason::InvalidComponent],
    ] as [$input, $reason]) {
        expect(Cvu::check($input))->toBe($reason)->and(Cvu::isValid($input))->toBeFalse()->and(Cvu::tryParse($input))->toBeNull();
        foreach (['construct', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'construct' ? new Cvu($input) : Cvu::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidCvuException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
        }
    }
});

it('protects CVU native string and format errors before PHP type checks', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-cvu-input-184937';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Cvu::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Cvu([$marker]) : Cvu::$method([$marker]);
                test()->fail('CVU input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cvu::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Cvu::parse(cvuNativeFixture()['edges'][4])->format([$marker]);
            test()->fail('Wrong CVU format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cvu::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
