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
use Stdnum\GenericInvalidReason;
use Stdnum\NL\Bsn;
use Stdnum\NL\BsnFormat;
use Throwable;
use TypeError;

/*
 * Spec-first arithmetic: RvIG, Logisch Ontwerp BSN 2025.Q4, 11 November 2025,
 * section 3.2.1 (nine-digit generation), p.29, Burgerservicenummer and footnote
 * 22 (weights 9..2,-1; eight-digit inputs get a leading zero).
 * https://www.rvig.nl/media/799/download
 *
 * Fixed vectors are constructed from that formula, not copied from holders.
 * No production checksum helper, constant or generator supplies an expectation.
 * Structural generation does not establish allocation or test reservation.
 */

function bsnFakerSpecResidue(string $body): int
{
    $sum = 0;
    for ($position = 0; $position < 8; $position++) {
        $sum += (9 - $position) * (int) $body[$position];
    }

    return $sum % 11;
}

function bsnFakerHasFormation(string $value): bool
{
    if (preg_match('/^[0-9]{9}$/D', $value) !== 1 || $value === '000000000') {
        return false;
    }

    $sum = -(int) $value[8];
    for ($position = 0; $position < 8; $position++) {
        $sum += (9 - $position) * (int) $value[$position];
    }

    return $sum % 11 === 0;
}

it('anchors BSN formation independently at all eleven body residues', function (string $body, int $residue, ?string $check): void {
    expect(bsnFakerSpecResidue($body))->toBe($residue);
    foreach (range(0, 9) as $digit) {
        expect(bsnFakerHasFormation($body.$digit))->toBe($check === (string) $digit);
    }
    if ($check !== null) {
        expect(Bsn::parse($body.$check)->value())->toBe($body.$check);
    }
})->with([
    'r0 gives 0' => ['10000001', 0, '0'],
    'r1 gives 1' => ['00000006', 1, '1'],
    'r2 gives 2' => ['00000001', 2, '2'],
    'r3 gives 3' => ['00000007', 3, '3'],
    'r4 gives 4' => ['00000002', 4, '4'],
    'r5 gives 5' => ['00000008', 5, '5'],
    'r6 gives 6' => ['00000003', 6, '6'],
    'r7 gives 7' => ['00000009', 7, '7'],
    'r8 gives 8' => ['00000004', 8, '8'],
    'r9 gives 9' => ['10000000', 9, '9'],
    'r10 has no decimal check' => ['00000005', 10, null],
]);

it('anchors each BSN positional weight and the negative final weight', function (string $value): void {
    expect(bsnFakerHasFormation($value))->toBeTrue()
        ->and(Bsn::check($value))->toBeNull()
        ->and(bsnFakerHasFormation(substr($value, 0, 8).(((int) $value[8] + 1) % 10)))->toBeFalse();
})->with(['100000009', '010000008', '001000007', '000100006', '000010005', '000001004', '000000103', '000000012']);

it('distinguishes BSN nine-digit generation from eight-digit input normalization and zero', function (): void {
    expect(Bsn::parse('00000012')->value())->toBe('000000012')
        ->and(Bsn::check('0000012'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Bsn::check('000000000'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(bsnFakerHasFormation('00000012'))->toBeFalse()
        ->and(bsnFakerHasFormation('000000000'))->toBeFalse()
        ->and(bsnFakerHasFormation('0000000120'))->toBeFalse()
        ->and(bsnFakerHasFormation('NL000000012'))->toBeFalse();
});

it('declares the BSN seed and ignored clock contract without a reservation selector', function (): void {
    expect(is_subclass_of(Bsn::class, Fakeable::class))->toBeTrue();
    $method = new ReflectionMethod(Bsn::class, 'fake');
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $method->getParameters()))->toBe(['seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(bsnFakerHasFormation((string) Bsn::fake()))->toBeTrue()
        ->and(Bsn::fake(42)->value())->toBe(Bsn::fake(seed: 42)->value());
});

it('independently verifies BSN formation and parser round trips over 2000 seeds', function (): void {
    $failures = [];
    $leading = [];
    $controls = [];
    $residues = [];
    $counts = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $number = Bsn::fake(seed: $seed);
            $value = $number->value();
            if (! bsnFakerHasFormation($value) || Bsn::fake(seed: $seed)->value() !== $value
                || Bsn::parse($value)->value() !== $value || Bsn::check($value) !== null
                || Bsn::parse($number->format(BsnFormat::Separated))->value() !== $value
                || $number->compact() !== $value || (string) $number !== $value || $number->jsonSerialize() !== $value) {
                $failures[] = "seed {$seed}: formation, parsing or repeatability";
            }
            if ($value[0] === '0' && Bsn::parse(substr($value, 1))->value() !== $value) {
                $failures[] = "seed {$seed}: eight-digit input";
            }
            $leading[(int) $value[0]] = true;
            $controls[(int) $value[8]] = true;
            $residues[bsnFakerSpecResidue(substr($value, 0, 8))] = true;
            $count = 0;
            foreach (range(0, 9) as $digit) {
                $body = substr($value, 0, 7).$digit;
                $check = bsnFakerSpecResidue($body);
                $count += $check < 10 && $body.(string) $check !== '000000000' ? 1 : 0;
            }
            $counts[$count] = true;
        } catch (Throwable $error) {
            $failures[] = "seed {$seed}: ".$error::class;
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $seenLeading = array_keys($leading);
    $seenControls = array_keys($controls);
    $seenResidues = array_keys($residues);
    $seenCounts = array_keys($counts);
    sort($seenLeading);
    sort($seenControls);
    sort($seenResidues);
    sort($seenCounts);
    expect($failures)->toBe([])->and($seenLeading)->toBe(range(0, 9))
        ->and($seenControls)->toBe(range(0, 9))->and($seenResidues)->toBe(range(0, 9))
        ->and($seenCounts)->toBe([9, 10]);
});

it('handles the BSN zero-prefix boundary with eight candidates and the maximum prefix', function (): void {
    // Independent uint32 mulberry32 arithmetic: seed 9035629 first gives 242,
    // selecting seven-digit prefix 0000000. The second draw 3157510605 picks
    // candidate index 5 of [012,024,036,048,061,073,085,097]. The zero result
    // and the body with residue 10 are both excluded. Seed 32339094 first gives
    // 4294966961 (prefix 9999999); its second draw picks final body digit 5.
    // Seed 63559191 gives 193 then 187387345: it selects the first candidate,
    // which must be 012. Including the all-zero candidate would select zero.
    expect(Bsn::fake(seed: 9_035_629)->value())->toBe('000000073')
        ->and(Bsn::fake(seed: 63_559_191)->value())->toBe('000000012')
        ->and(Bsn::fake(seed: 32_339_094)->value())->toBe('999999953');
});

it('ignores every correctly typed BSN clock and preserves uint32-equivalent seeds', function (): void {
    $ordinary = new DateTimeImmutable('2026-06-15');
    $clocks = [new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('1799-12-31'),
        new DateTimeImmutable('2024-02-29'), $ordinary->setDate(10000, 1, 1), $ordinary->setDate(PHP_INT_MIN, 1, 1)];
    foreach ([PHP_INT_MIN, -1, 0, 42, 2_147_483_648, 4_294_967_295, PHP_INT_MAX] as $seed) {
        $expected = Bsn::fake(seed: $seed)->value();
        foreach ($clocks as $clock) {
            expect(Bsn::fake(seed: $seed, now: $clock)->value())->toBe($expected);
        }
    }
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338], [-4_294_967_296, 0]] as [$first, $second]) {
        expect(Bsn::fake(seed: $first)->value())->toBe(Bsn::fake(seed: $second)->value());
    }
});

it('rejects unsupported BSN options and wrong argument types before drawing', function (): void {
    foreach ([
        [static fn () => Bsn::fake(reserved: true), Error::class],
        [static fn () => Bsn::fake(body: '00000001'), Error::class],
        [static fn () => Bsn::fake(birthDate: new DateTimeImmutable('2000-01-01')), Error::class],
        [static fn () => Bsn::fake(seed: '42'), TypeError::class],
        [static fn () => Bsn::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $error]) {
        mt_srand(743);
        $next = mt_rand();
        mt_srand(743);
        try {
            expect($call)->toThrow($error)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('can select the final BSN completion when the eighth digit is nine', function (): void {
    // Mulberry32 seed 10 selects prefix 5019920 and the final completion.
    expect(Bsn::fake(seed: 10)->value())->toBe('501992091');
});
