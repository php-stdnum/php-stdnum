<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\IE\Vat as IrishVat;
use Stdnum\NL\Vat as DutchVat;
use Throwable;
use TypeError;

/*
 * Spec-first arithmetic, independent of the production checksum helpers.
 * BMF, UID-Konstruktionsregeln, November 2020, pp. 10-11 (IE) and 14-17 (NL):
 * https://www.bmf.gv.at/dam/jcr:d6794f8f-d321-43df-9840-1a841f9bf5dc/BMF_UID_Konstruktionsregeln_Stand_November%202020.pdf
 * The country headings identify VAT numbers. BMF is an official cross-country
 * publication, not Ireland's or the Netherlands' issuing authority (Authority and scope).
 * IE generates Version 2, the modern eight-character form, without a suffix.
 * NL generates the numeric+B subset of the post-2020 MOD 97 form; its control
 * includes NL and B, and the canonical pair is 02..98. This is not a BSN faker.
 * All vectors are constructed from the mathematics, without a register lookup.
 */

/** @return array<string, array{class-string}> */
function ieNlVatFakerCases(): array
{
    return ['IE' => [IrishVat::class], 'NL' => [DutchVat::class]];
}

function ieVatFakerSpecControl(string $body): string
{
    $sum = 8 * (int) $body[0] + 7 * (int) $body[1] + 6 * (int) $body[2]
        + 5 * (int) $body[3] + 4 * (int) $body[4] + 3 * (int) $body[5]
        + 2 * (int) $body[6];
    $remainder = $sum % 23;

    return $remainder === 0 ? 'W' : chr(64 + $remainder);
}

function nlVatFakerSpecControl(string $body): string
{
    // Decimal expansion of NL + nine digits + B + 00. Its maximum is below
    // 2^63, so direct integer division is independent of the running-remainder
    // implementation in Algorithm\Iso7064Mod97_10.
    $remainder = (int) ('2321'.$body.'1100') % 97;

    return sprintf('%02d', 98 - $remainder);
}

function ieNlVatFakerHasFormation(string $class, string $value): bool
{
    if ($class === IrishVat::class) {
        return preg_match('/^[0-9]{7}[A-W]$/D', $value) === 1
            && $value[7] === ieVatFakerSpecControl(substr($value, 0, 7));
    }

    return preg_match('/^[0-9]{9}B[0-9]{2}$/D', $value) === 1
        && (int) substr($value, -2) >= 2 && (int) substr($value, -2) <= 98
        && substr($value, -2) === nlVatFakerSpecControl(substr($value, 0, 9));
}

it('pins the Irish independent formation arithmetic with synthetic zero and width boundaries', function (string $body, string $check): void {
    expect(ieVatFakerSpecControl($body))->toBe($check)
        ->and(ieNlVatFakerHasFormation(IrishVat::class, $body.$check))->toBeTrue()
        ->and(IrishVat::parse($body.$check)->value())->toBe($body.$check)
        ->and(ieNlVatFakerHasFormation(IrishVat::class, $body.($check === 'A' ? 'B' : 'A')))->toBeFalse()
        ->and(ieNlVatFakerHasFormation(IrishVat::class, $body.$check.'A'))->toBeFalse()
        ->and(ieNlVatFakerHasFormation(IrishVat::class, '0'.$body.$check))->toBeFalse();
})->with([
    'zero sum maps to W' => ['0000000', 'W'],
    'first digit weight eight' => ['1000000', 'H'],
    'last digit weight two' => ['0000001', 'B'],
    'all nines: 315 mod23 =16' => ['9999999', 'P'],
]);

it('pins the Dutch independent formation arithmetic including canonical seams', function (string $body, string $check): void {
    $value = $body.'B'.$check;
    expect(nlVatFakerSpecControl($body))->toBe($check)
        ->and(ieNlVatFakerHasFormation(DutchVat::class, $value))->toBeTrue()
        ->and(DutchVat::parse($value)->value())->toBe($value)
        ->and((int) ('2321'.$body.'11'.$check) % 97)->toBe(1)
        ->and(ieNlVatFakerHasFormation(DutchVat::class, '0'.$value))->toBeFalse()
        ->and(ieNlVatFakerHasFormation(DutchVat::class, substr($value, 1)))->toBeFalse();
})->with([
    'zero body retains nine digits' => ['000000000', '73'],
    'remainder zero produces 98' => ['000000008', '98'],
    'remainder 96 produces 02' => ['000000051', '02'],
    'remainder one produces 97' => ['000000062', '97'],
    'maximum body' => ['999999999', '67'],
]);

it('distinguishes Dutch modern generation from equivalent noncanonical controls and an omitted country prefix', function (): void {
    // The existing validator deliberately accepts these congruent controls.
    // Formation tests must reject them independently of constructor acceptance.
    foreach (['000000008B01', '000000051B99', '000000062B00'] as $value) {
        expect(DutchVat::check($value))->toBeNull()
            ->and(ieNlVatFakerHasFormation(DutchVat::class, $value))->toBeFalse();
    }
    $withoutCountry = sprintf('%02d', 98 - (int) ('0000000001100') % 97);
    expect($withoutCountry)->toBe('65')
        ->and(ieNlVatFakerHasFormation(DutchVat::class, '000000000B'.$withoutCountry))->toBeFalse()
        ->and(ieNlVatFakerHasFormation(DutchVat::class, '00000000073B'))->toBeFalse();
});

it('exposes only optional seed and now for modern Irish and Dutch VAT generation', function (string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $method = new ReflectionMethod($class, 'fake');
    expect(array_map(static fn ($argument): string => $argument->getName(), $method->getParameters()))
        ->toBe(['seed', 'now']);
    foreach ($method->getParameters() as $argument) {
        expect($argument->isOptional())->toBeTrue()->and($argument->getDefaultValue())->toBeNull();
    }
    expect(ieNlVatFakerHasFormation($class, (string) $class::fake()))->toBeTrue();
})->with(ieNlVatFakerCases());

it('independently checks modern Irish and Dutch formation over 2000 deterministic seeds', function (string $class): void {
    $failures = [];
    $controls = [];
    $leading = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $value = $class::fake(seed: $seed)->value();
            if (! ieNlVatFakerHasFormation($class, $value)
                || $value !== $class::fake(seed: $seed)->value()
                || $class::parse($value)->value() !== $value || $class::check($value) !== null) {
                $failures[] = $seed;
            }
            $controls[substr($value, $class === IrishVat::class ? -1 : -2)] = true;
            $leading[$value[0]] = true;
        } catch (Throwable $e) {
            $failures[] = [$seed, $e::class];
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $seenControls = array_keys($controls);
    sort($seenControls);
    $seenLeading = array_keys($leading);
    sort($seenLeading);
    expect($failures)->toBe([])
        ->and($seenLeading)->toBe(range(0, 9));
    if ($class === IrishVat::class) {
        expect($seenControls)->toBe(range('A', 'W'));
    } else {
        expect(array_map('intval', $seenControls))->toBe(range(2, 98));
    }
})->with(ieNlVatFakerCases());

it('keeps Irish and Dutch date-free generation and signed seed equivalence explicit', function (string $class): void {
    $reference = new DateTimeImmutable('2026-06-15');
    $clocks = [new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('1999-12-31'),
        new DateTimeImmutable('2024-02-29'), $reference->setDate(10000, 1, 1)];
    foreach ([PHP_INT_MIN, -1, 0, 42, PHP_INT_MAX] as $seed) {
        $value = $class::fake(seed: $seed)->value();
        expect($class::fake($seed)->value())->toBe($value);
        foreach ($clocks as $clock) {
            expect($class::fake(seed: $seed, now: $clock)->value())->toBe($value);
        }
    }
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338]] as [$a, $b]) {
        expect($class::fake(seed: $a)->value())->toBe($class::fake(seed: $b)->value());
    }
})->with(ieNlVatFakerCases());

it('round trips Irish and Dutch generated values through the national and EU parsers', function (string $class): void {
    foreach ([0, 1, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $generated = $class::fake(seed: $seed);
        $prefixed = ($class === IrishVat::class ? 'IE' : 'NL').$generated->value();
        expect($class::fromNationalNumber($generated->value())->value())->toBe($generated->value())
            ->and($class::parse($prefixed)->value())->toBe($generated->value())
            ->and(\Stdnum\EU\Vat::parse($prefixed)->value())->toBe($prefixed);
    }
})->with(ieNlVatFakerCases());

it('refuses unsupported Irish and Dutch options and wrong types before a random draw', function (string $class): void {
    $calls = [
        [static fn () => $class::fake(suffix: 'A'), Error::class],
        [static fn () => $class::fake(historical: true), Error::class],
        [static fn () => $class::fake(body: '0000000'), Error::class],
        [static fn () => $class::fake(alphanumeric: true), Error::class],
        [static fn () => $class::fake(seed: 'invalid'), TypeError::class],
        [static fn () => $class::fake(now: '2026-06-15'), TypeError::class],
    ];
    foreach ($calls as [$call, $error]) {
        mt_srand(281);
        $next = mt_rand();
        mt_srand(281);
        try {
            expect($call)->toThrow($error)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
})->with(ieNlVatFakerCases());
