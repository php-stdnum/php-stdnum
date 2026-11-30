<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Throwable;
use TypeError;

/*
 * Spec-first arithmetic, authored before the generators: BMF, Information ueber
 * die Konstruktionsregeln der Umsatzsteuer-Identifikationsnummern (UID), November
 * 2020, pp. 4 (DK), 18 (PT), 28 (SI). These country headings and their VAT-format
 * tables identify the VAT numbers themselves, not CPR or EMSO. BMF is an official
 * cross-country publication, distinct from each country's issuing authority.
 * https://www.bmf.gv.at/dam/jcr:d6794f8f-d321-43df-9840-1a841f9bf5dc/BMF_UID_Konstruktionsregeln_Stand_November%202020.pdf
 *
 * No production checksum helper or constant supplies expected results. All fixed
 * bodies and controls below are algorithm-constructed, never copied from a holder
 * or queried against an allocation service. No reserved range is asserted.
 */

/** @return array<string, array{string, class-string}> */
function dkPtSiFakerCases(): array
{
    return [
        'DK' => ['DK', \Stdnum\DK\Vat::class],
        'PT' => ['PT', \Stdnum\PT\Vat::class],
        'SI' => ['SI', \Stdnum\SI\Vat::class],
    ];
}

function dkPtSiSpecResidue(string $country, string $body): int
{
    $sum = 0;
    foreach (str_split($body) as $index => $digit) {
        // DK's first weight is 2; its remaining weights, like PT and SI,
        // descend to 2 at the end of the body.
        $weight = $country === 'DK' && $index === 0 ? 2 : strlen($body) + 1 - $index;
        $sum += (int) $digit * $weight;
    }

    return $sum % 11;
}

/** null denotes a body for which no decimal control exists. */
function dkPtSiSpecCheck(string $country, string $body): ?string
{
    $residue = dkPtSiSpecResidue($country, $body);

    return match ($country) {
        'DK' => $residue === 1 ? null : (string) ((11 - $residue) % 11),
        'PT' => $residue <= 1 ? '0' : (string) (11 - $residue),
        'SI' => match ($residue) {
            0 => null,
            1 => '0',
            default => (string) (11 - $residue),
        },
    };
}

function dkPtSiHasFormation(string $country, string $value): bool
{
    $pattern = $country === 'PT' ? '/^[1-9][0-9]{8}$/D' : '/^[1-9][0-9]{7}$/D';
    if (preg_match($pattern, $value) !== 1) {
        return false;
    }

    $check = dkPtSiSpecCheck($country, substr($value, 0, -1));
    if ($check === null || substr($value, -1) !== $check) {
        return false;
    }

    if ($country === 'DK') {
        // Independently apply the complete eight-digit rule, including C8.
        $sum = 0;
        foreach ([2, 7, 6, 5, 4, 3, 2, 1] as $position => $weight) {
            $sum += (int) $value[$position] * $weight;
        }

        return $sum % 11 === 0;
    }

    return true;
}

/** @return array<string, array{string, string, int, ?string}> */
function dkPtSiArithmeticVectors(): array
{
    // Each row states a body, the weighted residue, and the literal control.
    // Changing only the last body digit gives ten different residues because
    // weight 2 is invertible mod 11; one extra body covers the missing residue.
    return [
        'DK r0 gives 0' => ['DK', '1000013', 0, '0'],
        'DK r1 cannot be represented' => ['DK', '1000005', 1, null],
        'DK r2 gives 9' => ['DK', '1000000', 2, '9'],
        'DK r3 gives 8' => ['DK', '1000006', 3, '8'],
        'DK r4 gives 7' => ['DK', '1000001', 4, '7'],
        'DK r5 gives 6' => ['DK', '1000007', 5, '6'],
        'DK r6 gives 5' => ['DK', '1000002', 6, '5'],
        'DK r7 gives 4' => ['DK', '1000008', 7, '4'],
        'DK r8 gives 3' => ['DK', '1000003', 8, '3'],
        'DK r9 gives 2' => ['DK', '1000009', 9, '2'],
        'DK r10 gives 1' => ['DK', '1000004', 10, '1'],
        'PT r0 maps complement 11 to 0' => ['PT', '10000001', 0, '0'],
        'PT r1 maps complement 10 to 0' => ['PT', '10000007', 1, '0'],
        'PT r2 gives 9' => ['PT', '10000002', 2, '9'],
        'PT r3 gives 8' => ['PT', '10000008', 3, '8'],
        'PT r4 gives 7' => ['PT', '10000003', 4, '7'],
        'PT r5 gives 6' => ['PT', '10000009', 5, '6'],
        'PT r6 gives 5' => ['PT', '10000004', 6, '5'],
        'PT r7 gives 4' => ['PT', '10000013', 7, '4'],
        'PT r8 gives 3' => ['PT', '10000005', 8, '3'],
        'PT r9 gives 2' => ['PT', '10000000', 9, '2'],
        'PT r10 gives 1' => ['PT', '10000006', 10, '1'],
        'SI r0 cannot be represented unlike EMSO' => ['SI', '1000007', 0, null],
        'SI r1 gives 0 unlike EMSO' => ['SI', '1000002', 1, '0'],
        'SI r2 gives 9' => ['SI', '1000008', 2, '9'],
        'SI r3 gives 8' => ['SI', '1000003', 3, '8'],
        'SI r4 gives 7' => ['SI', '1000009', 4, '7'],
        'SI r5 gives 6' => ['SI', '1000004', 5, '6'],
        'SI r6 gives 5' => ['SI', '1000013', 6, '5'],
        'SI r7 gives 4' => ['SI', '1000005', 7, '4'],
        'SI r8 gives 3' => ['SI', '1000000', 8, '3'],
        'SI r9 gives 2' => ['SI', '1000006', 9, '2'],
        'SI r10 gives 1' => ['SI', '1000001', 10, '1'],
    ];
}

it('anchors DK PT SI arithmetic at every residue with manually computed controls', function (string $country, string $body, int $residue, ?string $check): void {
    expect(dkPtSiSpecResidue($country, $body))->toBe($residue)
        ->and(dkPtSiSpecCheck($country, $body))->toBe($check);
    for ($digit = 0; $digit <= 9; $digit++) {
        expect(dkPtSiHasFormation($country, $body.$digit))->toBe($check === (string) $digit);
    }
})->with(dkPtSiArithmeticVectors());

it('selects only the documented nonzero-leading width for DK PT SI', function (string $country): void {
    $body = $country === 'PT' ? '10000000' : '1000000';
    $value = $body.dkPtSiSpecCheck($country, $body);
    expect(dkPtSiHasFormation($country, $value))->toBeTrue();
    foreach (['', '0'.substr($value, 1), substr($value, 1), $value.'0', $country.$value, substr($value, 0, -1).'A'] as $outside) {
        expect(dkPtSiHasFormation($country, $outside))->toBeFalse();
    }
})->with(['DK', 'PT', 'SI']);

it('declares the optional seed and clock API for DK PT SI without allocation selectors', function (string $country, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $method = new ReflectionMethod($class, 'fake');
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $method->getParameters()))->toBe(['seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()
            ->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(dkPtSiHasFormation($country, (string) $class::fake()))->toBeTrue();
})->with(dkPtSiFakerCases());

it('independently checks DK PT SI formation and parser repeatability across 2000 deterministic seeds', function (string $country, string $class): void {
    $failures = [];
    $leading = [];
    $controls = [];
    $residues = [];
    $candidateCounts = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $value = (string) $class::fake(seed: $seed);
            if (! dkPtSiHasFormation($country, $value) || $value !== (string) $class::fake(seed: $seed)
                || $class::check($value) !== null || $class::parse($value)->value() !== $value) {
                $failures[] = "seed {$seed}: formation, parser or repeatability";
            }
            $leading[(int) $value[0]] = true;
            $controls[(int) substr($value, -1)] = true;
            $residues[dkPtSiSpecResidue($country, substr($value, 0, -1))] = true;
            if ($country !== 'PT') {
                $count = 0;
                for ($digit = 0; $digit <= 9; $digit++) {
                    $count += dkPtSiSpecCheck($country, substr($value, 0, -2).$digit) !== null ? 1 : 0;
                }
                $candidateCounts[$count] = true;
            }
        } catch (Throwable $e) {
            $failures[] = "seed {$seed}: ".$e::class;
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $seenLeading = array_keys($leading);
    $seenControls = array_keys($controls);
    $seenResidues = array_keys($residues);
    $seenCounts = array_keys($candidateCounts);
    sort($seenLeading);
    sort($seenControls);
    sort($seenResidues);
    sort($seenCounts);
    $expectedResidues = match ($country) {
        'DK' => [0, 2, 3, 4, 5, 6, 7, 8, 9, 10],
        'PT' => range(0, 10),
        'SI' => range(1, 10),
    };
    expect($failures)->toBe([])
        ->and($seenLeading)->toBe(range(1, 9))
        ->and($seenControls)->toBe(range(0, 9))
        ->and($seenResidues)->toBe($expectedResidues);
    if ($country !== 'PT') {
        expect($seenCounts)->toBe([9, 10]);
    }
})->with(dkPtSiFakerCases());

it('round-trips DK PT SI generated values nationally and with the EU country prefix', function (string $country, string $class): void {
    foreach ([0, 1, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $value = $class::fake(seed: $seed)->value();
        $eu = \Stdnum\EU\Vat::parse($country.$value);
        expect($eu->delegateType())->toBe($class)
            ->and($eu->value())->toBe($country.$value)
            ->and($class::fromNationalNumber($value)->value())->toBe($value)
            ->and($class::check($country.$value))->toBeNull();
    }
})->with(dkPtSiFakerCases());

it('ignores historical and extreme clocks and keeps the signed 32-bit seed convention for DK PT SI', function (string $country, string $class): void {
    $ordinary = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $clocks = [
        new DateTimeImmutable('0001-01-01'),
        new DateTimeImmutable('1799-12-31'),
        new DateTimeImmutable('2024-02-29'),
        $ordinary->setDate(10000, 1, 1),
        $ordinary->setDate(PHP_INT_MIN, 1, 1),
    ];
    foreach ([PHP_INT_MIN, -1, 0, 42, 2_147_483_648, 4_294_967_295, PHP_INT_MAX] as $seed) {
        $expected = (string) $class::fake(seed: $seed);
        foreach ($clocks as $clock) {
            expect((string) $class::fake(seed: $seed, now: $clock))->toBe($expected);
        }
    }
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338], [-4_294_967_296, 0]] as [$first, $second]) {
        expect((string) $class::fake(seed: $first))->toBe((string) $class::fake(seed: $second));
    }
})->with(dkPtSiFakerCases());

it('refuses unsupported DK PT SI options and ill-typed requests before drawing', function (string $country, string $class): void {
    foreach ([
        [static fn () => $class::fake(body: '1000000'), Error::class],
        [static fn () => $class::fake(gender: 'female'), Error::class],
        [static fn () => $class::fake(reserved: true), Error::class],
        [static fn () => $class::fake(seed: 'invalid'), TypeError::class],
        [static fn () => $class::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $error]) {
        mt_srand(743);
        $next = mt_rand();
        mt_srand(743);
        try {
            expect($call)->toThrow($error)
                ->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
})->with(dkPtSiFakerCases());

it('selects the first and last available VAT completions in portable draw order', function (): void {
    expect(\Stdnum\DK\Vat::fake(seed: 4)->value())->toBe('93202503')
        ->and(\Stdnum\DK\Vat::fake(seed: 16)->value())->toBe('61733094')
        ->and(\Stdnum\SI\Vat::fake(seed: 4)->value())->toBe('93202504')
        ->and(\Stdnum\SI\Vat::fake(seed: 15)->value())->toBe('34442693');
});

it('uses the full decimal range after the Portuguese VAT leading digit', function (): void {
    // A leading draw in 1..9 is followed by seven draws in 0..9.
    expect(\Stdnum\PT\Vat::fake(seed: 1)->value())->toBe('605992673');
});
