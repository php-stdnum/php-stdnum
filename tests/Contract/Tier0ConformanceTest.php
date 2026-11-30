<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Registry\Registry;

/**
 * Every registered type exposes the core validation and representation methods.
 * Static entry points accept type-specific options, so their signatures vary.
 *
 * Tier-0 static entry points: parse, tryParse, isValid, check.
 * Tier-0 instance methods: value, compact, format.
 */
$staticEntryPoints = ['parse', 'tryParse', 'isValid', 'check'];
$instanceMethods = ['value', 'compact', 'format'];

it('every registered type exposes the Tier-0 static entry points', function () use ($staticEntryPoints): void {
    Registry::flush();

    $missing = [];
    foreach (Registry::all() as $entry) {
        $class = $entry['class'];
        foreach ($staticEntryPoints as $method) {
            if (! method_exists($class, $method)) {
                $missing[] = "{$class}::{$method}()";

                continue;
            }
            $ref = new ReflectionMethod($class, $method);
            if (! $ref->isStatic() || ! $ref->isPublic()) {
                $missing[] = "{$class}::{$method}() (not public static)";
            }
        }
    }

    expect($missing)->toBe([], 'Tier-0 static methods missing: '.implode(', ', $missing));
})->skip(fn (): bool => Registry::all() === [], 'no number types registered');

it('every registered type exposes the Tier-0 instance methods', function () use ($instanceMethods): void {
    Registry::flush();

    $missing = [];
    foreach (Registry::all() as $entry) {
        $class = $entry['class'];
        foreach ($instanceMethods as $method) {
            if (! method_exists($class, $method)) {
                $missing[] = "{$class}::{$method}()";

                continue;
            }
            $ref = new ReflectionMethod($class, $method);
            if ($ref->isStatic() || ! $ref->isPublic()) {
                $missing[] = "{$class}::{$method}() (not a public instance method)";
            }
        }
    }

    expect($missing)->toBe([], 'Tier-0 instance methods missing: '.implode(', ', $missing));
})->skip(fn (): bool => Registry::all() === [], 'no number types registered');

it('every Fakeable type re-ingests its own non-masking format() output', function (): void {
    // Family invariant: a value a type presents must parse back to the same value.
    // Reflect each type's Format enum and round-trip every case except masking ones
    // (which are intentionally lossy — identified by the `*` they emit). This is
    // the check that caught RO\Cnp and PL\Pesel rejecting their own
    // format(Separated) output while every other type round-trips (Personal numerical code (CNP)).
    Registry::flush();

    // Invocation goes through reflection so the generic driver needs no shared
    // super-interface: fake() takes per-type named options, format() a per-type
    // enum. The Tier-0 Stringable surface (== the raw value) is the round-trip
    // yardstick.
    $failures = [];
    foreach (Registry::all() as $entry) {
        $class = $entry['class'];
        if (! is_subclass_of($class, Fakeable::class)) {
            continue;
        }

        $sample = (new ReflectionMethod($class, 'fake'))->invokeArgs(null, ['seed' => 24680]);
        if (! $sample instanceof Stringable) {
            $failures[] = "{$class}::fake() did not return a Stringable value";

            continue;
        }
        $canonical = (string) $sample;

        $formatMethod = new ReflectionMethod($class, 'format');
        $enumType = $formatMethod->getParameters()[0]->getType() ?? null;
        $enumName = $enumType instanceof ReflectionNamedType ? $enumType->getName() : '';
        if (! enum_exists($enumName)) {
            $failures[] = "{$class}::format() has no reflectable Format enum";

            continue;
        }

        foreach ($enumName::cases() as $case) {
            $formatted = $formatMethod->invoke($sample, $case);
            if (! is_string($formatted)) {
                $failures[] = "{$class}::format({$case->name}) did not return a string";

                continue;
            }
            if (str_contains($formatted, '*')) {
                continue; // masking presentation — lossy by design, not expected to round-trip
            }
            $reparsed = (new ReflectionMethod($class, 'tryParse'))->invoke(null, $formatted);
            $roundTripped = $reparsed instanceof Stringable ? (string) $reparsed : null;
            if ($roundTripped !== $canonical) {
                $failures[] = sprintf(
                    '%s::format(%s)="%s" did not round-trip (got %s)',
                    $class,
                    $case->name,
                    $formatted,
                    $roundTripped ?? 'null',
                );
            }
        }
    }

    expect($failures)->toBe([], 'format→parse round-trip failures: '.implode('; ', $failures));
})->skip(fn (): bool => Registry::all() === [], 'no number types registered');

it('CNP check() returns null for a valid value and an InvalidReason for an invalid one', function (): void {
    // The Tier-0 non-throwing probe: null = valid, else an InvalidReason. This is
    // the method once missing on the flagship type. (The per-type suite
    // asserts the specific reasons.)
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Stdnum\RO\Cnp\Cnp::check('1850314011238', now: $now))->toBeNull()
        ->and(Stdnum\RO\Cnp\Cnp::check('not-a-cnp'))->toBeInstanceOf(Stdnum\Contract\InvalidReason::class)
        ->and(Stdnum\RO\Cnp\Cnp::check('1850314011233', now: $now))->toBe(Stdnum\RO\Cnp\Enum\InvalidCnpReason::InvalidChecksum);
});
