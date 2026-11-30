<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidIsanException;
use Stdnum\Global\InvalidVisanException;
use Stdnum\Global\Isan;
use Stdnum\Global\IsanFormat;
use Stdnum\Global\Visan;
use Stdnum\Global\VisanFormat;
use Stdnum\Global\VisanVersionKind;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

beforeEach(function (): void {
    expect(class_exists(Isan::class))->toBeTrue()->and(class_exists(Visan::class))->toBeTrue();
});

it('accepts independently checked primary ISAN examples including nonhexadecimal controls', function (): void {
    // ISO 15706-1:2023 4.2/4.3/6.4 and ISAN-IA calculation v2.0 pp4/7.
    foreach (['2B1AFF173E200000S', '0123123032102310J', '188166C734206541Y', 'B159D8FA01240000K', '000000003A8D0000Z'] as $raw) {
        $separated = implode('-', str_split(substr($raw, 0, 16), 4)).'-'.$raw[16];
        foreach ([$raw, strtolower($raw), $separated, str_replace('-', ' ', $separated), 'ISAN '.$separated, 'isan '.strtolower($separated), " \t\n\r\v\f".$raw."\f\v\r\n\t "] as $input) {
            $number = Isan::parse($input);
            expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and((string) $number)->toBe($raw)->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                ->and($number->getRoot())->toBe(substr($raw, 0, 12))->and($number->getEpisode())->toBe(substr($raw, 12, 4))
                ->and($number->format())->toBe($raw)->and($number->format(IsanFormat::Raw))->toBe($raw)
                ->and($number->format(IsanFormat::Separated))->toBe($separated)
                ->and($number->format(IsanFormat::Printed))->toBe('ISAN '.$separated)
                ->and($number->format(IsanFormat::Masked))->toBe($raw[0].str_repeat('*', 15).$raw[16])
                ->and(Isan::isValid($input))->toBeTrue()->and(Isan::check($input))->toBeNull()
                ->and(Isan::tryParse($input)?->compact())->toBe($raw);
        }
    }
});

it('accepts the agency zero-version illustration with both independently verified controls', function (): void {
    // ISAN User Guide v2.4 (2016-09-05), 2.2 p9; Z/6 are literal source controls.
    $raw = '000000003A8D0000Z000000006';
    $separated = '0000-0000-3A8D-0000-Z-0000-0000-6';
    foreach ([$raw, strtolower($raw), $separated, str_replace('-', ' ', $separated), 'ISAN '.$separated, 'isan '.strtolower($separated), '0000 0000-3A8D 0000-Z 0000-0000 6'] as $input) {
        $number = Visan::parse($input);
        expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($number->getRoot())->toBe('000000003A8D')->and($number->getEpisode())->toBe('0000')
            ->and($number->getVersion())->toBe('00000000')->and($number->getVersionKind())->toBe(VisanVersionKind::None)
            ->and($number->getIsan())->toBeInstanceOf(Isan::class)->and($number->getIsan()->compact())->toBe('000000003A8D0000Z')
            ->and($number->format())->toBe($raw)->and($number->format(VisanFormat::Raw))->toBe($raw)
            ->and($number->format(VisanFormat::Separated))->toBe($separated)
            ->and($number->format(VisanFormat::Printed))->toBe('ISAN '.$separated)
            ->and($number->format(VisanFormat::Masked))->toBe('0'.str_repeat('*', 24).'6')
            ->and(Visan::isValid($input))->toBeTrue()->and(Visan::check($input))->toBeNull();
    }
});

it('classifies exact public private and zero version boundaries without inventing an allocation ban', function (): void {
    // ISO 15706-2:2023 4.4-4.6; independently completed before validator code.
    foreach ([
        ['000000003A8D0000Z000000006', VisanVersionKind::None],
        ['000000003A8D0000Z000000014', VisanVersionKind::Public],
        ['000000003A8D0000ZEFFFFFFEK', VisanVersionKind::Public],
        ['000000003A8D0000ZEFFFFFFFI', VisanVersionKind::Public],
        ['000000003A8D0000ZF0000000E', VisanVersionKind::Private],
        ['000000003A8D0000ZF0000001C', VisanVersionKind::Private],
        ['000000003A8D0000ZFFFFFFFF4', VisanVersionKind::Private],
    ] as [$raw, $kind]) {
        $number = Visan::parse($raw);
        expect($number->getVersionKind())->toBe($kind)->and($number->getVersion())->toBe(substr($raw, 17, 8))
            ->and($number->compact())->toBe($raw)->and($number->getIsan()->compact())->toBe(substr($raw, 0, 17));
    }
    expect(Visan::parse('000000003A8D0000ZEFFFFFFEK')->format(VisanFormat::Separated))
        ->toBe('0000-0000-3A8D-0000-Z-EFFF-FFFE-K');
});

it('distinguishes malformed text width and control errors with typed redacted exceptions', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    $checksum = GenericInvalidReason::InvalidChecksum;
    $work = 'B159D8FA01240000K';
    $version = '000000003A8D0000Z000000006';
    foreach ([
        [Isan::class, InvalidIsanException::class, [
            ['', $format], [' ', $format], ['0', $length], [substr($work, 0, 16), $length], ['0'.$work, $length],
            ['B159D8FA01240000J', $checksum], ['B159D8FA01240000G', $checksum],
            ['G159D8FA01240000K', $format], ['B159D8FA01240000*', $format],
            ['B159--D8FA-0124-0000-K', $format], ['B15-9D8FA-0124-0000-K', $format], ['B159D8FA-01240000K', $format],
            ['ISAN  B159-D8FA-0124-0000-K', $format], ['V-ISAN B159-D8FA-0124-0000-K', $format],
            ['URN:ISAN:B159-D8FA-0124-0000-K', $format], ["B159\tD8FA-0124-0000-K", $format],
            ["\0".$work, $format], ["\u{00A0}".$work, $format], ['Ｂ159D8FA01240000K', $format],
            ['ISAN B159−D8FA-0124-0000-K', $format], [str_repeat(' ', 112).$work, InputRejection::TooLarge],
            ['118166C734206541Y', $checksum], // ISO2023 6.4 second printed illustration computes N.
            ['01231230321023101', $checksum], // RFC4246 illustration computes J.
        ]],
        [Visan::class, InvalidVisanException::class, [
            ['', $format], ['0', $length], [substr($version, 0, 25), $length], ['0'.$version, $length],
            ['000000003A8D0000Y000000006', $checksum], ['000000003A8D0000Z000000007', $checksum],
            ['000000003A8D0000Z00000000Z', $checksum], ['000000003A8D0000Z0000000G6', $format],
            ['0000-0000-3A8D-0000-Z-0000-000-6', $format], ['0000-0000-3A8D-0000--Z-0000-0000-6', $format],
            ['0000-0000-3A8D-0000-0000-0000-6', $format], ['0000-0000-3A8D-0000-Z-00000000-6', $format],
            ['ISAN  '.$version, $format], ['V-ISAN '.$version, $format], ['urn:isan:0000-0000-3A8D-0000-Z-0000-0000-6', $format],
            ["000000003A8D0000Z0000\t00006", $format], ['000000003A8D0000Z00000000６', $format],
            [str_repeat(' ', 103).$version, InputRejection::TooLarge],
            ['188166C73420654199F3A0245U', $checksum], // RFC4246 literal; correct control pair is Y/O.
        ]],
    ] as [$class, $exceptionClass, $rows]) {
        foreach ($rows as [$input, $reason]) {
            expect($class::check($input))->toBe($reason)->and($class::isValid($input))->toBeFalse()->and($class::tryParse($input))->toBeNull();
            foreach (['construct', 'parse'] as $entry) {
                $error = null;
                try {
                    $entry === 'construct' ? new $class($input) : $class::parse($input);
                } catch (Throwable $caught) {
                    $error = $caught;
                }
                expect($error)->toBeInstanceOf($exceptionClass)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('exhausts every alphanumeric control through independent completion fixtures', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['controls']['isan'])->toHaveCount(36)->and($data['controls']['visan'])->toHaveCount(36);
    foreach (['isan' => Isan::class, 'visan' => Visan::class] as $key => $class) {
        expect(array_column($data['controls'][$key], 'control'))->toBe(str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'));
        foreach ($data['controls'][$key] as $row) {
            $raw = $row['value'];
            expect($class::parse($raw)->compact())->toBe($raw);
            foreach (str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $control) {
                $candidate = substr($raw, 0, -1).$control;
                expect($class::check($candidate))->toBe($control === $row['control'] ? null : GenericInvalidReason::InvalidChecksum);
            }
        }
    }
});

it('covers every hexadecimal digit position and complete zero and F body boundaries', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['positional']['isan'])->toHaveCount(256)->and($data['positional']['visan'])->toHaveCount(384);
    foreach (['isan' => Isan::class, 'visan' => Visan::class] as $key => $class) {
        foreach (array_merge($data['positional'][$key], $data['body_endpoints'][$key]) as $raw) {
            $number = $class::parse($raw);
            expect($number->compact())->toBe($raw)->and($number->getRoot())->toBe(substr($raw, 0, 12))
                ->and($number->getEpisode())->toBe(substr($raw, 12, 4));
        }
    }
});

it('rejects every single hexadecimal body substitution with the original controls retained', function (): void {
    foreach ([Isan::class => 'B159D8FA01240000K', Visan::class => '000000003A8D0000Z000000006'] as $class => $raw) {
        foreach (str_split($raw) as $position => $original) {
            if (in_array($position, [16, 25], true)) {
                continue;
            }
            foreach (str_split('0123456789ABCDEF') as $digit) {
                if ($digit !== $original) {
                    expect($class::check(substr_replace($raw, $digit, $position, 1)))->toBe(GenericInvalidReason::InvalidChecksum);
                }
            }
        }
    }
});

it('protects actual audiovisual input format and helper trace arguments', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-audiovisual-input-983721';
    try {
        foreach ([Isan::class => 'B159D8FA01240000K', Visan::class => '000000003A8D0000Z000000006'] as $class => $raw) {
            foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
                expect((new ReflectionMethod($class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
                try {
                    $method === '__construct' ? new $class([$marker]) : $class::$method([$marker]);
                    test()->fail('Audiovisual input must remain a typed string.');
                } catch (TypeError $error) {
                    expect((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
                    expect($frames)->not->toBeEmpty();
                    foreach ($frames as $frame) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
            try {
                $class::parse($raw)->format([$marker]);
                test()->fail('Wrong audiovisual format type must throw.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
                expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        foreach ([['Stdnum\\Global\\Internal\\IsanStructure', 'normalize'], ['Stdnum\\Global\\Internal\\IsanChecksum', 'checkDigit']] as [$class, $method]) {
            try {
                $class::$method([$marker]);
                test()->fail('Wrong helper input must throw.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
                expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
