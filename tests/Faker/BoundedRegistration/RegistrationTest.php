<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\Firmenbuchnummer;
use Stdnum\CA\Qst;
use Stdnum\Contract\Fakeable;
use Stdnum\FI\AssociationId;
use Stdnum\FI\AssociationIdFormat;
use Stdnum\IS\Vsk;
use Stdnum\NO\Kontonummer;
use Stdnum\RO\Onrc;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\ZA\Vat;

dataset('bounded registration generator', [
    'at.businessid' => ['at.businessid', Firmenbuchnummer::class],
    'ca.qst' => ['ca.qst', Qst::class],
    'fi.associationid' => ['fi.associationid', AssociationId::class],
    'is.vsk' => ['is.vsk', Vsk::class],
    'no.kontonummer' => ['no.kontonummer', Kontonummer::class],
    'ro.onrc' => ['ro.onrc', Onrc::class],
    'za.vat' => ['za.vat', Vat::class],
]);

it('constructs the independent boundary values and domain-specific spellings', function (string $selector, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $vectors = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($vectors['profiles'][$selector]['anchors'] as [$seed, $expected]) {
        $actual = Outcome::of(fn () => $class::fake(seed: $seed)->compact());
        expect($actual)->toBe($expected);
        $spelling = match ($selector) {
            'at.businessid' => 'FN '.substr($expected, 0, -1).'-'.strtoupper($expected[-1]),
            'ca.qst' => substr($expected, 0, 2).' '.substr($expected, 2, 4).' '.substr($expected, 6, 4)."\n".substr($expected, 10),
            'fi.associationid' => strlen($expected) > 3 ? substr($expected, 0, -3).'.'.substr($expected, -3) : $expected,
            'is.vsk' => 'IS'.$expected,
            'no.kontonummer' => substr($expected, 0, 4).'.'.substr($expected, 4, 2).'.'.substr($expected, 6),
            default => $expected,
        };
        expect($class::tryParse($spelling)?->compact())->toBe($expected);
        if ($selector === 'fi.associationid') {
            expect(AssociationId::parse($spelling)->format(AssociationIdFormat::Grouped))->toBe($spelling);
        }
    }
})->with('bounded registration generator');

it('matches every value of the independent construction stream', function (string $selector, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $vectors = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $seeds = [...range(0, 1999), ...$vectors['additional_seeds']];
    expect(count($seeds))->toBe($vectors['seed_count']);
    $stream = hash_init('sha256');
    foreach ($seeds as $seed) {
        $value = Outcome::of(fn () => $class::fake(seed: $seed)->compact());
        expect($class::check($value))->toBeNull();
        hash_update($stream, $value."\n");
    }
    expect(hash_final($stream))->toBe($vectors['profiles'][$selector]['sha256']);
})->with('bounded registration generator');
