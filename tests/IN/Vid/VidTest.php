<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\IN\Vid;

it('checks the final Verhoeff digit across all ten initial digits', function (): void {
    // Synthetic controls from independent dihedral-group arithmetic for UIDAI Circular 1/2018 §5(b).
    // Build inputs inside the test so data providers and failure reports never display a VID.
    foreach ([8, 4, 0, 7, 5, 3, 1, 2, 6, 9] as $prefix => $control) {
        $value = $prefix.str_repeat('1357902', 2).$control;
        expect(Vid::check(value: $value) === null)->toBeTrue();

        for ($position = 0; $position < 16; $position++) {
            $changed = $value;
            $changed[$position] = (string) (((int) $changed[$position] + 1) % 10);
            expect(Vid::check($changed) === Reason::InvalidChecksum)->toBeTrue();
        }
    }
});

it('checks palindromes by the same arithmetic as other inputs', function (): void {
    $half = '23456003';
    expect(Vid::check($half.strrev($half)) === null)->toBeTrue();
    $half = '23456000';
    expect(Vid::check($half.strrev($half)) === Reason::InvalidChecksum)->toBeTrue();
});

it('requires exactly sixteen bytes before inspecting digits', function (): void {
    $value = '0'.str_repeat('1357902', 2).'8';
    foreach (['', substr($value, 1), $value.'0', str_repeat('9', 129), ' '.$value, $value."\n",
        implode(' ', str_split($value, 4)), implode('-', str_split($value, 4)),
        str_repeat('１', 16), str_repeat('١', 16)] as $malformed) {
        expect(Vid::check($malformed) === Reason::InvalidLength)->toBeTrue();
    }
});

it('rejects non-ASCII digits and malformed bytes without normalization', function (): void {
    foreach (['O', ' ', '-', '.', "\0", "\xff", "\n", "\t", '１', '١'] as $invalid) {
        $value = $invalid.str_repeat('3', 16 - strlen($invalid));
        expect(Vid::check($value) === Reason::InvalidFormat)->toBeTrue();
    }
});

it('exposes a stateless reason probe and emits no diagnostics for valid or malformed strings', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    try {
        $class = new ReflectionClass(Vid::class);
        $check = $class->getMethod('check');
        expect($class->isInstantiable())->toBeFalse()
            ->and(array_column($class->getMethods(ReflectionMethod::IS_PUBLIC), 'name'))->toBe(['check'])
            ->and($check->isStatic())->toBeTrue();

        ob_start();
        try {
            $value = '0'.str_repeat('1357902', 2).'8';
            $valid = Vid::check($value);
            $checksum = Vid::check(substr_replace($value, '9', -1));
            $malformed = Vid::check(substr_replace($value, 'X', -1));
        } finally {
            $quiet = ob_get_clean() === '';
        }
        expect($quiet)->toBeTrue()->and($valid === null)->toBeTrue()
            ->and($checksum === Reason::InvalidChecksum)->toBeTrue()
            ->and($malformed === Reason::InvalidFormat)->toBeTrue()
            ->and($class->getProperties() === [])->toBeTrue()
            ->and($check->getStaticVariables() === [])->toBeTrue();
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});

it('redacts the input argument even in a PHP type error with trace arguments enabled', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    try {
        $value = '0'.str_repeat('1357902', 2).'8';
        try {
            Vid::check([$value]);
        } catch (TypeError $error) {
            $frame = $error->getTrace()[0];
            expect($frame['class'] === Vid::class && $frame['function'] === 'check')->toBeTrue()
                ->and(($frame['args'][0] ?? null) instanceof SensitiveParameterValue)->toBeTrue();
            foreach ([(string) $error, $error->getTraceAsString(), print_r($error, true),
                var_export($error, true), json_encode($error, JSON_THROW_ON_ERROR)] as $diagnostic) {
                expect(str_contains($diagnostic, $value))->toBeFalse();
            }

            return;
        }
        throw new RuntimeException('Expected a type error for an array argument.');
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});
