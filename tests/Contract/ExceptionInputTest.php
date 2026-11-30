<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\DE\InvalidVatException;
use Stdnum\InvalidNumberException;
use Stdnum\Registry\Registry;
use Stdnum\Support\Redact;
use Stdnum\Tests\Contract\InvalidInputs;

/*
 * Exceptions retaining the input preserve the original spelling, bounded by Redact::label.
 *
 * The population is every registered type's throwing entry points — the
 * constructor, parse() and, for a national VAT number, fromNationalNumber() — and
 * each is fed invalid values in the spellings callers actually send: surrounding
 * whitespace, lower case, separators, a country prefix, and the input bound's
 * two sides.
 */

/**
 * One valid value per registered type, each already committed as a synthetic or
 * published illustrative vector in that type's oracle fixture or unit test
 * ({@see InvalidInputs::SAMPLES}, shared with the message and trace tests). The
 * invalid inputs are derived from it; the coverage test below fails when a type
 * is registered without a row there.
 *
 * @return array<class-string, string>
 */
function exceptionInputSamples(): array
{
    return InvalidInputs::SAMPLES;
}

/**
 * Enumerate fixtures before executing the registry loader. The population test
 * compares their classes with the runtime registry and verifies every sample.
 *
 * @return array<string, array{class-string, string}>
 */
function exceptionInputEntryPoints(): array
{
    $rows = [];
    $classes = array_keys(exceptionInputSamples());
    sort($classes, SORT_STRING);
    foreach ($classes as $class) {
        $rows[$class.'::__construct'] = [$class, '__construct'];
        $rows[$class.'::parse'] = [$class, 'parse'];
        if (is_a($class, NationalVatNumber::class, true)) {
            $rows[$class.'::fromNationalNumber'] = [$class, 'fromNationalNumber'];
        }
    }

    return $rows;
}

function exceptionInputNow(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
}

/**
 * Call one entry point with the input, pinning the reference instant where the
 * entry point takes one.
 *
 * @param  class-string  $class
 */
function exceptionInputCall(string $class, string $method, string $input): object
{
    $args = [$input];
    foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
        if ($parameter->getName() === 'now') {
            $args['now'] = exceptionInputNow();
        }
    }

    return match ($method) {
        '__construct' => new $class(...$args),
        'parse' => $class::parse(...$args),
        'fromNationalNumber' => $class::fromNationalNumber(...$args),
    };
}

/**
 * The reason the type gives for a value, or null when it accepts it.
 *
 * @param  class-string  $class
 */
function exceptionInputReason(string $class, string $value): ?string
{
    try {
        exceptionInputCall($class, '__construct', $value);
    } catch (InvalidNumberException $e) {
        return $e->reason instanceof BackedEnum ? (string) $e->reason->value : $e->reason::class;
    }

    return null;
}

/**
 * Canonical invalid values for a type, derived from its sample: one character
 * short, one character long, and every single-character substitution — keeping
 * the first substitution found for each distinct reason, so the inputs reach every
 * stage a one-character edit can reach (checksum, date, component, …), not only
 * the format and length guards.
 *
 * @param  class-string  $class
 * @return list<string>
 */
function exceptionInputInvalidValues(string $class): array
{
    $sample = exceptionInputSamples()[$class];
    $values = [substr($sample, 0, -1), $sample.'7'];
    if (in_array($class, [\Stdnum\AZ\Fin::class, \Stdnum\DE\Wkn::class, \Stdnum\CH\Passport::class], true)) {
        // The FIN, WKN and Swiss passport exclude I; the broad Swiss envelope accepts
        // all ordinary digit/A/Z substitutions used by the generic probes.
        $values[] = substr_replace($sample, 'I', 0, 1);
    }
    if (in_array($class, [\Stdnum\Global\Mic::class, \Stdnum\ME\Passport::class], true)) {
        // These lexical envelopes accept ordinary alphanumeric substitutions;
        // punctuation supplies a format boundary alongside the width probes.
        $values[] = substr_replace($sample, '-', 0, 1);
    }
    if ($class === \Stdnum\CO\Nit::class || $class === \Stdnum\PK\Ntn::class) {
        $values[] = str_repeat('7', 14);
        $values[] = substr_replace($sample, '!', 1, 1);
    }
    if ($class === \Stdnum\NG\Rc::class) {
        // BN identifies a different CAC register. A longer decimal serial only
        // meets another rejecting guard when it crosses the shared input bound.
        $values[] = 'BN'.$sample;
        $values[] = str_repeat('7', InvalidInputs::MAX_LENGTH + 1);
    }
    if ($class === \Stdnum\AD\Nrt::class) {
        // Preserve both register letters so the short digit field reaches the width guard.
        $values[] = substr_replace($sample, '', 1, 1);
    }
    if ($class === \Stdnum\GB\Postcode::class) {
        // Both adjacent widths can still describe a British postcode.
        $values[] = substr($sample, 0, 4);
    }
    if ($class === \Stdnum\HK\Hkid::class) {
        // Dropping only the check character leaves a valid HKID body.
        $values[] = substr($sample, 0, 6);
    }
    if ($class === \Stdnum\Global\Isil::class) {
        // A long unit retains the required prefix and reaches the width guard.
        $values[] = 'FI-'.str_repeat('Q', 20);
        $values[] = 'FI_ABC';
    }
    if ($class === \Stdnum\TN\Mf::class || $class === \Stdnum\BO\Ci::class) {
        // Overlong text also reaches the common input-bound reason.
        $values[] = str_repeat('7', InvalidInputs::MAX_LENGTH + 1);
    }
    if ($class === \Stdnum\PY\Cedula::class) {
        $values[] = '0'; // Police serials start at one.
    }
    if ($class === \Stdnum\Global\Doi::class) {
        // No checksum/length rule: reject malformed prefix and actual controls.
        $values = ['10../182', "10.1000/182\n", 'https://doi.org/10.1000/a%00', str_repeat('a', 129)];
    }

    // Swift accepts lowercase hex. An out-of-alphabet substitution must
    // stay invalid when this exception sweep exercises its lowercase spelling.
    $replacements = $class === \Stdnum\Global\Uetr::class ? '0123456789GZ' : '0123456789AZ';
    $byReason = [];
    for ($i = 0; $i < strlen($sample); $i++) {
        foreach (str_split($replacements) as $replacement) {
            $edited = substr_replace($sample, $replacement, $i, 1);
            $reason = exceptionInputReason($class, $edited);
            if ($reason !== null && ! isset($byReason[$reason])) {
                $byReason[$reason] = $edited;
            }
        }
    }

    return array_values(array_filter(
        array_unique([...$values, ...array_values($byReason)]),
        static fn (string $value): bool => exceptionInputReason($class, $value) !== null,
    ));
}

/**
 * The spellings a caller sends: each invalid value as written, padded with spaces,
 * wrapped in other whitespace, lower-cased, grouped with spaces, dashes or dots,
 * behind the country prefix (national VAT numbers), padded to exactly the input
 * bound, and padded past it.
 *
 * @param  class-string  $class
 * @return list<string>
 */
function exceptionInputSpellings(string $class): array
{
    $prefix = null;
    if (is_a($class, NationalVatNumber::class, true)) {
        $sample = exceptionInputSamples()[$class];
        expect(exceptionInputReason($class, $sample))->toBeNull("The national VAT fixture for {$class} must be valid.");
        $valid = exceptionInputCall($class, '__construct', $sample);
        $prefix = method_exists($valid, 'existenceCountryCode') ? $valid->existenceCountryCode() : null;
    }

    $spellings = [];
    foreach (exceptionInputInvalidValues($class) as $value) {
        $spellings[] = $value;
        $spellings[] = '  '.$value.'  ';
        $spellings[] = "\t".$value."\n";
        $spellings[] = strtolower($value);
        $spellings[] = implode(' ', str_split($value, 3));
        $spellings[] = implode('-', str_split($value, 4));
        $spellings[] = implode('.', str_split($value, 3));
        if (is_string($prefix)) {
            $spellings[] = strtolower($prefix).' '.$value;
        }
        $spellings[] = str_pad($value, 128, ' ', STR_PAD_BOTH);
        $spellings[] = str_repeat(' ', 70).$value.str_repeat(' ', 70);
    }

    return array_values(array_unique($spellings));
}

it('carries the caller\'s own argument as the exception value at every throwing entry point', function (string $class, string $method): void {
    $spellings = exceptionInputSpellings($class);
    expect(count($spellings))->toBeGreaterThanOrEqual(10);

    $wrong = [];
    foreach ($spellings as $input) {
        try {
            exceptionInputCall($class, $method, $input);
            $wrong[] = sprintf('%s accepted %s, which was derived to be invalid', $method, json_encode($input));
        } catch (InvalidNumberException $e) {
            $retained = is_a($class, \Stdnum\Contract\SensitiveIdentifier::class, true) ? '[redacted]' : Redact::label($input);
            if ($e->value !== $retained) {
                $wrong[] = sprintf('%s(%s) carried %s', $method, json_encode($input), json_encode($e->value));
            }
        }
    }

    expect($wrong)->toBe([]);
})->with(exceptionInputEntryPoints());

it('derives the entry points from the registry and has a valid sample for every type', function (): void {
    // A constructor and parse() for every registered type, and fromNationalNumber()
    // for each national VAT number.
    $nationalVat = array_filter(array_column(Registry::all(), 'class'), static fn (string $class): bool => is_a($class, NationalVatNumber::class, true));
    expect(exceptionInputEntryPoints())->toHaveCount(2 * count(Registry::all()) + count($nationalVat));

    $registered = array_column(Registry::all(), 'class');
    sort($registered);
    $sampled = array_keys(exceptionInputSamples());
    sort($sampled);
    expect($sampled)->toBe($registered);

    foreach (exceptionInputSamples() as $class => $sample) {
        expect(exceptionInputReason($class, $sample))->toBeNull();

        // The derived values get past the first guard: every type rejects them for
        // at least two different reasons (most for three to six).
        $reasons = array_map(static fn (string $value): ?string => exceptionInputReason($class, $value), exceptionInputInvalidValues($class));
        expect(count(array_unique($reasons)))->toBeGreaterThanOrEqual(2);
    }
});

it('re-addresses an exception to another input and changes nothing else about it', function (): void {
    $original = InvalidVatException::invalidChecksum('135792461');
    $copy = $original->forInput(' de 135792461 ');

    expect($copy)->toBeInstanceOf(InvalidVatException::class)
        ->and($copy)->not->toBe($original)
        ->and($copy->value)->toBe(' de 135792461 ')
        ->and($copy->reason)->toBe($original->reason)
        ->and($copy->getMessage())->toBe($original->getMessage())
        ->and($copy->getCode())->toBe($original->getCode())
        ->and($copy->getPrevious())->toBe($original->getPrevious())
        ->and($copy->getFile())->toBe($original->getFile())
        ->and($copy->getLine())->toBe($original->getLine())
        ->and($copy->getTrace())->toBe($original->getTrace())
        ->and((string) $copy)->toBe((string) $original);

    // The same input: the same exception, not a second one.
    expect($original->forInput('135792461'))->toBe($original);

    // An over-length input is bounded exactly as the constructor bounds it.
    $giant = str_repeat('7', 1_000_000);
    expect($original->forInput($giant)->value)->toBe(Redact::label($giant))
        ->and(strlen($original->forInput($giant)->value))->toBeLessThan(64);
});

it('keeps the place the input was rejected in the exception an entry point throws', function (): void {
    // The re-addressed exception still reports the factory that rejected the value
    // as its origin, so a stack trace leads to the failed check, not to the
    // relabelling.
    try {
        Stdnum\DE\Vat::parse(' de 135792461 ');
        $thrown = null;
    } catch (InvalidVatException $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(InvalidVatException::class)
        ->and($thrown?->value)->toBe(' de 135792461 ')
        ->and($thrown?->getMessage())->toBe('German VAT has an invalid ISO 7064 Mod 11,10 check digit.')
        ->and($thrown?->getTrace()[0]['function'] ?? null)->toBe('invalidChecksum')
        ->and($thrown?->getTrace()[0]['class'] ?? null)->toBe(InvalidVatException::class);
});
