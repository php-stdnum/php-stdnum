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
 * Formation rules, authored before the generators. Expected checks deliberately do
 * not call the library's checksum primitives or read its constants.
 *
 * AT/BE/DE/EE: BMF, Information ueber die Konstruktionsregeln der
 * Umsatzsteuer-Identifikationsnummern (UID), November 2020, pp. 1/2/3/22.
 * The country headings explicitly identify their VAT numbers. DE uses the
 * published non-zero-leading subset; EE uses its published 10-leading subset.
 * https://www.bmf.gv.at/dam/jcr:d6794f8f-d321-43df-9840-1a841f9bf5dc/BMF_UID_Konstruktionsregeln_Stand_November%202020.pdf
 * FI: Verohallinto VH/6207/00.01.00/2022, v2.0, 1 January 2023, section 1.1
 * (Business ID); its VAT-number page identifies VAT as FI + the Business ID
 * without the dash. See FI VAT (ALV nro).
 * HR: Pravilnik o osobnom identifikacijskom broju, NN 1/2009, article 3(1),
 * ISO 7064 MOD 11,10; VAT Act article 77(6) identifies VAT as HR + OIB.
 * https://narodne-novine.nn.hr/clanci/sluzbeni/2009_01_1_6.html
 * HU: NAV, Ajanlas szamlazo programok fejlesztoi szamara v1.0, 1 March 2021,
 * p. 7 footnote 5; booklet 27, 31 January 2025, section II identifies community
 * VAT as HU + that eight-digit core. See HU VAT.
 * PL: jurisdiction-supplied OECD Poland TIN sheet, section 2.2, ten-digit TIN;
 * the NIP Act and VAT Act identify NIP and PL + NIP respectively. See PL VAT (NIP).
 * https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/poland-tin.pdf
 *
 * Every vector below is constructed from the stated arithmetic, with no lookup
 * of an issued identifier. None is claimed to be reserved or unallocated.
 */

/** @return array<string, array{class-string}> */
function nationalVatFakerCases(): array
{
    return [
        'AT' => [\Stdnum\AT\Vat::class],
        'BE' => [\Stdnum\BE\Vat::class],
        'DE' => [\Stdnum\DE\Vat::class],
        'EE' => [\Stdnum\EE\Vat::class],
        'FI' => [\Stdnum\FI\Vat::class],
        'HR' => [\Stdnum\HR\Vat::class],
        'HU' => [\Stdnum\HU\Vat::class],
        'PL' => [\Stdnum\PL\Vat::class],
    ];
}

/** Independent arithmetic from the cited formation rules; null means no decimal control is possible. */
function nationalVatSpecCheck(string $country, string $body): ?string
{
    if ($country === 'BE') {
        return str_pad((string) (97 - (int) $body % 97), 2, '0', STR_PAD_LEFT);
    }

    if ($country === 'DE' || $country === 'HR') {
        // The published P=10 recurrence is independent of the implementation's
        // initial-5, double-before-add recurrence for the same ISO standard.
        $product = 10;
        foreach (str_split($body) as $digit) {
            $sum = ((int) $digit + $product) % 10;
            $product = 2 * ($sum === 0 ? 10 : $sum) % 11;
        }

        return (string) ((11 - $product) % 10);
    }

    if ($country === 'AT') {
        $sum = 4;
        foreach (str_split($body) as $position => $digit) {
            $product = (int) $digit * ($position % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 10) + $product % 10;
        }

        return (string) ((10 - $sum % 10) % 10);
    }

    $weights = match ($country) {
        'EE' => [3, 7, 1, 3, 7, 1, 3, 7],
        'FI' => [7, 9, 10, 5, 8, 4, 2],
        'HU' => [9, 7, 3, 1, 9, 7, 3],
        'PL' => [6, 5, 7, 2, 3, 4, 5, 6, 7],
    };
    $sum = 0;
    foreach ($weights as $position => $weight) {
        $sum += (int) $body[$position] * $weight;
    }
    if ($country === 'FI') {
        $remainder = $sum % 11;

        return match ($remainder) {
            0 => '0',
            1 => null,
            default => (string) (11 - $remainder),
        };
    }
    if ($country === 'PL') {
        $remainder = $sum % 11;

        return $remainder === 10 ? null : (string) $remainder;
    }

    return (string) ((10 - $sum % 10) % 10);
}

function nationalVatHasFormation(string $country, string $value): bool
{
    $pattern = match ($country) {
        'AT' => '/^U[0-9]{8}$/D',
        'BE' => '/^[01][0-9]{9}$/D',
        'DE' => '/^[1-9][0-9]{8}$/D',
        'EE' => '/^10[0-9]{7}$/D',
        'FI', 'HU' => '/^[0-9]{8}$/D',
        'HR' => '/^[0-9]{11}$/D',
        'PL' => '/^[0-9]{10}$/D',
    };
    if (preg_match($pattern, $value) !== 1) {
        return false;
    }

    $digits = $country === 'AT' ? substr($value, 1) : $value;
    $width = $country === 'BE' ? 2 : 1;
    $check = nationalVatSpecCheck($country, substr($digits, 0, -$width));

    return $check !== null && substr($digits, -$width) === $check;
}

/** @return array<string, array{string, string, ?string}> */
function nationalVatSpecVectors(): array
{
    return [
        'AT zero body needs the offset six' => ['AT', '0000000', '6'],
        'AT alternating double-digit products' => ['AT', '9999999', '3'],
        'BE remainder zero needs literal 97' => ['BE', '00000000', '97'],
        'BE remainder 95 needs 02' => ['BE', '00000095', '02'],
        'BE remainder 96 needs 01' => ['BE', '00000096', '01'],
        'BE one-leading series' => ['BE', '10000000', '21'],
        'DE body of one then zeroes' => ['DE', '10000000', '8'],
        'DE check zero' => ['DE', '13579246', '0'],
        'EE fixed ten prefix' => ['EE', '10000000', '7'],
        'EE weighted nines' => ['EE', '10999999', '9'],
        'FI remainder zero gives zero' => ['FI', '0000000', '0'],
        'FI remainder one has no check digit' => ['FI', '0000006', null],
        'FI remainder two gives nine' => ['FI', '0000001', '9'],
        'HR ten zeroes ISO control' => ['HR', '0000000000', '1'],
        'HU zero residue needs zero' => ['HU', '0000000', '0'],
        'HU residue nine needs one' => ['HU', '1000000', '1'],
        'PL zero residue' => ['PL', '000000000', '0'],
        'PL residue six' => ['PL', '100000000', '6'],
        'PL remainder ten has no check digit' => ['PL', '000000003', null],
    ];
}

it('checks the independent formation arithmetic against manually derived controls', function (string $country, string $body, ?string $check): void {
    expect(nationalVatSpecCheck($country, $body))->toBe($check);

    if ($check === null) {
        for ($digit = 0; $digit <= 9; $digit++) {
            expect(nationalVatHasFormation($country, $body.$digit))->toBeFalse();
        }
    } else {
        $value = ($country === 'AT' ? 'U' : '').$body.$check;
        expect(nationalVatHasFormation($country, $value))->toBeTrue();
        $wrong = substr($value, 0, -1).((int) substr($value, -1) + 1) % 10;
        expect(nationalVatHasFormation($country, $wrong))->toBeFalse();
    }
})->with(nationalVatSpecVectors());

it('implements the two optional Faker arguments and no country-specific options', function (string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $method = new ReflectionMethod($class, 'fake');
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $method->getParameters()))
        ->toBe(['seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()
            ->and($parameter->getDefaultValue())->toBeNull();
    }
    expect($class::check((string) $class::fake()))->toBeNull();
})->with(nationalVatFakerCases());

it('generates deterministic values accepted independently and by their own parsers over 2000 seeds', function (string $class): void {
    $country = (new \ReflectionClass($class))->getNamespaceName();
    $country = substr($country, strrpos($country, '\\') + 1);
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $failures = [];
    $leading = [];
    $controls = [];
    $values = [];
    $suffixCounts = [];

    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $value = (string) $class::fake(seed: $seed, now: $now);
            $again = (string) $class::fake(seed: $seed, now: $now);
            if ($value !== $again || ! nationalVatHasFormation($country, $value)
                || $class::check($value) !== null || (string) $class::parse($value) !== $value) {
                $failures[] = "seed {$seed}: formation, parsing or determinism failed";
            }
            $digits = $country === 'AT' ? substr($value, 1) : $value;
            $width = $country === 'BE' ? 2 : 1;
            $leading[$digits[0]] = true;
            $controls[substr($digits, -$width)] = true;
            $values[$value] = true;

            if ($country === 'FI' || $country === 'PL') {
                $prefix = substr($digits, 0, -2);
                $possible = 0;
                for ($digit = 0; $digit <= 9; $digit++) {
                    $possible += nationalVatSpecCheck($country, $prefix.$digit) !== null ? 1 : 0;
                }
                $suffixCounts[$possible] = true;
            }
        } catch (Throwable $e) {
            $failures[] = "seed {$seed}: ".$e::class;
        }
        if (count($failures) >= 3) {
            break;
        }
    }

    $expectedLeading = match ($country) {
        'BE' => [0, 1],
        'DE' => range(1, 9),
        'EE' => [1],
        default => range(0, 9),
    };
    $seenLeading = array_keys($leading);
    sort($seenLeading);
    $seenControls = array_map('intval', array_keys($controls));
    sort($seenControls);
    expect($failures)->toBe([])
        ->and($seenLeading)->toBe($expectedLeading)
        ->and($seenControls)->toBe($country === 'BE' ? range(1, 97) : range(0, 9))
        ->and(count($values))->toBeGreaterThan(1);
    if ($country === 'FI' || $country === 'PL') {
        $seenCounts = array_keys($suffixCounts);
        sort($seenCounts);
        expect($seenCounts)->toBe([9, 10]);
    }
})->with(nationalVatFakerCases());

it('round-trips its generated national values through the EU VAT dispatcher', function (string $class): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    foreach ([0, 1, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $national = $class::fake(seed: $seed, now: $now);
        $prefix = $national->existenceCountryCode();
        $value = $national->value();
        $eu = \Stdnum\EU\Vat::parse($prefix.$value, now: $now);

        expect($eu->delegateType())->toBe($class)
            ->and($eu->existenceCountryCode())->toBe($prefix)
            ->and($eu->existenceNationalNumber())->toBe($value)
            ->and($eu->value())->toBe($prefix.$value)
            ->and($class::fromNationalNumber($value)->value())->toBe($value)
            ->and($class::check($prefix.$value))->toBeNull();
    }
})->with(nationalVatFakerCases());

it('ignores reference clocks and preserves the shared signed 32-bit seed convention', function (string $class): void {
    $utc = new DateTimeZone('UTC');
    $ordinary = new DateTimeImmutable('2026-06-15', $utc);
    $clocks = [
        new DateTimeImmutable('0001-01-01', $utc),
        new DateTimeImmutable('1799-12-31', $utc),
        new DateTimeImmutable('2024-02-29', $utc),
        new DateTimeImmutable('2150-06-15', $utc),
        $ordinary->setDate(10000, 1, 1),
        $ordinary->setDate(PHP_INT_MIN, 1, 1),
    ];
    foreach ([PHP_INT_MIN, -1, 0, 42, 2_147_483_648, 4_294_967_295, PHP_INT_MAX] as $seed) {
        $expected = (string) $class::fake(seed: $seed, now: $ordinary);
        expect((string) $class::fake(seed: $seed))->toBe($expected);
        foreach ($clocks as $clock) {
            expect((string) $class::fake(seed: $seed, now: $clock))->toBe($expected);
        }
    }
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338], [-4_294_967_296, 0]] as [$first, $second]) {
        expect((string) $class::fake(seed: $first, now: $ordinary))
            ->toBe((string) $class::fake(seed: $second, now: $ordinary));
    }
})->with(nationalVatFakerCases());

it('refuses unsupported options and wrong argument types before drawing random numbers', function (string $class): void {
    $calls = [
        [static fn () => $class::fake(birthDate: new DateTimeImmutable('2000-01-01')), Error::class],
        [static fn () => $class::fake(body: '1234567'), Error::class],
        [static fn () => $class::fake(reserved: true), Error::class],
        [static fn () => $class::fake(seed: 'invalid'), TypeError::class],
        [static fn () => $class::fake(now: '2026-06-15'), TypeError::class],
    ];
    foreach ($calls as [$call, $error]) {
        mt_srand(743);
        $expectedNext = mt_rand();
        mt_srand(743);
        try {
            expect($call)->toThrow($error);
            expect(mt_rand())->toBe($expectedNext);
        } finally {
            mt_srand();
        }
    }
})->with(nationalVatFakerCases());

it('uses the full decimal range for seeded Estonian VAT bodies', function (): void {
    // Mulberry32 seed 1 draws 6, 0, 5, 9, 9, 2 after the fixed prefix.
    expect(\Stdnum\EE\Vat::fake(seed: 1)->value())->toBe('106059926');
});
