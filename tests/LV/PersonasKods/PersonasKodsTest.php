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
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\LV\InvalidPersonasKodsException;
use Stdnum\LV\PersonasKods;
use Stdnum\LV\PersonasKodsFormat;
use Stdnum\Registry\Registry;
use Stdnum\Support\LatvianPersonalCode;
use Stdnum\Tests\LV\PersonasKods\TestVectors;

$now = TestVectors::reference();

it('validates personas kods synthetics (both forms)', function (string $id) use ($now): void {
    expect(PersonasKods::isValid($id, $now))->toBeTrue()
        ->and(PersonasKods::check($id, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes whitespace and the dash', function (string $input, string $canonical): void {
    $id = PersonasKods::parse($input);

    expect($id->value())->toBe($canonical)
        ->and($id->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects an old-form wrong check digit as InvalidChecksum', function (string $id) use ($now): void {
    expect(PersonasKods::check($id, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects an impossible or future birth date as InvalidDate', function (string $id) use ($now): void {
    expect(PersonasKods::check($id, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('treats 30 and 31 as dated prefixes and 32 as dateless', function () use ($now): void {
    // Month 00 is impossible in the dated form and has no date meaning in the new one.
    $suffix = str_repeat('0', 9);
    expect(PersonasKods::check('30'.$suffix, $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(PersonasKods::check('31'.$suffix, $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(PersonasKods::check('32'.$suffix, $now))->toBeNull();
});

it('maps the legacy weighted remainder ten to the single check digit zero', function (): void {
    // The final body digit carries weight 9. The leading 1 in the checksum gives (1 + 9) % 11 = 10.
    expect(LatvianPersonalCode::checkDigit('00000000010'))->toBe('0');
});

it('rejects an out-of-domain component (legal-entity day / bad century marker) as InvalidComponent', function (string $id) use ($now): void {
    expect(PersonasKods::check($id, $now))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('rejects a wrong length as InvalidLength', function (string $id): void {
    expect(PersonasKods::check($id))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit value as InvalidFormat', function (string $id): void {
    expect(PersonasKods::check($id))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $id = new PersonasKods('16117512867', $now);

    expect($id)->toBeInstanceOf(Validator::class)
        ->and($id)->toBeInstanceOf(Formattable::class)
        ->and($id)->toBeInstanceOf(Detectable::class)
        ->and($id)->toBeInstanceOf(BranchCorroborated::class)
        ->and($id->value())->toBe('16117512867')
        ->and($id->compact())->toBe('16117512867')
        ->and((string) $id)->toBe('16117512867')
        ->and($id->jsonSerialize())->toBe('16117512867');
});

it('corroborates the old form deeply and the new form structurally', function () use ($now): void {
    // Static (maximal) surface = the old-form depth.
    expect(PersonasKods::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);

    // Branch-level: old form clears checksum + date; new 3[2-9] form clears neither.
    $old = new PersonasKods('16117512867', $now);
    $new = new PersonasKods('38000000000', $now);

    expect($old->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and($new->corroborations())->toBe([]);
});

it('formats raw / separated / masked', function () use ($now): void {
    $id = new PersonasKods('16117512867', $now);

    expect($id->format())->toBe('16117512867')
        ->and($id->format(PersonasKodsFormat::Raw))->toBe('16117512867')
        ->and($id->format(PersonasKodsFormat::Separated))->toBe('161175-12867')
        ->and($id->format(PersonasKodsFormat::Masked))->toBe('******12867');
});

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => PersonasKods::parse('16117512866', $now))->toThrow(InvalidPersonasKodsException::class);
    expect(PersonasKods::tryParse('16117512866', $now))->toBeNull();

    $reason = null;
    try {
        PersonasKods::parse('16117512866', $now);
    } catch (InvalidPersonasKodsException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(PersonasKods::class)
        ->and($tax)->toContain(PersonasKods::class);
});

it('is distinct from the LV VAT number', function (): void {
    Registry::flush();

    $lv = array_column(Registry::byIso(Iso::LV), 'class');

    expect($lv)->toContain(PersonasKods::class)
        ->and($lv)->toContain(Stdnum\LV\Vat::class);
});

it('explains both invalid personal-code components without disclosing the input', function (): void {
    try {
        PersonasKods::parse('01017530001');
        $this->fail('Expected the invalid century marker to be rejected.');
    } catch (InvalidPersonasKodsException $error) {
        expect($error->getMessage())->toMatch('/impossible day .* or a seventh digit .*century marker/')
            ->not->toContain('01017530001');
    }
});
