<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\InvalidOgmVcsException;
use Stdnum\BE\OgmVcs;
use Stdnum\BE\OgmVcsFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function ogmNativeFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('be.ogm_vcs');

    return $data;
}

it('preserves the Febelfin OGM specimen and its typed textual components', function (): void {
    try {
        $rows = ogmNativeFixture()['official_examples'];
        expect($rows)->toHaveCount(1)->and(OgmVcs::corroboration())->toBe([Corroboration::Checksum])
            ->and(is_subclass_of(OgmVcs::class, SemanticExtractor::class))->toBeTrue();
        foreach ($rows as $row) {
            foreach ([$row['value'], $row['separated'], " \t\r\n".$row['separated']."\v\f "] as $input) {
                foreach ([new OgmVcs($input), OgmVcs::parse($input), OgmVcs::tryParse($input)] as $number) {
                    expect($number)->toBeInstanceOf(OgmVcs::class)->and($number->value)->toBe($row['value'])
                        ->and($number->value())->toBe($row['value'])->and($number->compact())->toBe($row['value'])
                        ->and((string) $number)->toBe($row['value'])->and($number->jsonSerialize())->toBe($row['value'])
                        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($row['value'], JSON_THROW_ON_ERROR))
                        ->and($number->getReference())->toBe('0108068171')->and($number->getCheckDigits())->toBe('83')
                        ->and($number->format())->toBe($row['value'])->and($number->format(OgmVcsFormat::Raw))->toBe($row['value'])
                        ->and($number->format(OgmVcsFormat::Separated))->toBe($row['separated'])
                        ->and($number->format(OgmVcsFormat::Masked))->toBe('************');
                }
                expect(OgmVcs::check($input))->toBeNull()->and(OgmVcs::isValid($input))->toBeTrue();
            }
        }
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('checks all one hundred OGM control pairs for each of ninety seven remainder outcomes', function (): void {
    try {
        $rows = ogmNativeFixture()['controls'];
        expect($rows)->toHaveCount(97)->and(array_column($rows, 'control'))->toBe(array_merge(['97'], array_map(static fn (int $n): string => sprintf('%02d', $n), range(1, 96))));
        foreach ($rows as $row) {
            foreach (range(0, 99) as $control) {
                $digits = sprintf('%02d', $control);
                $raw = $row['body'].$digits;
                $valid = $digits === $row['control'];
                expect(OgmVcs::check($raw))->toBe($valid ? null : GenericInvalidReason::InvalidChecksum)
                    ->and(OgmVcs::isValid($raw))->toBe($valid);
                if ($valid) {
                    expect(OgmVcs::parse($raw)->getCheckDigits())->toBe($digits);
                }
            }
        }
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('retains every OGM body position significant zeros and the full ten digit domain', function (): void {
    try {
        $fixture = ogmNativeFixture();
        expect($fixture['positional'])->toHaveCount(100)->and($fixture['endpoints'])->toHaveCount(9);
        foreach (array_merge($fixture['positional'], $fixture['endpoints']) as $raw) {
            $number = OgmVcs::parse($raw);
            $separated = '+++'.substr($raw, 0, 3).'/'.substr($raw, 3, 4).'/'.substr($raw, 7).'+++';
            expect($number->compact())->toBe($raw)->and($number->getReference())->toBe(substr($raw, 0, 10))
                ->and($number->getCheckDigits())->toBe(substr($raw, 10))
                ->and($number->format(OgmVcsFormat::Separated))->toBe($separated)
                ->and(OgmVcs::parse($separated)->compact())->toBe($raw)
                ->and($number->format(OgmVcsFormat::Masked))->toBe('************');
        }
        expect(OgmVcs::parse('000000000097')->getReference())->toBe('0000000000')
            ->and(OgmVcs::check('000000000000'))->toBe(GenericInvalidReason::InvalidChecksum);
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('does not mistake the Febelfin web layout illustration for a valid OGM control specimen', function (): void {
    $row = ogmNativeFixture()['layout_only_illustration'];
    expect($row['value'])->toBe('123123412345')->and($row['correct_control'])->not->toBe('45')
        ->and(OgmVcs::check($row['value']))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(OgmVcs::check($row['separated']))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(static fn () => OgmVcs::parse($row['value']))->toThrow(InvalidOgmVcsException::class, 'OGM/VCS has an invalid modulo 97 control pair.');
});

it('rejects malformed OGM syntax characters widths and controls with safe typed reasons', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    $checksum = GenericInvalidReason::InvalidChecksum;
    foreach ([
        ['', $format], [' ', $format], ['0', $length], ['01080681718', $length], ['0010806817183', $length],
        ['010/8068/17183', $format], ['+++010/8068/17183', $format], ['010/8068/17183+++', $format],
        ['++010/8068/17183+++', $format], ['++++010/8068/17183+++', $format], ['+++010/8068/17183++++', $format],
        ['+++010/8068/17183***', $format], ['+++010/806/817183+++', $format], ['+++010/8068/1718+++', $format],
        ['+++010/8068/171830+++', $format], ['010 8068 17183', $format], ['010-8068-17183', $format],
        ["010\t806817183", $format], ["010806817183\n1", $format], ["\u{00A0}010806817183", $format],
        ['０10806817183', $format], ['٠10806817183', $format], ['O10806817183', $format], ['01080681718A', $format],
        ['+010806817183', $format], ["010806817183\0", $format], ['+++010/8068/17183+++invoice', $format],
        ['010806817182', $checksum], ['000000000000', $checksum], ['000000000198', $checksum], ['000000000199', $checksum],
        ['RF712348231', $format], ['210000000003139471430009017', $length],
        [str_repeat(' ', 117).'010806817183', InputRejection::TooLarge],
    ] as [$input, $reason]) {
        expect(OgmVcs::check($input))->toBe($reason)->and(OgmVcs::isValid($input))->toBeFalse()
            ->and(OgmVcs::tryParse($input))->toBeNull();
        foreach (['construct', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'construct' ? new OgmVcs($input) : OgmVcs::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidOgmVcsException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
        }
    }
});

it('rejects every single digit substitution of the official OGM reference', function (): void {
    $raw = '010806817183';
    for ($position = 0; $position < 12; $position++) {
        foreach (str_split('0123456789') as $digit) {
            if ($digit !== $raw[$position]) {
                expect(OgmVcs::check(substr_replace($raw, $digit, $position, 1)))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
});

it('protects OGM string and format arguments on TypeError traces', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-ogm-reference-749183';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(OgmVcs::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new OgmVcs([$marker]) : OgmVcs::$method([$marker]);
                test()->fail('OGM input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === OgmVcs::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            OgmVcs::parse('010806817183')->format([$marker]);
            test()->fail('Wrong OGM format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === OgmVcs::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
