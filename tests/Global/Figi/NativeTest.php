<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Figi;
use Stdnum\Global\FigiFormat;
use Stdnum\Global\Internal\FigiChecksum;
use Stdnum\Global\InvalidFigiException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function figiNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['identity'])->toBe('global.figi');

    return $fixture;
}

beforeEach(function (): void {
    // A missing implementation fails this assertion before any method is called.
    expect(class_exists(Figi::class))->toBeTrue();
});

it('preserves immutable FIGI strings fields controls and complete masking', function (): void {
    $raw = 'BBG000BLNQ16';
    expect(Figi::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(Figi::class, SemanticExtractor::class))->toBeTrue()
        ->and(Figi::check($raw))->toBeNull()->and(Figi::isValid($raw))->toBeTrue();
    foreach ([new Figi($raw), Figi::parse($raw), Figi::tryParse($raw)] as $number) {
        expect($number)->toBeInstanceOf(Figi::class)->and($number->value)->toBe($raw)
            ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($number->getProviderPrefix())->toBe('BB')->and($number->getBody())->toBe('000BLNQ1')
            ->and($number->getCheckDigit())->toBe('6')->and($number->format())->toBe($raw)
            ->and($number->format(FigiFormat::Raw))->toBe($raw)
            ->and($number->format(FigiFormat::Masked))->toBe('************');
    }
    $reflection = new ReflectionClass(Figi::class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, FigiFormat::cases()))->toBe(['Raw', 'Masked']);
});

it('accepts the independently read OMG worked and OpenFIGI issued examples including Kaiko', function (): void {
    $rows = figiNativeFixture()['official'];
    expect($rows)->toBe(['BBG000BLNQ16', 'NRG92C84SB39', 'KKG000000M81', 'BBG006FCL7J4', 'KKG000006F26']);
    foreach ($rows as $raw) {
        expect(Figi::parse($raw)->compact())->toBe($raw)->and(Figi::check($raw))->toBeNull();
    }
    expect(Figi::parse('KKG000000M81')->getProviderPrefix())->toBe('KK')
        ->and(Figi::parse('KKG000000M81')->getBody())->toBe('000000M8')
        ->and(Figi::parse('KKG000000M81')->getCheckDigit())->toBe('1');
});

it('checks every FIGI body character and every syntactically available provider prefix', function (): void {
    $fixture = figiNativeFixture();
    expect($fixture['positions'])->toHaveCount(248)->and($fixture['prefixes'])->toHaveCount(434)
        ->and($fixture['edges'])->toHaveCount(4);
    foreach ($fixture['positions'] as $row) {
        expect($row['value'][$row['position']])->toBe($row['character'])->and(Figi::check($row['value']))->toBeNull();
    }
    foreach (array_merge($fixture['prefixes'], $fixture['edges']) as $raw) {
        expect(Figi::check($raw))->toBeNull()->and(Figi::parse($raw)->getProviderPrefix())->toBe(substr($raw, 0, 2))
            ->and(Figi::parse($raw)->getBody())->toBe(substr($raw, 3, 8));
    }
});

it('rejects all seven normative forbidden FIGI prefixes despite correct controls', function (): void {
    $rows = figiNativeFixture()['forbidden'];
    expect($rows)->toHaveCount(7)->and(array_map(static fn (string $raw): string => substr($raw, 0, 2), $rows))
        ->toBe(['BS', 'BM', 'GG', 'GB', 'GH', 'KY', 'VG']);
    foreach ($rows as $raw) {
        try {
            $reason = Figi::check($raw);
        } catch (InvalidFigiException|InvalidArgumentException $refusal) {
            $reason = $refusal;
        }
        expect($reason)->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('covers zero and all nine nonzero FIGI controls and rejects every changed control', function (): void {
    $rows = figiNativeFixture()['controls'];
    expect($rows)->toHaveCount(10);
    foreach ($rows as $digit => $raw) {
        expect($raw[11])->toBe((string) $digit)->and(Figi::check($raw))->toBeNull();
        foreach (range(0, 9) as $control) {
            expect(Figi::check(substr($raw, 0, 11).$control))->toBe($control === $digit ? null : GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('rejects vowels numeric provider prefixes non G markers and alphabetic controls before checksum', function (): void {
    foreach (array_merge([0, 1], range(3, 10)) as $position) {
        foreach (str_split('AEIOU') as $vowel) {
            foreach (range(0, 9) as $control) {
                expect(Figi::check(substr_replace('BBG000BLNQ1', $vowel, $position, 1).$control))
                    ->toBe(GenericInvalidReason::InvalidFormat);
            }
        }
    }
    foreach ([0, 1] as $position) {
        foreach (range(0, 9) as $digit) {
            expect(Figi::check(substr_replace('BBG000BLNQ16', (string) $digit, $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
    foreach (str_split('0123456789ABCDEFHJKLMNPQRSTUVWXYZ') as $marker) {
        expect(Figi::check('BB'.$marker.'000BLNQ16'))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $control) {
        expect(Figi::check('BBG000BLNQ1'.$control))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('qualifies FIGI character based double add double independently from expanded digit Luhn', function (): void {
    foreach (array_merge(figiNativeFixture()['official'], figiNativeFixture()['controls'], figiNativeFixture()['edges']) as $raw) {
        expect(FigiChecksum::checkDigit(substr($raw, 0, 11)))->toBe((int) $raw[11]);
    }
    // OMG's arithmetic total is 34. Expanded-digit Luhn would give another control.
    expect(FigiChecksum::checkDigit('BBG000BLNQ1'))->toBe(6)
        ->and(FigiChecksum::checkDigit('NRG92C84SB3'))->toBe(9);
    foreach (['', 'BBG', 'BBG000BLNQ', 'BBG000BLNQ16', 'bbg000blnq1', 'BAG000BLNQ1',
        '0BG000BLNQ1', 'BBH000BLNQ1', 'BBG000BLNQO', 'BSG00000000', 'GHG00000000',
        'KYG00000000', "BBG000BLNQ1\n", 'ＢBG000BLNQ1', 'BBG000BLNQ*'] as $body) {
        expect(fn (): int => FigiChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    foreach (figiNativeFixture()['forbidden'] as $raw) {
        expect(fn (): int => FigiChecksum::checkDigit(substr($raw, 0, 11)))->toThrow(InvalidArgumentException::class);
    }
});

it('rejects malformed FIGI text widths and controls with safe typed original input handling', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([
        ['', $format], [' ', $format], ['B', $length], ['BBG000BLNQ1', $length], ['BBG000BLNQ166', $length],
        ['bbg000blnq16', $format], ['BBg000BLNQ16', $format], [' BBG000BLNQ16', $format], ['BBG000BLNQ16 ', $format],
        ["\tBBG000BLNQ16", $format], ["BBG000BLNQ16\n", $format], ['BBG-000BLNQ16', $format], ['BBG 000BLNQ16', $format],
        ['BBG000BLNQ１6', $format], ['ＢBG000BLNQ16', $format], ['BBG000BLNQ١6', $format], ["BBG000BLNQ16\0", $format],
        ["BBG000BLNQ16\u{00A0}", $format], ['BBG000BLNQ1*', $format], ['BBG000BLNQ1?', $format],
        ['BBG000BLNQ10', GenericInvalidReason::InvalidChecksum],
        [str_repeat('B', 128), $length], [str_repeat('B', 129), InputRejection::TooLarge], [str_repeat(' ', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(Figi::check($input))->toBe($reason)->and(Figi::isValid($input))->toBeFalse()->and(Figi::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Figi($input) : Figi::parse($input);
                test()->fail('Invalid FIGI must throw its typed exception.');
            } catch (InvalidFigiException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                    ->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('protects FIGI string and format parameters before native type errors', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-figi-input-250841';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Figi::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Figi([$marker]) : Figi::$method([$marker]);
                test()->fail('FIGI input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Figi::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Figi::parse('BBG000BLNQ16')->format([$marker]);
            test()->fail('Wrong FIGI format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Figi::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
