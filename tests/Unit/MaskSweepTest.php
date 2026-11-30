<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Registry\Registry;
use Stdnum\Support\Mask;
use Stdnum\Tests\Contract\InvalidInputs;

/*
 * The standing sweep for the masking class (Privacy and disclosure).
 *
 * `RO\Vat::parse('19')->format(Masked)` returned `19`: the whole value, no
 * asterisks, because the expression clamped its star count with `max(0, strlen −
 * 2)` and the Romanian CIF is 2–10 digits. One instance of a shape 51 of the
 * library's 55 masks shared — a fixed reveal width against a value whose length the
 * formatter never checks — each safe only by an invariant nothing stated.
 *
 * The subjects are derived from the REGISTRY, so a type added later is swept
 * without anyone remembering to add it. That is the property the `\Vat` substring
 * selector lacked when it silently excluded `IT\PartitaIva` from the live gate for
 * two waves of repairs.
 */

/**
 * Every registered Formattable whose format enum has a `Masked` case.
 *
 * @param  list<class-string>|null  $classes
 */
function maskableTypes(?array $classes = null): array
{
    $out = [];
    foreach ($classes ?? array_column(Registry::all(), 'class') as $class) {
        if (! is_a($class, Formattable::class, true)) {
            continue;
        }
        $enum = maskSweepFormatEnum($class);
        if ($enum === null || ! defined($enum.'::Masked')) {
            continue;
        }
        $out[$class] = constant($enum.'::Masked');
    }

    return $out;
}

/**
 * The enum a Formattable's format() takes, or null when reflection cannot name one
 * (no parameter, a union, or a type that is not an enum).
 *
 * @param  class-string  $class
 */
function maskSweepFormatEnum(string $class): ?string
{
    $type = ((new ReflectionMethod($class, 'format'))->getParameters()[0] ?? null)?->getType();
    $enum = $type instanceof ReflectionNamedType ? $type->getName() : null;

    return $enum !== null && enum_exists($enum) ? $enum : null;
}

/**
 * The shortest value each type accepts, found by construction rather than taken
 * from a hand-written list: all-digit strings at each length, plus a single
 * trailing letter, until one parses.
 */
function shortestAcceptedValues(): array
{
    static $found = null;
    if ($found !== null) {
        return $found;
    }

    $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
    $found = [];
    foreach (maskableTypes() as $class => $masked) {
        $wantsNow = false;
        foreach ((new ReflectionMethod($class, 'tryParse'))->getParameters() as $p) {
            if ($p->getName() === 'now') {
                $wantsNow = true;
            }
        }
        for ($len = 1; $len <= 4 && ! isset($found[$class]); $len++) {
            for ($i = 0; $i < 10 ** $len && $i < 2000; $i++) {
                $v = str_pad((string) $i, $len, '0', STR_PAD_LEFT);
                try {
                    $o = $wantsNow ? $class::tryParse($v, now: $now) : $class::tryParse($v);
                } catch (Throwable) {
                    $o = null;
                }
                if ($o !== null) {
                    $found[$class] = $o;
                    break;
                }
            }
        }
    }

    return $found;
}

it('never lets a Masked format return the value, for any value any type accepts', function (string $class, object $masked): void {
    // The class assertion, over every value in the type's own committed corpus plus
    // the shortest value it accepts at all. A mask that equals its input is not a
    // mask (Privacy and disclosure), and neither is one with no mask character in it.
    $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
    $wantsNow = false;
    foreach ((new ReflectionMethod($class, 'tryParse'))->getParameters() as $p) {
        if ($p->getName() === 'now') {
            $wantsNow = true;
        }
    }

    // The type's own committed vectors. Paths follow tests/<ISO>/<Type>/... with the
    // `Foo\Foo` namespace convention collapsed, plus the flat tests/<ISO>/<Type>Test.php
    // form; both are tried rather than assumed, and a type with neither still gets
    // its constructed shortest value below.
    $parts = explode('\\', substr($class, 7));
    if (count($parts) >= 2 && end($parts) === $parts[count($parts) - 2]) {
        array_pop($parts);
    }
    $base = dirname(__DIR__).'/'.implode('/', $parts);
    // Shared-family test directories need not follow one directory per class.
    // The mandatory source-authored exception sample also reaches this sweep.
    $candidates = [InvalidInputs::SAMPLES[$class] ?? ''];
    $files = array_unique([$base.'/TestVectors.php', $base.'Test.php', dirname($base).'/TestVectors.php', ...(glob($base.'/*Test.php') ?: [])]);
    foreach ($files as $file) {
        if (! is_file($file)) {
            continue;
        }
        foreach (token_get_all((string) file_get_contents($file)) as $tok) {
            if (is_array($tok) && $tok[0] === T_CONSTANT_ENCAPSED_STRING) {
                $candidates[] = substr($tok[1], 1, -1);
            }
        }
    }
    $shortest = shortestAcceptedValues()[$class] ?? null;
    if ($shortest !== null) {
        $candidates[] = $shortest->value();
    }

    $leaks = [];
    $checked = 0;
    foreach (array_unique($candidates) as $v) {
        try {
            $o = $wantsNow ? $class::tryParse($v, now: $now) : $class::tryParse($v);
        } catch (Throwable) {
            continue;
        }
        if ($o === null) {
            continue;
        }
        $checked++;
        $out = $o->format($masked);
        if ($out === $o->value()) {
            $leaks[] = "{$v} => {$out} (returned unchanged)";
        } elseif (! str_contains($out, Mask::MASK_CHARACTER)) {
            $leaks[] = "{$v} => {$out} (no mask character)";
        }
    }

    expect($checked)->toBeGreaterThan(0, "No value of {$class} could be parsed — the sweep corpus is stale.");
    expect($leaks)->toBe([], "{$class} masked output leaks:\n  ".implode("\n  ", $leaks));
})->with(function (): Generator {
    foreach (maskableTypes(InvalidInputs::sampledClasses()) as $class => $masked) {
        yield $class => [$class, $masked];
    }
});

it('can name the format enum of every registered Formattable', function (): void {
    // maskableTypes() drops a type whose format() it cannot read, and a dropped type
    // is one this sweep cannot SEE, not one with nothing to mask: the population
    // above just got smaller and stayed green. This makes that drop a failure.
    $unreadable = [];
    foreach (Registry::all() as $entry) {
        if (is_a($entry['class'], Formattable::class, true) && maskSweepFormatEnum($entry['class']) === null) {
            $unreadable[] = $entry['class'];
        }
    }

    expect($unreadable)->toBe([], "format() takes no reflectable Format enum, so the mask sweep cannot see:\n  ".implode("\n  ", $unreadable));
});

it('redacts entirely rather than revealing, when the value is too short to mask', function (): void {
    // Privacy and disclosure's decision, pinned directly on the primitive so the rule is testable
    // apart from any one type's use of it.
    expect(Mask::revealTrailing('19', 2))->toBe('**')          // the RO\Vat witness
        ->and(Mask::revealTrailing('190', 2))->toBe('*90')
        ->and(Mask::revealTrailing('1', 1))->toBe('*')
        ->and(Mask::window('12345', 0, 6))->toBe('*****')      // window wider than the value
        ->and(Mask::window('1234567890', 0, 0))->toBe('**********')
        // ...and the same-length guarantee the separator-reinserting types rely on.
        ->and(strlen(Mask::window('1234567890', 1, 7)))->toBe(10)
        ->and(Mask::window('1234567890', 1, 7))->toBe('1*******90');
});

it('clamps either end of a mask window to the available characters', function (): void {
    expect(Mask::window('ABCD', -1, 1))->toBe('*BCD')
        ->and(Mask::window('ABCD', 2, 8))->toBe('AB**')
        ->and(Mask::revealTrailing('ABCD', 0))->toBe('****');
});
