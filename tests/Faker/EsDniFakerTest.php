<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\ES\Dni;
use Stdnum\ES\DniFormat;
use Stdnum\GenericInvalidReason;
use Throwable;
use TypeError;

/*
 * Synthetic vectors authored from Ministerio del Interior's published NIF/NIE
 * control table and AEAT's nine-character DNI format, including leading zeros:
 * https://www.interior.gob.es/opencms/es/servicios-al-ciudadano/tramites-y-gestiones/dni/calculo-del-digito-de-control-del-nif-nie/
 * https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/guia-practica-cumplimentacion-modelo-censal-036/anexos/anexo-01-solicitud-nif-documentacion-aportar/informacion-sobre-numero-identificacion-fiscal/composicion-nif/personas-fisicas.html
 * The test computes a decimal remainder one character at a time; it never calls
 * the production checksum helper or reads its constants. No holder was looked up.
 */

function esDniFakerSpecControl(string $digits): string
{
    $remainder = 0;
    foreach (str_split($digits) as $digit) {
        $remainder = ($remainder * 10 + (int) $digit) % 23;
    }

    return ['T', 'R', 'W', 'A', 'G', 'M', 'Y', 'F', 'P', 'D', 'X', 'B',
        'N', 'J', 'Z', 'S', 'Q', 'V', 'H', 'L', 'C', 'K', 'E'][$remainder];
}

function esDniFakerHasFormation(string $value, ?string $prefix): bool
{
    if ($prefix === null) {
        return preg_match('/^[0-9]{8}[A-Z]$/D', $value) === 1
            && $value[8] === esDniFakerSpecControl(substr($value, 0, 8));
    }
    $number = match ($prefix) {
        'X' => '0',
        'Y' => '1',
        'Z' => '2',
    };

    return preg_match('/^'.$prefix.'[0-9]{7}[A-Z]$/D', $value) === 1
        && $value[8] === esDniFakerSpecControl($number.substr($value, 1, 7));
}

/** @return array<string, array{?string}> */
function esDniFakerBranches(): array
{
    return ['DNI' => [null], 'NIE X' => ['X'], 'NIE Y' => ['Y'], 'NIE Z' => ['Z']];
}

it('pins every Spanish control-table remainder with independent synthetic DNI and NIE vectors', function (int $remainder, string $letter): void {
    $digits = sprintf('%08d', $remainder);
    expect(esDniFakerSpecControl($digits))->toBe($letter)
        ->and(esDniFakerHasFormation($digits.$letter, null))->toBeTrue()
        ->and(esDniFakerHasFormation('X'.substr($digits, 1).$letter, 'X'))->toBeTrue()
        ->and(Dni::parse($digits.$letter)->value())->toBe($digits.$letter)
        ->and(Dni::parse('X'.substr($digits, 1).$letter)->value())->toBe('X'.substr($digits, 1).$letter);
})->with([
    [0, 'T'], [1, 'R'], [2, 'W'], [3, 'A'], [4, 'G'], [5, 'M'],
    [6, 'Y'], [7, 'F'], [8, 'P'], [9, 'D'], [10, 'X'], [11, 'B'],
    [12, 'N'], [13, 'J'], [14, 'Z'], [15, 'S'], [16, 'Q'], [17, 'V'],
    [18, 'H'], [19, 'L'], [20, 'C'], [21, 'K'], [22, 'E'],
]);

it('pins Spanish width boundaries and the exact NIE substitution independently', function (string $value, ?string $prefix): void {
    expect(esDniFakerHasFormation($value, $prefix))->toBeTrue()
        ->and(Dni::parse($value)->value())->toBe($value)
        ->and(esDniFakerHasFormation(substr($value, 1), $prefix))->toBeFalse()
        ->and(esDniFakerHasFormation('0'.$value, $prefix))->toBeFalse()
        ->and(esDniFakerHasFormation(substr($value, 0, 8).($value[8] === 'A' ? 'B' : 'A'), $prefix))->toBeFalse();
})->with([
    ['00000000T', null], ['99999999R', null],
    ['X0000000T', 'X'], ['X9999999J', 'X'],
    ['Y0000000Z', 'Y'], ['Y9999999G', 'Y'],
    ['Z0000000M', 'Z'], ['Z9999999H', 'Z'],
]);

it('keeps invalid Spanish prefix combinations and misplaced alphabetic characters outside the generation domain', function (string $value): void {
    foreach ([null, 'X', 'Y', 'Z'] as $prefix) {
        expect(esDniFakerHasFormation($value, $prefix))->toBeFalse();
    }
    expect(Dni::check($value))->toBe(GenericInvalidReason::InvalidFormat);
})->with(['K0000000T', 'L0000000T', 'M0000000T', 'A0000000T', 'X00000Y0T', '0X000000T']);

it('exposes a DNI default and one optional explicit NIE-prefix selector after seed and now', function (): void {
    expect(is_subclass_of(Dni::class, Fakeable::class))->toBeTrue();
    $method = new ReflectionMethod(Dni::class, 'fake');
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $method->getParameters()))
        ->toBe(['seed', 'now', 'niePrefix']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()
            ->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(esDniFakerHasFormation((string) Dni::fake(), null))->toBeTrue()
        ->and(Dni::fake(seed: 42)->value())->toBe(Dni::fake(seed: 42, niePrefix: null)->value());
});

it('checks Spanish formation and all 23 controls over 2000 seeds for each DNI and NIE branch', function (?string $prefix): void {
    $failures = [];
    $controls = [];
    $leading = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Dni::fake(seed: $seed, niePrefix: $prefix);
            $value = $number->value();
            if (! esDniFakerHasFormation($value, $prefix)
                || Dni::fake(seed: $seed, niePrefix: $prefix)->value() !== $value
                || Dni::parse($value)->value() !== $value || Dni::check($value) !== null
                || Dni::parse($number->format(DniFormat::Separated))->value() !== $value) {
                $failures[] = $seed;
            }
            $controls[$value[8]] = true;
            $leading[$value[$prefix === null ? 0 : 1]] = true;
        } catch (Throwable $e) {
            $failures[] = [$seed, $e::class];
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $letters = array_keys($controls);
    sort($letters);
    $firstDigits = array_keys($leading);
    sort($firstDigits);
    expect($failures)->toBe([])
        ->and($letters)->toBe(str_split('ABCDEFGHJKLMNPQRSTVWXYZ'))
        ->and($firstDigits)->toBe(range(0, 9));
})->with(esDniFakerBranches());

it('preserves Spanish positional seed use, uint32 seeds and date-free clocks in every branch', function (?string $prefix): void {
    $reference = new DateTimeImmutable('2026-06-15');
    $clocks = [new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('1999-12-31'),
        new DateTimeImmutable('2024-02-29'), $reference->setDate(10000, 1, 1)];
    foreach ([PHP_INT_MIN, -1, 0, 42, PHP_INT_MAX] as $seed) {
        $value = Dni::fake(seed: $seed, niePrefix: $prefix)->value();
        expect(Dni::fake($seed, niePrefix: $prefix)->value())->toBe($value);
        foreach ($clocks as $clock) {
            expect(Dni::fake($seed, $clock, $prefix)->value())->toBe($value);
        }
    }
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338]] as [$a, $b]) {
        expect(Dni::fake(seed: $a, niePrefix: $prefix)->value())
            ->toBe(Dni::fake(seed: $b, niePrefix: $prefix)->value());
    }
})->with(esDniFakerBranches());

it('round trips generated Spanish personal NIF forms through their national and EU VAT parsers', function (?string $prefix): void {
    // Parser conformance makes no claim that the person is VAT registered.
    foreach ([0, 1, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $number = Dni::fake(seed: $seed, niePrefix: $prefix);
        $value = $number->value();
        expect(\Stdnum\ES\Vat::fromNationalNumber($value)->value())->toBe($value)
            ->and(\Stdnum\ES\Vat::parse('ES'.$value)->value())->toBe($value)
            ->and(\Stdnum\EU\Vat::parse('ES'.$value)->value())->toBe('ES'.$value);
    }
})->with(esDniFakerBranches());

it('refuses unsupported Spanish prefix selections before seeding for every seed', function (string $prefix): void {
    $messages = [];
    foreach ([null, PHP_INT_MIN, -1, 0, 42, PHP_INT_MAX] as $seed) {
        mt_srand(281);
        $next = mt_rand();
        mt_srand(281);
        try {
            try {
                Dni::fake(seed: $seed, niePrefix: $prefix);
                $messages[] = 'returned';
            } catch (InvalidArgumentException $e) {
                $messages[] = $e->getMessage();
            }
            expect(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
    expect(array_unique($messages))->toHaveCount(1)
        ->and($messages[0])->toBe('Dni::fake() niePrefix must be null, X, Y or Z.');
})->with(['', 'x', 'y', 'z', 'XX', 'DNI', 'NIE', '0', '1', 'A', 'K', 'L', 'M', ' X', 'X ']);

it('rejects unknown Spanish options and wrong argument types before a random draw', function (): void {
    $calls = [
        [static fn () => Dni::fake(nie: true), Error::class],
        [static fn () => Dni::fake(prefix: 'X'), Error::class],
        [static fn () => Dni::fake(body: '00000000'), Error::class],
        [static fn () => Dni::fake(seed: 'invalid'), TypeError::class],
        [static fn () => Dni::fake(now: '2026-06-15'), TypeError::class],
        [static fn () => Dni::fake(niePrefix: 1), TypeError::class],
        [static fn () => Dni::fake(niePrefix: false), TypeError::class],
        [static fn () => Dni::fake(niePrefix: []), TypeError::class],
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
});

it('reproduces independent seeded DNI and NIE bodies with their mod-23 controls', function (int $seed, string $dni, string $nie): void {
    expect(Dni::fake(seed: $seed)->compact())->toBe($dni)
        ->and(Dni::fake(seed: $seed, niePrefix: 'Y')->compact())->toBe($nie);
})->with([
    // Reference mulberry32, eight-digit DNI bodies and seven-digit NIE bodies.
    [7, '01170475M', 'Y0117047Z'],
    [9, '19872891V', 'Y1987289B'],
    [1, '62707394X', 'Y6270739X'],
]);
