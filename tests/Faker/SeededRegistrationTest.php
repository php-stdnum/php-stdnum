<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Abn;
use Stdnum\AU\Acn;
use Stdnum\AU\Arbn;
use Stdnum\BE\Bis;
use Stdnum\BE\Rrn;
use Stdnum\BE\Vat;
use Stdnum\InvalidNumberException;
use Stdnum\SE\Personnummer;
use Stdnum\SE\Samordningsnummer;

it('generates the seeded business registration using its specified decimal draws', function (string $class, int $seed, string $expected): void {
    try {
        $value = $class::fake(seed: $seed)->value();
    } catch (InvalidNumberException $error) {
        $this->fail("{$class} refused its own generated value for seed {$seed}: {$error->getMessage()}");
    }
    expect($value)->toBe($expected);
})->with([
    // Independent mulberry32 draws. For ABN enumerate the 100 leading pairs against the ABR weights.
    'ABN first eligible body digit' => [Abn::class, 10, '66596844200'],
    'ABN last eligible body digit' => [Abn::class, 5, '14672605749'],
    'ABN residue eleven' => [Abn::class, 123, '88714238898'],
    // ASIC gives 60599267 the check digit 6. The KBO mod-97 control for 10599267 is 20.
    [Acn::class, 1, '605992676'], [Arbn::class, 1, '605992676'], [Vat::class, 1, '1059926720'],
]);

it('resolves unspecified sex from the first seeded draw when the birth date is fixed', function (string $class, int $seed, int $parity): void {
    $birth = new DateTimeImmutable('1998-01-01 UTC');
    try {
        $value = $class::fake(birthDate: $birth, seed: $seed, now: $birth)->value();
    } catch (InvalidNumberException $error) {
        $this->fail("{$class} refused its own generated value for seed {$seed}: {$error->getMessage()}");
    }
    expect((int) $value[$class === Rrn::class || $class === Bis::class ? 8 : 10] % 2)->toBe($parity);
})->with([Rrn::class, Bis::class, Personnummer::class, Samordningsnummer::class])->with([
    // First mulberry32 fractions: .2664, .4480 and .6271 map to male, male and female.
    [0, 1], [14, 1], [1, 0],
]);
