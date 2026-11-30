<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Support\InputBound;
use Stdnum\Tests\Contract\InvalidInputs;

/*
 * The length bound. Every public string entry point — each registered type's
 * constructor, and fromNationalNumber() for the national VAT types — must refuse
 * an over-length input through the ONE shared bound ({@see InputBound}) before it
 * derives any copy of it: without that, a 10 MB input became ~15 MB of derived
 * copies before rejection. The population is derived from the registry,
 * so a new type cannot slip in unbounded.
 */

/**
 * Every registered type's public string entry points, from the registry — the
 * constructor, and fromNationalNumber() for the VAT types.
 *
 * @param  list<class-string>|null  $classes
 * @return list<array{class:class-string,method:string}>
 */
function inputBoundEntryPoints(?array $classes = null): array
{
    $out = [];
    foreach ($classes ?? array_column(Registry::all(), 'class') as $class) {
        $out[] = ['class' => $class, 'method' => '__construct'];
        if (is_a($class, NationalVatNumber::class, true)) {
            $out[] = ['class' => $class, 'method' => 'fromNationalNumber'];
        }
    }

    return $out;
}

it('refuses an over-length input at every registered entry point without copying it', function (string $class, string $method): void {
    // Peak memory, not source order: a 10 MB input must cost (almost) nothing to
    // refuse. Normalising before the bound — one strtoupper(), one separator strip —
    // allocates a copy of the input, 10 MB here, far above the budget. The input
    // mixes lower-case letters, spaces and dashes so that every normaliser has
    // something to change: PHP returns an unchanged string without copying it, so
    // an all-digit input would pass even with the bound removed.
    $call = $method === '__construct'
        ? static fn (string $value): bool => $class::isValid($value)
        : static function (string $value) use ($class): void {
            try {
                $class::fromNationalNumber($value);
            } catch (Throwable) {
            }
        };

    $call('123');   // warm up autoloading outside the measurement

    $input = str_repeat('a 7-', 2_500_000);
    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    $call($input);
    $delta = memory_get_peak_usage() - $before;

    expect($delta)->toBeLessThan(1_048_576, sprintf('%s::%s copied a 10 MB input (%d bytes of peak growth)', $class, $method, $delta));
})->with(function (): array {
    $cases = [];
    foreach (inputBoundEntryPoints(InvalidInputs::sampledClasses()) as $entryPoint) {
        $cases[$entryPoint['class'].'::'.$entryPoint['method']] = [$entryPoint['class'], $entryPoint['method']];
    }

    return $cases;
});

it('derives the entry points from the registry, constructors and national VAT numbers alike', function (): void {
    $entryPoints = inputBoundEntryPoints();
    $constructors = array_filter($entryPoints, static fn (array $e): bool => $e['method'] === '__construct');

    expect(count($constructors))->toBe(count(Registry::all()))
        ->and(count($entryPoints))->toBeGreaterThan(count($constructors));
});

it('the shared bound is one constant, generous, and reached by detection too', function (): void {
    // One value, one place — the Detector and every constructor read THIS constant.
    expect(InputBound::MAX_INPUT_LENGTH)->toBe(128)
        // ~6x the widest real accepted input (21 chars, an FR NIR with separators).
        ->and(InputBound::exceeds(str_repeat('9', 128)))->toBeFalse()
        ->and(InputBound::exceeds(str_repeat('9', 129)))->toBeTrue();
});

it('judges an input of exactly MAX_INPUT_LENGTH characters on its merits', function (): void {
    // The bound refuses only what exceeds it: 118 spaces and a valid ten-digit
    // IČ DPH make exactly 128 characters, which are normalised and validated.
    expect(\Stdnum\SK\Vat::check(str_repeat(' ', 118).'1122334455'))->toBeNull();
});

it('an over-length input is refused as a RESOURCE outcome, never a crash and never a verdict', function (string $class): void {
    // Crossing the scalar input budget returns the resource-specific reason.
    $giant = str_repeat('9', 5000);

    $reason = $class::check($giant);
    expect($reason)->toBe(InputRejection::TooLarge)
        ->and($reason)->not->toBeInstanceOf(GenericInvalidReason::class);

    // ...and the boundary stays TOTAL: refusing to answer must not surface as an
    // uncaught exception in a consumer validating untrusted input.
    expect($class::isValid($giant))->toBeFalse();
    expect($class::tryParse($giant))->toBeNull();
})->with(InvalidInputs::sampledClasses());

it('detect() short-circuits an over-length input to an empty result', function (): void {
    expect(Stdnum::detect(str_repeat('9', 5000), Scope::everything())->all())->toBe([]);
});
