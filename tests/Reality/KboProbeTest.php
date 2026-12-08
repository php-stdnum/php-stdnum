<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\KboProbe;
use Stdnum\Tests\Reality\RealityVerdict;

/*
 * How the KBO probe reads a page, offline. The fragments are KBO Public Search's
 * own wording, as its desktop interface served them on 2026-10-27:
 *
 *   0314590400 (KBO's own validation refuses it)  "Foute of ontbrekende parameter."
 *   0314590497 (well-formed, allocated to no one) "Ondernemingsnummer 0314.590.497 bestaat niet in KBO."
 *   0403201185 (an allocated enterprise)          "Ondernemingsnummer: 0403.201.185"
 *
 * The unassigned page echoes the number in the same presentation form as an
 * enterprise page, so a reader that looked for the number first would call an
 * unallocated number allocated.
 */

it('reads the three answers of KBO Public Search', function (string $number, string $body, RealityVerdict $expected): void {
    expect(KboProbe::verdict($number, $body))->toBe($expected);
})->with([
    'malformed' => ['0314590400', '<div id="main"><p>Foute of ontbrekende parameter.</p></div>', RealityVerdict::StructurallyInvalid],
    'unassigned' => ['0314590497', '<div id="main"><h1>Ondernemingsnummer 0314.590.497 bestaat niet in KBO.</h1></div>', RealityVerdict::Unassigned],
    'allocated' => ['0403201185', '<tr><td class="QL">Ondernemingsnummer:</td><td class="QL" colspan="3">0403.201.185</td></tr>', RealityVerdict::Valid],
]);

it('reports KBO transport and technical outages as inconclusive', function (?string $body): void {
    expect(KboProbe::verdict('0403201185', $body))->toBe(RealityVerdict::Indeterminate);
})->with([
    'KBO Mobile error page' => ['Er is een technische fout opgetreden bij de verbinding met KBO Mobile, waarvoor onze excuses.'],
    'nothing came back' => [null],
]);

it('reports an incompatible KBO page separately from an outage', function (): void {
    expect(KboProbe::verdict('0403201185', '<td class="QL">0417.497.106</td>')->value)->toBe('invalid_response');
});
