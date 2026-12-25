<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\CodiceFiscale\CodiceFiscale;

/** A synthetic code for a birth on 8 April 1991 in the given place, completed with its control character. */
function codiceFiscaleFrom(string $place): CodiceFiscale
{
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    foreach (range('A', 'Z') as $control) {
        $code = CodiceFiscale::tryParse('XQZKWY91D08'.$place.$control, $now);
        if ($code !== null) {
            return $code;
        }
    }

    throw new LogicException("No control character completes a code for {$place}.");
}

it('names the place of birth from the official table', function (string $place, string $name): void {
    expect(codiceFiscaleFrom($place)->getPlaceOfBirth())->toBe($name);
})->with([
    'the first code of the table' => ['A001', 'ABANO TERME'],
    'Genoa' => ['D969', 'GENOVA'],
    'Milan' => ['F205', 'MILANO'],
    'Rome' => ['H501', 'ROMA'],
    'a municipality created in 2017' => ['M376', 'ABETONE CUTIGLIANO'],
    'a foreign country' => ['Z100', 'ALBANIA'],
    'a country independent since 2011' => ['Z907', 'SUD SUDAN'],
]);

it('accepts a place that the table does not contain and leaves it unnamed', function (): void {
    $code = codiceFiscaleFrom('X999');

    expect($code->getPlaceOfBirthCode())->toBe('X999')
        ->and($code->getPlaceOfBirth())->toBeNull();
});
