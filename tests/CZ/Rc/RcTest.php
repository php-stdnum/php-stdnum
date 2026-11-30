<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\CZ\InvalidRcException;
use Stdnum\CZ\Rc;
use Stdnum\CZ\RcFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\CZ\Rc\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates RČ synthetics (9- and 10-digit forms)', function (string $rc) use ($now): void {
    expect(Rc::isValid($rc, $now))->toBeTrue()
        ->and(Rc::check($rc, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes the slash separator and whitespace', function (string $input, string $canonical): void {
    $rc = Rc::parse($input);

    expect($rc->value())->toBe($canonical)
        ->and($rc->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong mod-11 check digit as InvalidChecksum', function (string $rc) use ($now): void {
    expect(Rc::check($rc, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length (incl. post-1953 9-digit) as InvalidLength', function (string $rc) use ($now): void {
    expect(Rc::check($rc, $now))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit as InvalidFormat', function (string $rc): void {
    expect(Rc::check($rc))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a non-calendar or future date as InvalidDate', function (string $rc) use ($now): void {
    expect(Rc::check($rc, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('rejects a nine-digit 000 serial as InvalidComponent (ČSSZ test 4)', function (string $rc) use ($now): void {
    expect(Rc::check($rc, $now))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('applies Czech-only policy that Slovakia does not', function () use ($now): void {
    // The +20 RČ+ band is Czech: month 21 (0421010007) and month 71 (0471010023)
    // are VALID here but rejected by SK\Rc. The 000 serial is forbidden here but
    // accepted by SK\Rc.
    expect(Rc::isValid('0421010007', $now))->toBeTrue()
        ->and(Rc::isValid('0471010023', $now))->toBeTrue()
        ->and(Rc::check('535101000', $now))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Stdnum\SK\Rc::isValid('0421010007', $now))->toBeFalse()
        ->and(Stdnum\SK\Rc::isValid('535101000', $now))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $rc = new Rc('7103194175', $now);

    expect($rc)->toBeInstanceOf(Validator::class)
        ->and($rc)->toBeInstanceOf(Formattable::class)
        ->and($rc)->toBeInstanceOf(Detectable::class)
        ->and($rc)->toBeInstanceOf(BranchCorroborated::class)
        ->and($rc->value())->toBe('7103194175')
        ->and($rc->compact())->toBe('7103194175')
        ->and((string) $rc)->toBe('7103194175')
        ->and($rc->jsonSerialize())->toBe('7103194175');
});

it('corroborates checksum + date for a 10-digit RČ, date only for a 9-digit', function () use ($now): void {
    expect(Rc::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and((new Rc('7103194175', $now))->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and((new Rc('991231581', $now))->corroborations())->toBe([Corroboration::EmbeddedDate]);
});

it('formats raw / masked / separated', function () use ($now): void {
    $rc = new Rc('7103194175', $now);

    expect($rc->format())->toBe('7103194175')
        ->and($rc->format(RcFormat::Raw))->toBe('7103194175')
        ->and($rc->format(RcFormat::Masked))->toBe('******4175')
        ->and($rc->format(RcFormat::Separated))->toBe('710319/4175');
});

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => Rc::parse('7103194176', $now))->toThrow(InvalidRcException::class);
    expect(Rc::tryParse('7103194176', $now))->toBeNull();

    $reason = null;
    try {
        Rc::parse('7103194176', $now);
    } catch (InvalidRcException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Rc::class)
        ->and($tax)->toContain(Rc::class);
});

it('is distinct from the CZ VAT number', function (): void {
    Registry::flush();

    $cz = array_column(Registry::byIso(Stdnum\Iso::CZ), 'class');

    expect($cz)->toContain(Rc::class)
        ->and($cz)->toContain(Stdnum\CZ\Vat::class);
});

it('accepts the authority-documented remainder-10 / check-digit-0 cohort', function (string $rc): void {
    // MZ ČR DASTA documents the assignment rule; the MV ČR register
    // specification requires the register to hold these numbers. Roughly 1,000
    // were issued through 1985 and their holders are living.
    expect(Rc::isValid($rc))->toBeTrue("expected the historical cohort number $rc to validate");
})->with(TestVectors::HISTORICAL_REMAINDER_10);

it('accepts a remainder-10 number born after 1985 — the source refuses the upper bound', function (string $rc): void {
    // Civil number component and presentation limits. The DASTA sentence that names 1985 continues "není vyloučeno, že se
    // v minimálním počtu vyskytly i po tomto roce", so a 1985 cutoff is stricter
    // than the authority. It was a false-negative machine for the exceptional class.
    expect(Rc::isValid($rc))->toBeTrue("expected the post-1985 remainder-10 number $rc to validate");
})->with(TestVectors::REMAINDER_10_AFTER_1985);

it('keeps the structural lower bound — a nine-digit RČ has no check digit at all', function (): void {
    // 1954 is not policy: before it the number is nine digits and carries no check
    // digit, so there is no remainder-10 exception to apply.
    expect(Rc::isValid('535101000'))->toBeFalse()
        ->and(Rc::check('535101000'))->toBe(GenericInvalidReason::InvalidComponent);
});

it('confines the +20/+70 overflow band to ten-digit numbers', function (): void {
    // MZ ČR introduces the additional allocation set as "rodné číslo je desetimístné
    // číslo ... u mužů zvýšené o 20, u žen zvýšené o 70", under zákon 133/2000 Sb.
    // § 13 odst. 5. The nine-digit pre-1954 form is defined separately with +50
    // only, so a nine-digit value decoding only via +20 is outside the authority's
    // allocation class.
    expect(Rc::check('502501123'))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Rc::isValid('0421010007'))->toBeTrue();  // ten-digit +20 still valid
});

it('reports an EČP (day +40) as a declared unsupported class, not a bad date', function (string $rc): void {
    // Validation and typed failures. The ČSSZ insured-person number is an RČ with the day field raised
    // by 40 -- a real identifier, not a typo.
    expect(Rc::check($rc))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and(Rc::isValid($rc))->toBeFalse();
})->with(TestVectors::DECLARED_ECP);

it('accepts December at the end of the male overflow month band', function (): void {
    // Synthetic RČ+, 2004-12-31, month 12 + 20 and a zero mod-11 remainder.
    expect(Rc::check('0432310010'))->toBeNull();
});

it('requires the zero control for the historical remainder-ten exception', function (): void {
    // The authority cohort fixture 8405011330 has first-nine remainder ten.
    expect(Rc::check('8405011331'))->toBe(GenericInvalidReason::InvalidChecksum);
});
