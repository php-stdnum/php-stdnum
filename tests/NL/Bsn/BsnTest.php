<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\NL\Bsn;
use Stdnum\NL\BsnFormat;
use Stdnum\NL\InvalidBsnException;
use Stdnum\Registry\Registry;
use Stdnum\Tests\NL\Bsn\TestVectors;

it('validates BSN synthetics via the elfproof', function (string $bsn): void {
    expect(Bsn::isValid($bsn))->toBeTrue()
        ->and(Bsn::check($bsn))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators/whitespace and left-pads a dropped-leading-zero integer form', function (string $input, string $canonical): void {
    $bsn = Bsn::parse($input);

    expect($bsn->value())->toBe($canonical)
        ->and($bsn->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong check digit as InvalidChecksum', function (string $bsn): void {
    expect(Bsn::check($bsn))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects fewer than 8 or more than 9 digits as InvalidLength', function (string $bsn): void {
    expect(Bsn::check($bsn))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit, empty, or the all-zero value as InvalidFormat', function (string $bsn): void {
    expect(Bsn::check($bsn))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('implements the core contracts and exposes value/compact', function (): void {
    $bsn = new Bsn('111222333');

    expect($bsn)->toBeInstanceOf(Validator::class)
        ->and($bsn)->toBeInstanceOf(Formattable::class)
        ->and($bsn)->toBeInstanceOf(Detectable::class)
        ->and($bsn->value())->toBe('111222333')
        ->and($bsn->compact())->toBe('111222333')
        ->and((string) $bsn)->toBe('111222333')
        ->and($bsn->jsonSerialize())->toBe('111222333');
});

it('corroborates the checksum only (no embedded date)', function (): void {
    expect(Bsn::corroboration())->toBe([Corroboration::Checksum]);
});

it('formats raw / masked / separated', function (): void {
    $bsn = new Bsn('111222333');

    expect($bsn->format())->toBe('111222333')
        ->and($bsn->format(BsnFormat::Raw))->toBe('111222333')
        ->and($bsn->format(BsnFormat::Masked))->toBe('1*******3')
        ->and($bsn->format(BsnFormat::Separated))->toBe('1112.22.333');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Bsn::parse('121222333'))->toThrow(InvalidBsnException::class);
    expect(Bsn::tryParse('121222333'))->toBeNull();

    $reason = null;
    try {
        Bsn::parse('121222333');
    } catch (InvalidBsnException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number (the BSN is the tax number)', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Bsn::class)
        ->and($tax)->toContain(Bsn::class);
});

it('is distinct from the NL BTW-id VAT number', function (): void {
    Registry::flush();

    $nl = array_column(Registry::byIso(Stdnum\Iso::NL), 'class');

    expect($nl)->toContain(Bsn::class)
        ->and($nl)->toContain(Stdnum\NL\Vat::class);
});

it('reports an A-nummer as a declared unsupported class, not a long BSN', function (string $anummer): void {
    // RvIG Logisch Ontwerp BRP, element 01.10: ten digits, a0 not 0, no two equal
    // adjacent digits, digit sum 0 or 5 mod 11, and Σ 2^i·a_i divisible by 11 (row
    // nl-a-nummer, docs/reference/nl.md#nl-bsn-provenance). Ten digits, so Bsn meets it at the length rejection.
    $parseReason = null;
    try {
        Bsn::parse($anummer);
    } catch (InvalidBsnException $e) {
        $parseReason = $e->reason;
    }

    expect(Bsn::check($anummer))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and($parseReason)->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and(Bsn::isValid($anummer))->toBeFalse();
})->with([
    'synthetic 9490962910' => ['9490962910'],
    'synthetic 7936519423' => ['7936519423'],
    'synthetic 5358652753' => ['5358652753'],
    'synthetic 6859820494' => ['6859820494'],
    'synthetic 9385249893' => ['9385249893'],
    'written with spaces' => ['9490 962 910'],
]);

it('keeps InvalidLength for a ten-digit value that breaks one A-nummer condition', function (string $value): void {
    expect(Bsn::check($value))->toBe(GenericInvalidReason::InvalidLength);
})->with([
    'a leading zero' => ['0575904793'],
    'two equal adjacent digits' => ['8005427477'],
    'digit sum not 0 or 5 mod 11' => ['1273501651'],
    'weighted sum not divisible by 11' => ['7350359420'],
]);
