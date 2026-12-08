<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\CodiceFiscale\Enum\Sex;
use Stdnum\IT\CodiceFiscale\Internal\Omocodia;
use Stdnum\Tests\IT\CodiceFiscale\TestVectors;

function extractNow(): DateTimeImmutable
{
    return new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
}

it('advertises the SemanticExtractor capability', function (): void {
    expect(new CodiceFiscale('XQZKWY91D08F205J', extractNow()))->toBeInstanceOf(SemanticExtractor::class);
});

it('extracts birth date, sex and place from the published anchors', function (string $cf, string $date, string $sex, string $code, string $place): void {
    $it = new CodiceFiscale($cf, extractNow());

    expect($it->getBirthDate()->format('Y-m-d'))->toBe($date)
        ->and($it->getSex())->toBe(Sex::from($sex))
        ->and($it->getPlaceOfBirthCode())->toBe($code)
        ->and($it->getPlaceOfBirth())->toBe($place);
})->with(TestVectors::PUBLISHED);

it('resolves L599 to its current municipality name for a birth before the rename', function (): void {
    // Synthetic XQZ/KWY name codes. The statutory control sum is 222, giving O.
    $value = 'XQZKWY91D08L599O';
    $cf = new CodiceFiscale($value, extractNow());

    expect($cf->getBirthDate()->format('Y-m-d'))->toBe('1991-04-08')
        ->and($cf->getPlaceOfBirthCode())->toBe('L599')
        ->and($cf->jsonSerialize())->toBe($value)
        ->and($cf->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate, Corroboration::RegionTable])
        ->and($cf->getPlaceOfBirth())->toBe('VALLECROSIA AL MARE');
});

it('extracts a foreign country place of birth', function (): void {
    [$cf, $date, $sex, $code, $place] = TestVectors::FOREIGN;
    $it = new CodiceFiscale($cf, extractNow());

    expect($it->getPlaceOfBirthCode())->toBe($code)
        ->and($it->getPlaceOfBirth())->toBe($place)
        ->and($it->getBirthDate()->format('Y-m-d'))->toBe($date);
});

it('every omocodia variant decodes to the same base identity', function (string $variant): void {
    $it = new CodiceFiscale($variant, extractNow());

    expect($it->getBirthDate()->format('Y-m-d'))->toBe(TestVectors::BASE_DATE)
        ->and($it->getSex())->toBe(Sex::Male)
        ->and($it->getPlaceOfBirth())->toBe(TestVectors::BASE_PLACE)
        ->and($it->getPlaceOfBirthCode())->toBe('F205');
})->with(TestVectors::OMOCODIA_OF_BASE);

it('re-encodes the extracted date/sex/place back to the canonical fields (round-trip)', function (string $cf): void {
    $it = new CodiceFiscale($cf, extractNow());
    $canonical = Omocodia::canonicalize($it->value);

    $months = 'ABCDEHLMPRST';
    $yy = $it->getBirthDate()->format('y');
    $monthLetter = $months[(int) $it->getBirthDate()->format('n') - 1];
    $dayField = (int) $it->getBirthDate()->format('j') + ($it->getSex() === Sex::Female ? 40 : 0);

    // Positions 6..10 (year + month + day) and 11..14 (place) must re-encode.
    expect(sprintf('%s%s%02d', $yy, $monthLetter, $dayField))->toBe(substr($canonical, 6, 5))
        ->and($it->getPlaceOfBirthCode())->toBe(substr($canonical, 11, 4));
})->with([
    ...array_column(TestVectors::PUBLISHED, 0),
    TestVectors::FOREIGN[0],
    ...TestVectors::OMOCODIA_OF_BASE,
]);

it('resolves the place of birth of a comune created after 2016 (Belfiore M376)', function (): void {
    // Abetone Cutigliano was created in 2017 (Toscana Regional Law 1/2016); the
    // Belfiore table is rebuilt from the Agenzia delle Entrate T4 and ISTAT, so its
    // code resolves. The encoded birth date is 2026-12-31, so a 2027
    // reference isolates table membership from any current holder's code.
    $now2027 = new DateTimeImmutable('2027-01-01', new DateTimeZone('UTC'));

    expect(CodiceFiscale::isValid('RSSMRA26T31M376X', $now2027))->toBeTrue()
        ->and(CodiceFiscale::tryParse('RSSMRA26T31M376X', $now2027)?->getPlaceOfBirth())
        ->toBe('ABETONE CUTIGLIANO');
});

it('removes the female day offset of 40 from getBirthDateCandidates()', function (): void {
    // RSSMRA84E62D969W: female, day field 62 = 22 + 40, month letter E = May.
    $candidates = CodiceFiscale::parse('RSSMRA84E62D969W')->getBirthDateCandidates();

    expect($candidates)->toHaveCount(1)
        ->and($candidates[0]->format('Y-m-d'))->toBe('1984-05-22');
});
