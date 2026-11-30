<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MX\InvalidRfcException;
use Stdnum\MX\Rfc;
use Stdnum\MX\RfcFormat;
use Stdnum\Support\Redact;
use Stdnum\Verification\ExistenceVerifiable;

beforeEach(function (): void {
    expect(class_exists(Rfc::class))->toBeTrue();
});

it('preserves both published SAT RFC structure specimens and every textual field', function (): void {
    // SAT Estructura de la clave en el RFC, pp. 1-2. These are the authority's
    // illustrative values, not a taxpayer collection or an existence assertion.
    foreach ([['XEXT990101NI4', 'XEXT'], ['EXT990101NI4', 'EXT']] as [$raw, $nameCode]) {
        expect(Rfc::check($raw))->toBeNull()->and(Rfc::isValid($raw))->toBeTrue();
        $parsed = Rfc::tryParse($raw);
        expect($parsed)->toBeInstanceOf(Rfc::class);
        foreach ([$parsed, new Rfc($raw), Rfc::parse($raw)] as $number) {
            expect($number)->toBeInstanceOf(Rfc::class)->and($number->value)->toBe($raw)
                ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and($number->getNameCode())->toBe($nameCode)->and($number->getDateCode())->toBe('990101')
                ->and($number->getHomoclave())->toBe('NI4')->and($number->getCheckCharacter())->toBe('4')
                ->and($number->isGeneric())->toBeFalse()->and((string) $number)->toBe($raw)
                ->and($number->jsonSerialize())->toBe($raw)->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
                ->and($number->format())->toBe($raw)->and($number->format(RfcFormat::Raw))->toBe($raw)
                ->and($number->format(RfcFormat::Masked))->toBe(str_repeat('*', strlen($raw)));
        }
    }
    $reflection = new ReflectionClass(Rfc::class);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, RfcFormat::cases()))->toBe(['Raw', 'Masked'])
        ->and(Rfc::corroboration())->toBe([]);
});

it('recognizes the four documented generic keys without implying fiscal eligibility', function (): void {
    // RMF 2026 rule 2.7.1.23, and amended Anexo 2 (17 July 2026):
    // unknown RFC / foreign unregistered CFDI recipient; foreign shareholders.
    foreach (['XAXX010101000', 'XEXX010101000', 'EXTF900101NI1', 'EXT990101NI1'] as $raw) {
        expect(Rfc::parse($raw)->isGeneric())->toBeTrue()->and(Rfc::check($raw))->toBeNull()
            ->and(Rfc::parse($raw)->compact())->toBe($raw);
    }
    foreach (['XAXX010101001', 'XEXX01010100A', 'EXTF900101NI0', 'EXT990101NI4', 'XEXT990101NI4', 'XAXX000101000'] as $raw) {
        expect(Rfc::parse($raw)->isGeneric())->toBeFalse();
    }
});

it('retains significant Ñ and ampersand prefix characters without byte offset errors', function (): void {
    // SAT tdCFDI.xsd t_RFC_PM/PF explicitly permit A-Z, &, Ñ in each prefix
    // position. Probes are synthetic lexical values, with an opaque suffix.
    foreach (['ABC', 'ABCD'] as $base) {
        foreach (range(0, strlen($base) - 1) as $position) {
            foreach (['Ñ', '&'] as $character) {
                $prefix = substr_replace($base, $character, $position, 1);
                $raw = $prefix.'00010100A';
                expect(Rfc::check($raw))->toBeNull();
                $number = Rfc::parse($raw);
                expect($number->getNameCode())->toBe($prefix)->and($number->getDateCode())->toBe('000101')
                    ->and($number->getHomoclave())->toBe('00A')->and($number->getCheckCharacter())->toBe('A')
                    ->and($number->compact())->toBe($raw)->and($number->format(RfcFormat::Masked))->toBe(str_repeat('*', strlen($base) + 9));
            }
        }
    }
    foreach (['ÑÑÑ00010100A', 'ÑÑÑÑ00010100A', '&&&00010100A', '&&&&00010100A'] as $raw) {
        expect(Rfc::check($raw))->toBeNull();
    }
});

it('accepts all published structural suffix characters without inventing a universal checksum', function (): void {
    // t_RFC: two A-Z/0-9 characters then 0-9/A. Arithmetic is deliberately
    // unasserted: SAT's XEXT990101NI4 specimen differs from the common modulo11
    // calculation and special generic keys are prescribed, not calculated.
    foreach (['ABC', 'ABCD'] as $prefix) {
        foreach (str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789') as $character) {
            foreach ([$character.'0', '0'.$character] as $homonym) {
                foreach (str_split('0123456789A') as $control) {
                    $raw = $prefix.'000101'.$homonym.$control;
                    expect(Rfc::check($raw))->toBeNull()->and(Rfc::parse($raw)->getHomoclave())->toBe($homonym.$control)
                        ->and(Rfc::parse($raw)->getCheckCharacter())->toBe($control);
                }
            }
        }
    }
    foreach (str_split('BCDEFGHIJKLMNOPQRSTUVWXYZ') as $control) {
        expect(Rfc::check('ABCD00010100'.$control))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('enforces the SAT month and day ranges without inventing a century or calendar rule', function (): void {
    // The competent technical contract specifies ranges 01..12 and 01..31,
    // rather than a Gregorian predicate. Do not reject historical/special
    // formation by importing a stronger calendar rule or a current-time pivot.
    foreach (range(0, 99) as $year) {
        foreach (['0101', '1231', '0229', '0230', '0231', '0431'] as $monthDay) {
            $date = sprintf('%02d', $year).$monthDay;
            foreach (['ABC', 'ABCD'] as $prefix) {
                $raw = $prefix.$date.'00A';
                expect(Rfc::check($raw))->toBeNull()->and(Rfc::tryParse($raw)?->getDateCode())->toBe($date)
                    ->and(Rfc::parse($raw)->getDateCode())->toBe($date);
            }
        }
    }
    foreach (['000001', '001301', '009901', '000100', '000132', '000199', '009900'] as $date) {
        expect(Rfc::check('ABCD'.$date.'00A'))->toBe(GenericInvalidReason::InvalidDate);
    }
    expect(method_exists(Rfc::class, 'getBirthDate'))->toBeFalse()
        ->and(method_exists(Rfc::class, 'getAge'))->toBeFalse();
});

it('normalizes only outer ASCII whitespace and keeps canonical RFC characters exact', function (): void {
    foreach ([" ", "\t", "\r", "\n", "\v", "\f", " \t\r\n\v\f"] as $outer) {
        expect(Rfc::check($outer.'ÑBC00010100A'.$outer))->toBeNull();
        expect(Rfc::parse($outer.'ÑBC00010100A'.$outer)->compact())->toBe('ÑBC00010100A');
    }
    foreach (['abc00010100A', 'ABC00010100a', 'ñBC00010100A', 'ABC-000101-00A', 'ABC 000101 00A', 'RFC ABC00010100A', "ABC00010100A\0", "\0ABC00010100A", "ABC\t00010100A", "ABC\n00010100A", "\u{00A0}ABC00010100A", "ABC00010100A\u{200B}", "N\u{0303}BC00010100A", "\xFFBC00010100A"] as $raw) {
        expect(Rfc::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Rfc::tryParse($raw))->toBeNull()->and(Rfc::isValid($raw))->toBeFalse();
    }
});

it('rejects incorrect RFC component characters without folding unicode lookalikes', function (): void {
    foreach (['0BC00010100A', 'AB000101000A', 'ABCDE0010100A', 'ABCD00A10100A', 'ABCD0001A100A', 'ABCD000101&0A', 'ABCD0001010ÑA', 'ABCD000101000A', 'ÁBCD00010100A', 'ＡBCD00010100A', 'ABCD٠0010100A', 'ABCD000101０0A', 'ABCD00010100Ñ', 'ABCD00010100&'] as $raw) {
        // A fourteen-character value fails width; all other values fail grammar.
        expect(Rfc::check($raw))->toBe($raw === 'ABCD000101000A' ? GenericInvalidReason::InvalidLength : GenericInvalidReason::InvalidFormat);
    }
    foreach (['ABC', 'ABCD'] as $prefix) {
        foreach (range(0, strlen($prefix) - 1) as $position) {
            expect(Rfc::check(substr_replace($prefix.'00010100A', '0', $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('bounds RFC input before normalization and distinguishes lexical width errors', function (): void {
    foreach (['A', 'ABC990101NI', 'XEXT990101NI40', str_repeat('A', 128)] as $raw) {
        expect(Rfc::check($raw))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['', ' ', "\t\r\n\v\f"] as $raw) {
        expect(Rfc::check($raw))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach ([str_repeat('A', 129), str_repeat(' ', 129), str_repeat(' ', 117).'ABC00010100A'] as $raw) {
        expect(Rfc::check($raw))->toBe(InputRejection::TooLarge);
    }
    expect(Rfc::parse(str_repeat(' ', 116).'ABC00010100A')->compact())->toBe('ABC00010100A');
});

it('keeps RFC independent of banking national identity and Indian tax identifiers', function (): void {
    expect(is_subclass_of(Rfc::class, NationalVatNumber::class))->toBeFalse()
        ->and(is_subclass_of(Rfc::class, ExistenceVerifiable::class))->toBeFalse()
        ->and(is_subclass_of(Rfc::class, Fakeable::class))->toBeTrue()
        ->and(method_exists(Rfc::class, 'fake'))->toBeTrue();
    foreach (['002180032240946700', 'ABCD000101HDFXYZ09', 'AAAPA0001A', '27AAAPA0001A1Z5'] as $raw) {
        expect(Rfc::isValid($raw))->toBeFalse();
    }
});

it('builds the historical corporate RFC fields for all five synthetic incorporation dates', function (): void {
    // Mexican RFC technical structure and generic keys: the 2006 legal-person formula gives LCS and 1J for LUNA COBRE SUR.
    // The five terminal characters were computed independently from the dated SAT procedure.
    foreach ([[7, '051015', '8'], [0, '051016', '4'], [6, '051017', '0'], [1, '051018', '7'], [4, '051019', '3']] as [$seed, $date, $control]) {
        $canonical = 'LCS'.$date.'1J'.$control;
        expect(Rfc::check($canonical))->toBeNull()->and(Rfc::tryParse($canonical)?->compact())->toBe($canonical);
        $number = Rfc::fake(seed: $seed);
        expect($number->getNameCode())->toBe('LCS')->and($number->getDateCode())->toBe($date)
            ->and($number->getHomoclave())->toBe('1J'.$control)->and($number->getCheckCharacter())->toBe($control)
            ->and($number->isGeneric())->toBeFalse()->and($number->compact())->toBe($canonical);
    }
});

it('provides bounded redacted typed RFC errors and sensitive native type errors', function (): void {
    foreach ([[' ABC990101NI ', GenericInvalidReason::InvalidLength], ['ABCD00130100A', GenericInvalidReason::InvalidDate], ['ABCD00010100B', GenericInvalidReason::InvalidFormat], [str_repeat('X', 129), InputRejection::TooLarge]] as [$raw, $reason]) {
        expect(Rfc::check($raw))->toBe($reason)->and(Rfc::tryParse($raw))->toBeNull()->and(Rfc::isValid($raw))->toBeFalse();
        foreach (['construct', 'parse'] as $entry) {
            try {
                $entry === 'construct' ? new Rfc($raw) : Rfc::parse($raw);
                test()->fail('Invalid RFC must throw its typed exception.');
            } catch (InvalidRfcException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                    ->and($error->getMessage())->not->toContain(trim($raw))->and($error->getPrevious())->toBeNull();
            }
        }
    }
    $old = ini_set('zend.exception_ignore_args', '0');
    $marker = 'private-rfc-input-928374';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Rfc::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Rfc([$marker]) : Rfc::$method([$marker]);
                test()->fail('RFC input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Rfc::class));
                expect($frames)->not->toBeEmpty()->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        try {
            Rfc::parse('ABC00010100A')->format([$marker]);
            test()->fail('RFC format must remain a typed enum.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});
