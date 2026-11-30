<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\DE\IdNr;
use Stdnum\DE\IdNrFormat;
use Stdnum\DE\InvalidIdNrException;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\DE\IdNr\TestVectors;

it('validates IdNr synthetics', function (string $idnr): void {
    expect(IdNr::isValid($idnr))->toBeTrue()
        ->and(IdNr::check($idnr))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes spaces and dashes to the 11-digit canonical', function (): void {
    $idnr = IdNr::parse('72 148 693 092');

    expect($idnr->value())->toBe('72148693092')
        ->and($idnr->compact())->toBe('72148693092');
});

it('rejects a wrong MOD 11,10 check digit as InvalidChecksum', function (string $idnr): void {
    expect(IdNr::check($idnr))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a structural / leading-zero / non-digit failure as InvalidFormat', function (string $idnr): void {
    expect(IdNr::check($idnr))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $idnr): void {
    expect(IdNr::check($idnr))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('implements the core contracts and exposes value/compact', function (): void {
    $idnr = new IdNr('72148693092');

    expect($idnr)->toBeInstanceOf(Validator::class)
        ->and($idnr)->toBeInstanceOf(Formattable::class)
        ->and($idnr)->toBeInstanceOf(Detectable::class)
        ->and($idnr->value())->toBe('72148693092')
        ->and($idnr->compact())->toBe('72148693092')
        ->and((string) $idnr)->toBe('72148693092')
        ->and($idnr->jsonSerialize())->toBe('72148693092');
});

it('corroborates the checksum only (no embedded date)', function (): void {
    expect(IdNr::corroboration())->toBe([Corroboration::Checksum]);
});

it('formats raw / masked / separated', function (): void {
    $idnr = new IdNr('72148693092');

    expect($idnr->format())->toBe('72148693092')
        ->and($idnr->format(IdNrFormat::Raw))->toBe('72148693092')
        ->and($idnr->format(IdNrFormat::Masked))->toBe('*********92')
        ->and($idnr->format(IdNrFormat::Separated))->toBe('72 148 693 092');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => IdNr::parse('72148693029'))->toThrow(InvalidIdNrException::class);
    expect(IdNr::tryParse('72148693029'))->toBeNull();

    $reason = null;
    try {
        IdNr::parse('72148693029');
    } catch (InvalidIdNrException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(IdNr::class)
        ->and($tax)->toContain(IdNr::class);
});

it('is distinct from the DE VAT number', function (): void {
    Registry::flush();

    $de = array_column(Registry::byIso(Stdnum\Iso::DE), 'class');

    expect($de)->toContain(IdNr::class)
        ->and($de)->toContain(Stdnum\DE\Vat::class);
});

it('reports a Rentenversicherungsnummer as a declared unsupported class, not a malformed IdNr', function (string $vsnr): void {
    // VKVV § 2: Bereichsnummer, DDMMYY, the birth-name initial, a two-digit serial and
    // a check digit over the weights 2,1,2,5,7,1,2,1,2,1,2,1 (row
    // de-versicherungsnummer, DE Steuerliche Identifikationsnummer (IdNr)). Its letter is what makes it non-digit, so
    // IdNr meets it at the format rejection, and every public path says the same.
    $parseReason = null;
    try {
        IdNr::parse($vsnr);
    } catch (InvalidIdNrException $e) {
        $parseReason = $e->reason;
    }

    expect(IdNr::check($vsnr))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and($parseReason)->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and(IdNr::isValid($vsnr))->toBeFalse();
})->with([
    'synthetic, Bereichsnummer 15' => ['15231158K278'],
    'the same, written with spaces' => ['15 231158 K 278'],
    'synthetic, Bereichsnummer 12' => ['12010180M503'],
    'synthetic, Bereichsnummer 02' => ['02010190A008'],
    'synthetic, Bereichsnummer 89 and initial Z' => ['89311299Z992'],
    // Digits other than 0 and 9 in places 8 and 12, where the weight is 1: weight 2
    // would give them a different digit sum (for 0 and 9 it gives the same).
    'synthetic, places 8 and 12 hold 3 and 1' => ['12010183M517'],
    'synthetic, places 8 and 12 hold 7 and 3' => ['15070647C134'],
    'synthetic, places 8 and 12 hold 5 and 7' => ['42121255X175'],
]);

it('keeps InvalidFormat for a letter-bearing value that is not a well-formed Rentenversicherungsnummer', function (string $value): void {
    // Each value breaks one clause of the published shape, so it is not that class.
    expect(IdNr::check($value))->toBe(GenericInvalidReason::InvalidFormat);
})->with([
    'wrong check digit' => ['15231158K279'],
    // Bereichsnummer 40 is the ZfA Zulagenummer, a different identifier built the same way.
    'Bereichsnummer 40, the Zulagenummer' => ['40231158K279'],
    'Bereichsnummer 01, in no published list' => ['01231158K272'],
    'a lower-case initial' => ['15231158k278'],
    // Read as its alphabet place (k = 43), this lower-case initial would make the
    // check digit right, so only the capital-letter clause keeps it out.
    'a lower-case initial whose naive check digit fits' => ['15231158k276'],
    'eleven characters' => ['15231158K27'],
    'thirteen characters' => ['15231158K2780'],
]);

it('claims a Rentenversicherungsnummer for exactly the area numbers Anlage 13 permits', function (): void {
    // The first two places are the area number of the issuing pension-insurance body; the
    // row de-versicherungsnummer quotes the list Anlage 13 permits (02-04, 08-21, 23-26,
    // 28, 29, 38, 39, 42-44, 48-61, 63-66, 68, 69, 78-82, 89). One synthetic number per area
    // number 00-99 on the same body 231158 K 27, each with its own VKVV § 2(6) check digit,
    // so every boundary of every range and every listed value is met from both sides.
    $permitted = array_merge(range(2, 4), range(8, 21), range(23, 26), [28, 29, 38, 39], range(42, 44), range(48, 61), range(63, 66), [68, 69], range(78, 82), [89]);
    $numbers = [
        '00231158K271', '01231158K272', '02231158K273', '03231158K274', '04231158K275',
        '05231158K276', '06231158K277', '07231158K278', '08231158K279', '09231158K270',
        '10231158K273', '11231158K274', '12231158K275', '13231158K276', '14231158K277',
        '15231158K278', '16231158K279', '17231158K270', '18231158K271', '19231158K272',
        '20231158K275', '21231158K276', '22231158K277', '23231158K278', '24231158K279',
        '25231158K270', '26231158K271', '27231158K272', '28231158K273', '29231158K274',
        '30231158K277', '31231158K278', '32231158K279', '33231158K270', '34231158K271',
        '35231158K272', '36231158K273', '37231158K274', '38231158K275', '39231158K276',
        '40231158K279', '41231158K270', '42231158K271', '43231158K272', '44231158K273',
        '45231158K274', '46231158K275', '47231158K276', '48231158K277', '49231158K278',
        '50231158K272', '51231158K273', '52231158K274', '53231158K275', '54231158K276',
        '55231158K277', '56231158K278', '57231158K279', '58231158K270', '59231158K271',
        '60231158K274', '61231158K275', '62231158K276', '63231158K277', '64231158K278',
        '65231158K279', '66231158K270', '67231158K271', '68231158K272', '69231158K273',
        '70231158K276', '71231158K277', '72231158K278', '73231158K279', '74231158K270',
        '75231158K271', '76231158K272', '77231158K273', '78231158K274', '79231158K275',
        '80231158K278', '81231158K279', '82231158K270', '83231158K271', '84231158K272',
        '85231158K273', '86231158K274', '87231158K275', '88231158K276', '89231158K277',
        '90231158K270', '91231158K271', '92231158K272', '93231158K273', '94231158K274',
        '95231158K275', '96231158K276', '97231158K277', '98231158K278', '99231158K279',
    ];

    expect($numbers)->toHaveCount(100);
    foreach ($numbers as $area => $number) {
        expect(IdNr::check($number))->toBe(
            in_array($area, $permitted, true) ? GenericInvalidReason::UnsupportedIdentifierClass : GenericInvalidReason::InvalidFormat,
            sprintf('area number %02d', $area),
        );
    }
});
