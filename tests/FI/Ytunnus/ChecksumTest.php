<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FI\Internal\YtunnusChecksum;
use Stdnum\Tests\FI\Ytunnus\TestVectors;

it('returns independently qualified Finnish controls only for the seven ASCII body domain', function (): void {
    try {
        foreach (TestVectors::native() as $row) {
            // Vero section1.1 covers the seven-digit body, not an entire ID.
            // Remainder1 has no decimal control; every other body has one.
            $control = YtunnusChecksum::digit($row['body']);
            expect($control)->toBe($row['controls'][0] ?? null);
            if ($control !== null) {
                expect(TestVectors::hasControl($row['body'].$control))->toBeTrue();
            }
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish checksum exception: '.$error::class);
    }
});

it('refuses an entire Business ID or a nonnumeric seven character body before calculation', function (string $body): void {
    try {
        YtunnusChecksum::digit($body);
        test()->fail('Finnish checksum requires exactly seven ASCII body digits.');
    } catch (InvalidArgumentException $error) {
        expect($error->getMessage())->not->toContain($body);
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish checksum exception: '.$error::class);
    }
})->with([
    'eight digits include the control position' => '12345671',
    'seven characters contain a nondigit' => '123456X',
]);

it('refuses every invalid Finnish checksum body width without truncating or padding', function (): void {
    // Start with an overlong numeric body, which needs no out-of-range read
    // even in the broken implementation. Every shorter boundary follows it.
    $widths = [8, ...range(0, 6), ...range(9, 128), 129, 1024];
    foreach ($widths as $width) {
        $body = str_repeat('0', $width);
        try {
            YtunnusChecksum::digit($body);
            test()->fail('Finnish checksum must refuse a body outside seven positions.');
        } catch (InvalidArgumentException $error) {
            expect($error->getMessage())->not->toBeEmpty();
            if ($body !== '') {
                expect($error->getMessage())->not->toContain($body);
            }
        } catch (Throwable $error) {
            if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
                throw $error;
            }
            test()->fail('Unexpected Finnish checksum exception: '.$error::class);
        }
    }
});

it('refuses nondecimal characters controls and Unicode at every Finnish checksum body position', function (): void {
    foreach (range(0, 6) as $position) {
        foreach (['X', '-', '+', '.', '/', ' ', "\t", "\n", "\r", "\v", "\f", "\0", "\x01", "\x7F", 'é', '١', '１', "\u{00A0}", "\u{200B}"] as $character) {
            $body = substr_replace('1234567', $character, $position, 1);
            try {
                YtunnusChecksum::digit($body);
                test()->fail('Finnish checksum requires seven ASCII decimal body positions.');
            } catch (InvalidArgumentException $error) {
                expect($error->getMessage())->not->toContain($body);
            } catch (Throwable $error) {
                if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
                    throw $error;
                }
                test()->fail('Unexpected Finnish checksum exception: '.$error::class);
            }
        }
    }
});

it('protects the Finnish checksum body in actual mistyped argument frames', function (): void {
    $parameter = (new ReflectionMethod(YtunnusChecksum::class, 'digit'))->getParameters()[0];
    expect((string) $parameter->getType())->toBe('string')
        ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $old = ini_set('zend.exception_ignore_args', '0');
    $marker = 'private-ytunnus-checksum-192837';
    try {
        try {
            YtunnusChecksum::digit([$marker]);
            test()->fail('Finnish checksum must enforce its string argument type.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === YtunnusChecksum::class));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});
