<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\InvalidNumberException;
use Stdnum\Registry\Registry;
use Stdnum\Support\InputBound;
use Stdnum\Support\Redact;
use Stdnum\Tests\Contract\InvalidInputs;

/*
 * An exception message names the type and failure reason. Callers may log it
 * without logging the identifier held in the separate value property.
 *
 * The population is the registry's: every throwing entry point of every registered
 * type (the constructor, parse() and, for a national VAT number,
 * fromNationalNumber()), fed the representative invalid inputs of
 * {@see InvalidInputs}. Two properties are checked on every exception thrown:
 *
 *  - the message gives no part of the input away — not as written, not compacted
 *    or re-cased, not as a head or tail, not as a run of its digits;
 *  - every exception thrown from one place in the code carries one message, whatever
 *    the input: a message that depended on the input in any way, even on a part too
 *    short to search for (a country prefix, a county code), would differ between
 *    two inputs rejected at the same place.
 *
 * The value property follows the type's input-retention policy.
 */

function exceptionMessageNow(): DateTimeImmutable
{
    return new DateTimeImmutable(InvalidInputs::NOW, new DateTimeZone('UTC'));
}

/**
 * Call one entry point with the input, pinning the reference instant where the
 * entry point takes one. Returns the exception it throws, or null when it accepts.
 *
 * @param  class-string  $class
 */
function exceptionMessageThrow(string $class, string $method, string $input): ?InvalidNumberException
{
    $args = [$input];
    foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
        if ($parameter->getName() === 'now') {
            $args['now'] = exceptionMessageNow();
        }
    }

    try {
        match ($method) {
            '__construct' => new $class(...$args),
            'parse' => $class::parse(...$args),
            'fromNationalNumber' => $class::fromNationalNumber(...$args),
        };
    } catch (InvalidNumberException $e) {
        return $e;
    }

    return null;
}

/** Where an exception was made: the factory, and the line of the code that called it. */
function exceptionMessageOrigin(InvalidNumberException $e): string
{
    $frame = $e->getTrace()[0] ?? [];

    return sprintf(
        '%s %s::%s@%s:%d %s',
        $e::class,
        $frame['class'] ?? '-',
        $frame['function'] ?? '-',
        basename($frame['file'] ?? '-'),
        $frame['line'] ?? 0,
        $e->reason instanceof BackedEnum ? (string) $e->reason->value : $e->reason::class,
    );
}

/** @return array<string, array{class-string, string}> */
function exceptionMessageEntryPoints(): array
{
    $rows = [];
    foreach (InvalidInputs::throwingEntryPoints(InvalidInputs::sampledClasses()) as [$class, $method]) {
        $rows[$class.'::'.$method] = [$class, $method];
    }

    return $rows;
}

/** @return list<string> Independent punctuation probes also reach lexical-only types. */
function exceptionMessageInputs(string $class): array
{
    $inputs = InvalidInputs::for($class);
    $sample = InvalidInputs::SAMPLES[$class];
    for ($position = 0; $position < strlen($sample); $position++) {
        foreach (['#', '@', '/', '.'] as $character) {
            $inputs[] = substr_replace($sample, $character, $position, 1);
        }
    }

    if (strlen($sample) <= 6) {
        // Short fields also need enough distinct positions and alphabets to probe disclosure.
        foreach (range('A', 'Z') as $letter) {
            for ($position = 0; $position < strlen($sample); $position++) {
                $inputs[] = substr_replace($sample, $letter, $position, 1);
            }
        }
    }

    return array_values(array_unique($inputs));
}

it('keeps every part of the input out of the message and carries it in the value property', function (string $class, string $method): void {
    $thrown = 0;
    $leaks = [];
    foreach (exceptionMessageInputs($class) as $input) {
        $e = exceptionMessageThrow($class, $method, $input);
        if ($e === null) {
            continue;
        }
        $thrown++;
        $part = InvalidInputs::leak($e->getMessage(), $input);
        if ($part !== null) {
            $leaks[] = sprintf('%s(%s): the message contains %s', $method, json_encode($input), json_encode($part));
        }
        $retained = is_a($class, \Stdnum\Contract\SensitiveIdentifier::class, true) ? '[redacted]' : Redact::label($input);
        if ($e->value !== $retained) {
            $leaks[] = sprintf('%s(%s): $value is %s', $method, json_encode($input), json_encode($e->value));
        }
    }

    // Keep a substantial rejected population, including lexical types whose
    // alphanumeric substitutions remain valid. Punctuation supplies independent probes.
    expect($thrown)->toBeGreaterThanOrEqual(25)
        ->and($leaks)->toBe([]);
})->with(exceptionMessageEntryPoints());

it('gives one message per place an exception is made, whatever the input', function (string $class, string $method): void {
    $messages = [];
    $inputs = [];
    foreach (exceptionMessageInputs($class) as $input) {
        $e = exceptionMessageThrow($class, $method, $input);
        if ($e === null) {
            continue;
        }
        $origin = exceptionMessageOrigin($e);
        $messages[$origin][$e->getMessage()] = true;
        $inputs[$origin][$input] = true;
    }

    $varying = [];
    $shared = 0;
    foreach ($messages as $origin => $distinct) {
        if (count($inputs[$origin]) > 1) {
            $shared++;
        }
        if (count($distinct) > 1) {
            $varying[] = sprintf('%s: %d inputs, %d messages', $origin, count($inputs[$origin]), count($distinct));
        }
    }

    // Non-vacuous: at least one place rejects more than one of the inputs.
    expect($shared)->toBeGreaterThanOrEqual(1)
        ->and($varying)->toBe([]);
})->with(exceptionMessageEntryPoints());

it('gives the same message to two inputs rejected for the same reason at the same character', function (string $class): void {
    // From the end of the sample, the first position at which two substitutions are
    // both rejected for one reason: for nearly every type, two wrong check characters.
    $sample = InvalidInputs::SAMPLES[$class];
    $pair = null;
    for ($i = strlen($sample) - 1; $i >= 0 && $pair === null; $i--) {
        $byReason = [];
        // Lexical types can accept every alphanumeric substitution; include
        // punctuation without inventing restricted series or check characters.
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ#@';
        foreach (str_split($alphabet) as $c) {
            if ($c === $sample[$i]) {
                continue;
            }
            $input = substr_replace($sample, $c, $i, 1);
            $e = exceptionMessageThrow($class, 'parse', $input);
            if ($e === null) {
                continue;
            }
            $key = exceptionMessageOrigin($e);
            if (isset($byReason[$key])) {
                $pair = [$byReason[$key], [$input, $e]];
                break;
            }
            $byReason[$key] = [$input, $e];
        }
    }

    expect($pair)->not->toBeNull();
    [[$a, $ea], [$b, $eb]] = $pair;
    expect($ea->reason)->toBe($eb->reason)
        ->and($ea->getMessage())->toBe($eb->getMessage())
        ->and($ea->value)->toBe(is_a($class, \Stdnum\Contract\SensitiveIdentifier::class, true) ? '[redacted]' : $a)
        ->and($eb->value)->toBe(is_a($class, \Stdnum\Contract\SensitiveIdentifier::class, true) ? '[redacted]' : $b);
})->with(array_keys(InvalidInputs::SAMPLES));

it('keeps an over-length input out of the message and carries its preview in the value property', function (string $class, string $method): void {
    $input = '7319482650'.str_repeat('4', InputBound::MAX_INPUT_LENGTH).'5501826947';
    $e = exceptionMessageThrow($class, $method, $input);

    expect($e)->toBeInstanceOf(InvalidNumberException::class)
        ->and(InvalidInputs::leak((string) $e?->getMessage(), $input))->toBeNull()
        ->and($e?->getMessage())->not->toContain((string) strlen($input))
        ->and($e?->value)->toBe(is_a($class, \Stdnum\Contract\SensitiveIdentifier::class, true) ? '[redacted]' : Redact::label($input))
        ->and($e?->value)->toBe(is_a($class, \Stdnum\Contract\SensitiveIdentifier::class, true) ? '[redacted]' : '73194826…01826947 (len 148)');
})->with(exceptionMessageEntryPoints());

it('covers every registered type and every throwing entry point', function (): void {
    // A constructor and parse() for every registered type, and fromNationalNumber()
    // for each national VAT number.
    $nationalVat = array_filter(array_column(Registry::all(), 'class'), static fn (string $class): bool => is_a($class, \Stdnum\Contract\NationalVatNumber::class, true));
    expect(exceptionMessageEntryPoints())->toHaveCount(2 * count(Registry::all()) + count($nationalVat));

    $registered = array_column(Registry::all(), 'class');
    sort($registered);
    $sampled = array_keys(InvalidInputs::SAMPLES);
    sort($sampled);
    expect($sampled)->toBe($registered);

    $sizes = array_map(static fn (string $class): int => count(exceptionMessageInputs($class)), $registered);
    expect(min($sizes))->toBeGreaterThanOrEqual(100)
        ->and(array_sum($sizes))->toBeGreaterThanOrEqual(7900);
});

it('finds the input in a message that names it, so the checks above can fail', function (): void {
    // The detector proven on the old message forms before it is trusted to pass the
    // new ones: as written, re-spaced and re-cased, as the over-length preview, and as
    // date digits re-spaced. A part that is re-derived rather than copied (a decoded
    // date in another order) is the second test's to catch: two inputs rejected at one
    // place would get two messages.
    expect(InvalidInputs::leak('CNP "1850327414665" has an invalid checksum.', '1850327414665'))->toBe('1850327414665')
        ->and(InvalidInputs::leak('German VAT "135792461" has an invalid check digit.', ' de 135 792 461 '))->toBe('135792461')
        ->and(InvalidInputs::leak('Input "73194826…01826947 (len 148)" is too long.', '7319482650'.str_repeat('4', 128).'5501826947'))->toBe('73194826')
        ->and(InvalidInputs::leak('YYMMDD 91-04-08 does not form a date', '9104081234567'))->toBe('91040')
        ->and(InvalidInputs::leak('CNP has an invalid checksum.', '1850327414665'))->toBeNull()
        ->and(InvalidInputs::leak('Input is longer than the 128-byte limit this library will inspect.', '7319482650'.str_repeat('4', 128).'5501826947'))->toBeNull();
});
