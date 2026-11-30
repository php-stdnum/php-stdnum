<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\CodiceFiscale\Enum\CodiceFiscaleFormat;
use Stdnum\IT\CodiceFiscale\Exception\InvalidCodiceFiscaleException;
use Stdnum\Tests\IT\CodiceFiscale\TestVectors;

function cfNow(string $iso = TestVectors::NOW_REFERENCE_ISO): DateTimeImmutable
{
    return new DateTimeImmutable($iso, new DateTimeZone('UTC'));
}

it('validates the published spec-conformance anchors', function (string $cf): void {
    expect(CodiceFiscale::isValid($cf, cfNow()))->toBeTrue();
})->with(array_column(TestVectors::PUBLISHED, 0));

it('validates every omocodia variant', function (string $cf): void {
    expect(CodiceFiscale::isValid($cf, cfNow()))->toBeTrue();
})->with(TestVectors::OMOCODIA_OF_BASE);

it('validates a foreign-country (Z-code) fiscal code', function (): void {
    expect(CodiceFiscale::isValid(TestVectors::FOREIGN[0], cfNow()))->toBeTrue();
});

it('uppercases a lowercase input and validates it', function (): void {
    $cf = new CodiceFiscale(TestVectors::LOWERCASE_INPUT, cfNow());
    expect($cf->value)->toBe('XQZKWY91D08F205J');
});

it('the constructed value equals compact() (identity, fixed-width)', function (): void {
    $cf = new CodiceFiscale('XQZKWY91D08F205J', cfNow());
    expect($cf->value())->toBe($cf->compact())->toBe('XQZKWY91D08F205J');
});

it('rejects a wrong length as InvalidLength', function (string $cf): void {
    expect(CodiceFiscale::check($cf, cfNow()))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a malformed structure as InvalidFormat', function (string $cf): void {
    expect(CodiceFiscale::check($cf, cfNow()))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong check character as InvalidChecksum', function (): void {
    expect(CodiceFiscale::check(TestVectors::INVALID_CHECKSUM, cfNow()))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('rejects an impossible calendar date as InvalidDate', function (): void {
    expect(CodiceFiscale::check(TestVectors::INVALID_DATE, cfNow()))->toBe(GenericInvalidReason::InvalidDate);
});

it('accepts a well-formed CF with an unknown Belfiore code but leaves the place unresolved (IT Codice Fiscale)', function (): void {
    $cf = new CodiceFiscale(TestVectors::UNRESOLVED_BELFIORE, cfNow());

    expect(CodiceFiscale::check(TestVectors::UNRESOLVED_BELFIORE, cfNow()))->toBeNull()
        ->and($cf->getPlaceOfBirth())->toBeNull()
        ->and($cf->getPlaceOfBirthCode())->toBe('X999')
        ->and($cf->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('resolves a recent two-digit year to a valid past reading instead of future-birth-date rule rejecting it', function (): void {
    // Year 26 + Dec 25 has no century marker: the 2026 reading is future, so it
    // resolves to 1926 and validates. See CenturyResolutionTest for the full set.
    [$cf, $date] = TestVectors::CURRENT_YEAR_FUTURE_MONTH;

    expect(CodiceFiscale::isValid($cf, cfNow()))->toBeTrue()
        ->and((new CodiceFiscale($cf, cfNow()))->getBirthDate()->format('Y-m-d'))->toBe($date);
});

it('check() returns null for a valid code', function (): void {
    expect(CodiceFiscale::check('XQZKWY91D08F205J', cfNow()))->toBeNull();
});

it('throws InvalidCodiceFiscaleException from the constructor with a typed reason', function (): void {
    expect(fn () => new CodiceFiscale(TestVectors::INVALID_CHECKSUM, cfNow()))
        ->toThrow(InvalidCodiceFiscaleException::class);

    try {
        new CodiceFiscale(TestVectors::INVALID_CHECKSUM, cfNow());
    } catch (InvalidCodiceFiscaleException $e) {
        expect($e->reason)->toBe(GenericInvalidReason::InvalidChecksum)
            ->and($e->value)->toBe(TestVectors::INVALID_CHECKSUM);
    }
});

it('tryParse returns null on invalid, an instance on valid', function (): void {
    expect(CodiceFiscale::tryParse(TestVectors::INVALID_CHECKSUM, cfNow()))->toBeNull()
        ->and(CodiceFiscale::tryParse('XQZKWY91D08F205J', cfNow()))->toBeInstanceOf(CodiceFiscale::class);
});

it('formats raw, masked and separated', function (): void {
    $cf = new CodiceFiscale('XQZKWY91D08F205J', cfNow());
    expect($cf->format())->toBe('XQZKWY91D08F205J')
        ->and($cf->format(CodiceFiscaleFormat::Raw))->toBe('XQZKWY91D08F205J')
        ->and($cf->format(CodiceFiscaleFormat::Masked))->toBe('******91D08F205J')
        ->and($cf->format(CodiceFiscaleFormat::Separated))->toBe('XQZ KWY 91 D 08 F205 J');
});

it('serializes to the raw string', function (): void {
    $cf = new CodiceFiscale('XQZKWY91D08F205J', cfNow());
    expect($cf->jsonSerialize())->toBe('XQZKWY91D08F205J')
        ->and((string) $cf)->toBe('XQZKWY91D08F205J')
        ->and(json_encode(['cf' => $cf]))->toBe('{"cf":"XQZKWY91D08F205J"}');
});

it('marks every codice fiscale birth date as inferred and exposes both readings', function (): void {
    // D.M. 23/12/1976 Art. 5 encodes only "la cifra delle decine e la cifra delle
    // unità dell'anno stesso" — no century exists in the number. python-stdnum
    // reads this value as 1920-01-01 and we read 2020-01-01; neither is wrong,
    // which is exactly why an exact DateTimeImmutable alone overclaims.
    $cf = CodiceFiscale::parse('RSSMRA20A01H501G', new DateTimeImmutable('2026-07-20', new DateTimeZone('UTC')));

    expect($cf->centuryIsInferred)->toBeTrue()
        ->and($cf->getBirthDate()->format('Y-m-d'))->toBe('2020-01-01')
        ->and(array_map(
            static fn (DateTimeImmutable $d): string => $d->format('Y-m-d'),
            $cf->getBirthDateCandidates(),
        ))->toBe(['2020-01-01', '1920-01-01']);
});

it('leaves one candidate when only one century reading is a valid non-future date', function (): void {
    $cf = CodiceFiscale::parse('RSSMRA84C12D969N', new DateTimeImmutable('2026-07-20', new DateTimeZone('UTC')));

    expect($cf->getBirthDateCandidates())->toHaveCount(1)
        ->and($cf->getBirthDateCandidates()[0]->format('Y-m-d'))->toBe('1984-03-12');
});

it('rejects a codice fiscale whose decoded birth date is after the reference instant, as a future date', function (): void {
    // XQZKWY91D08F205J decodes to 1991-04-08; read against 1930 it is a future date,
    // and the message says so (the future arm, not "not a calendar date").
    $past = new DateTimeImmutable('1930-01-01', new DateTimeZone('UTC'));

    $reason = null;
    $message = '';
    try {
        CodiceFiscale::parse('XQZKWY91D08F205J', $past);
    } catch (InvalidCodiceFiscaleException $e) {
        $reason = $e->reason;
        $message = $e->getMessage();
    }

    // The message names the reason, never the date read from the input (Privacy and disclosure).
    expect($reason)->toBe(GenericInvalidReason::InvalidDate)
        ->and($message)->toContain('future')
        ->and($message)->not->toContain('1991-04-08')
        ->and(CodiceFiscale::isValid('XQZKWY91D08F205J'))->toBeTrue();
});

it('reports the alphabet error before the codice fiscale length error', function (): void {
    foreach (['', '  ', '!'] as $value) {
        expect(CodiceFiscale::check($value, cfNow()))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('reports both possible centuries for a woman born on the first of the month in Roma', function (): void {
    // Constructed artificial name codes, female day 01+40 and the T4 H501 entry.
    $cf = CodiceFiscale::parse('BNZZGP20A41H501R', cfNow());
    expect($cf->getSex()->value)->toBe('F')
        ->and(array_map(static fn (DateTimeImmutable $date): string => $date->format('Y-m-d'), $cf->getBirthDateCandidates()))
        ->toBe(['2020-01-01', '1920-01-01'])
        ->and($cf->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate, Corroboration::RegionTable]);
});

it('keeps the date error readable with or without its optional explanation', function (): void {
    $summary = InvalidCodiceFiscaleException::invalidDate('')->getMessage();
    $detail = 'Reference date precedes birth.';
    expect(trim($summary))->toBe($summary)
        ->and($summary)->toContain('birth date')
        ->and(InvalidCodiceFiscaleException::invalidDate('', $detail)->getMessage())->toBe($summary.' '.$detail);
});
