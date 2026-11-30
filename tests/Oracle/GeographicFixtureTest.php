<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays every source-adjudicated geographic fixture with its complete population', function (string $file, string $class, int $expected): void {
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/'.$file);
    expect($cases)->toHaveCount($expected);
    foreach ($cases as $case) {
        expect($class::isValid($case['input']))->toBe($case['valid']);
        $reason = $class::check($case['input']);
        expect($reason?->value)->toBe($case['reason']);
        if ($reason !== null) {
            expect($reason)->toBeInstanceOf(GenericInvalidReason::class);
        }
    }
})->with([
    ['at-postleitzahl.json', Stdnum\AT\Postleitzahl::class, 17],
    ['es-postalcode.json', Stdnum\ES\PostalCode::class, 19],
    ['nl-postcode.json', Stdnum\NL\Postcode::class, 22],
    ['se-postnummer.json', Stdnum\SE\Postnummer::class, 21],
    ['by-passport.json', Stdnum\BY\Passport::class, 238],
    ['ru-passport.json', Stdnum\RU\Passport::class, 204],
    ['tr-passport.json', Stdnum\TR\Passport::class, 218],
    ['ge-passport.json', Stdnum\GE\Passport::class, 316],
    ['ad-passport.json', Stdnum\AD\Passport::class, 624],
    ['sm-passport.json', Stdnum\SM\Passport::class, 238],
    ['li-passport.json', Stdnum\LI\Passport::class, 168],
    ['al-passport.json', Stdnum\AL\Passport::class, 233],
    ['ba-passport.json', Stdnum\BA\Passport::class, 273],
    ['me-passport.json', Stdnum\ME\Passport::class, 441],
    ['md-passport.json', Stdnum\MD\Passport::class, 234],
    ['ua-passport.json', Stdnum\UA\Passport::class, 219],
    ['rs-passport.json', Stdnum\RS\Passport::class, 201],
    ['no-passport.json', Stdnum\NO\Passport::class, 295],
    ['ch-passport.json', Stdnum\CH\Passport::class, 392],
    ['lv-passport.json', Stdnum\LV\Passport::class, 233],
    ['bg-passport.json', Stdnum\BG\Passport::class, 200],
    ['hr-passport.json', Stdnum\HR\Passport::class, 201],
    ['cz-passport.json', Stdnum\CZ\Passport::class, 318],
    ['sk-passport.json', Stdnum\SK\Passport::class, 273],
    ['gr-passport.json', Stdnum\GR\Passport::class, 231],
    ['at-passport.json', Stdnum\AT\Passport::class, 527],
    ['hu-passport.json', Stdnum\HU\Passport::class, 385],
    ['lu-passport.json', Stdnum\LU\Passport::class, 293],
    ['si-passport.json', Stdnum\SI\Passport::class, 205],
    ['ca-trustaccountnumber.json', Stdnum\CA\TrustAccountNumber::class, 20],
    ['ca-passport.json', Stdnum\CA\Passport::class, 25],
    ['au-abn.json', Stdnum\AU\Abn::class, 8],
    ['au-passport.json', Stdnum\AU\Passport::class, 20],
    ['au-acn.json', Stdnum\AU\Acn::class, 8],
    ['au-arbn.json', Stdnum\AU\Arbn::class, 8],
    ['no-organisasjonsnummer.json', Stdnum\NO\Organisasjonsnummer::class, 18],
    ['us-ssn.json', Stdnum\US\Ssn::class, 15],
    ['us-passport.json', Stdnum\US\Passport::class, 316],
    ['us-ein.json', Stdnum\US\Ein::class, 9],
    ['gb-nino.json', Stdnum\GB\Nino::class, 31],
    ['gb-passport.json', Stdnum\GB\Passport::class, 139],
    ['ro-passport.json', Stdnum\RO\Passport::class, 244],
    ['de-passport.json', Stdnum\DE\Passport::class, 23],
    ['br-passport.json', Stdnum\BR\Passport::class, 178],
    ['jp-passport.json', Stdnum\JP\Passport::class, 192],
    ['fr-passport.json', Stdnum\FR\Passport::class, 188],
    ['it-passport.json', Stdnum\IT\Passport::class, 185],
    ['nl-passport.json', Stdnum\NL\Passport::class, 336],
    ['ie-passport.json', Stdnum\IE\Passport::class, 324],
    ['pl-passport.json', Stdnum\PL\Passport::class, 190],
    ['es-passport.json', Stdnum\ES\Passport::class, 544],
    ['fi-passport.json', Stdnum\FI\Passport::class, 189],
    ['lt-passport.json', Stdnum\LT\Passport::class, 183],
    ['cy-passport.json', Stdnum\CY\Passport::class, 438],
    ['dk-passport.json', Stdnum\DK\Passport::class, 200],
    ['ee-passport.json', Stdnum\EE\Passport::class, 185],
    ['se-passport.json', Stdnum\SE\Passport::class, 578],
    ['pt-passport.json', Stdnum\PT\Passport::class, 293],
    ['be-passport.json', Stdnum\BE\Passport::class, 306],
    ['gb-companynumber.json', Stdnum\GB\CompanyNumber::class, 90],
    ['gb-vat.json', Stdnum\GB\Vat::class, 96],
    ['gb-utr.json', Stdnum\GB\Utr::class, 111],
    ['us-itin.json', Stdnum\US\Itin::class, 17],
    ['ch-vat.json', Stdnum\CH\Vat::class, 112],
    ['ch-ahv.json', Stdnum\CH\Ahv::class, 10],
    ['us-atin.json', Stdnum\US\Atin::class, 8],
]);
