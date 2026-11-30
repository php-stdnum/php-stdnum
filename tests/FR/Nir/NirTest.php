<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\FR\InvalidNirException;
use Stdnum\FR\Nir;
use Stdnum\FR\NirFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\FR\Nir\TestVectors;

it('validates NIR synthetics and Corsica forms', function (string $nir): void {
    expect(Nir::isValid($nir))->toBeTrue()
        ->and(Nir::check($nir))->toBeNull();
})->with(TestVectors::VALID);

it('substitutes 2A->19 and 2B->18 before the mod-97', function (string $nir): void {
    expect(Nir::isValid($nir))->toBeTrue();
})->with(TestVectors::VALID_CORSICA);

it('rejects a reversed Corsican department before checking the control digits', function (): void {
    expect(Nir::check('18501A207300478'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('normalizes spaces and dots', function (string $input, string $canonical): void {
    $nir = Nir::parse($input);

    expect($nir->value())->toBe($canonical)
        ->and($nir->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects wrong control digits as InvalidChecksum', function (string $nir): void {
    expect(Nir::check($nir))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $nir): void {
    expect(Nir::check($nir))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong character class or bad department letter as InvalidFormat', function (string $nir): void {
    expect(Nir::check($nir))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects an out-of-domain sex digit (not 1 or 2) as InvalidComponent', function (string $nir): void {
    expect(Nir::check($nir))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Nir::isValid($nir))->toBeFalse();
})->with(TestVectors::INVALID_COMPONENT);

it('implements the core contracts and exposes value/compact', function (): void {
    $nir = new Nir('295109912608918');

    expect($nir)->toBeInstanceOf(Validator::class)
        ->and($nir)->toBeInstanceOf(Formattable::class)
        ->and($nir)->toBeInstanceOf(Detectable::class)
        ->and($nir->value())->toBe('295109912608918')
        ->and($nir->compact())->toBe('295109912608918')
        ->and((string) $nir)->toBe('295109912608918')
        ->and($nir->jsonSerialize())->toBe('295109912608918');
});

it('corroborates the checksum only (the encoded date is not a strict calendar date)', function (): void {
    expect(Nir::corroboration())->toBe([Corroboration::Checksum]);
});

it('formats raw / masked / separated', function (): void {
    $nir = new Nir('295109912608918');

    expect($nir->format())->toBe('295109912608918')
        ->and($nir->format(NirFormat::Raw))->toBe('295109912608918')
        ->and($nir->format(NirFormat::Masked))->toBe('2************18')
        ->and($nir->format(NirFormat::Separated))->toBe('2 95 10 99 126 089 18');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Nir::parse('295109912608999'))->toThrow(InvalidNirException::class);
    expect(Nir::tryParse('295109912608999'))->toBeNull();

    $reason = null;
    try {
        Nir::parse('295109912608999');
    } catch (InvalidNirException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a Person-only number (the French tax number is separate)', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Nir::class)
        ->and($tax)->not->toContain(Nir::class);
});

it('canonicalizes lowercase Corsican department letters', function (): void {
    expect(Nir::tryParse('185012a07300478')?->compact())->toBe('185012A07300478')
        ->and(Nir::tryParse('185012b07300408')?->compact())->toBe('185012B07300408');
});

it('rejects empty or out-of-alphabet NIR text before checking width', function (): void {
    expect(Nir::check(' . '))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Nir::check('?'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('requires digits immediately outside the NIR department field', function (): void {
    expect(Nir::check('1850A2A07300478'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Nir::check('185012AB7300478'))->toBe(GenericInvalidReason::InvalidFormat);
});
