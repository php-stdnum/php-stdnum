<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\CodiceFiscale\Internal\Belfiore;

it('resolves a known municipality code to its official denominazione', function (): void {
    expect(Belfiore::exists('F205'))->toBeTrue()
        ->and(Belfiore::name('F205'))->toBe('MILANO')
        ->and(Belfiore::name('H501'))->toBe('ROMA');
});

it('resolves a foreign-country (Z) code', function (): void {
    expect(Belfiore::exists('Z100'))->toBeTrue()
        ->and(Belfiore::name('Z100'))->toBe('ALBANIA');
});

it('reports an unknown code as absent', function (): void {
    expect(Belfiore::exists('X999'))->toBeFalse()
        ->and(Belfiore::name('X999'))->toBeNull();
});

it('loads the full official table', function (): void {
    // Sanity floor: the official Agenzia T4 + ISTAT table has thousands of codes,
    // including recently-minted comuni the previous stale snapshot lacked.
    expect(Belfiore::exists('A001'))->toBeTrue()
        ->and(Belfiore::exists('D969'))->toBeTrue()
        ->and(Belfiore::exists('M376'))->toBeTrue()   // Abetone Cutigliano (2017) — was missing
        ->and(Belfiore::exists('Z907'))->toBeTrue();  // Sud Sudan (2011) — was missing
});
