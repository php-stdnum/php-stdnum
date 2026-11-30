<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\InvalidVnrException;
use Stdnum\AT\Vnr;
use Stdnum\AT\VnrFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\AT\Vnr\TestVectors;

it('validates Versicherungsnummer synthetics', function (string $id): void {
    expect(Vnr::isValid($id))->toBeTrue()
        ->and(Vnr::check($id))->toBeNull();
})->with(TestVectors::VALID);

it('does not validate the date portion (month 13 is legitimately issued)', function (): void {
    // 3458131380 has month "13" — an artificial value the authority issues; it
    // must be accepted (checksum-only validation).
    expect(Vnr::isValid('3458131380'))->toBeTrue();
});

it('normalizes whitespace', function (string $input, string $canonical): void {
    $id = Vnr::parse($input);

    expect($id->value())->toBe($canonical)
        ->and($id->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong check digit as InvalidChecksum', function (string $id): void {
    expect(Vnr::check($id))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a leading zero as InvalidComponent', function (string $id): void {
    expect(Vnr::check($id))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('rejects a wrong length as InvalidLength', function (string $id): void {
    expect(Vnr::check($id))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit value as InvalidFormat', function (string $id): void {
    expect(Vnr::check($id))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('implements the core contracts and exposes value/compact', function (): void {
    $id = new Vnr('7241010180');

    expect($id)->toBeInstanceOf(Validator::class)
        ->and($id)->toBeInstanceOf(Formattable::class)
        ->and($id)->toBeInstanceOf(Detectable::class)
        ->and($id->value())->toBe('7241010180')
        ->and($id->compact())->toBe('7241010180')
        ->and((string) $id)->toBe('7241010180')
        ->and($id->jsonSerialize())->toBe('7241010180');
});

it('corroborates the checksum only (the date is not validated)', function (): void {
    expect(Vnr::corroboration())->toBe([Corroboration::Checksum]);
});

it('formats raw / masked', function (): void {
    $id = new Vnr('7241010180');

    expect($id->format())->toBe('7241010180')
        ->and($id->format(VnrFormat::Raw))->toBe('7241010180')
        ->and($id->format(VnrFormat::Masked))->toBe('7241******');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vnr::parse('7240010180'))->toThrow(InvalidVnrException::class);
    expect(Vnr::tryParse('7240010180'))->toBeNull();

    $reason = null;
    try {
        Vnr::parse('7240010180');
    } catch (InvalidVnrException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a Person-only number (the Steuernummer/UID are separate)', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Vnr::class)
        ->and($tax)->not->toContain(Vnr::class);
});

it('is distinct from the AT VAT number', function (): void {
    Registry::flush();

    $at = array_column(Registry::byIso(Iso::AT), 'class');

    expect($at)->toContain(Vnr::class)
        ->and($at)->toContain(Stdnum\AT\Vat::class);
});
