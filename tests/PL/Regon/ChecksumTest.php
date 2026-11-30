<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PL\Internal\RegonChecksum;

require_once __DIR__.'/Assertions.php';

it('computes independent GUS controls only from the eight and thirteen digit body domains', function (): void {
    regonSuccess(function (): void {
        $fixture = regonFixture();
        foreach (array_merge($fixture['controls9'], $fixture['controls14']) as $row) {
            expect(RegonChecksum::digit($row['body']))->toBe($row['control']);
        }
    });
});

it('refuses a fourteen digit REGON body before applying either control equation', function (): void {
    $body = '12345678512347';
    $error = null;
    try {
        RegonChecksum::digit($body);
    } catch (Throwable $caught) {
        $error = $caught;
    }
    expect($error)->toBeInstanceOf(InvalidArgumentException::class)
        ->and($error->getMessage())->not->toContain($body);
});

it('refuses nondigits in a thirteen character REGON body with a value free contract error', function (): void {
    $body = '12345678A1234';
    $error = null;
    try {
        RegonChecksum::digit($body);
    } catch (Throwable $caught) {
        $error = $caught;
    }
    expect($error)->toBeInstanceOf(InvalidArgumentException::class)
        ->and($error->getMessage())->not->toContain($body);
});

it('protects internal REGON body arguments on native TypeError traces', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-regon-body-219837';
    try {
        $parameter = (new ReflectionMethod(RegonChecksum::class, 'digit'))->getParameters()[0];
        expect((string) $parameter->getType())->toBe('string')
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        try {
            RegonChecksum::digit([$marker]);
            test()->fail('The internal REGON body contract requires a string.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === RegonChecksum::class));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});

it('refuses every unsupported REGON helper body width without padding or truncation', function (): void {
    regonSuccess(function (): void {
        foreach (array_unique([14, ...range(0, 32), 128, 129]) as $width) {
            if (in_array($width, [8, 13], true)) {
                continue;
            }
            $error = null;
            try {
                RegonChecksum::digit(str_repeat('0', $width));
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidArgumentException::class);
        }
    });
});

it('requires ASCII digits at every supported REGON helper body position', function (): void {
    regonSuccess(function (): void {
        foreach (['12345678', '1234567851234'] as $validBody) {
            for ($position = 0; $position < strlen($validBody); $position++) {
                foreach (['A', 'a', '.', '-', '/', '+', ' ', "\t", "\n", "\r", "\0", "\x01", "\x7F", '١', '１', "\u{00A0}", "\u{200B}"] as $character) {
                    $body = substr_replace($validBody, $character, $position, 1);
                    $error = null;
                    try {
                        RegonChecksum::digit($body);
                    } catch (Throwable $caught) {
                        $error = $caught;
                    }
                    expect($error)->toBeInstanceOf(InvalidArgumentException::class);
                }
            }
        }
    });
});
